<?php

namespace App\Infrastructure\RateControl;

use App\Application\Services\UsageMeterInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DatabaseUsageMeter implements UsageMeterInterface
{
    public function increment(int $accountId, string $metric, int $value = 1): void
    {
        if ($value <= 0 || ! Schema::hasTable('usage_counters')) {
            return;
        }

        [$periodStart, $periodEnd] = $this->resolvePeriod($metric);

        DB::transaction(function () use ($accountId, $metric, $periodStart, $periodEnd, $value): void {
            $existing = DB::table('usage_counters')
                ->where('account_id', $accountId)
                ->where('metric', $metric)
                ->where('period_start', $periodStart)
                ->where('period_end', $periodEnd)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                DB::table('usage_counters')
                    ->where('id', $existing->id)
                    ->update([
                        'value' => ((int) $existing->value) + $value,
                        'updated_at' => now(),
                    ]);

                return;
            }

            DB::table('usage_counters')->insert([
                'account_id' => $accountId,
                'metric' => $metric,
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'value' => $value,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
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

