<?php

declare(strict_types=1);

namespace App\Modules\Masters\Http\Resources;

use App\Modules\Masters\Models\Purity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Purity
 */
final class PurityResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'metal_id' => $this->metal_id,
            'metal_name' => $this->whenLoaded('metal', fn (): string => $this->metal->name),
            'metal_code' => $this->whenLoaded('metal', fn (): string => $this->metal->code),
            'name' => $this->name,
            'percent' => $this->percent,
            'is_active' => $this->is_active,
            'version' => $this->version,
            'updated_at' => $this->updated_at?->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }
}
