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
        Schema::create('campaigns', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->string('name', 180);
            $table->string('type', 32)->default('bulk')->index();
            $table->foreignId('email_template_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject_override')->nullable();
            $table->string('from_name', 160)->nullable();
            $table->string('from_email', 190);
            $table->string('reply_to', 190)->nullable();
            $table->string('status', 32)->default('draft')->index();
            $table->timestamp('scheduled_at')->nullable()->index();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedInteger('target_count')->default(0);
            $table->unsignedInteger('queued_count')->default(0);
            $table->unsignedInteger('sent_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['account_id', 'status', 'created_at']);
        });

        Schema::create('campaign_targets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recipient_list_id')->nullable()->constrained()->nullOnDelete();
            $table->json('segment_filter_json')->nullable();
            $table->timestamps();
        });

        Schema::create('campaign_jobs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('batch_no')->default(1);
            $table->string('status', 32)->default('pending')->index();
            $table->unsignedInteger('queued_count')->default(0);
            $table->unsignedInteger('sent_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->timestamp('reserved_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['account_id', 'status', 'created_at']);
        });

        Schema::create('email_messages', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('recipient_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('subscriber_id')->nullable()->constrained()->nullOnDelete();
            $table->string('to_email', 190);
            $table->string('to_name', 160)->nullable();
            $table->string('subject');
            $table->string('from_email', 190);
            $table->string('from_name', 160)->nullable();
            $table->longText('html_body');
            $table->longText('text_body')->nullable();
            $table->string('provider', 40)->default('ses');
            $table->string('provider_message_id', 200)->nullable()->index();
            $table->string('idempotency_key', 190)->unique();
            $table->string('status', 32)->default('pending')->index();
            $table->timestamp('scheduled_at')->nullable()->index();
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->unsignedTinyInteger('attempt_count')->default(0);
            $table->unsignedTinyInteger('max_attempts')->default(3);
            $table->string('last_error_code', 120)->nullable();
            $table->string('last_error_message', 500)->nullable();
            $table->json('metadata_json')->nullable();
            $table->timestamps();
            $table->index(['account_id', 'status', 'created_at']);
        });

        Schema::create('email_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('email_message_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('attempt_no');
            $table->string('status', 32)->index();
            $table->string('provider_code', 120)->nullable();
            $table->longText('provider_response')->nullable();
            $table->unsignedInteger('latency_ms')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['email_message_id', 'attempt_no']);
        });

        Schema::create('email_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('email_message_id')->constrained()->cascadeOnDelete();
            $table->string('provider_event_id', 190)->unique();
            $table->string('event_type', 60)->index();
            $table->timestamp('event_time')->nullable();
            $table->json('raw_payload_json');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->index(['account_id', 'event_type', 'event_time']);
        });

        Schema::create('suppression_list', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->string('email', 190);
            $table->string('reason', 80);
            $table->string('source', 40)->default('system');
            $table->foreignId('email_message_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('added_at')->useCurrent();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->unique(['account_id', 'email']);
            $table->index(['account_id', 'reason', 'added_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('suppression_list');
        Schema::dropIfExists('email_events');
        Schema::dropIfExists('email_attempts');
        Schema::dropIfExists('email_messages');
        Schema::dropIfExists('campaign_jobs');
        Schema::dropIfExists('campaign_targets');
        Schema::dropIfExists('campaigns');
    }
};

