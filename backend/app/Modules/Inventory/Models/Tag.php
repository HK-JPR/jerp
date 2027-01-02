<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Modules\Core\Access\Scope\ScopedByArea;
use App\Modules\Core\Documents\Models\Document;
use App\Modules\Core\Organization\Models\Department;
use App\Modules\Core\Organization\Models\Location;
use App\Modules\Masters\Models\Item;
use App\Modules\Masters\Models\Party;
use App\Modules\Masters\Models\Purity;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Serialized jewellery tag (docs/04-data-model.md).
 * Only StockService may change status, location, department, holder, or reservation.
 *
 * @property int $id
 * @property string $tag_no
 * @property int $item_id
 * @property int|null $design_id
 * @property int $purity_id
 * @property string|null $huid
 * @property string|null $active_huid
 * @property string $gross_wt
 * @property string $stone_wt
 * @property string $net_wt
 * @property string $fine_wt
 * @property int $pcs
 * @property string|null $size
 * @property string $status
 * @property int|null $reserved_document_id
 * @property int $location_id
 * @property int $department_id
 * @property int|null $holder_party_id
 * @property string $cost_metal
 * @property string $cost_making
 * @property string $cost_stone
 * @property string $cost_other
 * @property string|null $cost_code
 * @property string|null $image
 * @property int $version
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Item $item
 * @property-read Purity $purity
 * @property-read Location $location
 * @property-read Department $department
 * @property-read Party|null $holder
 * @property-read Document|null $reservedDocument
 * @property-read Collection<int, TagStone> $stones
 * @property-read Collection<int, StockMovement> $movements
 */
class Tag extends Model
{
    use ScopedByArea;

    public const STATUS_IN_STOCK = 'in_stock';

    public const STATUS_RESERVED = 'reserved';

    public const STATUS_ON_APPROVAL = 'on_approval';

    public const STATUS_IN_TRANSIT = 'in_transit';

    public const STATUS_WITH_KARIGAR = 'with_karigar';

    public const STATUS_SOLD = 'sold';

    public const STATUS_RETURNED_TO_SUPPLIER = 'returned_to_supplier';

    public const STATUS_MELTED = 'melted';

    /**
     * Statuses where a tag is still live in inventory/custody and holds its unique HUID.
     *
     * @var list<string>
     */
    public const ACTIVE_STATUSES = [
        self::STATUS_IN_STOCK,
        self::STATUS_RESERVED,
        self::STATUS_ON_APPROVAL,
        self::STATUS_IN_TRANSIT,
        self::STATUS_WITH_KARIGAR,
    ];

    /**
     * All permitted tag statuses.
     *
     * @var list<string>
     */
    public const ALL_STATUSES = [
        self::STATUS_IN_STOCK,
        self::STATUS_RESERVED,
        self::STATUS_ON_APPROVAL,
        self::STATUS_IN_TRANSIT,
        self::STATUS_WITH_KARIGAR,
        self::STATUS_SOLD,
        self::STATUS_RETURNED_TO_SUPPLIER,
        self::STATUS_MELTED,
    ];

    protected $table = 'tags';

    protected $fillable = [
        'tag_no',
        'item_id',
        'design_id',
        'purity_id',
        'huid',
        'gross_wt',
        'stone_wt',
        'net_wt',
        'fine_wt',
        'pcs',
        'size',
        'status',
        'reserved_document_id',
        'location_id',
        'department_id',
        'holder_party_id',
        'cost_metal',
        'cost_making',
        'cost_stone',
        'cost_other',
        'cost_code',
        'image',
        'version',
        'created_by',
        'updated_by',
    ];

    protected $attributes = [
        'stone_wt' => '0.000',
        'pcs' => 1,
        'status' => self::STATUS_IN_STOCK,
        'cost_metal' => '0.00',
        'cost_making' => '0.00',
        'cost_stone' => '0.00',
        'cost_other' => '0.00',
        'version' => 1,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'item_id' => 'integer',
            'design_id' => 'integer',
            'purity_id' => 'integer',
            'gross_wt' => 'decimal:3',
            'stone_wt' => 'decimal:3',
            'net_wt' => 'decimal:3',
            'fine_wt' => 'decimal:3',
            'pcs' => 'integer',
            'reserved_document_id' => 'integer',
            'location_id' => 'integer',
            'department_id' => 'integer',
            'holder_party_id' => 'integer',
            'cost_metal' => 'decimal:2',
            'cost_making' => 'decimal:2',
            'cost_stone' => 'decimal:2',
            'cost_other' => 'decimal:2',
            'version' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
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
     * @return BelongsTo<Party, $this>
     */
    public function holder(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'holder_party_id');
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function reservedDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'reserved_document_id');
    }

    /**
     * @return HasMany<TagStone, $this>
     */
    public function stones(): HasMany
    {
        return $this->hasMany(TagStone::class);
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
}
