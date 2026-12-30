<?php

declare(strict_types=1);

namespace App\Modules\Masters\Policies;

use App\Models\User;
use App\Modules\Masters\Models\Item;

final class ItemPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('masters.item.view');
    }

    public function view(User $user, Item $item): bool
    {
        return $user->is_active && $user->can('masters.item.view');
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('masters.item.create');
    }

    public function update(User $user, Item $item): bool
    {
        return $user->is_active && $user->can('masters.item.edit');
    }
}
