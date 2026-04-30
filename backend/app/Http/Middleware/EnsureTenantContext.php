<?php

namespace App\Http\Middleware;

use App\Models\Account;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $accountRef = $request->header('X-Account-Id');
        $accountId = $user->active_account_id;

        if ($accountRef) {
            $account = Account::query()
                ->where('public_id', $accountRef)
                ->orWhere('id', $accountRef)
                ->first();
            $accountId = $account?->id;
        }

        if (! $accountId) {
            return response()->json(['message' => 'Account context is required'], 422);
        }

        $membership = $user->accountMemberships()
            ->where('account_id', $accountId)
            ->where('status', 'active')
            ->exists();

        if (! $membership) {
            return response()->json(['message' => 'Invalid account context'], 403);
        }

        $account = Account::query()->find($accountId);

        if (! $account || $account->status !== 'active') {
            return response()->json(['message' => 'Account is not active'], 403);
        }

        $request->attributes->set('current_account', $account);
        $request->attributes->set('current_account_id', (int) $accountId);

        if ((int) $user->active_account_id !== (int) $accountId) {
            $user->forceFill(['active_account_id' => $accountId])->save();
        }

        return $next($request);
    }
}
