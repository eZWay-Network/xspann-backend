<?php

namespace App\Services\Email;

use App\Models\User;
use App\Services\AuditTrail;
use App\Services\Billing\Billing;
use App\Services\Staff\StaffException;
use Spark\Database\QueryBuilder;
use Spark\Facades\DB;

final class Campaigns
{
    public static function segments(): array
    {
        $segments = ['all' => 'All active members', 'free' => 'Free'];
        foreach (config('billing.plans') as $code => $plan) {
            $segments[$code] = $plan['name'] ?? $code;
        }
        return $segments;
    }

    private static function audience(): QueryBuilder
    {
        return query('users')->leftJoin('email_subscriptions', 'email_subscriptions.user_id', '=', 'users.id')
            ->where('users.status', 'active')->whereNotNull('users.email_verified_at')->whereNotNull('users.onboarded_at');
    }

    private static function memberPlans(): QueryBuilder
    {
        $plan = Billing::currentPaidPeriods()->select('c.plan_code')->whereColumn('s.user_id', '=', 'users.id')->limit(1);
        return self::audience()->select(['users.id', 'email_subscriptions.token'])->selectSub($plan, 'paid_plan');
    }

    public static function audienceCounts(): array
    {
        $plans = self::memberPlans();
        $statement = DB::prepare("SELECT COALESCE(paid_plan, 'free') AS plan, COUNT(*) AS members,
            COUNT(token) AS subscribers FROM ({$plans->toSql()}) AS audience GROUP BY COALESCE(paid_plan, 'free')");
        $statement->execute($plans->getBindings());
        $empty = array_fill_keys(array_keys(self::segments()), 0);
        $counts = ['notice' => $empty, 'promotion' => $empty];
        foreach ($statement->fetchAll(\PDO::FETCH_OBJ) as $row) {
            $counts['notice'][$row->plan] = (int) $row->members;
            $counts['promotion'][$row->plan] = (int) $row->subscribers;
            $counts['notice']['all'] += (int) $row->members;
            $counts['promotion']['all'] += (int) $row->subscribers;
        }
        return $counts;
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
    public static function queue(string $requestKey, int $version, int $actor, string $slug, string $segment = 'all'): void
    {
        if (query('email_campaigns')->where('request_key', $requestKey)->exists()) {
            return;
        }
        $template = query('email_templates')->where('slug', $slug)->first();
        $kind = Templates::campaignKind($slug);
        if (!$kind || !$template || !$template->enabled || (int) $template->version !== $version) {
            throw new StaffException('Reload and review the enabled campaign template before sending.');
        }
        if (!isset(self::segments()[$segment])) {
            throw new StaffException('Choose an available audience segment.', 422, 'segment');
        }
        $id = query('email_campaigns')->insert(['request_key' => $requestKey, 'kind' => $kind, 'segment' => $segment,
            'subject' => $template->subject, 'html_body' => $template->html_body, 'text_body' => $template->text_body, 'created_at' => now()]);
        $members = $segment === 'all'
            ? self::audience()->select(['users.id', 'email_subscriptions.token'])
            : self::memberPlans();
        if ($kind === 'promotion') {
            $members->whereNotNull('email_subscriptions.token');
        }
        $token = $kind === 'promotion' ? 'token' : "''";
        $sql = "INSERT INTO email_deliveries (campaign_id, user_id, subscription_token)
            SELECT :campaign, id, $token FROM ({$members->toSql()}) AS audience";
        $bindings = ['campaign' => $id, ...$members->getBindings()];
        if ($segment !== 'all') {
            $sql .= " WHERE COALESCE(paid_plan, 'free') = :segment";
            $bindings['segment'] = $segment;
        }
        $statement = DB::prepare($sql);
        $statement->execute($bindings);
        if (!$statement->rowCount()) {
            throw new StaffException('There are no eligible recipients in this segment.');
        }
        AuditTrail::record('email.campaign.queued', ['campaign_id' => $id, 'kind' => $kind, 'segment' => $segment], $actor, 'staff');
    }

    public static function deliver(object $delivery): void
    {
        $record = query('email_deliveries')->where('id', $delivery->id);
        if ((clone $record)->where('status', 'queued')->update(['status' => 'sending', 'claimed_at' => now()]) !== 1) {
            return;
        }
        try {
            $user = User::find($delivery->user_id);
            $template = query('email_campaigns')->where('id', $delivery->campaign_id)->first();
            if (!$template || !in_array($template->kind, ['promotion', 'notice'], true)) {
                throw new \RuntimeException('Unknown email campaign type.');
            }
            $eligible = self::audience()->where('users.id', $delivery->user_id);
            $link = null;
            if ($template->kind === 'promotion') {
                $eligible->where('email_subscriptions.token', $delivery->subscription_token);
                $link = rtrim(config('app.url'), '/') . '/email/unsubscribe/' . $delivery->subscription_token;
            }
            if (!$user || !$eligible->exists() || ($template->segment !== 'all'
                && (Billing::access($user->id)?->plan_code ?? 'free') !== $template->segment)) {
                $record->update(['status' => 'skipped']);
                return;
            }
            $transport = Templates::send($user, $template, unsubscribe: $link);
        } catch (\Throwable $error) {
            $record->update(['status' => 'failed']);
            throw $error;
        }
        $record->update(['status' => $transport === 'log' ? 'logged' : 'sent']);
    }

    public static function recent(): array
    {
        $campaigns = query('email_campaigns')->select(['id', 'subject', 'created_at', 'kind', 'segment'])->orderBy('id', 'desc')->limit(10)->all();
        foreach ($campaigns as $campaign) {
            $rows = query('email_deliveries')->where('campaign_id', $campaign->id)
                ->selectRaw('status, COUNT(*) AS total')->groupBy('status')->all();
            $campaign->counts = array_column($rows, 'total', 'status');
        }
        return $campaigns;
    }
}
