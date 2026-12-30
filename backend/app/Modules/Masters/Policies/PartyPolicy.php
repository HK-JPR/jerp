<?php

declare(strict_types=1);

namespace App\Modules\Masters\Policies;

use App\Models\User;
use App\Modules\Masters\Models\Party;

final class PartyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('masters.party.view');
    }

    public function view(User $user, Party $party): bool
    {
        return $user->is_active && $user->can('masters.party.view');
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('masters.party.create');
    }

    public function update(User $user, Party $party): bool
    {
        return $user->is_active && $user->can('masters.party.edit');
    }

    public function revealPan(User $user, Party $party): bool
    {
        return $user->is_active && $user->can('masters.party.edit');
    }
}
