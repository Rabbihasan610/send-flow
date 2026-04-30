<?php

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Models\EmailEvent;
use App\Models\EmailMessage;
use App\Models\SuppressionEntry;
use Illuminate\Support\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class SesWebhookController extends Controller
{
    public function handle(Request $request): JsonResponse
    {
        if (! $this->isWebhookAuthorized($request)) {
            return response()->json(['message' => 'Unauthorized webhook'], 401);
        }

        $payload = $request->all();
        $messageType = (string) ($payload['Type'] ?? $payload['type'] ?? '');

        if ($messageType === 'SubscriptionConfirmation') {
            Log::info('SES SNS subscription confirmation received', [
                'subscribe_url' => $payload['SubscribeURL'] ?? null,
            ]);

            return response()->json(['message' => 'Subscription confirmation received']);
        }

        if ($messageType !== 'Notification') {
            Log::warning('Unsupported SES webhook payload type', [
                'type' => $messageType,
                'payload' => $payload,
            ]);

            return response()->json(['message' => 'Webhook accepted']);
        }

        $message = json_decode((string) ($payload['Message'] ?? '{}'), true);
        if (! is_array($message)) {
            Log::warning('SES webhook message JSON could not be parsed', ['payload' => $payload]);

            return response()->json(['message' => 'Webhook accepted']);
        }

        $notificationType = mb_strtolower((string) ($message['notificationType'] ?? $message['eventType'] ?? 'unknown'));
        $providerMessageId = (string) data_get($message, 'mail.messageId', '');
        $publicId = $this->extractPublicId($message);
        $emailMessage = $this->findEmailMessage($providerMessageId, $publicId);

        if (! $emailMessage) {
            Log::warning('SES webhook ignored because email message could not be resolved', [
                'notification_type' => $notificationType,
                'provider_message_id' => $providerMessageId,
                'public_id' => $publicId,
            ]);

            return response()->json(['message' => 'Webhook accepted']);
        }

        if ($providerMessageId !== '' && empty($emailMessage->provider_message_id)) {
            $emailMessage->provider_message_id = $providerMessageId;
            $emailMessage->save();
        }

        $providerEventId = $this->resolveProviderEventId($message, $notificationType, $providerMessageId, $emailMessage->id);

        EmailEvent::query()->firstOrCreate(
            ['provider_event_id' => $providerEventId],
            [
                'account_id' => $emailMessage->account_id,
                'email_message_id' => $emailMessage->id,
                'event_type' => $notificationType,
                'event_time' => $this->resolveEventTime($message, $notificationType),
                'raw_payload_json' => $message,
                'processed_at' => now(),
            ],
        );

        $this->applyMessageStatusFromEvent($emailMessage, $notificationType, $message);
        $this->applySuppressionFromEvent($emailMessage, $notificationType);

        return response()->json(['message' => 'Webhook accepted']);
    }

    private function isWebhookAuthorized(Request $request): bool
    {
        $secret = (string) config('sendflow.ses.webhook_secret', '');
        if ($secret === '') {
            return true;
        }

        return hash_equals(
            $secret,
            (string) $request->header('X-Sendflow-Webhook-Secret', ''),
        );
    }

    private function extractPublicId(array $message): ?string
    {
        $headers = data_get($message, 'mail.headers', []);
        if (! is_array($headers)) {
            return null;
        }

        foreach ($headers as $header) {
            if (! is_array($header)) {
                continue;
            }

            $name = mb_strtolower((string) ($header['name'] ?? ''));
            if ($name === 'x-sendflow-public-id') {
                $value = trim((string) ($header['value'] ?? ''));

                return $value !== '' ? $value : null;
            }
        }

        return null;
    }

    private function findEmailMessage(string $providerMessageId, ?string $publicId): ?EmailMessage
    {
        if ($providerMessageId !== '') {
            $resolved = EmailMessage::query()
                ->where('provider_message_id', $providerMessageId)
                ->first();

            if ($resolved) {
                return $resolved;
            }
        }

        if ($publicId) {
            return EmailMessage::query()
                ->where('public_id', $publicId)
                ->first();
        }

        return null;
    }

    private function resolveProviderEventId(array $message, string $notificationType, string $providerMessageId, int $emailMessageId): string
    {
        $candidate = match ($notificationType) {
            'bounce' => (string) data_get($message, 'bounce.feedbackId', ''),
            'complaint' => (string) data_get($message, 'complaint.feedbackId', ''),
            default => '',
        };

        if ($candidate !== '') {
            return $candidate;
        }

        return hash('sha256', implode('|', [
            $notificationType,
            $providerMessageId,
            $emailMessageId,
            json_encode($message, JSON_UNESCAPED_SLASHES),
        ]));
    }

    private function resolveEventTime(array $message, string $notificationType): ?Carbon
    {
        $timeString = match ($notificationType) {
            'bounce' => (string) data_get($message, 'bounce.timestamp', ''),
            'complaint' => (string) data_get($message, 'complaint.timestamp', ''),
            'delivery' => (string) data_get($message, 'delivery.timestamp', ''),
            default => (string) data_get($message, 'mail.timestamp', ''),
        };

        if ($timeString === '') {
            return null;
        }

        try {
            return Carbon::parse($timeString);
        } catch (\Throwable) {
            return null;
        }
    }

    private function applyMessageStatusFromEvent(EmailMessage $emailMessage, string $notificationType, array $message): void
    {
        if ($notificationType === 'delivery') {
            $emailMessage->forceFill([
                'status' => 'delivered',
                'sent_at' => $emailMessage->sent_at ?? now(),
            ])->save();

            return;
        }

        if (in_array($notificationType, ['bounce', 'complaint', 'reject', 'deliverydelay'], true)) {
            $errorMessage = match ($notificationType) {
                'bounce' => (string) data_get($message, 'bounce.bounceType', 'SES bounce'),
                'complaint' => (string) data_get($message, 'complaint.complaintFeedbackType', 'SES complaint'),
                'reject' => 'SES rejected the message',
                'deliverydelay' => 'SES delivery delay notification',
                default => 'SES delivery failure',
            };

            $emailMessage->forceFill([
                'status' => 'failed',
                'failed_at' => now(),
                'last_error_code' => 'ses_'.str_replace(' ', '_', $notificationType),
                'last_error_message' => mb_substr($errorMessage, 0, 500),
            ])->save();
        }
    }

    private function applySuppressionFromEvent(EmailMessage $emailMessage, string $notificationType): void
    {
        if (! in_array($notificationType, ['bounce', 'complaint'], true)) {
            return;
        }

        SuppressionEntry::query()->updateOrCreate(
            [
                'account_id' => $emailMessage->account_id,
                'email' => $emailMessage->to_email,
            ],
            [
                'reason' => $notificationType,
                'source' => 'ses',
                'email_message_id' => $emailMessage->id,
                'added_at' => now(),
                'expires_at' => null,
            ],
        );
    }
}
