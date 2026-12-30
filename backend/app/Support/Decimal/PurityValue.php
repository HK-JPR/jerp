<?php

declare(strict_types=1);

namespace App\Support\Decimal;

/**
 * Immutable purity percentage value object with scale 3 (DECIMAL(6,3), range 0.000-100.000).
 */
final readonly class PurityValue
{
    public const SCALE = 3;

    private function __construct(
        private string $percent,
    ) {
    }

    public static function of(string $value, string $field = 'purity_percent'): self
    {
        $validated = DecimalMath::assertDecimalString($value, $field, self::SCALE, '0.000', '100.000');

        return new self(DecimalMath::roundHalfUp($validated, self::SCALE));
    }

    public function addWastage(string $wastagePercent): string
    {
        return DecimalMath::add($this->percent, $wastagePercent, self::SCALE);
    }

    public function value(): string
    {
        return $this->percent;
    }
}
