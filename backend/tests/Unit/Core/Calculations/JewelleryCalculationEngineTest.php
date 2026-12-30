<?php

declare(strict_types=1);

use App\Modules\Core\Calculations\Services\JewelleryCalculationEngine;
use App\Support\Exceptions\ApiException;

beforeEach(function (): void {
    $this->engine = new JewelleryCalculationEngine();
});

describe('docs/07-jewellery-rules.md worked examples', function (): void {
    it('matches Example A (same state)', function (): void {
        $result = $this->engine->calculateRetailInvoice(
            lines: [
                [
                    'pcs' => 1,
                    'gross_wt' => '12.500',
                    'stone_carats' => '2.500',
                    'other_wt' => '0.000',
                    'purity_percent' => '91.600',
                    'rate' => '10000.00',
                    'rate_source' => 'override',
                    'rate_is_today' => null,
                    'wastage_percent' => '0.000',
                    'making_type' => 'per_gram',
                    'making_value' => '800.00',
                    'stones' => [
                        ['carats' => '2.500', 'unit' => 'carat', 'rate' => '4000.00'],
                    ],
                    'other_amount' => '0.00',
                    'discount' => '0.00',
                    'tax_rate' => '3.000',
                ],
            ],
            oldGoldLines: [],
            isInterState: false,
            makingPerGramBasis: 'net',
            roundOffEnabled: true,
            panRequiredAbove: '200000.00',
        );

        $line = $result['lines'][0];
        $totals = $result['totals'];

        expect($line['stone_wt'])->toBe('0.500')
            ->and($line['net_wt'])->toBe('12.000')
            ->and($line['fine_wt'])->toBe('10.992')
            ->and($line['wastage_wt'])->toBe('0.000')
            ->and($line['chargeable_wt'])->toBe('12.000')
            ->and($line['metal_amount'])->toBe('120000.00')
            ->and($line['making_amount'])->toBe('9600.00')
            ->and($line['stone_amount'])->toBe('10000.00')
            ->and($line['taxable'])->toBe('139600.00')
            ->and($line['cgst'])->toBe('2094.00')
            ->and($line['sgst'])->toBe('2094.00')
            ->and($line['igst'])->toBe('0.00')
            ->and($line['line_total'])->toBe('143788.00')
            ->and($totals['invoice_total'])->toBe('143788.00')
            ->and($totals['round_off'])->toBe('0.00')
            ->and($totals['payable'])->toBe('143788.00')
            ->and($totals['above_pan_threshold'])->toBeFalse();
    });

    it('matches Example A with old gold exchange (GST stays on full new item)', function (): void {
        $result = $this->engine->calculateRetailInvoice(
            lines: [
                [
                    'pcs' => 1,
                    'gross_wt' => '12.500',
                    'purity_percent' => '91.600',
                    'rate' => '10000.00',
                    'wastage_percent' => '0.000',
                    'making_type' => 'per_gram',
                    'making_value' => '800.00',
                    'stones' => [
                        ['carats' => '2.500', 'unit' => 'carat', 'rate' => '4000.00'],
                    ],
                    'tax_rate' => '3.000',
                ],
            ],
            oldGoldLines: [
                [
                    'net_wt' => '5.000',
                    'tested_purity' => '80.000',
                    'buy_rate' => '10800.00',
                    'rate_source' => 'override',
                ],
            ],
            isInterState: false,
            makingPerGramBasis: 'net',
            roundOffEnabled: true,
            panRequiredAbove: '200000.00',
        );

        expect($result['old_gold_lines'][0]['fine_wt'])->toBe('4.000')
            ->and($result['old_gold_lines'][0]['value'])->toBe('43200.00')
            ->and($result['totals']['taxable'])->toBe('139600.00')
            ->and($result['totals']['cgst'])->toBe('2094.00')
            ->and($result['totals']['sgst'])->toBe('2094.00')
            ->and($result['totals']['invoice_total'])->toBe('143788.00')
            ->and($result['totals']['old_gold_fine_wt'])->toBe('4.000')
            ->and($result['totals']['old_gold_total'])->toBe('43200.00')
            ->and($result['totals']['payable'])->toBe('100588.00')
            ->and($result['totals']['balance_direction'])->toBe('receive');
    });

    it('matches Example B (other state with wastage and round-off)', function (): void {
        $result = $this->engine->calculateRetailInvoice(
            lines: [
                [
                    'pcs' => 1,
                    'gross_wt' => '8.000',
                    'purity_percent' => '75.000',
                    'rate' => '8200.00',
                    'wastage_percent' => '10.000',
                    'making_type' => 'per_piece',
                    'making_value' => '1500.00',
                    'tax_rate' => '3.000',
                ],
            ],
            oldGoldLines: [],
            isInterState: true,
            makingPerGramBasis: 'net',
            roundOffEnabled: true,
            panRequiredAbove: '200000.00',
        );

        $line = $result['lines'][0];
        $totals = $result['totals'];

        expect($line['net_wt'])->toBe('8.000')
            ->and($line['fine_wt'])->toBe('6.000')
            ->and($line['wastage_wt'])->toBe('0.800')
            ->and($line['chargeable_wt'])->toBe('8.800')
            ->and($line['metal_amount'])->toBe('72160.00')
            ->and($line['making_amount'])->toBe('1500.00')
            ->and($line['taxable'])->toBe('73660.00')
            ->and($line['cgst'])->toBe('0.00')
            ->and($line['sgst'])->toBe('0.00')
            ->and($line['igst'])->toBe('2209.80')
            ->and($line['line_total'])->toBe('75869.80')
            ->and($totals['total_before_round_off'])->toBe('75869.80')
            ->and($totals['round_off'])->toBe('0.20')
            ->and($totals['invoice_total'])->toBe('75870.00')
            ->and($totals['payable'])->toBe('75870.00');
    });

    it('matches Wholesale fine weight plus labour example', function (): void {
        $result = $this->engine->calculateWholesaleInvoice(
            lines: [
                [
                    'net_wt' => '200.000',
                    'purity_percent' => '91.600',
                    'wastage_percent' => '2.000',
                    'labour_rate' => '250.00',
                    'tax_rate' => '0.000',
                ],
            ],
            isInterState: false,
            unfixedMetalTaxMode: 'on_rate_cut',
        );

        expect($result['lines'][0]['billed_fine_wt'])->toBe('187.200')
            ->and($result['lines'][0]['labour_amount'])->toBe('50000.00')
            ->and($result['totals']['party_metal_delta'])->toBe('187.200')
            ->and($result['totals']['party_money_delta'])->toBe('50000.00')
            ->and($result['unfixed_metal_tax_mode'])->toBe('on_rate_cut');
    });

    it('matches Wholesale rate cut example', function (): void {
        $result = $this->engine->calculateRateCut(
            cutFineWt: '100.000',
            rate: '10900.00',
            openingMetalBalance: '187.200',
        );

        expect($result['metal_delta'])->toBe('-100.000')
            ->and($result['money_amount'])->toBe('1090000.00')
            ->and($result['opening_metal_balance'])->toBe('187.200')
            ->and($result['closing_metal_balance'])->toBe('87.200');
    });

    it('matches Karigar reconciliation example (finished basis)', function (): void {
        $result = $this->engine->calculateKarigarReconciliation(
            issued: ['net_wt' => '100.000', 'purity_percent' => '91.600'],
            finished: ['net_wt' => '92.000', 'purity_percent' => '91.600'],
            returned: ['net_wt' => '5.000', 'purity_percent' => '91.600'],
            scrap: ['net_wt' => '1.000', 'purity_percent' => '91.600'],
            allowedLossPercent: '1.500',
            lossBasis: 'finished',
        );

        expect($result['issued_fine_wt'])->toBe('91.600')
            ->and($result['finished_fine_wt'])->toBe('84.272')
            ->and($result['returned_fine_wt'])->toBe('4.580')
            ->and($result['scrap_fine_wt'])->toBe('0.916')
            ->and($result['accounted_fine_wt'])->toBe('89.768')
            ->and($result['loss_fine_wt'])->toBe('1.832')
            ->and($result['basis_fine_wt'])->toBe('84.272')
            ->and($result['allowed_loss_fine_wt'])->toBe('1.264')
            ->and($result['excess_loss_fine_wt'])->toBe('0.568')
            ->and($result['needs_approval'])->toBeTrue()
            ->and($result['debit_karigar_fine_wt'])->toBe('0.568');
    });
});

