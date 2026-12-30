<?php

declare(strict_types=1);

namespace App\Modules\Core\Settings\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateNumberSeriesRequest extends FormRequest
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
            'prefix' => ['required', 'string', 'max:12', 'regex:/^[A-Za-z0-9\/-]+$/'],
            'next_number' => ['required', 'integer', 'min:1', 'max:999999999'],
            'padding' => ['required', 'integer', 'min:1', 'max:9'],
            'version' => ['required', 'integer', 'min:1'],
        ];
    }
}
