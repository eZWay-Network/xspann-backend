<?php

namespace App\Services\Billing;

use Spark\Facades\DB;

/** Provider operations and reconciliation run under the owner's billing lock. */
class PlanChanges
{
    public function __construct(private PaymentProvider $provider)
    {
    }

    public static function pending(int $subscriptionId): ?object
    {
        return Billing::table('plan_changes')->where('active_key', (string) $subscriptionId)->first();
    }

    public static function data(?object $subscription): ?array
    {
        $change = $subscription ? Billing::table('plan_changes')->where('subscription_id', $subscription->id)->orderBy('id', 'DESC')->first() : null;
        if (!$change) {
            return null;
        }
        return [
            'reference' => $change->reference,
            'target_plan' => DB::table('billing_catalog')->where('id', $change->to_catalog_id)->value('plan_code'),
            'status' => $change->cancel_requested && $change->active_key ? 'canceling' : $change->status,
            'effective_at' => Billing::date($change->effective_at),
            'payment_url' => $change->status === 'awaiting_payment' && !$change->cancel_requested ? $change->payment_url : null,
        ];
    }

    public function change(int $userId, array $input, string $key): array
    {
        abort_unless(preg_match('/^[\x21-\x7e]{8,200}$/D', $key), 422, 'Supply an Idempotency-Key of 8–200 visible ASCII characters.');
        $hash = hash('sha256', json_encode([$input['plan_code'], $input['offer_version']], JSON_THROW_ON_ERROR));

        return Billing::locked($userId, function () use ($userId, $input, $key, $hash): array {
            Billing::activeUser($userId);
            Billing::assertAccount($this->provider);
            $prior = DB::table('billing_plan_changes')->where('user_id', $userId)->where('idempotency_hash', hash('sha256', $key))->first();
            if ($prior) {
                abort_unless(hash_equals($prior->request_hash, $hash) && $prior->environment === config('billing.environment'), 409, 'Idempotency key was used for a different request.');
                $this->execute($prior);
                return Billing::subscriptionData($userId);
            }
            Offers::available();

            $subscription = Billing::subscription($userId);
            abort_unless((bool) $subscription, 404, 'Subscription not found.');
            $attempt = Billing::table('checkouts')->where('id', $subscription->checkout_id)->first();
            $subscription = app(Reconciliation::class)->recoverCheckout($attempt);
            app(Reconciliation::class)->invoices($subscription);
            $subscription = Billing::subscription($userId);
            $access = Billing::access($userId);
            abort_unless($subscription->status === 'active' && !$subscription->cancel_at_period_end
                && !$subscription->renewal_operation && !$subscription->deletion_requested_at
                && $access && $access->subscription_id === $subscription->id, 409, 'An active, paid, renewing subscription is required.');
            abort_if(self::pending($subscription->id) !== null, 409, 'Cancel the pending plan change before requesting another.');

            $from = DB::table('billing_catalog')->where('id', $subscription->catalog_id)->first();
            abort_unless($access->plan_code === $from->plan_code, 409, 'The current subscription plan must have verified paid access.');
            abort_if($from->plan_code === $input['plan_code'], 409, 'This is already the subscription plan.');
            $to = Offers::catalog($this->provider, $input['plan_code'], $input['offer_version']);
            $fromRank = config('billing.plans.' . $from->plan_code . '.rank');
            $toRank = config('billing.plans.' . $to->plan_code . '.rank');
            abort_unless(is_int($fromRank) && is_int($toRank) && $fromRank !== $toRank
                && (($toRank > $fromRank) === ($to->amount > $from->amount)), 503, 'Plan ranks and prices must increase together.');
            $remote = $this->provider->retrieveSubscription($subscription->subscription_id);
            $this->assertSubscription($subscription, $remote);
            abort_unless(empty($remote['schedule']) && empty($remote['pending_update'])
                && ($remote['collection_method'] ?? null) === 'charge_automatically'
                && is_string($remote['items']['data'][0]['id'] ?? null)
                && is_int($remote['current_period_start'] ?? null), 409, 'Subscription has an unsupported or pending provider change.');
            $start = $remote['current_period_start'];
            $end = $remote['current_period_end'];
            $now = time();
            abort_unless($start <= $now && $end > $now && $end - $start <= 32 * 86400
                && $access->ends_at === Billing::timestamp($end), 409, 'Wait for the current paid period to reconcile.');
            $upgrade = $toRank > $fromRank;
            if ($upgrade) {
                $fraction = ($end - $now) / ($end - $start);
                $proration = (int) round($to->amount * $fraction) - (int) round($from->amount * $fraction);
                // Smaller USD invoices are carried as debt by Stripe, not settled by a charge.
                abort_if($proration < 50, 409, 'The prorated upgrade is below the minimum charge. Try again after renewal.');
            }
            $oldCredit = (int) config('artists.plans.' . $from->plan_code . '.monthly_boost_credit_cents', 0);
            $newCredit = (int) config('artists.plans.' . $to->plan_code . '.monthly_boost_credit_cents', 0);
            $values = [
                'user_id' => $userId, 'subscription_id' => $subscription->id,
                'from_catalog_id' => $from->id, 'to_catalog_id' => $to->id, 'base_period_id' => $access->id,
                'provider' => 'stripe', 'environment' => config('billing.environment'), 'reference' => bin2hex(random_bytes(20)),
                'idempotency_hash' => hash('sha256', $key), 'request_hash' => $hash, 'active_key' => (string) $subscription->id,
                'direction' => $upgrade ? 'upgrade' : 'downgrade', 'item_id' => $remote['items']['data'][0]['id'],
                'cycle_start' => $access->cycle_start ?? $access->starts_at,
                'period_start' => Billing::timestamp($start), 'period_end' => Billing::timestamp($end),
                'effective_at' => Billing::timestamp($upgrade ? $now : $end),
                'boost_credit_cents' => $upgrade ? intdiv(max(0, $newCredit - $oldCredit) * ($end - $now), $end - $start) : 0,
                'created_at' => Billing::timestamp(), 'updated_at' => Billing::timestamp(),
            ];
            $id = DB::transaction(function () use ($userId, $subscription, $access, $values): int {
                \App\Models\User::increment('id', 0, where: ['id' => $userId]);
                Billing::activeUser($userId);
                $current = Billing::subscription($userId);
                abort_unless($current && $current->id === $subscription->id && $current->catalog_id === $subscription->catalog_id
                    && $current->period_end === $subscription->period_end && $current->status === 'active'
                    && !$current->cancel_at_period_end && !$current->renewal_operation
                    && !self::pending($current->id) && Billing::access($userId)?->id === $access->id,
                    409, 'Subscription changed while preparing the plan change.');
                return DB::table('billing_plan_changes')->insert($values);
            });
            $this->execute(Billing::table('plan_changes')->where('id', $id)->first());
            return Billing::subscriptionData($userId);
        });
    }

