<?php

declare(strict_types=1);

namespace App\Modules\Core\Organization\Http\Resources;

use App\Modules\Core\Organization\Models\Company;
use App\Support\India\GstStateCodes;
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
            'address' => $this->address,
            'city' => $this->city,
            'state_code' => $this->state_code,
            'state_name' => GstStateCodes::label($this->state_code),
            'pincode' => $this->pincode,
            'gstin' => $this->gstin,
            'pan' => $this->pan,
            'phone' => $this->phone,
            'email' => $this->email,
            'website' => $this->website,
            'financial_year_start_month' => $this->financial_year_start_month,
            'timezone' => $this->timezone,
            'currency_code' => $this->currency_code,
            'version' => $this->version,
            'created_at' => $this->created_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            'updated_at' => $this->updated_at?->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }
}
