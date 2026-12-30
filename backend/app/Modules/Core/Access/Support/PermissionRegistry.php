<?php

declare(strict_types=1);

namespace App\Modules\Core\Access\Support;

final class PermissionRegistry
{
    public const GUARD = 'web';

    /**
     * Standard actions allowed in `module.entity.action` permissions (docs/05-access-control.md).
     *
     * @var list<string>
     */
    public const ACTIONS = [
        'view',
        'create',
        'edit',
        'cancel',
        'approve',
        'print',
        'export',
        'import',
    ];

    /**
     * Structured module/entity registry.
     *
     * @var list<array{
     *     key: string,
     *     label: string,
     *     entities: list<array{key: string, label: string, actions: list<string>}>
     * }>
     */
    private const MODULES = [
        [
            'key' => 'core',
            'label' => 'Core & Settings',
            'entities' => [
                ['key' => 'core.company', 'label' => 'Company Profile', 'actions' => ['view', 'edit']],
                ['key' => 'core.location', 'label' => 'Locations', 'actions' => ['view', 'create', 'edit']],
                ['key' => 'core.department', 'label' => 'Departments', 'actions' => ['view', 'create', 'edit']],
                ['key' => 'core.user', 'label' => 'Users', 'actions' => ['view', 'create', 'edit']],
                ['key' => 'core.role', 'label' => 'Roles & Permissions', 'actions' => ['view', 'create', 'edit', 'cancel']],
                ['key' => 'core.setting', 'label' => 'Settings', 'actions' => ['view', 'edit']],
                ['key' => 'core.approval', 'label' => 'Approvals Inbox', 'actions' => ['view']],
                ['key' => 'core.audit', 'label' => 'Audit Log', 'actions' => ['view', 'export']],
            ],
        ],
        [
            'key' => 'masters',
            'label' => 'Masters',
            'entities' => [
                ['key' => 'masters.metal', 'label' => 'Metals & Purities', 'actions' => ['view', 'create', 'edit']],
                ['key' => 'masters.item', 'label' => 'Categories & Items', 'actions' => ['view', 'create', 'edit', 'import', 'export']],
                ['key' => 'masters.tax', 'label' => 'Tax Codes', 'actions' => ['view', 'create', 'edit']],
                ['key' => 'masters.payment_mode', 'label' => 'Payment Modes', 'actions' => ['view', 'create', 'edit']],
                ['key' => 'masters.party', 'label' => 'Parties', 'actions' => ['view', 'create', 'edit', 'import', 'export']],
                ['key' => 'masters.rate', 'label' => 'Daily Metal Rates', 'actions' => ['view', 'create', 'edit']],
            ],
        ],
        [
            'key' => 'inventory',
            'label' => 'Inventory',
            'entities' => [
                ['key' => 'inventory.tag', 'label' => 'Tags & Stock', 'actions' => ['view', 'create', 'edit', 'print', 'export', 'import']],
                ['key' => 'inventory.transfer', 'label' => 'Stock Transfers', 'actions' => ['view', 'create', 'edit', 'approve', 'cancel', 'print']],
                ['key' => 'inventory.audit', 'label' => 'Stock Audit', 'actions' => ['view', 'create', 'edit', 'approve']],
            ],
        ],
        [
            'key' => 'purchase',
            'label' => 'Purchase',
            'entities' => [
                ['key' => 'purchase.order', 'label' => 'Purchase Orders', 'actions' => ['view', 'create', 'edit', 'cancel', 'approve', 'print', 'export']],
                ['key' => 'purchase.bill', 'label' => 'Supplier Bills', 'actions' => ['view', 'create', 'edit', 'cancel', 'approve', 'print', 'export']],
            ],
        ],
        [
            'key' => 'sales',
            'label' => 'Retail Sales',
            'entities' => [
                ['key' => 'sales.estimate', 'label' => 'Estimates', 'actions' => ['view', 'create', 'edit', 'cancel', 'print']],
                ['key' => 'sales.invoice', 'label' => 'Sales Invoices', 'actions' => ['view', 'create', 'edit', 'cancel', 'approve', 'print', 'export']],
                ['key' => 'sales.return', 'label' => 'Sales Returns', 'actions' => ['view', 'create', 'edit', 'cancel', 'approve', 'print']],
            ],
        ],
        [
            'key' => 'wholesale',
            'label' => 'Wholesale',
            'entities' => [
                ['key' => 'wholesale.order', 'label' => 'Wholesale Orders', 'actions' => ['view', 'create', 'edit', 'cancel', 'approve', 'print', 'export']],
                ['key' => 'wholesale.invoice', 'label' => 'Wholesale Invoices', 'actions' => ['view', 'create', 'edit', 'cancel', 'approve', 'print', 'export']],
            ],
        ],
        [
            'key' => 'manufacturing',
            'label' => 'Manufacturing',
            'entities' => [
                ['key' => 'manufacturing.job', 'label' => 'Job Cards & Issues', 'actions' => ['view', 'create', 'edit', 'cancel', 'approve', 'print', 'export']],
            ],
        ],
        [
            'key' => 'accounts',
            'label' => 'Accounts',
            'entities' => [
                ['key' => 'accounts.voucher', 'label' => 'Vouchers', 'actions' => ['view', 'create', 'edit', 'cancel', 'approve', 'print', 'export']],
                ['key' => 'accounts.ledger', 'label' => 'Ledgers & Books', 'actions' => ['view', 'export', 'print']],
            ],
        ],
        [
            'key' => 'reports',
            'label' => 'Reports',
            'entities' => [
                ['key' => 'reports.standard', 'label' => 'Standard Reports', 'actions' => ['view', 'export', 'print']],
                ['key' => 'reports.cost', 'label' => 'Cost & Valuation Reports', 'actions' => ['view', 'export', 'print']],
            ],
        ],
        [
            'key' => 'designer',
            'label' => 'Designer',
            'entities' => [
                ['key' => 'designer.template', 'label' => 'Invoice & Tag Templates', 'actions' => ['view', 'create', 'edit', 'print']],
            ],
        ],
    ];

