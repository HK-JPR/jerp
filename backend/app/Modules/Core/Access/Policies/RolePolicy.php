<?php

declare(strict_types=1);

namespace App\Modules\Core\Access\Policies;

use App\Models\User;
use App\Modules\Core\Access\Models\Role;

final class RolePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('core.role.view');
    }

    public function view(User $user, Role $role): bool
    {
        return $user->is_active && $user->can('core.role.view');
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('core.role.create');
    }

    public function update(User $user, Role $role): bool
    {
        return $user->is_active && $user->can('core.role.edit');
    }

    public function delete(User $user, Role $role): bool
    {
        return $user->is_active && $user->can('core.role.cancel');
    }
}
