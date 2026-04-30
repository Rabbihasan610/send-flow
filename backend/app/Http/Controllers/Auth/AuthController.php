<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Models\Account;
use App\Models\AccountMember;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function register(RegisterRequest $request): JsonResponse
    {
        $payload = $request->validated();

        $result = DB::transaction(function () use ($payload): array {
            $user = User::query()->create([
                'name' => $payload['name'],
                'email' => $payload['email'],
                'password' => $payload['password'],
                'status' => 'active',
            ]);

            $account = Account::query()->create([
                'name' => $payload['account_name'],
                'slug' => Str::slug($payload['account_name']).'-'.Str::lower(Str::random(6)),
                'status' => 'active',
                'timezone' => $payload['timezone'] ?? 'UTC',
                'billing_email' => $payload['email'],
            ]);

            $adminRole = Role::query()->where('name', 'super_admin')->first()
                ?? Role::query()->where('name', 'admin')->first();

            if (! $adminRole) {
                $adminRole = Role::query()->create([
                    'name' => 'admin',
                    'scope' => 'account',
                ]);
            }

            AccountMember::query()->create([
                'account_id' => $account->id,
                'user_id' => $user->id,
                'role_id' => $adminRole?->id,
                'status' => 'active',
                'joined_at' => now(),
            ]);

            $user->forceFill(['active_account_id' => $account->id])->save();

            $token = $user->createToken('api-token')->plainTextToken;

            return [$user->fresh(), $account, $token];
        });

        [$user, $account, $token] = $result;

        return response()->json([
            'message' => 'Registration successful',
            'token' => $token,
            'user' => $this->userPayload($user),
            'account' => $this->accountPayload($account),
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $payload = $request->validated();

        /** @var User|null $user */
        $user = User::query()->where('email', mb_strtolower($payload['email']))->first();

        if (! $user || ! Hash::check($payload['password'], $user->password) || ! $user->isActive()) {
            return response()->json(['message' => 'Invalid credentials'], 422);
        }

        if (! $user->active_account_id) {
            $firstMembership = $user->accountMemberships()->where('status', 'active')->first();
            if ($firstMembership) {
                $user->forceFill(['active_account_id' => $firstMembership->account_id])->save();
            }
        }

        $user->forceFill(['last_login_at' => now()])->save();

        $deviceName = $payload['device_name'] ?? 'web-client';
        $token = $user->createToken($deviceName)->plainTextToken;

        return response()->json([
            'message' => 'Login successful',
            'token' => $token,
            'user' => $this->userPayload($user->fresh()),
            'account' => $this->accountPayload($user->activeAccount()),
        ]);
    }

    public function me(): JsonResponse
    {
        /** @var User $user */
        $user = auth()->user();

        return response()->json([
            'user' => $this->userPayload($user),
            'account' => $this->accountPayload($user->activeAccount()),
            'role' => $user->roleNameInActiveAccount(),
        ]);
    }

    public function logout(): JsonResponse
    {
        /** @var User $user */
        $user = auth()->user();

        $user->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out successfully']);
    }

    private function userPayload(User $user): array
    {
        return [
            'id' => $user->public_id,
            'name' => $user->name,
            'email' => $user->email,
            'status' => $user->status,
            'last_login_at' => optional($user->last_login_at)?->toIso8601String(),
        ];
    }

    private function accountPayload(?Account $account): ?array
    {
        if (! $account) {
            return null;
        }

        return [
            'id' => $account->public_id,
            'name' => $account->name,
            'slug' => $account->slug,
            'status' => $account->status,
            'timezone' => $account->timezone,
        ];
    }
}
