<?php

namespace App\Http\Controllers\Client;

use App\Application\Services\DomainAuthenticationService;
use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\AuditLog;
use App\Models\DomainIdentity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AccountSecurityController extends Controller
{
    public function __construct(
        private readonly DomainAuthenticationService $domainAuthenticationService,
    ) {
    }

    public function domainIdentities(Request $request): JsonResponse
    {
        $accountId = $request->attributes->get('current_account_id');

        $domains = DomainIdentity::query()
            ->where('account_id', $accountId)
            ->latest()
            ->get();

        return response()->json(['domains' => $domains]);
    }

    public function createDomainIdentity(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'domain' => ['required', 'string', 'max:190'],
        ]);

        $accountId = $request->attributes->get('current_account_id');

        $identity = DomainIdentity::query()->updateOrCreate(
            [
                'account_id' => $accountId,
                'domain' => mb_strtolower(trim($payload['domain'])),
            ],
            [
                'status' => 'pending',
                'spf_verified' => false,
                'dkim_verified' => false,
                'dmarc_verified' => false,
                'dkim_tokens_json' => [
                    'selector1' => Str::random(24),
                    'selector2' => Str::random(24),
                    'selector3' => Str::random(24),
                ],
            ],
        );

        return response()->json(['domain' => $identity], 201);
    }

    public function domainDnsRecords(Request $request, int $domainIdentityId): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');

        $identity = DomainIdentity::query()
            ->where('account_id', $accountId)
            ->where('id', $domainIdentityId)
            ->firstOrFail();

        $records = $this->domainAuthenticationService->buildExpectedRecords(
            $identity->domain,
            $identity->dkim_tokens_json ?? [],
        );

        return response()->json([
            'domain' => $identity,
            'dns_records' => $records,
        ]);
    }

    public function verifyDomainIdentity(Request $request, int $domainIdentityId): JsonResponse
    {
        $accountId = (int) $request->attributes->get('current_account_id');

        $identity = DomainIdentity::query()
            ->where('account_id', $accountId)
            ->where('id', $domainIdentityId)
            ->firstOrFail();

        $payload = $request->validate([
            'dns_snapshot' => ['nullable', 'array'],
            'dns_snapshot.*.type' => ['required_with:dns_snapshot', 'string', 'max:16'],
            'dns_snapshot.*.host' => ['required_with:dns_snapshot', 'string', 'max:255'],
            'dns_snapshot.*.value' => ['required_with:dns_snapshot', 'string', 'max:500'],
        ]);

        $verification = $this->domainAuthenticationService->verify(
            $identity->domain,
            $identity->dkim_tokens_json ?? [],
            $payload['dns_snapshot'] ?? null,
        );

        $identity->forceFill([
            'spf_verified' => (bool) $verification['spf_verified'],
            'dkim_verified' => (bool) $verification['dkim_verified'],
            'dmarc_verified' => (bool) $verification['dmarc_verified'],
            'status' => $verification['status'],
            'verification_checked_at' => now(),
        ])->save();

        return response()->json([
            'message' => $verification['status'] === 'verified'
                ? 'Domain authentication verified'
                : 'Domain authentication still pending',
            'domain' => $identity->fresh(),
            'verification' => $verification,
        ]);
    }

    public function auditLogs(Request $request): JsonResponse
    {
        $accountId = $request->attributes->get('current_account_id');

        $logs = AuditLog::query()
            ->where('account_id', $accountId)
            ->latest('id')
            ->limit(100)
            ->get();

        return response()->json(['logs' => $logs]);
    }

    public function apiKeys(Request $request): JsonResponse
    {
        $accountId = $request->attributes->get('current_account_id');

        $keys = ApiKey::query()
            ->where('account_id', $accountId)
            ->latest('id')
            ->get()
            ->map(fn (ApiKey $key) => [
                'id' => $key->id,
                'name' => $key->name,
                'prefix' => $key->prefix,
                'scopes' => $key->scopes_json,
                'revoked_at' => optional($key->revoked_at)->toIso8601String(),
            ]);

        return response()->json(['api_keys' => $keys]);
    }

    public function createApiKey(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'scopes' => ['nullable', 'array'],
        ]);

        $accountId = $request->attributes->get('current_account_id');

        $rawKey = 'spk_'.Str::random(36);
        $prefix = substr($rawKey, 0, 10);

        ApiKey::query()->create([
            'account_id' => $accountId,
            'name' => $payload['name'],
            'prefix' => $prefix,
            'hashed_key' => hash('sha256', $rawKey),
            'scopes_json' => $payload['scopes'] ?? [],
        ]);

        return response()->json([
            'message' => 'API key created',
            'key' => $rawKey,
            'prefix' => $prefix,
        ], 201);
    }
}
