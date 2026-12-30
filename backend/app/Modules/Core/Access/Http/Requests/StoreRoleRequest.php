<?php

declare(strict_types=1);

namespace App\Modules\Core\Access\Http\Requests;

use App\Modules\Core\Access\Support\PermissionRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class StoreRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('roles', 'name')->where('guard_name', PermissionRegistry::GUARD),
            ],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['required', 'string', Rule::in(PermissionRegistry::allPermissionNames())],
            'max_discount_percent' => ['nullable', 'string', 'regex:/^\d{1,3}(\.\d{1,2})?$/'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('max_discount_percent')) {
                    return;
                }

                $raw = $this->input('max_discount_percent');
                if (is_string($raw) && $raw !== '' && bccomp($raw, '100.00', 2) === 1) {
                    $validator->errors()->add(
                        'max_discount_percent',
                        'The maximum discount percent cannot exceed 100.00.',
                    );
                }
            },
        ];
    }
}
