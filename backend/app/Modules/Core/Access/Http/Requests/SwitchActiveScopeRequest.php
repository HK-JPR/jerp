<?php

declare(strict_types=1);

namespace App\Modules\Core\Access\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class SwitchActiveScopeRequest extends FormRequest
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
            'location_id' => ['nullable', 'integer', 'required_with:department_id', 'min:1'],
            'department_id' => ['nullable', 'integer', 'required_with:location_id', 'min:1'],
        ];
    }
}
