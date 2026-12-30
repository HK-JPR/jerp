<?php

declare(strict_types=1);

namespace App\Modules\Core\Audit\Models;

use App\Models\User;
use App\Modules\Core\Organization\Models\Department;
use App\Modules\Core\Organization\Models\Location;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Append-only audit log entry. Application code may only insert and read rows.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $action
 * @property string $entity
 * @property string|null $entity_id
 * @property int|null $location_id
 * @property int|null $department_id
 * @property array<string, mixed>|null $old
 * @property array<string, mixed>|null $new
 * @property string|null $ip
 * @property string|null $user_agent
 * @property Carbon $created_at
 */
#[Fillable([
    'user_id',
    'action',
    'entity',
    'entity_id',
    'location_id',
    'department_id',
    'old',
    'new',
    'ip',
    'user_agent',
    'created_at',
])]
final class AuditLog extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'location_id' => 'integer',
            'department_id' => 'integer',
            'old' => 'array',
            'new' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Audit logs are append-only and cannot be modified.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Audit logs are append-only and cannot be deleted.');
        });
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }
}
