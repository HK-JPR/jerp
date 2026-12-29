<?php

declare(strict_types=1);

namespace App\Modules\Core\Organization\Http\Requests;

use App\Modules\Core\Organization\Models\Company;
use App\Support\India\GstStateCodes;
use App\Support\Validation\ValidGstin;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if ($this->has('gstin') && is_string($this->input('gstin'))) {
            $trimmed = strtoupper(trim($this->input('gstin')));
            $updates['gstin'] = $trimmed === '' ? null : $trimmed;
        }

        if ($this->has('pan') && is_string($this->input('pan'))) {
            $trimmed = strtoupper(trim($this->input('pan')));
            $updates['pan'] = $trimmed === '' ? null : $trimmed;
        }

        if ($this->has('state_code') && is_string($this->input('state_code'))) {
            $trimmed = trim($this->input('state_code'));
            $updates['state_code'] = $trimmed === '' ? null : $trimmed;
        }

        if ($updates !== []) {
            $this->merge($updates);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $exists = Company::query()->exists();
        $stateCode = $this->input('state_code');
        $pan = $this->input('pan');

        return [
            'legal_name' => ['required', 'string', 'max:150'],
            'trade_name' => ['nullable', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:100'],
            'state_code' => ['nullable', 'string', 'size:2', Rule::in(GstStateCodes::codes())],
            'pincode' => ['nullable', 'string', 'max:10', 'regex:/^[0-9]{6}$/'],
            'gstin' => [
                'nullable',
                'string',
                'size:15',
                new ValidGstin(
                    is_string($stateCode) ? $stateCode : null,
                    is_string($pan) ? $pan : null,
                ),
            ],
            'pan' => ['nullable', 'string', 'size:10', 'regex:/^[A-Z]{5}[0-9]{4}[A-Z]$/'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'string', 'email', 'max:150'],
            'website' => ['nullable', 'string', 'url:http,https', 'max:255'],
            'financial_year_start_month' => ['required', 'integer', 'between:1,12'],
            'version' => $exists ? ['required', 'integer', 'min:1'] : ['nullable', 'integer', 'min:1'],
        ];
    }
}