    public function cancel(int $userId): array
    {
        return Billing::locked($userId, function () use ($userId): array {
            Billing::owner($userId);
            Billing::assertAccount($this->provider);
            $subscription = Billing::subscription($userId);
            abort_unless((bool) $subscription, 404, 'Subscription not found.');
            $this->cancelPending($subscription);
            $attempt = Billing::table('checkouts')->where('id', $subscription->checkout_id)->first();
            $subscription = app(Reconciliation::class)->recoverCheckout($attempt, validateOffer: false);
            return Billing::subscriptionData($userId);
        });
    }

    public function recover(object $subscription, ?int $maxPages = null): void
    {
        $change = self::pending($subscription->id);
        if ($change) {
            if ($change->cancel_requested || $subscription->cancel_at_period_end || $subscription->deletion_requested_at
                || in_array($subscription->status, ['canceled', 'incomplete_expired'], true)) {
                $this->cancelPending($subscription, true, $maxPages);
            } else {
                $this->execute($change, $maxPages);
            }
        }
    }

    private function execute(object $change, ?int $maxPages = null): void
    {
        if (!$change->active_key) {
            return;
        }
        $subscription = Billing::table('subscriptions')->where('id', $change->subscription_id)->first();
        if ($change->cancel_requested) {
            $this->cancelPending($subscription, true, $maxPages);
            return;
        }
        $remote = $this->provider->retrieveSubscription($subscription->subscription_id);
        $this->reconcile($subscription, $remote, maxPages: $maxPages);
        $change = Billing::table('plan_changes')->where('id', $change->id)->first();
        if ($change->active_key && $change->status === 'pending') {
            if (!$change->request_started_at && time() >= strtotime($change->period_end . ' UTC')) {
                $this->save($change, ['status' => 'expired', 'active_key' => null]);
                return;
            }
            Offers::available();
            Billing::activeUser($subscription->user_id);
            abort_unless($remote['status'] === 'active' && empty($remote['cancel_at_period_end'])
                && time() < strtotime($change->period_end . ' UTC'), 409, 'The original billing period is no longer eligible.');
            $from = DB::table('billing_catalog')->where('id', $change->from_catalog_id)->first();
            $items = $remote['items']['data'] ?? [];
            abort_unless(count($items) === 1 && empty($remote['items']['has_more'])
                && ($items[0]['id'] ?? null) === $change->item_id && ($items[0]['quantity'] ?? null) === 1
                && ($items[0]['price']['id'] ?? null) === $from->price_id
                && ($remote['current_period_start'] ?? null) === strtotime($change->period_start . ' UTC')
                && ($remote['current_period_end'] ?? null) === strtotime($change->period_end . ' UTC')
                && empty($remote['pending_update'])
                && (empty($remote['schedule']) || ($change->direction === 'downgrade' && $remote['schedule'] === $change->schedule_id)),
                409, 'Provider state changed; reconcile the original plan change before retrying.');
            $to = DB::table('billing_catalog')->where('id', $change->to_catalog_id)->first();
            if ($change->direction === 'upgrade') {
                $this->startRequest($change, 'request_started_at');
                $this->provider->request('POST', '/subscriptions/' . $subscription->subscription_id, [
                    'items' => [['id' => $change->item_id, 'price' => $to->price_id, 'quantity' => 1]],
                    'proration_behavior' => 'always_invoice', 'payment_behavior' => 'pending_if_incomplete',
                    'proration_date' => strtotime($change->effective_at . ' UTC'),
                ], 'xpn-plan-' . $change->reference);
            } else {
                $this->schedule($subscription, $change, $remote);
            }
        }
        $attempt = Billing::table('checkouts')->where('id', $subscription->checkout_id)->first();
        $subscription = app(Reconciliation::class)->recoverCheckout($attempt, maxPages: $maxPages);
        app(Reconciliation::class)->invoices($subscription, maxPages: $maxPages);
    }

