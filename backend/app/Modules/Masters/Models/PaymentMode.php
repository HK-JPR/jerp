<?php

declare(strict_types=1);

namespace App\Modules\Masters\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property int|null $ledger_account_id
 * @property bool $is_cash
 * @property bool $requires_reference
 * @property bool $is_active
 * @property int $version
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PaymentMode extends Model
{
    protected $table = 'payment_modes';

    protected $fillable = [
        'code',
        'name',
        'ledger_account_id',
        'is_cash',
        'requires_reference',
        'is_active',
        'version',
        'created_by',
        'updated_by',
    ];

    protected $attributes = [
        'is_cash' => false,
        'requires_reference' => false,
        'is_active' => true,
        'version' => 1,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ledger_account_id' => 'integer',
            'is_cash' => 'boolean',
            'requires_reference' => 'boolean',
            'is_active' => 'boolean',
            'version' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }
}
