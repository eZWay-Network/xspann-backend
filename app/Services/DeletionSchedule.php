<?php

namespace App\Services;

use App\Jobs\SendDeletionNotice;
use App\Models\User;
use App\Services\Billing\Billing;
use App\Services\Staff\{BrowserAuth, Context, Sessions, Team};
use Spark\Facades\DB;

final class DeletionSchedule
{
    public const DAYS = 30;

    public static function open(int $userId): ?object
    {
        return DB::table('privacy_requests')->where('active_key', "deletion:$userId")
            ->where('status', 'scheduled')->where('delete_at', '>', now()->toDateTimeString())->first();
    }

    public static function deadline(object $record): ?string
    {
        return $record->delete_at ? carbon($record->delete_at)->utc()->format('Y-m-d\TH:i:s\Z') : null;
    }

    /** Only after successful credential verification. This proof grants no account access. */
    public static function challenge(User $user): array
    {
        $record = self::open($user->id);
        abort_unless($record && $user->hasVerifiedEmail(), 403, 'This account is not active.');

        return [
            'token' => null,
            'deletion_pending' => true,
            'username' => $user->username,
            'delete_at' => self::deadline($record),
            'cancellation_token' => AccountSecurity::issue($user->id, 'cancel_deletion', 300, hash('sha256', $record->reference)),
        ];
    }

    public static function cancel(string $token): void
    {
        $proof = DB::table('account_action_tokens')->where('token_hash', hash('sha256', $token))
            ->where('purpose', 'cancel_deletion')->first();
        abort_unless($proof !== null, 422, 'This confirmation is invalid or expired.');
        self::restore((int) $proof->user_id, $token);
    }

    public static function staffCancel(Context $context, int $id, array $input): void
    {
        $context->authorize('users.delete');
        BrowserAuth::throttle('confirmation:' . $context->user->id);
        $request = DB::table('privacy_requests')->where('id', $id)->where('kind', 'deletion')->firstOrFail();
        abort_unless($request->user_id && $request->status === 'scheduled', 409, 'This request cannot be cancelled.');
        self::restore((int) $request->user_id, null, $context, $id, $input);
    }

    private static function restore(int $userId, ?string $token, ?Context $staff = null, ?int $id = null, array $input = []): void
    {
        $requestId = Billing::locked($userId, fn() => Team::locked(function () use ($userId, $token, $staff, $id, $input): int {
            if ($staff) {
                $staff = Sessions::requireCurrent($staff);
                $staff->authorize('users.delete');
                BrowserAuth::verifyPassword($staff->user, $input['password']);
            }
            Communications::lock();
            $user = User::whereKey($userId)->lockForUpdate()->firstOrFail();
            $record = DB::table('privacy_requests')->where('active_key', "deletion:$userId")->lockForUpdate()->first();
            abort_unless($user->status === 'deleting' && $record && $record->status === 'scheduled'
                && (!$staff || (int) $record->id === $id) && $record->delete_at > now()->toDateTimeString(),
                409, 'The cancellation window has closed.');

            if (!$staff) {
                AccountSecurity::consume($token, 'cancel_deletion', $userId, hash('sha256', $record->reference));
            }
            $now = now()->toDateTimeString();
            abort_unless(DB::table('privacy_requests')->where('id', $record->id)->where('status', 'scheduled')
                ->where('delete_at', '>', $now)->update([
                    'status' => 'cancelled', 'active_key' => null, 'manifest' => null, 'prior_status' => null,
                    'cancelled_at' => $now, 'updated_at' => $now,
                ]) === 1, 409, 'The cancellation window has closed.');

            // Never revive old tokens or staff privileges, or lift a moderation restriction.
            DB::table('users')->where('id', $userId)->update([
                'status' => $record->prior_status, 'updated_at' => $now,
                'moderation_version' => DB::raw('moderation_version + 1'),
            ]);
            DB::table('account_action_tokens')->where('user_id', $userId)->delete();
            DB::table('jwt_access_tokens')->where('user_id', $userId)->delete();
            // Cancellation can beat the first privacy worker. Leave a durable stop-renewal
            // operation for the existing billing reconciler instead of resuming charges.
            DB::table('billing_subscriptions')->where('user_id', $userId)->whereNotNull('active_key')
                ->where('cancel_at_period_end', false)->update([
                    'renewal_operation' => bin2hex(random_bytes(20)), 'renewal_target' => true,
                    'renewal_started_at' => Billing::timestamp(),
                ]);
            DB::table('billing_subscriptions')->where('user_id', $userId)->update(['deletion_requested_at' => null]);
            \App\Services\Promotions\Invalidations::record('user', $userId);
            AuditTrail::record('privacy.deletion.cancelled', [
                'target_type' => 'privacy_request', 'target_id' => $record->id, 'subject_user_id' => $userId,
                'reason' => $staff ? trim($input['reason']) : null,
            ], $staff?->user->id ?? $userId, $staff ? 'staff' : 'user');

            return $record->id;
        }));
        SendDeletionNotice::queueNotice($requestId, 'cancelled');
    }

    public static function maintain(): void
    {
        $now = now()->toDateTimeString();
        foreach (DB::table('privacy_requests')->where('status', 'scheduled')->where('delete_at', '<=', $now)
            ->orderBy('delete_at')->limit(100)->get() as $record) {
            // A single conditional transition competes with cancellation. Only pending jobs can erase data.
            if (DB::table('privacy_requests')->where('id', $record->id)->where('status', 'scheduled')
                ->where('delete_at', '<=', $now)->update(['status' => 'pending', 'prior_status' => null, 'updated_at' => $now])) {
                PrivacyRequests::dispatch($record->id);
            }
        }
        foreach (DB::table('privacy_requests')->where('status', 'scheduled')->whereNull('reminder_queued_at')
            ->where('delete_at', '>', $now)->where('delete_at', '<=', now()->addDays(3)->toDateTimeString())
            ->orderBy('delete_at')->limit(100)->get() as $record) {
            if (DB::table('privacy_requests')->where('id', $record->id)->where('status', 'scheduled')
                ->whereNull('reminder_queued_at')->update(['reminder_queued_at' => $now])) {
                if (!SendDeletionNotice::queueNotice($record->id, 'reminder')) {
                    DB::table('privacy_requests')->where('id', $record->id)->where('status', 'scheduled')
                        ->update(['reminder_queued_at' => null]);
                }
            }
        }
    }
}
