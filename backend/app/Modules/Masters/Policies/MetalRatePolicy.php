<?php

declare(strict_types=1);

namespace App\Modules\Masters\Policies;

use App\Models\User;
use App\Modules\Masters\Models\MetalRate;

final class MetalRatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('masters.rate.view');
    }

    public function view(User $user, MetalRate $metalRate): bool
    {
        return $user->is_active && $user->can('masters.rate.view');
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('masters.rate.create');
    }
}
