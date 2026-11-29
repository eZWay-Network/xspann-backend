<?php

use Spark\Database\Schema\Blueprint;
use Spark\Facades\{DB, Schema};

return new class {
    public function up(): void
    {
        Schema::table('billing_paid_periods', function (Blueprint $table): void {
            $table->dropUnique('billing_service_period');
            $table->index(['subscription_id', 'starts_at', 'ends_at'], 'billing_service_period_lookup');
            $table->unsignedBigInteger('catalog_id')->nullable();
            if (DB::getDriver() !== 'sqlite') {
                $table->foreign('catalog_id')->constrained('billing_catalog');
            }
            $table->unsignedBigInteger('parent_period_id')->nullable()->index();
            $table->timestamp('cycle_start')->nullable();
        });
        $lastId = 0;
        do {
            $subscriptions = DB::table('billing_subscriptions')->where('id', '>', $lastId)->orderBy('id')->limit(500)->get();
            foreach ($subscriptions as $subscription) {
                DB::table('billing_paid_periods')->where('subscription_id', $subscription->id)
                    ->update(['catalog_id' => $subscription->catalog_id, 'cycle_start' => DB::raw('starts_at')]);
                $lastId = $subscription->id;
            }
        } while (count($subscriptions) === 500);

        Schema::create('billing_plan_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->setNullOnDelete();
            $table->foreignId('subscription_id')->constrained('billing_subscriptions');
            $table->foreignId('from_catalog_id')->constrained('billing_catalog');
            $table->foreignId('to_catalog_id')->constrained('billing_catalog');
            $table->foreignId('base_period_id')->constrained('billing_paid_periods');
            $table->string('provider', 20);
            $table->string('environment', 10);
            $table->string('reference', 40)->unique();
            $table->string('idempotency_hash', 64);
            $table->string('request_hash', 64);
            $table->string('active_key', 64)->nullable()->unique();
            $table->string('direction', 10);
            $table->string('status', 30)->default('pending');
            $table->string('item_id', 120);
            $table->string('invoice_id', 120)->nullable();
            $table->string('schedule_id', 120)->nullable();
            $table->text('payment_url')->nullable();
            $table->timestamp('cycle_start');
            $table->timestamp('period_start');
            $table->timestamp('period_end');
            $table->timestamp('effective_at');
            $table->timestamp('request_started_at')->nullable();
            $table->timestamp('schedule_started_at')->nullable();
            $table->boolean('cancel_requested')->default(false);
            $table->unsignedInteger('boost_credit_cents')->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'idempotency_hash'], 'billing_change_idempotency');
        });
    }

    public function down(): void
    {
        if (DB::table('billing_plan_changes')->exists()) {
            throw new RuntimeException('Paid plan history must be retained; this migration cannot be rolled back after use.');
        }
        Schema::dropIfExists('billing_plan_changes');
        Schema::table('billing_paid_periods', function (Blueprint $table): void {
            if (DB::getDriver() !== 'sqlite') {
                $table->dropForeign(['catalog_id']);
            }
            $table->dropIndex(['parent_period_id']);
            $table->dropColumn(['catalog_id', 'parent_period_id', 'cycle_start']);
            $table->dropIndex('billing_service_period_lookup');
            $table->unique(['subscription_id', 'starts_at', 'ends_at'], 'billing_service_period');
        });
    }
};
