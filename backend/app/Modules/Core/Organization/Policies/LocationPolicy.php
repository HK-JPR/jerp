<?php

declare(strict_types=1);

namespace App\Modules\Core\Organization\Policies;

use App\Models\User;
use App\Modules\Core\Organization\Models\Location;

final class LocationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('core.location.view');
    }

    public function view(User $user, Location $location): bool
    {
        return $user->is_active && $user->can('core.location.view');
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('core.location.create');
    }

    public function update(User $user, Location $location): bool
    {
        return $user->is_active && $user->can('core.location.edit');
    }
}
