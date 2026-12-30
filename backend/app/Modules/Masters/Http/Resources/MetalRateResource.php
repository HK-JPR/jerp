<?php

declare(strict_types=1);

namespace App\Modules\Masters\Http\Resources;

use App\Modules\Masters\Models\MetalRate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MetalRate
 */
final class MetalRateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'metal_id' => $this->metal_id,
            'metal_code' => $this->whenLoaded('metal', fn (): ?string => $this->metal?->code),
            'metal_name' => $this->whenLoaded('metal', fn (): ?string => $this->metal?->name),
            'purity_id' => $this->purity_id,
            'purity_name' => $this->whenLoaded('purity', fn (): ?string => $this->purity?->name),
            'purity_percent' => $this->whenLoaded('purity', fn (): ?string => $this->purity?->percent),
            'location_id' => $this->location_id,
            'location_name' => $this->whenLoaded('location', fn (): ?string => $this->location?->name),
            'sale_rate' => $this->sale_rate,
            'buy_rate' => $this->buy_rate,
            'effective_at' => $this->effective_at->toIso8601String(),
            'user_id' => $this->user_id,
            'user_name' => $this->whenLoaded('user', fn (): ?string => $this->user?->name),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
