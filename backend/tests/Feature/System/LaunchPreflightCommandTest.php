<?php

namespace Tests\Feature\System;

use Tests\TestCase;

class LaunchPreflightCommandTest extends TestCase
{
    public function test_launch_preflight_command_passes_in_non_production_without_live_checks(): void
    {
        config()->set('app.debug', true);
        config()->set('app.url', 'http://localhost');
        config()->set('queue.default', 'database');
        config()->set('sendflow.queue_connection', 'database');

        $this->artisan('launch:preflight --no-live')
            ->assertExitCode(0);
    }
}

