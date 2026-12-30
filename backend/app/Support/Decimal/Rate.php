<?php

declare(strict_types=1);

namespace App\Support\Decimal;

/**
 * Immutable rate value object with scale 2 (DECIMAL(12,2), non-negative).
 */
final readonly class Rate
{
    public const SCALE = 2;

    private function __construct(
        private string $rate,
    ) {
    }

    public static function of(string $value, string $field = 'rate'): self
    {
        $validated = DecimalMath::assertDecimalString($value, $field, self::SCALE, '0.00');

        return new self(DecimalMath::roundHalfUp($validated, self::SCALE));
    }

    public function value(): string
    {
        return $this->rate;
    }
}
