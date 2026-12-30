<?php

declare(strict_types=1);

namespace App\Modules\Masters\Http\Requests;

use App\Models\User;
use App\Modules\Masters\Models\Metal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveMetalRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $permission = $this->isMethod('PUT') ? 'masters.metal.edit' : 'masters.metal.create';

        return $user instanceof User && $user->is_active && $user->can($permission);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $metal = $this->route('metal');
        $ignoreId = $metal instanceof Metal ? $metal->id : null;

        return [
            'code' => ['required', 'string', 'max:20', Rule::unique('metals', 'code')->ignore($ignoreId)],
            'name' => ['required', 'string', 'max:60', Rule::unique('metals', 'name')->ignore($ignoreId)],
            'version' => $this->isMethod('PUT') ? ['required', 'integer', 'min:1'] : ['sometimes'],
        ];
    }
}
