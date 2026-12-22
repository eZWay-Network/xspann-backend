<?php

use Spark\Database\Schema\{Blueprint, Schema};

return new class {
    public function up(): void
    {
        Schema::table('email_campaigns', function (Blueprint $table): void {
            $table->string('kind', 20)->default('promotion');
            $table->string('segment', 64)->default('all');
        });
    }

    public function down(): void
    {
        if (query('email_campaigns')->where('kind', '!=', 'promotion')->orWhere('segment', '!=', 'all')->exists()) {
            throw new RuntimeException('Campaign history uses audience segments. Keep the segment columns.');
        }
        Schema::table('email_campaigns', function (Blueprint $table): void {
            $table->dropColumn(['kind', 'segment']);
        });
    }
};
