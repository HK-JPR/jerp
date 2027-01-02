<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Modules\Core\Access\Scope\ScopeContext;
use App\Modules\Core\Access\Scope\ScopeQueryHelper;
use App\Modules\Core\Organization\Models\Department;
use App\Modules\Core\Organization\Models\Location;
use App\Modules\Masters\Models\Item;
use App\Modules\Masters\Models\Party;
use App\Modules\Masters\Models\Purity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Append-only stock movement ledger row (docs/04-data-model.md, docs/08-stock-accounting.md).
 * Only StockService writes rows; corrections always append a reversing entry via reversal_of_id.
 *
 * @property int $id
 * @property Carbon $occurred_at
 * @property string $doc_type
 * @property int $doc_id
 * @property int|null $tag_id
 * @property int $item_id
 * @property int $purity_id
 * @property int|null $from_location_id
 * @property int|null $from_department_id
 * @property int|null $from_holder_id
 * @property int|null $to_location_id
 * @property int|null $to_department_id
 * @property int|null $to_holder_id
 * @property int $pcs
 * @property string $gross_wt
 * @property string $net_wt
 * @property string $fine_wt
 * @property int|null $reversal_of_id
 * @property int|null $created_by
 * @property Carbon $created_at
 * @property-read Tag|null $tag
 * @property-read Item $item
 * @property-read Purity $purity
 * @property-read Location|null $fromLocation
 * @property-read Department|null $fromDepartment
 * @property-read Party|null $fromHolder
 * @property-read Location|null $toLocation
 * @property-read Department|null $toDepartment
 * @property-read Party|null $toHolder
 * @property-read StockMovement|null $reversalOf
 * @property-read StockMovement|null $reversal
 */
class StockMovement extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'stock_movements';

    protected $fillable = [
        'occurred_at',
        'doc_type',
        'doc_id',
        'tag_id',
        'item_id',
        'purity_id',
        'from_location_id',
        'from_department_id',
        'from_holder_id',
        'to_location_id',
        'to_department_id',
        'to_holder_id',
        'pcs',
        'gross_wt',
        'net_wt',
        'fine_wt',
        'reversal_of_id',
        'created_by',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'doc_id' => 'integer',
            'tag_id' => 'integer',
            'item_id' => 'integer',
            'purity_id' => 'integer',
            'from_location_id' => 'integer',
            'from_department_id' => 'integer',
            'from_holder_id' => 'integer',
            'to_location_id' => 'integer',
            'to_department_id' => 'integer',
            'to_holder_id' => 'integer',
            'pcs' => 'integer',
            'gross_wt' => 'decimal:3',
            'net_wt' => 'decimal:3',
            'fine_wt' => 'decimal:3',
            'reversal_of_id' => 'integer',
            'created_by' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Stock movements are append-only and cannot be modified.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Stock movements are append-only and cannot be deleted.');
        });
    }

    /**
     * Dual-sided fail-closed visibility: a movement is visible when source OR destination pair is in scope.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeVisibleTo(Builder $query, ?ScopeContext $context): Builder
    {
        ScopeQueryHelper::applyVisibleToAnyPair(
            $query,
            $context,
            $this->qualifyColumn('from_location_id'),
            $this->qualifyColumn('from_department_id'),
            $this->qualifyColumn('to_location_id'),
            $this->qualifyColumn('to_department_id'),
        );

        return $query;
    }

    /**
     * @return BelongsTo<Tag, $this>
     */
    public function tag(): BelongsTo
    {
        return $this->belongsTo(Tag::class);
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * @return BelongsTo<Purity, $this>
     */
    public function purity(): BelongsTo
    {
        return $this->belongsTo(Purity::class);
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function fromLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'from_location_id');
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function fromDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'from_department_id');
    }

    /**
     * @return BelongsTo<Party, $this>
     */
    public function fromHolder(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'from_holder_id');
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
     * @return BelongsTo<Party, $this>
     */
    public function toHolder(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'to_holder_id');
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    /**
     * @return HasOne<self, $this>
     */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reversal_of_id');
    }
}
