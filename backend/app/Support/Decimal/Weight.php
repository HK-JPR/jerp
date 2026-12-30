<?php

declare(strict_types=1);

namespace App\Support\Decimal;

/**
 * Immutable weight value object in grams with scale 3 (DECIMAL(12,3)).
 */
final readonly class Weight
{
    public const SCALE = 3;

    public const GRAMS_PER_CARAT = '0.2';

    private function __construct(
        private string $grams,
    ) {
    }

    public static function of(string $grams): self
    {
        return new self(DecimalMath::roundHalfUp($grams, self::SCALE));
    }

    public static function zero(): self
    {
        return new self('0.000');
    }

    public static function fromCarats(string $carats): self
    {
        return new self(DecimalMath::mul($carats, self::GRAMS_PER_CARAT, self::SCALE));
    }

    public function add(self $other): self
    {
        return new self(DecimalMath::add($this->grams, $other->grams, self::SCALE));
    }

    public function sub(self $other): self
    {
        return new self(DecimalMath::sub($this->grams, $other->grams, self::SCALE));
    }

    public function fineFor(PurityValue $purity): self
    {
        return new self(DecimalMath::percentOf($this->grams, $purity->value(), self::SCALE));
    }

    public function wastageFor(string $wastagePercent): self
    {
        return new self(DecimalMath::percentOf($this->grams, $wastagePercent, self::SCALE));
    }

    public function mulRate(Rate $rate): Money
    {
        return Money::of(DecimalMath::mul($this->grams, $rate->value(), Money::SCALE));
    }

    public function cmp(self $other): int
    {
        return DecimalMath::cmp($this->grams, $other->grams, self::SCALE);
    }

    public function isNegative(): bool
    {
        return DecimalMath::cmp($this->grams, '0', self::SCALE) < 0;
    }

    public function isPositive(): bool
    {
        return DecimalMath::cmp($this->grams, '0', self::SCALE) > 0;
    }

    public function value(): string
    {
        return $this->grams;
    }
}
