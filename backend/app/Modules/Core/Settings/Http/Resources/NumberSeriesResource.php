<?php

declare(strict_types=1);

namespace App\Modules\Core\Settings\Http\Resources;

use App\Modules\Core\Settings\Models\NumberSeries;
use App\Modules\Core\Settings\Support\DocTypeRegistry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin NumberSeries
 */
final class NumberSeriesResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'doc_type' => $this->doc_type,
            'doc_type_label' => DocTypeRegistry::label($this->doc_type),
            'is_gst_document' => DocTypeRegistry::isGstDocument($this->doc_type),
            'location_id' => $this->location_id,
            'location_code' => $this->whenLoaded('location', fn (): ?string => $this->location?->code),
            'location_name' => $this->whenLoaded('location', fn (): ?string => $this->location?->name),
            'fin_year' => $this->fin_year,
            'prefix' => $this->prefix,
            'next_number' => $this->next_number,
            'padding' => $this->padding,
            'preview' => $this->formatNumber($this->next_number),
            'max_length' => strlen($this->prefix) + $this->padding,
            'version' => $this->version,
            'created_at' => $this->created_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            'updated_at' => $this->updated_at?->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }
}
