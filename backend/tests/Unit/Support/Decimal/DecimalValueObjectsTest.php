<?php

declare(strict_types=1);

use App\Support\Decimal\DecimalMath;
use App\Support\Decimal\Money;
use App\Support\Decimal\PurityValue;
use App\Support\Decimal\Rate;
use App\Support\Decimal\Weight;
use App\Support\Exceptions\ApiException;

describe('DecimalMath', function (): void {
    it('rounds half up (half away from zero) for positive, negative, and tie values', function (): void {
        expect(DecimalMath::roundHalfUp('1.26408', 3))->toBe('1.264')
            ->and(DecimalMath::roundHalfUp('1.26450', 3))->toBe('1.265')
            ->and(DecimalMath::roundHalfUp('1.26449', 3))->toBe('1.264')
            ->and(DecimalMath::roundHalfUp('10.992', 3))->toBe('10.992')
            ->and(DecimalMath::roundHalfUp('0.505', 2))->toBe('0.51')
            ->and(DecimalMath::roundHalfUp('0.504', 2))->toBe('0.50')
            ->and(DecimalMath::roundHalfUp('-1.2645', 3))->toBe('-1.265')
            ->and(DecimalMath::roundHalfUp('-0.0001', 3))->toBe('0.000')
            ->and(DecimalMath::roundHalfUp('-0.00', 2))->toBe('0.00')
            ->and(DecimalMath::roundHalfUp('75869.50', 0))->toBe('75870')
            ->and(DecimalMath::roundHalfUp('75869.49', 0))->toBe('75869');
    });

    it('rounds invoice totals to the nearest rupee with exact round-off delta', function (): void {
        expect(DecimalMath::roundNearestRupee('75869.80'))->toBe([
            'rounded' => '75870.00',
            'round_off' => '0.20',
        ])->and(DecimalMath::roundNearestRupee('75869.50'))->toBe([
            'rounded' => '75870.00',
            'round_off' => '0.50',
        ])->and(DecimalMath::roundNearestRupee('75869.49'))->toBe([
            'rounded' => '75869.00',
            'round_off' => '-0.49',
        ])->and(DecimalMath::roundNearestRupee('143788.00'))->toBe([
            'rounded' => '143788.00',
            'round_off' => '0.00',
        ]);
    });

    it('rejects floats, non-strings, and invalid formats', function (mixed $bad): void {
        expect(fn () => DecimalMath::assertDecimalString($bad, 'amount'))
            ->toThrow(ApiException::class);
    })->with([
        'float' => [12.5],
        'int' => [12],
        'bool' => [true],
        'null' => [null],
        'array' => [['12.5']],
        'scientific' => ['1e5'],
        'letters' => ['12.5a'],
        'empty' => [''],
        'whitespace' => ['   '],
        'comma' => ['1,000.00'],
    ]);

    it('enforces max input scale when requested', function (): void {
        expect(DecimalMath::assertDecimalString('12.345', 'weight', 3))->toBe('12.345')
            ->and(fn () => DecimalMath::assertDecimalString('12.3456', 'weight', 3))
            ->toThrow(ApiException::class);
    });

    it('performs exact add, sub, mul, div, percentOf, max, min and guards division by zero', function (): void {
        expect(DecimalMath::add('0.10', '0.20', 2))->toBe('0.30')
            ->and(DecimalMath::sub('10.000', '9.999', 3))->toBe('0.001')
            ->and(DecimalMath::mul('8.800', '8200.00', 2))->toBe('72160.00')
            ->and(DecimalMath::div('10.00', '3', 2))->toBe('3.33')
            ->and(DecimalMath::percentOf('84.272', '1.5', 3))->toBe('1.264')
            ->and(DecimalMath::max('0.000', '-0.500', 3))->toBe('0.000')
            ->and(DecimalMath::min('5.00', '4.99', 2))->toBe('4.99')
            ->and(fn () => DecimalMath::div('10', '0', 2))
            ->toThrow(InvalidArgumentException::class);
    });
});

describe('Decimal value objects', function (): void {
    it('converts carats to grams and computes fine and wastage weights accurately', function (): void {
        $stones = Weight::fromCarats('2.500');
        $gross = Weight::of('12.500');
        $net = $gross->sub($stones);
        $purity = PurityValue::of('91.600');

        expect($stones->value())->toBe('0.500')
            ->and($net->value())->toBe('12.000')
            ->and($net->fineFor($purity)->value())->toBe('10.992')
            ->and(Weight::of('8.000')->wastageFor('10')->value())->toBe('0.800')
            ->and(Weight::of('0.001')->sub(Weight::of('0.002'))->isNegative())->toBeTrue();
    });

    it('rejects out-of-range purity and negative rates', function (): void {
        expect(fn () => PurityValue::of('-0.001'))->toThrow(ApiException::class)
            ->and(fn () => PurityValue::of('100.001'))->toThrow(ApiException::class)
            ->and(PurityValue::of('0')->value())->toBe('0.000')
            ->and(PurityValue::of('100')->value())->toBe('100.000')
            ->and(fn () => Rate::of('-1.00'))->toThrow(ApiException::class)
            ->and(Rate::of('10000')->value())->toBe('10000.00');
    });

    it('supports Money arithmetic and round-off', function (): void {
        $total = Money::of('73660.00')->add(Money::of('2209.80'));
        $rounded = $total->roundNearestRupee();

        expect($total->value())->toBe('75869.80')
            ->and($rounded['rounded']->value())->toBe('75870.00')
            ->and($rounded['round_off']->value())->toBe('0.20')
            ->and(Money::of('139600.00')->percentOf('3')->value())->toBe('4188.00')
            ->and(Money::of('100.00')->mulScalar('1.2345')->value())->toBe('123.45')
            ->and(Money::zero()->value())->toBe('0.00');
    });
});
