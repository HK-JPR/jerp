<?php

declare(strict_types=1);

namespace App\Modules\Masters\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class ListMastersRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->is_active;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:200'],
            'sort' => ['sometimes', 'string', 'max:50'],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'filter' => ['sometimes', 'array'],
            'filter.is_active' => ['sometimes', 'nullable'],
            'filter.metal_id' => ['sometimes', 'nullable', 'integer'],
            'filter.parent_id' => ['sometimes', 'nullable'],
            'filter.category_id' => ['sometimes', 'nullable', 'integer'],
            'filter.stock_type' => ['sometimes', 'nullable', 'string', 'max:24'],
            'filter.huid_exempt' => ['sometimes', 'nullable'],
            'filter.type' => ['sometimes', 'nullable', 'string', 'max:32'],
            'filter.unit' => ['sometimes', 'nullable', 'string', 'max:16'],
            'filter.code' => ['sometimes', 'nullable', 'string', 'max:24'],
            'filter.is_cash' => ['sometimes', 'nullable'],
            'filter.state_code' => ['sometimes', 'nullable', 'string', 'size:2'],
            'filter.purity_id' => ['sometimes', 'nullable', 'integer'],
            'filter.location_id' => ['sometimes', 'nullable', 'string', 'max:24'],
            'filter.date_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'filter.date_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ];
    }
}
