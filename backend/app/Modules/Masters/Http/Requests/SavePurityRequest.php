<?php

declare(strict_types=1);

namespace App\Modules\Masters\Http\Requests;

use App\Models\User;
use App\Modules\Masters\Models\Purity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SavePurityRequest extends FormRequest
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
        $purity = $this->route('purity');
        $ignoreId = $purity instanceof Purity ? $purity->id : null;
        $metalId = $this->input('metal_id');

        return [
            'metal_id' => ['required', 'integer', 'exists:metals,id'],
            'name' => [
                'required',
                'string',
                'max:40',
                Rule::unique('purities', 'name')
                    ->where(static fn ($q) => $q->where('metal_id', $metalId))
                    ->ignore($ignoreId),
            ],
            'percent' => ['required', 'string', 'regex:/^\d+(?:\.\d{1,3})?$/'],
            'version' => $this->isMethod('PUT') ? ['required', 'integer', 'min:1'] : ['sometimes'],
        ];
    }
}
