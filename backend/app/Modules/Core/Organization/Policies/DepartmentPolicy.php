<?php

declare(strict_types=1);

namespace App\Modules\Core\Organization\Policies;

use App\Models\User;
use App\Modules\Core\Organization\Models\Department;

final class DepartmentPolicy
{
    public function viewAny(User $user): bool
    {
        // TODO(P1.04): replace with $user->can('core.department.view') once spatie/laravel-permission is seeded.
        return $user->is_active;
    }

    public function view(User $user, Department $department): bool
    {
        // TODO(P1.04): replace with $user->can('core.department.view') once spatie/laravel-permission is seeded.
        return $user->is_active;
    }

    public function create(User $user): bool
    {
        // TODO(P1.04): replace with $user->can('core.department.create') once spatie/laravel-permission is seeded.
        return $user->is_active;
    }

    public function update(User $user, Department $department): bool
    {
        // TODO(P1.04): replace with $user->can('core.department.edit') once spatie/laravel-permission is seeded.
        return $user->is_active;
    }
}
