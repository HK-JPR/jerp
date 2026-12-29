<?php

declare(strict_types=1);

namespace App\Modules\Core\Organization\Models;

use Database\Factories\LocationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string|null $address
 * @property string|null $city
 * @property string|null $pincode
 * @property string $state_code
 * @property string|null $gstin
 * @property string|null $phone
 * @property string|null $email
 * @property bool $is_active
 * @property int $version
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'code',
    'name',
    'address',
    'city',
    'pincode',
    'state_code',
    'gstin',
    'phone',
    'email',
    'is_active',
    'version',
    'created_by',
    'updated_by',
])]
class Location extends Model
{
    /** @use HasFactory<LocationFactory> */
    use HasFactory;

    protected static function newFactory(): LocationFactory
    {
        return LocationFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'version' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }
}