    private function startRequest(object $change, string $field): void
    {
        abort_if($change->$field && strtotime($change->$field . ' UTC') < time() - 23 * 3600,
            409, 'Plan change requires provider reconciliation; no second operation was created.');
        if (!$change->$field) {
            $change->$field = Billing::timestamp();
            $this->save($change, [$field => $change->$field]);
        }
    }

    private function schedule(object $subscription, object $change, array $remote): void
    {
        if (!$change->schedule_id) {
            $this->startRequest($change, 'request_started_at');
            $schedule = $this->provider->request('POST', '/subscription_schedules', [
                'from_subscription' => $subscription->subscription_id,
            ], 'xpn-schedule-' . $change->reference);
            $this->assertSchedule($subscription, $schedule);
            $change->schedule_id = $schedule['id'];
            $this->save($change, ['schedule_id' => $change->schedule_id]);
        }
        $this->startRequest($change, 'schedule_started_at');
        $from = DB::table('billing_catalog')->where('id', $change->from_catalog_id)->first();
        $to = DB::table('billing_catalog')->where('id', $change->to_catalog_id)->first();
        $schedule = $this->provider->request('POST', '/subscription_schedules/' . $change->schedule_id, [
            'end_behavior' => 'release', 'proration_behavior' => 'none',
            'metadata' => ['xpn_plan_change' => $change->reference],
            'phases' => [
                ['start_date' => strtotime($change->period_start . ' UTC'), 'end_date' => strtotime($change->period_end . ' UTC'),
                    'items' => [['price' => $from->price_id, 'quantity' => 1]], 'proration_behavior' => 'none'],
                ['start_date' => strtotime($change->period_end . ' UTC'), 'iterations' => 1,
                    'items' => [['price' => $to->price_id, 'quantity' => 1]], 'proration_behavior' => 'none'],
            ],
        ], 'xpn-schedule-phases-' . $change->reference);
        $this->assertSchedule($subscription, $schedule);
        abort_unless($this->scheduled($change, $schedule), 409, 'Provider has not confirmed the scheduled plan change.');
        $this->save($change, ['status' => 'scheduled']);
    }

