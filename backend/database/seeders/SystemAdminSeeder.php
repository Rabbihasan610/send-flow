<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\AccountMember;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class SystemAdminSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $admin = User::query()->updateOrCreate(
            ['email' => 'admin@sendpilot.local'],
            [
                'name' => 'SendPilot Admin',
                'password' => 'password123',
                'status' => 'active',
            ],
        );

        if (! $admin->public_id) {
            $admin->forceFill(['public_id' => (string) Str::ulid()])->save();
        }

        $account = Account::query()->updateOrCreate(
            ['slug' => 'sendpilot-demo'],
            [
                'name' => 'SendPilot Demo Workspace',
                'status' => 'active',
                'timezone' => 'UTC',
                'billing_email' => 'admin@sendpilot.local',
            ],
        );

        $role = Role::query()->where('name', 'super_admin')->first()
            ?? Role::query()->where('name', 'admin')->first();

        AccountMember::query()->updateOrCreate(
            ['account_id' => $account->id, 'user_id' => $admin->id],
            [
                'role_id' => $role?->id,
                'status' => 'active',
                'joined_at' => now(),
            ],
        );

        $admin->forceFill(['active_account_id' => $account->id])->save();
    }
}

