<?php

declare(strict_types=1);

namespace App\Modules\Core\Access\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

final class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if ($this->has('email') && is_string($this->input('email'))) {
            $updates['email'] = strtolower(trim($this->input('email')));
        }

        if ($this->has('password') && is_string($this->input('password')) && $this->input('password') === '') {
            $updates['password'] = null;
        }

        if ($updates !== []) {
            $this->merge($updates);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $target = $this->route('user');
        $targetId = $target instanceof User ? $target->id : null;

        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($targetId),
            ],
            'mobile' => ['nullable', 'string', 'max:20'],
            'password' => ['nullable', 'string', Password::defaults()],
            'role_ids' => ['present', 'array'],
            'role_ids.*' => ['required', 'integer', Rule::exists('roles', 'id')],
            'version' => ['required', 'integer', 'min:1'],
        ];
    }
}
