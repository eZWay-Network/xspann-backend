<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Email\Templates;
use Spark\Facades\{Hash, Log};
use Spark\Queue\Contracts\JobInterface;
use Spark\Queue\Dispatchable;

final class SendDeletionNotice implements JobInterface
{
    use Dispatchable;

    public int $tries = 3;
    public array $backoff = [60, 300];

    public function __construct(public int $requestId, public string $event, public ?string $encryptedEmail = null)
    {
    }

    public static function queueNotice(int $id, string $event, ?string $email = null): bool
    {
        try {
            self::dispatch($id, $event, $email ? Hash::encrypt($email) : null)->onQueue('privacy')->send();
            return true;
        } catch (\Throwable) {
            Log::error('Could not queue deletion notice {event} for request {id}.', compact('event', 'id'));
            return false;
        }
    }

    public function handle(): void
    {
        $record = query('privacy_requests')->where('id', $this->requestId)->where('kind', 'deletion')->first();
        if (!$record || $record->status !== ($this->event === 'reminder' ? 'scheduled' : $this->event)) {
            return;
        }
        if ($this->event === 'completed') {
            $user = new User();
            $user->email = Hash::decrypt($this->encryptedEmail);
            $user->name = 'XPN Social member';
            $subject = 'Your XPN Social account has been deleted';
            $body = 'Account deletion is complete. Reports and audit records may be kept under our retention policy.';
        } else {
            $user = User::find($record->user_id);
            if (!$user) {
                return;
            }
            if ($this->event === 'cancelled') {
                $subject = 'Your XPN Social deletion was cancelled';
                $body = 'You can sign in again. Existing account restrictions still apply. Subscription renewal will not restart automatically.';
            } else {
                if ($record->delete_at <= now()->toDateTimeString()) {
                    return;
                }
                $date = carbon($record->delete_at)->utc()->format('j F Y, H:i:s') . ' UTC';
                $subject = ($this->event === 'reminder' ? 'Reminder — ' : '') . 'Your XPN Social account is scheduled for deletion';
                $body = "Your profile is hidden. Permanent deletion starts on <strong>$date</strong>.<br><br>"
                    . 'To keep your account, sign in to the XPN Social app before then and choose <strong>Cancel deletion</strong>. '
                    . 'Signing in alone leaves the request in place. You can reset your password if needed.<br><br>'
                    . 'Subscription renewal stops. Cancelling deletion will not restart renewal.';
            }
        }
        Templates::send($user, (object) ['subject' => $subject, 'html_body' => '{{message}}', 'text_body' => '{{message}}'], $body);
    }
}
