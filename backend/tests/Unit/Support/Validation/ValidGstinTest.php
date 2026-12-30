<?php

declare(strict_types=1);

use App\Support\Validation\ValidGstin;

function validateGstinWith(mixed $value, ?string $stateCode = null, ?string $pan = null): ?string
{
    $error = null;
    $rule = new ValidGstin($stateCode, $pan);
    $rule->validate('gstin', $value, static function (string $message) use (&$error): void {
        $error = $message;
    });

    return $error;
}

it('accepts a valid GSTIN matching state code and PAN', function (): void {
    expect(validateGstinWith('27AAACA1234A1Z5', '27', 'AAACA1234A'))->toBeNull()
        ->and(validateGstinWith('27aaaca1234a1z5', '27', 'aaaca1234a'))->toBeNull();
});

it('rejects malformed or non-string GSTIN values', function (mixed $badValue): void {
    expect(validateGstinWith($badValue))->toBe('The :attribute must be a valid 15-character GSTIN.');
})->with([
    'non-string' => [123456789012345],
    'too-short' => ['27AAACA1234A1Z'],
    'missing-z' => ['27AAACA1234A1A5'],
    'alpha-state' => ['MHAAACA1234A1Z5'],
]);

it('rejects a GSTIN whose state code prefix does not match expected state', function (): void {
    expect(validateGstinWith('08AAACA1234A1Z5', '27'))
        ->toBe('The :attribute state code prefix must match the selected state.');
});

it('rejects a GSTIN whose embedded PAN does not match expected PAN', function (): void {
    expect(validateGstinWith('27AAACA1234A1Z5', '27', 'BBBBB9999B'))
        ->toBe('The :attribute must contain the same PAN as the PAN field.');
});
