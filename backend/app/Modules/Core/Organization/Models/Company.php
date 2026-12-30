<?php

declare(strict_types=1);

namespace App\Modules\Core\Organization\Models;

use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $legal_name
 * @property string|null $trade_name
 * @property string|null $address
 * @property string|null $city
 * @property string|null $state_code
 * @property string|null $pincode
 * @property string|null $gstin
 * @property string|null $pan
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $website
 * @property int $financial_year_start_month
 * @property string $timezone
 * @property string $currency_code
 * @property int $version
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'legal_name',
    'trade_name',
    'address',
    'city',
    'state_code',
    'pincode',
    'gstin',
    'pan',
    'phone',
    'email',
    'website',
    'financial_year_start_month',
    'timezone',
    'currency_code',
    'version',
    'created_by',
    'updated_by',
])]
final class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory;

    protected $attributes = [
        'financial_year_start_month' => 4,
        'timezone' => 'Asia/Kolkata',
        'currency_code' => 'INR',
        'version' => 1,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'financial_year_start_month' => 'integer',
            'version' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    protected static function newFactory(): CompanyFactory
    {
        return CompanyFactory::new();
    }
}
