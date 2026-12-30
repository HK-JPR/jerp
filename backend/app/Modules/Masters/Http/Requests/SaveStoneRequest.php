<?php

declare(strict_types=1);

namespace App\Modules\Masters\Http\Requests;

use App\Models\User;
use App\Modules\Masters\Models\Stone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveStoneRequest extends FormRequest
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
        $stone = $this->route('stone');
        $ignoreId = $stone instanceof Stone ? $stone->id : null;

        return [
            'name' => ['required', 'string', 'max:80', Rule::unique('stones', 'name')->ignore($ignoreId)],
            'type' => ['required', 'string', Rule::in(Stone::TYPES)],
            'unit' => ['required', 'string', Rule::in(Stone::UNITS)],
            'rate' => ['required', 'string', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'version' => $this->isMethod('PUT') ? ['required', 'integer', 'min:1'] : ['sometimes'],
        ];
    }
}
