<?php

namespace App\Services\Email;

use App\Models\User;
use App\Services\{AuditTrail, Communications};
use App\Services\Staff\StaffException;
use Spark\Facades\DB;

final class Campaigns
{
    private static function audience(): \Spark\Database\QueryBuilder
    {
        return query('email_subscriptions')->join('users', 'users.id', '=', 'email_subscriptions.user_id')
            ->where('users.status', 'active')->whereNotNull('users.email_verified_at')->whereNotNull('users.onboarded_at');
    }

    public static function audienceSize(): int
    {
        return self::audience()->count();
    }

    public static function subscribe(int $userId, bool $enabled): void
    {
        $subscription = query('email_subscriptions')->where('user_id', $userId);
        if (!$enabled) {
            $subscription->delete();
        } elseif (!$subscription->exists()) {
            query('email_subscriptions')->insert(['user_id' => $userId, 'token' => bin2hex(random_bytes(32)), 'created_at' => now()]);
        }
    }

    /** Called inside the staff write transaction. Snapshot membership and content together. */
    public static function queue(string $requestKey, int $version, int $actor, string $slug): void
    {
        if (query('email_campaigns')->where('request_key', $requestKey)->exists()) {
            return;
        }
        $template = query('email_templates')->where('slug', $slug)->first();
        if (!str_starts_with($slug, 'promo') || !$template || !$template->enabled || (int) $template->version !== $version) {
            throw new StaffException('Reload and review the enabled promotional template before sending.');
        }
        $id = query('email_campaigns')->insert(['request_key' => $requestKey, 'subject' => $template->subject,
            'html_body' => $template->html_body, 'text_body' => $template->text_body, 'created_at' => now()]);
        $statement = DB::prepare('INSERT INTO email_deliveries (campaign_id, user_id, subscription_token)
            SELECT ?, s.user_id, s.token FROM email_subscriptions s JOIN users u ON u.id = s.user_id
            WHERE u.status = ? AND u.email_verified_at IS NOT NULL AND u.onboarded_at IS NOT NULL');
        $statement->execute([$id, 'active']);
        if (!$statement->rowCount()) {
            throw new StaffException('There are no eligible promotional email subscribers.');
        }
        AuditTrail::record('email.campaign.queued', ['campaign_id' => $id], $actor, 'staff');
    }

    public static function deliver(object $delivery): void
    {
        $record = query('email_deliveries')->where('id', $delivery->id);
        if ((clone $record)->where('status', 'queued')->update(['status' => 'sending', 'claimed_at' => now()]) !== 1) {
            return;
        }
        try {
            $user = User::find($delivery->user_id);
            if (!$user || !Communications::eligible($user->id) || !query('email_subscriptions')->where('user_id', $user->id)
                ->where('token', $delivery->subscription_token)->exists()) {
                $record->update(['status' => 'skipped']);
                return;
            }
            $template = query('email_campaigns')->where('id', $delivery->campaign_id)->first();
            $link = rtrim(config('app.url'), '/') . '/email/unsubscribe/' . $delivery->subscription_token;
            $transport = Templates::send($user, $template, unsubscribe: $link);
        } catch (\Throwable $error) {
            $record->update(['status' => 'failed']);
            throw $error;
        }
        $record->update(['status' => $transport === 'log' ? 'logged' : 'sent']);
    }

    public static function recent(): array
    {
        $campaigns = query('email_campaigns')->select(['id', 'subject', 'created_at'])->orderBy('id', 'desc')->limit(10)->all();
        foreach ($campaigns as $campaign) {
            $rows = query('email_deliveries')->where('campaign_id', $campaign->id)
                ->selectRaw('status, COUNT(*) AS total')->groupBy('status')->all();
            $campaign->counts = array_column($rows, 'total', 'status');
        }
        return $campaigns;
    }
}
