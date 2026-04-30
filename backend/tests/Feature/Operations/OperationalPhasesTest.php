<?php

namespace Tests\Feature\Operations;

use App\Jobs\RetryEmailMessageJob;
use App\Models\Campaign;
use App\Models\EmailEvent;
use App\Models\EmailMessage;
use App\Models\EmailTemplate;
use App\Models\Plan;
use App\Models\Recipient;
use App\Models\RecipientList;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tests\TestCase;

#[RequiresPhpExtension('pdo_sqlite')]
class OperationalPhasesTest extends TestCase
{
    use RefreshDatabase;

    public function test_phase_14_sending_limits_can_block_dispatch_when_quota_is_exhausted(): void
    {
        [$token, $user] = $this->registerAndAuthenticate('phase14-limits@example.com');
        $accountId = (int) $user->active_account_id;

        $this->withToken($token)->putJson('/api/v1/accounts/current/limits', [
            'hourly_limit' => 1,
            'monthly_limit' => 1,
            'per_minute_limit' => 1,
            'burst_limit' => 1,
            'override_reason' => 'Throttle test',
        ])->assertOk()
            ->assertJsonPath('message', 'Sending limits updated')
            ->assertJsonPath('limits.hourly_limit', 1);

        DB::table('usage_counters')->insert([
            [
                'account_id' => $accountId,
                'metric' => 'emails_sent_minutely',
                'period_start' => now()->startOfMinute(),
                'period_end' => now()->endOfMinute(),
                'value' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'account_id' => $accountId,
                'metric' => 'emails_sent_hourly',
                'period_start' => now()->startOfHour(),
                'period_end' => now()->endOfHour(),
                'value' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'account_id' => $accountId,
                'metric' => 'emails_sent_monthly',
                'period_start' => now()->startOfMonth(),
                'period_end' => now()->endOfMonth(),
                'value' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $template = EmailTemplate::query()->create([
            'account_id' => $accountId,
            'name' => 'Limit Template',
            'category' => 'promotion',
            'subject' => 'Subject',
            'from_name' => 'SendPilot',
            'from_email' => 'campaigns@sendpilot.local',
            'html_body' => '<p>Hello</p>',
            'text_body' => 'Hello',
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        $list = RecipientList::query()->create([
            'account_id' => $accountId,
            'name' => 'Limit Audience',
            'created_by' => $user->id,
        ]);

        $recipient = Recipient::query()->create([
            'account_id' => $accountId,
            'email' => 'limit-target@example.com',
            'normalized_email' => 'limit-target@example.com',
            'first_name' => 'Rate',
            'last_name' => 'Limited',
            'status' => 'active',
            'source' => 'manual',
        ]);

        $list->recipients()->attach($recipient->id);

        $campaign = Campaign::query()->create([
            'account_id' => $accountId,
            'name' => 'Limit Campaign',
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
            'status' => 'failed',
            'last_error_code' => 'rate_limit_exceeded',
        ]);
    }

    public function test_phase_15_email_logs_and_retry_queue_dispatch_work(): void
    {
        Queue::fake();
        config()->set('sendflow.queue_connection', 'redis');
        config()->set('sendflow.queues.emails_retry', 'emails-retry');

        [$token, $user] = $this->registerAndAuthenticate('phase15-retry@example.com');
        $accountId = (int) $user->active_account_id;

        $message = EmailMessage::query()->create([
            'account_id' => $accountId,
            'campaign_id' => null,
            'recipient_id' => null,
            'subscriber_id' => null,
            'to_email' => 'failed@example.com',
            'to_name' => null,
            'subject' => 'Retry me',
            'from_email' => 'campaigns@sendpilot.local',
            'from_name' => 'SendPilot',
            'html_body' => '<p>Retry</p>',
            'text_body' => 'Retry',
            'provider' => 'ses',
            'provider_message_id' => null,
            'idempotency_key' => (string) Str::uuid(),
            'status' => 'failed',
            'failed_at' => now(),
            'attempt_count' => 1,
            'max_attempts' => 3,
            'last_error_code' => 'temporary_error',
            'last_error_message' => 'Temporary failure',
        ]);

        $this->withToken($token)->getJson('/api/v1/accounts/current/email-logs?search=failed@example.com')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->withToken($token)->postJson("/api/v1/accounts/current/email-logs/{$message->id}/retry")
            ->assertOk()
            ->assertJsonPath('message', 'Email retry queued')
            ->assertJsonPath('email_message.status', 'queued');

        Queue::assertPushed(RetryEmailMessageJob::class, static function (RetryEmailMessageJob $job): bool {
            return $job->connection === 'redis' && $job->queue === 'emails-retry';
        });
    }

    public function test_phase_16_campaign_analytics_endpoints_return_breakdowns(): void
    {
        [$token, $user] = $this->registerAndAuthenticate('phase16-analytics@example.com');
        $accountId = (int) $user->active_account_id;

        $campaign = Campaign::query()->create([
            'account_id' => $accountId,
            'name' => 'Analytics Campaign',
            'type' => 'bulk',
            'from_email' => 'campaigns@sendpilot.local',
            'status' => 'completed',
            'target_count' => 3,
            'sent_count' => 2,
            'failed_count' => 1,
            'created_by' => $user->id,
        ]);

        $sent = EmailMessage::query()->create([
            'account_id' => $accountId,
            'campaign_id' => $campaign->id,
            'recipient_id' => null,
            'subscriber_id' => null,
            'to_email' => 'sent@example.com',
            'to_name' => null,
            'subject' => 'Sent',
            'from_email' => 'campaigns@sendpilot.local',
            'from_name' => 'SendPilot',
            'html_body' => '<p>Sent</p>',
            'text_body' => 'Sent',
            'provider' => 'ses',
            'provider_message_id' => 'provider-sent',
            'idempotency_key' => (string) Str::uuid(),
            'status' => 'sent',
            'sent_at' => now(),
            'attempt_count' => 1,
        ]);

        $failed = EmailMessage::query()->create([
            'account_id' => $accountId,
            'campaign_id' => $campaign->id,
            'recipient_id' => null,
            'subscriber_id' => null,
            'to_email' => 'failed@example.com',
            'to_name' => null,
            'subject' => 'Failed',
            'from_email' => 'campaigns@sendpilot.local',
            'from_name' => 'SendPilot',
            'html_body' => '<p>Failed</p>',
            'text_body' => 'Failed',
            'provider' => 'ses',
            'provider_message_id' => 'provider-failed',
            'idempotency_key' => (string) Str::uuid(),
            'status' => 'failed',
            'failed_at' => now(),
            'attempt_count' => 1,
            'last_error_code' => 'smtp_reject',
            'last_error_message' => 'Rejected',
        ]);

        EmailEvent::query()->create([
            'account_id' => $accountId,
            'email_message_id' => $sent->id,
            'provider_event_id' => 'evt_delivery_001',
            'event_type' => 'delivery',
            'event_time' => now(),
            'raw_payload_json' => ['kind' => 'delivery'],
            'processed_at' => now(),
        ]);

        EmailEvent::query()->create([
            'account_id' => $accountId,
            'email_message_id' => $failed->id,
            'provider_event_id' => 'evt_bounce_001',
            'event_type' => 'bounce',
            'event_time' => now(),
            'raw_payload_json' => ['kind' => 'bounce'],
            'processed_at' => now(),
        ]);

        $this->withToken($token)->getJson("/api/v1/accounts/current/campaigns/{$campaign->id}/analytics")
            ->assertOk()
            ->assertJsonFragment(['status' => 'sent', 'count' => 1])
            ->assertJsonFragment(['status' => 'failed', 'count' => 1])
            ->assertJsonFragment(['event' => 'bounce', 'count' => 1])
            ->assertJsonFragment(['code' => 'smtp_reject', 'count' => 1]);

        $this->withToken($token)->getJson('/api/v1/accounts/current/analytics/campaigns/overview?days=30')
            ->assertOk()
            ->assertJsonPath('campaign_summary.total_campaigns', 1)
            ->assertJsonPath('campaign_summary.sent_messages', 2)
            ->assertJsonPath('campaign_summary.failed_messages', 1);
    }

    public function test_phase_17_payment_methods_and_subscription_integration_work(): void
    {
        [$token, $user] = $this->registerAndAuthenticate('phase17-billing@example.com');
        $accountId = (int) $user->active_account_id;

        Plan::query()->create([
            'code' => 'pro',
            'name' => 'Pro',
            'hourly_limit' => 5000,
            'monthly_limit' => 300000,
            'max_users' => 10,
            'max_domains' => 10,
            'price_cents' => 7900,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $pm1 = $this->withToken($token)->postJson('/api/v1/accounts/current/billing/payment-methods', [
            'provider' => 'stripe',
            'provider_payment_method_id' => 'pm_1',
            'brand' => 'visa',
            'last4' => '4242',
            'exp_month' => 12,
            'exp_year' => 2030,
        ])->assertCreated()
            ->assertJsonPath('payment_method.is_default', true);

        $pm1Id = (int) $pm1->json('payment_method.id');

        $pm2 = $this->withToken($token)->postJson('/api/v1/accounts/current/billing/payment-methods', [
            'provider' => 'stripe',
            'provider_payment_method_id' => 'pm_2',
            'brand' => 'mastercard',
            'last4' => '5555',
            'exp_month' => 11,
            'exp_year' => 2031,
            'is_default' => true,
        ])->assertCreated()
            ->assertJsonPath('payment_method.is_default', true);

        $pm2Id = (int) $pm2->json('payment_method.id');

        $this->withToken($token)->postJson('/api/v1/accounts/current/billing/subscription', [
            'plan_code' => 'pro',
            'provider' => 'stripe',
            'status' => 'active',
        ])->assertOk()
            ->assertJsonPath('subscription.plan.code', 'pro');

        $this->withToken($token)->getJson('/api/v1/accounts/current/billing/summary')
            ->assertOk()
            ->assertJsonPath('plan.code', 'pro');

        $this->withToken($token)->deleteJson("/api/v1/accounts/current/billing/payment-methods/{$pm2Id}")
            ->assertOk()
            ->assertJsonPath('message', 'Payment method removed');

        $this->assertDatabaseHas('payment_methods', [
            'id' => $pm1Id,
            'account_id' => $accountId,
            'is_default' => 1,
        ]);
    }

    /**
     * @return array{0:string,1:User}
     */
    private function registerAndAuthenticate(string $email): array
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Ops Tester',
            'email' => $email,
            'password' => 'password123',
            'account_name' => 'Operations Workspace',
            'timezone' => 'UTC',
        ])->assertCreated();

        $token = (string) $response->json('token');
        $user = User::query()->where('email', $email)->firstOrFail();

        return [$token, $user];
    }
}

