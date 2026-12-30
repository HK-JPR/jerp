<?php

declare(strict_types=1);

namespace App\Modules\Core\Calculations\Services;

use App\Support\Decimal\DecimalMath;
use App\Support\Decimal\Money;
use App\Support\Decimal\PurityValue;
use App\Support\Decimal\Rate;
use App\Support\Decimal\Weight;
use App\Support\Exceptions\ApiException;

/**
 * Pure, stateless jewellery calculation engine implementing docs/07-jewellery-rules.md.
 * Zero database calls, zero floating-point arithmetic, round half up throughout.
 */
final class JewelleryCalculationEngine
{
    public const MAKING_PER_GRAM = 'per_gram';

    public const MAKING_PER_PIECE = 'per_piece';

    public const MAKING_PERCENT_OF_METAL = 'percent_of_metal';

    public const MAKING_FIXED = 'fixed';

    /**
     * @var list<string>
     */
    public const MAKING_TYPES = [
        self::MAKING_PER_GRAM,
        self::MAKING_PER_PIECE,
        self::MAKING_PERCENT_OF_METAL,
        self::MAKING_FIXED,
    ];

    /**
     * Resolve the effective making/wastage rule from a charge chart JSON definition for a net weight.
     * Contiguous slabs follow [min_wt, max_wt); if net_wt equals the final bounded slab's max_wt
     * (with no subsequent slab starting at that weight), the final bounded slab matches inclusively.
     *
     * @param  array<string, mixed>  $rules
     * @return array{making_type: string, making_value: string, wastage_percent: string, matched_slab: bool}
     */
    public function resolveChargeChartRule(array $rules, string $netWt): array
    {
        $weight = Weight::of($netWt);
        $rawSlabs = isset($rules['slabs']) && is_array($rules['slabs']) ? $rules['slabs'] : [];

        /** @var list<array{min_wt: string, max_wt: string|null, making_type: string, making_value: string, wastage_percent: string}> $slabs */
        $slabs = [];
        foreach ($rawSlabs as $slab) {
            if (! is_array($slab)) {
                continue;
            }
            $slabs[] = [
                'min_wt' => (string) ($slab['min_wt'] ?? '0.000'),
                'max_wt' => isset($slab['max_wt']) && $slab['max_wt'] !== '' ? (string) $slab['max_wt'] : null,
                'making_type' => (string) ($slab['making_type'] ?? self::MAKING_FIXED),
                'making_value' => (string) ($slab['making_value'] ?? '0.00'),
                'wastage_percent' => (string) ($slab['wastage_percent'] ?? '0.000'),
            ];
        }

        usort($slabs, static fn (array $a, array $b): int => DecimalMath::cmp($a['min_wt'], $b['min_wt'], Weight::SCALE));

        $lastIndex = count($slabs) - 1;
        foreach ($slabs as $index => $slab) {
            $minWt = Weight::of($slab['min_wt']);
            if ($weight->cmp($minWt) < 0) {
                continue;
            }

            if ($slab['max_wt'] === null) {
                return [
                    'making_type' => $slab['making_type'],
                    'making_value' => Money::of($slab['making_value'])->value(),
                    'wastage_percent' => DecimalMath::roundHalfUp($slab['wastage_percent'], 3),
                    'matched_slab' => true,
                ];
            }

            $maxWt = Weight::of($slab['max_wt']);
            $cmpMax = $weight->cmp($maxWt);

            if ($cmpMax < 0 || ($cmpMax === 0 && $index === $lastIndex)) {
                return [
                    'making_type' => $slab['making_type'],
                    'making_value' => Money::of($slab['making_value'])->value(),
                    'wastage_percent' => DecimalMath::roundHalfUp($slab['wastage_percent'], 3),
                    'matched_slab' => true,
                ];
            }
        }

        return [
            'making_type' => (string) ($rules['making_type'] ?? self::MAKING_FIXED),
            'making_value' => Money::of((string) ($rules['making_value'] ?? '0.00'))->value(),
            'wastage_percent' => DecimalMath::roundHalfUp((string) ($rules['wastage_percent'] ?? '0.000'), 3),
            'matched_slab' => false,
        ];
    }

