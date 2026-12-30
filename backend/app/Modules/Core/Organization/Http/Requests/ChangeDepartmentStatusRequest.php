<?php

declare(strict_types=1);

namespace App\Modules\Core\Organization\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ChangeDepartmentStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:1'],
        ];
    }
}
