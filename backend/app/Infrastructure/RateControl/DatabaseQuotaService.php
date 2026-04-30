<?php

namespace App\Infrastructure\RateControl;

use App\Application\Services\QuotaServiceInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DatabaseQuotaService implements QuotaServiceInterface
{
    public function __construct(
        private readonly AccountSendingLimitResolver $limitResolver,
    ) {
    }

    public function remainingForAccount(int $accountId): array
    {
        $limits = $this->limitResolver->resolve($accountId);

        $usage = [
            'minute_sent' => $this->currentCounterValue($accountId, 'emails_sent_minutely'),
            'hourly_sent' => $this->currentCounterValue($accountId, 'emails_sent_hourly'),
            'monthly_sent' => $this->currentCounterValue($accountId, 'emails_sent_monthly'),
        ];

        return [
            'limits' => $limits,
            'usage' => $usage,
            'remaining' => [
                'minute' => max(0, (int) $limits['per_minute_limit'] - $usage['minute_sent']),
                'hourly' => max(0, (int) $limits['hourly_limit'] - $usage['hourly_sent']),
                'monthly' => max(0, (int) $limits['monthly_limit'] - $usage['monthly_sent']),
            ],
        ];
    }

    private function currentCounterValue(int $accountId, string $metric): int
    {
        if (! Schema::hasTable('usage_counters')) {
            return 0;
        }

        [$periodStart, $periodEnd] = $this->resolvePeriod($metric);

        return (int) (DB::table('usage_counters')
            ->where('account_id', $accountId)
            ->where('metric', $metric)
            ->where('period_start', $periodStart)
            ->where('period_end', $periodEnd)
            ->value('value') ?? 0);
    }

    /**
     * @return array{0:\Illuminate\Support\Carbon,1:\Illuminate\Support\Carbon}
     */
    private function resolvePeriod(string $metric): array
    {
        $now = now();

        return match ($metric) {
            'emails_sent_minutely' => [$now->copy()->startOfMinute(), $now->copy()->endOfMinute()],
            'emails_sent_hourly' => [$now->copy()->startOfHour(), $now->copy()->endOfHour()],
            'emails_sent_monthly' => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
            default => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
        };
    }
}

