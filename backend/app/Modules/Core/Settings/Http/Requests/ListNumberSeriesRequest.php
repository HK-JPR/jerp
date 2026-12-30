<?php

declare(strict_types=1);

namespace App\Modules\Core\Settings\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ListNumberSeriesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:50'],
            'sort' => ['nullable', 'string', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
            'filter' => ['nullable', 'array'],
            'filter.doc_type' => ['nullable', 'string', 'max:50'],
            'filter.location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'filter.fin_year' => ['nullable', 'string', 'max:7'],
        ];
    }
}
