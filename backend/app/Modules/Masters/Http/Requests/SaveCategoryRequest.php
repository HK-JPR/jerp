<?php

declare(strict_types=1);

namespace App\Modules\Masters\Http\Requests;

use App\Models\User;
use App\Modules\Masters\Models\Category;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveCategoryRequest extends FormRequest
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
        $category = $this->route('category');
        $ignoreId = $category instanceof Category ? $category->id : null;
        $parentId = $this->input('parent_id');
        $parentKey = $parentId !== null && $parentId !== '' ? (int) $parentId : 0;

        return [
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            'name' => [
                'required',
                'string',
                'max:80',
                Rule::unique('categories', 'name')
                    ->where(static fn ($q) => $q->where('parent_key', $parentKey))
                    ->ignore($ignoreId),
            ],
            'metal_id' => ['nullable', 'integer', 'exists:metals,id'],
            'hsn_code' => ['nullable', 'string', 'max:16'],
            'tax_code_id' => ['nullable', 'integer', 'exists:tax_codes,id'],
            'allowed_loss_percent' => ['sometimes', 'string', 'regex:/^\d+(?:\.\d{1,3})?$/'],
            'version' => $this->isMethod('PUT') ? ['required', 'integer', 'min:1'] : ['sometimes'],
        ];
    }
}
