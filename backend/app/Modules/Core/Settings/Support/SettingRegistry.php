<?php

declare(strict_types=1);

namespace App\Modules\Core\Settings\Support;

use App\Support\Exceptions\ApiException;

/**
 * Single source of truth for typed, effective-dated settings (docs/06-configuration.md, docs/13-compliance-india.md).
 *
 * @phpstan-type SettingDefinition array{
 *     key: string,
 *     group: string,
 *     label: string,
 *     description: string,
 *     type: 'decimal'|'boolean'|'enum',
 *     default: string|bool,
 *     allow_location_override: bool,
 *     options?: list<string>,
 *     scale?: int,
 *     min?: string,
 *     max?: string,
 *     unit?: string
 * }
 */
final class SettingRegistry
{
    /**
     * @var list<array{key: string, label: string, description: string}>
     */
    public const GROUPS = [
        [
            'key' => 'compliance',
            'label' => 'Compliance & Tax',
            'description' => 'Dated GST rates, cash limits, PAN/PMLA thresholds, and hallmarking rules.',
        ],
        [
            'key' => 'jewellery',
            'label' => 'Jewellery & Billing Rules',
            'description' => 'Rate enforcement, making charge calculation basis, karigar loss, and wholesale tax mode.',
        ],
        [
            'key' => 'modules',
            'label' => 'Modules',
            'description' => 'Switch optional ERP modules on or off. Disabled modules hide menus and return 403.',
        ],
    ];