    /** Read provider state before validating a subscription against its authorized plan. */
    public function reconcile(object $subscription, array $remote, bool $validateOffer = true, ?int $maxPages = null): void
    {
        $this->assertSubscription($subscription, $remote);
        $change = self::pending($subscription->id);
        if (!$change || !$change->request_started_at) {
            return;
        }
        $to = DB::table('billing_catalog')->where('id', $change->to_catalog_id)->first();
        $price = $remote['items']['data'][0]['price']['id'] ?? null;
        if ($change->direction === 'upgrade') {
            $invoice = $this->upgradeInvoice($change, $subscription, $remote, $validateOffer, $maxPages);
            if (!$invoice) {
                return;
            }
            Billing::assertEnvironment($invoice);
            $customer = Billing::table('customers')->where('id', $subscription->customer_id)->first();
            abort_unless(($invoice['subscription'] ?? null) === $subscription->subscription_id
                && ($invoice['customer'] ?? null) === $customer->customer_id, 409, 'Upgrade invoice ownership mismatch.');
            $updates = ['invoice_id' => $invoice['id'],
                'payment_url' => Billing::hostedUrl($invoice['hosted_invoice_url'] ?? null, 'invoice.stripe.com')];
            if (in_array($invoice['status'] ?? '', ['void', 'uncollectible'], true) && $price !== $to->price_id) {
                $updates += ['status' => $change->cancel_requested ? 'canceled' : 'expired', 'active_key' => null, 'payment_url' => null];
            } else {
                $updates['status'] = $price === $to->price_id && ($invoice['status'] ?? null) === 'paid' ? 'processing' : 'awaiting_payment';
            }
            $this->save($change, $updates);
        } else {
            $scheduleId = $change->schedule_id ?? ($remote['schedule'] ?? null);
            if (!is_string($scheduleId)) {
                return;
            }
            $schedule = $this->provider->request('GET', '/subscription_schedules/' . $scheduleId);
            $this->assertSchedule($subscription, $schedule);
            if (!$change->schedule_id) {
                $from = DB::table('billing_catalog')->where('id', $change->from_catalog_id)->first();
                $phases = $schedule['phases'] ?? [];
                abort_unless(count($phases) === 1 && count($phases[0]['items'] ?? []) === 1
                    && ($phases[0]['items'][0]['price'] ?? null) === $from->price_id
                    && ($phases[0]['items'][0]['quantity'] ?? null) === 1
                    && ($phases[0]['start_date'] ?? null) === strtotime($change->period_start . ' UTC'),
                    409, 'An unrelated schedule requires provider reconciliation.');
            }
            $this->save($change, ['schedule_id' => $scheduleId]);
            if ($price === $to->price_id && time() >= strtotime($change->effective_at . ' UTC') && $this->scheduled($change, $schedule)) {
                $this->release($subscription, $change, $schedule);
                $this->save($change, ['status' => 'applied', 'active_key' => null]);
            } elseif (in_array($schedule['status'], ['released', 'canceled', 'completed'], true)) {
                $this->save($change, ['status' => 'canceled', 'active_key' => null]);
            } elseif ($this->scheduled($change, $schedule)) {
                $this->save($change, ['status' => 'scheduled']);
            } elseif (time() >= strtotime($change->period_end . ' UTC')) {
                $this->release($subscription, $change, $schedule);
                $this->save($change, ['status' => 'expired', 'active_key' => null]);
            }
        }
    }

