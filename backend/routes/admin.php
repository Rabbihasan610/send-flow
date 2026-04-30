<?php

use App\Http\Controllers\Admin\BrandingController;
use App\Http\Controllers\Admin\AdminDashboardController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'tenant', 'role:super_admin,admin'])
    ->prefix('admin')
    ->group(function (): void {
        Route::get('/dashboard/overview', [AdminDashboardController::class, 'overview']);
        Route::get('/dashboard/activity', [AdminDashboardController::class, 'activity']);
        Route::get('/dashboard/health', [AdminDashboardController::class, 'health']);

        Route::get('/branding', [BrandingController::class, 'show']);
        Route::put('/branding', [BrandingController::class, 'update']);
    });
