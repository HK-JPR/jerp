<?php

declare(strict_types=1);

namespace App\Modules\Masters\Http\Resources;

use App\Modules\Masters\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Category
 */
final class CategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'parent_id' => $this->parent_id,
            'parent_name' => $this->whenLoaded('parent', fn (): ?string => $this->parent?->name),
            'name' => $this->name,
            'metal_id' => $this->metal_id,
            'metal_name' => $this->whenLoaded('metal', fn (): ?string => $this->metal?->name),
            'hsn_code' => $this->hsn_code,
            'tax_code_id' => $this->tax_code_id,
            'tax_code' => $this->whenLoaded('taxCode', fn (): ?string => $this->taxCode?->code),
            'tax_rate' => $this->whenLoaded('taxCode', fn (): ?string => $this->taxCode?->rate),
            'allowed_loss_percent' => $this->allowed_loss_percent,
            'children_count' => $this->whenCounted('children'),
            'items_count' => $this->whenCounted('items'),
            'is_active' => $this->is_active,
            'version' => $this->version,
            'updated_at' => $this->updated_at?->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }
}
