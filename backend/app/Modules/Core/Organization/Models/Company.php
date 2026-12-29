<?php

declare(strict_types=1);

namespace App\Modules\Core\Organization\Models;

use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $legal_name
 * @property string|null $trade_name
 * @property string|null $second_language_name
 * @property string|null $gstin
 * @property string|null $pan_encrypted
 * @property string $state_code
 * @property string|null $address
 * @property string|null $city
 * @property string|null $pincode
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $website
 * @property int $fin_year_start_month
 * @property int $version
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'legal_name',
    'trade_name',
    'second_language_name',
    'gstin',
    'pan_encrypted',
    'state_code',
    'address',
    'city',
    'pincode',
    'phone',
    'email',
    'website',
    'fin_year_start_month',
    'version',
    'created_by',
    'updated_by',
])]
#[Hidden(['pan_encrypted'])]
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory;

    protected static function newFactory(): CompanyFactory
    {
        return CompanyFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pan_encrypted' => 'encrypted',
            'fin_year_start_month' => 'integer',
            'version' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function hasPan(): bool
    {
        return $this->pan_encrypted !== null && $this->pan_encrypted !== '';
    }

    public function maskedPan(): ?string
    {
        return self::maskPan($this->pan_encrypted);
    }

    public static function maskPan(?string $pan): ?string
    {
        if ($pan === null || $pan === '') {
            return null;
        }

        $normalized = strtoupper(trim($pan));
        $length = strlen($normalized);

        if ($length <= 4) {
            return str_repeat('*', $length);
        }

        if ($length <= 6) {
            return substr($normalized, 0, 1).str_repeat('*', $length - 2).substr($normalized, -1);
        }

        return substr($normalized, 0, 5).str_repeat('*', $length - 6).substr($normalized, -1);
    }
}
