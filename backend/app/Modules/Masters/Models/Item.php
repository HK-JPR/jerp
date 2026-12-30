<?php

declare(strict_types=1);

namespace App\Modules\Masters\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $category_id
 * @property string|null $code
 * @property string $name
 * @property string $unit
 * @property string $stock_type
 * @property int|null $default_making_chart_id
 * @property bool $huid_exempt
 * @property bool $is_active
 * @property int $version
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Category $category
 * @property-read ChargeChart|null $defaultMakingChart
 */
class Item extends Model
{
    public const UNITS = ['gram', 'carat', 'piece'];

    public const STOCK_TYPES = ['tagged', 'loose', 'stone'];

    protected $table = 'items';

    protected $fillable = [
        'category_id',
        'code',
        'name',
        'unit',
        'stock_type',
        'default_making_chart_id',
        'huid_exempt',
        'is_active',
        'version',
        'created_by',
        'updated_by',
    ];

    protected $attributes = [
        'huid_exempt' => false,
        'is_active' => true,
        'version' => 1,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category_id' => 'integer',
            'default_making_chart_id' => 'integer',
            'huid_exempt' => 'boolean',
            'is_active' => 'boolean',
            'version' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<ChargeChart, $this>
     */
    public function defaultMakingChart(): BelongsTo
    {
        return $this->belongsTo(ChargeChart::class, 'default_making_chart_id');
    }
}
