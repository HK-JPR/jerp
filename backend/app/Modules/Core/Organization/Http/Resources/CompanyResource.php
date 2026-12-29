<?php

declare(strict_types=1);

namespace App\Modules\Core\Organization\Http\Resources;

use App\Modules\Core\Organization\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Company
 */
final class CompanyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'legal_name' => $this->legal_name,
            'trade_name' => $this->trade_name,
            'second_language_name' => $this->second_language_name,
            'gstin' => $this->gstin,
            'pan_masked' => $this->maskedPan(),
            'has_pan' => $this->hasPan(),
            'state_code' => $this->state_code,
            'address' => $this->address,
            'city' => $this->city,
            'pincode' => $this->pincode,
            'phone' => $this->phone,
            'email' => $this->email,
            'website' => $this->website,
            'fin_year_start_month' => $this->fin_year_start_month,
            'version' => $this->version,
            'updated_at' => $this->updated_at?->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }
}
