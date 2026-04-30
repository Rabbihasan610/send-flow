<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\PaymentMethod;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class BillingController extends Controller
{
    public function summary(Request $request): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');

        $subscription = Subscription::query()
            ->with('plan')
            ->where('account_id', $accountId)
            ->orderByDesc('id')
            ->first();

        $paymentMethods = PaymentMethod::query()
            ->where('account_id', $accountId)
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->get();

        $invoices = Invoice::query()
            ->where('account_id', $accountId)
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        return response()->json([
            'subscription' => $subscription,
            'plan' => $subscription?->plan,
            'payment_methods' => $paymentMethods,
            'invoices' => $invoices,
        ]);
    }

    public function paymentMethods(Request $request): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');

        $paymentMethods = PaymentMethod::query()
            ->where('account_id', $accountId)
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->get();

        return response()->json(['payment_methods' => $paymentMethods]);
    }

    public function storePaymentMethod(Request $request): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');

        $payload = $request->validate([
            'provider' => ['nullable', 'string', 'max:40'],
            'provider_payment_method_id' => ['nullable', 'string', 'max:190'],
            'brand' => ['nullable', 'string', 'max:40'],
            'last4' => ['nullable', 'digits:4'],
            'exp_month' => ['nullable', 'integer', 'between:1,12'],
            'exp_year' => ['nullable', 'integer', 'between:2020,2200'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        $shouldBeDefault = (bool) ($payload['is_default'] ?? false);
        $existingCount = PaymentMethod::query()->where('account_id', $accountId)->count();

        if ($existingCount === 0) {
            $shouldBeDefault = true;
        }

        if ($shouldBeDefault) {
            PaymentMethod::query()
                ->where('account_id', $accountId)
                ->update(['is_default' => false]);
        }

        $method = PaymentMethod::query()->create([
            'account_id' => $accountId,
            'provider' => $payload['provider'] ?? 'stripe',
            'provider_payment_method_id' => $payload['provider_payment_method_id'] ?? 'pm_'.Str::lower(Str::random(24)),
            'brand' => $payload['brand'] ?? 'card',
            'last4' => $payload['last4'] ?? null,
            'exp_month' => $payload['exp_month'] ?? null,
            'exp_year' => $payload['exp_year'] ?? null,
            'is_default' => $shouldBeDefault,
        ]);

        return response()->json([
            'message' => 'Payment method added',
            'payment_method' => $method,
        ], 201);
    }

    public function setDefaultPaymentMethod(Request $request, int $paymentMethodId): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');

        $method = PaymentMethod::query()
            ->where('account_id', $accountId)
            ->where('id', $paymentMethodId)
            ->firstOrFail();

        PaymentMethod::query()
            ->where('account_id', $accountId)
            ->update(['is_default' => false]);

        $method->forceFill(['is_default' => true])->save();

        return response()->json([
            'message' => 'Default payment method updated',
            'payment_method' => $method->fresh(),
        ]);
    }

    public function deletePaymentMethod(Request $request, int $paymentMethodId): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');

        $method = PaymentMethod::query()
            ->where('account_id', $accountId)
            ->where('id', $paymentMethodId)
            ->firstOrFail();

        $wasDefault = (bool) $method->is_default;
        $method->delete();

        if ($wasDefault) {
            $replacement = PaymentMethod::query()
                ->where('account_id', $accountId)
                ->orderByDesc('id')
                ->first();

            if ($replacement) {
                $replacement->forceFill(['is_default' => true])->save();
            }
        }

        return response()->json(['message' => 'Payment method removed']);
    }

    public function upsertSubscription(Request $request): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');

        $payload = $request->validate([
            'plan_code' => ['required', 'string', 'max:80'],
            'provider' => ['nullable', 'string', 'max:40'],
            'provider_subscription_id' => ['nullable', 'string', 'max:190'],
            'status' => ['nullable', 'string', 'in:trialing,active,past_due,canceled'],
            'current_period_start' => ['nullable', 'date'],
            'current_period_end' => ['nullable', 'date'],
            'cancel_at_period_end' => ['nullable', 'boolean'],
        ]);

        $plan = Plan::query()
            ->where('code', $payload['plan_code'])
            ->where('is_active', true)
            ->firstOrFail();

        $subscription = Subscription::query()
            ->where('account_id', $accountId)
            ->orderByDesc('id')
            ->first();

        if (! $subscription) {
            $subscription = Subscription::query()->create([
                'account_id' => $accountId,
                'plan_id' => $plan->id,
                'provider' => $payload['provider'] ?? 'stripe',
                'provider_subscription_id' => $payload['provider_subscription_id'] ?? 'sub_'.Str::lower(Str::random(24)),
                'status' => $payload['status'] ?? 'active',
                'current_period_start' => $payload['current_period_start'] ?? now(),
                'current_period_end' => $payload['current_period_end'] ?? now()->addMonth(),
                'cancel_at_period_end' => (bool) ($payload['cancel_at_period_end'] ?? false),
            ]);
        } else {
            $subscription->forceFill([
                'plan_id' => $plan->id,
                'provider' => $payload['provider'] ?? $subscription->provider,
                'provider_subscription_id' => $payload['provider_subscription_id'] ?? $subscription->provider_subscription_id,
                'status' => $payload['status'] ?? $subscription->status,
                'current_period_start' => $payload['current_period_start'] ?? $subscription->current_period_start,
                'current_period_end' => $payload['current_period_end'] ?? $subscription->current_period_end,
                'cancel_at_period_end' => (bool) ($payload['cancel_at_period_end'] ?? $subscription->cancel_at_period_end),
            ])->save();
        }

        return response()->json([
            'message' => 'Subscription updated',
            'subscription' => $subscription->fresh()->load('plan'),
        ]);
    }
}

