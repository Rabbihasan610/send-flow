<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;

class AdminDashboardController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $now = now();
        $dayAgo = $now->copy()->subDay();
        $monthStart = $now->copy()->startOfMonth();

        $campaignSummary = $this->campaignSummary($accountId);
        $deliverySummary = $this->deliverySummary($accountId, $dayAgo);
        $audienceSummary = $this->audienceSummary($accountId);
        $domainSummary = $this->domainSummary($accountId);
        $usage = $this->usageSummary($accountId, $monthStart);
        $limits = $this->latestSendingLimits($accountId);
        $quota = $this->latestQuotaSnapshot($accountId);

        return response()->json([
            'kpis' => [
                'campaigns_total' => $campaignSummary['total'],
                'campaigns_active' => $campaignSummary['active'],
                'emails_sent_24h' => $deliverySummary['sent_24h'],
                'emails_failed_24h' => $deliverySummary['failed_24h'],
                'failure_rate_24h' => $deliverySummary['failure_rate_24h'],
                'subscribers_total' => $audienceSummary['subscribers_total'],
                'recipients_total' => $audienceSummary['recipients_total'],
                'verified_domains' => $domainSummary['verified_domains'],
            ],
            'campaign_status_breakdown' => $campaignSummary['status_breakdown'],
            'delivery_status_breakdown' => $deliverySummary['status_breakdown'],
            'usage' => $usage,
            'limits' => $limits,
            'quota' => $quota,
            'alerts' => $this->buildAlerts($deliverySummary, $usage, $limits, $domainSummary, $quota),
            'recent_campaigns' => $this->recentCampaigns($accountId),
        ]);
    }

    public function activity(Request $request): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $items = collect();

        if (Schema::hasTable('audit_logs')) {
            $auditLogs = DB::table('audit_logs')
                ->where('account_id', $accountId)
                ->orderByDesc('id')
                ->limit(20)
                ->get()
                ->map(static fn ($row): array => [
                    'type' => 'audit',
                    'label' => $row->action,
                    'entity' => $row->entity_type,
                    'entity_id' => $row->entity_id,
                    'timestamp' => $row->created_at,
                ]);

            $items = $items->concat($auditLogs);
        }

        if (Schema::hasTable('email_events')) {
            $emailEvents = DB::table('email_events')
                ->where('account_id', $accountId)
                ->orderByDesc('id')
                ->limit(20)
                ->get()
                ->map(static fn ($row): array => [
                    'type' => 'email_event',
                    'label' => $row->event_type,
                    'entity' => 'email_message',
                    'entity_id' => (string) $row->email_message_id,
                    'timestamp' => $row->event_time ?? $row->created_at,
                ]);

            $items = $items->concat($emailEvents);
        }

        $timeline = $items
            ->sortByDesc('timestamp')
            ->values()
            ->take(25);

        return response()->json(['timeline' => $timeline]);
    }

    public function health(Request $request): JsonResponse
    {
        $queues = config('sendflow.queues', []);
        $queueMetrics = [];

        foreach ($queues as $label => $queueName) {
            try {
                $queueMetrics[$label] = [
                    'name' => $queueName,
                    'size' => Queue::size($queueName),
                ];
            } catch (\Throwable) {
                $queueMetrics[$label] = [
                    'name' => $queueName,
                    'size' => null,
                ];
            }
        }

        $dbOk = true;
        try {
            DB::connection()->getPdo();
        } catch (\Throwable) {
            $dbOk = false;
        }

        return response()->json([
            'database' => $dbOk ? 'ok' : 'down',
            'queues' => $queueMetrics,
            'generated_at' => now()->toIso8601String(),
        ]);
    }

    private function campaignSummary(int $accountId): array
    {
        if (! Schema::hasTable('campaigns')) {
            return [
                'total' => 0,
                'active' => 0,
                'status_breakdown' => [],
            ];
        }

        $statusRows = DB::table('campaigns')
            ->where('account_id', $accountId)
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->get();

        $activeStatuses = ['queued', 'processing', 'scheduled', 'sending'];
        $active = (int) $statusRows
            ->whereIn('status', $activeStatuses)
            ->sum('total');

        return [
            'total' => (int) $statusRows->sum('total'),
            'active' => $active,
            'status_breakdown' => $statusRows->map(static fn ($row): array => [
                'status' => $row->status,
                'count' => (int) $row->total,
            ])->values(),
        ];
    }

    private function deliverySummary(int $accountId, \Illuminate\Support\Carbon $dayAgo): array
    {
        if (! Schema::hasTable('email_messages')) {
            return [
                'sent_24h' => 0,
                'failed_24h' => 0,
                'failure_rate_24h' => 0,
                'status_breakdown' => [],
            ];
        }

        $sent24h = (int) DB::table('email_messages')
            ->where('account_id', $accountId)
            ->where('status', 'sent')
            ->where('updated_at', '>=', $dayAgo)
            ->count();

        $failed24h = (int) DB::table('email_messages')
            ->where('account_id', $accountId)
            ->where('status', 'failed')
            ->where('updated_at', '>=', $dayAgo)
            ->count();

        $totalProcessed = $sent24h + $failed24h;
        $failureRate = $totalProcessed > 0
            ? round(($failed24h / $totalProcessed) * 100, 2)
            : 0.0;

        $statusRows = DB::table('email_messages')
            ->where('account_id', $accountId)
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->get()
            ->map(static fn ($row): array => [
                'status' => $row->status,
                'count' => (int) $row->total,
            ])->values();

        return [
            'sent_24h' => $sent24h,
            'failed_24h' => $failed24h,
            'failure_rate_24h' => $failureRate,
            'status_breakdown' => $statusRows,
        ];
    }

    private function audienceSummary(int $accountId): array
    {
        $recipientsTotal = 0;
        $subscribersTotal = 0;

        if (Schema::hasTable('recipients')) {
            $recipientsTotal = (int) DB::table('recipients')
                ->where('account_id', $accountId)
                ->count();
        }

        if (Schema::hasTable('subscribers')) {
            $subscribersTotal = (int) DB::table('subscribers')
                ->where('account_id', $accountId)
                ->where('status', 'subscribed')
                ->count();
        }

        return [
            'recipients_total' => $recipientsTotal,
            'subscribers_total' => $subscribersTotal,
        ];
    }

    private function domainSummary(int $accountId): array
    {
        if (! Schema::hasTable('domain_identities')) {
            return [
                'total_domains' => 0,
                'verified_domains' => 0,
            ];
        }

        $totalDomains = (int) DB::table('domain_identities')
            ->where('account_id', $accountId)
            ->count();

        $verifiedDomains = (int) DB::table('domain_identities')
            ->where('account_id', $accountId)
            ->where('spf_verified', true)
            ->where('dkim_verified', true)
            ->where('dmarc_verified', true)
            ->count();

        return [
            'total_domains' => $totalDomains,
            'verified_domains' => $verifiedDomains,
        ];
    }

    private function usageSummary(int $accountId, \Illuminate\Support\Carbon $monthStart): array
    {
        $hourlyUsage = 0;
        $monthlyUsage = 0;

        if (Schema::hasTable('usage_counters')) {
            $hourlyUsage = (int) DB::table('usage_counters')
                ->where('account_id', $accountId)
                ->where('metric', 'emails_sent_hourly')
                ->orderByDesc('period_start')
                ->value('value') ?? 0;

            $monthlyUsage = (int) DB::table('usage_counters')
                ->where('account_id', $accountId)
                ->where('metric', 'emails_sent_monthly')
                ->where('period_start', '>=', $monthStart)
                ->sum('value');
        }

        if ($monthlyUsage === 0 && Schema::hasTable('email_messages')) {
            $monthlyUsage = (int) DB::table('email_messages')
                ->where('account_id', $accountId)
                ->where('status', 'sent')
                ->where('updated_at', '>=', $monthStart)
                ->count();
        }

        return [
            'hourly_sent' => $hourlyUsage,
            'monthly_sent' => $monthlyUsage,
        ];
    }

    private function latestSendingLimits(int $accountId): array
    {
        if (! Schema::hasTable('sending_limits')) {
            return [
                'hourly_limit' => (int) config('sendflow.default_limits.hourly', 1000),
                'monthly_limit' => (int) config('sendflow.default_limits.monthly', 100000),
                'per_minute_limit' => (int) config('sendflow.default_limits.per_minute', 40),
            ];
        }

        $row = DB::table('sending_limits')
            ->where('account_id', $accountId)
            ->orderByDesc('id')
            ->first();

        if (! $row) {
            return [
                'hourly_limit' => (int) config('sendflow.default_limits.hourly', 1000),
                'monthly_limit' => (int) config('sendflow.default_limits.monthly', 100000),
                'per_minute_limit' => (int) config('sendflow.default_limits.per_minute', 40),
            ];
        }

        return [
            'hourly_limit' => (int) $row->hourly_limit,
            'monthly_limit' => (int) $row->monthly_limit,
            'per_minute_limit' => (int) $row->per_minute_limit,
        ];
    }

    private function latestQuotaSnapshot(int $accountId): ?array
    {
        if (! Schema::hasTable('quota_snapshots')) {
            return null;
        }

        $row = DB::table('quota_snapshots')
            ->where('account_id', $accountId)
            ->orderByDesc('fetched_at')
            ->first();

        if (! $row) {
            return null;
        }

        return [
            'ses_max_24h_send' => (int) $row->ses_max_24h_send,
            'ses_sent_last_24h' => (int) $row->ses_sent_last_24h,
            'ses_max_send_rate' => (float) $row->ses_max_send_rate,
            'fetched_at' => $row->fetched_at,
        ];
    }

    private function recentCampaigns(int $accountId): Collection
    {
        if (! Schema::hasTable('campaigns')) {
            return collect();
        }

        return DB::table('campaigns')
            ->where('account_id', $accountId)
            ->orderByDesc('id')
            ->limit(6)
            ->get([
                'id',
                'name',
                'status',
                'type',
                'scheduled_at',
                'sent_count',
                'failed_count',
                'created_at',
            ]);
    }

    private function buildAlerts(
        array $deliverySummary,
        array $usage,
        array $limits,
        array $domainSummary,
        ?array $quota,
    ): array {
        $alerts = [];

        if ((float) $deliverySummary['failure_rate_24h'] >= 5.0) {
            $alerts[] = [
                'level' => 'warning',
                'message' => 'Failure rate in the last 24h is above 5%. Review recent provider errors.',
            ];
        }

        if ((int) $domainSummary['verified_domains'] === 0) {
            $alerts[] = [
                'level' => 'critical',
                'message' => 'No fully verified sending domain found (SPF, DKIM, DMARC).',
            ];
        }

        $monthlyLimit = max(1, (int) ($limits['monthly_limit'] ?? 1));
        $monthlyUsagePct = ((int) $usage['monthly_sent'] / $monthlyLimit) * 100;
        if ($monthlyUsagePct >= 80) {
            $alerts[] = [
                'level' => 'warning',
                'message' => 'Monthly usage has reached '.round($monthlyUsagePct, 1).'% of account limit.',
            ];
        }

        if ($quota) {
            $remaining = max(0, (int) $quota['ses_max_24h_send'] - (int) $quota['ses_sent_last_24h']);
            if ($remaining < 500) {
                $alerts[] = [
                    'level' => 'warning',
                    'message' => 'SES 24h quota is running low. Remaining sends: '.$remaining.'.',
                ];
            }
        }

        return $alerts;
    }
}

