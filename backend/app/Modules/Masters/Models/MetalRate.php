<?php

declare(strict_types=1);

namespace App\Modules\Masters\Models;

use App\Models\User;
use App\Modules\Core\Organization\Models\Location;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Append-only daily metal rate entry. Revisions always append a new row.
 *
 * @property int $id
 * @property int $metal_id
 * @property int $purity_id
 * @property int|null $location_id
 * @property string $sale_rate
 * @property string $buy_rate
 * @property Carbon $effective_at
 * @property int $user_id
 * @property Carbon $created_at
 */
class MetalRate extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'metal_rates';

    protected $fillable = [
        'metal_id',
        'purity_id',
        'location_id',
        'sale_rate',
        'buy_rate',
        'effective_at',
        'user_id',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'metal_id' => 'integer',
            'purity_id' => 'integer',
            'location_id' => 'integer',
            'sale_rate' => 'decimal:2',
            'buy_rate' => 'decimal:2',
            'effective_at' => 'datetime',
            'user_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Metal rates are append-only and cannot be modified.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Metal rates are append-only and cannot be deleted.');
        });
    }

    /**
     * @return BelongsTo<Metal, $this>
     */
    public function metal(): BelongsTo
    {
        return $this->belongsTo(Metal::class);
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
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
