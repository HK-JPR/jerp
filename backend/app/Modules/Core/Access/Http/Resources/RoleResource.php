<?php

declare(strict_types=1);

namespace App\Modules\Core\Access\Http\Resources;

use App\Modules\Core\Access\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Role
 */
final class RoleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $permissions = $this->relationLoaded('permissions')
            ? $this->permissions->pluck('name')->map(static fn (mixed $name): string => (string) $name)->sort()->values()->all()
            : [];

        return [
            'id' => $this->id,
            'name' => $this->name,
            'is_system' => $this->is_system,
            'max_discount_percent' => $this->max_discount_percent !== null ? (string) $this->max_discount_percent : null,
            'permissions_count' => $this->permissions_count ?? count($permissions),
            'users_count' => $this->users_count ?? 0,
            'permissions' => $permissions,
            'version' => $this->version,
            'created_at' => $this->created_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            'updated_at' => $this->updated_at?->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }
}
