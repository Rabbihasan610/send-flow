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
        Schema::table('users', function (Blueprint $table): void {
            $table->ulid('public_id')->nullable()->after('id');
            $table->string('status', 32)->default('active')->after('password');
            $table->foreignId('active_account_id')->nullable()->after('status')->constrained('accounts')->nullOnDelete();
            $table->timestamp('last_login_at')->nullable()->after('active_account_id');
            $table->index(['status', 'created_at']);
            $table->unique('public_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('active_account_id');
            $table->dropIndex(['status', 'created_at']);
            $table->dropUnique(['public_id']);
            $table->dropColumn(['public_id', 'status', 'last_login_at']);
        });
    }
};
