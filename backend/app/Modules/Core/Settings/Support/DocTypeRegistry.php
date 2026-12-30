<?php

declare(strict_types=1);

namespace App\Modules\Core\Settings\Support;

use App\Support\Exceptions\ApiException;

/**
 * Supported document types for sequential number series (docs/06-configuration.md).
 *
 * @phpstan-type DocTypeDefinition array{
 *     key: string,
 *     label: string,
 *     default_prefix_stem: string,
 *     is_gst_document: bool
 * }
 */
final class DocTypeRegistry
{
    public const GST_MAX_NUMBER_LENGTH = 16;

    /**
     * @var list<DocTypeDefinition>
     */
    private const DEFINITIONS = [
        ['key' => 'sales_invoice', 'label' => 'Sales Invoice', 'default_prefix_stem' => 'SI', 'is_gst_document' => true],
        ['key' => 'sales_return', 'label' => 'Sales Return / Credit Note', 'default_prefix_stem' => 'SR', 'is_gst_document' => true],
        ['key' => 'wholesale_invoice', 'label' => 'Wholesale Invoice', 'default_prefix_stem' => 'WI', 'is_gst_document' => true],
        ['key' => 'purchase_bill', 'label' => 'Purchase Bill', 'default_prefix_stem' => 'PB', 'is_gst_document' => true],
        ['key' => 'estimate', 'label' => 'Estimate / Quotation', 'default_prefix_stem' => 'EST', 'is_gst_document' => false],
        ['key' => 'sales_order', 'label' => 'Sales Order', 'default_prefix_stem' => 'SO', 'is_gst_document' => false],
        ['key' => 'approval_issue', 'label' => 'Approval Issue', 'default_prefix_stem' => 'AP', 'is_gst_document' => false],
        ['key' => 'purchase_order', 'label' => 'Purchase Order', 'default_prefix_stem' => 'PO', 'is_gst_document' => false],
        ['key' => 'stock_transfer', 'label' => 'Stock Transfer', 'default_prefix_stem' => 'ST', 'is_gst_document' => false],
        ['key' => 'job_card', 'label' => 'Job Card', 'default_prefix_stem' => 'JC', 'is_gst_document' => false],
        ['key' => 'voucher', 'label' => 'Accounting Voucher', 'default_prefix_stem' => 'JV', 'is_gst_document' => false],
        ['key' => 'old_gold_purchase', 'label' => 'Old Gold Purchase', 'default_prefix_stem' => 'OG', 'is_gst_document' => false],
        ['key' => 'repair_job', 'label' => 'Repair Job', 'default_prefix_stem' => 'RP', 'is_gst_document' => false],
    ];

    /**
     * @return list<DocTypeDefinition>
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
     * @return DocTypeDefinition|null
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
     * @return DocTypeDefinition
     */
    public static function getOrFail(string $key): array
    {
        $definition = self::find($key);
        if ($definition === null) {
            throw ApiException::unprocessable(
                "Unknown document type: {$key}.",
                'NUMBER_SERIES_UNKNOWN_DOC_TYPE',
                ['doc_type' => ["Document type '{$key}' is not supported."]],
            );
        }

        return $definition;
    }

    public static function isGstDocument(string $key): bool
    {
        $definition = self::find($key);

        return $definition['is_gst_document'] ?? false;
    }

    public static function label(string $key): string
    {
        $definition = self::find($key);

        return $definition['label'] ?? $key;
    }
}
