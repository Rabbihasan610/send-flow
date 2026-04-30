<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessCampaignSendJob;
use App\Models\AuditLog;
use App\Models\Campaign;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class CampaignController extends Controller
{
    private const MUTABLE_STATUSES = ['draft', 'scheduled'];

    public function index(Request $request): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $perPage = max(1, min(50, (int) $request->query('per_page', 15)));

        $query = Campaign::query()
            ->where('account_id', $accountId)
            ->orderByDesc('id');

        $status = $request->query('status');
        if (is_string($status) && $status !== '') {
            $query->where('status', $status);
        }

        $type = $request->query('type');
        if (is_string($type) && $type !== '') {
            $query->where('type', $type);
        }

        $search = $request->query('search');
        if (is_string($search) && $search !== '') {
            $query->where('name', 'like', '%'.$search.'%');
        }

        $paginated = $query->paginate($perPage);

        return response()->json([
            'data' => $paginated->items(),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
                'last_page' => $paginated->lastPage(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $user = $request->user();

        $payload = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'type' => ['required', 'string', 'in:bulk,transactional'],
            'email_template_id' => ['nullable', 'integer'],
            'subject_override' => ['nullable', 'string', 'max:255'],
            'from_name' => ['nullable', 'string', 'max:160'],
            'from_email' => ['required', 'email', 'max:190'],
            'reply_to' => ['nullable', 'email', 'max:190'],
            'recipient_list_ids' => ['sometimes', 'array'],
            'recipient_list_ids.*' => ['integer'],
        ]);

        $campaign = Campaign::query()->create([
            'account_id' => $accountId,
            'name' => $payload['name'],
            'type' => $payload['type'],
            'email_template_id' => $payload['email_template_id'] ?? null,
            'subject_override' => $payload['subject_override'] ?? null,
            'from_name' => $payload['from_name'] ?? null,
            'from_email' => $payload['from_email'],
            'reply_to' => $payload['reply_to'] ?? null,
            'status' => 'draft',
            'created_by' => $user?->id,
        ]);

        if (array_key_exists('recipient_list_ids', $payload)) {
            $recipientListIds = $this->validRecipientListIdsForAccount($accountId, $payload['recipient_list_ids'] ?? []);
            $this->syncCampaignTargets($campaign->id, $recipientListIds);
        }

        $this->logAudit($accountId, $user?->id, 'campaign.created', 'campaign', (string) $campaign->id, null, $campaign->toArray(), $request);

        return response()->json([
            'message' => 'Campaign created',
            'campaign' => $campaign,
        ], 201);
    }

    public function show(Request $request, int $campaignId): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $campaign = $this->findCampaignOrFail($accountId, $campaignId);

        $messageStats = $this->campaignMessageStats($accountId, $campaignId);

        return response()->json([
            'campaign' => $campaign,
            'message_stats' => $messageStats,
        ]);
    }

    public function update(Request $request, int $campaignId): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $campaign = $this->findCampaignOrFail($accountId, $campaignId);

        if (! in_array($campaign->status, self::MUTABLE_STATUSES, true)) {
            return response()->json([
                'message' => 'Only draft or scheduled campaigns can be updated.',
            ], 409);
        }

        $payload = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'type' => ['required', 'string', 'in:bulk,transactional'],
            'email_template_id' => ['nullable', 'integer'],
            'subject_override' => ['nullable', 'string', 'max:255'],
            'from_name' => ['nullable', 'string', 'max:160'],
            'from_email' => ['required', 'email', 'max:190'],
            'reply_to' => ['nullable', 'email', 'max:190'],
            'recipient_list_ids' => ['sometimes', 'array'],
            'recipient_list_ids.*' => ['integer'],
        ]);

        $before = $campaign->toArray();

        $campaignData = $payload;
        unset($campaignData['recipient_list_ids']);

        $campaign->fill($campaignData);
        $campaign->save();

        if (array_key_exists('recipient_list_ids', $payload)) {
            $recipientListIds = $this->validRecipientListIdsForAccount($accountId, $payload['recipient_list_ids'] ?? []);
            $this->syncCampaignTargets($campaign->id, $recipientListIds);
        }

        $this->logAudit(
            $accountId,
            $request->user()?->id,
            'campaign.updated',
            'campaign',
            (string) $campaign->id,
            $before,
            $campaign->toArray(),
            $request,
        );

        return response()->json([
            'message' => 'Campaign updated',
            'campaign' => $campaign,
        ]);
    }

    public function destroy(Request $request, int $campaignId): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $campaign = $this->findCampaignOrFail($accountId, $campaignId);

        if (! in_array($campaign->status, ['draft', 'scheduled', 'canceled'], true)) {
            return response()->json([
                'message' => 'Only draft, scheduled, or canceled campaigns can be deleted.',
            ], 409);
        }

        $before = $campaign->toArray();
        $campaign->delete();

        $this->logAudit(
            $accountId,
            $request->user()?->id,
            'campaign.deleted',
            'campaign',
            (string) $campaignId,
            $before,
            null,
            $request,
        );

        return response()->json(['message' => 'Campaign deleted']);
    }

    public function schedule(Request $request, int $campaignId): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $campaign = $this->findCampaignOrFail($accountId, $campaignId);

        if (! in_array($campaign->status, self::MUTABLE_STATUSES, true)) {
            return response()->json([
                'message' => 'Campaign cannot be scheduled in current state.',
            ], 409);
        }

        $payload = $request->validate([
            'scheduled_at' => ['required', 'date', 'after:now'],
        ]);

        $before = $campaign->toArray();

        $campaign->forceFill([
            'status' => 'scheduled',
            'scheduled_at' => $payload['scheduled_at'],
        ])->save();

        $this->logAudit(
            $accountId,
            $request->user()?->id,
            'campaign.scheduled',
            'campaign',
            (string) $campaign->id,
            $before,
            $campaign->toArray(),
            $request,
        );

        return response()->json([
            'message' => 'Campaign scheduled',
            'campaign' => $campaign,
        ]);
    }

    public function sendNow(Request $request, int $campaignId): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $campaign = $this->findCampaignOrFail($accountId, $campaignId);

        if (! in_array($campaign->status, ['draft', 'scheduled'], true)) {
            return response()->json([
                'message' => 'Only draft or scheduled campaigns can be queued for sending.',
            ], 409);
        }

        if (! $campaign->email_template_id) {
            return response()->json([
                'message' => 'Campaign must reference an active template before sending.',
            ], 409);
        }

        if (Schema::hasTable('campaign_targets')) {
            $hasTargets = DB::table('campaign_targets')
                ->where('campaign_id', $campaign->id)
                ->exists();

            if (! $hasTargets) {
                return response()->json([
                    'message' => 'Campaign has no audience targets. Attach at least one recipient list.',
                ], 409);
            }
        }

        DB::transaction(function () use ($campaign, $accountId, $request): void {
            $before = $campaign->toArray();

            $campaign->forceFill([
                'status' => 'queued',
                'started_at' => now(),
                'scheduled_at' => null,
            ])->save();

            if (Schema::hasTable('campaign_jobs')) {
                DB::table('campaign_jobs')->insert([
                    'account_id' => $accountId,
                    'campaign_id' => $campaign->id,
                    'batch_no' => 1,
                    'status' => 'pending',
                    'queued_count' => 0,
                    'sent_count' => 0,
                    'failed_count' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $this->logAudit(
                $accountId,
                $request->user()?->id,
                'campaign.queued',
                'campaign',
                (string) $campaign->id,
                $before,
                $campaign->toArray(),
                $request,
            );
        });

        ProcessCampaignSendJob::dispatch($campaign->id, $accountId)
            ->onConnection((string) config('sendflow.queue_connection', config('queue.default')))
            ->onQueue((string) config('sendflow.queues.emails_bulk', 'emails-bulk'));

        return response()->json([
            'message' => 'Campaign queued for sending',
            'campaign' => $campaign->fresh(),
        ]);
    }

    public function cancel(Request $request, int $campaignId): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $campaign = $this->findCampaignOrFail($accountId, $campaignId);

        if (! in_array($campaign->status, ['scheduled', 'queued', 'sending'], true)) {
            return response()->json([
                'message' => 'Only scheduled or in-progress campaigns can be canceled.',
            ], 409);
        }

        $before = $campaign->toArray();

        $campaign->forceFill([
            'status' => 'canceled',
            'completed_at' => now(),
        ])->save();

        $this->logAudit(
            $accountId,
            $request->user()?->id,
            'campaign.canceled',
            'campaign',
            (string) $campaign->id,
            $before,
            $campaign->toArray(),
            $request,
        );

        return response()->json([
            'message' => 'Campaign canceled',
            'campaign' => $campaign,
        ]);
    }

    private function findCampaignOrFail(int $accountId, int $campaignId): Campaign
    {
        return Campaign::query()
            ->where('account_id', $accountId)
            ->where('id', $campaignId)
            ->firstOrFail();
    }

    private function campaignMessageStats(int $accountId, int $campaignId): array
    {
        if (! Schema::hasTable('email_messages')) {
            return [];
        }

        return DB::table('email_messages')
            ->where('account_id', $accountId)
            ->where('campaign_id', $campaignId)
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->get()
            ->map(static fn ($row): array => [
                'status' => $row->status,
                'count' => (int) $row->total,
            ])
            ->values()
            ->all();
    }

    private function validRecipientListIdsForAccount(int $accountId, array $recipientListIds): array
    {
        if ($recipientListIds === [] || ! Schema::hasTable('recipient_lists')) {
            return [];
        }

        $uniqueIds = array_values(array_unique(array_map(static fn ($id): int => (int) $id, $recipientListIds)));

        $validIds = DB::table('recipient_lists')
            ->where('account_id', $accountId)
            ->whereIn('id', $uniqueIds)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if (count($validIds) !== count($uniqueIds)) {
            throw ValidationException::withMessages([
                'recipient_list_ids' => ['One or more recipient lists are invalid for this account.'],
            ]);
        }

        return $validIds;
    }

    private function syncCampaignTargets(int $campaignId, array $recipientListIds): void
    {
        if (! Schema::hasTable('campaign_targets')) {
            return;
        }

        DB::table('campaign_targets')
            ->where('campaign_id', $campaignId)
            ->delete();

        if ($recipientListIds === []) {
            return;
        }

        $timestamp = now();
        $rows = array_map(static fn (int $listId): array => [
            'campaign_id' => $campaignId,
            'recipient_list_id' => $listId,
            'segment_filter_json' => null,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ], $recipientListIds);

        DB::table('campaign_targets')->insert($rows);
    }

    private function logAudit(
        int $accountId,
        ?int $actorUserId,
        string $action,
        string $entityType,
        string $entityId,
        ?array $before,
        ?array $after,
        Request $request,
    ): void {
        if (! Schema::hasTable('audit_logs')) {
            return;
        }

        AuditLog::query()->create([
            'account_id' => $accountId,
            'actor_user_id' => $actorUserId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'before_json' => $before,
            'after_json' => $after,
            'ip' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 500),
            'created_at' => now(),
        ]);
    }
}
