<?php

declare(strict_types=1);

namespace App\Modules\Core\Documents\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $document_id
 * @property int|null $tag_id
 * @property int $item_id
 * @property int $purity_id
 * @property int $pcs
 * @property string $gross_wt
 * @property string $stone_wt
 * @property string $net_wt
 * @property string $fine_wt
 * @property string $rate
 * @property string $wastage_percent
 * @property string|null $making_type
 * @property string $making_value
 * @property string $making_amount
 * @property string $metal_amount
 * @property string $stone_amount
 * @property string $other_amount
 * @property string $discount
 * @property string $taxable
 * @property string $tax_rate
 * @property string $cgst
 * @property string $sgst
 * @property string $igst
 * @property string $line_total
 * @property string|null $huid
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Document $document
 */
class DocumentLine extends Model
{
    protected $table = 'document_lines';

    protected $fillable = [
        'document_id',
        'tag_id',
        'item_id',
        'purity_id',
        'pcs',
        'gross_wt',
        'stone_wt',
        'net_wt',
        'fine_wt',
        'rate',
        'wastage_percent',
        'making_type',
        'making_value',
        'making_amount',
        'metal_amount',
        'stone_amount',
        'other_amount',
        'discount',
        'taxable',
        'tax_rate',
        'cgst',
        'sgst',
        'igst',
        'line_total',
        'huid',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'document_id' => 'integer',
            'tag_id' => 'integer',
            'item_id' => 'integer',
            'purity_id' => 'integer',
            'pcs' => 'integer',
            'gross_wt' => 'decimal:3',
            'stone_wt' => 'decimal:3',
            'net_wt' => 'decimal:3',
            'fine_wt' => 'decimal:3',
            'rate' => 'decimal:2',
            'wastage_percent' => 'decimal:3',
            'making_value' => 'decimal:2',
            'making_amount' => 'decimal:2',
            'metal_amount' => 'decimal:2',
            'stone_amount' => 'decimal:2',
            'other_amount' => 'decimal:2',
            'discount' => 'decimal:2',
            'taxable' => 'decimal:2',
            'tax_rate' => 'decimal:3',
            'cgst' => 'decimal:2',
            'sgst' => 'decimal:2',
            'igst' => 'decimal:2',
            'line_total' => 'decimal:2',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
