<?php

namespace App\Jobs;

use App\Services\Email\Campaigns;
use Spark\Facades\Log;
use Spark\Queue\Contracts\JobInterface;

final class DeliverPromotionalEmail implements JobInterface
{
    public function handle(): void
    {
        // An interrupted SMTP handoff has an unknown outcome. Do not resend it automatically.
        query('email_deliveries')->where('status', 'sending')->where('claimed_at', '<', now()->subHour())
            ->update(['status' => 'unconfirmed']);
        foreach (query('email_deliveries')->where('status', 'queued')->orderBy('id')->limit(20)->all() as $delivery) {
            try {
                Campaigns::deliver($delivery);
            } catch (\Throwable) {
                Log::error('Promotional email delivery failed for local delivery {id}.', ['id' => $delivery->id]);
            }
        }
    }
}
