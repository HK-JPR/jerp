<?php

declare(strict_types=1);

namespace App\Modules\Core\Calculations\Services;

use App\Models\User;
use App\Modules\Core\Access\Cost\CostFieldRegistry;
use App\Modules\Core\Access\Scope\ScopeContext;
use App\Modules\Core\Access\Scope\ScopeContextHolder;
use App\Modules\Core\Organization\Models\Company;
use App\Modules\Core\Organization\Models\Location;
use App\Modules\Core\Settings\Services\SettingService;
use App\Modules\Masters\Models\ChargeChart;
use App\Modules\Masters\Models\Item;
use App\Modules\Masters\Models\MetalRate;
use App\Modules\Masters\Models\Party;
use App\Modules\Masters\Models\Purity;
use App\Modules\Masters\Models\Stone;
use App\Modules\Masters\Models\TaxCode;
use App\Modules\Masters\Services\MetalRateService;
use App\Modules\Masters\Services\TaxCodeService;
use App\Support\Decimal\DecimalMath;
use App\Support\Exceptions\ApiException;
use Illuminate\Support\Carbon;

/**
 * Orchestrates server-side calculation previews by resolving dated settings,
 * effective tax codes, metal rates, charge charts, stones, and state codes
 * under the caller's scope and permissions before delegating math to
 * JewelleryCalculationEngine.
 */
final class CalculationPreviewService
{
    public const MODE_RETAIL = 'retail';

    public const MODE_WHOLESALE = 'wholesale';

    public const MODE_RATE_CUT = 'rate_cut';

    public const MODE_KARIGAR_RECONCILIATION = 'karigar_reconciliation';

    public const TIMEZONE = 'Asia/Kolkata';

