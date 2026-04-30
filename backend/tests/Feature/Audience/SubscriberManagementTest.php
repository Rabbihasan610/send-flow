<?php

namespace Tests\Feature\Audience;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tests\TestCase;

#[RequiresPhpExtension('pdo_sqlite')]
class SubscriberManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_create_update_and_delete_subscriber(): void
    {
        [$token] = $this->registerAndAuthenticate('subscriber-crud@example.com');

        $createResponse = $this->withToken($token)->postJson('/api/v1/accounts/current/subscribers', [
            'email' => 'audience@example.com',
            'status' => 'subscribed',
            'tags_json' => ['vip', 'trial'],
        ]);

        $createResponse->assertCreated()
            ->assertJsonPath('message', 'Subscriber created')
            ->assertJsonPath('subscriber.email', 'audience@example.com')
            ->assertJsonPath('subscriber.status', 'subscribed');

        $subscriberId = (int) $createResponse->json('subscriber.id');

        $this->withToken($token)->putJson("/api/v1/accounts/current/subscribers/{$subscriberId}", [
            'email' => 'audience+updated@example.com',
            'status' => 'suppressed',
            'tags_json' => ['blocked'],
        ])->assertOk()
            ->assertJsonPath('message', 'Subscriber updated')
            ->assertJsonPath('subscriber.status', 'suppressed');

        $this->assertDatabaseHas('subscribers', [
            'id' => $subscriberId,
            'email' => 'audience+updated@example.com',
            'status' => 'suppressed',
        ]);

        $this->withToken($token)->deleteJson("/api/v1/accounts/current/subscribers/{$subscriberId}")
            ->assertOk()
            ->assertJsonPath('message', 'Subscriber deleted');

        $this->assertDatabaseMissing('subscribers', ['id' => $subscriberId]);
    }

    public function test_subscriber_unsubscribe_and_resubscribe_flow(): void
    {
        [$token] = $this->registerAndAuthenticate('subscriber-lifecycle@example.com');
        $subscriberId = $this->createSubscriber($token, 'subscribed');

        $this->withToken($token)->postJson("/api/v1/accounts/current/subscribers/{$subscriberId}/unsubscribe")
            ->assertOk()
            ->assertJsonPath('message', 'Subscriber unsubscribed')
            ->assertJsonPath('subscriber.status', 'unsubscribed');

        $this->assertDatabaseHas('subscribers', [
            'id' => $subscriberId,
            'status' => 'unsubscribed',
        ]);

        $this->withToken($token)->postJson("/api/v1/accounts/current/subscribers/{$subscriberId}/resubscribe")
            ->assertOk()
            ->assertJsonPath('message', 'Subscriber resubscribed')
            ->assertJsonPath('subscriber.status', 'subscribed');

        $this->assertDatabaseHas('subscribers', [
            'id' => $subscriberId,
            'status' => 'subscribed',
        ]);
    }

    public function test_subscriber_filters_work_for_status_and_tag(): void
    {
        [$token] = $this->registerAndAuthenticate('subscriber-filters@example.com');

        $this->withToken($token)->postJson('/api/v1/accounts/current/subscribers', [
            'email' => 'vip-user@example.com',
            'status' => 'subscribed',
            'tags_json' => ['vip'],
        ])->assertCreated();

        $this->withToken($token)->postJson('/api/v1/accounts/current/subscribers', [
            'email' => 'regular-user@example.com',
            'status' => 'unsubscribed',
            'tags_json' => ['regular'],
        ])->assertCreated();

        $this->withToken($token)->getJson('/api/v1/accounts/current/subscribers?search=vip-user&status=subscribed&tag=vip')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.email', 'vip-user@example.com');
    }

    /**
     * @return array{0:string,1:User}
     */
    private function registerAndAuthenticate(string $email): array
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Subscriber Tester',
            'email' => $email,
            'password' => 'password123',
            'account_name' => 'Audience Workspace',
            'timezone' => 'UTC',
        ])->assertCreated();

        $token = (string) $response->json('token');
        $user = User::query()->where('email', $email)->firstOrFail();

        return [$token, $user];
    }

    private function createSubscriber(string $token, string $status): int
    {
        $response = $this->withToken($token)->postJson('/api/v1/accounts/current/subscribers', [
            'email' => 'lifecycle@example.com',
            'status' => $status,
            'tags_json' => ['lifecycle'],
        ])->assertCreated();

        return (int) $response->json('subscriber.id');
    }
}
