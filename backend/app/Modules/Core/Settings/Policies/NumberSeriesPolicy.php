<?php

declare(strict_types=1);

namespace App\Modules\Core\Settings\Policies;

use App\Models\User;
use App\Modules\Core\Settings\Models\NumberSeries;

final class NumberSeriesPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('core.setting.view');
    }

    public function view(User $user, NumberSeries $series): bool
    {
        return $user->is_active && $user->can('core.setting.view');
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('core.setting.edit');
    }

    public function update(User $user, NumberSeries $series): bool
    {
        return $user->is_active && $user->can('core.setting.edit');
    }
}
