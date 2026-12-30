<?php

declare(strict_types=1);

namespace App\Support\India;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

final class FinancialYear
{
    public const DEFAULT_START_MONTH = 4;

    public const DEFAULT_TIMEZONE = 'Asia/Kolkata';

    /**
     * Format a date into an Indian financial year string such as "2026-27".
     */
    public static function fromDate(
        DateTimeInterface|string $date,
        int $startMonth = self::DEFAULT_START_MONTH,
    ): string {
        if ($startMonth < 1 || $startMonth > 12) {
            throw new InvalidArgumentException('Financial year start month must be between 1 and 12.');
        }

        $dt = $date instanceof DateTimeInterface
            ? DateTimeImmutable::createFromInterface($date)
            : new DateTimeImmutable($date);

        $year = (int) $dt->format('Y');
        $month = (int) $dt->format('n');

        $fyStartYear = $month >= $startMonth ? $year : $year - 1;
        $fyEndShort = ($fyStartYear + 1) % 100;

        return sprintf('%04d-%02d', $fyStartYear, $fyEndShort);
    }

    /**
     * Validate a "YYYY-YY" financial year string where the second year equals (first + 1) % 100.
     */
    public static function isValid(string $finYear): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})$/', $finYear, $matches) !== 1) {
            return false;
        }

        $startYear = (int) $matches[1];
        $endShort = (int) $matches[2];

        return $endShort === (($startYear + 1) % 100);
    }

    public static function current(
        int $startMonth = self::DEFAULT_START_MONTH,
        string $timezone = self::DEFAULT_TIMEZONE,
    ): string {
        return self::fromDate(new DateTimeImmutable('now', new DateTimeZone($timezone)), $startMonth);
    }
}
