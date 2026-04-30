<?php

namespace App\Http\Controllers\Client;

use App\Application\Services\QuotaServiceInterface;
use App\Http\Controllers\Controller;
use App\Models\DomainIdentity;
use App\Models\SendingLimit;
use App\Models\UsageCounter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    public function __construct(
        private readonly QuotaServiceInterface $quotaService,
    ) {
    }

    public function show(Request $request): JsonResponse
    {
        $account = $request->attributes->get('current_account');

        return response()->json([
            'account' => $account,
            'role' => $request->user()->roleNameInActiveAccount(),
            'domains' => DomainIdentity::query()
                ->where('account_id', $account->id)
                ->latest()
                ->limit(5)
                ->get(),
        ]);
    }

    public function limits(Request $request): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $quota = $this->quotaService->remainingForAccount($accountId);
        $limits = $quota['limits'] ?? [];

        return response()->json([
            'limits' => [
                'hourly_limit' => (int) ($limits['hourly_limit'] ?? 1000),
                'monthly_limit' => (int) ($limits['monthly_limit'] ?? 100000),
                'per_minute_limit' => (int) ($limits['per_minute_limit'] ?? 40),
                'burst_limit' => (int) ($limits['burst_limit'] ?? 80),
                'source' => $limits['source'] ?? 'config',
                'override_reason' => $limits['override_reason'] ?? null,
                'expires_at' => $limits['expires_at'] ?? null,
                'plan_code' => $limits['plan_code'] ?? null,
            ],
            'usage' => $quota['usage'] ?? [
                'minute_sent' => 0,
                'hourly_sent' => 0,
                'monthly_sent' => 0,
            ],
            'remaining' => $quota['remaining'] ?? [
                'minute' => 0,
                'hourly' => 0,
                'monthly' => 0,
            ],
        ]);
    }

    public function updateLimits(Request $request): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');

        $payload = $request->validate([
            'hourly_limit' => ['required', 'integer', 'min:1', 'max:100000000'],
            'monthly_limit' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'per_minute_limit' => ['required', 'integer', 'min:1', 'max:100000'],
            'burst_limit' => ['required', 'integer', 'min:1', 'max:100000'],
            'override_reason' => ['nullable', 'string', 'max:255'],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ]);

        if ((int) $payload['monthly_limit'] < (int) $payload['hourly_limit']) {
            return response()->json([
                'message' => 'Monthly limit must be greater than or equal to hourly limit.',
            ], 422);
        }

        if ((int) $payload['burst_limit'] < (int) $payload['per_minute_limit']) {
            return response()->json([
                'message' => 'Burst limit must be greater than or equal to per minute limit.',
            ], 422);
        }

        SendingLimit::query()->create([
            'account_id' => $accountId,
            'hourly_limit' => (int) $payload['hourly_limit'],
            'monthly_limit' => (int) $payload['monthly_limit'],
            'per_minute_limit' => (int) $payload['per_minute_limit'],
            'burst_limit' => (int) $payload['burst_limit'],
            'override_reason' => $payload['override_reason'] ?? null,
            'expires_at' => $payload['expires_at'] ?? null,
            'set_by' => $request->user()?->id,
        ]);

        $quota = $this->quotaService->remainingForAccount($accountId);
        $limits = $quota['limits'] ?? [];

        return response()->json([
            'message' => 'Sending limits updated',
            'limits' => [
                'hourly_limit' => (int) ($limits['hourly_limit'] ?? 1000),
                'monthly_limit' => (int) ($limits['monthly_limit'] ?? 100000),
                'per_minute_limit' => (int) ($limits['per_minute_limit'] ?? 40),
                'burst_limit' => (int) ($limits['burst_limit'] ?? 80),
                'source' => $limits['source'] ?? 'config',
                'override_reason' => $limits['override_reason'] ?? null,
                'expires_at' => $limits['expires_at'] ?? null,
            ],
            'remaining' => $quota['remaining'] ?? [
                'minute' => 0,
                'hourly' => 0,
                'monthly' => 0,
            ],
        ]);
    }

    public function usage(Request $request): JsonResponse
    {
        $accountId = $request->attributes->get('current_account_id');

        $usage = UsageCounter::query()
            ->where('account_id', $accountId)
            ->orderByDesc('period_start')
            ->limit(20)
            ->get();

        return response()->json(['usage' => $usage]);
    }
}
