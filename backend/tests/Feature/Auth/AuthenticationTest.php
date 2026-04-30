<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tests\TestCase;

#[RequiresPhpExtension('pdo_sqlite')]
class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_and_receive_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Alice',
            'email' => 'alice@example.com',
            'password' => 'password123',
            'account_name' => 'Alice Workspace',
            'timezone' => 'UTC',
        ]);

        $response->assertCreated()
            ->assertJsonStructure([
                'message',
                'token',
                'user' => ['id', 'name', 'email', 'status'],
                'account' => ['id', 'name', 'slug', 'status', 'timezone'],
            ]);
    }

    public function test_user_can_login_and_fetch_profile(): void
    {
        $register = $this->postJson('/api/v1/auth/register', [
            'name' => 'Bob',
            'email' => 'bob@example.com',
            'password' => 'password123',
            'account_name' => 'Bob Workspace',
        ])->assertCreated()->json();

        $token = $register['token'];

        $me = $this->withToken($token)->getJson('/api/v1/me');

        $me->assertOk()
            ->assertJsonPath('user.email', 'bob@example.com');
    }
}
