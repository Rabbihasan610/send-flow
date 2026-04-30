<?php

namespace App\Application\Services;

interface EmailSenderInterface
{
    public function send(array $payload): array;
}

