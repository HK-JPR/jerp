<?php

declare(strict_types=1);

namespace App\Modules\Core\Settings\Models;

use App\Modules\Core\Organization\Models\Location;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $doc_type
 * @property int $location_id
 * @property string $fin_year
 * @property string $prefix
 * @property int $next_number
 * @property int $padding
 * @property int $version
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Location|null $location
 */
class NumberSeries extends Model
{
    protected $table = 'number_series';

    protected $fillable = [
        'doc_type',
        'location_id',
        'fin_year',
        'prefix',
        'next_number',
        'padding',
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
            'location_id' => 'integer',
            'next_number' => 'integer',
            'padding' => 'integer',
            'version' => 'integer',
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

    public function formatNumber(int $sequence): string
    {
        $padded = str_pad((string) $sequence, $this->padding, '0', STR_PAD_LEFT);

        return $this->prefix.$padded;
    }
}
