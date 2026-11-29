<?php

namespace App\Services\Billing;

class Offers
{
    public static function codes(): array
    {
        return array_values(array_diff(array_keys(config('billing.plans', [])), ['free']));
    }

    public static function available(): void
    {
        abort_if(config('billing.environment') === 'live' && !config('billing.live_sales_enabled'), 503, 'Live sales are disabled.');
    }

    public static function catalog(PaymentProvider $provider, string $code, string $version): object
    {
        self::available();
        abort_unless($version === config('billing.offer_version'), 422, 'Accept the current offer version.');
        $plan = config('billing.plans.' . $code);
        abort_unless($code !== 'free' && $plan && is_string($plan['price_id'])
            && preg_match('/^price_[a-zA-Z0-9_]+$/D', $plan['price_id'])
            && is_array(config('artists.plans.' . $code)), 503, 'This offer is not configured.');
        $price = $provider->request('GET', '/prices/' . $plan['price_id']);
        Billing::assertEnvironment($price);
        abort_unless(($price['id'] ?? null) === $plan['price_id'] && ($price['active'] ?? false)
            && ($price['unit_amount'] ?? null) === $plan['amount'] && ($price['currency'] ?? null) === 'usd'
            && ($price['recurring']['interval'] ?? null) === 'month'
            && ($price['recurring']['interval_count'] ?? null) === 1
            && ($price['recurring']['usage_type'] ?? null) === 'licensed', 503, 'Provider price does not match the offer.');

        $registered = Billing::table('catalog')->where('price_id', $plan['price_id'])->first();
        abort_if($registered && ($registered->plan_code !== $code || $registered->offer_version !== $version),
            503, 'Use a new provider price for a new plan or offer version.');
        Billing::table('catalog')->upsert([
            'provider' => 'stripe', 'environment' => config('billing.environment'),
            'plan_code' => $code, 'offer_version' => $version, 'price_id' => $plan['price_id'], 'amount' => $plan['amount'],
            'created_at' => Billing::timestamp(), 'updated_at' => Billing::timestamp(),
        ], ['provider', 'environment', 'plan_code', 'offer_version'], ['offer_version']);
        $catalog = Billing::table('catalog')->where('plan_code', $code)->where('offer_version', $version)->first();
        abort_unless($catalog->price_id === $plan['price_id'] && $catalog->amount === $plan['amount'],
            503, 'Change the offer version before changing a price mapping.');

        return $catalog;
    }
}
