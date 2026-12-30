<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Core\Documents\Models\WorkflowDefinition;
use Illuminate\Database\Seeder;

class WorkflowDefinitionSeeder extends Seeder
{
    /**
     * Default v1 published workflow definitions (docs/06-configuration.md).
     *
     * @return list<array<string, mixed>>
     */
    public static function defaultDefinitions(): array
    {
        return [
            [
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
                                ['field' => 'discount_percent', 'op' => '>', 'value' => '5.00'],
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
                        'notify' => ['invoice_cancelled'],
                    ],
                ],
            ],
            [
                'doc_type' => 'sales_return',
                'statuses' => ['draft', 'pending_approval', 'posted', 'cancelled'],
                'transitions' => [
                    [
                        'from' => 'draft',
                        'to' => 'posted',
                        'action' => 'post',
                        'permission' => 'sales.return.create',
                        'effects' => ['post_stock', 'post_accounts'],
                        'notify' => [],
                    ],
                    [
                        'from' => 'posted',
                        'to' => 'cancelled',
                        'action' => 'cancel',
                        'permission' => 'sales.return.cancel',
                        'effects' => ['post_stock', 'post_accounts'],
                        'notify' => [],
                    ],
                ],
            ],
            [
                'doc_type' => 'wholesale_invoice',
                'statuses' => ['draft', 'pending_approval', 'posted', 'cancelled'],
                'transitions' => [
                    [
                        'from' => 'draft',
                        'to' => 'posted',
                        'action' => 'post',
                        'permission' => 'wholesale.invoice.create',
                        'approval' => [
                            'when' => [
                                ['field' => 'discount_percent', 'op' => '>', 'value' => '3.00'],
                            ],
                            'role' => 'Owner',
                        ],
                        'effects' => ['post_stock', 'post_accounts', 'post_metal'],
                        'notify' => ['wholesale_invoice'],
                    ],
                    [
                        'from' => 'posted',
                        'to' => 'cancelled',
                        'action' => 'cancel',
                        'permission' => 'wholesale.invoice.cancel',
                        'effects' => ['post_stock', 'post_accounts', 'post_metal'],
                        'notify' => [],
                    ],
                ],
            ],
            [
                'doc_type' => 'purchase_bill',
                'statuses' => ['draft', 'pending_approval', 'posted', 'cancelled'],
                'transitions' => [
                    [
                        'from' => 'draft',
                        'to' => 'posted',
                        'action' => 'post',
                        'permission' => 'purchase.bill.create',
                        'effects' => ['post_stock', 'post_accounts'],
                        'notify' => [],
                    ],
                    [
                        'from' => 'posted',
                        'to' => 'cancelled',
                        'action' => 'cancel',
                        'permission' => 'purchase.bill.cancel',
                        'effects' => ['post_stock', 'post_accounts'],
                        'notify' => [],
                    ],
                ],
            ],
            [
                'doc_type' => 'stock_transfer',
                'statuses' => ['draft', 'pending_approval', 'posted', 'cancelled'],
                'transitions' => [
                    [
                        'from' => 'draft',
                        'to' => 'posted',
                        'action' => 'post',
                        'permission' => 'inventory.transfer.create',
                        'effects' => ['post_stock'],
                        'notify' => [],
                    ],
                    [
                        'from' => 'posted',
                        'to' => 'cancelled',
                        'action' => 'cancel',
                        'permission' => 'inventory.transfer.cancel',
                        'effects' => ['post_stock'],
                        'notify' => [],
                    ],
                ],
            ],
            [
                'doc_type' => 'estimate',
                'statuses' => ['draft', 'posted', 'cancelled'],
                'transitions' => [
                    [
                        'from' => 'draft',
                        'to' => 'posted',
                        'action' => 'post',
                        'permission' => 'sales.estimate.create',
                        'effects' => ['print'],
                        'notify' => [],
                    ],
                    [
                        'from' => 'posted',
                        'to' => 'cancelled',
                        'action' => 'cancel',
                        'permission' => 'sales.estimate.cancel',
                        'effects' => [],
                        'notify' => [],
                    ],
                ],
            ],
            [
                'doc_type' => 'voucher',
                'statuses' => ['draft', 'pending_approval', 'posted', 'cancelled'],
                'transitions' => [
                    [
                        'from' => 'draft',
                        'to' => 'posted',
                        'action' => 'post',
                        'permission' => 'accounts.voucher.create',
                        'effects' => ['post_accounts'],
                        'notify' => [],
                    ],
                    [
                        'from' => 'posted',
                        'to' => 'cancelled',
                        'action' => 'cancel',
                        'permission' => 'accounts.voucher.cancel',
                        'effects' => ['post_accounts'],
                        'notify' => [],
                    ],
                ],
            ],
            [
                'doc_type' => 'job_card',
                'statuses' => ['draft', 'pending_approval', 'posted', 'cancelled'],
                'transitions' => [
                    [
                        'from' => 'draft',
                        'to' => 'posted',
                        'action' => 'post',
                        'permission' => 'manufacturing.job.create',
                        'approval' => [
                            'when' => [
                                ['field' => 'loss_percent', 'op' => '>', 'value' => '2.000'],
                            ],
                            'role' => 'Production manager',
                        ],
                        'effects' => ['post_metal'],
                        'notify' => [],
                    ],
                    [
                        'from' => 'posted',
                        'to' => 'cancelled',
                        'action' => 'cancel',
                        'permission' => 'manufacturing.job.cancel',
                        'effects' => ['post_metal'],
                        'notify' => [],
                    ],
                ],
            ],
        ];
    }

    public function run(): void
    {
        foreach (self::defaultDefinitions() as $definition) {
            WorkflowDefinition::query()->firstOrCreate(
                [
                    'doc_type' => (string) $definition['doc_type'],
                    'version' => 1,
                ],
                [
                    'definition' => $definition,
                    'status' => WorkflowDefinition::STATUS_PUBLISHED,
                    'lock_version' => 1,
                    'published_at' => now(),
                ],
            );
        }
    }
}
