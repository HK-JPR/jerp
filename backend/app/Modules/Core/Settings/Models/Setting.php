<?php

declare(strict_types=1);

namespace App\Modules\Core\Settings\Models;

use App\Modules\Core\Organization\Models\Location;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $key
 * @property int|null $location_id
 * @property int $location_key
 * @property array<string, mixed> $value
 * @property Carbon $effective_from
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Location|null $location
 */
class Setting extends Model
{
    protected $fillable = [
        'key',
        'location_id',
        'value',
        'effective_from',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'location_id' => 'integer',
            'location_key' => 'integer',
            'value' => 'array',
            'effective_from' => 'date:Y-m-d',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * Extract the typed scalar value stored inside the JSON envelope `{"v": ...}`.
     */
    public function unwrapValue(): string|bool
    {
        $raw = $this->value;
        $inner = $raw['v'] ?? null;

        if (is_bool($inner) || is_string($inner)) {
            return $inner;
        }

        if (is_int($inner)) {
            return (string) $inner;
        }

        return '';
    }
}
