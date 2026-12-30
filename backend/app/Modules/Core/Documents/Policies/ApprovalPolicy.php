<?php

declare(strict_types=1);

namespace App\Modules\Core\Documents\Policies;

use App\Models\User;
use App\Modules\Core\Documents\Models\Approval;

final class ApprovalPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('core.approval.view');
    }

    public function view(User $user, Approval $approval): bool
    {
        return $user->is_active && $user->can('core.approval.view');
    }

    public function decide(User $user, Approval $approval): bool
    {
        return $user->is_active && $user->can('core.approval.view');
    }
}
