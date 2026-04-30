<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Subscriber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class SubscriberController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $perPage = max(1, min(50, (int) $request->query('per_page', 15)));

        $query = Subscriber::query()
            ->where('account_id', $accountId)
            ->orderByDesc('id');

        $search = $request->query('search');
        if (is_string($search) && $search !== '') {
            $query->where('email', 'like', '%'.$search.'%');
        }

        $status = $request->query('status');
        if (is_string($status) && $status !== '') {
            $query->where('status', $status);
        }

        $tag = $request->query('tag');
        if (is_string($tag) && $tag !== '') {
            $query->whereJsonContains('tags_json', $tag);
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
        $payload = $this->validatedPayload($request, $accountId);

        $status = $payload['status'] ?? 'subscribed';

        $subscriber = Subscriber::query()->create([
            'account_id' => $accountId,
            'email' => $payload['email'],
            'normalized_email' => mb_strtolower(trim($payload['email'])),
            'status' => $status,
            'opt_in_at' => $status === 'subscribed' ? now() : null,
            'opt_in_ip' => $request->ip(),
            'unsubscribed_at' => $status === 'unsubscribed' ? now() : null,
            'tags_json' => $payload['tags_json'] ?? [],
        ]);

        $this->logAudit(
            $accountId,
            $userId,
            'subscriber.created',
            'subscriber',
            (string) $subscriber->id,
            null,
            $subscriber->toArray(),
            $request,
        );

        return response()->json([
            'message' => 'Subscriber created',
            'subscriber' => $subscriber,
        ], 201);
    }

    public function show(Request $request, int $subscriberId): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $subscriber = $this->findSubscriberOrFail($accountId, $subscriberId);

        return response()->json(['subscriber' => $subscriber]);
    }

    public function update(Request $request, int $subscriberId): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $subscriber = $this->findSubscriberOrFail($accountId, $subscriberId);
        $payload = $this->validatedPayload($request, $accountId, $subscriber->id);
        $before = $subscriber->toArray();

        $status = $payload['status'] ?? $subscriber->status;
        $subscriber->fill([
            'email' => $payload['email'],
            'normalized_email' => mb_strtolower(trim($payload['email'])),
            'status' => $status,
            'tags_json' => $payload['tags_json'] ?? $subscriber->tags_json ?? [],
        ]);

        if ($status === 'subscribed') {
            $subscriber->opt_in_at = $subscriber->opt_in_at ?? now();
            $subscriber->unsubscribed_at = null;
        } elseif ($status === 'unsubscribed') {
            $subscriber->unsubscribed_at = now();
        }

        $subscriber->save();

        $this->logAudit(
            $accountId,
            $request->user()?->id,
            'subscriber.updated',
            'subscriber',
            (string) $subscriber->id,
            $before,
            $subscriber->toArray(),
            $request,
        );

        return response()->json([
            'message' => 'Subscriber updated',
            'subscriber' => $subscriber,
        ]);
    }

    public function unsubscribe(Request $request, int $subscriberId): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $subscriber = $this->findSubscriberOrFail($accountId, $subscriberId);
        $before = $subscriber->toArray();

        $subscriber->forceFill([
            'status' => 'unsubscribed',
            'unsubscribed_at' => now(),
        ])->save();

        $this->logAudit(
            $accountId,
            $request->user()?->id,
            'subscriber.unsubscribed',
            'subscriber',
            (string) $subscriber->id,
            $before,
            $subscriber->toArray(),
            $request,
        );

        return response()->json([
            'message' => 'Subscriber unsubscribed',
            'subscriber' => $subscriber,
        ]);
    }

    public function resubscribe(Request $request, int $subscriberId): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $subscriber = $this->findSubscriberOrFail($accountId, $subscriberId);
        $before = $subscriber->toArray();

        $subscriber->forceFill([
            'status' => 'subscribed',
            'opt_in_at' => now(),
            'opt_in_ip' => $request->ip(),
            'unsubscribed_at' => null,
        ])->save();

        $this->logAudit(
            $accountId,
            $request->user()?->id,
            'subscriber.resubscribed',
            'subscriber',
            (string) $subscriber->id,
            $before,
            $subscriber->toArray(),
            $request,
        );

        return response()->json([
            'message' => 'Subscriber resubscribed',
            'subscriber' => $subscriber,
        ]);
    }

    public function destroy(Request $request, int $subscriberId): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $subscriber = $this->findSubscriberOrFail($accountId, $subscriberId);
        $before = $subscriber->toArray();
        $subscriber->delete();

        $this->logAudit(
            $accountId,
            $request->user()?->id,
            'subscriber.deleted',
            'subscriber',
            (string) $subscriberId,
            $before,
            null,
            $request,
        );

        return response()->json(['message' => 'Subscriber deleted']);
    }

    private function validatedPayload(Request $request, int $accountId, ?int $subscriberId = null): array
    {
        return $request->validate([
            'email' => [
                'required',
                'email',
                'max:190',
                Rule::unique('subscribers', 'normalized_email')
                    ->where(static fn ($query) => $query->where('account_id', $accountId))
                    ->ignore($subscriberId),
            ],
            'status' => ['nullable', 'string', Rule::in(['subscribed', 'unsubscribed', 'suppressed'])],
            'tags_json' => ['nullable', 'array'],
        ]);
    }

    private function findSubscriberOrFail(int $accountId, int $subscriberId): Subscriber
    {
        return Subscriber::query()
            ->where('account_id', $accountId)
            ->where('id', $subscriberId)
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

