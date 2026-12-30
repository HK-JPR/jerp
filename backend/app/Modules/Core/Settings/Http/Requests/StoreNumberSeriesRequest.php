<?php

declare(strict_types=1);

namespace App\Modules\Core\Settings\Http\Requests;

use App\Models\User;
use App\Modules\Core\Settings\Support\DocTypeRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreNumberSeriesRequest extends FormRequest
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
            'doc_type' => ['required', 'string', Rule::in(DocTypeRegistry::keys())],
            'location_id' => ['required', 'integer', 'exists:locations,id'],
            'fin_year' => ['required', 'string', 'regex:/^\d{4}-\d{2}$/'],
            'prefix' => ['required', 'string', 'max:12', 'regex:/^[A-Za-z0-9\/-]+$/'],
            'next_number' => ['nullable', 'integer', 'min:1', 'max:999999999'],
            'padding' => ['nullable', 'integer', 'min:1', 'max:9'],
        ];
    }
}
