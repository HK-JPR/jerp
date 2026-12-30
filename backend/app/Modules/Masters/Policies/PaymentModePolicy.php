<?php

declare(strict_types=1);

namespace App\Modules\Masters\Policies;

use App\Models\User;
use App\Modules\Masters\Models\PaymentMode;

final class PaymentModePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('masters.payment_mode.view');
    }

    public function view(User $user, PaymentMode $paymentMode): bool
    {
        return $user->is_active && $user->can('masters.payment_mode.view');
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('masters.payment_mode.create');
    }

    public function update(User $user, PaymentMode $paymentMode): bool
    {
        return $user->is_active && $user->can('masters.payment_mode.edit');
    }
}
