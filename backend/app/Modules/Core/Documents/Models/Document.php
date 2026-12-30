<?php

declare(strict_types=1);

namespace App\Modules\Core\Documents\Models;

use App\Modules\Core\Access\Scope\AreaScope;
use App\Modules\Core\Access\Scope\ScopeContext;
use App\Modules\Core\Access\Scope\ScopedByArea;
use App\Modules\Core\Access\Scope\ScopeQueryHelper;
use App\Modules\Core\Organization\Models\Department;
use App\Modules\Core\Organization\Models\Location;
use App\Support\Exceptions\ApiException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Shared base header for all ERP business documents (docs/04-data-model.md, docs/08-stock-accounting.md).
 * First production model adopting fail-closed location-department scoping (ScopedByArea).
 *
 * @property int $id
 * @property string $doc_type
 * @property string|null $number
 * @property string|null $fin_year
 * @property Carbon $doc_date
 * @property int|null $party_id
 * @property int $location_id
 * @property int $department_id
 * @property int|null $to_location_id
 * @property int|null $to_department_id
 * @property string $status
 * @property int $workflow_version_id
 * @property string $subtotal
 * @property string $discount
 * @property string $taxable
 * @property string $tax_total
 * @property string $round_off
 * @property string $total
 * @property array<string, mixed>|null $rate_snapshot
 * @property array<string, mixed>|null $custom
 * @property string|null $cancelled_reason
 * @property Carbon|null $posted_at
 * @property int|null $posted_by
 * @property Carbon|null $cancelled_at
 * @property int|null $cancelled_by
 * @property int $version
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read WorkflowDefinition $workflowVersion
 * @property-read Location $location
 * @property-read Department $department
 * @property-read Location|null $toLocation
 * @property-read Department|null $toDepartment
 * @property-read Collection<int, DocumentLine> $lines
 * @property-read Collection<int, DocumentLink> $linksFrom
 * @property-read Collection<int, DocumentLink> $linksTo
 * @property-read Collection<int, Approval> $approvals
 */
class Document extends Model
{
    use ScopedByArea;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PENDING_APPROVAL = 'pending_approval';

    public const STATUS_POSTED = 'posted';

    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'documents';

    protected $fillable = [
        'doc_type',
        'number',
        'fin_year',
        'doc_date',
        'party_id',
        'location_id',
        'department_id',
        'to_location_id',
        'to_department_id',
        'status',
        'workflow_version_id',
        'subtotal',
        'discount',
        'taxable',
        'tax_total',
        'round_off',
        'total',
        'rate_snapshot',
        'custom',
        'cancelled_reason',
        'posted_at',
        'posted_by',
        'cancelled_at',
        'cancelled_by',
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
            'doc_date' => 'date',
            'party_id' => 'integer',
            'location_id' => 'integer',
            'department_id' => 'integer',
            'to_location_id' => 'integer',
            'to_department_id' => 'integer',
            'workflow_version_id' => 'integer',
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'taxable' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'round_off' => 'decimal:2',
            'total' => 'decimal:2',
            'rate_snapshot' => 'array',
            'custom' => 'array',
            'posted_at' => 'datetime',
            'posted_by' => 'integer',
            'cancelled_at' => 'datetime',
            'cancelled_by' => 'integer',
            'version' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isPendingApproval(): bool
    {
        return $this->status === self::STATUS_PENDING_APPROVAL;
    }

    public function isPosted(): bool
    {
        return $this->status === self::STATUS_POSTED;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function isEditable(): bool
    {
        return $this->isDraft();
    }

    public function assertEditable(): void
    {
        if (! $this->isEditable()) {
            throw ApiException::conflict(
                "Documents in '{$this->status}' status cannot be edited or deleted. Cancel posted documents by reversal.",
                'DOCUMENT_NOT_EDITABLE',
            );
        }
    }

    /**
     * Dual-sided visibility for transfer documents (source OR destination in scope).
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeVisibleForTransfer(Builder $query, ?ScopeContext $context): Builder
    {
        $query->withoutGlobalScope(AreaScope::class);

        ScopeQueryHelper::applyVisibleToAnyPair(
            $query,
            $context,
            $this->qualifyColumn('location_id'),
            $this->qualifyColumn('department_id'),
            $this->qualifyColumn('to_location_id'),
            $this->qualifyColumn('to_department_id'),
        );

        return $query;
    }

    /**
     * @return BelongsTo<WorkflowDefinition, $this>
     */
    public function workflowVersion(): BelongsTo
    {
        return $this->belongsTo(WorkflowDefinition::class, 'workflow_version_id');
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

    /**
     * @return BelongsTo<Location, $this>
     */
    public function toLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'to_location_id');
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function toDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'to_department_id');
    }

    /**
     * @return HasMany<DocumentLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(DocumentLine::class);
    }

    /**
     * @return HasMany<DocumentLink, $this>
     */
    public function linksFrom(): HasMany
    {
        return $this->hasMany(DocumentLink::class, 'from_document_id');
    }

    /**
     * @return HasMany<DocumentLink, $this>
     */
    public function linksTo(): HasMany
    {
        return $this->hasMany(DocumentLink::class, 'to_document_id');
    }

    /**
     * @return HasMany<Approval, $this>
     */
    public function approvals(): HasMany
    {
        return $this->hasMany(Approval::class);
    }
}
