<?php

declare(strict_types=1);

namespace App\Modules\Masters\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $parent_id
 * @property int $parent_key
 * @property string $name
 * @property int|null $metal_id
 * @property string|null $hsn_code
 * @property int|null $tax_code_id
 * @property string $allowed_loss_percent
 * @property bool $is_active
 * @property int $version
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Category|null $parent
 * @property-read Collection<int, Category> $children
 * @property-read Metal|null $metal
 * @property-read TaxCode|null $taxCode
 * @property-read Collection<int, Item> $items
 */
class Category extends Model
{
    protected $table = 'categories';

    protected $fillable = [
        'parent_id',
        'name',
        'metal_id',
        'hsn_code',
        'tax_code_id',
        'allowed_loss_percent',
        'is_active',
        'version',
        'created_by',
        'updated_by',
    ];

    protected $attributes = [
        'allowed_loss_percent' => '0.000',
        'is_active' => true,
        'version' => 1,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'parent_id' => 'integer',
            'parent_key' => 'integer',
            'metal_id' => 'integer',
            'tax_code_id' => 'integer',
            'allowed_loss_percent' => 'decimal:3',
            'is_active' => 'boolean',
            'version' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<Category, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * @return BelongsTo<Metal, $this>
     */
    public function metal(): BelongsTo
    {
        return $this->belongsTo(Metal::class);
    }

    /**
     * @return BelongsTo<TaxCode, $this>
     */
    public function taxCode(): BelongsTo
    {
        return $this->belongsTo(TaxCode::class);
    }

    /**
     * @return HasMany<Item, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }
}
