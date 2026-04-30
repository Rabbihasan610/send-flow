<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CampaignAnalyticsController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $days = max(1, min(180, (int) $request->query('days', 30)));
        $since = now()->subDays($days - 1)->startOfDay();

        $campaignSummary = [
            'total_campaigns' => 0,
            'targeted_recipients' => 0,
            'sent_messages' => 0,
            'failed_messages' => 0,
        ];
        $statusBreakdown = collect();

        if (Schema::hasTable('campaigns')) {
            $campaignSummary = [
                'total_campaigns' => (int) DB::table('campaigns')
                    ->where('account_id', $accountId)
                    ->where('created_at', '>=', $since)
                    ->count(),
                'targeted_recipients' => (int) DB::table('campaigns')
                    ->where('account_id', $accountId)
                    ->where('created_at', '>=', $since)
                    ->sum('target_count'),
                'sent_messages' => (int) DB::table('campaigns')
                    ->where('account_id', $accountId)
                    ->where('created_at', '>=', $since)
                    ->sum('sent_count'),
                'failed_messages' => (int) DB::table('campaigns')
                    ->where('account_id', $accountId)
                    ->where('created_at', '>=', $since)
                    ->sum('failed_count'),
            ];

            $statusBreakdown = DB::table('campaigns')
                ->where('account_id', $accountId)
                ->where('created_at', '>=', $since)
                ->select('status', DB::raw('COUNT(*) as total'))
                ->groupBy('status')
                ->get()
                ->map(static fn ($row): array => [
                    'status' => $row->status,
                    'count' => (int) $row->total,
                ])
                ->values();
        }

        $daily = collect();
        if (Schema::hasTable('email_messages')) {
            $daily = DB::table('email_messages')
                ->where('account_id', $accountId)
                ->where('created_at', '>=', $since)
                ->selectRaw('DATE(created_at) as day')
                ->selectRaw("SUM(CASE WHEN status IN ('sent', 'delivered') THEN 1 ELSE 0 END) as sent_count")
                ->selectRaw("SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed_count")
                ->groupBy(DB::raw('DATE(created_at)'))
                ->orderBy(DB::raw('DATE(created_at)'))
                ->get()
                ->map(static fn ($row): array => [
                    'day' => (string) $row->day,
                    'sent_count' => (int) $row->sent_count,
                    'failed_count' => (int) $row->failed_count,
                ])
                ->values();
        }

        return response()->json([
            'window_days' => $days,
            'campaign_summary' => $campaignSummary,
            'status_breakdown' => $statusBreakdown,
            'daily_volume' => $daily,
        ]);
    }

    public function campaign(Request $request, int $campaignId): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $campaign = Campaign::query()
            ->where('account_id', $accountId)
            ->where('id', $campaignId)
            ->firstOrFail();

        $statusBreakdown = collect();
        if (Schema::hasTable('email_messages')) {
            $statusBreakdown = DB::table('email_messages')
                ->where('account_id', $accountId)
                ->where('campaign_id', $campaignId)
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
            $eventBreakdown = DB::table('email_events as events')
                ->join('email_messages as messages', 'messages.id', '=', 'events.email_message_id')
                ->where('messages.account_id', $accountId)
                ->where('messages.campaign_id', $campaignId)
                ->select('events.event_type', DB::raw('COUNT(*) as total'))
                ->groupBy('events.event_type')
                ->get()
                ->map(static fn ($row): array => [
                    'event' => $row->event_type,
                    'count' => (int) $row->total,
                ])
                ->values();
        }

        $failureReasons = collect();
        if (Schema::hasTable('email_messages')) {
            $failureReasons = DB::table('email_messages')
                ->where('account_id', $accountId)
                ->where('campaign_id', $campaignId)
                ->where('status', 'failed')
                ->whereNotNull('last_error_code')
                ->select('last_error_code', DB::raw('COUNT(*) as total'))
                ->groupBy('last_error_code')
                ->orderByDesc('total')
                ->limit(10)
                ->get()
                ->map(static fn ($row): array => [
                    'code' => $row->last_error_code,
                    'count' => (int) $row->total,
                ])
                ->values();
        }

        $dailyTrend = collect();
        if (Schema::hasTable('email_messages')) {
            $dailyTrend = DB::table('email_messages')
                ->where('account_id', $accountId)
                ->where('campaign_id', $campaignId)
                ->selectRaw('DATE(created_at) as day')
                ->selectRaw("SUM(CASE WHEN status IN ('sent', 'delivered') THEN 1 ELSE 0 END) as sent_count")
                ->selectRaw("SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed_count")
                ->groupBy(DB::raw('DATE(created_at)'))
                ->orderBy(DB::raw('DATE(created_at)'))
                ->get()
                ->map(static fn ($row): array => [
                    'day' => (string) $row->day,
                    'sent_count' => (int) $row->sent_count,
                    'failed_count' => (int) $row->failed_count,
                ])
                ->values();
        }

        return response()->json([
            'campaign' => $campaign,
            'status_breakdown' => $statusBreakdown,
            'event_breakdown' => $eventBreakdown,
            'failure_reasons' => $failureReasons,
            'daily_trend' => $dailyTrend,
        ]);
    }
}

