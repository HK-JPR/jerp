<?php

declare(strict_types=1);

namespace App\Modules\Core\Documents\Http\Requests;

use App\Models\User;
use App\Modules\Core\Documents\Support\WorkflowDocTypeRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreWorkflowRequest extends FormRequest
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
            'doc_type' => ['required', 'string', Rule::in(WorkflowDocTypeRegistry::keys())],
            'definition' => ['required', 'array'],
        ];
    }
}
