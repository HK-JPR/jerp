<?php

declare(strict_types=1);

use App\Support\India\FinancialYear;

it('computes Indian April-March financial year boundaries accurately', function (): void {
    expect(FinancialYear::fromDate('2026-03-31'))->toBe('2025-26');
    expect(FinancialYear::fromDate('2026-04-01'))->toBe('2026-27');
    expect(FinancialYear::fromDate('2026-12-30'))->toBe('2026-27');
    expect(FinancialYear::fromDate('2027-03-31'))->toBe('2026-27');
    expect(FinancialYear::fromDate('2027-04-01'))->toBe('2027-28');
    expect(FinancialYear::fromDate(new DateTimeImmutable('2099-05-01')))->toBe('2099-00');
});

it('supports custom financial year start month', function (): void {
    expect(FinancialYear::fromDate('2026-01-15', 1))->toBe('2026-27');
    expect(FinancialYear::fromDate('2026-06-30', 7))->toBe('2025-26');
    expect(FinancialYear::fromDate('2026-07-01', 7))->toBe('2026-27');
    expect(fn () => FinancialYear::fromDate('2026-04-01', 0))->toThrow(InvalidArgumentException::class);
    expect(fn () => FinancialYear::fromDate('2026-04-01', 13))->toThrow(InvalidArgumentException::class);
});

it('validates financial year strings strictly', function (): void {
    expect(FinancialYear::isValid('2026-27'))->toBeTrue();
    expect(FinancialYear::isValid('2099-00'))->toBeTrue();
    expect(FinancialYear::isValid('2026-28'))->toBeFalse();
    expect(FinancialYear::isValid('2026-26'))->toBeFalse();
    expect(FinancialYear::isValid('26-27'))->toBeFalse();
    expect(FinancialYear::isValid('2026/27'))->toBeFalse();
});
