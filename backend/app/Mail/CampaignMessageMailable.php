<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Symfony\Component\Mime\Email;

class CampaignMessageMailable extends Mailable
{
    public function __construct(
        private readonly array $payload,
    ) {
    }

    public function build(): self
    {
        $mail = $this->subject((string) $this->payload['subject'])
            ->from((string) $this->payload['from_email'], $this->payload['from_name'] ?? null)
            ->html((string) $this->payload['html_body']);

        if (! empty($this->payload['reply_to'])) {
            $mail->replyTo((string) $this->payload['reply_to']);
        }

        if (! empty($this->payload['text_body'])) {
            $mail->text('mail.raw_text', [
                'content' => (string) $this->payload['text_body'],
            ]);
        }

        $publicId = $this->payload['public_id'] ?? null;
        if (is_string($publicId) && $publicId !== '') {
            $mail->withSymfonyMessage(static function (Email $message) use ($publicId): void {
                $message->getHeaders()->addTextHeader('X-SendFlow-Public-Id', $publicId);
            });
        }

        return $mail;
    }
}