    /**
     * @var list<SettingDefinition>
     */
    private const DEFINITIONS = [
        // Compliance & Tax (docs/13-compliance-india.md)
        [
            'key' => 'gst.jewellery_rate',
            'group' => 'compliance',
            'label' => 'GST Jewellery Rate (%)',
            'description' => 'GST percentage applied to jewellery sales including making charges on the same sale.',
            'type' => 'decimal',
            'default' => '3.00',
            'allow_location_override' => false,
            'scale' => 2,
            'min' => '0.00',
            'max' => '100.00',
            'unit' => '%',
        ],
        [
            'key' => 'gst.job_work_rate',
            'group' => 'compliance',
            'label' => 'GST Job Work Rate (%)',
            'description' => 'GST percentage applied to job work for a registered business.',
            'type' => 'decimal',
            'default' => '5.00',
            'allow_location_override' => false,
            'scale' => 2,
            'min' => '0.00',
            'max' => '100.00',
            'unit' => '%',
        ],
        [
            'key' => 'cash.receipt_limit',
            'group' => 'compliance',
            'label' => 'Cash Receipt Limit (INR)',
            'description' => 'Block receiving this amount or more in cash per person/day/event.',
            'type' => 'decimal',
            'default' => '200000.00',
            'allow_location_override' => false,
            'scale' => 2,
            'min' => '0.00',
            'unit' => 'INR',
        ],
        [
            'key' => 'cash.require_party_above',
            'group' => 'compliance',
            'label' => 'Require Party Above Cash (INR)',
            'description' => 'Require a party record with mobile number for cash bills above this amount.',
            'type' => 'decimal',
            'default' => '50000.00',
            'allow_location_override' => false,
            'scale' => 2,
            'min' => '0.00',
            'unit' => 'INR',
        ],
        [
            'key' => 'pan.required_above',
            'group' => 'compliance',
            'label' => 'PAN Required Above (INR)',
            'description' => 'Require PAN or prescribed declaration above this transaction amount.',
            'type' => 'decimal',
            'default' => '200000.00',
            'allow_location_override' => false,
            'scale' => 2,
            'min' => '0.00',
            'unit' => 'INR',
        ],
        [
            'key' => 'pmla.cash_threshold',
            'group' => 'compliance',
            'label' => 'PMLA Cash Threshold (INR)',
            'description' => 'Flag cash transactions at or above this amount for KYC and reporting review.',
            'type' => 'decimal',
            'default' => '1000000.00',
            'allow_location_override' => false,
            'scale' => 2,
            'min' => '0.00',
            'unit' => 'INR',
        ],
        [
            'key' => 'huid.required',
            'group' => 'compliance',
            'label' => 'Require HUID Hallmarking',
            'description' => 'Block billing of non-exempt gold tags missing a 6-character HUID at this location.',
            'type' => 'boolean',
            'default' => false,
            'allow_location_override' => true,
        ],

        // Jewellery & Billing Rules (docs/07-jewellery-rules.md)
        [
            'key' => 'billing.require_today_rate',
            'group' => 'jewellery',
            'label' => "Require Today's Metal Rate",
            'description' => "Block retail billing when today's metal rate has not been entered for the location.",
            'type' => 'boolean',
            'default' => true,
            'allow_location_override' => true,
        ],
        [
            'key' => 'billing.making_per_gram_basis',
            'group' => 'jewellery',
            'label' => 'Per-Gram Making Charge Basis',
            'description' => 'Weight basis used for per-gram making charges.',
            'type' => 'enum',
            'default' => 'net',
            'allow_location_override' => false,
            'options' => ['net', 'gross'],
        ],
        [
            'key' => 'billing.round_off_enabled',
            'group' => 'jewellery',
            'label' => 'Enable Invoice Round-Off',
            'description' => 'Round final invoice totals to the nearest rupee and post the difference to round-off.',
            'type' => 'boolean',
            'default' => true,
            'allow_location_override' => false,
        ],
        [
            'key' => 'karigar.loss_basis',
            'group' => 'jewellery',
            'label' => 'Karigar Allowed Loss Basis',
            'description' => 'Weight basis used to compute allowed manufacturing loss for karigars.',
            'type' => 'enum',
            'default' => 'finished',
            'allow_location_override' => false,
            'options' => ['finished', 'issued'],
        ],
        [
            'key' => 'wholesale.unfixed_metal_tax_mode',
            'group' => 'jewellery',
            'label' => 'Unfixed Metal Tax Mode',
            'description' => 'When GST is applied for unfixed wholesale metal transactions.',
            'type' => 'enum',
            'default' => 'on_rate_cut',
            'allow_location_override' => false,
            'options' => ['on_invoice', 'on_rate_cut'],
        ],

        // Optional Modules (docs/06-configuration.md)
        [
            'key' => 'module.masters.enabled',
            'group' => 'modules',
            'label' => 'Masters Module',
            'description' => 'Enable metals, purities, items, designs, parties, and daily metal rates.',
            'type' => 'boolean',
            'default' => true,
            'allow_location_override' => false,
        ],
        [
            'key' => 'module.inventory.enabled',
            'group' => 'modules',
            'label' => 'Inventory Module',
            'description' => 'Enable tags, loose stock, transfers, and physical stock audits.',
            'type' => 'boolean',
            'default' => true,
            'allow_location_override' => false,
        ],
        [
            'key' => 'module.purchase.enabled',
            'group' => 'modules',
            'label' => 'Purchase Module',
            'description' => 'Enable purchase orders and supplier bills.',
            'type' => 'boolean',
            'default' => true,
            'allow_location_override' => false,
        ],
        [
            'key' => 'module.sales.enabled',
            'group' => 'modules',
            'label' => 'Retail Sales Module',
            'description' => 'Enable estimates, retail billing, returns, old gold exchange, and approvals.',
            'type' => 'boolean',
            'default' => true,
            'allow_location_override' => false,
        ],
        [
            'key' => 'module.wholesale.enabled',
            'group' => 'modules',
            'label' => 'Wholesale Module',
            'description' => 'Enable wholesale orders, invoices, metal ledger, and rate cuts.',
            'type' => 'boolean',
            'default' => true,
            'allow_location_override' => false,
        ],
        [
            'key' => 'module.manufacturing.enabled',
            'group' => 'modules',
            'label' => 'Manufacturing Module',
            'description' => 'Enable job cards, karigar issue/receipt, and loss tracking.',
            'type' => 'boolean',
            'default' => true,
            'allow_location_override' => false,
        ],
        [
            'key' => 'module.accounts.enabled',
            'group' => 'modules',
            'label' => 'Accounts Module',
            'description' => 'Enable chart of accounts, vouchers, daybook, and financial statements.',
            'type' => 'boolean',
            'default' => true,
            'allow_location_override' => false,
        ],
        [
            'key' => 'module.reports.enabled',
            'group' => 'modules',
            'label' => 'Reports Module',
            'description' => 'Enable stock, sales, GST, and management reports.',
            'type' => 'boolean',
            'default' => true,
            'allow_location_override' => false,
        ],
        [
            'key' => 'module.designer.enabled',
            'group' => 'modules',
            'label' => 'Invoice & Tag Designer Module',
            'description' => 'Enable invoice/tag template designers and print layout management.',
            'type' => 'boolean',
            'default' => true,
            'allow_location_override' => false,
        ],
    ];

    /**
     * @return list<SettingDefinition>
     */
    public static function all(): array
    {
        return self::DEFINITIONS;
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_column(self::DEFINITIONS, 'key');
    }

    /**
     * @return SettingDefinition|null
     */
    public static function find(string $key): ?array
    {
        foreach (self::DEFINITIONS as $definition) {
            if ($definition['key'] === $key) {
                return $definition;
            }
        }

        return null;
    }

