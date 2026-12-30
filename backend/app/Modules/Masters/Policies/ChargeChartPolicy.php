<?php

declare(strict_types=1);

namespace App\Modules\Masters\Policies;

use App\Models\User;
use App\Modules\Masters\Models\ChargeChart;

final class ChargeChartPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('masters.item.view');
    }

    public function view(User $user, ChargeChart $chargeChart): bool
    {
        return $user->is_active && $user->can('masters.item.view');
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('masters.item.create');
    }

    public function update(User $user, ChargeChart $chargeChart): bool
    {
        return $user->is_active && $user->can('masters.item.edit');
    }
}
