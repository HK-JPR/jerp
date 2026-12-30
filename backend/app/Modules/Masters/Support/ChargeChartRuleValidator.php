<?php

declare(strict_types=1);

namespace App\Modules\Masters\Support;

use App\Support\Exceptions\ApiException;

/**
 * Pure decimal-safe validator for charge chart JSON rules (docs/04-data-model.md, docs/07-jewellery-rules.md).
 * Rejects floating-point and integer inputs for money, weight, and percent values.
 */
final class ChargeChartRuleValidator
{
    /**
     * @var list<string>
     */
    public const MAKING_TYPES = [
        'per_gram',
        'per_piece',
        'percent_of_metal',
        'fixed',
    ];

    /**
     * @param  array<string, mixed>  $rules
     * @return array{
     *     making_type: string,
     *     making_value: string,
     *     wastage_percent: string,
     *     slabs: list<array{
     *         min_wt: string,
     *         max_wt: string|null,
     *         making_type: string,
     *         making_value: string,
     *         wastage_percent: string
     *     }>
     * }
     */
    public static function validate(array $rules): array
    {
        $errors = [];

        $makingType = self::validateMakingType($rules['making_type'] ?? null, 'rules.making_type', $errors);
        $makingValue = self::validateDecimal($rules['making_value'] ?? null, 2, '0.00', null, 'rules.making_value', $errors);
        $wastagePercent = self::validateDecimal($rules['wastage_percent'] ?? '0.000', 3, '0.000', '100.000', 'rules.wastage_percent', $errors);

        $rawSlabs = $rules['slabs'] ?? [];
        $slabs = [];

        if (! is_array($rawSlabs) || ! array_is_list($rawSlabs)) {
            $errors['rules.slabs'][] = 'Slabs must be a list.';
        } else {
            foreach ($rawSlabs as $index => $slab) {
                if (! is_array($slab)) {
                    $errors["rules.slabs.{$index}"][] = 'Each slab must be an object.';

                    continue;
                }

                $minWt = self::validateDecimal($slab['min_wt'] ?? null, 3, '0.000', null, "rules.slabs.{$index}.min_wt", $errors);
                $maxWtRaw = $slab['max_wt'] ?? null;
                $maxWt = $maxWtRaw === null || $maxWtRaw === ''
                    ? null
                    : self::validateDecimal($maxWtRaw, 3, '0.000', null, "rules.slabs.{$index}.max_wt", $errors);

                if ($minWt !== null && $maxWt !== null && bccomp($minWt, $maxWt, 3) > 0) {
                    $errors["rules.slabs.{$index}.max_wt"][] = 'Slab max weight must be greater than or equal to min weight.';
                }

                $slabMakingType = self::validateMakingType($slab['making_type'] ?? null, "rules.slabs.{$index}.making_type", $errors);
                $slabMakingValue = self::validateDecimal($slab['making_value'] ?? null, 2, '0.00', null, "rules.slabs.{$index}.making_value", $errors);
                $slabWastage = self::validateDecimal($slab['wastage_percent'] ?? '0.000', 3, '0.000', '100.000', "rules.slabs.{$index}.wastage_percent", $errors);

                if ($minWt !== null && $slabMakingType !== null && $slabMakingValue !== null && $slabWastage !== null) {
                    $slabs[] = [
                        'min_wt' => $minWt,
                        'max_wt' => $maxWt,
                        'making_type' => $slabMakingType,
                        'making_value' => $slabMakingValue,
                        'wastage_percent' => $slabWastage,
                    ];
                }
            }

            if ($slabs !== []) {
                self::checkSlabOverlaps($slabs, $errors);
            }
        }

        if ($errors !== []) {
            throw ApiException::unprocessable(
                'Charge chart rules validation failed.',
                'CHARGE_CHART_INVALID_RULES',
                $errors,
            );
        }

        return [
            'making_type' => (string) $makingType,
            'making_value' => (string) $makingValue,
            'wastage_percent' => (string) $wastagePercent,
            'slabs' => $slabs,
        ];
    }

    /**
     * @param  list<array{min_wt: string, max_wt: string|null, making_type: string, making_value: string, wastage_percent: string}>  $slabs
     * @param  array<string, list<string>>  $errors
     */
    private static function checkSlabOverlaps(array $slabs, array &$errors): void
    {
        $sorted = $slabs;
        usort($sorted, static fn (array $a, array $b): int => bccomp($a['min_wt'], $b['min_wt'], 3));

        for ($i = 1, $count = count($sorted); $i < $count; $i++) {
            $prev = $sorted[$i - 1];
            $curr = $sorted[$i];

            if ($prev['max_wt'] === null || bccomp($curr['min_wt'], $prev['max_wt'], 3) < 0) {
                $errors['rules.slabs'][] = 'Weight slabs must not overlap.';

                return;
            }
        }
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    private static function validateMakingType(mixed $value, string $path, array &$errors): ?string
    {
        if (! is_string($value) || ! in_array($value, self::MAKING_TYPES, true)) {
            $allowed = implode(', ', self::MAKING_TYPES);
            $errors[$path][] = "Making type must be one of: {$allowed}.";

            return null;
        }

        return $value;
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    private static function validateDecimal(
        mixed $value,
        int $scale,
        ?string $min,
        ?string $max,
        string $path,
        array &$errors,
    ): ?string {
        if (! is_string($value)) {
            $errors[$path][] = 'Value must be provided as a decimal string (no floats).';

            return null;
        }

        $trimmed = trim($value);
        if (preg_match('/^-?\d+(?:\.\d+)?$/', $trimmed) !== 1) {
            $errors[$path][] = 'Value must contain digits and an optional decimal point.';

            return null;
        }

        $fraction = str_contains($trimmed, '.') ? explode('.', $trimmed, 2)[1] : '';
        if (strlen($fraction) > $scale) {
            $errors[$path][] = "Value allows at most {$scale} decimal places.";

            return null;
        }

        $normalized = bcadd($trimmed, '0', $scale);

        if ($min !== null && bccomp($normalized, $min, $scale) < 0) {
            $errors[$path][] = "Value must be at least {$min}.";

            return null;
        }

        if ($max !== null && bccomp($normalized, $max, $scale) > 0) {
            $errors[$path][] = "Value must be at most {$max}.";

            return null;
        }

        return $normalized;
    }
}
