<?php

declare(strict_types=1);

namespace App\Modules\Core\Audit\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ListAuditLogsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
            'search' => ['nullable', 'string', 'max:150'],
            'sort' => ['nullable', 'string', 'max:60'],
            'filter' => ['nullable', 'array'],
            'filter.action' => ['nullable', 'string', 'max:100'],
            'filter.entity' => ['nullable', 'string', 'max:100'],
            'filter.entity_id' => ['nullable', 'string', 'max:64'],
            'filter.user_id' => ['nullable', 'integer', 'min:1'],
            'filter.date_from' => ['nullable', 'date'],
            'filter.date_to' => ['nullable', 'date'],
        ];
    }
}
