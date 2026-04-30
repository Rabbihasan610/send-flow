<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Recipient;
use App\Models\RecipientList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RecipientController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $perPage = max(1, min(50, (int) $request->query('per_page', 15)));

        $query = Recipient::query()
            ->where('account_id', $accountId)
            ->with(['lists:id,name'])
            ->withCount('lists')
            ->orderByDesc('id');

        $search = $request->query('search');
        if (is_string($search) && $search !== '') {
            $query->where(function ($inner) use ($search): void {
                $inner->where('email', 'like', '%'.$search.'%')
                    ->orWhere('first_name', 'like', '%'.$search.'%')
                    ->orWhere('last_name', 'like', '%'.$search.'%');
            });
        }

        $status = $request->query('status');
        if (is_string($status) && $status !== '') {
            $query->where('status', $status);
        }

        $listId = $request->query('list_id');
        if (is_string($listId) && $listId !== '') {
            $query->whereHas('lists', static fn ($listQuery) => $listQuery->where('recipient_lists.id', $listId));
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
        $userId = $request->user()?->id;
        $payload = $this->validatedRecipientPayload($request, $accountId);
        $normalizedEmail = mb_strtolower(trim($payload['email']));

        $recipient = Recipient::query()->create([
            'account_id' => $accountId,
            'email' => $payload['email'],
            'normalized_email' => $normalizedEmail,
            'first_name' => $payload['first_name'] ?? null,
            'last_name' => $payload['last_name'] ?? null,
            'attributes_json' => $payload['attributes_json'] ?? [],
            'status' => $payload['status'] ?? 'active',
            'source' => $payload['source'] ?? 'manual',
        ]);

        $listIds = $this->validListIdsForAccount($accountId, $payload['list_ids'] ?? []);
        if ($listIds !== []) {
            $recipient->lists()->sync($listIds);
        }

        $this->logAudit(
            $accountId,
            $userId,
            'recipient.created',
            'recipient',
            (string) $recipient->id,
            null,
            $recipient->fresh()?->toArray(),
            $request,
        );

        return response()->json([
            'message' => 'Recipient created',
            'recipient' => $recipient->load('lists:id,name'),
        ], 201);
    }

    public function show(Request $request, int $recipientId): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $recipient = $this->findRecipientOrFail($accountId, $recipientId)->load('lists:id,name');

        return response()->json(['recipient' => $recipient]);
    }

    public function update(Request $request, int $recipientId): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $userId = $request->user()?->id;
        $recipient = $this->findRecipientOrFail($accountId, $recipientId);

        $payload = $this->validatedRecipientPayload($request, $accountId, $recipient->id);
        $before = $recipient->toArray();

        $recipient->fill([
            'email' => $payload['email'],
            'normalized_email' => mb_strtolower(trim($payload['email'])),
            'first_name' => $payload['first_name'] ?? null,
            'last_name' => $payload['last_name'] ?? null,
            'attributes_json' => $payload['attributes_json'] ?? [],
            'status' => $payload['status'] ?? 'active',
            'source' => $payload['source'] ?? $recipient->source,
        ]);
        $recipient->save();

        if (array_key_exists('list_ids', $payload)) {
            $listIds = $this->validListIdsForAccount($accountId, $payload['list_ids'] ?? []);
            $recipient->lists()->sync($listIds);
        }

        $this->logAudit(
            $accountId,
            $userId,
            'recipient.updated',
            'recipient',
            (string) $recipient->id,
            $before,
            $recipient->fresh()?->toArray(),
            $request,
        );

        return response()->json([
            'message' => 'Recipient updated',
            'recipient' => $recipient->fresh()->load('lists:id,name'),
        ]);
    }

    public function destroy(Request $request, int $recipientId): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $recipient = $this->findRecipientOrFail($accountId, $recipientId);
        $before = $recipient->toArray();
        $recipient->delete();

        $this->logAudit(
            $accountId,
            $request->user()?->id,
            'recipient.deleted',
            'recipient',
            (string) $recipientId,
            $before,
            null,
            $request,
        );

        return response()->json(['message' => 'Recipient deleted']);
    }

    public function lists(Request $request): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $lists = RecipientList::query()
            ->where('account_id', $accountId)
            ->withCount('recipients')
            ->orderByDesc('id')
            ->get();

        return response()->json(['lists' => $lists]);
    }

    public function createList(Request $request): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $userId = $request->user()?->id;
        $payload = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_dynamic' => ['nullable', 'boolean'],
            'filter_json' => ['nullable', 'array'],
            'recipient_ids' => ['nullable', 'array'],
            'recipient_ids.*' => ['integer'],
        ]);

        $list = RecipientList::query()->create([
            'account_id' => $accountId,
            'name' => $payload['name'],
            'description' => $payload['description'] ?? null,
            'is_dynamic' => $payload['is_dynamic'] ?? false,
            'filter_json' => $payload['filter_json'] ?? null,
            'created_by' => $userId,
        ]);

        if (! empty($payload['recipient_ids'])) {
            $recipientIds = $this->validRecipientIdsForAccount($accountId, $payload['recipient_ids']);
            $list->recipients()->sync($recipientIds);
        }

        $this->logAudit(
            $accountId,
            $userId,
            'recipient_list.created',
            'recipient_list',
            (string) $list->id,
            null,
            $list->toArray(),
            $request,
        );

        return response()->json([
            'message' => 'Recipient list created',
            'list' => $list->loadCount('recipients'),
        ], 201);
    }

    public function updateList(Request $request, int $listId): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $list = $this->findListOrFail($accountId, $listId);
        $before = $list->toArray();

        $payload = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_dynamic' => ['nullable', 'boolean'],
            'filter_json' => ['nullable', 'array'],
        ]);

        $list->fill([
            'name' => $payload['name'],
            'description' => $payload['description'] ?? null,
            'is_dynamic' => $payload['is_dynamic'] ?? $list->is_dynamic,
            'filter_json' => $payload['filter_json'] ?? $list->filter_json,
        ])->save();

        $this->logAudit(
            $accountId,
            $request->user()?->id,
            'recipient_list.updated',
            'recipient_list',
            (string) $listId,
            $before,
            $list->toArray(),
            $request,
        );

        return response()->json([
            'message' => 'Recipient list updated',
            'list' => $list->loadCount('recipients'),
        ]);
    }

    public function deleteList(Request $request, int $listId): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $list = $this->findListOrFail($accountId, $listId);

        if (Schema::hasTable('campaign_targets') && Schema::hasTable('campaigns')) {
            $usedByActiveCampaign = DB::table('campaign_targets')
                ->join('campaigns', 'campaigns.id', '=', 'campaign_targets.campaign_id')
                ->where('campaign_targets.recipient_list_id', $list->id)
                ->where('campaigns.account_id', $accountId)
                ->whereNotIn('campaigns.status', ['completed', 'failed', 'canceled'])
                ->exists();

            if ($usedByActiveCampaign) {
                return response()->json([
                    'message' => 'Recipient list is attached to active campaigns and cannot be deleted.',
                ], 409);
            }
        }

        $before = $list->toArray();
        $list->delete();

        $this->logAudit(
            $accountId,
            $request->user()?->id,
            'recipient_list.deleted',
            'recipient_list',
            (string) $listId,
            $before,
            null,
            $request,
        );

        return response()->json(['message' => 'Recipient list deleted']);
    }

    public function attachRecipients(Request $request, int $listId): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $list = $this->findListOrFail($accountId, $listId);

        $payload = $request->validate([
            'recipient_ids' => ['required', 'array', 'min:1'],
            'recipient_ids.*' => ['integer'],
        ]);

        $recipientIds = $this->validRecipientIdsForAccount($accountId, $payload['recipient_ids']);
        $list->recipients()->syncWithoutDetaching($recipientIds);

        return response()->json([
            'message' => 'Recipients added to list',
            'list' => $list->fresh()->loadCount('recipients'),
        ]);
    }

    public function detachRecipients(Request $request, int $listId): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $list = $this->findListOrFail($accountId, $listId);

        $payload = $request->validate([
            'recipient_ids' => ['required', 'array', 'min:1'],
            'recipient_ids.*' => ['integer'],
        ]);

        $recipientIds = $this->validRecipientIdsForAccount($accountId, $payload['recipient_ids']);
        $list->recipients()->detach($recipientIds);

        return response()->json([
            'message' => 'Recipients removed from list',
            'list' => $list->fresh()->loadCount('recipients'),
        ]);
    }

    private function validatedRecipientPayload(Request $request, int $accountId, ?int $recipientId = null): array
    {
        return $request->validate([
            'email' => [
                'required',
                'email',
                'max:190',
                Rule::unique('recipients', 'normalized_email')
                    ->where(static fn ($query) => $query->where('account_id', $accountId))
                    ->ignore($recipientId),
            ],
            'first_name' => ['nullable', 'string', 'max:80'],
            'last_name' => ['nullable', 'string', 'max:80'],
            'attributes_json' => ['nullable', 'array'],
            'status' => ['nullable', 'string', Rule::in(['active', 'inactive', 'bounced', 'suppressed'])],
            'source' => ['nullable', 'string', 'max:32'],
            'list_ids' => ['sometimes', 'array'],
            'list_ids.*' => ['integer'],
        ]);
    }

    private function validListIdsForAccount(int $accountId, array $listIds): array
    {
        if ($listIds === []) {
            return [];
        }

        $valid = RecipientList::query()
            ->where('account_id', $accountId)
            ->whereIn('id', $listIds)
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        if (count($valid) !== count(array_unique($listIds))) {
            throw ValidationException::withMessages([
                'list_ids' => ['One or more recipient lists are invalid for this account.'],
            ]);
        }

        return $valid;
    }

    private function validRecipientIdsForAccount(int $accountId, array $recipientIds): array
    {
        if ($recipientIds === []) {
            return [];
        }

        $valid = Recipient::query()
            ->where('account_id', $accountId)
            ->whereIn('id', $recipientIds)
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        if (count($valid) !== count(array_unique($recipientIds))) {
            throw ValidationException::withMessages([
                'recipient_ids' => ['One or more recipients are invalid for this account.'],
            ]);
        }

        return $valid;
    }

    private function findRecipientOrFail(int $accountId, int $recipientId): Recipient
    {
        return Recipient::query()
            ->where('account_id', $accountId)
            ->where('id', $recipientId)
            ->firstOrFail();
    }

    private function findListOrFail(int $accountId, int $listId): RecipientList
    {
        return RecipientList::query()
            ->where('account_id', $accountId)
            ->where('id', $listId)
            ->firstOrFail();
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

