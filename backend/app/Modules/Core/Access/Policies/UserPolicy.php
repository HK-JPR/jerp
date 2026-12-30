<?php

declare(strict_types=1);

namespace App\Modules\Core\Access\Policies;

use App\Models\User;

final class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('core.user.view');
    }

    public function view(User $user, User $target): bool
    {
        return $user->is_active && $user->can('core.user.view');
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('core.user.create');
    }

    public function update(User $user, User $target): bool
    {
        return $user->is_active && $user->can('core.user.edit');
    }

    public function viewScope(User $user, User $target): bool
    {
        return $user->is_active && $user->can('core.user.view');
    }

    public function updateScope(User $user, User $target): bool
    {
        return $user->is_active && $user->can('core.user.edit');
    }
}
