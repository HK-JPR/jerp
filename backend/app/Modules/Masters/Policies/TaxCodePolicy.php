<?php

declare(strict_types=1);

namespace App\Modules\Masters\Policies;

use App\Models\User;
use App\Modules\Masters\Models\TaxCode;

final class TaxCodePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('masters.tax.view');
    }

    public function view(User $user, TaxCode $taxCode): bool
    {
        return $user->is_active && $user->can('masters.tax.view');
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('masters.tax.create');
    }

    public function update(User $user, TaxCode $taxCode): bool
    {
        return $user->is_active && $user->can('masters.tax.edit');
    }
}