    /**
     * Special permissions from docs/05-access-control.md.
     *
     * @var list<array{name: string, label: string, description: string}>
     */
    private const SPECIAL_PERMISSIONS = [
        ['name' => 'cost.view', 'label' => 'View Cost', 'description' => 'See metal, making, stone, and purchase cost figures.'],
        ['name' => 'margin.view', 'label' => 'View Margin', 'description' => 'See profit and margin figures on bills and reports.'],
        ['name' => 'price.override', 'label' => 'Override Price', 'description' => 'Override server-calculated making or metal prices.'],
        ['name' => 'discount.limit', 'label' => 'Discount Limit', 'description' => 'Apply discounts up to the role maximum percent.'],
        ['name' => 'entry.backdate', 'label' => 'Backdate Entries', 'description' => 'Create or post documents dated before today.'],
        ['name' => 'party.balance.all', 'label' => 'All Party Balances', 'description' => 'View consolidated party balance across all locations.'],
        ['name' => 'accounts.consolidated', 'label' => 'Consolidated Accounts', 'description' => 'View company-wide trial balance and balance sheet.'],
        ['name' => 'tag.weight.manual', 'label' => 'Manual Tag Weight', 'description' => 'Enter tag weight manually without reading from the scale.'],
    ];

    /**
     * @return array{
     *     actions: list<string>,
     *     modules: list<array{key: string, label: string, entities: list<array{key: string, label: string, actions: list<string>}>}>,
     *     special: list<array{name: string, label: string, description: string}>
     * }
     */
    public static function definition(): array
    {
        return [
            'actions' => self::ACTIONS,
            'modules' => self::MODULES,
            'special' => self::SPECIAL_PERMISSIONS,
        ];
    }

