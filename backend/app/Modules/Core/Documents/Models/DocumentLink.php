<?php

declare(strict_types=1);

namespace App\Modules\Core\Documents\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $from_document_id
 * @property int $to_document_id
 * @property string $relation
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Document $fromDocument
 * @property-read Document $toDocument
 */
class DocumentLink extends Model
{
    protected $table = 'document_links';

    protected $fillable = [
        'from_document_id',
        'to_document_id',
        'relation',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_document_id' => 'integer',
            'to_document_id' => 'integer',
            'created_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function fromDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'from_document_id');
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function toDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'to_document_id');
    }
}
