<?php

use Spark\Database\Schema\{Blueprint, Schema};

return new class {
    public function up(): void
    {
        Schema::create('email_templates', function (Blueprint $table): void {
            $table->string('slug', 40)->primary();
            $table->string('name');
            $table->string('subject');
            $table->text('html_body');
            $table->text('text_body');
            $table->boolean('enabled')->default(true);
            $table->integer('version')->default(1);
        });
        foreach ([
            'verify' => 'Verify your email address',
            'reset' => 'Reset your password',
            'deletion' => 'Confirm your XPN Social account deletion',
            'promotion' => 'News from {{app.name}}',
        ] as $slug => $subject) {
            $body = $slug === 'promotion' ? 'Here is what’s new at {{app.name}}.' : '{{message}}';
            query('email_templates')->insert([
                'slug' => $slug, 'name' => $slug === 'promotion' ? 'Promotional newsletter' : $subject,
                'subject' => $subject, 'html_body' => "<p>Hello {{member.name}},</p>$body",
                'text_body' => "Hello {{member.name}},\n\n$body",
            ]);
        }
        Schema::create('email_transport', function (Blueprint $table): void {
            $table->id();
            $table->text('configuration');
            $table->integer('version');
        });
        Schema::create('email_subscriptions', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unique('user_id');
            $table->string('token', 64)->unique();
            $table->timestamp('created_at');
        });
        Schema::create('email_campaigns', function (Blueprint $table): void {
            $table->id();
            $table->string('request_key', 64)->unique();
            $table->string('subject');
            $table->text('html_body');
            $table->text('text_body');
            $table->timestamp('created_at');
        });
        Schema::create('email_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campaign_id')->constrained('email_campaigns')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('subscription_token', 64);
            $table->timestamp('claimed_at')->nullable();
            $table->string('status', 20)->default('queued')->index();
            $table->unique(['campaign_id', 'user_id']);
        });
    }

    public function down(): void
    {
        foreach (['email_deliveries', 'email_campaigns', 'email_subscriptions', 'email_transport', 'email_templates'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
