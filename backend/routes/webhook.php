<?php

use App\Http\Controllers\Webhook\SesWebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('webhooks')->group(function (): void {
    Route::post('/ses', [SesWebhookController::class, 'handle']);
});

