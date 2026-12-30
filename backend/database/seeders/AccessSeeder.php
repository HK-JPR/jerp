<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Core\Access\Models\Role;
use App\Modules\Core\Access\Support\PermissionRegistry;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class AccessSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (PermissionRegistry::allPermissionNames() as $name) {
            Permission::query()->firstOrCreate([
                'name' => $name,
                'guard_name' => PermissionRegistry::GUARD,
            ]);
        }

        foreach (PermissionRegistry::seedRoles() as $roleDef) {
            /** @var Role $role */
            $role = Role::query()->firstOrCreate(
                [
                    'name' => $roleDef['name'],
                    'guard_name' => PermissionRegistry::GUARD,
                ],
                [
                    'is_system' => $roleDef['is_system'],
                    'max_discount_percent' => $roleDef['max_discount_percent'],
                    'version' => 1,
                ],
            );

            if ($roleDef['is_system']) {
                $role->is_system = true;
                $role->max_discount_percent = $roleDef['max_discount_percent'];
                $role->save();
                $role->syncPermissions($roleDef['permissions']);
            } elseif ($role->wasRecentlyCreated) {
                $role->syncPermissions($roleDef['permissions']);
            }
        }

        $ownerUser = User::query()->where('email', 'aarav@alankarjewels.in')->first();
        if ($ownerUser !== null && ! $ownerUser->hasRole('Owner')) {
            $ownerUser->assignRole('Owner');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
