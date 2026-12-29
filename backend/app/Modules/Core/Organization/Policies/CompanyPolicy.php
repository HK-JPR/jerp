<?php

declare(strict_types=1);

namespace App\Modules\Core\Organization\Policies;

use App\Models\User;
use App\Modules\Core\Organization\Models\Company;

final class CompanyPolicy
{
    public function view(User $user): bool
    {
        // TODO(P1.04): replace with $user->can('core.company.view') once spatie/laravel-permission is seeded.
        return $user->is_active;
    }

    public function update(User $user, ?Company $company = null): bool
    {
        // TODO(P1.04): replace with $user->can('core.company.edit') once spatie/laravel-permission is seeded.
        return $user->is_active;
    }
}
