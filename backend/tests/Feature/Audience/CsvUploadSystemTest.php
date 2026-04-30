<?php

namespace Tests\Feature\Audience;

use App\Models\RecipientList;
use App\Models\Subscriber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tests\TestCase;

#[RequiresPhpExtension('pdo_sqlite')]
class CsvUploadSystemTest extends TestCase
{
    use RefreshDatabase;

    public function test_recipient_csv_upload_imports_valid_rows_and_reports_failures(): void
    {
        Storage::fake('local');
        [$token, $user] = $this->registerAndAuthenticate('csv-recipients@example.com');

        $list = RecipientList::query()->create([
            'account_id' => $user->active_account_id,
            'name' => 'CSV Imports',
            'description' => 'Imported from CSV',
            'is_dynamic' => false,
            'created_by' => $user->id,
        ]);

        $csv = <<<CSV
email,first_name,last_name,status,source,city
jane@example.com,Jane,Doe,active,csv,New York
invalid-email,Bad,Row,active,csv,Chicago
CSV;

        $response = $this->withToken($token)->post('/api/v1/accounts/current/audience/imports/csv', [
            'type' => 'recipients',
            'list_id' => $list->id,
            'file' => UploadedFile::fake()->createWithContent('recipients.csv', $csv),
        ], ['Accept' => 'application/json']);

        $response->assertOk()
            ->assertJsonPath('message', 'CSV import processed')
            ->assertJsonPath('summary.total_rows', 2)
            ->assertJsonPath('summary.processed_rows', 1)
            ->assertJsonPath('summary.failed_rows', 1)
            ->assertJsonPath('summary.created_rows', 1)
            ->assertJsonPath('summary.updated_rows', 0);

        $this->assertDatabaseHas('recipients', [
            'account_id' => $user->active_account_id,
            'email' => 'jane@example.com',
            'status' => 'active',
            'source' => 'csv',
        ]);

        $this->assertDatabaseHas('list_recipients', [
            'recipient_list_id' => $list->id,
        ]);

        $this->assertDatabaseHas('imports', [
            'account_id' => $user->active_account_id,
            'type' => 'recipients',
            'status' => 'completed_with_errors',
            'total_rows' => 2,
            'processed_rows' => 1,
            'failed_rows' => 1,
        ]);

        $this->assertDatabaseHas('import_rows', [
            'status' => 'processed',
            'row_number' => 2,
        ]);

        $this->assertDatabaseHas('import_rows', [
            'status' => 'failed',
            'row_number' => 3,
        ]);
    }

    public function test_subscriber_csv_upload_upserts_existing_and_new_subscribers(): void
    {
        Storage::fake('local');
        [$token, $user] = $this->registerAndAuthenticate('csv-subscribers@example.com');

        Subscriber::query()->create([
            'account_id' => $user->active_account_id,
            'email' => 'existing@example.com',
            'normalized_email' => 'existing@example.com',
            'status' => 'unsubscribed',
            'opt_in_at' => null,
            'opt_in_ip' => null,
            'unsubscribed_at' => now(),
            'tags_json' => ['old'],
        ]);

        $csv = <<<CSV
email,status,tags
existing@example.com,subscribed,vip|priority
new@example.com,unsubscribed,news
CSV;

        $response = $this->withToken($token)->post('/api/v1/accounts/current/audience/imports/csv', [
            'type' => 'subscribers',
            'file' => UploadedFile::fake()->createWithContent('subscribers.csv', $csv),
        ], ['Accept' => 'application/json']);

        $response->assertOk()
            ->assertJsonPath('summary.total_rows', 2)
            ->assertJsonPath('summary.processed_rows', 2)
            ->assertJsonPath('summary.failed_rows', 0)
            ->assertJsonPath('summary.created_rows', 1)
            ->assertJsonPath('summary.updated_rows', 1);

        $this->assertDatabaseHas('subscribers', [
            'account_id' => $user->active_account_id,
            'email' => 'existing@example.com',
            'status' => 'subscribed',
        ]);

        $this->assertDatabaseHas('subscribers', [
            'account_id' => $user->active_account_id,
            'email' => 'new@example.com',
            'status' => 'unsubscribed',
        ]);
    }

    public function test_csv_upload_requires_email_column(): void
    {
        Storage::fake('local');
        [$token, $user] = $this->registerAndAuthenticate('csv-invalid-header@example.com');

        $csv = <<<CSV
name,status
John,active
CSV;

        $response = $this->withToken($token)->post('/api/v1/accounts/current/audience/imports/csv', [
            'type' => 'recipients',
            'file' => UploadedFile::fake()->createWithContent('invalid.csv', $csv),
        ], ['Accept' => 'application/json']);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['file']);

        $this->assertDatabaseHas('imports', [
            'account_id' => $user->active_account_id,
            'type' => 'recipients',
            'status' => 'failed',
            'total_rows' => 0,
            'processed_rows' => 0,
            'failed_rows' => 0,
        ]);
    }

    /**
     * @return array{0:string,1:User}
     */
    private function registerAndAuthenticate(string $email): array
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'CSV Import Tester',
            'email' => $email,
            'password' => 'password123',
            'account_name' => 'CSV Workspace',
            'timezone' => 'UTC',
        ])->assertCreated();

        $token = (string) $response->json('token');
        $user = User::query()->where('email', $email)->firstOrFail();

        return [$token, $user];
    }
}
