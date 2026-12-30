<?php

declare(strict_types=1);

namespace App\Modules\Masters\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class StoreMetalRateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->is_active && $user->can('masters.rate.create');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'metal_id' => ['required', 'integer', 'exists:metals,id'],
            'purity_id' => ['required', 'integer', 'exists:purities,id'],
            'location_id' => ['sometimes', 'nullable', 'integer', 'exists:locations,id'],
            'sale_rate' => ['required', 'string', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'buy_rate' => ['required', 'string', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'effective_at' => ['sometimes', 'nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sale_rate.string' => 'Sale rate must be provided as a decimal string.',
            'sale_rate.regex' => 'Sale rate must be a positive amount with up to 2 decimal places.',
            'buy_rate.string' => 'Buy rate must be provided as a decimal string.',
            'buy_rate.regex' => 'Buy rate must be a positive amount with up to 2 decimal places.',
        ];
    }
}
