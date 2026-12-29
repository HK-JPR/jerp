<?php

declare(strict_types=1);

namespace App\Modules\Core\Organization\Policies;

use App\Models\User;
use App\Modules\Core\Organization\Models\Company;

final class CompanyPolicy
{
    public function view(User $user, ?Company $company = null): bool
    {
        return $user->can('settings.company.view');
    }

    public function update(User $user, ?Company $company = null): bool
    {
        return $user->can('settings.company.edit');
    }
}
