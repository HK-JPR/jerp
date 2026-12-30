<?php

declare(strict_types=1);

namespace App\Modules\Core\Documents\Support;

use App\Modules\Core\Settings\Support\DocTypeRegistry;
use App\Support\Exceptions\ApiException;

/**
 * Single source of truth for workflow document types, allowed effects, operators,
 * required post/cancel effects, and typed condition-field whitelists (docs/06-configuration.md).
 *
 * @phpstan-type ConditionField array{
 *     key: string,
 *     label: string,
 *     type: 'decimal'|'boolean'|'string',
 *     scale?: int
 * }
 * @phpstan-type WorkflowDocTypeSpec array{
 *     key: string,
 *     label: string,
 *     module: string,
 *     approve_permission: string|null,
 *     required_post_effects: list<string>,
 *     condition_fields: list<ConditionField>
 * }
 */
final class WorkflowDocTypeRegistry
{
    /**
     * Fixed effects list from docs/06-configuration.md.
     *
     * @var list<string>
     */
    public const EFFECTS = [
        'reserve_stock',
        'release_stock',
        'post_stock',
        'post_accounts',
        'post_metal',
        'print',
        'notify',
    ];

    /**
     * Allowed condition comparison operators from docs/06-configuration.md.
     *
     * @var list<string>
     */
    public const OPERATORS = ['>', '>=', '=', '!=', '<', '<='];

    /**
     * Operators allowed for boolean and string condition fields.
     *
     * @var list<string>
     */
    public const EQUALITY_OPERATORS = ['=', '!='];

    /**
     * @var list<WorkflowDocTypeSpec>
     */
    private const SPECS = [
        [
            'key' => 'sales_invoice',
            'label' => 'Sales Invoice',
            'module' => 'sales',
            'approve_permission' => 'sales.invoice.approve',
            'required_post_effects' => ['post_stock', 'post_accounts'],
            'condition_fields' => [
                ['key' => 'discount_percent', 'label' => 'Discount (%)', 'type' => 'decimal', 'scale' => 2],
                ['key' => 'subtotal', 'label' => 'Subtotal (INR)', 'type' => 'decimal', 'scale' => 2],
                ['key' => 'taxable', 'label' => 'Taxable Amount (INR)', 'type' => 'decimal', 'scale' => 2],
                ['key' => 'total', 'label' => 'Invoice Total (INR)', 'type' => 'decimal', 'scale' => 2],
                ['key' => 'is_backdated', 'label' => 'Is Backdated', 'type' => 'boolean'],
                ['key' => 'has_price_override', 'label' => 'Has Price Override', 'type' => 'boolean'],
            ],
        ],
        [
            'key' => 'sales_return',
            'label' => 'Sales Return / Credit Note',
            'module' => 'sales',
            'approve_permission' => 'sales.return.approve',
            'required_post_effects' => ['post_stock', 'post_accounts'],
            'condition_fields' => [
                ['key' => 'total', 'label' => 'Return Total (INR)', 'type' => 'decimal', 'scale' => 2],
                ['key' => 'is_backdated', 'label' => 'Is Backdated', 'type' => 'boolean'],
            ],
        ],
        [
            'key' => 'wholesale_invoice',
            'label' => 'Wholesale Invoice',
            'module' => 'wholesale',
            'approve_permission' => 'wholesale.invoice.approve',
            'required_post_effects' => ['post_stock', 'post_accounts', 'post_metal'],
            'condition_fields' => [
                ['key' => 'discount_percent', 'label' => 'Discount (%)', 'type' => 'decimal', 'scale' => 2],
                ['key' => 'total', 'label' => 'Invoice Total (INR)', 'type' => 'decimal', 'scale' => 2],
                ['key' => 'fine_wt', 'label' => 'Fine Weight (g)', 'type' => 'decimal', 'scale' => 3],
                ['key' => 'is_backdated', 'label' => 'Is Backdated', 'type' => 'boolean'],
                ['key' => 'is_credit_limit_exceeded', 'label' => 'Credit Limit Exceeded', 'type' => 'boolean'],
            ],
        ],
        [
            'key' => 'purchase_bill',
            'label' => 'Purchase Bill',
            'module' => 'purchase',
            'approve_permission' => 'purchase.bill.approve',
            'required_post_effects' => ['post_stock', 'post_accounts'],
            'condition_fields' => [
                ['key' => 'total', 'label' => 'Bill Total (INR)', 'type' => 'decimal', 'scale' => 2],
                ['key' => 'fine_wt', 'label' => 'Fine Weight (g)', 'type' => 'decimal', 'scale' => 3],
                ['key' => 'is_backdated', 'label' => 'Is Backdated', 'type' => 'boolean'],
            ],
        ],
        [
            'key' => 'old_gold_purchase',
            'label' => 'Old Gold Purchase',
            'module' => 'sales',
            'approve_permission' => 'sales.invoice.approve',
            'required_post_effects' => ['post_stock', 'post_accounts'],
            'condition_fields' => [
                ['key' => 'total', 'label' => 'Purchase Total (INR)', 'type' => 'decimal', 'scale' => 2],
                ['key' => 'gross_wt', 'label' => 'Gross Weight (g)', 'type' => 'decimal', 'scale' => 3],
            ],
        ],
        [
            'key' => 'stock_transfer',
            'label' => 'Stock Transfer',
            'module' => 'inventory',
            'approve_permission' => 'inventory.transfer.approve',
            'required_post_effects' => ['post_stock'],
            'condition_fields' => [
                ['key' => 'total', 'label' => 'Transfer Value (INR)', 'type' => 'decimal', 'scale' => 2],
                ['key' => 'gross_wt', 'label' => 'Gross Weight (g)', 'type' => 'decimal', 'scale' => 3],
                ['key' => 'net_wt', 'label' => 'Net Weight (g)', 'type' => 'decimal', 'scale' => 3],
            ],
        ],
        [
            'key' => 'approval_issue',
            'label' => 'Approval Issue',
            'module' => 'wholesale',
            'approve_permission' => 'wholesale.order.approve',
            'required_post_effects' => ['reserve_stock'],
            'condition_fields' => [
                ['key' => 'total', 'label' => 'Memo Value (INR)', 'type' => 'decimal', 'scale' => 2],
                ['key' => 'gross_wt', 'label' => 'Gross Weight (g)', 'type' => 'decimal', 'scale' => 3],
            ],
        ],
        [
            'key' => 'estimate',
            'label' => 'Estimate / Quotation',
            'module' => 'sales',
            'approve_permission' => null,
            'required_post_effects' => [],
            'condition_fields' => [
                ['key' => 'discount_percent', 'label' => 'Discount (%)', 'type' => 'decimal', 'scale' => 2],
                ['key' => 'total', 'label' => 'Estimate Total (INR)', 'type' => 'decimal', 'scale' => 2],
            ],
        ],
        [
            'key' => 'sales_order',
            'label' => 'Sales Order',
            'module' => 'wholesale',
            'approve_permission' => 'wholesale.order.approve',
            'required_post_effects' => [],
            'condition_fields' => [
                ['key' => 'discount_percent', 'label' => 'Discount (%)', 'type' => 'decimal', 'scale' => 2],
                ['key' => 'total', 'label' => 'Order Total (INR)', 'type' => 'decimal', 'scale' => 2],
            ],
        ],
        [
            'key' => 'purchase_order',
            'label' => 'Purchase Order',
            'module' => 'purchase',
            'approve_permission' => 'purchase.order.approve',
            'required_post_effects' => [],
            'condition_fields' => [
                ['key' => 'total', 'label' => 'Order Total (INR)', 'type' => 'decimal', 'scale' => 2],
            ],
        ],
        [
            'key' => 'job_card',
            'label' => 'Job Card',
            'module' => 'manufacturing',
            'approve_permission' => 'manufacturing.job.approve',
            'required_post_effects' => ['post_metal'],
            'condition_fields' => [
                ['key' => 'loss_percent', 'label' => 'Loss (%)', 'type' => 'decimal', 'scale' => 3],
                ['key' => 'gross_wt', 'label' => 'Gross Weight (g)', 'type' => 'decimal', 'scale' => 3],
                ['key' => 'fine_wt', 'label' => 'Fine Weight (g)', 'type' => 'decimal', 'scale' => 3],
            ],
        ],
        [
            'key' => 'voucher',
            'label' => 'Accounting Voucher',
            'module' => 'accounts',
            'approve_permission' => 'accounts.voucher.approve',
            'required_post_effects' => ['post_accounts'],
            'condition_fields' => [
                ['key' => 'total', 'label' => 'Voucher Amount (INR)', 'type' => 'decimal', 'scale' => 2],
                ['key' => 'is_backdated', 'label' => 'Is Backdated', 'type' => 'boolean'],
            ],
        ],
        [
            'key' => 'repair_job',
            'label' => 'Repair Job',
            'module' => 'sales',
            'approve_permission' => 'sales.invoice.approve',
            'required_post_effects' => [],
            'condition_fields' => [
                ['key' => 'total', 'label' => 'Repair Total (INR)', 'type' => 'decimal', 'scale' => 2],
            ],
        ],
    ];