describe('JewelleryCalculationEngine edge cases and rules', function (): void {
    it('supports all four making charge types and gross weight basis', function (): void {
        $grossResult = $this->engine->calculateRetailLine(
            line: [
                'gross_wt' => '12.500',
                'stone_carats' => '2.500',
                'purity_percent' => '91.600',
                'rate' => '10000.00',
                'making_type' => 'per_gram',
                'making_value' => '800.00',
                'tax_rate' => '3.000',
            ],
            isInterState: false,
            makingPerGramBasis: 'gross',
        );
        expect($grossResult['making_basis'])->toBe('gross')
            ->and($grossResult['making_amount'])->toBe('10000.00');

        $perPiece = $this->engine->calculateRetailLine(
            line: [
                'pcs' => 3,
                'gross_wt' => '10.000',
                'purity_percent' => '75.000',
                'rate' => '8000.00',
                'making_type' => 'per_piece',
                'making_value' => '500.00',
                'tax_rate' => '3.000',
            ],
            isInterState: false,
            makingPerGramBasis: 'net',
        );
        expect($perPiece['making_amount'])->toBe('1500.00');

        $percentOfMetal = $this->engine->calculateRetailLine(
            line: [
                'gross_wt' => '10.000',
                'purity_percent' => '91.600',
                'rate' => '10000.00',
                'making_type' => 'percent_of_metal',
                'making_value' => '12.50',
                'tax_rate' => '3.000',
            ],
            isInterState: false,
            makingPerGramBasis: 'net',
        );
        expect($percentOfMetal['making_amount'])->toBe('12500.00');

        $fixed = $this->engine->calculateRetailLine(
            line: [
                'pcs' => 2,
                'gross_wt' => '10.000',
                'purity_percent' => '91.600',
                'rate' => '10000.00',
                'making_type' => 'fixed',
                'making_value' => '2500.00',
                'tax_rate' => '3.000',
            ],
            isInterState: false,
            makingPerGramBasis: 'net',
        );
        expect($fixed['making_amount'])->toBe('2500.00');
    });

    it('conserves exact paisa when splitting odd-paisa total GST into CGST and SGST', function (): void {
        $line = $this->engine->calculateRetailLine(
            line: [
                'gross_wt' => '1.000',
                'purity_percent' => '91.600',
                'rate' => '33.67',
                'making_type' => 'fixed',
                'making_value' => '0.00',
                'tax_rate' => '3.000',
            ],
            isInterState: false,
            makingPerGramBasis: 'net',
        );

        // 33.67 * 3% = 1.0101 -> 1.01; split: 0.505 -> cgst 0.51, sgst 0.50
        expect($line['tax_total'])->toBe('1.01')
            ->and($line['cgst'])->toBe('0.51')
            ->and($line['sgst'])->toBe('0.50')
            ->and($line['line_total'])->toBe('34.68');
    });

    it('disables round-off when roundOffEnabled is false and flags refund when old gold exceeds total', function (): void {
        $result = $this->engine->calculateRetailInvoice(
            lines: [
                [
                    'gross_wt' => '8.000',
                    'purity_percent' => '75.000',
                    'rate' => '8200.00',
                    'wastage_percent' => '10.000',
                    'making_type' => 'per_piece',
                    'making_value' => '1500.00',
                    'tax_rate' => '3.000',
                ],
            ],
            oldGoldLines: [
                ['net_wt' => '10.000', 'tested_purity' => '90.000', 'buy_rate' => '10000.00'],
            ],
            isInterState: true,
            makingPerGramBasis: 'net',
            roundOffEnabled: false,
            panRequiredAbove: '200000.00',
        );

        expect($result['totals']['round_off'])->toBe('0.00')
            ->and($result['totals']['invoice_total'])->toBe('75869.80')
            ->and($result['totals']['old_gold_total'])->toBe('90000.00')
            ->and($result['totals']['payable'])->toBe('-14130.20')
            ->and($result['totals']['balance_direction'])->toBe('refund');
    });

    it('rejects negative net weight and discount exceeding subtotal', function (): void {
        expect(fn () => $this->engine->calculateRetailLine(
            line: [
                'gross_wt' => '1.000',
                'stone_carats' => '6.000', // 1.200 g > 1.000 g
                'purity_percent' => '91.600',
                'rate' => '10000.00',
                'tax_rate' => '3.000',
            ],
            isInterState: false,
            makingPerGramBasis: 'net',
        ))->toThrow(ApiException::class);

        expect(fn () => $this->engine->calculateRetailLine(
            line: [
                'gross_wt' => '1.000',
                'purity_percent' => '91.600',
                'rate' => '1000.00',
                'discount' => '1500.00',
                'tax_rate' => '3.000',
            ],
            isInterState: false,
            makingPerGramBasis: 'net',
        ))->toThrow(ApiException::class);
    });

    it('supports karigar issued basis and zero-excess reconciliation', function (): void {
        $issuedBasis = $this->engine->calculateKarigarReconciliation(
            issued: ['net_wt' => '100.000', 'purity_percent' => '91.600'],
            finished: ['net_wt' => '92.000', 'purity_percent' => '91.600'],
            returned: ['net_wt' => '5.000', 'purity_percent' => '91.600'],
            scrap: ['net_wt' => '1.000', 'purity_percent' => '91.600'],
            allowedLossPercent: '1.500',
            lossBasis: 'issued',
        );

        // allowed = 91.600 * 1.5% = 1.374; excess = 1.832 - 1.374 = 0.458
        expect($issuedBasis['basis_fine_wt'])->toBe('91.600')
            ->and($issuedBasis['allowed_loss_fine_wt'])->toBe('1.374')
            ->and($issuedBasis['excess_loss_fine_wt'])->toBe('0.458')
            ->and($issuedBasis['needs_approval'])->toBeTrue();

        $withinLimit = $this->engine->calculateKarigarReconciliation(
            issued: ['fine_wt' => '100.000'],
            finished: ['fine_wt' => '98.000'],
            returned: ['fine_wt' => '1.000'],
            scrap: ['fine_wt' => '0.000'],
            allowedLossPercent: '2.000',
            lossBasis: 'finished',
        );

        expect($withinLimit['loss_fine_wt'])->toBe('1.000')
            ->and($withinLimit['excess_loss_fine_wt'])->toBe('0.000')
            ->and($withinLimit['needs_approval'])->toBeFalse();
    });

    it('resolves charge chart slabs cleanly with contiguous [min, max) boundaries and base fallback', function (): void {
        $rules = [
            'making_type' => 'fixed',
            'making_value' => '500.00',
            'wastage_percent' => '0.000',
            'slabs' => [
                ['min_wt' => '0.000', 'max_wt' => '10.000', 'making_type' => 'per_piece', 'making_value' => '1500.00', 'wastage_percent' => '2.000'],
                ['min_wt' => '10.000', 'max_wt' => '20.000', 'making_type' => 'per_gram', 'making_value' => '800.00', 'wastage_percent' => '1.000'],
                ['min_wt' => '20.000', 'max_wt' => null, 'making_type' => 'per_gram', 'making_value' => '650.00', 'wastage_percent' => '0.500'],
            ],
        ];

        expect($this->engine->resolveChargeChartRule($rules, '9.999')['making_value'])->toBe('1500.00')
            ->and($this->engine->resolveChargeChartRule($rules, '10.000')['making_value'])->toBe('800.00')
            ->and($this->engine->resolveChargeChartRule($rules, '20.000')['making_value'])->toBe('650.00')
            ->and($this->engine->resolveChargeChartRule($rules, '50.000')['wastage_percent'])->toBe('0.500');

        $noMatch = [
            'making_type' => 'fixed',
            'making_value' => '999.00',
            'wastage_percent' => '3.000',
            'slabs' => [
                ['min_wt' => '5.000', 'max_wt' => '10.000', 'making_type' => 'per_gram', 'making_value' => '700.00', 'wastage_percent' => '1.000'],
            ],
        ];

        expect($this->engine->resolveChargeChartRule($noMatch, '2.000')['making_value'])->toBe('999.00')
            ->and($this->engine->resolveChargeChartRule($noMatch, '10.000')['making_value'])->toBe('700.00');
    });

    it('matches multi-line billing fixture combinations (TAG-1001 + TAG-1002 + Old Gold)', function (): void {
        $result = $this->engine->calculateRetailInvoice(
            lines: [
                [
                    'gross_wt' => '12.500',
                    'purity_percent' => '91.600',
                    'rate' => '10000.00',
                    'wastage_percent' => '0.000',
                    'making_type' => 'per_gram',
                    'making_value' => '800.00',
                    'stones' => [['carats' => '2.500', 'unit' => 'carat', 'rate' => '4000.00']],
                    'tax_rate' => '3.000',
                ],
                [
                    'gross_wt' => '8.000',
                    'purity_percent' => '75.000',
                    'rate' => '8200.00',
                    'wastage_percent' => '10.000',
                    'making_type' => 'per_piece',
                    'making_value' => '1500.00',
                    'tax_rate' => '3.000',
                ],
            ],
            oldGoldLines: [
                ['net_wt' => '5.000', 'tested_purity' => '80.000', 'buy_rate' => '10800.00'],
            ],
            isInterState: false,
            makingPerGramBasis: 'net',
            roundOffEnabled: true,
            panRequiredAbove: '200000.00',
        );

        expect($result['totals']['metal_amount'])->toBe('192160.00')
            ->and($result['totals']['making_amount'])->toBe('11100.00')
            ->and($result['totals']['stone_amount'])->toBe('10000.00')
            ->and($result['totals']['taxable'])->toBe('213260.00')
            ->and($result['totals']['cgst'])->toBe('3198.90')
            ->and($result['totals']['sgst'])->toBe('3198.90')
            ->and($result['totals']['round_off'])->toBe('0.20')
            ->and($result['totals']['invoice_total'])->toBe('219658.00')
            ->and($result['totals']['payable'])->toBe('176458.00')
            ->and($result['totals']['above_pan_threshold'])->toBeTrue();
    });
});
