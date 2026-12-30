<?php

declare(strict_types=1);

namespace App\Modules\Masters\Http\Requests;

use App\Models\User;
use App\Modules\Masters\Models\TaxCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveTaxCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $permission = $this->isMethod('PUT') ? 'masters.tax.edit' : 'masters.tax.create';

        return $user instanceof User && $user->is_active && $user->can($permission);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $taxCode = $this->route('taxCode');
        $ignoreId = $taxCode instanceof TaxCode ? $taxCode->id : null;
        $effectiveFrom = $this->input('effective_from');

        return [
            'code' => [
                'required',
                'string',
                'max:24',
                Rule::unique('tax_codes', 'code')
                    ->where(static fn ($q) => $q->where('effective_from', $effectiveFrom))
                    ->ignore($ignoreId),
            ],
            'name' => ['required', 'string', 'max:80'],
            'rate' => ['required', 'string', 'regex:/^\d+(?:\.\d{1,3})?$/'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'version' => $this->isMethod('PUT') ? ['required', 'integer', 'min:1'] : ['sometimes'],
        ];
    }
}
