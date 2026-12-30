<?php

declare(strict_types=1);

use App\Modules\Masters\Support\ChargeChartRuleValidator;
use App\Support\Exceptions\ApiException;

it('normalizes valid charge chart rules with non-overlapping slabs', function (): void {
    $rules = ChargeChartRuleValidator::validate([
        'making_type' => 'per_gram',
        'making_value' => '800',
        'wastage_percent' => '2.5',
        'slabs' => [
            ['min_wt' => '10', 'max_wt' => null, 'making_type' => 'percent_of_metal', 'making_value' => '12.5', 'wastage_percent' => '3'],
            ['min_wt' => '0', 'max_wt' => '10', 'making_type' => 'per_gram', 'making_value' => '850', 'wastage_percent' => '1.5'],
        ],
    ]);

    expect($rules['making_value'])->toBe('800.00')
        ->and($rules['wastage_percent'])->toBe('2.500')
        ->and($rules['slabs'][1]['min_wt'])->toBe('0.000')
        ->and($rules['slabs'][1]['max_wt'])->toBe('10.000')
        ->and($rules['slabs'][0]['max_wt'])->toBeNull();
});

it('rejects floating point and integer numeric values in charge chart rules', function (mixed $bad): void {
    expect(fn () => ChargeChartRuleValidator::validate([
        'making_type' => 'per_gram',
        'making_value' => $bad,
        'wastage_percent' => '0.000',
        'slabs' => [],
    ]))->toThrow(ApiException::class);
})->with([800.5, 800, 'abc', '800.123']);

it('rejects invalid making type, wastage over 100, reversed slabs, and overlapping slabs', function (): void {
    expect(fn () => ChargeChartRuleValidator::validate([
        'making_type' => 'script',
        'making_value' => '100.00',
        'wastage_percent' => '0.000',
    ]))->toThrow(ApiException::class);

    expect(fn () => ChargeChartRuleValidator::validate([
        'making_type' => 'per_gram',
        'making_value' => '100.00',
        'wastage_percent' => '101.000',
    ]))->toThrow(ApiException::class);

    expect(fn () => ChargeChartRuleValidator::validate([
        'making_type' => 'per_gram',
        'making_value' => '100.00',
        'slabs' => [
            ['min_wt' => '10.000', 'max_wt' => '5.000', 'making_type' => 'fixed', 'making_value' => '500.00'],
        ],
    ]))->toThrow(ApiException::class);

    expect(fn () => ChargeChartRuleValidator::validate([
        'making_type' => 'per_gram',
        'making_value' => '100.00',
        'slabs' => [
            ['min_wt' => '0.000', 'max_wt' => '12.000', 'making_type' => 'fixed', 'making_value' => '500.00'],
            ['min_wt' => '10.000', 'max_wt' => '20.000', 'making_type' => 'fixed', 'making_value' => '700.00'],
        ],
    ]))->toThrow(ApiException::class);
});