    /**
     * @return list<WorkflowDocTypeSpec>
     */
    public static function all(): array
    {
        return self::SPECS;
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_column(self::SPECS, 'key');
    }

    /**
     * @return WorkflowDocTypeSpec|null
     */
    public static function find(string $key): ?array
    {
        foreach (self::SPECS as $spec) {
            if ($spec['key'] === $key) {
                return $spec;
            }
        }

        return null;
    }

    /**
     * @return WorkflowDocTypeSpec
     */
    public static function getOrFail(string $key): array
    {
        $spec = self::find($key);
        if ($spec === null) {
            throw ApiException::unprocessable(
                "Unknown workflow document type: {$key}.",
                'WORKFLOW_UNKNOWN_DOC_TYPE',
                ['doc_type' => ["Document type '{$key}' is not supported for workflows."]],
            );
        }

        return $spec;
    }

    /**
     * @return list<string>
     */
    public static function requiredPostEffects(string $docType): array
    {
        return self::getOrFail($docType)['required_post_effects'];
    }

    public static function approvePermission(string $docType): ?string
    {
        return self::find($docType)['approve_permission'] ?? null;
    }

    public static function label(string $docType): string
    {
        return self::find($docType)['label'] ?? DocTypeRegistry::label($docType);
    }

    /**
     * @return array<string, ConditionField>
     */
    public static function conditionFieldMap(string $docType): array
    {
        $map = [];
        foreach (self::getOrFail($docType)['condition_fields'] as $field) {
            $map[$field['key']] = $field;
        }

        return $map;
    }
}
