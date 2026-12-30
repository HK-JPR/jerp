<?php

declare(strict_types=1);

namespace App\Modules\Core\Audit\Policies;

use App\Models\User;
use App\Modules\Core\Audit\Models\AuditLog;

final class AuditLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('core.audit.view');
    }

    public function view(User $user, AuditLog $auditLog): bool
    {
        return $user->is_active && $user->can('core.audit.view');
    }

    public function export(User $user): bool
    {
        return $user->is_active && $user->can('core.audit.export');
    }
}
