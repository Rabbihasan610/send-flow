<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class InfrastructureConfigTest extends TestCase
{
    public function test_supervisor_config_includes_scheduler_and_worker_groups(): void
    {
        $path = dirname(__DIR__, 3).'/infra/supervisor/sendpilot-workers.conf';
        $content = file_get_contents($path);

        $this->assertIsString($content);
        $this->assertStringContainsString('[program:sendpilot-scheduler]', $content);
        $this->assertStringContainsString('[group:sendpilot-workers]', $content);
        $this->assertStringContainsString('queue:work redis --queue=emails-high', $content);
        $this->assertStringContainsString('queue:work redis --queue=emails-bulk,emails-retry', $content);
    }

    public function test_deploy_script_runs_optimization_and_health_checks(): void
    {
        $path = dirname(__DIR__, 3).'/infra/scripts/deploy.sh';
        $content = file_get_contents($path);

        $this->assertIsString($content);
        $this->assertStringContainsString('artisan optimize:clear', $content);
        $this->assertStringContainsString('artisan config:cache', $content);
        $this->assertStringContainsString('artisan route:cache', $content);
        $this->assertStringContainsString('api/v1/health', $content);
        $this->assertStringContainsString('api/v1/ready', $content);
    }

    public function test_nginx_config_enforces_https_and_hsts(): void
    {
        $path = dirname(__DIR__, 3).'/infra/nginx/sendpilot.conf';
        $content = file_get_contents($path);

        $this->assertIsString($content);
        $this->assertStringContainsString('return 301 https://$host$request_uri;', $content);
        $this->assertStringContainsString('listen 443 ssl http2;', $content);
        $this->assertStringContainsString('Strict-Transport-Security', $content);
    }
}

