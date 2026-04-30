<?php

namespace App\Application\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

class LaunchReadinessService
{
    /**
     * @return array{
     *   status:string,
     *   checks:array<int,array{name:string,status:string,details:string}>
     * }
     */
    public function report(bool $includeLiveChecks = true): array
    {
        $checks = [];
        $isProduction = app()->environment('production');

        $this->pushConfigCheck(
            $checks,
            'APP_DEBUG disabled',
            ! (bool) config('app.debug'),
            'Set APP_DEBUG=false in production.',
            $isProduction,
        );

        $this->pushConfigCheck(
            $checks,
            'HTTPS URL configured',
            str_starts_with((string) config('app.url', ''), 'https://'),
            'APP_URL should start with https:// for production links.',
            $isProduction,
        );

        $this->pushConfigCheck(
            $checks,
            'Redis queue enabled',
            (string) config('queue.default') === 'redis',
            'QUEUE_CONNECTION should be redis.',
            $isProduction,
        );

        $this->pushConfigCheck(
            $checks,
            'Sendflow queue connection',
            (string) config('sendflow.queue_connection', config('queue.default')) === 'redis',
            'SENDFLOW_QUEUE_CONNECTION should resolve to redis.',
            $isProduction,
        );

        $this->pushConfigCheck(
            $checks,
            'SES webhook secret configured',
            trim((string) config('sendflow.ses.webhook_secret', '')) !== '',
            'Set SES_WEBHOOK_SECRET to protect webhook endpoint.',
            $isProduction,
        );

        $this->pushConfigCheck(
            $checks,
            'Force HTTPS middleware',
            (bool) config('security.force_https', false),
            'Set SECURITY_FORCE_HTTPS=true in production.',
            $isProduction,
        );

        if ($includeLiveChecks) {
            $this->pushLiveChecks($checks);
        }

        $failed = array_filter($checks, static fn (array $check): bool => $check['status'] !== 'ok');

        return [
            'status' => $failed === [] ? 'ready' : 'not_ready',
            'checks' => $checks,
        ];
    }

    /**
     * @param  array<int,array{name:string,status:string,details:string}>  $checks
     */
    private function pushConfigCheck(array &$checks, string $name, bool $ok, string $failureHint, bool $required): void
    {
        if (! $required) {
            $checks[] = [
                'name' => $name,
                'status' => 'ok',
                'details' => 'Skipped outside production environment.',
            ];

            return;
        }

        $checks[] = [
            'name' => $name,
            'status' => $ok ? 'ok' : 'failed',
            'details' => $ok ? 'OK' : $failureHint,
        ];
    }

    /**
     * @param  array<int,array{name:string,status:string,details:string}>  $checks
     */
    private function pushLiveChecks(array &$checks): void
    {
        try {
            DB::connection()->getPdo();
            $checks[] = [
                'name' => 'Database connectivity',
                'status' => 'ok',
                'details' => 'Database connection established.',
            ];
        } catch (\Throwable $exception) {
            $checks[] = [
                'name' => 'Database connectivity',
                'status' => 'failed',
                'details' => 'Database check failed: '.$exception->getMessage(),
            ];
        }

        try {
            $queue = (string) config('sendflow.queues.emails_bulk', 'emails-bulk');
            Queue::size($queue);
            $checks[] = [
                'name' => 'Queue connectivity',
                'status' => 'ok',
                'details' => 'Queue backend reachable for '.$queue.'.',
            ];
        } catch (\Throwable $exception) {
            $checks[] = [
                'name' => 'Queue connectivity',
                'status' => 'failed',
                'details' => 'Queue check failed: '.$exception->getMessage(),
            ];
        }
    }
}
