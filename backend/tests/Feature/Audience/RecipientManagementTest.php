<?php

namespace Tests\Feature\Audience;

use App\Models\Campaign;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tests\TestCase;

#[RequiresPhpExtension('pdo_sqlite')]
class RecipientManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_create_update_and_delete_recipient(): void
    {
        [$token] = $this->registerAndAuthenticate('recipient-crud@example.com');
        $listId = $this->createList($token, 'VIP Customers');

        $createResponse = $this->withToken($token)->postJson('/api/v1/accounts/current/recipients', [
            'email' => 'john@example.com',
            'first_name' => 'John',
            'last_name' => 'Doe',
            'status' => 'active',
            'source' => 'manual',
            'list_ids' => [$listId],
        ]);

        $createResponse->assertCreated()
            ->assertJsonPath('message', 'Recipient created')
            ->assertJsonPath('recipient.email', 'john@example.com')
            ->assertJsonPath('recipient.lists.0.id', $listId);

        $recipientId = (int) $createResponse->json('recipient.id');

        $this->withToken($token)->putJson("/api/v1/accounts/current/recipients/{$recipientId}", [
            'email' => 'john+updated@example.com',
            'first_name' => 'Johnathan',
            'last_name' => 'Doe',
            'status' => 'inactive',
            'source' => 'api',
            'list_ids' => [],
        ])->assertOk()
            ->assertJsonPath('message', 'Recipient updated')
            ->assertJsonPath('recipient.status', 'inactive');

        $this->assertDatabaseHas('recipients', [
            'id' => $recipientId,
            'email' => 'john+updated@example.com',
            'status' => 'inactive',
            'source' => 'api',
        ]);

        $this->withToken($token)->deleteJson("/api/v1/accounts/current/recipients/{$recipientId}")
            ->assertOk()
            ->assertJsonPath('message', 'Recipient deleted');

        $this->assertDatabaseMissing('recipients', ['id' => $recipientId]);
    }

    public function test_recipient_filters_and_list_assignment_work(): void
    {
        [$token] = $this->registerAndAuthenticate('recipient-filters@example.com');
        $vipListId = $this->createList($token, 'VIP');
        $trialListId = $this->createList($token, 'Trial');

        $vipRecipientId = $this->createRecipient($token, [
            'email' => 'vip@example.com',
            'first_name' => 'Vip',
            'status' => 'active',
            'list_ids' => [$vipListId],
        ]);

        $trialRecipientId = $this->createRecipient($token, [
            'email' => 'trial@example.com',
            'first_name' => 'Trial',
            'status' => 'suppressed',
            'list_ids' => [$trialListId],
        ]);

        $this->withToken($token)->getJson('/api/v1/accounts/current/recipients?search=vip&status=active&list_id='.$vipListId)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.email', 'vip@example.com');

        $this->withToken($token)->postJson("/api/v1/accounts/current/recipient-lists/{$vipListId}/attach", [
            'recipient_ids' => [$trialRecipientId],
        ])->assertOk()
            ->assertJsonPath('message', 'Recipients added to list');

        $this->assertDatabaseHas('list_recipients', [
            'recipient_list_id' => $vipListId,
            'recipient_id' => $trialRecipientId,
        ]);

        $this->withToken($token)->postJson("/api/v1/accounts/current/recipient-lists/{$vipListId}/detach", [
            'recipient_ids' => [$trialRecipientId],
        ])->assertOk()
            ->assertJsonPath('message', 'Recipients removed from list');

        $this->assertDatabaseMissing('list_recipients', [
            'recipient_list_id' => $vipListId,
            'recipient_id' => $trialRecipientId,
        ]);

        $this->assertDatabaseHas('recipients', ['id' => $vipRecipientId]);
    }

    public function test_cannot_delete_recipient_list_used_by_active_campaign(): void
    {
        [$token, $user] = $this->registerAndAuthenticate('recipient-list-delete@example.com');
        $listId = $this->createList($token, 'Core Audience');

        $campaign = Campaign::query()->create([
            'account_id' => $user->active_account_id,
            'name' => 'Live Campaign',
            'type' => 'bulk',
            'from_email' => 'campaigns@sendpilot.local',
            'status' => 'scheduled',
            'created_by' => $user->id,
        ]);

        DB::table('campaign_targets')->insert([
            'campaign_id' => $campaign->id,
            'recipient_list_id' => $listId,
            'segment_filter_json' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withToken($token)->deleteJson("/api/v1/accounts/current/recipient-lists/{$listId}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'Recipient list is attached to active campaigns and cannot be deleted.');

        $this->assertDatabaseHas('recipient_lists', ['id' => $listId]);
    }

    public function test_user_can_delete_unused_recipient_list(): void
    {
        [$token] = $this->registerAndAuthenticate('recipient-list-remove@example.com');
        $listId = $this->createList($token, 'Disposable List');

        $this->withToken($token)->deleteJson("/api/v1/accounts/current/recipient-lists/{$listId}")
            ->assertOk()
            ->assertJsonPath('message', 'Recipient list deleted');

        $this->assertDatabaseMissing('recipient_lists', ['id' => $listId]);
    }

    /**
     * @return array{0:string,1:User}
     */
    private function registerAndAuthenticate(string $email): array
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Recipient Tester',
            'email' => $email,
            'password' => 'password123',
            'account_name' => 'Audience Workspace',
            'timezone' => 'UTC',
        ])->assertCreated();

        $token = (string) $response->json('token');
        $user = User::query()->where('email', $email)->firstOrFail();

        return [$token, $user];
    }

    private function createList(string $token, string $name): int
    {
        $response = $this->withToken($token)->postJson('/api/v1/accounts/current/recipient-lists', [
            'name' => $name,
            'description' => $name.' description',
        ])->assertCreated();

        return (int) $response->json('list.id');
    }

    private function createRecipient(string $token, array $overrides = []): int
    {
        $payload = array_merge([
            'email' => 'recipient@example.com',
            'first_name' => 'Sample',
            'last_name' => 'User',
            'status' => 'active',
            'source' => 'manual',
            'list_ids' => [],
        ], $overrides);

        $response = $this->withToken($token)->postJson('/api/v1/accounts/current/recipients', $payload)
            ->assertCreated();

        return (int) $response->json('recipient.id');
    }
}
