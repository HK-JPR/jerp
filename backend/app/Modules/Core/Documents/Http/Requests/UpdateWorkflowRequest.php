<?php

declare(strict_types=1);

namespace App\Modules\Core\Documents\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateWorkflowRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->is_active && $user->can('core.setting.edit');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'definition' => ['required', 'array'],
            'lock_version' => ['required', 'integer', 'min:1'],
        ];
    }
}
