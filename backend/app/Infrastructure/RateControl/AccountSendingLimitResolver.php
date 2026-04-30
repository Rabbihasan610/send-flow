<?php

namespace App\Infrastructure\RateControl;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AccountSendingLimitResolver
{
    public function resolve(int $accountId): array
    {
        $defaults = $this->defaultLimits();

        if (! Schema::hasTable('sending_limits')) {
            return $defaults + ['source' => 'config'];
        }

        $now = now();

        $override = DB::table('sending_limits')
            ->where('account_id', $accountId)
            ->where(function ($query) use ($now): void {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', $now);
            })
            ->orderByDesc('id')
            ->first();

        if ($override) {
            return [
                'hourly_limit' => (int) $override->hourly_limit,
                'monthly_limit' => (int) $override->monthly_limit,
                'per_minute_limit' => (int) $override->per_minute_limit,
                'burst_limit' => (int) $override->burst_limit,
                'source' => 'override',
                'override_reason' => $override->override_reason,
                'expires_at' => $override->expires_at,
            ];
        }

        if (Schema::hasTable('subscriptions') && Schema::hasTable('plans')) {
            $subscriptionPlan = DB::table('subscriptions as subscriptions')
                ->join('plans as plans', 'plans.id', '=', 'subscriptions.plan_id')
                ->where('subscriptions.account_id', $accountId)
                ->whereIn('subscriptions.status', ['trialing', 'active', 'past_due'])
                ->orderByDesc('subscriptions.id')
                ->select([
                    'plans.code as plan_code',
                    'plans.hourly_limit',
                    'plans.monthly_limit',
                ])
                ->first();

            if ($subscriptionPlan) {
                $perMinute = (int) config('sendflow.default_limits.per_minute', 40);

                return [
                    'hourly_limit' => (int) $subscriptionPlan->hourly_limit,
                    'monthly_limit' => (int) $subscriptionPlan->monthly_limit,
                    'per_minute_limit' => $perMinute,
                    'burst_limit' => max($perMinute * 2, $perMinute),
                    'source' => 'plan',
                    'plan_code' => $subscriptionPlan->plan_code,
                ];
            }
        }

        return $defaults + ['source' => 'config'];
    }

    private function defaultLimits(): array
    {
        $hourly = (int) config('sendflow.default_limits.hourly', 1000);
        $monthly = (int) config('sendflow.default_limits.monthly', 100000);
        $perMinute = (int) config('sendflow.default_limits.per_minute', 40);

        return [
            'hourly_limit' => $hourly,
            'monthly_limit' => $monthly,
            'per_minute_limit' => $perMinute,
            'burst_limit' => max($perMinute * 2, $perMinute),
        ];
    }
}