    public function cancelPending(object $subscription, bool $stopping = false, ?int $maxPages = null): void
    {
        $change = self::pending($subscription->id);
        if (!$change) {
            return;
        }
        $this->save($change, ['cancel_requested' => true]);
        if (!$change->request_started_at) {
            $this->save($change, ['status' => 'canceled', 'active_key' => null]);
            return;
        }
        $remote = $this->provider->retrieveSubscription($subscription->subscription_id);
        $this->reconcile($subscription, $remote, validateOffer: false, maxPages: $maxPages);
        $change = Billing::table('plan_changes')->where('id', $change->id)->first();
        if (!$change->active_key) {
            return;
        }
        if ($change->direction === 'downgrade') {
            abort_unless((bool) $change->schedule_id, 409, 'Recover the pending schedule before canceling it.');
            $schedule = $this->provider->request('GET', '/subscription_schedules/' . $change->schedule_id);
            $this->release($subscription, $change, $schedule);
            // The phase can start while release is in flight. Never restore an earlier price.
            $remote = $this->provider->retrieveSubscription($subscription->subscription_id);
            $to = DB::table('billing_catalog')->where('id', $change->to_catalog_id)->first();
            $applied = ($remote['items']['data'][0]['price']['id'] ?? null) === $to->price_id;
            $this->save($change, ['status' => $applied ? 'applied' : 'canceled', 'active_key' => null]);
        } else {
            // Preserve the recovery intent when a timed-out write has no known invoice yet.
            if (!$change->invoice_id && $stopping) {
                return;
            }
            abort_unless((bool) $change->invoice_id, 409, 'Recover the pending payment before canceling it.');
            $invoice = $this->provider->request('GET', '/invoices/' . $change->invoice_id);
            Billing::assertEnvironment($invoice);
            $customer = Billing::table('customers')->where('id', $subscription->customer_id)->first();
            abort_unless(($invoice['id'] ?? null) === $change->invoice_id
                && ($invoice['subscription'] ?? null) === $subscription->subscription_id
                && ($invoice['customer'] ?? null) === $customer->customer_id, 409, 'Upgrade invoice ownership mismatch.');
            if (($invoice['status'] ?? null) === 'paid') {
                // Stopping future billing must not depend on resolving an invoice discrepancy.
                if ($stopping) {
                    return;
                }
                app(Reconciliation::class)->invoice($subscription, $invoice['id']);
                $attempt = Billing::table('checkouts')->where('id', $subscription->checkout_id)->first();
                app(Reconciliation::class)->recoverCheckout($attempt, validateOffer: false);
                abort(409, 'The upgrade was paid and can no longer be withdrawn.');
            }
            if (($invoice['status'] ?? null) !== 'void') {
                $invoice = $this->provider->request('POST', '/invoices/' . $change->invoice_id . '/void', [], 'xpn-plan-void-' . $change->reference);
            }
            abort_unless(($invoice['id'] ?? null) === $change->invoice_id && ($invoice['status'] ?? null) === 'void', 409, 'Payment cancellation has not been confirmed.');
            $this->save($change, ['status' => 'canceled', 'active_key' => null, 'payment_url' => null]);
        }
    }

