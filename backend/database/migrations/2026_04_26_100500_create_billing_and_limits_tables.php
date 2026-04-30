<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 80)->unique();
            $table->string('name', 120);
            $table->unsignedInteger('hourly_limit');
            $table->unsignedInteger('monthly_limit');
            $table->unsignedSmallInteger('max_users')->default(5);
            $table->unsignedSmallInteger('max_domains')->default(3);
            $table->unsignedInteger('price_cents')->default(0);
            $table->string('currency', 8)->default('USD');
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->string('provider', 40)->default('stripe');
            $table->string('provider_subscription_id', 190)->nullable()->unique();
            $table->string('status', 32)->default('trialing')->index();
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->timestamps();
            $table->index(['account_id', 'status']);
        });

        Schema::create('payment_methods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 40)->default('stripe');
            $table->string('provider_payment_method_id', 190)->nullable();
            $table->string('brand', 40)->nullable();
            $table->string('last4', 4)->nullable();
            $table->unsignedTinyInteger('exp_month')->nullable();
            $table->unsignedSmallInteger('exp_year')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider_invoice_id', 190)->nullable()->unique();
            $table->unsignedInteger('amount_due')->default(0);
            $table->unsignedInteger('amount_paid')->default(0);
            $table->string('currency', 8)->default('USD');
            $table->string('status', 32)->default('open')->index();
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('hosted_invoice_url', 500)->nullable();
            $table->timestamps();
            $table->index(['account_id', 'status', 'issued_at']);
        });

        Schema::create('sending_limits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('hourly_limit');
            $table->unsignedInteger('monthly_limit');
            $table->unsignedInteger('per_minute_limit')->default(60);
            $table->unsignedInteger('burst_limit')->default(120);
            $table->string('override_reason', 255)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('set_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['account_id', 'created_at']);
        });

        Schema::create('usage_counters', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->string('metric', 80);
            $table->timestamp('period_start');
            $table->timestamp('period_end');
            $table->unsignedBigInteger('value')->default(0);
            $table->timestamps();
            $table->unique(['account_id', 'metric', 'period_start', 'period_end'], 'usage_counter_period_unique');
            $table->index(['account_id', 'metric']);
        });

        Schema::create('quota_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('ses_max_24h_send')->default(0);
            $table->unsignedBigInteger('ses_sent_last_24h')->default(0);
            $table->decimal('ses_max_send_rate', 12, 2)->default(0);
            $table->timestamp('fetched_at');
            $table->timestamps();
            $table->index(['account_id', 'fetched_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('quota_snapshots');
        Schema::dropIfExists('usage_counters');
        Schema::dropIfExists('sending_limits');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('payment_methods');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plans');
    }
};