    /**
     * @return SettingDefinition
     */
    public static function getOrFail(string $key): array
    {
        $definition = self::find($key);
        if ($definition === null) {
            throw ApiException::unprocessable(
                "Unknown setting key: {$key}.",
                'SETTING_UNKNOWN_KEY',
                ['key' => ["Setting key '{$key}' is not registered."]],
            );
        }

        return $definition;
    }

    /**
     * Validate and normalize a setting value strictly according to its registry type.
     * Decimal values are always validated and returned as exact decimal strings (never floats).
     */
    public static function normalizeValue(string $key, mixed $rawValue): string|bool
    {
        $definition = self::getOrFail($key);

        return match ($definition['type']) {
            'boolean' => self::normalizeBoolean($key, $rawValue),
            'decimal' => self::normalizeDecimal($key, $rawValue, $definition),
            'enum' => self::normalizeEnum($key, $rawValue, $definition),
        };
    }

    /**
     * @return array<string, mixed>
     */
    public static function toArrayForApi(string $key): array
    {
        $definition = self::getOrFail($key);

        return [
            'key' => $definition['key'],
            'group' => $definition['group'],
            'label' => $definition['label'],
            'description' => $definition['description'],
            'type' => $definition['type'],
            'default' => $definition['default'],
            'allow_location_override' => $definition['allow_location_override'],
            'options' => $definition['options'] ?? null,
            'scale' => $definition['scale'] ?? null,
            'min' => $definition['min'] ?? null,
            'max' => $definition['max'] ?? null,
            'unit' => $definition['unit'] ?? null,
        ];
    }

    private static function normalizeBoolean(string $key, mixed $rawValue): bool
    {
        if (is_bool($rawValue)) {
            return $rawValue;
        }

        if ($rawValue === 1 || $rawValue === 0 || $rawValue === '1' || $rawValue === '0') {
            return $rawValue === 1 || $rawValue === '1';
        }

        throw ApiException::unprocessable(
            "Setting '{$key}' requires a boolean value.",
            'SETTING_INVALID_VALUE',
            ['value' => ["Setting '{$key}' must be true or false."]],
        );
    }

    /**
     * @param  SettingDefinition  $definition
     */
    private static function normalizeDecimal(string $key, mixed $rawValue, array $definition): string
    {
        // Reject floats strictly to satisfy AGENTS.md rule 5 (no floating point for money/rates).
        if (! is_string($rawValue) && ! is_int($rawValue)) {
            throw ApiException::unprocessable(
                "Setting '{$key}' requires a decimal string value.",
                'SETTING_INVALID_VALUE',
                ['value' => ["Setting '{$key}' must be provided as a decimal string."]],
            );
        }

        $trimmed = trim((string) $rawValue);
        if (preg_match('/^-?\d+(?:\.\d+)?$/', $trimmed) !== 1) {
            throw ApiException::unprocessable(
                "Setting '{$key}' must be a valid decimal number string.",
                'SETTING_INVALID_VALUE',
                ['value' => ["Setting '{$key}' must contain digits and an optional decimal point."]],
            );
        }

        $scale = $definition['scale'] ?? 2;
        $fractionalPart = str_contains($trimmed, '.') ? explode('.', $trimmed, 2)[1] : '';
        if (strlen($fractionalPart) > $scale) {
            throw ApiException::unprocessable(
                "Setting '{$key}' allows at most {$scale} decimal places.",
                'SETTING_INVALID_VALUE',
                ['value' => ["Setting '{$key}' supports at most {$scale} decimal places."]],
            );
        }

        $normalized = bcadd($trimmed, '0', $scale);

        if (isset($definition['min']) && bccomp($normalized, $definition['min'], $scale) < 0) {
            throw ApiException::unprocessable(
                "Setting '{$key}' must be at least {$definition['min']}.",
                'SETTING_INVALID_VALUE',
                ['value' => ["Setting '{$key}' must be greater than or equal to {$definition['min']}."]],
            );
        }

        if (isset($definition['max']) && bccomp($normalized, $definition['max'], $scale) > 0) {
            throw ApiException::unprocessable(
                "Setting '{$key}' must be at most {$definition['max']}.",
                'SETTING_INVALID_VALUE',
                ['value' => ["Setting '{$key}' must be less than or equal to {$definition['max']}."]],
            );
        }

        return $normalized;
    }

    /**
     * @param  SettingDefinition  $definition
     */
    private static function normalizeEnum(string $key, mixed $rawValue, array $definition): string
    {
        $options = $definition['options'] ?? [];
        if (! is_string($rawValue) || ! in_array($rawValue, $options, true)) {
            $allowed = implode(', ', $options);

            throw ApiException::unprocessable(
                "Setting '{$key}' must be one of: {$allowed}.",
                'SETTING_INVALID_VALUE',
                ['value' => ["Setting '{$key}' must be one of: {$allowed}."]],
            );
        }

        return $rawValue;
    }
}
