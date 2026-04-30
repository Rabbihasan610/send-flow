<?php

namespace Tests\Feature\Sending;

use App\Jobs\ProcessCampaignSendJob;
use App\Mail\CampaignMessageMailable;
use App\Models\Campaign;
use App\Models\EmailMessage;
use App\Models\EmailTemplate;
use App\Models\Recipient;
use App\Models\RecipientList;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tests\TestCase;

#[RequiresPhpExtension('pdo_sqlite')]
class AmazonSesIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_campaign_send_now_dispatches_pipeline_and_persists_message_attempts(): void
    {
        Mail::fake();

        [$token, $user] = $this->registerAndAuthenticate('ses-campaign-send@example.com');
        $accountId = (int) $user->active_account_id;

        $template = EmailTemplate::query()->create([
            'account_id' => $accountId,
            'name' => 'Promo Template',
            'category' => 'promotion',
            'subject' => 'Hello {{first_name}}',
            'from_name' => 'SendPilot',
            'from_email' => 'campaigns@sendpilot.local',
            'html_body' => '<h1>Hello {{first_name}}</h1><p>Offer for {{email}}</p>',
            'text_body' => 'Hello {{first_name}} - Offer for {{email}}',
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        $list = RecipientList::query()->create([
            'account_id' => $accountId,
            'name' => 'VIP',
            'created_by' => $user->id,
        ]);

        $recipient = Recipient::query()->create([
            'account_id' => $accountId,
            'email' => 'vip@example.com',
            'normalized_email' => 'vip@example.com',
            'first_name' => 'VIP',
            'last_name' => 'User',
            'status' => 'active',
            'source' => 'manual',
        ]);

        $list->recipients()->attach($recipient->id);

        $campaign = Campaign::query()->create([
            'account_id' => $accountId,
            'name' => 'SES Launch',
            'type' => 'bulk',
            'email_template_id' => $template->id,
            'from_email' => 'campaigns@sendpilot.local',
            'from_name' => 'SendPilot',
            'status' => 'draft',
            'created_by' => $user->id,
        ]);

        DB::table('campaign_targets')->insert([
            'campaign_id' => $campaign->id,
            'recipient_list_id' => $list->id,
            'segment_filter_json' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withToken($token)->postJson("/api/v1/accounts/current/campaigns/{$campaign->id}/send")
            ->assertOk()
            ->assertJsonPath('message', 'Campaign queued for sending');

        $this->assertDatabaseHas('email_messages', [
            'campaign_id' => $campaign->id,
            'recipient_id' => $recipient->id,
            'to_email' => 'vip@example.com',
            'status' => 'sent',
            'provider' => 'ses',
        ]);

        $emailMessageId = (int) DB::table('email_messages')
            ->where('campaign_id', $campaign->id)
            ->where('recipient_id', $recipient->id)
            ->value('id');

        $this->assertDatabaseHas('email_attempts', [
            'email_message_id' => $emailMessageId,
            'attempt_no' => 1,
            'status' => 'sent',
        ]);

        $this->assertDatabaseHas('campaigns', [
            'id' => $campaign->id,
            'status' => 'completed',
            'sent_count' => 1,
            'failed_count' => 0,
        ]);

        Mail::assertSent(CampaignMessageMailable::class, 1);
    }

    public function test_ses_webhook_bounce_updates_message_and_suppression_list(): void
    {
        [, $user] = $this->registerAndAuthenticate('ses-webhook-bounce@example.com');
        $accountId = (int) $user->active_account_id;

        $emailMessage = EmailMessage::query()->create([
            'account_id' => $accountId,
            'campaign_id' => null,
            'recipient_id' => null,
            'subscriber_id' => null,
            'to_email' => 'bounce-target@example.com',
            'to_name' => null,
            'subject' => 'Bounce Probe',
            'from_email' => 'campaigns@sendpilot.local',
            'from_name' => 'SendPilot',
            'html_body' => '<p>Probe</p>',
            'text_body' => 'Probe',
            'provider' => 'ses',
            'provider_message_id' => null,
            'idempotency_key' => (string) Str::uuid(),
            'status' => 'sent',
            'sent_at' => now(),
            'attempt_count' => 1,
            'max_attempts' => 3,
        ]);

        $payload = [
            'Type' => 'Notification',
            'Message' => json_encode([
                'notificationType' => 'Bounce',
                'mail' => [
                    'messageId' => 'ses-message-001',
                    'timestamp' => now()->toIso8601String(),
                    'headers' => [
                        [
                            'name' => 'X-SendFlow-Public-Id',
                            'value' => $emailMessage->public_id,
                        ],
                    ],
                ],
                'bounce' => [
                    'feedbackId' => 'bounce-feedback-001',
                    'timestamp' => now()->toIso8601String(),
                    'bounceType' => 'Permanent',
                ],
            ], JSON_UNESCAPED_SLASHES),
        ];

        $this->postJson('/api/v1/webhooks/ses', $payload)
            ->assertOk()
            ->assertJsonPath('message', 'Webhook accepted');

        $this->assertDatabaseHas('email_events', [
            'account_id' => $accountId,
            'email_message_id' => $emailMessage->id,
            'provider_event_id' => 'bounce-feedback-001',
            'event_type' => 'bounce',
        ]);

        $this->assertDatabaseHas('email_messages', [
            'id' => $emailMessage->id,
            'provider_message_id' => 'ses-message-001',
            'status' => 'failed',
        ]);

        $this->assertDatabaseHas('suppression_list', [
            'account_id' => $accountId,
            'email' => 'bounce-target@example.com',
            'reason' => 'bounce',
            'source' => 'ses',
        ]);
    }

    public function test_campaign_send_now_dispatches_job_to_redis_bulk_queue(): void
    {
        Queue::fake();

        config()->set('sendflow.queue_connection', 'redis');
        config()->set('sendflow.queues.emails_bulk', 'emails-bulk');

        [$token, $user] = $this->registerAndAuthenticate('ses-queue-dispatch@example.com');
        $accountId = (int) $user->active_account_id;

        $template = EmailTemplate::query()->create([
            'account_id' => $accountId,
            'name' => 'Queue Template',
            'category' => 'promotion',
            'subject' => 'Queue Subject',
            'from_name' => 'SendPilot',
            'from_email' => 'campaigns@sendpilot.local',
            'html_body' => '<h1>Queue</h1>',
            'text_body' => 'Queue',
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        $list = RecipientList::query()->create([
            'account_id' => $accountId,
            'name' => 'Queue Audience',
            'created_by' => $user->id,
        ]);

        $campaign = Campaign::query()->create([
            'account_id' => $accountId,
            'name' => 'Redis Queue Campaign',
            'type' => 'bulk',
            'email_template_id' => $template->id,
            'from_email' => 'campaigns@sendpilot.local',
            'from_name' => 'SendPilot',
            'status' => 'draft',
            'created_by' => $user->id,
        ]);

        DB::table('campaign_targets')->insert([
            'campaign_id' => $campaign->id,
            'recipient_list_id' => $list->id,
            'segment_filter_json' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withToken($token)->postJson("/api/v1/accounts/current/campaigns/{$campaign->id}/send")
            ->assertOk()
            ->assertJsonPath('message', 'Campaign queued for sending');

        Queue::assertPushed(ProcessCampaignSendJob::class, static function (ProcessCampaignSendJob $job): bool {
            return $job->connection === 'redis' && $job->queue === 'emails-bulk';
        });
    }

    /**
     * @return array{0:string,1:User}
     */
    private function registerAndAuthenticate(string $email): array
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'SES Integration Tester',
            'email' => $email,
            'password' => 'password123',
            'account_name' => 'SES Workspace',
            'timezone' => 'UTC',
        ])->assertCreated();

        $token = (string) $response->json('token');
        $user = User::query()->where('email', $email)->firstOrFail();

        return [$token, $user];
    }
}
