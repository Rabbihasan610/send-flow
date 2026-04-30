<?php

namespace App\Application\Services;

interface RateLimiterServiceInterface
{
    public function canDispatch(int $accountId, int $messages = 1): bool;
}

