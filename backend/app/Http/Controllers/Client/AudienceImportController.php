<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Import;
use App\Models\ImportRow;
use App\Models\Recipient;
use App\Models\RecipientList;
use App\Models\Subscriber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class AudienceImportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $perPage = max(1, min(50, (int) $request->query('per_page', 15)));

        $query = Import::query()
            ->where('account_id', $accountId)
            ->orderByDesc('id');

        $type = $request->query('type');
        if (is_string($type) && in_array($type, ['recipients', 'subscribers'], true)) {
            $query->where('type', $type);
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

    public function uploadCsv(Request $request): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $userId = $request->user()?->id;

        $payload = $request->validate([
            'type' => ['required', 'string', 'in:recipients,subscribers'],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
            'list_id' => ['nullable', 'integer'],
            'default_status' => ['nullable', 'string', 'max:32'],
            'default_source' => ['nullable', 'string', 'max:32'],
        ]);

        if ($payload['type'] === 'subscribers' && isset($payload['list_id'])) {
            throw ValidationException::withMessages([
                'list_id' => ['list_id is only supported for recipient CSV imports.'],
            ]);
        }

        if (isset($payload['default_status'])) {
            $allowedStatuses = $payload['type'] === 'recipients'
                ? ['active', 'inactive', 'bounced', 'suppressed']
                : ['subscribed', 'unsubscribed', 'suppressed'];

            if (! in_array(mb_strtolower(trim($payload['default_status'])), $allowedStatuses, true)) {
                throw ValidationException::withMessages([
                    'default_status' => ['Invalid default_status for selected import type.'],
                ]);
            }
        }

        $listId = null;
        if ($payload['type'] === 'recipients' && isset($payload['list_id'])) {
            $listId = $this->validListIdForAccount($accountId, (int) $payload['list_id']);
        }

        $filePath = $request->file('file')->store(
            'imports/'.$accountId.'/'.now()->format('Y/m/d'),
            'local',
        );

        $import = Import::query()->create([
            'account_id' => $accountId,
            'type' => $payload['type'],
            'file_path' => $filePath,
            'status' => 'processing',
            'total_rows' => 0,
            'processed_rows' => 0,
            'failed_rows' => 0,
            'created_by' => $userId,
        ]);

        try {
            $summary = $this->processCsvFile($import, $accountId, $payload, $request, $listId);

            $this->logAudit(
                $accountId,
                $userId,
                'audience.csv_import.completed',
                'import',
                (string) $import->id,
                null,
                [
                    'type' => $import->type,
                    'status' => $import->status,
                    'total_rows' => $import->total_rows,
                    'processed_rows' => $import->processed_rows,
                    'failed_rows' => $import->failed_rows,
                ],
                $request,
            );

            return response()->json([
                'message' => 'CSV import processed',
                'import' => $import->fresh(),
                'summary' => $summary,
            ]);
        } catch (ValidationException $exception) {
            $import->forceFill([
                'status' => 'failed',
                'total_rows' => 0,
                'processed_rows' => 0,
                'failed_rows' => 0,
            ])->save();

            throw $exception;
        } catch (Throwable $exception) {
            $import->forceFill([
                'status' => 'failed',
            ])->save();

            return response()->json([
                'message' => 'CSV import failed to process.',
                'error' => $exception->getMessage(),
            ], 422);
        }
    }

    private function processCsvFile(
        Import $import,
        int $accountId,
        array $payload,
        Request $request,
        ?int $listId,
    ): array {
        $stream = Storage::disk('local')->readStream($import->file_path);
        if ($stream === false) {
            throw ValidationException::withMessages([
                'file' => ['Unable to read the uploaded CSV file.'],
            ]);
        }

        try {
            $headerRow = fgetcsv($stream);
            if ($headerRow === false) {
                throw ValidationException::withMessages([
                    'file' => ['The CSV file is empty.'],
                ]);
            }

            $headers = $this->normalizeHeaders($headerRow);
            if (! in_array('email', $headers, true)) {
                throw ValidationException::withMessages([
                    'file' => ['CSV must include an "email" column.'],
                ]);
            }

            $summary = [
                'total_rows' => 0,
                'processed_rows' => 0,
                'failed_rows' => 0,
                'created_rows' => 0,
                'updated_rows' => 0,
                'errors' => [],
            ];

            $lineNumber = 1;
            while (($row = fgetcsv($stream)) !== false) {
                $lineNumber++;

                if ($this->isEmptyCsvRow($row)) {
                    continue;
                }

                $summary['total_rows']++;
                $mapped = $this->mapRowToPayload($headers, $row);

                try {
                    $action = $payload['type'] === 'recipients'
                        ? $this->upsertRecipientFromRow($accountId, $mapped, $payload, $listId)
                        : $this->upsertSubscriberFromRow($accountId, $mapped, $payload, $request);

                    ImportRow::query()->create([
                        'import_id' => $import->id,
                        'row_number' => $lineNumber,
                        'payload_json' => $mapped,
                        'status' => 'processed',
                        'error_message' => null,
                    ]);

                    $summary['processed_rows']++;
                    if ($action === 'created') {
                        $summary['created_rows']++;
                    } else {
                        $summary['updated_rows']++;
                    }
                } catch (ValidationException $exception) {
                    $error = $this->firstValidationError($exception) ?? 'Row validation failed.';
                    $summary['failed_rows']++;
                    $this->recordImportFailure($import->id, $lineNumber, $mapped, $error);
                    $this->pushSummaryError($summary, $lineNumber, $error);
                } catch (Throwable $exception) {
                    $error = $exception->getMessage() !== '' ? $exception->getMessage() : 'Unexpected row processing error.';
                    $summary['failed_rows']++;
                    $this->recordImportFailure($import->id, $lineNumber, $mapped, $error);
                    $this->pushSummaryError($summary, $lineNumber, $error);
                }
            }

            $status = $summary['failed_rows'] === 0
                ? 'completed'
                : ($summary['processed_rows'] === 0 ? 'failed' : 'completed_with_errors');

            $import->forceFill([
                'status' => $status,
                'total_rows' => $summary['total_rows'],
                'processed_rows' => $summary['processed_rows'],
                'failed_rows' => $summary['failed_rows'],
            ])->save();

            return $summary;
        } finally {
            fclose($stream);
        }
    }

    private function upsertRecipientFromRow(
        int $accountId,
        array $row,
        array $payload,
        ?int $listId,
    ): string {
        $email = mb_strtolower(trim((string) ($row['email'] ?? '')));
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['email' => ['Invalid email value.']]);
        }

        $normalizedStatus = $this->normalizeEnum(
            (string) ($row['status'] ?? ($payload['default_status'] ?? 'active')),
            ['active', 'inactive', 'bounced', 'suppressed'],
            'status',
        );

        $source = trim((string) ($row['source'] ?? ($payload['default_source'] ?? 'csv')));
        if ($source === '') {
            $source = 'csv';
        }

        $firstName = $this->nullableTrim($row['first_name'] ?? null);
        $lastName = $this->nullableTrim($row['last_name'] ?? null);
        $extraAttributes = $this->extractExtraAttributes($row, ['email', 'first_name', 'last_name', 'status', 'source']);

        $recipient = Recipient::query()
            ->where('account_id', $accountId)
            ->where('normalized_email', $email)
            ->first();

        if (! $recipient) {
            $recipient = Recipient::query()->create([
                'account_id' => $accountId,
                'email' => $email,
                'normalized_email' => $email,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'attributes_json' => $extraAttributes === [] ? [] : $extraAttributes,
                'status' => $normalizedStatus,
                'source' => $source,
            ]);
            $action = 'created';
        } else {
            $updates = [
                'email' => $email,
                'normalized_email' => $email,
                'status' => $normalizedStatus,
                'source' => $source,
            ];

            if (array_key_exists('first_name', $row)) {
                $updates['first_name'] = $firstName;
            }
            if (array_key_exists('last_name', $row)) {
                $updates['last_name'] = $lastName;
            }
            if ($extraAttributes !== []) {
                $updates['attributes_json'] = array_merge((array) ($recipient->attributes_json ?? []), $extraAttributes);
            }

            $recipient->fill($updates)->save();
            $action = 'updated';
        }

        if ($listId !== null) {
            $recipient->lists()->syncWithoutDetaching([$listId]);
        }

        return $action;
    }

    private function upsertSubscriberFromRow(
        int $accountId,
        array $row,
        array $payload,
        Request $request,
    ): string {
        $email = mb_strtolower(trim((string) ($row['email'] ?? '')));
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['email' => ['Invalid email value.']]);
        }

        $normalizedStatus = $this->normalizeEnum(
            (string) ($row['status'] ?? ($payload['default_status'] ?? 'subscribed')),
            ['subscribed', 'unsubscribed', 'suppressed'],
            'status',
        );

        $tags = $this->parseTags($row['tags'] ?? ($row['tags_json'] ?? null));

        $subscriber = Subscriber::query()
            ->where('account_id', $accountId)
            ->where('normalized_email', $email)
            ->first();

        if (! $subscriber) {
            $subscriber = Subscriber::query()->create([
                'account_id' => $accountId,
                'email' => $email,
                'normalized_email' => $email,
                'status' => $normalizedStatus,
                'opt_in_at' => $normalizedStatus === 'subscribed' ? now() : null,
                'opt_in_ip' => $normalizedStatus === 'subscribed' ? $request->ip() : null,
                'unsubscribed_at' => $normalizedStatus === 'unsubscribed' ? now() : null,
                'tags_json' => $tags,
            ]);

            return 'created';
        }

        $subscriber->fill([
            'email' => $email,
            'normalized_email' => $email,
            'status' => $normalizedStatus,
            'tags_json' => $tags === [] ? ($subscriber->tags_json ?? []) : $tags,
        ]);

        if ($normalizedStatus === 'subscribed') {
            $subscriber->opt_in_at = $subscriber->opt_in_at ?? now();
            $subscriber->opt_in_ip = $subscriber->opt_in_ip ?? $request->ip();
            $subscriber->unsubscribed_at = null;
        } elseif ($normalizedStatus === 'unsubscribed') {
            $subscriber->unsubscribed_at = now();
        }

        $subscriber->save();

        return 'updated';
    }

    private function normalizeHeaders(array $headers): array
    {
        $normalized = [];
        foreach ($headers as $index => $value) {
            $header = (string) $value;
            if ($index === 0) {
                $header = preg_replace('/^\xEF\xBB\xBF/', '', $header) ?? $header;
            }

            $header = mb_strtolower(trim($header));
            $header = preg_replace('/[^a-z0-9]+/', '_', $header) ?? '';
            $header = trim($header, '_');

            if ($header === '') {
                $header = 'column_'.$index;
            }

            if (in_array($header, $normalized, true)) {
                $header .= '_'.$index;
            }

            $normalized[] = $header;
        }

        return $normalized;
    }

    private function isEmptyCsvRow(array $row): bool
    {
        foreach ($row as $cell) {
            if (trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }

    private function mapRowToPayload(array $headers, array $row): array
    {
        $mapped = [];
        foreach ($headers as $index => $header) {
            $mapped[$header] = isset($row[$index]) ? trim((string) $row[$index]) : '';
        }

        return $mapped;
    }

    private function extractExtraAttributes(array $row, array $knownKeys): array
    {
        $attributes = [];
        foreach ($row as $key => $value) {
            if (in_array($key, $knownKeys, true)) {
                continue;
            }

            $trimmed = trim((string) $value);
            if ($trimmed === '') {
                continue;
            }

            $attributes[$key] = $trimmed;
        }

        return $attributes;
    }

    private function normalizeEnum(string $value, array $allowed, string $field): string
    {
        $normalized = mb_strtolower(trim($value));
        if ($normalized === '') {
            $normalized = $allowed[0];
        }

        if (! in_array($normalized, $allowed, true)) {
            throw ValidationException::withMessages([
                $field => ['Invalid value: '.$value],
            ]);
        }

        return $normalized;
    }

    private function parseTags(mixed $rawTags): array
    {
        if (! is_string($rawTags) || trim($rawTags) === '') {
            return [];
        }

        $rawTags = trim($rawTags);

        if (str_starts_with($rawTags, '[')) {
            $decoded = json_decode($rawTags, true);
            if (is_array($decoded)) {
                return collect($decoded)
                    ->map(static fn ($tag) => trim((string) $tag))
                    ->filter(static fn ($tag) => $tag !== '')
                    ->unique()
                    ->values()
                    ->all();
            }
        }

        return collect(preg_split('/[,\|;]+/', $rawTags) ?: [])
            ->map(static fn ($tag) => trim($tag))
            ->filter(static fn ($tag) => $tag !== '')
            ->unique()
            ->values()
            ->all();
    }

    private function nullableTrim(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function validListIdForAccount(int $accountId, int $listId): int
    {
        $exists = RecipientList::query()
            ->where('account_id', $accountId)
            ->where('id', $listId)
            ->exists();

        if (! $exists) {
            throw ValidationException::withMessages([
                'list_id' => ['Recipient list does not belong to current account.'],
            ]);
        }

        return $listId;
    }

    private function firstValidationError(ValidationException $exception): ?string
    {
        foreach ($exception->errors() as $messages) {
            if (is_array($messages) && isset($messages[0])) {
                return (string) $messages[0];
            }
        }

        return null;
    }

    private function recordImportFailure(int $importId, int $lineNumber, array $payload, string $error): void
    {
        ImportRow::query()->create([
            'import_id' => $importId,
            'row_number' => $lineNumber,
            'payload_json' => $payload,
            'status' => 'failed',
            'error_message' => mb_substr($error, 0, 500),
        ]);
    }

    private function pushSummaryError(array &$summary, int $lineNumber, string $error): void
    {
        if (count($summary['errors']) >= 25) {
            return;
        }

        $summary['errors'][] = [
            'row_number' => $lineNumber,
            'message' => $error,
        ];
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