    /**
     * Calculate weight breakdown (stone grams from carats, net weight, fine weight).
     *
     * @param  list<array<string, mixed>>  $stones
     * @return array{
     *     gross_wt: Weight,
     *     stone_carats: string,
     *     stone_wt: Weight,
     *     other_wt: Weight,
     *     net_wt: Weight,
     *     purity: PurityValue,
     *     fine_wt: Weight,
     *     stone_amount: Money,
     *     stones: list<array<string, mixed>>
     * }
     */
    public function calculateWeights(
        string $grossWtStr,
        string $purityPercentStr,
        array $stones = [],
        ?string $stoneCaratsOverride = null,
        ?string $stoneWtOverride = null,
        ?string $otherWtStr = null,
        ?string $stoneAmountOverride = null,
        ?string $stoneRateOverride = null,
    ): array {
        $grossWt = Weight::of($grossWtStr);
        $purity = PurityValue::of($purityPercentStr);
        $otherWt = Weight::of($otherWtStr ?? '0.000');

        $totalCarats = '0.000';
        $stoneWt = Weight::zero();
        $stoneAmount = Money::zero();
        $computedStones = [];

        if ($stones !== []) {
            foreach ($stones as $index => $stone) {
                $unit = isset($stone['unit']) && is_string($stone['unit']) ? $stone['unit'] : 'carat';
                $rate = Rate::of((string) ($stone['rate'] ?? '0.00'), "stones.{$index}.rate");
                $carats = '0.000';
                $weightGrams = Weight::zero();
                $qty = isset($stone['qty']) ? max(0, (int) $stone['qty']) : 1;

                if ($unit === 'carat') {
                    $carats = DecimalMath::roundHalfUp((string) ($stone['carats'] ?? '0.000'), 3);
                    $totalCarats = DecimalMath::add($totalCarats, $carats, 3);
                    $weightGrams = Weight::fromCarats($carats);
                    $lineAmount = isset($stone['amount']) && is_string($stone['amount'])
                        ? Money::of($stone['amount'])
                        : Money::of(DecimalMath::mul($carats, $rate->value(), Money::SCALE));
                } elseif ($unit === 'gram') {
                    $weightGrams = Weight::of((string) ($stone['weight_grams'] ?? '0.000'));
                    $lineAmount = isset($stone['amount']) && is_string($stone['amount'])
                        ? Money::of($stone['amount'])
                        : $weightGrams->mulRate($rate);
                } else {
                    $weightGrams = Weight::of((string) ($stone['weight_grams'] ?? '0.000'));
                    $lineAmount = isset($stone['amount']) && is_string($stone['amount'])
                        ? Money::of($stone['amount'])
                        : Money::of(DecimalMath::mul((string) $qty, $rate->value(), Money::SCALE));
                }

                $stoneWt = $stoneWt->add($weightGrams);
                $stoneAmount = $stoneAmount->add($lineAmount);

                $computedStones[] = [
                    'stone_id' => isset($stone['stone_id']) ? (int) $stone['stone_id'] : null,
                    'unit' => $unit,
                    'carats' => $carats,
                    'weight_grams' => $weightGrams->value(),
                    'qty' => $qty,
                    'rate' => $rate->value(),
                    'amount' => $lineAmount->value(),
                ];
            }
        } else {
            if ($stoneCaratsOverride !== null && $stoneCaratsOverride !== '') {
                $totalCarats = DecimalMath::roundHalfUp($stoneCaratsOverride, 3);
                $stoneWt = Weight::fromCarats($totalCarats);
            }

            if ($stoneWtOverride !== null && $stoneWtOverride !== '') {
                $stoneWt = Weight::of($stoneWtOverride);
            }

            if ($stoneAmountOverride !== null && $stoneAmountOverride !== '') {
                $stoneAmount = Money::of($stoneAmountOverride);
            } elseif ($stoneRateOverride !== null && $stoneRateOverride !== '' && DecimalMath::cmp($totalCarats, '0', 3) > 0) {
                $stoneRate = Rate::of($stoneRateOverride, 'stone_rate');
                $stoneAmount = Money::of(DecimalMath::mul($totalCarats, $stoneRate->value(), Money::SCALE));
            }
        }

        if ($stoneAmountOverride !== null && $stoneAmountOverride !== '' && $stones !== []) {
            $stoneAmount = Money::of($stoneAmountOverride);
        }

        $netWt = $grossWt->sub($stoneWt)->sub($otherWt);
        if ($netWt->isNegative()) {
            throw ApiException::unprocessable(
                'Net weight cannot be negative after deducting stone and non-metal weights.',
                'INVALID_WEIGHT',
                ['net_wt' => ['Net weight must be greater than or equal to 0.000 g.']],
            );
        }

        $fineWt = $netWt->fineFor($purity);

        return [
            'gross_wt' => $grossWt,
            'stone_carats' => $totalCarats,
            'stone_wt' => $stoneWt,
            'other_wt' => $otherWt,
            'net_wt' => $netWt,
            'purity' => $purity,
            'fine_wt' => $fineWt,
            'stone_amount' => $stoneAmount,
            'stones' => $computedStones,
        ];
    }

