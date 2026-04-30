<?php

namespace App\Infrastructure\Mail;

use App\Application\Services\EmailSenderInterface;
use App\Mail\CampaignMessageMailable;
use Illuminate\Support\Facades\Mail;

class SesEmailSender implements EmailSenderInterface
{
    public function send(array $payload): array
    {
        $mailer = (string) config('sendflow.mailer', config('mail.default', 'ses'));
        $start = microtime(true);

        Mail::mailer($mailer)
            ->to($payload['to_email'], $payload['to_name'] ?? null)
            ->send(new CampaignMessageMailable($payload));

        return [
            'accepted' => true,
            'provider' => 'ses',
            'provider_message_id' => null,
            'latency_ms' => (int) round((microtime(true) - $start) * 1000),
            'mailer' => $mailer,
        ];
    }
}

