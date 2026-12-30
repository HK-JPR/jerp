<?php

declare(strict_types=1);

use App\Modules\Core\Documents\Support\ApprovalRuleEvaluator;

it('evaluates all six decimal operators accurately without floating point drift', function (
    string $op,
    string $actual,
    string $expected,
    bool $shouldRequire,
): void {
    $result = ApprovalRuleEvaluator::evaluate(
        'sales_invoice',
        [
            'when' => [['field' => 'discount_percent', 'op' => $op, 'value' => $expected]],
            'role' => 'Store manager',
        ],
        ['discount_percent' => $actual],
    );

    expect($result['required'])->toBe($shouldRequire)
        ->and($result['role'])->toBe($shouldRequire ? 'Store manager' : null);
})->with([
    ['>', '5.0001', '5.00', true],
    ['>', '5.00', '5.00', false],
    ['>=', '5.00', '5', true],
    ['>=', '4.9999', '5.00', false],
    ['=', '5.0000', '5', true],
    ['=', '5.01', '5.00', false],
    ['!=', '5.01', '5.00', true],
    ['!=', '5.0', '5.00', false],
    ['<', '4.9999', '5.00', true],
    ['<', '5.00', '5.00', false],
    ['<=', '5.00', '5.00', true],
    ['<=', '5.01', '5.00', false],
]);

it('combines multiple decimal and boolean conditions with logical AND', function (): void {
    $rule = [
        'when' => [
            ['field' => 'discount_percent', 'op' => '>', 'value' => '5.00'],
            ['field' => 'is_backdated', 'op' => '=', 'value' => true],
        ],
        'role' => 'Owner',
    ];

    expect(ApprovalRuleEvaluator::evaluate('sales_invoice', $rule, [
        'discount_percent' => '6.00',
        'is_backdated' => false,
    ])['required'])->toBeFalse();

    $matched = ApprovalRuleEvaluator::evaluate('sales_invoice', $rule, [
        'discount_percent' => '6.00',
        'is_backdated' => true,
    ]);

    expect($matched['required'])->toBeTrue()
        ->and($matched['role'])->toBe('Owner')
        ->and($matched['matched_conditions'])->toHaveCount(2);
});

it('returns not required when approval rule is null or field value is missing', function (): void {
    expect(ApprovalRuleEvaluator::evaluate('sales_invoice', null, ['discount_percent' => '10.00'])['required'])
        ->toBeFalse();

    expect(ApprovalRuleEvaluator::evaluate('sales_invoice', [
        'when' => [['field' => 'discount_percent', 'op' => '>', 'value' => '5.00']],
        'role' => 'Store manager',
    ], [])['required'])->toBeFalse();
});
