<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Email\Templates;
use Spark\Queue\Contracts\JobInterface;
use Spark\Queue\Dispatchable;

class SendAccountEmail implements JobInterface
{
    use Dispatchable;

    public int $tries = 3;

    public array $backoff = [30, 120];

    public ?string $templateKey = null;

    public function __construct(public int $userId, public string $subject, public string $body, ?string $templateKey = null)
    {
        $this->templateKey = $templateKey;
    }

    public function handle(): void
    {
        $user = User::find($this->userId);

        if (!$user || ($user->status === 'deleting' && ($this->templateKey !== 'reset' || !\App\Services\DeletionSchedule::open($user->id)))) {
            return;
        }
        $template = $this->templateKey ? query('email_templates')->where('slug', $this->templateKey)->first() : null;
        Templates::send($user, $template ?? (object) [
            'subject' => $this->subject, 'html_body' => '{{message}}', 'text_body' => '{{message}}',
        ], $this->body);
    }
}