    /**
     * Calculate a single retail jewellery invoice line.
     *
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    public function calculateRetailLine(
        array $line,
        bool $isInterState,
        string $makingPerGramBasis = 'net',
    ): array {
        $pcs = isset($line['pcs']) ? max(1, (int) $line['pcs']) : 1;
        /** @var list<array<string, mixed>> $stones */
        $stones = isset($line['stones']) && is_array($line['stones']) ? array_values($line['stones']) : [];

        $weights = $this->calculateWeights(
            grossWtStr: (string) ($line['gross_wt'] ?? '0.000'),
            purityPercentStr: (string) ($line['purity_percent'] ?? '0.000'),
            stones: $stones,
            stoneCaratsOverride: isset($line['stone_carats']) ? (string) $line['stone_carats'] : null,
            stoneWtOverride: isset($line['stone_wt']) ? (string) $line['stone_wt'] : null,
            otherWtStr: isset($line['other_wt']) ? (string) $line['other_wt'] : null,
            stoneAmountOverride: isset($line['stone_amount']) ? (string) $line['stone_amount'] : null,
            stoneRateOverride: isset($line['stone_rate']) ? (string) $line['stone_rate'] : null,
        );

        $rate = Rate::of((string) ($line['rate'] ?? '0.00'), 'rate');
        $wastagePercent = DecimalMath::roundHalfUp((string) ($line['wastage_percent'] ?? '0.000'), 3);
        $wastageWt = $weights['net_wt']->wastageFor($wastagePercent);
        $chargeableWt = $weights['net_wt']->add($wastageWt);
        $metalAmount = $chargeableWt->mulRate($rate);

        $makingType = isset($line['making_type']) && is_string($line['making_type']) && $line['making_type'] !== ''
            ? $line['making_type']
            : self::MAKING_FIXED;
        $makingValue = Money::of((string) ($line['making_value'] ?? '0.00'));

        $makingBasis = $makingPerGramBasis === 'gross' ? 'gross' : 'net';
        $makingAmount = match ($makingType) {
            self::MAKING_PER_GRAM => ($makingBasis === 'gross' ? $weights['gross_wt'] : $weights['net_wt'])
                ->mulRate(Rate::of($makingValue->value(), 'making_value')),
            self::MAKING_PER_PIECE => Money::of(DecimalMath::mul((string) $pcs, $makingValue->value(), Money::SCALE)),
            self::MAKING_PERCENT_OF_METAL => $metalAmount->percentOf($makingValue->value()),
            self::MAKING_FIXED => $makingValue,
            default => throw ApiException::unprocessable(
                "Unsupported making type '{$makingType}'.",
                'INVALID_MAKING_TYPE',
                ['making_type' => ['Making type must be per_gram, per_piece, percent_of_metal, or fixed.']],
            ),
        };

        $otherAmount = Money::of((string) ($line['other_amount'] ?? '0.00'));
        $discount = Money::of((string) ($line['discount'] ?? '0.00'));

        $subtotalBeforeDiscount = $metalAmount
            ->add($makingAmount)
            ->add($weights['stone_amount'])
            ->add($otherAmount);

        $taxable = $subtotalBeforeDiscount->sub($discount);
        if ($taxable->isNegative()) {
            throw ApiException::unprocessable(
                'Discount cannot exceed the line subtotal.',
                'INVALID_DISCOUNT',
                ['discount' => ['Discount must be less than or equal to the line subtotal.']],
            );
        }

        $taxRate = DecimalMath::roundHalfUp((string) ($line['tax_rate'] ?? '0.000'), 3);
        $taxSplit = $this->splitGst($taxable, $taxRate, $isInterState);
        $lineTotal = $taxable->add($taxSplit['tax_total']);