    private function release(object $subscription, object $change, array $schedule): void
    {
        $this->assertSchedule($subscription, $schedule);
        if (in_array($schedule['status'], ['active', 'not_started'], true)) {
            $schedule = $this->provider->request('POST', '/subscription_schedules/' . $schedule['id'] . '/release',
                ['preserve_cancel_date' => 'true'], 'xpn-plan-release-' . $change->reference);
            $this->assertSchedule($subscription, $schedule);
        }
        abort_unless(in_array($schedule['status'], ['released', 'canceled', 'completed'], true), 409, 'Schedule release has not been confirmed.');
    }

    private function assertSubscription(object $subscription, array $remote): void
    {
        Billing::assertEnvironment($remote);
        $customer = Billing::table('customers')->where('id', $subscription->customer_id)->first();
        abort_unless(($remote['id'] ?? null) === $subscription->subscription_id
            && ($remote['customer'] ?? null) === $customer->customer_id, 409, 'Subscription ownership mismatch.');
    }

    private function assertSchedule(object $subscription, array $schedule): void
    {
        Billing::assertEnvironment($schedule);
        $customer = Billing::table('customers')->where('id', $subscription->customer_id)->first();
        abort_unless(is_string($schedule['id'] ?? null) && ($schedule['customer'] ?? null) === $customer->customer_id
            && (($schedule['subscription'] ?? null) === $subscription->subscription_id
                || ($schedule['released_subscription'] ?? null) === $subscription->subscription_id), 409, 'Schedule ownership mismatch.');
    }

    private function scheduled(object $change, array $schedule): bool
    {
        $from = DB::table('billing_catalog')->where('id', $change->from_catalog_id)->first();
        $to = DB::table('billing_catalog')->where('id', $change->to_catalog_id)->first();
        $phases = $schedule['phases'] ?? [];
        return ($schedule['metadata']['xpn_plan_change'] ?? null) === $change->reference
            && ($schedule['end_behavior'] ?? null) === 'release' && count($phases) === 2
            && ($phases[0]['start_date'] ?? null) === strtotime($change->period_start . ' UTC')
            && ($phases[0]['end_date'] ?? null) === strtotime($change->period_end . ' UTC')
            && ($phases[1]['start_date'] ?? null) === strtotime($change->period_end . ' UTC')
            && count($phases[0]['items'] ?? []) === 1 && count($phases[1]['items'] ?? []) === 1
            && ($phases[0]['items'][0]['price'] ?? null) === $from->price_id
            && ($phases[1]['items'][0]['price'] ?? null) === $to->price_id
            && ($phases[0]['items'][0]['quantity'] ?? null) === 1 && ($phases[1]['items'][0]['quantity'] ?? null) === 1
            && ($phases[1]['proration_behavior'] ?? null) === 'none';
    }

    public function matchesUpgrade(object $change, array $invoice): bool
    {
        if (($invoice['billing_reason'] ?? null) !== 'subscription_update' || !empty($invoice['lines']['has_more'])
            || count($invoice['lines']['data'] ?? []) !== 2) {
            return false;
        }
        $from = DB::table('billing_catalog')->where('id', $change->from_catalog_id)->first();
        $to = DB::table('billing_catalog')->where('id', $change->to_catalog_id)->first();
        $prices = [];
        foreach ($invoice['lines']['data'] as $line) {
            $price = $line['price']['id'] ?? null;
            if (!in_array($price, [$from->price_id, $to->price_id], true) || isset($prices[$price])
                || !in_array($line['type'] ?? null, ['subscription', 'invoiceitem'], true) || ($line['proration'] ?? null) !== true
                || ($line['subscription'] ?? null) !== ($invoice['subscription'] ?? null)
                || ($line['subscription_item'] ?? null) !== $change->item_id || ($line['quantity'] ?? null) !== 1
                || ($line['period']['start'] ?? null) !== strtotime($change->effective_at . ' UTC')
                || ($line['period']['end'] ?? null) !== strtotime($change->period_end . ' UTC')
                || !is_int($line['amount'] ?? null)
                || ($price === $from->price_id ? $line['amount'] > 0 : $line['amount'] < 0)) {
                return false;
            }
            $prices[$price] = $line['amount'];
            $unit = $price === $from->price_id ? $from->amount : $to->amount;
            $duration = strtotime($change->period_end . ' UTC') - strtotime($change->period_start . ' UTC');
            $remaining = strtotime($change->period_end . ' UTC') - strtotime($change->effective_at . ' UTC');
            $expected = (int) round($unit * $remaining / $duration);
            if (abs(abs($line['amount']) - $expected) > 1) {
                return false;
            }
        }
        return count($prices) === 2 && array_sum($prices) >= 0 && empty($invoice['discounts']) && empty($invoice['total_discount_amounts']);
    }

