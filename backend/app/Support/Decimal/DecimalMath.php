<?php

declare(strict_types=1);

namespace App\Support\Decimal;

use App\Support\Exceptions\ApiException;
use InvalidArgumentException;

/**
 * Pure bcmath-backed decimal math helpers with strict round-half-up (away from zero).
 * Never casts numeric values to float.
 */
final class DecimalMath
{
    private const MIN_WORK_SCALE = 12;

    private const PATTERN = '/^-?\d+(?:\.\d+)?$/';

    /**
     * Validate that a value is a strict decimal string (rejects floats, ints, booleans, scientific notation).
     */
    public static function assertDecimalString(
        mixed $value,
        string $field,
        ?int $maxInputScale = null,
        ?string $min = null,
        ?string $max = null,
    ): string {
        if (! is_string($value)) {
            throw ApiException::unprocessable(
                "Field '{$field}' must be provided as a decimal string.",
                'VALIDATION_ERROR',
                [$field => ["Field '{$field}' must be a decimal string (no floats)."]],
            );
        }

        $trimmed = trim($value);
        if (preg_match(self::PATTERN, $trimmed) !== 1) {
            throw ApiException::unprocessable(
                "Field '{$field}' must be a valid decimal string.",
                'VALIDATION_ERROR',
                [$field => ["Field '{$field}' must contain digits and an optional decimal point."]],
            );
        }

        if ($maxInputScale !== null) {
            $fraction = str_contains($trimmed, '.') ? explode('.', $trimmed, 2)[1] : '';
            if (strlen($fraction) > $maxInputScale) {
                throw ApiException::unprocessable(
                    "Field '{$field}' supports at most {$maxInputScale} decimal places.",
                    'VALIDATION_ERROR',
                    [$field => ["Field '{$field}' supports at most {$maxInputScale} decimal places."]],
                );
            }
        }

        $compareScale = max($maxInputScale ?? 6, self::MIN_WORK_SCALE);
        if ($min !== null && bccomp($trimmed, $min, $compareScale) < 0) {
            throw ApiException::unprocessable(
                "Field '{$field}' must be at least {$min}.",
                'VALIDATION_ERROR',
                [$field => ["Field '{$field}' must be greater than or equal to {$min}."]],
            );
        }

        if ($max !== null && bccomp($trimmed, $max, $compareScale) > 0) {
            throw ApiException::unprocessable(
                "Field '{$field}' must be at most {$max}.",
                'VALIDATION_ERROR',
                [$field => ["Field '{$field}' must be less than or equal to {$max}."]],
            );
        }

        return $trimmed;
    }

    public static function isValidDecimal(string $value): bool
    {
        return preg_match(self::PATTERN, trim($value)) === 1;
    }

    public static function normalize(string $value, int $scale): string
    {
        $trimmed = self::requireValidNumericString($value);
        $formatted = bcadd($trimmed, '0', $scale);

        if (bccomp($formatted, '0', $scale) === 0) {
            return bcadd('0', '0', $scale);
        }

        return $formatted;
    }

    /**
     * Round half up (half away from zero) to the requested scale.
     */
    public static function roundHalfUp(string $value, int $scale): string
    {
        if ($scale < 0) {
            throw new InvalidArgumentException('Scale must be non-negative.');
        }

        $trimmed = self::requireValidNumericString($value);
        $workScale = max($scale + 8, self::MIN_WORK_SCALE);
        $increment = $scale === 0 ? '0.5' : '0.'.str_repeat('0', $scale).'5';

        $rounded = bccomp($trimmed, '0', $workScale) < 0
            ? bcsub($trimmed, $increment, $scale)
            : bcadd($trimmed, $increment, $scale);

        if (bccomp($rounded, '0', $scale) === 0) {
            return bcadd('0', '0', $scale);
        }

        return $rounded;
    }

    /**
     * Round a monetary amount to the nearest whole rupee (half up) and return exact signed round-off delta.
     *
     * @return array{rounded: string, round_off: string}
     */
    public static function roundNearestRupee(string $amount): array
    {
        $exact = self::roundHalfUp($amount, 2);
        $wholeRupees = self::roundHalfUp($exact, 0);
        $rounded = self::normalize($wholeRupees, 2);
        $roundOff = self::sub($rounded, $exact, 2);

        return [
            'rounded' => $rounded,
            'round_off' => $roundOff,
        ];
    }

    public static function add(string $left, string $right, int $scale): string
    {
        $workScale = max($scale + 8, self::MIN_WORK_SCALE);
        $raw = bcadd(
            self::requireValidNumericString($left),
            self::requireValidNumericString($right),
            $workScale,
        );

        return self::roundHalfUp($raw, $scale);
    }

    public static function sub(string $left, string $right, int $scale): string
    {
        $workScale = max($scale + 8, self::MIN_WORK_SCALE);
        $raw = bcsub(
            self::requireValidNumericString($left),
            self::requireValidNumericString($right),
            $workScale,
        );

        return self::roundHalfUp($raw, $scale);
    }

    public static function mul(string $left, string $right, int $scale): string
    {
        $workScale = max($scale + 8, self::MIN_WORK_SCALE);
        $raw = bcmul(
            self::requireValidNumericString($left),
            self::requireValidNumericString($right),
            $workScale,
        );

        return self::roundHalfUp($raw, $scale);
    }

    public static function div(string $left, string $right, int $scale): string
    {
        $divisor = self::requireValidNumericString($right);
        $workScale = max($scale + 8, self::MIN_WORK_SCALE);

        if (bccomp($divisor, '0', $workScale) === 0) {
            throw new InvalidArgumentException('Division by zero in DecimalMath::div.');
        }

        $raw = bcdiv(
            self::requireValidNumericString($left),
            $divisor,
            $workScale,
        );

        return self::roundHalfUp($raw, $scale);
    }

    public static function percentOf(string $base, string $percent, int $scale): string
    {
        $workScale = max($scale + 8, self::MIN_WORK_SCALE);
        $product = bcmul(
            self::requireValidNumericString($base),
            self::requireValidNumericString($percent),
            $workScale,
        );
        $raw = bcdiv($product, '100', $workScale);

        return self::roundHalfUp($raw, $scale);
    }

    public static function cmp(string $left, string $right, int $scale = self::MIN_WORK_SCALE): int
    {
        return bccomp(
            self::requireValidNumericString($left),
            self::requireValidNumericString($right),
            $scale,
        );
    }

    public static function max(string $left, string $right, int $scale): string
    {
        return self::cmp($left, $right, max($scale + 4, self::MIN_WORK_SCALE)) >= 0
            ? self::roundHalfUp($left, $scale)
            : self::roundHalfUp($right, $scale);
    }

    public static function min(string $left, string $right, int $scale): string
    {
        return self::cmp($left, $right, max($scale + 4, self::MIN_WORK_SCALE)) <= 0
            ? self::roundHalfUp($left, $scale)
            : self::roundHalfUp($right, $scale);
    }

    private static function requireValidNumericString(string $value): string
    {
        $trimmed = trim($value);
        if (preg_match(self::PATTERN, $trimmed) !== 1) {
            throw new InvalidArgumentException("Invalid decimal string: '{$value}'.");
        }

        return $trimmed;
    }
}
