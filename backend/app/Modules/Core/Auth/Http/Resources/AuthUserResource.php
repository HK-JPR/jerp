<?php

declare(strict_types=1);

namespace App\Modules\Core\Auth\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
final class AuthUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->resource->loadMissing('roles.permissions');

        $roleNames = $this->roles
            ->pluck('name')
            ->map(static fn (mixed $name): string => (string) $name)
            ->sort()
            ->values()
            ->all();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'mobile' => $this->mobile,
            'is_active' => $this->is_active,
            'two_factor_enabled' => $this->hasEnabledTwoFactorAuthentication(),
            'roles' => $roleNames,
            'permissions' => $this->effectivePermissionNames(),
            'max_discount_percent' => $this->maxDiscountPercent(),
            'last_login_at' => $this->last_login_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            'password_changed_at' => $this->password_changed_at?->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }
}
