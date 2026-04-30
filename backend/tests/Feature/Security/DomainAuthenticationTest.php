<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tests\TestCase;

#[RequiresPhpExtension('pdo_sqlite')]
class DomainAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_domain_identity_returns_expected_dns_records_and_verification_status(): void
    {
        [$token] = $this->registerAndAuthenticate('domain-auth@example.com');

        $create = $this->withToken($token)->postJson('/api/v1/accounts/current/domain-identities', [
            'domain' => 'example.com',
        ])->assertCreated();

        $domainIdentityId = (int) $create->json('domain.id');
        $tokens = $create->json('domain.dkim_tokens_json');

        $this->withToken($token)->getJson("/api/v1/accounts/current/domain-identities/{$domainIdentityId}/dns-records")
            ->assertOk()
            ->assertJsonPath('dns_records.0.type', 'TXT');

        $snapshot = [
            ['type' => 'TXT', 'host' => 'example.com', 'value' => 'v=spf1 include:amazonses.com ~all'],
            ['type' => 'TXT', 'host' => '_dmarc.example.com', 'value' => 'v=DMARC1; p=none; rua=mailto:dmarc@example.com; fo=1'],
            ['type' => 'CNAME', 'host' => 'selector1._domainkey.example.com', 'value' => $tokens['selector1'].'.dkim.amazonses.com'],
            ['type' => 'CNAME', 'host' => 'selector2._domainkey.example.com', 'value' => $tokens['selector2'].'.dkim.amazonses.com'],
            ['type' => 'CNAME', 'host' => 'selector3._domainkey.example.com', 'value' => $tokens['selector3'].'.dkim.amazonses.com'],
        ];

        $this->withToken($token)->postJson("/api/v1/accounts/current/domain-identities/{$domainIdentityId}/verify", [
            'dns_snapshot' => $snapshot,
        ])->assertOk()
            ->assertJsonPath('domain.status', 'verified')
            ->assertJsonPath('verification.spf_verified', true)
            ->assertJsonPath('verification.dkim_verified', true)
            ->assertJsonPath('verification.dmarc_verified', true);
    }

    /**
     * @return array{0:string,1:User}
     */
    private function registerAndAuthenticate(string $email): array
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Domain Tester',
            'email' => $email,
            'password' => 'password123',
            'account_name' => 'Domain Workspace',
            'timezone' => 'UTC',
        ])->assertCreated();

        $token = (string) $response->json('token');
        $user = User::query()->where('email', $email)->firstOrFail();

        return [$token, $user];
    }
}

