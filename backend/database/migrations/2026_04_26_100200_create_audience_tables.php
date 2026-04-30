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
        Schema::create('recipient_lists', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('description', 500)->nullable();
            $table->boolean('is_dynamic')->default(false);
            $table->json('filter_json')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['account_id', 'created_at']);
        });

        Schema::create('recipients', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('normalized_email');
            $table->string('first_name', 80)->nullable();
            $table->string('last_name', 80)->nullable();
            $table->json('attributes_json')->nullable();
            $table->string('status', 32)->default('active')->index();
            $table->string('source', 32)->default('manual');
            $table->timestamps();
            $table->unique(['account_id', 'normalized_email']);
            $table->index(['account_id', 'status', 'created_at']);
        });

        Schema::create('list_recipients', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipient_list_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recipient_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['recipient_list_id', 'recipient_id']);
        });

        Schema::create('subscribers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('normalized_email');
            $table->string('status', 32)->default('subscribed')->index();
            $table->timestamp('opt_in_at')->nullable();
            $table->string('opt_in_ip', 45)->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->json('tags_json')->nullable();
            $table->timestamps();
            $table->unique(['account_id', 'normalized_email']);
            $table->index(['account_id', 'status', 'created_at']);
        });

        Schema::create('leads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->string('email')->nullable();
            $table->string('name', 140)->nullable();
            $table->string('company', 140)->nullable();
            $table->unsignedInteger('score')->default(0);
            $table->string('stage', 40)->default('new');
            $table->string('status', 32)->default('active')->index();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('meta_json')->nullable();
            $table->timestamps();
            $table->index(['account_id', 'stage', 'created_at']);
        });

        Schema::create('imports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('file_path');
            $table->string('status', 32)->default('pending')->index();
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('processed_rows')->default(0);
            $table->unsignedInteger('failed_rows')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['account_id', 'status', 'created_at']);
        });

        Schema::create('import_rows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('import_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->json('payload_json')->nullable();
            $table->string('status', 32)->default('pending')->index();
            $table->string('error_message', 500)->nullable();
            $table->timestamps();
            $table->index(['import_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('import_rows');
        Schema::dropIfExists('imports');
        Schema::dropIfExists('leads');
        Schema::dropIfExists('subscribers');
        Schema::dropIfExists('list_recipients');
        Schema::dropIfExists('recipients');
        Schema::dropIfExists('recipient_lists');
    }
};

