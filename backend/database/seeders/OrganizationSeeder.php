<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Core\Organization\Models\Company;
use App\Modules\Core\Organization\Models\Department;
use App\Modules\Core\Organization\Models\Location;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class OrganizationSeeder extends Seeder
{
    /**
     * Minimal P1.03 permission set (full registry & all 9 roles move to P1.04).
     *
     * @var list<string>
     */
    public const PERMISSIONS = [
        'settings.company.view',
        'settings.company.edit',
        'settings.location.view',
        'settings.location.create',
        'settings.location.edit',
        'settings.department.view',
        'settings.department.create',
        'settings.department.edit',
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $permissionName) {
            Permission::findOrCreate($permissionName, 'web');
        }

        $ownerRole = Role::findOrCreate('Owner', 'web');
        $ownerRole->syncPermissions(
            array_unique([
                ...$ownerRole->permissions->pluck('name')->all(),
                ...self::PERMISSIONS,
            ]),
        );

        $owner = User::query()->where('email', 'aarav@alankarjewels.in')->first();
        if ($owner !== null && ! $owner->hasRole('Owner')) {
            $owner->assignRole($ownerRole);
        }

        $actorId = $owner?->id;

        if (! Company::query()->exists()) {
            Company::query()->create([
                'legal_name' => 'Alankar Jewellers Pvt. Ltd.',
                'trade_name' => 'Alankar Jewels',
                'second_language_name' => null,
                'gstin' => '27AABCA1234F1Z5',
                'pan_encrypted' => 'AABCA1234F',
                'state_code' => '27',
                'address' => '14 Zaveri Bazaar, Kalbadevi',
                'city' => 'Mumbai',
                'pincode' => '400002',
                'phone' => '+912222401122',
                'email' => 'accounts@alankarjewels.in',
                'website' => 'https://alankarjewels.in',
                'fin_year_start_month' => 4,
                'version' => 1,
                'created_by' => $actorId,
                'updated_by' => $actorId,
            ]);
        }

        Location::query()->firstOrCreate(
            ['code' => 'MAIN'],
            [
                'name' => 'Main Showroom',
                'address' => '14 Zaveri Bazaar, Kalbadevi',
                'city' => 'Mumbai',
                'pincode' => '400002',
                'state_code' => '27',
                'gstin' => '27AABCA1234F1Z5',
                'phone' => '+912222401122',
                'email' => 'main@alankarjewels.in',
                'is_active' => true,
                'version' => 1,
                'created_by' => $actorId,
                'updated_by' => $actorId,
            ],
        );

        Location::query()->firstOrCreate(
            ['code' => 'WRKS'],
            [
                'name' => 'Workshop',
                'address' => 'Gala 8, Opera House',
                'city' => 'Mumbai',
                'pincode' => '400004',
                'state_code' => '27',
                'gstin' => '27AABCA1234F1Z5',
                'phone' => '+912222401188',
                'email' => 'workshop@alankarjewels.in',
                'is_active' => true,
                'version' => 1,
                'created_by' => $actorId,
                'updated_by' => $actorId,
            ],
        );

        Department::query()->firstOrCreate(
            ['code' => 'GEN'],
            [
                'name' => 'General',
                'is_general' => true,
                'is_active' => true,
                'version' => 1,
                'created_by' => $actorId,
                'updated_by' => $actorId,
            ],
        );

        Department::query()->firstOrCreate(
            ['code' => 'RTL'],
            [
                'name' => 'Retail',
                'is_general' => false,
                'is_active' => true,
                'version' => 1,
                'created_by' => $actorId,
                'updated_by' => $actorId,
            ],
        );

        Department::query()->firstOrCreate(
            ['code' => 'MFG'],
            [
                'name' => 'Manufacturing',
                'is_general' => false,
                'is_active' => true,
                'version' => 1,
                'created_by' => $actorId,
                'updated_by' => $actorId,
            ],
        );

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
