<?php

declare(strict_types=1);

namespace App\Modules\Core\Documents\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Versioned workflow definition. Published versions are immutable so in-flight
 * documents pinned to a workflow_version_id always finish on that exact version.
 *
 * @property int $id
 * @property string $doc_type
 * @property int $version
 * @property array<string, mixed> $definition
 * @property string $status
 * @property int $lock_version
 * @property Carbon|null $published_at
 * @property int|null $published_by
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $publisher
 */
class WorkflowDefinition extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    protected $table = 'workflow_definitions';

    protected $fillable = [
        'doc_type',
        'version',
        'definition',
        'status',
        'lock_version',
        'published_at',
        'published_by',
        'created_by',
        'updated_by',
    ];

    protected static function booted(): void
    {
        static::updating(static function (self $model): void {
            if ($model->getOriginal('status') === self::STATUS_PUBLISHED) {
                throw new LogicException('Published workflow definitions are immutable. Clone to a new draft version instead.');
            }
        });

        static::deleting(static function (self $model): void {
            if ($model->status === self::STATUS_PUBLISHED) {
                throw new LogicException('Published workflow definitions cannot be deleted.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'definition' => 'array',
            'lock_version' => 'integer',
            'published_at' => 'datetime',
            'published_by' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    /**
     * Find the transition definition for a given source status and action.
     *
     * @return array<string, mixed>|null
     */
    public function findTransition(string $fromStatus, string $action): ?array
    {
        $transitions = $this->definition['transitions'] ?? [];
        if (! is_array($transitions)) {
            return null;
        }

        foreach ($transitions as $transition) {
            if (
                is_array($transition)
                && ($transition['from'] ?? null) === $fromStatus
                && ($transition['action'] ?? null) === $action
            ) {
                return $transition;
            }
        }

        return null;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}