    public function __construct(
        private readonly JewelleryCalculationEngine $engine,
        private readonly SettingService $settingService,
        private readonly MetalRateService $metalRateService,
        private readonly TaxCodeService $taxCodeService,
        private readonly ScopeContextHolder $scopeContextHolder,
    ) {
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function preview(array $payload, User $actor): array
    {
        $mode = isset($payload['mode']) && is_string($payload['mode'])
            ? $payload['mode']
            : self::MODE_RETAIL;

        $asOfDate = isset($payload['as_of']) && is_string($payload['as_of']) && trim($payload['as_of']) !== ''
            ? Carbon::createFromFormat('Y-m-d', trim($payload['as_of']), self::TIMEZONE)->format('Y-m-d')
            : Carbon::now(self::TIMEZONE)->format('Y-m-d');

        $location = $this->resolveScopedLocation(
            isset($payload['location_id']) ? (int) $payload['location_id'] : null,
        );
        $locationId = $location?->id;

        $result = match ($mode) {
            self::MODE_RETAIL => $this->previewRetail($payload, $actor, $asOfDate, $location),
            self::MODE_WHOLESALE => $this->previewWholesale($payload, $asOfDate, $location),
            self::MODE_RATE_CUT => $this->previewRateCut($payload, $actor, $asOfDate, $locationId),
            self::MODE_KARIGAR_RECONCILIATION => $this->previewKarigarReconciliation($payload, $asOfDate, $locationId),
            default => throw ApiException::unprocessable(
                "Unsupported calculation mode '{$mode}'.",
                'INVALID_CALCULATION_MODE',
                ['mode' => ['Mode must be retail, wholesale, rate_cut, or karigar_reconciliation.']],
            ),
        };

        /** @var array<string, mixed> $filtered */
        $filtered = CostFieldRegistry::filterPayload($result, $actor, 'sales_document');

        return $filtered;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function previewRetail(array $payload, User $actor, string $asOfDate, ?Location $location): array
    {
        $locationId = $location?->id;
        $isInterState = $this->resolveIsInterState($payload, $location);
        $makingBasis = (string) $this->settingService->getValue('billing.making_per_gram_basis', $asOfDate, $locationId);
        $roundOffEnabled = $this->settingService->getValue('billing.round_off_enabled', $asOfDate, $locationId) === true;
        $requireTodayRate = $this->settingService->getValue('billing.require_today_rate', $asOfDate, $locationId) === true;
        $defaultGstRate = (string) $this->settingService->getValue('gst.jewellery_rate', $asOfDate, $locationId);
        $panRequiredAbove = (string) $this->settingService->getValue('pan.required_above', $asOfDate, $locationId);

        /** @var list<array<string, mixed>> $rawLines */
        $rawLines = isset($payload['lines']) && is_array($payload['lines']) ? array_values($payload['lines']) : [];
        $resolvedLines = [];

        foreach ($rawLines as $index => $rawLine) {
            $resolvedLines[] = $this->resolveRetailLineInput(
                rawLine: $rawLine,
                index: $index,
                actor: $actor,
                asOfDate: $asOfDate,
                locationId: $locationId,
                requireTodayRate: $requireTodayRate,
                defaultGstRate: $defaultGstRate,
            );
        }

        /** @var list<array<string, mixed>> $rawOldGold */
        $rawOldGold = isset($payload['old_gold_lines']) && is_array($payload['old_gold_lines'])
            ? array_values($payload['old_gold_lines'])
            : [];
        $resolvedOldGold = [];

        foreach ($rawOldGold as $index => $rawLine) {
            $resolvedOldGold[] = $this->resolveOldGoldLineInput(
                rawLine: $rawLine,
                index: $index,
                actor: $actor,
                asOfDate: $asOfDate,
                locationId: $locationId,
                requireTodayRate: $requireTodayRate,
            );
        }

        $calculated = $this->engine->calculateRetailInvoice(
            lines: $resolvedLines,
            oldGoldLines: $resolvedOldGold,
            isInterState: $isInterState,
            makingPerGramBasis: $makingBasis,
            roundOffEnabled: $roundOffEnabled,
            panRequiredAbove: $panRequiredAbove,
        );

        return [
            'mode' => self::MODE_RETAIL,
            'as_of' => $asOfDate,
            'location_id' => $locationId,
            'is_inter_state' => $isInterState,
            'tax_supply_type' => $isInterState ? 'inter_state' : 'intra_state',
            'settings' => [
                'making_per_gram_basis' => $makingBasis,
                'round_off_enabled' => $roundOffEnabled,
                'require_today_rate' => $requireTodayRate,
                'gst_jewellery_rate' => $defaultGstRate,
                'pan_required_above' => $panRequiredAbove,
            ],
            'lines' => $calculated['lines'],
            'old_gold_lines' => $calculated['old_gold_lines'],
            'totals' => $calculated['totals'],
        ];
    }

    /**
     * @param  array<string, mixed>  $rawLine
     * @return array<string, mixed>
     */
    private function resolveRetailLineInput(
        array $rawLine,
        int $index,
        User $actor,
        string $asOfDate,
        ?int $locationId,
        bool $requireTodayRate,
        string $defaultGstRate,
    ): array {
        $item = null;
        if (isset($rawLine['item_id'])) {
            $item = Item::query()
                ->with(['category.taxCode', 'defaultMakingChart'])
                ->findOrFail((int) $rawLine['item_id']);
        }

        $purity = null;
        $purityPercent = isset($rawLine['purity_percent']) && is_string($rawLine['purity_percent'])
            ? $rawLine['purity_percent']
            : null;
        if (isset($rawLine['purity_id'])) {
            $purity = Purity::query()->findOrFail((int) $rawLine['purity_id']);
            $purityPercent = $purity->percent;
        }

        if ($purityPercent === null || $purityPercent === '') {
            throw ApiException::unprocessable(
                'Each line requires either purity_id or purity_percent.',
                'VALIDATION_ERROR',
                ["lines.{$index}.purity_percent" => ['Provide purity_id or purity_percent.']],
            );
        }

        $resolvedRate = $this->resolveMetalRate(
            purity: $purity,
            explicitRate: isset($rawLine['rate']) && is_string($rawLine['rate']) ? $rawLine['rate'] : null,
            rateColumn: 'sale_rate',
            fieldPath: "lines.{$index}.rate",
            actor: $actor,
            asOfDate: $asOfDate,
            locationId: $locationId,
            requireTodayRate: $requireTodayRate,
        );

        $stones = $this->resolveStones(
            isset($rawLine['stones']) && is_array($rawLine['stones']) ? array_values($rawLine['stones']) : [],
        );

        // Compute preliminary net weight to match charge chart weight slabs accurately.
        $tempWeights = $this->engine->calculateWeights(
            grossWtStr: (string) ($rawLine['gross_wt'] ?? '0.000'),
            purityPercentStr: $purityPercent,
            stones: $stones,
            stoneCaratsOverride: isset($rawLine['stone_carats']) && is_string($rawLine['stone_carats']) ? $rawLine['stone_carats'] : null,
            stoneWtOverride: isset($rawLine['stone_wt']) && is_string($rawLine['stone_wt']) ? $rawLine['stone_wt'] : null,
            otherWtStr: isset($rawLine['other_wt']) && is_string($rawLine['other_wt']) ? $rawLine['other_wt'] : null,
            stoneAmountOverride: isset($rawLine['stone_amount']) && is_string($rawLine['stone_amount']) ? $rawLine['stone_amount'] : null,
            stoneRateOverride: isset($rawLine['stone_rate']) && is_string($rawLine['stone_rate']) ? $rawLine['stone_rate'] : null,
        );

        $chargeChart = null;
        if (isset($rawLine['charge_chart_id'])) {
            $chargeChart = ChargeChart::query()->findOrFail((int) $rawLine['charge_chart_id']);
        } elseif ($item?->defaultMakingChart !== null && $item->defaultMakingChart->is_active) {
            $chargeChart = $item->defaultMakingChart;
        }

        $chartRule = $chargeChart !== null
            ? $this->engine->resolveChargeChartRule($chargeChart->rules, $tempWeights['net_wt']->value())
            : null;

        $makingType = isset($rawLine['making_type']) && is_string($rawLine['making_type']) && $rawLine['making_type'] !== ''
            ? $rawLine['making_type']
            : ($chartRule['making_type'] ?? JewelleryCalculationEngine::MAKING_FIXED);

        $makingValue = isset($rawLine['making_value']) && is_string($rawLine['making_value']) && $rawLine['making_value'] !== ''
            ? $rawLine['making_value']
            : ($chartRule['making_value'] ?? '0.00');

        $wastagePercent = isset($rawLine['wastage_percent']) && is_string($rawLine['wastage_percent']) && $rawLine['wastage_percent'] !== ''
            ? $rawLine['wastage_percent']
            : ($chartRule['wastage_percent'] ?? '0.000');

        $taxCodeId = null;
        $taxRate = $defaultGstRate;
        if (isset($rawLine['tax_rate']) && is_string($rawLine['tax_rate']) && $rawLine['tax_rate'] !== '') {
            $taxRate = $rawLine['tax_rate'];
        } elseif (isset($rawLine['tax_code_id'])) {
            $taxCode = TaxCode::query()->findOrFail((int) $rawLine['tax_code_id']);
            $effective = $this->taxCodeService->resolveEffective($taxCode->code, $asOfDate) ?? $taxCode;
            $taxCodeId = $effective->id;
            $taxRate = $effective->rate;
        } elseif (isset($rawLine['tax_code']) && is_string($rawLine['tax_code']) && trim($rawLine['tax_code']) !== '') {
            $effective = $this->taxCodeService->resolveEffective($rawLine['tax_code'], $asOfDate);
            if ($effective !== null) {
                $taxCodeId = $effective->id;
                $taxRate = $effective->rate;
            }
        } elseif ($item?->category->taxCode !== null) {
            $effective = $this->taxCodeService->resolveEffective($item->category->taxCode->code, $asOfDate)
                ?? $item->category->taxCode;
            $taxCodeId = $effective->id;
            $taxRate = $effective->rate;
        }

        return [
            'item_id' => $item?->id,
            'purity_id' => $purity?->id,
            'charge_chart_id' => $chargeChart?->id,
            'tax_code_id' => $taxCodeId,
            'hsn_code' => isset($rawLine['hsn_code']) && is_string($rawLine['hsn_code'])
                ? $rawLine['hsn_code']
                : $item?->category->hsn_code,
            'pcs' => isset($rawLine['pcs']) ? (int) $rawLine['pcs'] : 1,
            'gross_wt' => (string) ($rawLine['gross_wt'] ?? '0.000'),
            'stone_carats' => isset($rawLine['stone_carats']) && is_string($rawLine['stone_carats']) ? $rawLine['stone_carats'] : null,
            'stone_wt' => isset($rawLine['stone_wt']) && is_string($rawLine['stone_wt']) ? $rawLine['stone_wt'] : null,
            'other_wt' => isset($rawLine['other_wt']) && is_string($rawLine['other_wt']) ? $rawLine['other_wt'] : null,
            'purity_percent' => $purityPercent,
            'rate' => $resolvedRate['rate'],
            'rate_source' => $resolvedRate['source'],
            'rate_is_today' => $resolvedRate['is_today'],
            'wastage_percent' => $wastagePercent,
            'making_type' => $makingType,
            'making_value' => $makingValue,
            'stones' => $stones,
            'stone_amount' => isset($rawLine['stone_amount']) && is_string($rawLine['stone_amount']) ? $rawLine['stone_amount'] : null,
            'stone_rate' => isset($rawLine['stone_rate']) && is_string($rawLine['stone_rate']) ? $rawLine['stone_rate'] : null,
            'other_amount' => isset($rawLine['other_amount']) && is_string($rawLine['other_amount']) ? $rawLine['other_amount'] : '0.00',
            'discount' => isset($rawLine['discount']) && is_string($rawLine['discount']) ? $rawLine['discount'] : '0.00',
            'tax_rate' => $taxRate,
        ];
    }

    /**
     * @param  array<string, mixed>  $rawLine
     * @return array<string, mixed>
     */
    private function resolveOldGoldLineInput(
        array $rawLine,
        int $index,
        User $actor,
        string $asOfDate,
        ?int $locationId,
        bool $requireTodayRate,
    ): array {
        $purity = null;
        if (isset($rawLine['purity_id'])) {
            $purity = Purity::query()->findOrFail((int) $rawLine['purity_id']);
        }

        $testedPurity = isset($rawLine['tested_purity']) && is_string($rawLine['tested_purity'])
            ? $rawLine['tested_purity']
            : $purity?->percent;

        if ($testedPurity === null || $testedPurity === '') {
            throw ApiException::unprocessable(
                'Each old gold line requires tested_purity or purity_id.',
                'VALIDATION_ERROR',
                ["old_gold_lines.{$index}.tested_purity" => ['Provide tested_purity or purity_id.']],
            );
        }

        $resolvedRate = $this->resolveMetalRate(
            purity: $purity,
            explicitRate: isset($rawLine['buy_rate']) && is_string($rawLine['buy_rate']) ? $rawLine['buy_rate'] : null,
            rateColumn: 'buy_rate',
            fieldPath: "old_gold_lines.{$index}.buy_rate",
            actor: $actor,
            asOfDate: $asOfDate,
            locationId: $locationId,
            requireTodayRate: $requireTodayRate,
        );

        return [
            'purity_id' => $purity?->id,
            'net_wt' => (string) ($rawLine['net_wt'] ?? '0.000'),
            'tested_purity' => $testedPurity,
            'buy_rate' => $resolvedRate['rate'],
            'rate_source' => $resolvedRate['source'],
            'rate_is_today' => $resolvedRate['is_today'],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function previewWholesale(array $payload, string $asOfDate, ?Location $location): array
    {
        $locationId = $location?->id;
        $isInterState = $this->resolveIsInterState($payload, $location);
        $unfixedMetalTaxMode = (string) $this->settingService->getValue('wholesale.unfixed_metal_tax_mode', $asOfDate, $locationId);
        $defaultJobWorkRate = (string) $this->settingService->getValue('gst.job_work_rate', $asOfDate, $locationId);

        /** @var list<array<string, mixed>> $rawLines */
        $rawLines = isset($payload['lines']) && is_array($payload['lines']) ? array_values($payload['lines']) : [];
        $resolvedLines = [];

        foreach ($rawLines as $index => $rawLine) {
            $purityPercent = isset($rawLine['purity_percent']) && is_string($rawLine['purity_percent'])
                ? $rawLine['purity_percent']
                : null;
            $purityId = isset($rawLine['purity_id']) ? (int) $rawLine['purity_id'] : null;
            if ($purityId !== null) {
                $purity = Purity::query()->findOrFail($purityId);
                $purityPercent = $purity->percent;
            }

            if ($purityPercent === null || $purityPercent === '') {
                throw ApiException::unprocessable(
                    'Each wholesale line requires purity_id or purity_percent.',
                    'VALIDATION_ERROR',
                    ["lines.{$index}.purity_percent" => ['Provide purity_id or purity_percent.']],
                );
            }

            $taxRate = isset($rawLine['tax_rate']) && is_string($rawLine['tax_rate']) && $rawLine['tax_rate'] !== ''
                ? $rawLine['tax_rate']
                : ($unfixedMetalTaxMode === 'on_invoice' ? $defaultJobWorkRate : '0.000');

            $resolvedLines[] = [
                'item_id' => isset($rawLine['item_id']) ? (int) $rawLine['item_id'] : null,
                'purity_id' => $purityId,
                'net_wt' => (string) ($rawLine['net_wt'] ?? '0.000'),
                'purity_percent' => $purityPercent,
                'wastage_percent' => isset($rawLine['wastage_percent']) && is_string($rawLine['wastage_percent'])
                    ? $rawLine['wastage_percent']
                    : '0.000',
                'labour_rate' => isset($rawLine['labour_rate']) && is_string($rawLine['labour_rate'])
                    ? $rawLine['labour_rate']
                    : '0.00',
                'tax_rate' => $taxRate,
            ];
        }

        $calculated = $this->engine->calculateWholesaleInvoice($resolvedLines, $isInterState, $unfixedMetalTaxMode);

        return [
            'mode' => self::MODE_WHOLESALE,
            'as_of' => $asOfDate,
            'location_id' => $locationId,
            'is_inter_state' => $isInterState,
            'tax_supply_type' => $isInterState ? 'inter_state' : 'intra_state',
            ...$calculated,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function previewRateCut(array $payload, User $actor, string $asOfDate, ?int $locationId): array
    {
        /** @var array<string, mixed> $rateCut */
        $rateCut = isset($payload['rate_cut']) && is_array($payload['rate_cut']) ? $payload['rate_cut'] : [];
        $purity = isset($rateCut['purity_id']) ? Purity::query()->findOrFail((int) $rateCut['purity_id']) : null;
        $requireTodayRate = $this->settingService->getValue('billing.require_today_rate', $asOfDate, $locationId) === true;

        $resolvedRate = $this->resolveMetalRate(
            purity: $purity,
            explicitRate: isset($rateCut['rate']) && is_string($rateCut['rate']) ? $rateCut['rate'] : null,
            rateColumn: 'sale_rate',
            fieldPath: 'rate_cut.rate',
            actor: $actor,
            asOfDate: $asOfDate,
            locationId: $locationId,
            requireTodayRate: $requireTodayRate,
        );

        $calculated = $this->engine->calculateRateCut(
            cutFineWt: (string) ($rateCut['fine_wt'] ?? '0.000'),
            rate: $resolvedRate['rate'],
            openingMetalBalance: isset($rateCut['opening_metal_balance']) && is_string($rateCut['opening_metal_balance'])
                ? $rateCut['opening_metal_balance']
                : null,
        );

        return [
            'mode' => self::MODE_RATE_CUT,
            'as_of' => $asOfDate,
            'location_id' => $locationId,
            'rate_source' => $resolvedRate['source'],
            'rate_is_today' => $resolvedRate['is_today'],
            ...$calculated,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function previewKarigarReconciliation(array $payload, string $asOfDate, ?int $locationId): array
    {
        /** @var array<string, mixed> $rec */
        $rec = isset($payload['reconciliation']) && is_array($payload['reconciliation']) ? $payload['reconciliation'] : [];
        $lossBasis = (string) $this->settingService->getValue('karigar.loss_basis', $asOfDate, $locationId);

        $allowedLossPercent = isset($rec['allowed_loss_percent']) && is_string($rec['allowed_loss_percent'])
            ? $rec['allowed_loss_percent']
            : null;

        if ($allowedLossPercent === null && isset($rec['item_id'])) {
            $item = Item::query()->with('category')->findOrFail((int) $rec['item_id']);
            $allowedLossPercent = $item->category->allowed_loss_percent;
        }

        /** @var array{fine_wt?: string, net_wt?: string, purity_percent?: string} $issued */
        $issued = is_array($rec['issued'] ?? null) ? $rec['issued'] : [];
        /** @var array{fine_wt?: string, net_wt?: string, purity_percent?: string} $finished */
        $finished = is_array($rec['finished'] ?? null) ? $rec['finished'] : [];
        /** @var array{fine_wt?: string, net_wt?: string, purity_percent?: string} $returned */
        $returned = is_array($rec['returned'] ?? null) ? $rec['returned'] : [];
        /** @var array{fine_wt?: string, net_wt?: string, purity_percent?: string} $scrap */
        $scrap = is_array($rec['scrap'] ?? null) ? $rec['scrap'] : [];

        $calculated = $this->engine->calculateKarigarReconciliation(
            issued: $issued,
            finished: $finished,
            returned: $returned,
            scrap: $scrap,
            allowedLossPercent: $allowedLossPercent ?? '0.000',
            lossBasis: $lossBasis,
        );

        return [
            'mode' => self::MODE_KARIGAR_RECONCILIATION,
            'as_of' => $asOfDate,
            'location_id' => $locationId,
            ...$calculated,
        ];
    }

    /**
     * Resolve rate from MetalRateService (location override -> company fallback).
     * If purity_id is supplied AND explicit rate differs from effective master rate, requires `price.override`.
     *
     * @return array{rate: string, source: 'location'|'company'|'override', is_today: bool|null}
     */
    private function resolveMetalRate(
        ?Purity $purity,
        ?string $explicitRate,
        string $rateColumn,
        string $fieldPath,
        User $actor,
        string $asOfDate,
        ?int $locationId,
        bool $requireTodayRate,
    ): array {
        $hasExplicit = $explicitRate !== null && trim($explicitRate) !== '';

        if ($purity === null) {
            if (! $hasExplicit) {
                throw ApiException::unprocessable(
                    "Provide either purity_id or an explicit rate for '{$fieldPath}'.",
                    'VALIDATION_ERROR',
                    [$fieldPath => ['Provide a rate or a valid purity_id.']],
                );
            }

            return [
                'rate' => DecimalMath::roundHalfUp($explicitRate, 2),
                'source' => 'override',
                'is_today' => null,
            ];
        }

        $targetIst = Carbon::createFromFormat('Y-m-d', $asOfDate, self::TIMEZONE);
        $endOfDayUtc = $targetIst->copy()->endOfDay()->utc();
        $masterRate = $this->metalRateService->resolveEffective($purity->id, $locationId, $endOfDayUtc);

        $isToday = false;
        if ($masterRate instanceof MetalRate) {
            $effectiveIst = $masterRate->effective_at->copy()->timezone(self::TIMEZONE);
            $isToday = $effectiveIst->betweenIncluded(
                $targetIst->copy()->startOfDay(),
                $targetIst->copy()->endOfDay(),
            );
        }

        if ($hasExplicit) {
            $normalizedOverride = DecimalMath::roundHalfUp($explicitRate, 2);

            if ($masterRate instanceof MetalRate) {
                $effectiveValue = $rateColumn === 'buy_rate' ? $masterRate->buy_rate : $masterRate->sale_rate;
                if (DecimalMath::cmp($normalizedOverride, $effectiveValue, 2) === 0) {
                    return [
                        'rate' => $effectiveValue,
                        'source' => $masterRate->location_id !== null ? 'location' : 'company',
                        'is_today' => $isToday,
                    ];
                }
            }

            if (! $actor->can('price.override')) {
                throw ApiException::forbidden(
                    'Overriding the daily metal rate requires the price.override permission.',
                    'PRICE_OVERRIDE_FORBIDDEN',
                );
            }

            return [
                'rate' => $normalizedOverride,
                'source' => 'override',
                'is_today' => $masterRate instanceof MetalRate ? $isToday : null,
            ];
        }

        if (! $masterRate instanceof MetalRate) {
            throw ApiException::unprocessable(
                "No metal rate is configured for {$purity->name}. Please enter today's rate before calculating.",
                $requireTodayRate ? 'MISSING_TODAY_RATE' : 'MISSING_RATE',
                [$fieldPath => ["No rate found for purity '{$purity->name}' as of {$asOfDate}."]],
            );
        }

        if ($requireTodayRate && ! $isToday) {
            throw ApiException::unprocessable(
                "Today's metal rate for {$purity->name} has not been entered for {$asOfDate}.",
                'MISSING_TODAY_RATE',
                [$fieldPath => ["Today's rate is missing for purity '{$purity->name}' on {$asOfDate}."]],
            );
        }

        return [
            'rate' => $rateColumn === 'buy_rate' ? $masterRate->buy_rate : $masterRate->sale_rate,
            'source' => $masterRate->location_id !== null ? 'location' : 'company',
            'is_today' => $isToday,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rawStones
     * @return list<array<string, mixed>>
     */
    private function resolveStones(array $rawStones): array
    {
        $resolved = [];
        foreach ($rawStones as $rawStone) {
            $stoneModel = isset($rawStone['stone_id'])
                ? Stone::query()->findOrFail((int) $rawStone['stone_id'])
                : null;

            $resolved[] = [
                'stone_id' => $stoneModel?->id,
                'unit' => isset($rawStone['unit']) && is_string($rawStone['unit'])
                    ? $rawStone['unit']
                    : ($stoneModel->unit ?? 'carat'),
                'carats' => isset($rawStone['carats']) && is_string($rawStone['carats']) ? $rawStone['carats'] : '0.000',
                'weight_grams' => isset($rawStone['weight_grams']) && is_string($rawStone['weight_grams']) ? $rawStone['weight_grams'] : '0.000',
                'qty' => isset($rawStone['qty']) ? (int) $rawStone['qty'] : 1,
                'rate' => isset($rawStone['rate']) && is_string($rawStone['rate'])
                    ? $rawStone['rate']
                    : ($stoneModel->rate ?? '0.00'),
                'amount' => isset($rawStone['amount']) && is_string($rawStone['amount']) ? $rawStone['amount'] : null,
            ];
        }

        return $resolved;
    }

    private function resolveScopedLocation(?int $requestedLocationId): ?Location
    {
        $context = $this->scopeContextHolder->current();
        if (! $context instanceof ScopeContext) {
            if ($requestedLocationId !== null) {
                throw ApiException::notFound('Location not found.');
            }

            return null;
        }

        $targetLocationId = $requestedLocationId ?? $context->activeLocationId;
        if ($targetLocationId === null) {
            return null;
        }

        $allowedLocationIds = array_values(array_unique(
            array_map(static fn (array $pair): int => $pair['location_id'], $context->allowedPairs),
        ));

        if (! in_array($targetLocationId, $allowedLocationIds, true)) {
            throw ApiException::notFound('Location not found.');
        }

        return Location::query()->findOrFail($targetLocationId);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolveIsInterState(array $payload, ?Location $location): bool
    {
        if (array_key_exists('is_inter_state', $payload) && is_bool($payload['is_inter_state'])) {
            return $payload['is_inter_state'];
        }

        $supplierState = $location !== null
            ? $location->state_code
            : Company::query()->value('state_code');
        $placeOfSupply = isset($payload['place_of_supply_state_code']) && is_string($payload['place_of_supply_state_code'])
            ? trim($payload['place_of_supply_state_code'])
            : null;

        if ($placeOfSupply === null && isset($payload['party_id'])) {
            $party = Party::query()->find((int) $payload['party_id']);
            $placeOfSupply = $party?->state_code;
        }

        if ($supplierState === null || $supplierState === '' || $placeOfSupply === null || $placeOfSupply === '') {
            return false;
        }

        return strtoupper(trim((string) $supplierState)) !== strtoupper(trim($placeOfSupply));
    }
}
