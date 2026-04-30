<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\MetaController;
use App\Http\Controllers\System\SystemController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', [SystemController::class, 'health']);
    Route::get('/ready', [SystemController::class, 'ready']);

    Route::post('/auth/register', [AuthController::class, 'register']);
    Route::post('/auth/login', [AuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);

        Route::get('/meta/roles', [MetaController::class, 'roles']);
        Route::get('/meta/permissions', [MetaController::class, 'permissions']);
        Route::get('/meta/plans', [MetaController::class, 'plans']);
    });

    require __DIR__.'/client.php';
    require __DIR__.'/admin.php';
    require __DIR__.'/webhook.php';
});