    private function upgradeInvoice(object $change, object $subscription, array $remote, bool $validateOffer, ?int $maxPages): ?array
    {
        $id = $change->invoice_id ?? ($remote['latest_invoice'] ?? null);
        if (is_string($id)) {
            $invoice = $this->provider->request('GET', '/invoices/' . $id);
            if ($this->matchesUpgrade($change, $invoice)) {
                return $invoice;
            }
            if ($change->invoice_id !== null) {
                abort_if($validateOffer, 409, 'Upgrade invoice no longer matches the requested change.');
                return null;
            }
        }
        // A renewal can replace latest_invoice before recovery of a lost upgrade response.
        $cursor = null;
        $pages = 0;
        $seen = [];
        do {
            abort_if($maxPages !== null && ++$pages > $maxPages, 503, 'Targeted recovery reached its page limit.');
            $page = $this->provider->request('GET', '/invoices', array_filter([
                'subscription' => $subscription->subscription_id, 'limit' => 100, 'starting_after' => $cursor,
                'created' => ['gte' => strtotime($change->effective_at . ' UTC')],
            ]));
            abort_unless(is_array($page['data'] ?? null), 503, 'Invalid invoice recovery response.');
            foreach ($page['data'] as $invoice) {
                if ($this->matchesUpgrade($change, $invoice)) {
                    return $this->provider->request('GET', '/invoices/' . $invoice['id']);
                }
            }
            $next = $page['data'] ? end($page['data'])['id'] : null;
            abort_if(!empty($page['has_more']) && (!$next || isset($seen[$next])), 503, 'Invalid invoice recovery cursor.');
            if ($next) {
                $seen[$next] = true;
            }
            $cursor = $next;
        } while (!empty($page['has_more']));
        return null;
    }

    /** The purchase history, rather than today's price, authenticates historical invoices. */
    public static function catalogAt(object $subscription, int $timestamp): object
    {
        $change = Billing::table('plan_changes')->where('subscription_id', $subscription->id)
            ->whereIn('status', ['applied', 'processing'])->where('effective_at', '<=', Billing::timestamp($timestamp))
            ->orderByRaw('effective_at DESC, id DESC')->first();
        $catalogId = $change?->to_catalog_id ?? Billing::table('checkouts')->where('id', $subscription->checkout_id)->value('catalog_id');
        return DB::table('billing_catalog')->where('id', $catalogId)->first();
    }

    public static function settled(object $change): void
    {
        Billing::table('plan_changes')->where('id', $change->id)->update([
            'status' => 'applied', 'active_key' => null, 'payment_url' => null, 'updated_at' => Billing::timestamp(),
        ]);
    }

    private function save(object $change, array $updates): void
    {
        Billing::table('plan_changes')->where('id', $change->id)->update([...$updates, 'updated_at' => Billing::timestamp()]);
        foreach ($updates as $field => $value) {
            $change->$field = $value;
        }
    }
}
