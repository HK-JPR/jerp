<?php

declare(strict_types=1);

namespace App\Modules\Masters\Policies;

use App\Models\User;
use App\Modules\Masters\Models\Purity;

final class PurityPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('masters.metal.view');
    }

    public function view(User $user, Purity $purity): bool
    {
        return $user->is_active && $user->can('masters.metal.view');
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('masters.metal.create');
    }

    public function update(User $user, Purity $purity): bool
    {
        return $user->is_active && $user->can('masters.metal.edit');
    }
}
