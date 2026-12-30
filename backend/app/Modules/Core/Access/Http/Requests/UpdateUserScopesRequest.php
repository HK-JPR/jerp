<?php

declare(strict_types=1);

namespace App\Modules\Core\Access\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateUserScopesRequest extends FormRequest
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
            'version' => ['required', 'integer', 'min:1'],
            'scopes' => ['present', 'array'],
            'scopes.*' => ['required', 'array'],
            'scopes.*.location_id' => ['required', 'integer', 'exists:locations,id'],
            'scopes.*.department_id' => ['required', 'integer', 'exists:departments,id'],
        ];
    }
}
