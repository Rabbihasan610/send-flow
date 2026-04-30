<?php

namespace App\Infrastructure\RateControl;

use App\Application\Services\QuotaServiceInterface;
use App\Application\Services\RateLimiterServiceInterface;

class DatabaseRateLimiterService implements RateLimiterServiceInterface
{
    public function __construct(
        private readonly QuotaServiceInterface $quotaService,
    ) {
    }

    public function canDispatch(int $accountId, int $messages = 1): bool
    {
        if ($messages <= 0) {
            return true;
        }

        $quota = $this->quotaService->remainingForAccount($accountId);
        $limits = $quota['limits'] ?? [];
        $remaining = $quota['remaining'] ?? [];

        $burstLimit = (int) ($limits['burst_limit'] ?? 0);
        if ($burstLimit > 0 && $messages > $burstLimit) {
            return false;
        }

        return
            (int) ($remaining['minute'] ?? 0) >= $messages &&
            (int) ($remaining['hourly'] ?? 0) >= $messages &&
            (int) ($remaining['monthly'] ?? 0) >= $messages;
    }
}

