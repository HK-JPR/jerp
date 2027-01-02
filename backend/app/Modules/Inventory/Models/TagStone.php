<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Modules\Masters\Models\Stone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Stone detail attached to a serialized jewellery tag.
 *
 * @property int $id
 * @property int $tag_id
 * @property int $stone_id
 * @property int $pcs
 * @property string $carat
 * @property string $rate
 * @property string $amount
 * @property string|null $certificate_no
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Tag $tag
 * @property-read Stone $stone
 */
class TagStone extends Model
{
    protected $table = 'tag_stones';

    protected $fillable = [
        'tag_id',
        'stone_id',
        'pcs',
        'carat',
        'rate',
        'amount',
        'certificate_no',
        'created_by',
        'updated_by',
    ];

    protected $attributes = [
        'pcs' => 1,
        'carat' => '0.000',
        'rate' => '0.00',
        'amount' => '0.00',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tag_id' => 'integer',
            'stone_id' => 'integer',
            'pcs' => 'integer',
            'carat' => 'decimal:3',
            'rate' => 'decimal:2',
            'amount' => 'decimal:2',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Tag, $this>
     */
    public function tag(): BelongsTo
    {
        return $this->belongsTo(Tag::class);
    }

    /**
     * @return BelongsTo<Stone, $this>
     */
    public function stone(): BelongsTo
    {
        return $this->belongsTo(Stone::class);
    }
}
