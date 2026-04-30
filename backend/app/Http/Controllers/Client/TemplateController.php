<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\EmailTemplate;
use App\Models\TemplateVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class TemplateController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $perPage = max(1, min(50, (int) $request->query('per_page', 15)));

        $query = EmailTemplate::query()
            ->where('account_id', $accountId)
            ->orderByDesc('id');

        $search = $request->query('search');
        if (is_string($search) && $search !== '') {
            $query->where(function ($inner) use ($search): void {
                $inner->where('name', 'like', '%'.$search.'%')
                    ->orWhere('subject', 'like', '%'.$search.'%');
            });
        }

        $category = $request->query('category');
        if (is_string($category) && $category !== '') {
            $query->where('category', $category);
        }

        $active = $request->query('active');
        if ($active === 'true' || $active === 'false') {
            $query->where('is_active', $active === 'true');
        }

        $templates = $query->paginate($perPage);

        return response()->json([
            'data' => $templates->items(),
            'meta' => [
                'current_page' => $templates->currentPage(),
                'per_page' => $templates->perPage(),
                'total' => $templates->total(),
                'last_page' => $templates->lastPage(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $userId = $request->user()?->id;

        $payload = $this->validatedPayload($request);

        $template = DB::transaction(function () use ($payload, $accountId, $userId): EmailTemplate {
            $template = EmailTemplate::query()->create([
                'account_id' => $accountId,
                'name' => $payload['name'],
                'category' => $payload['category'] ?? null,
                'subject' => $payload['subject'],
                'from_name' => $payload['from_name'] ?? null,
                'from_email' => $payload['from_email'],
                'html_body' => $payload['html_body'],
                'text_body' => $payload['text_body'] ?? null,
                'is_active' => $payload['is_active'] ?? true,
                'created_by' => $userId,
            ]);

            TemplateVersion::query()->create([
                'email_template_id' => $template->id,
                'version_no' => 1,
                'subject' => $template->subject,
                'html_body' => $template->html_body,
                'text_body' => $template->text_body,
                'change_note' => 'Initial version',
                'created_by' => $userId,
            ]);

            return $template;
        });

        $this->logAudit(
            $accountId,
            $userId,
            'template.created',
            'email_template',
            (string) $template->id,
            null,
            $template->toArray(),
            $request,
        );

        return response()->json([
            'message' => 'Template created',
            'template' => $template,
        ], 201);
    }

    public function show(Request $request, int $templateId): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $template = $this->findTemplateOrFail($accountId, $templateId);

        $versions = TemplateVersion::query()
            ->where('email_template_id', $template->id)
            ->orderByDesc('version_no')
            ->limit(30)
            ->get();

        return response()->json([
            'template' => $template,
            'versions' => $versions,
        ]);
    }

    public function update(Request $request, int $templateId): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $userId = $request->user()?->id;
        $template = $this->findTemplateOrFail($accountId, $templateId);

        $payload = $this->validatedPayload($request);
        $before = $template->toArray();

        $changesContent =
            $template->subject !== $payload['subject'] ||
            $template->html_body !== $payload['html_body'] ||
            ($template->text_body ?? null) !== ($payload['text_body'] ?? null);

        DB::transaction(function () use ($template, $payload, $changesContent, $userId, $request): void {
            $template->fill([
                'name' => $payload['name'],
                'category' => $payload['category'] ?? null,
                'subject' => $payload['subject'],
                'from_name' => $payload['from_name'] ?? null,
                'from_email' => $payload['from_email'],
                'html_body' => $payload['html_body'],
                'text_body' => $payload['text_body'] ?? null,
                'is_active' => $payload['is_active'] ?? $template->is_active,
            ]);
            $template->save();

            if ($changesContent) {
                $latestVersion = TemplateVersion::query()
                    ->where('email_template_id', $template->id)
                    ->max('version_no');
                $nextVersion = (int) $latestVersion + 1;

                TemplateVersion::query()->create([
                    'email_template_id' => $template->id,
                    'version_no' => $nextVersion,
                    'subject' => $template->subject,
                    'html_body' => $template->html_body,
                    'text_body' => $template->text_body,
                    'change_note' => $request->input('change_note') ?: 'Content update',
                    'created_by' => $userId,
                ]);
            }
        });

        $this->logAudit(
            $accountId,
            $userId,
            'template.updated',
            'email_template',
            (string) $template->id,
            $before,
            $template->fresh()?->toArray(),
            $request,
        );

        return response()->json([
            'message' => 'Template updated',
            'template' => $template->fresh(),
        ]);
    }

    public function destroy(Request $request, int $templateId): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $template = $this->findTemplateOrFail($accountId, $templateId);

        if (Schema::hasTable('campaigns')) {
            $campaignExists = Campaign::query()
                ->where('account_id', $accountId)
                ->where('email_template_id', $template->id)
                ->whereNotIn('status', ['completed', 'failed', 'canceled'])
                ->exists();

            if ($campaignExists) {
                return response()->json([
                    'message' => 'Template is used by active campaigns and cannot be deleted.',
                ], 409);
            }
        }

        $before = $template->toArray();
        $template->delete();

        $this->logAudit(
            $accountId,
            $request->user()?->id,
            'template.deleted',
            'email_template',
            (string) $templateId,
            $before,
            null,
            $request,
        );

        return response()->json(['message' => 'Template deleted']);
    }

    public function setStatus(Request $request, int $templateId): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $template = $this->findTemplateOrFail($accountId, $templateId);

        $payload = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $before = $template->toArray();
        $template->forceFill(['is_active' => $payload['is_active']])->save();

        $this->logAudit(
            $accountId,
            $request->user()?->id,
            'template.status_changed',
            'email_template',
            (string) $template->id,
            $before,
            $template->toArray(),
            $request,
        );

        return response()->json([
            'message' => 'Template status updated',
            'template' => $template,
        ]);
    }

    public function versions(Request $request, int $templateId): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $template = $this->findTemplateOrFail($accountId, $templateId);

        $versions = TemplateVersion::query()
            ->where('email_template_id', $template->id)
            ->orderByDesc('version_no')
            ->get();

        return response()->json(['versions' => $versions]);
    }

    public function restoreVersion(Request $request, int $templateId): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');
        $userId = $request->user()?->id;
        $template = $this->findTemplateOrFail($accountId, $templateId);

        $payload = $request->validate([
            'version_id' => ['required', 'integer'],
            'change_note' => ['nullable', 'string', 'max:255'],
        ]);

        $version = TemplateVersion::query()
            ->where('email_template_id', $template->id)
            ->where('id', $payload['version_id'])
            ->firstOrFail();

        $before = $template->toArray();

        DB::transaction(function () use ($template, $version, $payload, $userId): void {
            $template->forceFill([
                'subject' => $version->subject,
                'html_body' => $version->html_body,
                'text_body' => $version->text_body,
            ])->save();

            $latestVersion = TemplateVersion::query()
                ->where('email_template_id', $template->id)
                ->max('version_no');
            $nextVersion = (int) $latestVersion + 1;

            TemplateVersion::query()->create([
                'email_template_id' => $template->id,
                'version_no' => $nextVersion,
                'subject' => $template->subject,
                'html_body' => $template->html_body,
                'text_body' => $template->text_body,
                'change_note' => $payload['change_note'] ?? ('Restored from v'.$version->version_no),
                'created_by' => $userId,
            ]);
        });

        $this->logAudit(
            $accountId,
            $userId,
            'template.version_restored',
            'email_template',
            (string) $template->id,
            $before,
            $template->fresh()?->toArray(),
            $request,
        );

        return response()->json([
            'message' => 'Template restored from selected version',
            'template' => $template->fresh(),
        ]);
    }

    private function validatedPayload(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'category' => ['nullable', 'string', 'max:60'],
            'subject' => ['required', 'string', 'max:255'],
            'from_name' => ['nullable', 'string', 'max:160'],
            'from_email' => ['required', 'email', 'max:190'],
            'html_body' => ['required', 'string'],
            'text_body' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
            'change_note' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function findTemplateOrFail(int $accountId, int $templateId): EmailTemplate
    {
        return EmailTemplate::query()
            ->where('account_id', $accountId)
            ->where('id', $templateId)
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

