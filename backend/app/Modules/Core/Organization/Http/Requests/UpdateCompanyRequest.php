<?php

declare(strict_types=1);

namespace App\Modules\Core\Organization\Http\Requests;

use App\Modules\Core\Organization\Support\GstStateCodes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class UpdateCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('settings.company.edit') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['legal_name', 'trade_name', 'second_language_name', 'address', 'city', 'pincode', 'phone', 'email', 'website'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $value = trim($this->input($field));
                $normalized[$field] = $value === '' ? null : $value;
            }
        }

        if ($this->has('legal_name') && is_string($this->input('legal_name'))) {
            $normalized['legal_name'] = trim($this->input('legal_name'));
        }

        if ($this->has('state_code') && is_string($this->input('state_code'))) {
            $normalized['state_code'] = trim($this->input('state_code'));
        }

        if ($this->has('gstin') && is_string($this->input('gstin'))) {
            $gstin = strtoupper(trim($this->input('gstin')));
            $normalized['gstin'] = $gstin === '' ? null : $gstin;
        }

        if ($this->has('pan') && is_string($this->input('pan'))) {
            $pan = strtoupper(trim($this->input('pan')));
            $normalized['pan'] = $pan === '' ? null : $pan;
        }

        if ($normalized !== []) {
            $this->merge($normalized);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'legal_name' => ['required', 'string', 'max:150'],
            'trade_name' => ['nullable', 'string', 'max:150'],
            'second_language_name' => ['nullable', 'string', 'max:150'],
            'state_code' => ['required', 'string', 'size:2', Rule::in(GstStateCodes::codes())],
            'gstin' => [
                'nullable',
                'string',
                'size:15',
                'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/',
            ],
            'pan' => [
                'nullable',
                'string',
                'size:10',
                'regex:/^[A-Z]{5}[0-9]{4}[A-Z]{1}$/',
            ],
            'clear_pan' => ['sometimes', 'boolean'],
            'address' => ['nullable', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:100'],
            'pincode' => ['nullable', 'string', 'regex:/^[1-9][0-9]{5}$/'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:150'],
            'website' => ['nullable', 'url', 'max:200'],
            'fin_year_start_month' => ['required', 'integer', 'between:1,12'],
            'version' => ['required', 'integer', 'min:1'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->has('gstin') || $validator->errors()->has('state_code')) {
                return;
            }

            $gstin = $this->input('gstin');
            $stateCode = $this->input('state_code');

            if (is_string($gstin) && $gstin !== '' && is_string($stateCode) && ! GstStateCodes::gstinMatchesState($gstin, $stateCode)) {
                $validator->errors()->add('gstin', 'GSTIN state prefix must match the selected state code.');
            }
        });
    }
}
