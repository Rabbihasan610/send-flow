<?php

use App\Application\Services\LaunchReadinessService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('launch:preflight {--no-live : Skip live checks (DB/queue)}', function (LaunchReadinessService $launchReadinessService): int {
    $includeLiveChecks = ! (bool) $this->option('no-live');
    $report = $launchReadinessService->report($includeLiveChecks);

    $rows = array_map(static fn (array $check): array => [
        $check['name'],
        $check['status'],
        $check['details'],
    ], $report['checks']);

    $this->table(['Check', 'Status', 'Details'], $rows);

    if (($report['status'] ?? 'not_ready') !== 'ready') {
        $this->error('Production preflight failed. Resolve failed checks before launch.');

        return 1;
    }

    $this->info('Production preflight passed.');

    return 0;
})->purpose('Run production launch preflight checks');