        return [
            'item_id' => isset($line['item_id']) ? (int) $line['item_id'] : null,
            'purity_id' => isset($line['purity_id']) ? (int) $line['purity_id'] : null,
            'charge_chart_id' => isset($line['charge_chart_id']) ? (int) $line['charge_chart_id'] : null,
            'tax_code_id' => isset($line['tax_code_id']) ? (int) $line['tax_code_id'] : null,
            'hsn_code' => isset($line['hsn_code']) && is_string($line['hsn_code']) ? $line['hsn_code'] : null,
            'pcs' => $pcs,
            'gross_wt' => $weights['gross_wt']->value(),
            'stone_carats' => $weights['stone_carats'],
            'stone_wt' => $weights['stone_wt']->value(),
            'other_wt' => $weights['other_wt']->value(),
            'net_wt' => $weights['net_wt']->value(),
            'purity_percent' => $weights['purity']->value(),
            'fine_wt' => $weights['fine_wt']->value(),
            'wastage_percent' => $wastagePercent,
            'wastage_wt' => $wastageWt->value(),
            'chargeable_wt' => $chargeableWt->value(),
            'rate' => $rate->value(),
            'rate_source' => $line['rate_source'] ?? 'override',
            'rate_is_today' => $line['rate_is_today'] ?? null,
            'metal_amount' => $metalAmount->value(),
            'making_type' => $makingType,
            'making_basis' => $makingType === self::MAKING_PER_GRAM ? $makingBasis : null,
            'making_value' => $makingValue->value(),
            'making_amount' => $makingAmount->value(),
            'stone_amount' => $weights['stone_amount']->value(),
            'stones' => $weights['stones'],
            'other_amount' => $otherAmount->value(),
            'discount' => $discount->value(),
            'taxable' => $taxable->value(),
            'tax_rate' => $taxRate,
            'cgst' => $taxSplit['cgst']->value(),
            'sgst' => $taxSplit['sgst']->value(),
            'igst' => $taxSplit['igst']->value(),
            'tax_total' => $taxSplit['tax_total']->value(),
            'line_total' => $lineTotal->value(),
        ];
    }

    /**
     * Calculate an old gold exchange/purchase line.
     * GST stays strictly on the new items; old gold only reduces payable.
     *
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    public function calculateOldGoldLine(array $line): array
    {
        $netWt = Weight::of((string) ($line['net_wt'] ?? '0.000'));
        if ($netWt->isNegative()) {
            throw ApiException::unprocessable(
                'Old gold net weight cannot be negative.',
                'INVALID_WEIGHT',
                ['net_wt' => ['Net weight must be greater than or equal to 0.000 g.']],
            );
        }

        $testedPurity = PurityValue::of((string) ($line['tested_purity'] ?? '0.000'), 'tested_purity');
        $buyRate = Rate::of((string) ($line['buy_rate'] ?? '0.00'), 'buy_rate');
        $fineWt = $netWt->fineFor($testedPurity);
        $value = $fineWt->mulRate($buyRate);

        return [
            'purity_id' => isset($line['purity_id']) ? (int) $line['purity_id'] : null,
            'net_wt' => $netWt->value(),
            'tested_purity' => $testedPurity->value(),
            'fine_wt' => $fineWt->value(),
            'buy_rate' => $buyRate->value(),
            'rate_source' => $line['rate_source'] ?? 'override',
            'rate_is_today' => $line['rate_is_today'] ?? null,
            'value' => $value->value(),
        ];
    }

    /**
     * Calculate a complete retail invoice including optional old gold lines and rupee round-off.
     *
     * @param  list<array<string, mixed>>  $lines
     * @param  list<array<string, mixed>>  $oldGoldLines
     * @return array<string, mixed>
     */
    public function calculateRetailInvoice(
        array $lines,
        array $oldGoldLines,
        bool $isInterState,
        string $makingPerGramBasis,
        bool $roundOffEnabled,
        string $panRequiredAbove,
    ): array {
        $computedLines = [];
        $metalTotal = Money::zero();
        $makingTotal = Money::zero();
        $stoneTotal = Money::zero();
        $otherTotal = Money::zero();
        $discountTotal = Money::zero();
        $taxableTotal = Money::zero();
        $cgstTotal = Money::zero();
        $sgstTotal = Money::zero();
        $igstTotal = Money::zero();
        $taxTotal = Money::zero();
        $lineSum = Money::zero();

        foreach ($lines as $line) {
            $computed = $this->calculateRetailLine($line, $isInterState, $makingPerGramBasis);
            $computedLines[] = $computed;

            $metalTotal = $metalTotal->add(Money::of($computed['metal_amount']));
            $makingTotal = $makingTotal->add(Money::of($computed['making_amount']));
            $stoneTotal = $stoneTotal->add(Money::of($computed['stone_amount']));
            $otherTotal = $otherTotal->add(Money::of($computed['other_amount']));
            $discountTotal = $discountTotal->add(Money::of($computed['discount']));
            $taxableTotal = $taxableTotal->add(Money::of($computed['taxable']));
            $cgstTotal = $cgstTotal->add(Money::of($computed['cgst']));
            $sgstTotal = $sgstTotal->add(Money::of($computed['sgst']));
            $igstTotal = $igstTotal->add(Money::of($computed['igst']));
            $taxTotal = $taxTotal->add(Money::of($computed['tax_total']));
            $lineSum = $lineSum->add(Money::of($computed['line_total']));
        }

        $computedOldGold = [];
        $oldGoldFineTotal = Weight::zero();
        $oldGoldTotal = Money::zero();
        foreach ($oldGoldLines as $oldLine) {
            $computed = $this->calculateOldGoldLine($oldLine);
            $computedOldGold[] = $computed;
            $oldGoldFineTotal = $oldGoldFineTotal->add(Weight::of($computed['fine_wt']));
            $oldGoldTotal = $oldGoldTotal->add(Money::of($computed['value']));
        }

        if ($roundOffEnabled) {
            $rounded = $lineSum->roundNearestRupee();
            $invoiceTotal = $rounded['rounded'];
            $roundOff = $rounded['round_off'];
        } else {
            $invoiceTotal = $lineSum;
            $roundOff = Money::zero();
        }

        $payable = $invoiceTotal->sub($oldGoldTotal);
        $balanceDirection = match (true) {
            $payable->isZero() => 'settled',
            $payable->isNegative() => 'refund',
            default => 'receive',
        };

        $abovePanThreshold = $invoiceTotal->cmp(Money::of($panRequiredAbove)) > 0;

        return [
            'lines' => $computedLines,
            'old_gold_lines' => $computedOldGold,
            'totals' => [
                'metal_amount' => $metalTotal->value(),
                'making_amount' => $makingTotal->value(),
                'stone_amount' => $stoneTotal->value(),
                'other_amount' => $otherTotal->value(),
                'discount' => $discountTotal->value(),
                'taxable' => $taxableTotal->value(),
                'cgst' => $cgstTotal->value(),
                'sgst' => $sgstTotal->value(),
                'igst' => $igstTotal->value(),
                'tax_total' => $taxTotal->value(),
                'total_before_round_off' => $lineSum->value(),
                'round_off' => $roundOff->value(),
                'invoice_total' => $invoiceTotal->value(),
                'old_gold_fine_wt' => $oldGoldFineTotal->value(),
                'old_gold_total' => $oldGoldTotal->value(),
                'payable' => $payable->value(),
                'balance_direction' => $balanceDirection,
                'above_pan_threshold' => $abovePanThreshold,
            ],
        ];
    }

    /**
     * Calculate wholesale fine-weight + labour invoice (docs/07-jewellery-rules.md).
     *
     * @param  list<array<string, mixed>>  $lines
     * @return array<string, mixed>
     */
    public function calculateWholesaleInvoice(
        array $lines,
        bool $isInterState,
        string $unfixedMetalTaxMode,
    ): array {
        $computedLines = [];
        $totalNetWt = Weight::zero();
        $totalBilledFine = Weight::zero();
        $totalLabour = Money::zero();
        $cgstTotal = Money::zero();
        $sgstTotal = Money::zero();
        $igstTotal = Money::zero();
        $taxTotal = Money::zero();

        foreach ($lines as $line) {
            $netWt = Weight::of((string) ($line['net_wt'] ?? '0.000'));
            if ($netWt->isNegative()) {
                throw ApiException::unprocessable(
                    'Net weight cannot be negative.',
                    'INVALID_WEIGHT',
                    ['net_wt' => ['Net weight must be greater than or equal to 0.000 g.']],
                );
            }

            $purity = PurityValue::of((string) ($line['purity_percent'] ?? '0.000'));
            $wastagePercent = DecimalMath::roundHalfUp((string) ($line['wastage_percent'] ?? '0.000'), 3);
            $effectivePercent = $purity->addWastage($wastagePercent);
            $billedFineWt = Weight::of(DecimalMath::percentOf($netWt->value(), $effectivePercent, Weight::SCALE));

            $labourRate = Rate::of((string) ($line['labour_rate'] ?? '0.00'), 'labour_rate');
            $labourAmount = $netWt->mulRate($labourRate);
            $taxRate = DecimalMath::roundHalfUp((string) ($line['tax_rate'] ?? '0.000'), 3);
            $taxSplit = $this->splitGst($labourAmount, $taxRate, $isInterState);
            $lineMoneyTotal = $labourAmount->add($taxSplit['tax_total']);

            $computedLines[] = [
                'item_id' => isset($line['item_id']) ? (int) $line['item_id'] : null,
                'purity_id' => isset($line['purity_id']) ? (int) $line['purity_id'] : null,
                'net_wt' => $netWt->value(),
                'purity_percent' => $purity->value(),
                'wastage_percent' => $wastagePercent,
                'effective_percent' => $effectivePercent,
                'billed_fine_wt' => $billedFineWt->value(),
                'labour_rate' => $labourRate->value(),
                'labour_amount' => $labourAmount->value(),
                'tax_rate' => $taxRate,
                'cgst' => $taxSplit['cgst']->value(),
                'sgst' => $taxSplit['sgst']->value(),
                'igst' => $taxSplit['igst']->value(),
                'tax_total' => $taxSplit['tax_total']->value(),
                'money_total' => $lineMoneyTotal->value(),
            ];

            $totalNetWt = $totalNetWt->add($netWt);
            $totalBilledFine = $totalBilledFine->add($billedFineWt);
            $totalLabour = $totalLabour->add($labourAmount);
            $cgstTotal = $cgstTotal->add($taxSplit['cgst']);
            $sgstTotal = $sgstTotal->add($taxSplit['sgst']);
            $igstTotal = $igstTotal->add($taxSplit['igst']);
            $taxTotal = $taxTotal->add($taxSplit['tax_total']);
        }

        $partyMoneyDelta = $totalLabour->add($taxTotal);

        return [
            'unfixed_metal_tax_mode' => $unfixedMetalTaxMode,
            'lines' => $computedLines,
            'totals' => [
                'net_wt' => $totalNetWt->value(),
                'billed_fine_wt' => $totalBilledFine->value(),
                'labour_amount' => $totalLabour->value(),
                'cgst' => $cgstTotal->value(),
                'sgst' => $sgstTotal->value(),
                'igst' => $igstTotal->value(),
                'tax_total' => $taxTotal->value(),
                'party_metal_delta' => $totalBilledFine->value(),
                'party_money_delta' => $partyMoneyDelta->value(),
            ],
        ];
    }

    /**
     * Calculate a wholesale rate cut converting fine metal balance to money.
     *
     * @return array<string, mixed>
     */
    public function calculateRateCut(
        string $cutFineWt,
        string $rate,
        ?string $openingMetalBalance = null,
    ): array {
        $cutWeight = Weight::of($cutFineWt);
        if (! $cutWeight->isPositive()) {
            throw ApiException::unprocessable(
                'Rate cut fine weight must be greater than zero.',
                'INVALID_WEIGHT',
                ['fine_wt' => ['Rate cut fine weight must be greater than 0.000 g.']],
            );
        }

        $rateObj = Rate::of($rate, 'rate');
        $metalDelta = Weight::zero()->sub($cutWeight);
        $moneyAmount = $cutWeight->mulRate($rateObj);

        $opening = $openingMetalBalance !== null && $openingMetalBalance !== ''
            ? Weight::of($openingMetalBalance)
            : null;
        $closing = $opening?->sub($cutWeight);

        return [
            'cut_fine_wt' => $cutWeight->value(),
            'rate' => $rateObj->value(),
            'metal_delta' => $metalDelta->value(),
            'money_amount' => $moneyAmount->value(),
            'opening_metal_balance' => $opening?->value(),
            'closing_metal_balance' => $closing?->value(),
        ];
    }

    /**
     * Calculate karigar reconciliation strictly in fine weight (docs/07-jewellery-rules.md).
     *
     * @param  array{fine_wt?: string, net_wt?: string, purity_percent?: string}  $issued
     * @param  array{fine_wt?: string, net_wt?: string, purity_percent?: string}  $finished
     * @param  array{fine_wt?: string, net_wt?: string, purity_percent?: string}  $returned
     * @param  array{fine_wt?: string, net_wt?: string, purity_percent?: string}  $scrap
     * @return array<string, mixed>
     */
    public function calculateKarigarReconciliation(
        array $issued,
        array $finished,
        array $returned,
        array $scrap,
        string $allowedLossPercent,
        string $lossBasis = 'finished',
    ): array {
        $issuedFine = $this->resolveFineWeight($issued, 'issued');
        $finishedFine = $this->resolveFineWeight($finished, 'finished');
        $returnedFine = $this->resolveFineWeight($returned, 'returned');
        $scrapFine = $this->resolveFineWeight($scrap, 'scrap');

        $accountedFine = $finishedFine->add($returnedFine)->add($scrapFine);
        $lossFine = $issuedFine->sub($accountedFine);

        $normalizedBasis = $lossBasis === 'issued' ? 'issued' : 'finished';
        $basisFine = $normalizedBasis === 'issued' ? $issuedFine : $finishedFine;
        $allowedPercent = DecimalMath::roundHalfUp($allowedLossPercent, 3);
        $allowedLossFine = Weight::of(DecimalMath::percentOf($basisFine->value(), $allowedPercent, Weight::SCALE));

        $excessLossFine = Weight::of(
            DecimalMath::max('0.000', $lossFine->sub($allowedLossFine)->value(), Weight::SCALE),
        );
        $needsApproval = $excessLossFine->isPositive();

        return [
            'loss_basis' => $normalizedBasis,
            'allowed_loss_percent' => $allowedPercent,
            'issued_fine_wt' => $issuedFine->value(),
            'finished_fine_wt' => $finishedFine->value(),
            'returned_fine_wt' => $returnedFine->value(),
            'scrap_fine_wt' => $scrapFine->value(),
            'accounted_fine_wt' => $accountedFine->value(),
            'loss_fine_wt' => $lossFine->value(),
            'basis_fine_wt' => $basisFine->value(),
            'allowed_loss_fine_wt' => $allowedLossFine->value(),
            'excess_loss_fine_wt' => $excessLossFine->value(),
            'needs_approval' => $needsApproval,
            'debit_karigar_fine_wt' => $excessLossFine->value(),
        ];
    }

    /**
     * Split GST into CGST/SGST (same state) or IGST (other state) with exact penny conservation.
     *
     * @return array{cgst: Money, sgst: Money, igst: Money, tax_total: Money}
     */
    private function splitGst(Money $taxable, string $taxRate, bool $isInterState): array
    {
        $totalTax = $taxable->percentOf($taxRate);

        if ($isInterState) {
            return [
                'cgst' => Money::zero(),
                'sgst' => Money::zero(),
                'igst' => $totalTax,
                'tax_total' => $totalTax,
            ];
        }

        $cgst = Money::of(DecimalMath::div($totalTax->value(), '2', Money::SCALE));
        $sgst = $totalTax->sub($cgst);

        return [
            'cgst' => $cgst,
            'sgst' => $sgst,
            'igst' => Money::zero(),
            'tax_total' => $totalTax,
        ];
    }

    /**
     * @param  array{fine_wt?: string, net_wt?: string, purity_percent?: string}  $entry
     */
    private function resolveFineWeight(array $entry, string $field): Weight
    {
        if (isset($entry['fine_wt']) && $entry['fine_wt'] !== '') {
            $weight = Weight::of($entry['fine_wt']);
        } else {
            $netWt = Weight::of($entry['net_wt'] ?? '0.000');
            $purity = PurityValue::of($entry['purity_percent'] ?? '0.000', "{$field}.purity_percent");
            $weight = $netWt->fineFor($purity);
        }

        if ($weight->isNegative()) {
            throw ApiException::unprocessable(
                "Weight for '{$field}' cannot be negative.",
                'INVALID_WEIGHT',
                [$field => ['Weight must be greater than or equal to 0.000 g.']],
            );
        }

        return $weight;
    }
}
