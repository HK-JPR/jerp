<?php

declare(strict_types=1);

namespace App\Modules\Masters\Http\Resources;

use App\Modules\Masters\Models\Item;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Item
 */
final class ItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'category_id' => $this->category_id,
            'category_name' => $this->whenLoaded('category', fn (): string => $this->category->name),
            'code' => $this->code,
            'name' => $this->name,
            'unit' => $this->unit,
            'stock_type' => $this->stock_type,
            'default_making_chart_id' => $this->default_making_chart_id,
            'default_making_chart_name' => $this->whenLoaded('defaultMakingChart', fn (): ?string => $this->defaultMakingChart?->name),
            'huid_exempt' => $this->huid_exempt,
            'is_active' => $this->is_active,
            'version' => $this->version,
            'updated_at' => $this->updated_at?->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }
}
