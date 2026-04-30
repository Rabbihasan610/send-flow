<?php

namespace App\Jobs;

use App\Application\Services\EmailSenderInterface;
use App\Application\Services\RateLimiterServiceInterface;
use App\Application\Services\UsageMeterInterface;
use App\Models\Campaign;
use App\Models\EmailAttempt;
use App\Models\EmailMessage;
use App\Models\EmailTemplate;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ProcessCampaignSendJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        private readonly int $campaignId,
        private readonly int $accountId,
    ) {
    }

    public function handle(
        EmailSenderInterface $emailSender,
        RateLimiterServiceInterface $rateLimiter,
        UsageMeterInterface $usageMeter,
    ): void {
        $campaign = Campaign::query()
            ->where('id', $this->campaignId)
            ->where('account_id', $this->accountId)
            ->first();

        if (! $campaign) {
            return;
        }

        if (! in_array($campaign->status, ['queued', 'sending'], true)) {
            return;
        }

        $template = $this->resolveTemplate($campaign);
        if (! $template) {
            $campaign->forceFill([
                'status' => 'failed',
                'completed_at' => now(),
            ])->save();

            $this->markCampaignJob($campaign->id, 'failed', 0, 0);

            return;
        }

        $recipients = $this->resolveRecipients($campaign->id, $campaign->account_id);
        $targetCount = count($recipients);

        $campaign->forceFill([
            'status' => 'sending',
            'started_at' => $campaign->started_at ?? now(),
            'target_count' => $targetCount,
            'queued_count' => $targetCount,
        ])->save();

        if ($targetCount === 0) {
            $campaign->forceFill([
                'status' => 'completed',
                'completed_at' => now(),
                'sent_count' => 0,
                'failed_count' => 0,
            ])->save();

            $this->markCampaignJob($campaign->id, 'completed', 0, 0);

            return;
        }

        $sentCount = 0;
        $failedCount = 0;

        foreach ($recipients as $recipient) {
            $templateContext = [
                'first_name' => $recipient->first_name ?? '',
                'last_name' => $recipient->last_name ?? '',
                'email' => $recipient->email,
            ];

            $message = EmailMessage::query()->create([
                'account_id' => $campaign->account_id,
                'campaign_id' => $campaign->id,
                'recipient_id' => $recipient->id,
                'to_email' => $recipient->email,
                'to_name' => trim(($recipient->first_name ?? '').' '.($recipient->last_name ?? '')) ?: null,
                'subject' => $this->renderTemplate((string) ($campaign->subject_override ?: $template->subject), $templateContext),
                'from_email' => $campaign->from_email ?: $template->from_email,
                'from_name' => $campaign->from_name ?: $template->from_name,
                'html_body' => $this->renderTemplate($template->html_body, $templateContext),
                'text_body' => $template->text_body
                    ? $this->renderTemplate($template->text_body, $templateContext)
                    : null,
                'provider' => 'ses',
                'idempotency_key' => hash('sha256', implode('|', [
                    $campaign->account_id,
                    $campaign->id,
                    $recipient->id,
                    (string) Str::uuid(),
                ])),
                'status' => 'pending',
                'queued_at' => now(),
                'metadata_json' => [
                    'campaign_id' => $campaign->id,
                    'recipient_id' => $recipient->id,
                    'reply_to' => $campaign->reply_to,
                ],
            ]);

            if (! $rateLimiter->canDispatch($campaign->account_id, 1)) {
                $attemptNo = (int) $message->attempt_count + 1;

                $message->forceFill([
                    'status' => 'failed',
                    'failed_at' => now(),
                    'attempt_count' => $attemptNo,
                    'last_error_code' => 'rate_limit_exceeded',
                    'last_error_message' => 'Sending limit reached for this account. Retry in the next quota window.',
                ])->save();

                EmailAttempt::query()->create([
                    'email_message_id' => $message->id,
                    'attempt_no' => $attemptNo,
                    'status' => 'failed',
                    'provider_code' => 'rate_limit_exceeded',
                    'provider_response' => 'Sending limit reached for this account.',
                    'latency_ms' => null,
                    'created_at' => now(),
                ]);

                $failedCount++;

                continue;
            }

            try {
                $sendResult = $emailSender->send([
                    'public_id' => $message->public_id,
                    'to_email' => $message->to_email,
                    'to_name' => $message->to_name,
                    'subject' => $message->subject,
                    'from_email' => $message->from_email,
                    'from_name' => $message->from_name,
                    'reply_to' => $campaign->reply_to,
                    'html_body' => $message->html_body,
                    'text_body' => $message->text_body,
                    'metadata' => $message->metadata_json ?? [],
                ]);

                $message->forceFill([
                    'status' => 'sent',
                    'sent_at' => now(),
                    'attempt_count' => $message->attempt_count + 1,
                    'provider_message_id' => $sendResult['provider_message_id'] ?? null,
                    'metadata_json' => array_merge($message->metadata_json ?? [], [
                        'delivery' => $sendResult,
                    ]),
                ])->save();

                EmailAttempt::query()->create([
                    'email_message_id' => $message->id,
                    'attempt_no' => (int) $message->attempt_count,
                    'status' => 'sent',
                    'provider_code' => null,
                    'provider_response' => json_encode($sendResult, JSON_UNESCAPED_SLASHES),
                    'latency_ms' => (int) ($sendResult['latency_ms'] ?? 0),
                    'created_at' => now(),
                ]);

                $usageMeter->increment($campaign->account_id, 'emails_sent_minutely');
                $usageMeter->increment($campaign->account_id, 'emails_sent_hourly');
                $usageMeter->increment($campaign->account_id, 'emails_sent_monthly');

                $sentCount++;
            } catch (\Throwable $exception) {
                $errorCode = class_basename($exception);
                $errorMessage = mb_substr($exception->getMessage(), 0, 500);

                $message->forceFill([
                    'status' => 'failed',
                    'failed_at' => now(),
                    'attempt_count' => $message->attempt_count + 1,
                    'last_error_code' => $errorCode,
                    'last_error_message' => $errorMessage,
                ])->save();

                EmailAttempt::query()->create([
                    'email_message_id' => $message->id,
                    'attempt_no' => (int) $message->attempt_count,
                    'status' => 'failed',
                    'provider_code' => $errorCode,
                    'provider_response' => $errorMessage,
                    'latency_ms' => null,
                    'created_at' => now(),
                ]);

                $failedCount++;
            }
        }

        $campaign->forceFill([
            'status' => $failedCount > 0 && $sentCount === 0 ? 'failed' : 'completed',
            'completed_at' => now(),
            'sent_count' => $sentCount,
            'failed_count' => $failedCount,
        ])->save();

        $this->markCampaignJob(
            $campaign->id,
            $failedCount > 0 && $sentCount === 0 ? 'failed' : 'completed',
            $sentCount,
            $failedCount,
        );
    }

    private function resolveTemplate(Campaign $campaign): ?EmailTemplate
    {
        if (! $campaign->email_template_id) {
            return null;
        }

        return EmailTemplate::query()
            ->where('account_id', $campaign->account_id)
            ->where('id', $campaign->email_template_id)
            ->where('is_active', true)
            ->first();
    }

    /**
     * @return array<int, object{id:int,email:string,first_name:?string,last_name:?string}>
     */
    private function resolveRecipients(int $campaignId, int $accountId): array
    {
        $now = now();

        return DB::table('campaign_targets as targets')
            ->join('list_recipients as list_recipients', 'list_recipients.recipient_list_id', '=', 'targets.recipient_list_id')
            ->join('recipients as recipients', 'recipients.id', '=', 'list_recipients.recipient_id')
            ->leftJoin('suppression_list as suppression', function ($join) use ($accountId, $now): void {
                $join->on('suppression.email', '=', 'recipients.email')
                    ->where('suppression.account_id', '=', $accountId)
                    ->where(function ($query) use ($now): void {
                        $query->whereNull('suppression.expires_at')
                            ->orWhere('suppression.expires_at', '>', $now);
                    });
            })
            ->where('targets.campaign_id', $campaignId)
            ->where('recipients.account_id', $accountId)
            ->where('recipients.status', 'active')
            ->whereNull('suppression.id')
            ->select([
                'recipients.id',
                'recipients.email',
                'recipients.first_name',
                'recipients.last_name',
            ])
            ->distinct()
            ->get()
            ->all();
    }

    private function renderTemplate(string $template, array $context): string
    {
        return (string) preg_replace_callback('/{{\s*([a-zA-Z0-9_]+)\s*}}/', static function (array $matches) use ($context): string {
            $key = $matches[1];

            return (string) ($context[$key] ?? '');
        }, $template);
    }

    private function markCampaignJob(int $campaignId, string $status, int $sentCount, int $failedCount): void
    {
        if (! Schema::hasTable('campaign_jobs')) {
            return;
        }

        DB::table('campaign_jobs')
            ->where('campaign_id', $campaignId)
            ->whereIn('status', ['pending', 'running'])
            ->update([
                'status' => $status,
                'sent_count' => $sentCount,
                'failed_count' => $failedCount,
                'started_at' => now(),
                'finished_at' => now(),
                'updated_at' => now(),
            ]);
    }
}
