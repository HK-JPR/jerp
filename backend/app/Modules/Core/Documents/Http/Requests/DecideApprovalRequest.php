<?php

declare(strict_types=1);

namespace App\Modules\Core\Documents\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class DecideApprovalRequest extends FormRequest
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
        $isReject = $this->routeIs('api.v1.approvals.reject');

        return [
            'version' => ['required', 'integer', 'min:1'],
            'note' => $isReject
                ? ['required', 'string', 'max:500']
                : ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}
