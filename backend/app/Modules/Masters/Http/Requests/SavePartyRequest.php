<?php

declare(strict_types=1);

namespace App\Modules\Masters\Http\Requests;

use App\Models\User;
use App\Modules\Masters\Models\Party;
use App\Support\India\GstStateCodes;
use App\Support\Validation\ValidGstin;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SavePartyRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user instanceof User || ! $user->is_active) {
            return false;
        }

        $isUpdate = $this->route('party') instanceof Party;

        return $isUpdate ? $user->can('masters.party.edit') : $user->can('masters.party.create');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $routeParty = $this->route('party');
        $party = $routeParty instanceof Party ? $routeParty : null;
        $isUpdate = $party !== null;

        $stateCodeInput = $this->input('state_code');
        $expectedState = is_string($stateCodeInput) && trim($stateCodeInput) !== '' ? trim($stateCodeInput) : null;

        $panInput = $this->input('pan');
        $clearPan = filter_var($this->input('clear_pan', false), FILTER_VALIDATE_BOOLEAN);
        $expectedPan = null;
        if (is_string($panInput) && trim($panInput) !== '') {
            $expectedPan = strtoupper(trim($panInput));
        } elseif ($isUpdate && ! $clearPan && is_string($party->pan_encrypted) && $party->pan_encrypted !== '') {
            $expectedPan = strtoupper(trim($party->pan_encrypted));
        }

        $codeRules = [
            $isUpdate ? 'sometimes' : 'nullable',
            'string',
            'max:24',
            'regex:/^[A-Za-z0-9][A-Za-z0-9_-]*$/',
            Rule::unique('parties', 'code')->ignore($party?->id),
        ];

        return [
            'code' => $codeRules,
            'name' => ['required', 'string', 'max:120'],
            'mobile' => ['sometimes', 'nullable', 'string', 'max:20'],
            'email' => ['sometimes', 'nullable', 'email', 'max:120'],
            'types' => ['required', 'array', 'min:1'],
            'types.*' => ['string', Rule::in(Party::TYPES)],
            'state_code' => ['sometimes', 'nullable', 'string', 'size:2', Rule::in(GstStateCodes::codes())],
            'gstin' => ['sometimes', 'nullable', 'string', 'size:15', new ValidGstin($expectedState, $expectedPan)],
            'pan' => ['sometimes', 'nullable', 'string', 'size:10', 'regex:/^[A-Za-z]{5}[0-9]{4}[A-Za-z]$/'],
            'clear_pan' => ['sometimes', 'boolean'],
            'address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'credit_limit_money' => ['sometimes', 'nullable', 'string', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'credit_limit_fine' => ['sometimes', 'nullable', 'string', 'regex:/^\d+(?:\.\d{1,3})?$/'],
            'version' => $isUpdate ? ['required', 'integer', 'min:1'] : ['sometimes', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.regex' => 'Party code may only contain letters, numbers, hyphens, and underscores.',
            'pan.regex' => 'PAN must be a valid 10-character Indian PAN (e.g. ABCDE1234F).',
            'credit_limit_money.string' => 'Money credit limit must be provided as a decimal string.',
            'credit_limit_money.regex' => 'Money credit limit must be a non-negative amount with up to 2 decimal places.',
            'credit_limit_fine.string' => 'Fine weight credit limit must be provided as a decimal string.',
            'credit_limit_fine.regex' => 'Fine weight credit limit must be a non-negative weight with up to 3 decimal places.',
        ];
    }
}
