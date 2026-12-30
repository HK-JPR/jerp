<?php

declare(strict_types=1);

use App\Modules\Core\Access\Cost\CostFieldRegistry;
use App\Modules\Core\Access\Support\PermissionRegistry;

it('registers all cost and margin field categories using valid PermissionRegistry special permissions', function (): void {
    $allFields = CostFieldRegistry::allFields();
    $specialPerms = PermissionRegistry::specialPermissionNames();

    expect($allFields)->toHaveKeys([
        'cost_metal',
        'cost_making',
        'cost_stone',
        'cost_other',
        'cost_total',
        'cost_code',
        'purchase_rate',
        'purchase_price',
        'purchase_amount',
        'purchase_total',
        'karigar_labour_rate',
        'karigar_labour_charge',
        'karigar_labour_amount',
        'stock_value',
        'valuation_amount',
        'profit',
        'margin',
        'margin_percent',
        'gross_profit',
        'gross_margin',
    ]);

    foreach ($allFields as $field => $permission) {
        expect($specialPerms)->toContain($permission)
            ->and(CostFieldRegistry::requiredPermission($field))->toBe($permission);
    }

    // Public fields return null.
    expect(CostFieldRegistry::requiredPermission('tag_no'))->toBeNull()
        ->and(CostFieldRegistry::requiredPermission('gross_wt'))->toBeNull()
        ->and(CostFieldRegistry::requiredPermission('sale_rate'))->toBeNull();
});

it('normalizes case, whitespace, and table prefixes when looking up restricted fields', function (): void {
    expect(CostFieldRegistry::requiredPermission('  TAGS.COST_METAL  ', 'tag'))
        ->toBe('cost.view')
        ->and(CostFieldRegistry::requiredPermission('lines.Margin_Percent', 'sales_document'))
        ->toBe('margin.view');
});

it('forbids every cost and margin field in the invoice designer catalogue', function (): void {
    foreach (array_keys(CostFieldRegistry::allFields()) as $field) {
        expect(CostFieldRegistry::isInvoiceFieldAllowed($field))->toBeFalse();
    }

    expect(CostFieldRegistry::isInvoiceFieldAllowed('description'))->toBeTrue()
        ->and(CostFieldRegistry::isInvoiceFieldAllowed('huid'))->toBeTrue()
        ->and(CostFieldRegistry::isInvoiceFieldAllowed('gross_wt'))->toBeTrue()
        ->and(CostFieldRegistry::isInvoiceFieldAllowed('line_total'))->toBeTrue();
});

it('allows cost_code in tag print job payloads and rejects raw numeric cost or margin keys recursively', function (): void {
    CostFieldRegistry::assertPrintPayloadHasNoRawCost([
        'tag_no' => 'TAG-1001',
        'purity' => '22K',
        'gross_wt' => '12.500',
        'cost_code' => 'ABX',
        'items' => [
            ['label' => 'Ring', 'cost_code' => 'MNO'],
        ],
    ]);

    expect(fn () => CostFieldRegistry::assertPrintPayloadHasNoRawCost([
        'tag_no' => 'TAG-1001',
        'cost_metal' => '12000.00',
    ]))->toThrow(LogicException::class);

    expect(fn () => CostFieldRegistry::assertPrintPayloadHasNoRawCost([
        'tag_no' => 'TAG-1001',
        'nested' => [
            ['margin_percent' => '15.00'],
        ],
    ]))->toThrow(LogicException::class);
});
