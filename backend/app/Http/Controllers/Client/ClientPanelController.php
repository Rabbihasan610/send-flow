<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ClientPanelController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $monthStart = now()->startOfMonth();

        $limits = $this->limitsSummary($accountId);
        $usage = $this->usageSummary($accountId, $monthStart);
        $domains = $this->domainSummary($accountId);
        $recentCampaigns = $this->recentCampaigns($accountId);
        $deliverability = $this->deliverabilitySummary($accountId);

        return response()->json([
            'workspace' => [
                'usage' => $usage,
                'limits' => $limits,
                'usage_percent' => [
                    'monthly' => $this->toPercentage($usage['monthly_sent'], $limits['monthly_limit']),
                    'hourly' => $this->toPercentage($usage['hourly_sent'], $limits['hourly_limit']),
                ],
                'deliverability' => $deliverability,
                'domains' => $domains,
                'recent_campaigns' => $recentCampaigns,
            ],
        ]);
    }

    public function deliverability(Request $request): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $since = now()->subDays(7);

        $messageBreakdown = collect();
        if (Schema::hasTable('email_messages')) {
            $messageBreakdown = DB::table('email_messages')
                ->where('account_id', $accountId)
                ->where('updated_at', '>=', $since)
                ->select('status', DB::raw('COUNT(*) as total'))
                ->groupBy('status')
                ->get()
                ->map(static fn ($row): array => [
                    'status' => $row->status,
                    'count' => (int) $row->total,
                ])
                ->values();
        }

        $eventBreakdown = collect();
        if (Schema::hasTable('email_events')) {
            $eventBreakdown = DB::table('email_events')
                ->where('account_id', $accountId)
                ->where('created_at', '>=', $since)
                ->select('event_type', DB::raw('COUNT(*) as total'))
                ->groupBy('event_type')
                ->get()
                ->map(static fn ($row): array => [
                    'event' => $row->event_type,
                    'count' => (int) $row->total,
                ])
                ->values();
        }

        return response()->json([
            'window_days' => 7,
            'message_status' => $messageBreakdown,
            'events' => $eventBreakdown,
        ]);
    }

    public function activity(Request $request): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $timeline = collect();

        if (Schema::hasTable('audit_logs')) {
            $audit = DB::table('audit_logs')
                ->where('account_id', $accountId)
                ->orderByDesc('id')
                ->limit(20)
                ->get()
                ->map(static fn ($row): array => [
                    'type' => 'audit',
                    'title' => $row->action,
                    'context' => $row->entity_type.' #'.$row->entity_id,
                    'timestamp' => $row->created_at,
                ]);

            $timeline = $timeline->concat($audit);
        }

        if (Schema::hasTable('email_events')) {
            $events = DB::table('email_events')
                ->where('account_id', $accountId)
                ->orderByDesc('id')
                ->limit(20)
                ->get()
                ->map(static fn ($row): array => [
                    'type' => 'event',
                    'title' => $row->event_type,
                    'context' => 'Email #'.$row->email_message_id,
                    'timestamp' => $row->event_time ?? $row->created_at,
                ]);

            $timeline = $timeline->concat($events);
        }

        return response()->json([
            'timeline' => $timeline
                ->sortByDesc('timestamp')
                ->values()
                ->take(25),
        ]);
    }

    private function limitsSummary(int $accountId): array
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

    private function usageSummary(int $accountId, \Illuminate\Support\Carbon $monthStart): array
    {
        $hourlySent = 0;
        $monthlySent = 0;

        if (Schema::hasTable('usage_counters')) {
            $hourlySent = (int) DB::table('usage_counters')
                ->where('account_id', $accountId)
                ->where('metric', 'emails_sent_hourly')
                ->orderByDesc('period_start')
                ->value('value') ?? 0;

            $monthlySent = (int) DB::table('usage_counters')
                ->where('account_id', $accountId)
                ->where('metric', 'emails_sent_monthly')
                ->where('period_start', '>=', $monthStart)
                ->sum('value');
        }

        if ($monthlySent === 0 && Schema::hasTable('email_messages')) {
            $monthlySent = (int) DB::table('email_messages')
                ->where('account_id', $accountId)
                ->where('status', 'sent')
                ->where('updated_at', '>=', $monthStart)
                ->count();
        }

        return [
            'hourly_sent' => $hourlySent,
            'monthly_sent' => $monthlySent,
        ];
    }

    private function domainSummary(int $accountId): array
    {
        if (! Schema::hasTable('domain_identities')) {
            return [
                'total' => 0,
                'verified' => 0,
                'pending' => 0,
            ];
        }

        $total = (int) DB::table('domain_identities')
            ->where('account_id', $accountId)
            ->count();

        $verified = (int) DB::table('domain_identities')
            ->where('account_id', $accountId)
            ->where('spf_verified', true)
            ->where('dkim_verified', true)
            ->where('dmarc_verified', true)
            ->count();

        return [
            'total' => $total,
            'verified' => $verified,
            'pending' => max(0, $total - $verified),
        ];
    }

    private function deliverabilitySummary(int $accountId): array
    {
        $dayAgo = now()->subDay();
        if (! Schema::hasTable('email_messages')) {
            return [
                'sent_24h' => 0,
                'failed_24h' => 0,
                'failure_rate_24h' => 0,
            ];
        }

        $sent = (int) DB::table('email_messages')
            ->where('account_id', $accountId)
            ->where('status', 'sent')
            ->where('updated_at', '>=', $dayAgo)
            ->count();

        $failed = (int) DB::table('email_messages')
            ->where('account_id', $accountId)
            ->where('status', 'failed')
            ->where('updated_at', '>=', $dayAgo)
            ->count();

        $processed = $sent + $failed;
        $failureRate = $processed > 0 ? round(($failed / $processed) * 100, 2) : 0.0;

        return [
            'sent_24h' => $sent,
            'failed_24h' => $failed,
            'failure_rate_24h' => $failureRate,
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
            ->limit(8)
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

    private function toPercentage(int $value, int $limit): int
    {
        if ($limit <= 0) {
            return 0;
        }

        return (int) min(100, round(($value / $limit) * 100));
    }
}

