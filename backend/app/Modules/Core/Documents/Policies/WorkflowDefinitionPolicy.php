<?php

declare(strict_types=1);

namespace App\Modules\Core\Documents\Policies;

use App\Models\User;
use App\Modules\Core\Documents\Models\WorkflowDefinition;

final class WorkflowDefinitionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('core.setting.view');
    }

    public function view(User $user, WorkflowDefinition $workflow): bool
    {
        return $user->is_active && $user->can('core.setting.view');
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('core.setting.edit');
    }

    public function update(User $user, WorkflowDefinition $workflow): bool
    {
        return $user->is_active && $user->can('core.setting.edit');
    }

    public function publish(User $user, WorkflowDefinition $workflow): bool
    {
        return $user->is_active && $user->can('core.setting.edit');
    }

    public function clone(User $user, WorkflowDefinition $workflow): bool
    {
        return $user->is_active && $user->can('core.setting.edit');
    }
}
