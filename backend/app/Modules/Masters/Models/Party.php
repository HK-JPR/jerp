<?php

declare(strict_types=1);

namespace App\Modules\Masters\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Shared company-wide party record (customer, supplier, and/or karigar).
 * Transactions against parties are location/department scoped; party master rows are shared.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string|null $mobile
 * @property string|null $email
 * @property list<string> $types
 * @property string|null $state_code
 * @property string|null $gstin
 * @property string|null $pan_encrypted
 * @property string|null $pan_masked
 * @property string|null $address
 * @property string|null $credit_limit_money
 * @property string|null $credit_limit_fine
 * @property bool $is_active
 * @property int $version
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Party extends Model
{
    /**
     * @var list<string>
     */
    public const TYPES = ['customer', 'supplier', 'karigar'];

    protected $table = 'parties';

    protected $fillable = [
        'code',
        'name',
        'mobile',
        'email',
        'types',
        'state_code',
        'gstin',
        'pan_encrypted',
        'pan_masked',
        'address',
        'credit_limit_money',
        'credit_limit_fine',
        'is_active',
        'version',
        'created_by',
        'updated_by',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'pan_encrypted',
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
            'types' => 'array',
            'pan_encrypted' => 'encrypted',
            'credit_limit_money' => 'decimal:2',
            'credit_limit_fine' => 'decimal:3',
            'is_active' => 'boolean',
            'version' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public static function maskPan(string $pan): string
    {
        $normalized = strtoupper(trim($pan));

        return '******'.substr($normalized, -4);
    }
}
