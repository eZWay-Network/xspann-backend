<?php

namespace Tests\Feature;

use App\Jobs\BillingMaintenance;
use App\Services\Billing\{Billing, PlanChanges, Reconciliation};
use App\Services\Promotions\Credits;
use Tests\Support\{ArtistFixtures, BillingFixtures};
use Tests\TestCase;

class BillingPlanChangeTest extends TestCase
{
    use ArtistFixtures, BillingFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->billingSetup();
    }

    private function purchase(string $plan = 'artist_starter'): array
    {
        $owner = $this->makeUser();
        $this->makeArtist($owner);
        $this->asUser($owner);
        $attempt = $this->checkout($plan);
        $invoice = $this->stripe->complete($attempt->session_id);
        $subscriptionId = $this->stripe->objects['/checkout/sessions/' . $attempt->session_id]['subscription'];
        $start = time() - 15 * 86400;
        $end = time() + 15 * 86400;
        $this->stripe->objects['/subscriptions/' . $subscriptionId]['current_period_start'] = $start;
        $this->stripe->objects['/subscriptions/' . $subscriptionId]['current_period_end'] = $end;
        $this->stripe->objects['/invoices/' . $invoice]['lines']['data'][0]['period'] = ['start' => $start, 'end' => $end];
        $this->event('invoice.paid', $invoice);
        return [$owner, Billing::subscription($owner->id), $invoice];
    }

    private function change(string $plan = 'artist_pro', string $key = 'paid-plan-change'): \Spark\Testing\TestResponse
    {
        return $this->postJson('/api/v1/billing/subscription/change-plan', [
            'plan_code' => $plan, 'offer_version' => config('billing.offer_version'),
        ], ['Idempotency-Key' => $key]);
    }

    public function testUpgradeChargesOnceAndSnapshotsPlansAndProratedCredit(): void
    {
        [$owner, $subscription, $invoice] = $this->purchase();
        $this->change()->assertOk()->assertJsonPath('data.effective_plan', 'artist_pro')->assertJsonPath('data.plan_change.status', 'applied');
        $change = query('billing_plan_changes')->first();
        $this->assertSame($subscription->period_end, Billing::subscription($owner->id)->period_end);
        $this->assertSame(750, query('billing_invoices')->where('invoice_id', $change->invoice_id)->value('amount_paid'));
        $this->assertTrue($change->boost_credit_cents >= 249 && $change->boost_credit_cents <= 250);
        $this->assertSame($change->boost_credit_cents, Credits::balance($owner->id)['available_cents']);
        $this->change()->assertOk();
        $this->event('invoice.paid', $change->invoice_id);
        $this->event('invoice.paid', $invoice);
        $this->assertDatabaseCount('billing_plan_changes', 1);
        $this->assertDatabaseCount('billing_paid_periods', 2);
        $this->assertDatabaseCount('promotion_credits', 1);
        $this->assertSame('artist_starter', query('billing_catalog')->where('id', query('billing_paid_periods')->orderBy('id')->first()->catalog_id)->value('plan_code'));
        $this->assertSame('artist_pro', \App\Models\Artist::withBillingPlan()->where('user_id', $owner->id)->first()->billing_plan);
        $writes = array_filter($this->stripe->calls, fn($call) => $call['method'] === 'POST' && isset($call['data']['items']));
        $this->assertSame(1, count($writes));
    }

    public function testPaymentFailureKeepsStarterUntilTheUpgradeIsSettled(): void
    {
        [$owner, $subscription] = $this->purchase();
        $this->stripe->failPlanPayment = true;
        $this->change()->assertOk()->assertJsonPath('data.effective_plan', 'artist_starter')->assertJsonPath('data.plan_change.status', 'awaiting_payment');
        $this->assertDatabaseCount('billing_paid_periods', 1);
        $this->assertSame(0, Credits::balance($owner->id)['available_cents']);
        $this->change('artist_starter')->assertStatus(409);
        $this->change('artist_pro', 'another-request')->assertStatus(409);
        $this->stripe->settleUpgrade($subscription->subscription_id);
        $change = query('billing_plan_changes')->first();
        $this->event('invoice.paid', $change->invoice_id);
        $this->getJson('/api/v1/me/subscription')->assertOk()->assertJsonPath('data.effective_plan', 'artist_pro')->assertJsonPath('data.plan_change.status', 'applied');
    }

    public function testUnpaidUpgradeCanBeWithdrawnAndExpiredAttemptsDoNotGrantAccess(): void
    {
        [$owner] = $this->purchase();
        $this->stripe->failPlanPayment = true;
        $this->change()->assertOk();
        $this->postJson('/api/v1/billing/subscription/cancel-plan-change')->assertOk()->assertJsonPath('data.plan_change.status', 'canceled');
        $this->postJson('/api/v1/billing/subscription/cancel-plan-change')->assertOk();
        $this->change('artist_pro', 'new-upgrade-key')->assertOk();
        $change = query('billing_plan_changes')->orderBy('id', 'DESC')->first();
        $this->stripe->request('POST', '/invoices/' . $change->invoice_id . '/void');
        $this->event('invoice.voided', $change->invoice_id);
        $this->assertSame('expired', query('billing_plan_changes')->where('id', $change->id)->value('status'));
        $this->assertSame('artist_starter', Billing::access($owner->id)->plan_code);
        $this->assertDatabaseCount('billing_paid_periods', 1);
    }

    public function testLostPaidUpgradeResponseIsRecoveredWithoutAnotherCharge(): void
    {
        [$owner, $subscription, $originalInvoice] = $this->purchase();
        $this->stripe->losePlanResponse = true;
        $this->change()->assertStatus(503);
        $this->stripe->objects['/subscriptions/' . $subscription->subscription_id]['latest_invoice'] = $originalInvoice;
        query('billing_plan_changes')->where('id', '>', 0)->update(['request_started_at' => Billing::timestamp(time() - 25 * 3600)]);
        query('billing_checkouts')->where('id', '>', 0)->update(['updated_at' => Billing::timestamp(time() - 600)]);
        (new BillingMaintenance())->handle();
        $this->assertSame('artist_pro', Billing::access($owner->id)->plan_code);
        $this->change()->assertOk();
        $writes = array_filter($this->stripe->calls, fn($call) => $call['method'] === 'POST' && isset($call['data']['items']));
        $this->assertSame(1, count($writes));
    }

    public function testDowngradeRetainsProUntilPaidRenewalAndReleasesSchedule(): void
    {
        [$owner, $subscription, $invoice] = $this->purchase('artist_pro');
        $this->change('artist_starter')->assertOk()->assertJsonPath('data.effective_plan', 'artist_pro')->assertJsonPath('data.plan_change.status', 'scheduled');
        $this->assertDatabaseCount('billing_invoices', 1);
        $this->assertSame(500, Credits::balance($owner->id)['available_cents']);
        $change = query('billing_plan_changes')->first();
        $boundary = time() - 1;
        query('billing_plan_changes')->where('id', $change->id)->update(['period_end' => Billing::timestamp($boundary), 'effective_at' => Billing::timestamp($boundary)]);
        query('billing_paid_periods')->where('id', '>', 0)->update(['ends_at' => Billing::timestamp($boundary)]);
        $schedule = &$this->stripe->objects['/subscription_schedules/' . $change->schedule_id];
        $schedule['phases'][0]['end_date'] = $boundary;
        $schedule['phases'][1]['start_date'] = $boundary;
        $remote = &$this->stripe->objects['/subscriptions/' . $subscription->subscription_id];
        $remote['items']['data'][0]['price']['id'] = 'price_starter';
        $remote['current_period_start'] = $boundary;
        $remote['current_period_end'] = $boundary + 30 * 86400;
        $this->event('customer.subscription.updated', $subscription->subscription_id);
        $this->assertSame('released', $schedule['status']);
        $this->assertSame(null, Billing::access($owner->id));
        $renewal = $this->stripe->objects['/invoices/' . $invoice];
        $renewal['id'] = 'in_starter_renewal';
        $renewal['charge'] = 'ch_starter_renewal';
        $renewal['billing_reason'] = 'subscription_update';
        $renewal['amount_due'] = $renewal['amount_paid'] = 499;
        $renewal['lines']['data'][0]['price']['id'] = 'price_starter';
        $renewal['lines']['data'][0]['amount'] = 499;
        $renewal['lines']['data'][0]['period'] = ['start' => $boundary, 'end' => $remote['current_period_end']];
        $this->stripe->objects['/invoices/' . $renewal['id']] = $renewal;
        $this->stripe->objects['/charges/' . $renewal['charge']] = array_replace($this->stripe->objects['/charges/' . $this->stripe->objects['/invoices/' . $invoice]['charge']], [
            'id' => $renewal['charge'], 'invoice' => $renewal['id'], 'amount' => 499, 'amount_captured' => 499,
        ]);
        $this->event('invoice.paid', $renewal['id']);
        $this->assertSame('artist_starter', Billing::access($owner->id)->plan_code);
        $this->assertSame(500, Credits::balance($owner->id)['available_cents']);
    }

    public function testScheduleRecoveryWithdrawalAndRenewalCancellation(): void
    {
        [$owner, $subscription] = $this->purchase('artist_pro');
        $this->stripe->loseScheduleResponse = true;
        $this->change('artist_starter')->assertStatus(503);
        $this->stripe->loseScheduleUpdateResponse = true;
        $this->change('artist_starter')->assertStatus(503);
        query('billing_plan_changes')->where('id', '>', 0)->update(['schedule_started_at' => Billing::timestamp(time() - 25 * 3600)]);
        $this->change('artist_starter')->assertOk()->assertJsonPath('data.plan_change.status', 'scheduled');
        $this->postJson('/api/v1/billing/subscription/cancel-plan-change')->assertOk()->assertJsonPath('data.plan_change.status', 'canceled');
        $this->assertSame(null, $this->stripe->objects['/subscriptions/' . $subscription->subscription_id]['schedule']);
        $this->change('artist_starter', 'second-downgrade')->assertOk();
        $this->postJson('/api/v1/billing/subscription/cancel')->assertOk()->assertJsonPath('data.cancel_at_period_end', true);
        $this->assertSame(null, PlanChanges::pending($subscription->id));
        $this->assertSame('artist_pro', Billing::access($owner->id)->plan_code);
    }

    public function testFreeInvalidAndIneligibleChangesAreRejected(): void
    {
        [$owner] = $this->purchase();
        $this->change('free')->assertStatus(422);
        $this->change('artist_spotlight')->assertStatus(422);
        $this->change('artist_starter')->assertStatus(409);
        $this->postJson('/api/v1/billing/subscription/change-plan', ['plan_code' => 'artist_pro',
            'offer_version' => config('billing.offer_version'), 'price_id' => 'price_forged'], ['Idempotency-Key' => 'forged-plan-key'])->assertStatus(422);
        $this->postJson('/api/v1/billing/subscription/change-plan', ['plan_code' => 'artist_pro', 'offer_version' => config('billing.offer_version')])->assertStatus(422);
        $this->app->mergeConfig(['billing' => ['environment' => 'live']]);
        $this->change()->assertStatus(503);
        $this->app->mergeConfig(['billing' => ['environment' => 'test']]);
        $owner->update(['status' => 'suspended']);
        $this->change()->assertStatus(403);
    }

    public function testForgedUpgradeInvoiceCannotGrantAccess(): void
    {
        [$owner, $subscription] = $this->purchase();
        $this->stripe->failPlanPayment = true;
        $this->change()->assertOk();
        $change = query('billing_plan_changes')->first();
        $this->stripe->settleUpgrade($subscription->subscription_id);
        $this->stripe->objects['/invoices/' . $change->invoice_id]['lines']['data'][1]['amount'] = 1;
        $this->change()->assertStatus(409);
        $this->assertSame('artist_starter', Billing::access($owner->id)->plan_code);
        $this->assertDatabaseCount('billing_paid_periods', 1);
    }

    public function testSmallProrationsCannotCreateAnUnsettledDebtUpgrade(): void
    {
        [$owner, $subscription] = $this->purchase();
        $this->stripe->objects['/subscriptions/' . $subscription->subscription_id]['current_period_end'] = time() + 60;
        $invoiceId = $this->stripe->objects['/subscriptions/' . $subscription->subscription_id]['latest_invoice'];
        $this->stripe->objects['/invoices/' . $invoiceId]['lines']['data'][0]['period']['end'] = time() + 60;
        query('billing_paid_periods')->where('subscription_id', $subscription->id)->update(['ends_at' => Billing::timestamp(time() + 60)]);
        $this->change()->assertStatus(409);
        $this->assertDatabaseCount('billing_plan_changes', 0);
        $this->assertSame('artist_starter', Billing::access($owner->id)->plan_code);
    }

    public function testInvoiceDiscrepancyCannotPreventStoppingRenewalOrDeletion(): void
    {
        [$owner, $subscription] = $this->purchase();
        $this->stripe->failPlanPayment = true;
        $this->change()->assertOk();
        $change = query('billing_plan_changes')->first();
        $this->stripe->settleUpgrade($subscription->subscription_id);
        $this->stripe->objects['/invoices/' . $change->invoice_id]['lines']['data'][1]['amount'] = 1;
        $this->postJson('/api/v1/billing/subscription/cancel')->assertOk()->assertJsonPath('data.cancel_at_period_end', true);
        $this->assertSame('artist_starter', Billing::access($owner->id)->plan_code);
        app(\App\Services\Billing\SubscriptionActions::class)->stopForDeletion(Billing::subscription($owner->id));
        $this->assertSame('canceled', $this->stripe->objects['/subscriptions/' . $subscription->subscription_id]['status']);
    }

    public function testUnpaidInvoiceDiscrepancyCanBeWithdrawnWithoutGrantingAccess(): void
    {
        [$owner] = $this->purchase();
        $this->stripe->failPlanPayment = true;
        $this->change()->assertOk();
        $change = query('billing_plan_changes')->first();
        $this->stripe->objects['/invoices/' . $change->invoice_id]['lines']['data'][1]['amount'] = 1;
        $this->postJson('/api/v1/billing/subscription/cancel-plan-change')->assertOk()->assertJsonPath('data.plan_change.status', 'canceled');
        $this->assertSame('void', $this->stripe->objects['/invoices/' . $change->invoice_id]['status']);
        $this->assertSame('artist_starter', Billing::access($owner->id)->plan_code);
    }

    public function testCancellationNeverVoidsAnotherCustomersInvoice(): void
    {
        [$owner] = $this->purchase();
        $this->stripe->failPlanPayment = true;
        $this->change()->assertOk();
        $change = query('billing_plan_changes')->first();
        $invoice = &$this->stripe->objects['/invoices/' . $change->invoice_id];
        $invoice['customer'] = 'cus_someone_else';
        $invoice['lines']['data'][1]['amount'] = 1;
        $this->postJson('/api/v1/billing/subscription/cancel-plan-change')->assertStatus(409);
        $this->assertSame('open', $invoice['status']);
        $this->assertSame('artist_starter', Billing::access($owner->id)->plan_code);
    }

    public function testStaffRecoveryCompletesAnInterruptedSchedule(): void
    {
        [$owner, $subscription] = $this->purchase('artist_pro');
        $this->stripe->loseScheduleResponse = true;
        $this->change('artist_starter')->assertStatus(503);
        $result = \App\Services\Staff\Recovery::run((object) [
            'type' => 'billing.reconcile', 'target_id' => $subscription->id,
        ], (object) []);
        $this->assertSame(['completed', 'subscription_reconciled'], $result);
        $this->assertSame('scheduled', PlanChanges::pending($subscription->id)->status);
        $creates = array_filter($this->stripe->calls, fn($call) => $call['method'] === 'POST' && $call['path'] === '/subscription_schedules');
        $this->assertSame(1, count($creates));
        $this->assertSame('artist_pro', Billing::access($owner->id)->plan_code);
    }

    public function testRetryCannotOverwriteProviderDriftOrReplayAnExpiredKey(): void
    {
        [$owner, $subscription] = $this->purchase();
        $this->stripe->failPlanRequest = true;
        $this->change()->assertStatus(503);
        $remote = &$this->stripe->objects['/subscriptions/' . $subscription->subscription_id];
        $remote['items']['data'][0]['quantity'] = 2;
        $this->change()->assertStatus(409);
        $remote['items']['data'][0]['quantity'] = 1;
        query('billing_plan_changes')->where('id', '>', 0)->update(['request_started_at' => Billing::timestamp(time() - 25 * 3600)]);
        $this->change()->assertStatus(409);
        $writes = array_filter($this->stripe->calls, fn($call) => $call['method'] === 'POST' && isset($call['data']['items']));
        $this->assertSame(1, count($writes));
        $this->assertSame('artist_starter', Billing::access($owner->id)->plan_code);
        $this->postJson('/api/v1/billing/subscription/cancel')->assertOk()->assertJsonPath('data.cancel_at_period_end', true);
        $this->assertTrue((bool) PlanChanges::pending($subscription->id)->cancel_requested);
    }

    public function testFinanceReportsTheRemainingPaidPlanAfterAnUpgradeRefund(): void
    {
        [$owner] = $this->purchase();
        $this->change()->assertOk();
        $change = query('billing_plan_changes')->first();
        $invoice = $this->stripe->objects['/invoices/' . $change->invoice_id];
        $this->stripe->objects['/charges/' . $invoice['charge']]['amount_refunded'] = $invoice['amount_paid'];
        $this->stripe->objects['/refunds/re_upgrade'] = ['id' => 're_upgrade', 'charge' => $invoice['charge'],
            'amount' => $invoice['amount_paid'], 'currency' => 'usd', 'status' => 'succeeded'];
        $this->event('refund.created', 're_upgrade');
        $this->assertSame('artist_starter', Billing::access($owner->id)->plan_code);
        $this->assertSame('artist_starter', \App\Queries\Staff\Finance::paidAccess()->select('c.plan_code')->first()->plan_code);
        $this->assertSame(1, \App\Queries\Staff\Finance::paidAccess()->count());
    }

    public function testNewOfferVersionCannotMutateAnExistingPriceSnapshot(): void
    {
        [$owner] = $this->purchase('artist_pro');
        $catalog = query('billing_catalog')->first();
        $this->app->mergeConfig(['billing' => ['offer_version' => 'next-version']]);
        try {
            \App\Services\Billing\Offers::catalog($this->stripe, 'artist_pro', 'next-version');
            $this->fail('Reusing a provider price must not overwrite the original offer version.');
        } catch (\Spark\Testing\ResponseException $exception) {
            $this->assertSame(503, $exception->response->getStatusCode());
        }
        $this->assertSame($catalog->offer_version, query('billing_catalog')->where('id', $catalog->id)->value('offer_version'));
        $this->assertSame('artist_pro', Billing::access($owner->id)->plan_code);
    }

    public function testThirdTierUsesConfigurationAndDoesNotDuplicateCycleCredits(): void
    {
        [$owner] = $this->purchase();
        $this->app->mergeConfig(['billing' => ['plans' => ['artist_spotlight' => [
            'rank' => 30, 'name' => 'Spotlight', 'amount' => 3999, 'price_id' => 'price_spotlight',
        ]]], 'artists' => ['plans' => ['artist_spotlight' => [
            ...config('artists.plans.artist_pro'), 'monthly_boost_credit_cents' => 1000,
        ]]]]);
        $this->stripe->objects['/prices/price_spotlight'] = [
            'id' => 'price_spotlight', 'livemode' => false, 'active' => true, 'currency' => 'usd', 'unit_amount' => 3999,
            'recurring' => ['interval' => 'month', 'interval_count' => 1, 'usage_type' => 'licensed'],
        ];
        $this->change()->assertOk();
        $artist = \App\Models\Artist::where('user_id', $owner->id)->first();
        $fan = $this->makeUser('subscriber');
        \App\Services\Communications::subscribe($fan, $artist->id, true, config('communications.consent_version'));
        $campaigns = [];
        for ($index = 0; $index < 4; $index++) {
            $campaign = \App\Services\Announcements::create($owner, ['title' => 'Update', 'body' => 'New music soon']);
            \App\Services\Announcements::send($owner, $campaign->id, 1, 'cycle-campaign-' . $index);
            $campaigns[] = $campaign;
        }
        $this->change('artist_spotlight', 'spotlight-upgrade')->assertOk()->assertJsonPath('data.effective_plan', 'artist_spotlight');
        $this->assertDatabaseCount('billing_paid_periods', 3);
        $balance = Credits::balance($owner->id)['available_cents'];
        $this->assertTrue($balance >= 498 && $balance <= 500);
        $this->change('artist_spotlight', 'spotlight-upgrade')->assertOk();
        $this->assertSame($balance, Credits::balance($owner->id)['available_cents']);
        $draft = \App\Services\Announcements::create($owner, ['title' => 'Update', 'body' => 'More music soon']);
        $this->postJson('/api/v1/me/artist/announcements/' . $draft->id . '/send', ['version' => 1], ['Idempotency-Key' => 'same-cycle-quota'])->assertStatus(429);
        \App\Services\Announcements::deliver($campaigns[0]->id);
        $this->assertSame(1, query('announcement_deliveries')->where('announcement_id', $campaigns[0]->id)->where('status', 'delivered')->count());
        $this->change('artist_starter', 'spotlight-downgrade')->assertOk()->assertJsonPath('data.plan_change.status', 'scheduled');
    }

    public function testRefundOfBasePurchaseRevokesDependentUpgradeAndItsCredits(): void
    {
        [$owner, $subscription, $invoice] = $this->purchase();
        $this->change()->assertOk();
        Credits::balance($owner->id);
        $charge = $this->stripe->objects['/invoices/' . $invoice]['charge'];
        $this->stripe->objects['/charges/' . $charge]['amount_refunded'] = 499;
        $this->stripe->objects['/refunds/re_base'] = ['id' => 're_base', 'charge' => $charge, 'amount' => 499, 'currency' => 'usd', 'status' => 'succeeded'];
        $this->event('refund.created', 're_base');
        $this->assertSame(null, Billing::access($owner->id));
        $this->assertSame(0, Credits::balance($owner->id)['available_cents']);
        $this->assertSame(2, query('billing_paid_periods')->whereNotNull('revoked_at')->count());
        app(Reconciliation::class)->invoices($subscription);
        $this->assertSame(null, Billing::access($owner->id));
    }

    public function testMigrationBackfillsExistingPurchasesAndCanRollbackBeforeChanges(): void
    {
        [$owner, $subscription] = $this->purchase();
        $migration = require dirname(__DIR__, 2) . '/database/migrations/migration_2026_11_29_120000_paid_plan_changes.php';
        $migration->down();
        $migration->up();
        $period = query('billing_paid_periods')->first();
        $this->assertSame($subscription->catalog_id, $period->catalog_id);
        $this->assertSame($period->starts_at, $period->cycle_start);
        $this->assertSame('artist_starter', Billing::access($owner->id)->plan_code);
    }

    public function testExportDeletionAndRetentionIncludePaidPlanHistory(): void
    {
        [$owner, $subscription] = $this->purchase();
        $this->change()->assertOk();
        $this->change('artist_starter', 'scheduled-before-deletion')->assertOk();
        $proof = $this->postJson('/api/v1/auth/reauthenticate', ['purpose' => 'export_data', 'password' => 'password123'])
            ->assertOk()->json('data.proof');
        $export = $this->postJson('/api/v1/me/export-requests', ['proof' => $proof])->assertStatus(202)->json('data.id');
        (new \App\Jobs\ProcessPrivacyRequest($export))->handle();
        $data = json_decode(\Spark\Facades\Hash::decrypt(storage('local')->get(\App\Services\PrivacyRequests::exportPath($export))), true, flags: JSON_THROW_ON_ERROR);
        $this->assertCount(2, $data['billing_plan_changes']);
        $this->assertSame('artist_starter', $data['billing_plan_changes'][0]['from_plan']);
        $this->assertSame('artist_pro', $data['billing_plan_changes'][0]['to_plan']);
        $this->assertSame('scheduled', $data['billing_plan_changes'][1]['status']);
        $this->assertFalse(array_key_exists('idempotency_hash', $data['billing_plan_changes'][0]));

        $proof = $this->postJson('/api/v1/auth/reauthenticate', ['purpose' => 'delete_account', 'password' => 'password123'])
            ->assertOk()->json('data.proof');
        $this->postJson('/api/v1/me/deletion-requests', ['timing' => 'immediate', 'proof' => $proof])->assertStatus(202);
        $deletion = query('privacy_requests')->where('kind', 'deletion')->first();
        (new \App\Jobs\ProcessPrivacyRequest($deletion->id))->handle();
        $this->assertSame('canceled', $this->stripe->objects['/subscriptions/' . $subscription->subscription_id]['status']);
        $this->assertSame(null, PlanChanges::pending($subscription->id));
        $this->assertSame(2, query('billing_plan_changes')->whereNull('user_id')->count());
        query('billing_customers')->where('id', $subscription->customer_id)->update(['deleted_at' => Billing::timestamp(time() - 2556 * 86400)]);
        \App\Services\Billing\Retention::run();
        $this->assertDatabaseCount('billing_plan_changes', 0);
        $this->assertDatabaseCount('billing_paid_periods', 0);
        if (db()->getDriver() === 'sqlite') {
            $this->assertSame([], db()->getPdo()->query('PRAGMA foreign_key_check')->fetchAll());
        } else {
            $this->assertSame(1, (int) db()->getPdo()->query('SELECT @@FOREIGN_KEY_CHECKS')->fetchColumn());
        }
    }
}
