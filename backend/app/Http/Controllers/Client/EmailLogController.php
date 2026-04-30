<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Jobs\RetryEmailMessageJob;
use App\Models\EmailMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmailLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $perPage = max(1, min(100, (int) $request->query('per_page', 20)));

        $query = EmailMessage::query()
            ->where('account_id', $accountId)
            ->orderByDesc('id');

        $status = $request->query('status');
        if (is_string($status) && $status !== '') {
            $query->where('status', $status);
        }

        $campaignId = $request->query('campaign_id');
        if (is_numeric($campaignId)) {
            $query->where('campaign_id', (int) $campaignId);
        }

        $search = $request->query('search');
        if (is_string($search) && $search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder->where('to_email', 'like', '%'.$search.'%')
                    ->orWhere('subject', 'like', '%'.$search.'%')
                    ->orWhere('provider_message_id', 'like', '%'.$search.'%');
            });
        }

        $from = $request->query('from');
        if (is_string($from) && $from !== '') {
            $query->where('created_at', '>=', $from);
        }

        $to = $request->query('to');
        if (is_string($to) && $to !== '') {
            $query->where('created_at', '<=', $to);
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

    public function show(Request $request, int $messageId): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');

        $message = EmailMessage::query()
            ->where('account_id', $accountId)
            ->where('id', $messageId)
            ->firstOrFail();

        return response()->json([
            'message' => $message,
            'attempts' => $message->attempts()->orderByDesc('attempt_no')->get(),
            'events' => $message->events()->orderByDesc('id')->get(),
        ]);
    }

    public function retry(Request $request, int $messageId): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');

        $message = EmailMessage::query()
            ->where('account_id', $accountId)
            ->where('id', $messageId)
            ->firstOrFail();

        if (! in_array($message->status, ['failed', 'suppressed'], true)) {
            return response()->json([
                'message' => 'Only failed or suppressed messages can be retried.',
            ], 409);
        }

        if ($message->attempt_count >= $message->max_attempts) {
            return response()->json([
                'message' => 'Maximum retry attempts reached for this message.',
            ], 409);
        }

        $message->forceFill([
            'status' => 'queued',
            'queued_at' => now(),
            'failed_at' => null,
        ])->save();

        RetryEmailMessageJob::dispatch($message->id, $accountId)
            ->onConnection((string) config('sendflow.queue_connection', config('queue.default')))
            ->onQueue((string) config('sendflow.queues.emails_retry', 'emails-retry'));

        return response()->json([
            'message' => 'Email retry queued',
            'email_message' => $message->fresh(),
        ]);
    }
}

