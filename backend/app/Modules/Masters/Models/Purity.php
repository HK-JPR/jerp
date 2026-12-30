<?php

declare(strict_types=1);

namespace App\Modules\Masters\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $metal_id
 * @property string $name
 * @property string $percent
 * @property bool $is_active
 * @property int $version
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Metal $metal
 */
class Purity extends Model
{
    protected $table = 'purities';

    protected $fillable = [
        'metal_id',
        'name',
        'percent',
        'is_active',
        'version',
        'created_by',
        'updated_by',
    ];

    protected $attributes = [
        'is_active' => true,
        'version' => 1,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'metal_id' => 'integer',
            'percent' => 'decimal:3',
            'is_active' => 'boolean',
            'version' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Metal, $this>
     */
    public function metal(): BelongsTo
    {
        return $this->belongsTo(Metal::class);
    }
}
