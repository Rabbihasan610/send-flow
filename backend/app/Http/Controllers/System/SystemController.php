<?php

namespace App\Http\Controllers\System;

use App\Application\Services\LaunchReadinessService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class SystemController extends Controller
{
    public function __construct(
        private readonly LaunchReadinessService $launchReadinessService,
    ) {
    }

    public function health(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'service' => config('app.name'),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function ready(): JsonResponse
    {
        $report = $this->launchReadinessService->report(includeLiveChecks: true);

        if (($report['status'] ?? 'not_ready') !== 'ready') {
            return response()->json($report, 503);
        }

        return response()->json([
            'status' => 'ready',
            'timestamp' => now()->toIso8601String(),
            'checks' => $report['checks'] ?? [],
        ]);
    }
}
