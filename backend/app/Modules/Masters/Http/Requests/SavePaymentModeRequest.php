<?php

declare(strict_types=1);

namespace App\Modules\Masters\Http\Requests;

use App\Models\User;
use App\Modules\Masters\Models\PaymentMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SavePaymentModeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $permission = $this->isMethod('PUT') ? 'masters.payment_mode.edit' : 'masters.payment_mode.create';

        return $user instanceof User && $user->is_active && $user->can($permission);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $mode = $this->route('paymentMode');
        $ignoreId = $mode instanceof PaymentMode ? $mode->id : null;

        return [
            'code' => ['required', 'string', 'max:24', Rule::unique('payment_modes', 'code')->ignore($ignoreId)],
            'name' => ['required', 'string', 'max:60', Rule::unique('payment_modes', 'name')->ignore($ignoreId)],
            'ledger_account_id' => ['nullable', 'integer', 'min:1'],
            'is_cash' => ['sometimes', 'boolean'],
            'requires_reference' => ['sometimes', 'boolean'],
            'version' => $this->isMethod('PUT') ? ['required', 'integer', 'min:1'] : ['sometimes'],
        ];
    }
}
