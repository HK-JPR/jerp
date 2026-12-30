<?php

declare(strict_types=1);

use App\Modules\Core\Documents\Support\WorkflowValidator;
use App\Support\Exceptions\ApiException;

function sampleSalesInvoiceWorkflow(): array
{
    return [
        'doc_type' => 'sales_invoice',
        'statuses' => ['draft', 'pending_approval', 'posted', 'cancelled'],
        'transitions' => [
            [
                'from' => 'draft',
                'to' => 'posted',
                'action' => 'post',
                'permission' => 'sales.invoice.create',
                'approval' => [
                    'when' => [
                        ['field' => 'discount_percent', 'op' => '>', 'value' => '5'],
                    ],
                    'role' => 'Store manager',
                ],
                'effects' => ['post_stock', 'post_accounts'],
                'notify' => ['customer_invoice'],
            ],
            [
                'from' => 'posted',
                'to' => 'cancelled',
                'action' => 'cancel',
                'permission' => 'sales.invoice.cancel',
                'effects' => ['post_stock', 'post_accounts'],
                'notify' => [],
            ],
        ],
    ];
}

it('normalizes valid workflow definitions including decimal string scales', function (): void {
    $normalized = WorkflowValidator::validateForPublish(
        'sales_invoice',
        sampleSalesInvoiceWorkflow(),
        ['Store manager', 'Owner'],
    );

    expect($normalized['doc_type'])->toBe('sales_invoice')
        ->and($normalized['transitions'][0]['approval']['when'][0]['value'])->toBe('5.00');
});

it('rejects floating point and integer values in decimal approval conditions', function (mixed $badValue): void {
    $def = sampleSalesInvoiceWorkflow();
    $def['transitions'][0]['approval']['when'][0]['value'] = $badValue;

    expect(fn () => WorkflowValidator::validate('sales_invoice', $def))
        ->toThrow(ApiException::class);
})->with([5.5, 5, 'abc', '5.123']);

it('rejects unknown condition fields, disallowed operators, unknown effects, and duplicate transitions', function (): void {
    $unknownField = sampleSalesInvoiceWorkflow();
    $unknownField['transitions'][0]['approval']['when'][0]['field'] = 'hacked_field';
    expect(fn () => WorkflowValidator::validate('sales_invoice', $unknownField))
        ->toThrow(ApiException::class);

    $badBoolOp = sampleSalesInvoiceWorkflow();
    $badBoolOp['transitions'][0]['approval']['when'] = [
        ['field' => 'is_backdated', 'op' => '>', 'value' => true],
    ];
    expect(fn () => WorkflowValidator::validate('sales_invoice', $badBoolOp))
        ->toThrow(ApiException::class);

    $unknownEffect = sampleSalesInvoiceWorkflow();
    $unknownEffect['transitions'][0]['effects'][] = 'run_script';
    expect(fn () => WorkflowValidator::validate('sales_invoice', $unknownEffect))
        ->toThrow(ApiException::class);

    $duplicate = sampleSalesInvoiceWorkflow();
    $duplicate['transitions'][] = $duplicate['transitions'][0];
    expect(fn () => WorkflowValidator::validate('sales_invoice', $duplicate))
        ->toThrow(ApiException::class);
});

it('blocks publishing when required post or cancel effects are missing or posted transitions back to draft', function (): void {
    $missingPostEffect = sampleSalesInvoiceWorkflow();
    $missingPostEffect['transitions'][0]['effects'] = ['post_stock'];
    expect(fn () => WorkflowValidator::validateForPublish('sales_invoice', $missingPostEffect, ['Store manager']))
        ->toThrow(ApiException::class);

    $missingCancelEffect = sampleSalesInvoiceWorkflow();
    $missingCancelEffect['transitions'][1]['effects'] = ['post_stock'];
    expect(fn () => WorkflowValidator::validateForPublish('sales_invoice', $missingCancelEffect, ['Store manager']))
        ->toThrow(ApiException::class);

    $postedToDraft = sampleSalesInvoiceWorkflow();
    $postedToDraft['transitions'][] = [
        'from' => 'posted',
        'to' => 'draft',
        'action' => 'reopen',
        'permission' => 'sales.invoice.edit',
        'effects' => [],
        'notify' => [],
    ];
    expect(fn () => WorkflowValidator::validateForPublish('sales_invoice', $postedToDraft, ['Store manager']))
        ->toThrow(ApiException::class);

    $missingRole = sampleSalesInvoiceWorkflow();
    expect(fn () => WorkflowValidator::validateForPublish('sales_invoice', $missingRole, ['Sales']))
        ->toThrow(ApiException::class);

    $cancelledOutgoing = sampleSalesInvoiceWorkflow();
    $cancelledOutgoing['transitions'][] = [
        'from' => 'cancelled',
        'to' => 'draft',
        'action' => 'restore',
        'permission' => 'sales.invoice.edit',
        'effects' => [],
        'notify' => [],
    ];
    expect(fn () => WorkflowValidator::validateForPublish('sales_invoice', $cancelledOutgoing, ['Store manager']))
        ->toThrow(ApiException::class);
});
