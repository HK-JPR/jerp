<?php

declare(strict_types=1);

namespace App\Modules\Core\Organization\Http\Requests;

use App\Support\India\GstStateCodes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListLocationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:200'],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'sort' => ['sometimes', 'nullable', 'string', 'max:40'],
            'filter' => ['sometimes', 'array'],
            'filter.is_active' => ['sometimes', 'nullable', 'in:0,1,true,false'],
            'filter.state_code' => ['sometimes', 'nullable', 'string', 'size:2', Rule::in(GstStateCodes::codes())],
        ];
    }
}
