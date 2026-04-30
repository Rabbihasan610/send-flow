<?php

namespace App\Jobs;

use App\Application\Services\EmailSenderInterface;
use App\Application\Services\RateLimiterServiceInterface;
use App\Application\Services\UsageMeterInterface;
use App\Models\EmailAttempt;
use App\Models\EmailMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RetryEmailMessageJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        private readonly int $emailMessageId,
        private readonly int $accountId,
    ) {
    }

    public function handle(
        EmailSenderInterface $emailSender,
        RateLimiterServiceInterface $rateLimiter,
        UsageMeterInterface $usageMeter,
    ): void {
        $message = EmailMessage::query()
            ->where('id', $this->emailMessageId)
            ->where('account_id', $this->accountId)
            ->first();

        if (! $message) {
            return;
        }

        if ($message->attempt_count >= $message->max_attempts) {
            return;
        }

        $attemptNo = (int) $message->attempt_count + 1;

        if (! $rateLimiter->canDispatch($message->account_id, 1)) {
            $this->markFailure($message, $attemptNo, 'rate_limit_exceeded', 'Sending limit reached for this account.');

            return;
        }

        try {
            $sendResult = $emailSender->send([
                'public_id' => $message->public_id,
                'to_email' => $message->to_email,
                'to_name' => $message->to_name,
                'subject' => $message->subject,
                'from_email' => $message->from_email,
                'from_name' => $message->from_name,
                'reply_to' => data_get($message->metadata_json ?? [], 'reply_to'),
                'html_body' => $message->html_body,
                'text_body' => $message->text_body,
                'metadata' => $message->metadata_json ?? [],
            ]);

            $message->forceFill([
                'status' => 'sent',
                'queued_at' => $message->queued_at ?? now(),
                'sent_at' => now(),
                'failed_at' => null,
                'attempt_count' => $attemptNo,
                'provider_message_id' => $sendResult['provider_message_id'] ?? $message->provider_message_id,
                'last_error_code' => null,
                'last_error_message' => null,
                'metadata_json' => array_merge($message->metadata_json ?? [], [
                    'delivery' => $sendResult,
                ]),
            ])->save();

            EmailAttempt::query()->create([
                'email_message_id' => $message->id,
                'attempt_no' => $attemptNo,
                'status' => 'sent',
                'provider_code' => null,
                'provider_response' => json_encode($sendResult, JSON_UNESCAPED_SLASHES),
                'latency_ms' => (int) ($sendResult['latency_ms'] ?? 0),
                'created_at' => now(),
            ]);

            $usageMeter->increment($message->account_id, 'emails_sent_minutely');
            $usageMeter->increment($message->account_id, 'emails_sent_hourly');
            $usageMeter->increment($message->account_id, 'emails_sent_monthly');
        } catch (\Throwable $exception) {
            $this->markFailure(
                $message,
                $attemptNo,
                class_basename($exception),
                mb_substr($exception->getMessage(), 0, 500),
            );
        }

        $this->syncCampaignCounters($message);
    }

    private function markFailure(EmailMessage $message, int $attemptNo, string $errorCode, string $errorMessage): void
    {
        $message->forceFill([
            'status' => 'failed',
            'failed_at' => now(),
            'attempt_count' => $attemptNo,
            'last_error_code' => $errorCode,
            'last_error_message' => $errorMessage,
        ])->save();

        EmailAttempt::query()->create([
            'email_message_id' => $message->id,
            'attempt_no' => $attemptNo,
            'status' => 'failed',
            'provider_code' => $errorCode,
            'provider_response' => $errorMessage,
            'latency_ms' => null,
            'created_at' => now(),
        ]);
    }

    private function syncCampaignCounters(EmailMessage $message): void
    {
        if (! $message->campaign_id || ! Schema::hasTable('campaigns')) {
            return;
        }

        $counts = DB::table('email_messages')
            ->where('campaign_id', $message->campaign_id)
            ->selectRaw('COUNT(*) as target_count')
            ->selectRaw("SUM(CASE WHEN status IN ('pending','queued') THEN 1 ELSE 0 END) as queued_count")
            ->selectRaw("SUM(CASE WHEN status IN ('sent','delivered') THEN 1 ELSE 0 END) as sent_count")
            ->selectRaw("SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed_count")
            ->first();

        if (! $counts) {
            return;
        }

        $targetCount = (int) $counts->target_count;
        $queuedCount = (int) $counts->queued_count;
        $sentCount = (int) $counts->sent_count;
        $failedCount = (int) $counts->failed_count;

        DB::table('campaigns')
            ->where('id', $message->campaign_id)
            ->update([
                'target_count' => $targetCount,
                'queued_count' => $queuedCount,
                'sent_count' => $sentCount,
                'failed_count' => $failedCount,
                'status' => $queuedCount > 0 ? 'sending' : ($sentCount > 0 ? 'completed' : 'failed'),
                'completed_at' => $queuedCount > 0 ? null : now(),
                'updated_at' => now(),
            ]);
    }
}

