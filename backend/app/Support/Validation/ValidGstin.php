<?php

declare(strict_types=1);

namespace App\Support\Validation;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class ValidGstin implements ValidationRule
{
    private const PATTERN = '/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/';

    public function __construct(
        private readonly ?string $expectedStateCode = null,
        private readonly ?string $expectedPan = null,
    ) {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('The :attribute must be a valid 15-character GSTIN.');

            return;
        }

        $normalized = strtoupper(trim($value));

        if (preg_match(self::PATTERN, $normalized) !== 1) {
            $fail('The :attribute must be a valid 15-character GSTIN.');

            return;
        }

        if ($this->expectedStateCode !== null && $this->expectedStateCode !== '') {
            $normalizedState = trim($this->expectedStateCode);
            if (substr($normalized, 0, 2) !== $normalizedState) {
                $fail('The :attribute state code prefix must match the selected state.');

                return;
            }
        }

        if ($this->expectedPan !== null && $this->expectedPan !== '') {
            $normalizedPan = strtoupper(trim($this->expectedPan));
            if (substr($normalized, 2, 10) !== $normalizedPan) {
                $fail('The :attribute must contain the same PAN as the PAN field.');
            }
        }
    }
}
