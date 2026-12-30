<?php

declare(strict_types=1);

namespace App\Models;

use App\Modules\Core\Access\Models\Role;
use App\Modules\Core\Access\Models\UserScope;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $mobile
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property list<string>|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property bool $is_active
 * @property Carbon|null $last_login_at
 * @property Carbon|null $password_changed_at
 * @property int $version
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'mobile', 'password', 'is_active', 'version', 'created_by', 'updated_by'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;
    use HasRoles;
    use Notifiable;

    protected string $guard_name = 'web';

    protected $attributes = [
        'is_active' => true,
        'version' => 1,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'version' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function hasEnabledTwoFactorAuthentication(): bool
    {
        return $this->two_factor_secret !== null
            && $this->two_factor_secret !== ''
            && $this->two_factor_confirmed_at !== null;
    }

    /**
     * Effective sorted list of permission names granted across all assigned roles.
     *
     * @return list<string>
     */
    public function effectivePermissionNames(): array
    {
        $names = [];
        foreach ($this->getAllPermissions() as $permission) {
            $names[] = (string) $permission->name;
        }

        $names = array_values(array_unique($names));
        sort($names);

        return $names;
    }

    /**
     * Maximum discount percent across assigned roles holding `discount.limit`, as a DECIMAL(5,2) string.
     */
    public function maxDiscountPercent(): ?string
    {
        $roles = $this->relationLoaded('roles') ? $this->roles : $this->roles()->with('permissions')->get();
        $max = null;

        foreach ($roles as $role) {
            if (! $role instanceof Role) {
                continue;
            }

            if ($role->max_discount_percent === null) {
                continue;
            }

            $hasDiscountLimit = $role->relationLoaded('permissions')
                ? $role->permissions->contains('name', 'discount.limit')
                : $role->hasPermissionTo('discount.limit');

            if (! $hasDiscountLimit) {
                continue;
            }

            $candidate = (string) $role->max_discount_percent;
            if ($max === null || bccomp($candidate, $max, 2) === 1) {
                $max = $candidate;
            }
        }

        return $max;
    }

    /**
     * @return HasMany<UserScope, $this>
     */
    public function scopes(): HasMany
    {
        return $this->hasMany(UserScope::class);
    }
}
