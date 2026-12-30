<?php

declare(strict_types=1);

namespace App\Modules\Core\Settings\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ListSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'as_of' => ['nullable', 'date_format:Y-m-d'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
        ];
    }
}