    /**
     * Flat sorted list of every valid permission name in the registry.
     *
     * @return list<string>
     */
    public static function allPermissionNames(): array
    {
        $names = [];

        foreach (self::MODULES as $module) {
            foreach ($module['entities'] as $entity) {
                foreach ($entity['actions'] as $action) {
                    $names[] = $entity['key'].'.'.$action;
                }
            }
        }

        foreach (self::SPECIAL_PERMISSIONS as $special) {
            $names[] = $special['name'];
        }

        $names = array_values(array_unique($names));
        sort($names);

        return $names;
    }

    /**
     * @return list<string>
     */
    public static function specialPermissionNames(): array
    {
        return array_column(self::SPECIAL_PERMISSIONS, 'name');
    }

    /**
     * Default seed roles from docs/05-access-control.md.
     *
     * @return list<array{name: string, is_system: bool, max_discount_percent: string|null, permissions: list<string>}>
     */
    public static function seedRoles(): array
    {
        $all = self::allPermissionNames();

        $viewAndExportOnly = array_values(array_filter(
            $all,
            static fn (string $perm): bool => str_ends_with($perm, '.view') || str_ends_with($perm, '.export'),
        ));
        // Remove standalone special perms except cost.view, margin.view, party.balance.all, accounts.consolidated
        $auditorSpecialAllowed = ['cost.view', 'margin.view', 'party.balance.all', 'accounts.consolidated'];
        $auditorPerms = array_values(array_unique([
            ...array_filter(
                $viewAndExportOnly,
                static fn (string $perm): bool => substr_count($perm, '.') === 2,
            ),
            ...$auditorSpecialAllowed,
        ]));
        sort($auditorPerms);

        $adminPerms = array_values(array_filter(
            $all,
            static fn (string $perm): bool => $perm !== 'entry.backdate',
        ));

        return [
            [
                'name' => 'Owner',
                'is_system' => true,
                'max_discount_percent' => '100.00',
                'permissions' => $all,
            ],
            [
                'name' => 'Admin',
                'is_system' => false,
                'max_discount_percent' => '25.00',
                'permissions' => $adminPerms,
            ],
            [
                'name' => 'Store manager',
                'is_system' => false,
                'max_discount_percent' => '10.00',
                'permissions' => [
                    'core.location.view', 'core.department.view', 'core.user.view', 'core.approval.view',
                    'masters.metal.view', 'masters.item.view', 'masters.tax.view', 'masters.payment_mode.view', 'masters.party.view', 'masters.party.create', 'masters.party.edit',
                    'masters.rate.view', 'masters.rate.create', 'masters.rate.edit',
                    'inventory.tag.view', 'inventory.tag.create', 'inventory.tag.edit', 'inventory.tag.print', 'inventory.tag.export',
                    'inventory.transfer.view', 'inventory.transfer.create', 'inventory.transfer.edit', 'inventory.transfer.approve', 'inventory.transfer.print',
                    'inventory.audit.view', 'inventory.audit.create', 'inventory.audit.edit', 'inventory.audit.approve',
                    'purchase.order.view', 'purchase.bill.view',
                    'sales.estimate.view', 'sales.estimate.create', 'sales.estimate.edit', 'sales.estimate.cancel', 'sales.estimate.print',
                    'sales.invoice.view', 'sales.invoice.create', 'sales.invoice.edit', 'sales.invoice.cancel', 'sales.invoice.approve', 'sales.invoice.print', 'sales.invoice.export',
                    'sales.return.view', 'sales.return.create', 'sales.return.edit', 'sales.return.approve', 'sales.return.print',
                    'reports.standard.view', 'reports.standard.export', 'reports.standard.print',
                    'reports.cost.view', 'reports.cost.export',
                    'cost.view', 'margin.view', 'discount.limit', 'party.balance.all',
                ],
            ],
            [
                'name' => 'Sales',
                'is_system' => false,
                'max_discount_percent' => '3.00',
                'permissions' => [
                    'masters.metal.view', 'masters.item.view', 'masters.tax.view', 'masters.payment_mode.view', 'masters.party.view', 'masters.party.create', 'masters.rate.view',
                    'inventory.tag.view',
                    'sales.estimate.view', 'sales.estimate.create', 'sales.estimate.edit', 'sales.estimate.print',
                    'sales.invoice.view', 'sales.invoice.create', 'sales.invoice.print',
                    'sales.return.view', 'sales.return.create',
                    'discount.limit',
                ],
            ],
            [
                'name' => 'Cashier',
                'is_system' => false,
                'max_discount_percent' => null,
                'permissions' => [
                    'masters.tax.view', 'masters.payment_mode.view', 'masters.party.view', 'masters.rate.view',
                    'sales.invoice.view', 'sales.invoice.print',
                    'sales.return.view', 'sales.return.print',
                    'accounts.voucher.view', 'accounts.voucher.create', 'accounts.voucher.print',
                    'reports.standard.view',
                ],
            ],
            [
                'name' => 'Stock keeper',
                'is_system' => false,
                'max_discount_percent' => null,
                'permissions' => [
                    'masters.metal.view', 'masters.item.view', 'masters.rate.view',
                    'inventory.tag.view', 'inventory.tag.create', 'inventory.tag.edit', 'inventory.tag.print', 'inventory.tag.export', 'inventory.tag.import',
                    'inventory.transfer.view', 'inventory.transfer.create', 'inventory.transfer.edit', 'inventory.transfer.print',
                    'inventory.audit.view', 'inventory.audit.create', 'inventory.audit.edit',
                    'purchase.order.view',
                    'tag.weight.manual',
                ],
            ],
            [
                'name' => 'Production manager',
                'is_system' => false,
                'max_discount_percent' => null,
                'permissions' => [
                    'core.approval.view',
                    'masters.metal.view', 'masters.item.view', 'masters.tax.view', 'masters.party.view', 'masters.rate.view',
                    'inventory.tag.view', 'inventory.tag.create', 'inventory.tag.print',
                    'inventory.transfer.view', 'inventory.transfer.create', 'inventory.transfer.print',
                    'manufacturing.job.view', 'manufacturing.job.create', 'manufacturing.job.edit', 'manufacturing.job.cancel', 'manufacturing.job.approve', 'manufacturing.job.print', 'manufacturing.job.export',
                    'reports.standard.view', 'reports.standard.export',
                    'cost.view', 'tag.weight.manual',
                ],
            ],
            [
                'name' => 'Accountant',
                'is_system' => false,
                'max_discount_percent' => null,
                'permissions' => [
                    'core.company.view', 'core.location.view', 'core.department.view', 'core.approval.view',
                    'masters.tax.view', 'masters.payment_mode.view', 'masters.party.view', 'masters.party.create', 'masters.party.edit', 'masters.rate.view',
                    'purchase.order.view', 'purchase.bill.view', 'purchase.bill.create', 'purchase.bill.edit', 'purchase.bill.print', 'purchase.bill.export',
                    'sales.invoice.view', 'sales.invoice.export', 'sales.return.view',
                    'wholesale.invoice.view', 'wholesale.invoice.export',
                    'accounts.voucher.view', 'accounts.voucher.create', 'accounts.voucher.edit', 'accounts.voucher.cancel', 'accounts.voucher.approve', 'accounts.voucher.print', 'accounts.voucher.export',
                    'accounts.ledger.view', 'accounts.ledger.export', 'accounts.ledger.print',
                    'reports.standard.view', 'reports.standard.export', 'reports.standard.print',
                    'reports.cost.view', 'reports.cost.export', 'reports.cost.print',
                    'cost.view', 'margin.view', 'entry.backdate', 'party.balance.all', 'accounts.consolidated',
                ],
            ],
            [
                'name' => 'Auditor',
                'is_system' => false,
                'max_discount_percent' => null,
                'permissions' => $auditorPerms,
            ],
        ];
    }
}
