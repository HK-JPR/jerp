<?php

declare(strict_types=1);

namespace App\Modules\Core\Access\Http\Resources;

use App\Models\User;
use App\Modules\Core\Access\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
final class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $roles = $this->relationLoaded('roles')
            ? $this->roles->map(static function (mixed $role): array {
                /** @var Role $role */
                return [
                    'id' => (int) $role->id,
                    'name' => (string) $role->name,
                ];
            })->values()->all()
            : [];

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'mobile' => $this->mobile,
            'is_active' => $this->is_active,
            'two_factor_enabled' => $this->hasEnabledTwoFactorAuthentication(),
            'roles' => $roles,
            'permissions' => $this->effectivePermissionNames(),
            'max_discount_percent' => $this->maxDiscountPercent(),
            'version' => $this->version,
            'last_login_at' => $this->last_login_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            'password_changed_at' => $this->password_changed_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            'created_at' => $this->created_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            'updated_at' => $this->updated_at?->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }
}
