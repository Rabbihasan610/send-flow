<?php

namespace Tests\Feature\Auth;

use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tests\TestCase;

#[RequiresPhpExtension('pdo_sqlite')]
class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_access_branding_routes(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $register = $this->postJson('/api/v1/auth/register', [
            'name' => 'Admin User',
            'email' => 'admin-user@example.com',
            'password' => 'password123',
            'account_name' => 'Admin Workspace',
        ])->assertCreated()->json();

        $token = $register['token'];

        $response = $this->withToken($token)->getJson('/api/v1/admin/branding');

        $response->assertOk();
    }
}
