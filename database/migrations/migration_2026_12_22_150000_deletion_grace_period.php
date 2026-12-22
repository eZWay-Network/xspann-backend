<?php

use Spark\Database\Schema\{Blueprint, Schema};

return new class {
    public function up(): void
    {
        Schema::table('privacy_requests', function (Blueprint $table): void {
            $table->timestamp('delete_at')->nullable();
            $table->string('prior_status', 20)->nullable();
            $table->timestamp('reminder_queued_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->index(['status', 'delete_at']);
        });
    }

    public function down(): void
    {
        if (query('privacy_requests')->whereIn('status', ['scheduled', 'cancelled'])->exists()) {
            throw new RuntimeException('Keep the deletion schedule and cancellation history.');
        }
        Schema::table('privacy_requests', function (Blueprint $table): void {
            $table->dropIndex(['status', 'delete_at']);
            $table->dropColumn(['delete_at', 'prior_status', 'reminder_queued_at', 'cancelled_at']);
        });
    }
};
