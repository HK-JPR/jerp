<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Core\Access\Models\UserScope;
use App\Modules\Core\Organization\Models\Department;
use App\Modules\Core\Organization\Models\Location;
use Illuminate\Database\Seeder;

class UserScopeSeeder extends Seeder
{
    public function run(): void
    {
        $owner = User::query()->where('email', 'aarav@alankarjewels.in')->first();
        if ($owner === null) {
            return;
        }

        $locationIds = Location::query()->where('is_active', true)->pluck('id');
        $departmentIds = Department::query()->where('is_active', true)->pluck('id');

        foreach ($locationIds as $locationId) {
            foreach ($departmentIds as $departmentId) {
                UserScope::query()->firstOrCreate(
                    [
                        'user_id' => (int) $owner->id,
                        'location_id' => (int) $locationId,
                        'department_id' => (int) $departmentId,
                    ],
                    [
                        'created_by' => (int) $owner->id,
                    ],
                );
            }
        }
    }
}
