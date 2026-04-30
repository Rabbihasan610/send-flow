<?php

namespace Tests\Feature\System;

use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    public function test_health_endpoint_returns_security_headers(): void
    {
        config()->set('security.content_security_policy', "default-src 'self'");
        config()->set('security.force_hsts', true);

        $response = $this->withHeaders([
            'X-Forwarded-Proto' => 'https',
        ])->getJson('/api/v1/health');

        $response->assertOk();
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->assertHeader('Content-Security-Policy', "default-src 'self'");
        $response->assertHeader('Strict-Transport-Security');
    }

    public function test_https_is_enforced_in_production_mode(): void
    {
        config()->set('security.force_https', true);
        config()->set('app.env', 'production');

        $response = $this->get('/api/v1/health');

        $response->assertStatus(301);
        $this->assertStringStartsWith('https://', (string) $response->headers->get('Location'));
    }
}
