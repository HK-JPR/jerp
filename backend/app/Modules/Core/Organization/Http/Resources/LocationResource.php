<?php

declare(strict_types=1);

namespace App\Modules\Core\Organization\Http\Resources;

use App\Modules\Core\Organization\Models\Location;
use App\Support\India\GstStateCodes;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Location
 */
final class LocationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'address' => $this->address,
            'city' => $this->city,
            'state_code' => $this->state_code,
            'state_name' => GstStateCodes::label($this->state_code),
            'pincode' => $this->pincode,
            'gstin' => $this->gstin,
            'phone' => $this->phone,
            'email' => $this->email,
            'is_active' => $this->is_active,
            'version' => $this->version,
            'created_at' => $this->created_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            'updated_at' => $this->updated_at?->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }
}
