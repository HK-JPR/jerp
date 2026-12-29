<?php

declare(strict_types=1);

namespace App\Modules\Core\Organization\Policies;

use App\Models\User;
use App\Modules\Core\Organization\Models\Location;

final class LocationPolicy
{
    public function viewAny(User $user): bool
    {
        // TODO(P1.04): replace with $user->can('core.location.view') once spatie/laravel-permission is seeded.
        return $user->is_active;
    }

    public function view(User $user, Location $location): bool
    {
        // TODO(P1.04): replace with $user->can('core.location.view') once spatie/laravel-permission is seeded.
        return $user->is_active;
    }

    public function create(User $user): bool
    {
        // TODO(P1.04): replace with $user->can('core.location.create') once spatie/laravel-permission is seeded.
        return $user->is_active;
    }

    public function update(User $user, Location $location): bool
    {
        // TODO(P1.04): replace with $user->can('core.location.edit') once spatie/laravel-permission is seeded.
        return $user->is_active;
    }
}
