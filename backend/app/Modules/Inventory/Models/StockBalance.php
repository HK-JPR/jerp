<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Modules\Core\Access\Scope\ScopedByArea;
use App\Modules\Core\Organization\Models\Department;
use App\Modules\Core\Organization\Models\Location;
use App\Modules\Masters\Models\Item;
use App\Modules\Masters\Models\Party;
use App\Modules\Masters\Models\Purity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Cached stock balance bucket rebuildable strictly from stock_movements.
 * Only StockService updates this table.
 *
 * @property int $id
 * @property int $item_id
 * @property int $purity_id
 * @property int $location_id
 * @property int $department_id
 * @property int|null $holder_party_id
 * @property int $holder_party_key
 * @property int $pcs
 * @property string $gross_wt
 * @property string $net_wt
 * @property string $fine_wt
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Item $item
 * @property-read Purity $purity
 * @property-read Location $location
 * @property-read Department $department
 * @property-read Party|null $holder
 */
class StockBalance extends Model
{
    use ScopedByArea;

    protected $table = 'stock_balances';

    protected $fillable = [
        'item_id',
        'purity_id',
        'location_id',
        'department_id',
        'holder_party_id',
        'pcs',
        'gross_wt',
        'net_wt',
        'fine_wt',
    ];

    protected $attributes = [
        'pcs' => 0,
        'gross_wt' => '0.000',
        'net_wt' => '0.000',
        'fine_wt' => '0.000',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'item_id' => 'integer',
            'purity_id' => 'integer',
            'location_id' => 'integer',
            'department_id' => 'integer',
            'holder_party_id' => 'integer',
            'holder_party_key' => 'integer',
            'pcs' => 'integer',
            'gross_wt' => 'decimal:3',
            'net_wt' => 'decimal:3',
            'fine_wt' => 'decimal:3',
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
}
