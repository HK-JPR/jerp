<?php

declare(strict_types=1);

namespace App\Modules\Masters\Http\Requests;

use App\Models\User;
use App\Modules\Masters\Models\Item;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveItemRequest extends FormRequest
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
        $item = $this->route('item');
        $ignoreId = $item instanceof Item ? $item->id : null;
        $categoryId = $this->input('category_id');

        return [
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'code' => ['nullable', 'string', 'max:32', Rule::unique('items', 'code')->ignore($ignoreId)],
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('items', 'name')
                    ->where(static fn ($q) => $q->where('category_id', $categoryId))
                    ->ignore($ignoreId),
            ],
            'unit' => ['required', 'string', Rule::in(Item::UNITS)],
            'stock_type' => ['required', 'string', Rule::in(Item::STOCK_TYPES)],
            'default_making_chart_id' => ['nullable', 'integer', 'exists:charge_charts,id'],
            'huid_exempt' => ['sometimes', 'boolean'],
            'version' => $this->isMethod('PUT') ? ['required', 'integer', 'min:1'] : ['sometimes'],
        ];
    }
}
