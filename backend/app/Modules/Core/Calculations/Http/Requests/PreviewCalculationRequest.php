<?php

declare(strict_types=1);

namespace App\Modules\Core\Calculations\Http\Requests;

use App\Models\User;
use App\Modules\Core\Calculations\Services\CalculationPreviewService;
use App\Modules\Core\Calculations\Services\JewelleryCalculationEngine;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PreviewCalculationRequest extends FormRequest
{
    /**
     * @var array<string, list<string>>
     */
    private const MODE_PERMISSIONS = [
        CalculationPreviewService::MODE_RETAIL => [
            'sales.invoice.create',
            'sales.invoice.view',
            'sales.estimate.create',
            'sales.estimate.view',
            'sales.return.create',
            'sales.return.view',
            'masters.rate.view',
        ],
        CalculationPreviewService::MODE_WHOLESALE => [
            'wholesale.invoice.create',
            'wholesale.invoice.view',
            'wholesale.order.create',
            'wholesale.order.view',
        ],
        CalculationPreviewService::MODE_RATE_CUT => [
            'wholesale.invoice.create',
            'wholesale.invoice.view',
            'wholesale.order.create',
            'wholesale.order.view',
        ],
        CalculationPreviewService::MODE_KARIGAR_RECONCILIATION => [
            'manufacturing.job.create',
            'manufacturing.job.view',
        ],
    ];

    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user instanceof User || ! $user->is_active) {
            return false;
        }

        $mode = $this->input('mode', CalculationPreviewService::MODE_RETAIL);
        if (! is_string($mode) || ! isset(self::MODE_PERMISSIONS[$mode])) {
            return $user->can('sales.invoice.view')
                || $user->can('sales.invoice.create')
                || $user->can('wholesale.invoice.view')
                || $user->can('manufacturing.job.view');
        }

        foreach (self::MODE_PERMISSIONS[$mode] as $permission) {
            if ($user->can($permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $decimal3 = ['string', 'regex:/^\d+(?:\.\d{1,3})?$/'];
        $decimal2 = ['string', 'regex:/^\d+(?:\.\d{1,2})?$/'];
        $signedDecimal3 = ['string', 'regex:/^-?\d+(?:\.\d{1,3})?$/'];

        $mode = (string) $this->input('mode', CalculationPreviewService::MODE_RETAIL);

        $base = [
            'mode' => ['sometimes', 'string', Rule::in([
                CalculationPreviewService::MODE_RETAIL,
                CalculationPreviewService::MODE_WHOLESALE,
                CalculationPreviewService::MODE_RATE_CUT,
                CalculationPreviewService::MODE_KARIGAR_RECONCILIATION,
            ])],
            'as_of' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'location_id' => ['sometimes', 'nullable', 'integer', 'exists:locations,id'],
            'party_id' => ['sometimes', 'nullable', 'integer', 'exists:parties,id'],
            'place_of_supply_state_code' => ['sometimes', 'nullable', 'string', 'size:2'],
            'is_inter_state' => ['sometimes', 'nullable', 'boolean'],
        ];

        return match ($mode) {
            CalculationPreviewService::MODE_WHOLESALE => [
                ...$base,
                'lines' => ['required', 'array', 'min:1'],
                'lines.*.item_id' => ['sometimes', 'nullable', 'integer', 'exists:items,id'],
                'lines.*.purity_id' => ['sometimes', 'nullable', 'integer', 'exists:purities,id'],
                'lines.*.net_wt' => ['required', ...$decimal3],
                'lines.*.purity_percent' => ['sometimes', 'nullable', ...$decimal3],
                'lines.*.wastage_percent' => ['sometimes', 'nullable', ...$decimal3],
                'lines.*.labour_rate' => ['sometimes', 'nullable', ...$decimal2],
                'lines.*.tax_rate' => ['sometimes', 'nullable', ...$decimal3],
            ],
            CalculationPreviewService::MODE_RATE_CUT => [
                ...$base,
                'rate_cut' => ['required', 'array'],
                'rate_cut.purity_id' => ['sometimes', 'nullable', 'integer', 'exists:purities,id'],
                'rate_cut.fine_wt' => ['required', ...$decimal3],
                'rate_cut.rate' => ['sometimes', 'nullable', ...$decimal2],
                'rate_cut.opening_metal_balance' => ['sometimes', 'nullable', ...$signedDecimal3],
            ],
            CalculationPreviewService::MODE_KARIGAR_RECONCILIATION => [
                ...$base,
                'reconciliation' => ['required', 'array'],
                'reconciliation.item_id' => ['sometimes', 'nullable', 'integer', 'exists:items,id'],
                'reconciliation.allowed_loss_percent' => ['sometimes', 'nullable', ...$decimal3],
                'reconciliation.issued' => ['required', 'array'],
                'reconciliation.issued.fine_wt' => ['sometimes', 'nullable', ...$decimal3],
                'reconciliation.issued.net_wt' => ['sometimes', 'nullable', ...$decimal3],
                'reconciliation.issued.purity_percent' => ['sometimes', 'nullable', ...$decimal3],
                'reconciliation.finished' => ['required', 'array'],
                'reconciliation.finished.fine_wt' => ['sometimes', 'nullable', ...$decimal3],
                'reconciliation.finished.net_wt' => ['sometimes', 'nullable', ...$decimal3],
                'reconciliation.finished.purity_percent' => ['sometimes', 'nullable', ...$decimal3],
                'reconciliation.returned' => ['sometimes', 'array'],
                'reconciliation.returned.fine_wt' => ['sometimes', 'nullable', ...$decimal3],
                'reconciliation.returned.net_wt' => ['sometimes', 'nullable', ...$decimal3],
                'reconciliation.returned.purity_percent' => ['sometimes', 'nullable', ...$decimal3],
                'reconciliation.scrap' => ['sometimes', 'nullable', 'array'],
                'reconciliation.scrap.fine_wt' => ['sometimes', 'nullable', ...$decimal3],
                'reconciliation.scrap.net_wt' => ['sometimes', 'nullable', ...$decimal3],
                'reconciliation.scrap.purity_percent' => ['sometimes', 'nullable', ...$decimal3],
            ],
            default => [
                ...$base,
                'lines' => ['required', 'array', 'min:1'],
                'lines.*.item_id' => ['sometimes', 'nullable', 'integer', 'exists:items,id'],
                'lines.*.purity_id' => ['sometimes', 'nullable', 'integer', 'exists:purities,id'],
                'lines.*.charge_chart_id' => ['sometimes', 'nullable', 'integer', 'exists:charge_charts,id'],
                'lines.*.tax_code_id' => ['sometimes', 'nullable', 'integer', 'exists:tax_codes,id'],
                'lines.*.tax_code' => ['sometimes', 'nullable', 'string', 'max:32'],
                'lines.*.hsn_code' => ['sometimes', 'nullable', 'string', 'max:16'],
                'lines.*.pcs' => ['sometimes', 'integer', 'min:1'],
                'lines.*.gross_wt' => ['required', ...$decimal3],
                'lines.*.stone_carats' => ['sometimes', 'nullable', ...$decimal3],
                'lines.*.stone_wt' => ['sometimes', 'nullable', ...$decimal3],
                'lines.*.other_wt' => ['sometimes', 'nullable', ...$decimal3],
                'lines.*.purity_percent' => ['sometimes', 'nullable', ...$decimal3],
                'lines.*.rate' => ['sometimes', 'nullable', ...$decimal2],
                'lines.*.wastage_percent' => ['sometimes', 'nullable', ...$decimal3],
                'lines.*.making_type' => ['sometimes', 'nullable', 'string', Rule::in(JewelleryCalculationEngine::MAKING_TYPES)],
                'lines.*.making_value' => ['sometimes', 'nullable', ...$decimal2],
                'lines.*.stones' => ['sometimes', 'array'],
                'lines.*.stones.*.stone_id' => ['sometimes', 'nullable', 'integer', 'exists:stones,id'],
                'lines.*.stones.*.unit' => ['sometimes', 'nullable', 'string', Rule::in(['carat', 'gram', 'piece'])],
                'lines.*.stones.*.carats' => ['sometimes', 'nullable', ...$decimal3],
                'lines.*.stones.*.weight_grams' => ['sometimes', 'nullable', ...$decimal3],
                'lines.*.stones.*.qty' => ['sometimes', 'integer', 'min:1'],
                'lines.*.stones.*.rate' => ['sometimes', 'nullable', ...$decimal2],
                'lines.*.stones.*.amount' => ['sometimes', 'nullable', ...$decimal2],
                'lines.*.stone_amount' => ['sometimes', 'nullable', ...$decimal2],
                'lines.*.stone_rate' => ['sometimes', 'nullable', ...$decimal2],
                'lines.*.other_amount' => ['sometimes', 'nullable', ...$decimal2],
                'lines.*.discount' => ['sometimes', 'nullable', ...$decimal2],
                'lines.*.tax_rate' => ['sometimes', 'nullable', ...$decimal3],
                'old_gold_lines' => ['sometimes', 'array'],
                'old_gold_lines.*.purity_id' => ['sometimes', 'nullable', 'integer', 'exists:purities,id'],
                'old_gold_lines.*.net_wt' => ['required', ...$decimal3],
                'old_gold_lines.*.tested_purity' => ['sometimes', 'nullable', ...$decimal3],
                'old_gold_lines.*.buy_rate' => ['sometimes', 'nullable', ...$decimal2],
            ],
        };
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            '*.string' => 'Decimal values must be sent as strings (no floats).',
            'lines.*.gross_wt.string' => 'Gross weight must be provided as a decimal string.',
            'lines.*.rate.string' => 'Rate must be provided as a decimal string.',
            'lines.*.discount.string' => 'Discount must be provided as a decimal string.',
            'old_gold_lines.*.buy_rate.string' => 'Buy rate must be provided as a decimal string.',
        ];
    }
}
