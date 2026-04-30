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
        Schema::create('brand_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 120)->unique();
            $table->json('value');
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('theme_presets', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 80);
            $table->string('mode', 16)->index();
            $table->json('tokens');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('media_assets', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('disk', 32)->default('public');
            $table->string('path');
            $table->string('mime_type', 80)->nullable();
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('media_assets');
        Schema::dropIfExists('theme_presets');
        Schema::dropIfExists('brand_settings');
    }
};

