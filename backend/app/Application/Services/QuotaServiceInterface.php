<?php

namespace App\Application\Services;

interface QuotaServiceInterface
{
    public function remainingForAccount(int $accountId): array;
}

