<?php

declare(strict_types=1);

namespace App\Modules\Core\Organization\Http\Requests;

use App\Modules\Core\Organization\Models\Location;
use App\Support\India\GstStateCodes;
use App\Support\Validation\ValidGstin;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateLocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if ($this->has('code') && is_string($this->input('code'))) {
            $updates['code'] = strtoupper(trim($this->input('code')));
        }

        if ($this->has('gstin') && is_string($this->input('gstin'))) {
            $trimmed = strtoupper(trim($this->input('gstin')));
            $updates['gstin'] = $trimmed === '' ? null : $trimmed;
        }

        if ($this->has('state_code') && is_string($this->input('state_code'))) {
            $updates['state_code'] = trim($this->input('state_code'));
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
        $location = $this->route('location');
        $locationId = $location instanceof Location ? $location->id : null;
        $stateCode = $this->input('state_code');

        return [
            'code' => [
                'required',
                'string',
                'max:20',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('locations', 'code')->ignore($locationId),
            ],
            'name' => ['required', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:100'],
            'state_code' => ['required', 'string', 'size:2', Rule::in(GstStateCodes::codes())],
            'pincode' => ['nullable', 'string', 'max:10', 'regex:/^[0-9]{6}$/'],
            'gstin' => [
                'nullable',
                'string',
                'size:15',
                new ValidGstin(is_string($stateCode) ? $stateCode : null),
            ],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'string', 'email', 'max:150'],
            'version' => ['required', 'integer', 'min:1'],
        ];
    }
}
