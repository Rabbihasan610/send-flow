<?php

namespace App\Application\Services;

interface UsageMeterInterface
{
    public function increment(int $accountId, string $metric, int $value = 1): void;
}

