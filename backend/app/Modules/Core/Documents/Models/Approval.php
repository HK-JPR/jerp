<?php

declare(strict_types=1);

namespace App\Modules\Core\Documents\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $document_id
 * @property int $workflow_version_id
 * @property string $transition_action
 * @property string $target_status
 * @property array<string, mixed> $rule
 * @property string $required_role
 * @property string $status
 * @property int $requested_by
 * @property Carbon $requested_at
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $decision
 * @property string|null $note
 * @property int $version
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Document $document
 * @property-read WorkflowDefinition $workflowVersion
 * @property-read User $requester
 * @property-read User|null $decider
 */
class Approval extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'approvals';

    protected $fillable = [
        'document_id',
        'workflow_version_id',
        'transition_action',
        'target_status',
        'rule',
        'required_role',
        'status',
        'requested_by',
        'requested_at',
        'decided_by',
        'decided_at',
        'decision',
        'note',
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
            'document_id' => 'integer',
            'workflow_version_id' => 'integer',
            'rule' => 'array',
            'requested_by' => 'integer',
            'requested_at' => 'datetime',
            'decided_by' => 'integer',
            'decided_at' => 'datetime',
            'version' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /**
     * @return BelongsTo<WorkflowDefinition, $this>
     */
    public function workflowVersion(): BelongsTo
    {
        return $this->belongsTo(WorkflowDefinition::class, 'workflow_version_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
