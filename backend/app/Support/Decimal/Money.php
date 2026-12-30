<?php

declare(strict_types=1);

namespace App\Support\Decimal;

/**
 * Immutable monetary value object with scale 2 (DECIMAL(14,2)).
 */
final readonly class Money
{
    public const SCALE = 2;

    private function __construct(
        private string $amount,
    ) {
    }

    public static function of(string $value): self
    {
        return new self(DecimalMath::roundHalfUp($value, self::SCALE));
    }

    public static function zero(): self
    {
        return new self('0.00');
    }

    public function add(self $other): self
    {
        return new self(DecimalMath::add($this->amount, $other->amount, self::SCALE));
    }

    public function sub(self $other): self
    {
        return new self(DecimalMath::sub($this->amount, $other->amount, self::SCALE));
    }

    public function mulScalar(string $scalar): self
    {
        return new self(DecimalMath::mul($this->amount, $scalar, self::SCALE));
    }

    public function percentOf(string $percent): self
    {
        return new self(DecimalMath::percentOf($this->amount, $percent, self::SCALE));
    }

    /**
     * @return array{rounded: self, round_off: self}
     */
    public function roundNearestRupee(): array
    {
        $result = DecimalMath::roundNearestRupee($this->amount);

        return [
            'rounded' => new self($result['rounded']),
            'round_off' => new self($result['round_off']),
        ];
    }

    public function cmp(self $other): int
    {
        return DecimalMath::cmp($this->amount, $other->amount, self::SCALE);
    }

    public function isNegative(): bool
    {
        return DecimalMath::cmp($this->amount, '0', self::SCALE) < 0;
    }

    public function isZero(): bool
    {
        return DecimalMath::cmp($this->amount, '0', self::SCALE) === 0;
    }

    public function value(): string
    {
        return $this->amount;
    }
}
