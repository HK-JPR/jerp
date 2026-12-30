<?php

declare(strict_types=1);

namespace App\Modules\Masters\Http\Resources;

use App\Modules\Masters\Models\PaymentMode;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PaymentMode
 */
final class PaymentModeResource extends JsonResource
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
            'ledger_account_id' => $this->ledger_account_id,
            'is_cash' => $this->is_cash,
            'requires_reference' => $this->requires_reference,
            'is_active' => $this->is_active,
            'version' => $this->version,
            'updated_at' => $this->updated_at?->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }
}
