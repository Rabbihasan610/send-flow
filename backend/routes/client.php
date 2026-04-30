<?php

use App\Http\Controllers\Client\AccountController;
use App\Http\Controllers\Client\AccountSecurityController;
use App\Http\Controllers\Client\AudienceImportController;
use App\Http\Controllers\Client\BillingController;
use App\Http\Controllers\Client\CampaignAnalyticsController;
use App\Http\Controllers\Client\CampaignController;
use App\Http\Controllers\Client\ClientPanelController;
use App\Http\Controllers\Client\EmailLogController;
use App\Http\Controllers\Client\RecipientController;
use App\Http\Controllers\Client\SubscriberController;
use App\Http\Controllers\Client\TemplateController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'tenant'])->prefix('accounts/current')
    ->group(function (): void {
        Route::get('/panel/overview', [ClientPanelController::class, 'overview']);
        Route::get('/panel/deliverability', [ClientPanelController::class, 'deliverability']);
        Route::get('/panel/activity', [ClientPanelController::class, 'activity']);

        Route::get('/', [AccountController::class, 'show']);
        Route::get('/limits', [AccountController::class, 'limits']);
        Route::put('/limits', [AccountController::class, 'updateLimits']);
        Route::get('/usage', [AccountController::class, 'usage']);
        Route::get('/domain-identities', [AccountSecurityController::class, 'domainIdentities']);
        Route::post('/domain-identities', [AccountSecurityController::class, 'createDomainIdentity']);
        Route::get('/domain-identities/{domainIdentityId}/dns-records', [AccountSecurityController::class, 'domainDnsRecords']);
        Route::post('/domain-identities/{domainIdentityId}/verify', [AccountSecurityController::class, 'verifyDomainIdentity']);
        Route::get('/audit-logs', [AccountSecurityController::class, 'auditLogs']);
        Route::get('/api-keys', [AccountSecurityController::class, 'apiKeys']);
        Route::post('/api-keys', [AccountSecurityController::class, 'createApiKey']);
        Route::get('/analytics/campaigns/overview', [CampaignAnalyticsController::class, 'overview']);

        Route::get('/email-logs', [EmailLogController::class, 'index']);
        Route::get('/email-logs/{messageId}', [EmailLogController::class, 'show']);
        Route::post('/email-logs/{messageId}/retry', [EmailLogController::class, 'retry']);

        Route::get('/billing/summary', [BillingController::class, 'summary']);
        Route::get('/billing/payment-methods', [BillingController::class, 'paymentMethods']);
        Route::post('/billing/payment-methods', [BillingController::class, 'storePaymentMethod']);
        Route::post('/billing/payment-methods/{paymentMethodId}/default', [BillingController::class, 'setDefaultPaymentMethod']);
        Route::delete('/billing/payment-methods/{paymentMethodId}', [BillingController::class, 'deletePaymentMethod']);
        Route::post('/billing/subscription', [BillingController::class, 'upsertSubscription']);

        Route::get('/campaigns', [CampaignController::class, 'index']);
        Route::post('/campaigns', [CampaignController::class, 'store']);
        Route::get('/campaigns/{campaignId}', [CampaignController::class, 'show']);
        Route::get('/campaigns/{campaignId}/analytics', [CampaignAnalyticsController::class, 'campaign']);
        Route::put('/campaigns/{campaignId}', [CampaignController::class, 'update']);
        Route::delete('/campaigns/{campaignId}', [CampaignController::class, 'destroy']);
        Route::post('/campaigns/{campaignId}/schedule', [CampaignController::class, 'schedule']);
        Route::post('/campaigns/{campaignId}/send', [CampaignController::class, 'sendNow']);
        Route::post('/campaigns/{campaignId}/cancel', [CampaignController::class, 'cancel']);

        Route::get('/templates', [TemplateController::class, 'index']);
        Route::post('/templates', [TemplateController::class, 'store']);
        Route::get('/templates/{templateId}', [TemplateController::class, 'show']);
        Route::put('/templates/{templateId}', [TemplateController::class, 'update']);
        Route::delete('/templates/{templateId}', [TemplateController::class, 'destroy']);
        Route::post('/templates/{templateId}/status', [TemplateController::class, 'setStatus']);
        Route::get('/templates/{templateId}/versions', [TemplateController::class, 'versions']);
        Route::post('/templates/{templateId}/restore-version', [TemplateController::class, 'restoreVersion']);

        Route::get('/recipient-lists', [RecipientController::class, 'lists']);
        Route::post('/recipient-lists', [RecipientController::class, 'createList']);
        Route::put('/recipient-lists/{listId}', [RecipientController::class, 'updateList']);
        Route::delete('/recipient-lists/{listId}', [RecipientController::class, 'deleteList']);
        Route::post('/recipient-lists/{listId}/attach', [RecipientController::class, 'attachRecipients']);
        Route::post('/recipient-lists/{listId}/detach', [RecipientController::class, 'detachRecipients']);
        Route::get('/audience/imports', [AudienceImportController::class, 'index']);
        Route::post('/audience/imports/csv', [AudienceImportController::class, 'uploadCsv']);

        Route::get('/recipients', [RecipientController::class, 'index']);
        Route::post('/recipients', [RecipientController::class, 'store']);
        Route::get('/recipients/{recipientId}', [RecipientController::class, 'show']);
        Route::put('/recipients/{recipientId}', [RecipientController::class, 'update']);
        Route::delete('/recipients/{recipientId}', [RecipientController::class, 'destroy']);

        Route::get('/subscribers', [SubscriberController::class, 'index']);
        Route::post('/subscribers', [SubscriberController::class, 'store']);
        Route::get('/subscribers/{subscriberId}', [SubscriberController::class, 'show']);
        Route::put('/subscribers/{subscriberId}', [SubscriberController::class, 'update']);
        Route::post('/subscribers/{subscriberId}/unsubscribe', [SubscriberController::class, 'unsubscribe']);
        Route::post('/subscribers/{subscriberId}/resubscribe', [SubscriberController::class, 'resubscribe']);
        Route::delete('/subscribers/{subscriberId}', [SubscriberController::class, 'destroy']);
    });
