<?php

declare(strict_types=1);

namespace App\Modules\Core\Organization\Policies;

use App\Models\User;
use App\Modules\Core\Organization\Models\Department;

final class DepartmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('core.department.view');
    }

    public function view(User $user, Department $department): bool
    {
        return $user->is_active && $user->can('core.department.view');
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('core.department.create');
    }

    public function update(User $user, Department $department): bool
    {
        return $user->is_active && $user->can('core.department.edit');
    }
}
