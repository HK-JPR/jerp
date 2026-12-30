<?php

declare(strict_types=1);

namespace App\Modules\Core\Settings\Policies;

use App\Models\User;

final class SettingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('core.setting.view');
    }

    public function update(User $user): bool
    {
        return $user->is_active && $user->can('core.setting.edit');
    }
}
