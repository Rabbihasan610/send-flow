<?php

namespace Tests\Unit;

use App\Application\Services\DomainAuthenticationService;
use Tests\TestCase;

class DomainAuthenticationServiceTest extends TestCase
{
    public function test_build_expected_records_includes_spf_dkim_and_dmarc(): void
    {
        $service = new DomainAuthenticationService();

        $records = $service->buildExpectedRecords('example.com', [
            'selector1' => 'token-1',
            'selector2' => 'token-2',
        ]);

        $this->assertGreaterThanOrEqual(4, count($records));
        $this->assertContains([
            'type' => 'TXT',
            'host' => 'example.com',
            'value' => 'v=spf1 include:amazonses.com ~all',
            'purpose' => 'SPF',
        ], $records);
        $this->assertContains([
            'type' => 'TXT',
            'host' => '_dmarc.example.com',
            'value' => 'v=DMARC1; p=none; rua=mailto:dmarc@example.com; fo=1',
            'purpose' => 'DMARC',
        ], $records);
    }

    public function test_verify_marks_domain_verified_with_complete_snapshot(): void
    {
        $service = new DomainAuthenticationService();

        $result = $service->verify('example.com', [
            'selector1' => 'token-1',
            'selector2' => 'token-2',
        ], [
            ['type' => 'TXT', 'host' => 'example.com', 'value' => 'v=spf1 include:amazonses.com ~all'],
            ['type' => 'TXT', 'host' => '_dmarc.example.com', 'value' => 'v=DMARC1; p=none; rua=mailto:dmarc@example.com; fo=1'],
            ['type' => 'CNAME', 'host' => 'selector1._domainkey.example.com', 'value' => 'token-1.dkim.amazonses.com'],
            ['type' => 'CNAME', 'host' => 'selector2._domainkey.example.com', 'value' => 'token-2.dkim.amazonses.com'],
        ]);

        $this->assertTrue($result['spf_verified']);
        $this->assertTrue($result['dkim_verified']);
        $this->assertTrue($result['dmarc_verified']);
        $this->assertSame('verified', $result['status']);
        $this->assertSame([], $result['missing_records']);
    }

    public function test_verify_reports_pending_when_records_are_missing(): void
    {
        $service = new DomainAuthenticationService();

        $result = $service->verify('example.com', [
            'selector1' => 'token-1',
        ], [
            ['type' => 'TXT', 'host' => 'example.com', 'value' => 'v=spf1 include:amazonses.com ~all'],
        ]);

        $this->assertTrue($result['spf_verified']);
        $this->assertFalse($result['dkim_verified']);
        $this->assertFalse($result['dmarc_verified']);
        $this->assertSame('pending', $result['status']);
        $this->assertNotEmpty($result['missing_records']);
    }
}
