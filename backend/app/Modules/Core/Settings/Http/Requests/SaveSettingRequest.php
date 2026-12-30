<?php

declare(strict_types=1);

namespace App\Modules\Core\Settings\Http\Requests;

use App\Models\User;
use App\Modules\Core\Settings\Support\SettingRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveSettingRequest extends FormRequest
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
            'key' => ['required', 'string', Rule::in(SettingRegistry::keys())],
            'value' => ['present'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
        ];
    }
}
