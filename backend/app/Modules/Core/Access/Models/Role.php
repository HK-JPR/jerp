<?php

declare(strict_types=1);

namespace App\Modules\Core\Access\Models;

use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * @property int $id
 * @property string $name
 * @property string $guard_name
 * @property string|null $max_discount_percent
 * @property bool $is_system
 * @property int $version
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class Role extends SpatieRole
{
    protected $attributes = [
        'guard_name' => 'web',
        'is_system' => false,
        'version' => 1,
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'guard_name',
        'max_discount_percent',
        'is_system',
        'version',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'max_discount_percent' => 'decimal:2',
            'is_system' => 'boolean',
            'version' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }
}
