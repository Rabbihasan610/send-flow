<?php

namespace Tests\Feature\Templates;

use App\Models\Campaign;
use App\Models\TemplateVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tests\TestCase;

#[RequiresPhpExtension('pdo_sqlite')]
class TemplateManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_create_template_with_initial_version(): void
    {
        [$token, $user] = $this->registerAndAuthenticate('templates-create@example.com');

        $response = $this->withToken($token)->postJson('/api/v1/accounts/current/templates', $this->templatePayload());

        $response->assertCreated()
            ->assertJsonPath('message', 'Template created')
            ->assertJsonPath('template.name', 'Welcome Email');

        $templateId = (int) $response->json('template.id');

        $this->assertDatabaseHas('email_templates', [
            'id' => $templateId,
            'account_id' => $user->active_account_id,
            'name' => 'Welcome Email',
            'is_active' => 1,
        ]);

        $this->assertDatabaseHas('template_versions', [
            'email_template_id' => $templateId,
            'version_no' => 1,
            'change_note' => 'Initial version',
        ]);
    }

    public function test_updating_template_content_creates_new_version(): void
    {
        [$token] = $this->registerAndAuthenticate('templates-update@example.com');
        $created = $this->createTemplate($token);
        $templateId = (int) $created['template']['id'];

        $payload = $this->templatePayload([
            'subject' => 'Welcome to SendPilot Plus',
            'html_body' => '<h1>Hi {{first_name}}</h1><p>New content block.</p>',
            'text_body' => 'Hi {{first_name}}, New content block.',
            'change_note' => 'Refined onboarding content',
        ]);

        $this->withToken($token)->putJson("/api/v1/accounts/current/templates/{$templateId}", $payload)
            ->assertOk()
            ->assertJsonPath('message', 'Template updated')
            ->assertJsonPath('template.subject', 'Welcome to SendPilot Plus');

        $this->assertDatabaseHas('template_versions', [
            'email_template_id' => $templateId,
            'version_no' => 2,
            'subject' => 'Welcome to SendPilot Plus',
            'change_note' => 'Refined onboarding content',
        ]);

        $versionsResponse = $this->withToken($token)->getJson("/api/v1/accounts/current/templates/{$templateId}/versions");

        $versionsResponse->assertOk()
            ->assertJsonCount(2, 'versions')
            ->assertJsonPath('versions.0.version_no', 2);
    }

    public function test_restoring_previous_version_creates_new_restore_version_entry(): void
    {
        [$token] = $this->registerAndAuthenticate('templates-restore@example.com');
        $created = $this->createTemplate($token);
        $templateId = (int) $created['template']['id'];

        $this->withToken($token)->putJson("/api/v1/accounts/current/templates/{$templateId}", $this->templatePayload([
            'subject' => 'Alternative Subject',
            'html_body' => '<h1>Alternative</h1>',
            'text_body' => 'Alternative',
            'change_note' => 'Changed all content',
        ]))->assertOk();

        $versionOneId = (int) TemplateVersion::query()
            ->where('email_template_id', $templateId)
            ->where('version_no', 1)
            ->value('id');

        $this->withToken($token)->postJson("/api/v1/accounts/current/templates/{$templateId}/restore-version", [
            'version_id' => $versionOneId,
            'change_note' => 'Rollback after QA review',
        ])->assertOk()
            ->assertJsonPath('message', 'Template restored from selected version')
            ->assertJsonPath('template.subject', 'Welcome to SendPilot');

        $this->assertDatabaseHas('template_versions', [
            'email_template_id' => $templateId,
            'version_no' => 3,
            'subject' => 'Welcome to SendPilot',
            'change_note' => 'Rollback after QA review',
        ]);
    }

    public function test_user_can_toggle_template_status(): void
    {
        [$token] = $this->registerAndAuthenticate('templates-status@example.com');
        $created = $this->createTemplate($token);
        $templateId = (int) $created['template']['id'];

        $this->withToken($token)->postJson("/api/v1/accounts/current/templates/{$templateId}/status", [
            'is_active' => false,
        ])->assertOk()
            ->assertJsonPath('message', 'Template status updated')
            ->assertJsonPath('template.is_active', false);

        $this->assertDatabaseHas('email_templates', [
            'id' => $templateId,
            'is_active' => 0,
        ]);
    }

    public function test_cannot_delete_template_when_used_by_active_campaign(): void
    {
        [$token, $user] = $this->registerAndAuthenticate('templates-delete@example.com');
        $created = $this->createTemplate($token);
        $templateId = (int) $created['template']['id'];

        Campaign::query()->create([
            'account_id' => $user->active_account_id,
            'name' => 'In-flight Campaign',
            'type' => 'bulk',
            'email_template_id' => $templateId,
            'from_email' => 'campaigns@sendpilot.local',
            'status' => 'queued',
            'created_by' => $user->id,
        ]);

        $this->withToken($token)->deleteJson("/api/v1/accounts/current/templates/{$templateId}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'Template is used by active campaigns and cannot be deleted.');

        $this->assertDatabaseHas('email_templates', ['id' => $templateId]);
    }

    public function test_template_listing_supports_filters(): void
    {
        [$token] = $this->registerAndAuthenticate('templates-list@example.com');

        $this->createTemplate($token, [
            'name' => 'Promo Blast',
            'subject' => 'Promo Offer',
            'is_active' => true,
            'category' => 'marketing',
        ]);

        $this->createTemplate($token, [
            'name' => 'Receipt Template',
            'subject' => 'Your Receipt',
            'is_active' => false,
            'category' => 'transactional',
        ]);

        $this->withToken($token)->getJson('/api/v1/accounts/current/templates?search=Promo&active=true&category=marketing')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Promo Blast');
    }

    /**
     * @return array{0:string,1:User}
     */
    private function registerAndAuthenticate(string $email): array
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Template Tester',
            'email' => $email,
            'password' => 'password123',
            'account_name' => 'Template Workspace',
            'timezone' => 'UTC',
        ])->assertCreated();

        $token = (string) $response->json('token');

        $user = User::query()->where('email', $email)->firstOrFail();

        return [$token, $user];
    }

    private function createTemplate(string $token, array $overrides = []): array
    {
        $response = $this->withToken($token)->postJson('/api/v1/accounts/current/templates', $this->templatePayload($overrides));
        $response->assertCreated();

        return $response->json();
    }

    private function templatePayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Welcome Email',
            'category' => 'onboarding',
            'subject' => 'Welcome to SendPilot',
            'from_name' => 'SendPilot Team',
            'from_email' => 'hello@sendpilot.local',
            'html_body' => '<h1>Hello {{first_name}}</h1><p>Welcome to SendPilot.</p>',
            'text_body' => 'Hello {{first_name}}, Welcome to SendPilot.',
            'is_active' => true,
            'change_note' => null,
        ], $overrides);
    }
}
