<?php

declare(strict_types=1);

namespace App\Modules\Core\Documents\Http\Requests;

use App\Models\User;
use App\Modules\Core\Documents\Support\WorkflowDocTypeRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListApprovalsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->is_active && $user->can('core.approval.view');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:200'],
            'sort' => ['sometimes', 'string', 'max:50'],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'filter' => ['sometimes', 'array'],
            'filter.status' => ['sometimes', 'nullable', 'string', Rule::in(['pending', 'approved', 'rejected', 'cancelled', 'all'])],
            'filter.doc_type' => ['sometimes', 'nullable', 'string', Rule::in(WorkflowDocTypeRegistry::keys())],
            'filter.required_role' => ['sometimes', 'nullable', 'string', 'max:100'],
            'filter.mine_only' => ['sometimes', 'nullable'],
            'filter.date_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'filter.date_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ];
    }
}
