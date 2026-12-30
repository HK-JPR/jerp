<?php

declare(strict_types=1);

namespace App\Modules\Masters\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property int|null $party_id
 * @property array<string, mixed> $rules
 * @property bool $is_active
 * @property int $version
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ChargeChart extends Model
{
    protected $table = 'charge_charts';

    protected $fillable = [
        'name',
        'party_id',
        'rules',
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
            'party_id' => 'integer',
            'rules' => 'array',
            'is_active' => 'boolean',
            'version' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }
}
