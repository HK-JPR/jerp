<?php

declare(strict_types=1);

namespace App\Modules\Masters\Http\Resources;

use App\Modules\Masters\Models\Party;
use App\Support\India\GstStateCodes;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Party
 */
final class PartyResource extends JsonResource
{
    /**
     * Never emit `pan_encrypted` or raw `pan`; only `pan_masked` and `has_pan`.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $hasPan = $this->pan_encrypted !== null && $this->pan_encrypted !== '';

        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'mobile' => $this->mobile,
            'email' => $this->email,
            'types' => $this->types,
            'state_code' => $this->state_code,
            'state_name' => GstStateCodes::label($this->state_code),
            'gstin' => $this->gstin,
            'pan_masked' => $this->pan_masked,
            'has_pan' => $hasPan,
            'address' => $this->address,
            'credit_limit_money' => $this->credit_limit_money,
            'credit_limit_fine' => $this->credit_limit_fine,
            'is_active' => $this->is_active,
            'version' => $this->version,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
