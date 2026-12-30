<?php

declare(strict_types=1);

namespace App\Modules\Masters\Http\Requests;

use App\Models\User;
use App\Modules\Masters\Models\ChargeChart;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveChargeChartRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $permission = $this->isMethod('PUT') ? 'masters.item.edit' : 'masters.item.create';

        return $user instanceof User && $user->is_active && $user->can($permission);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $chart = $this->route('chargeChart');
        $ignoreId = $chart instanceof ChargeChart ? $chart->id : null;

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('charge_charts', 'name')->ignore($ignoreId)],
            'party_id' => ['nullable', 'integer', 'min:1'],
            'rules' => ['required', 'array'],
            'version' => $this->isMethod('PUT') ? ['required', 'integer', 'min:1'] : ['sometimes'],
        ];
    }
}
