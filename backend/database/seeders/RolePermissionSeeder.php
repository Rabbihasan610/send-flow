<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $permissionsByGroup = [
            'campaigns' => [
                'campaigns.view',
                'campaigns.create',
                'campaigns.schedule',
                'campaigns.send',
            ],
            'templates' => [
                'templates.view',
                'templates.create',
                'templates.update',
            ],
            'audience' => [
                'recipients.view',
                'recipients.create',
                'subscribers.view',
                'subscribers.import',
            ],
            'admin' => [
                'billing.view',
                'billing.manage',
                'team.manage',
                'branding.manage',
                'security.manage',
            ],
        ];

        $allPermissions = collect($permissionsByGroup)
            ->flatMap(fn (array $permissions, string $group): array => array_map(
                fn (string $permission): array => ['name' => $permission, 'group' => $group],
                $permissions
            ));

        foreach ($allPermissions as $permissionData) {
            Permission::query()->updateOrCreate(
                ['name' => $permissionData['name']],
                ['group' => $permissionData['group']],
            );
        }

        $roles = [
            'super_admin' => Permission::query()->pluck('id')->all(),
            'admin' => Permission::query()
                ->whereNotIn('name', ['security.manage'])
                ->pluck('id')
                ->all(),
            'manager' => Permission::query()
                ->whereIn('name', [
                    'campaigns.view',
                    'campaigns.create',
                    'campaigns.schedule',
                    'campaigns.send',
                    'templates.view',
                    'templates.create',
                    'templates.update',
                    'recipients.view',
                    'recipients.create',
                    'subscribers.view',
                    'subscribers.import',
                ])->pluck('id')->all(),
            'viewer' => Permission::query()
                ->whereIn('name', [
                    'campaigns.view',
                    'templates.view',
                    'recipients.view',
                    'subscribers.view',
                    'billing.view',
                ])->pluck('id')->all(),
        ];

        foreach ($roles as $roleName => $permissionIds) {
            $role = Role::query()->updateOrCreate(
                ['name' => $roleName],
                ['scope' => 'account'],
            );

            $role->permissions()->sync($permissionIds);
        }
    }
}

