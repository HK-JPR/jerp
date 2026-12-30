<?php

declare(strict_types=1);

namespace App\Modules\Core\Access\Cost;

use App\Models\User;
use App\Support\Exceptions\ApiException;
use LogicException;

/**
 * Single source of truth for cost and margin field visibility across API resources,
 * query guards, Excel/PDF column registries, audit logs, notifications, and designers.
 */
final class CostFieldRegistry
{
    public const PERMISSION_COST = 'cost.view';

    public const PERMISSION_MARGIN = 'margin.view';

    public const REDACTED_VALUE = '[REDACTED]';

    /**
     * Global flat map of restricted field keys to their required special permission.
     *
     * @var array<string, 'cost.view'|'margin.view'>
     */
    private const GLOBAL_FIELDS = [
        // Cost fields (docs/05-access-control.md, docs/04-data-model.md)
        'cost_metal' => self::PERMISSION_COST,
        'cost_making' => self::PERMISSION_COST,
        'cost_stone' => self::PERMISSION_COST,
        'cost_other' => self::PERMISSION_COST,
        'cost_total' => self::PERMISSION_COST,
        'cost_code' => self::PERMISSION_COST,
        'purchase_rate' => self::PERMISSION_COST,
        'purchase_price' => self::PERMISSION_COST,
        'purchase_amount' => self::PERMISSION_COST,
        'purchase_subtotal' => self::PERMISSION_COST,
        'purchase_taxable' => self::PERMISSION_COST,
        'purchase_tax_total' => self::PERMISSION_COST,
        'purchase_total' => self::PERMISSION_COST,
        'karigar_labour_rate' => self::PERMISSION_COST,
        'karigar_labour_charge' => self::PERMISSION_COST,
        'karigar_labour_amount' => self::PERMISSION_COST,
        'stock_value' => self::PERMISSION_COST,
        'valuation_rate' => self::PERMISSION_COST,
        'valuation_amount' => self::PERMISSION_COST,

        // Margin and profit fields (independent margin.view permission)
        'profit' => self::PERMISSION_MARGIN,
        'profit_amount' => self::PERMISSION_MARGIN,
        'margin' => self::PERMISSION_MARGIN,
        'margin_amount' => self::PERMISSION_MARGIN,
        'margin_percent' => self::PERMISSION_MARGIN,
        'gross_profit' => self::PERMISSION_MARGIN,
        'gross_margin' => self::PERMISSION_MARGIN,
        'gross_margin_percent' => self::PERMISSION_MARGIN,
    ];

    /**
     * Entity-scoped view of restricted fields for resources, reports, and UI metadata.
     *
     * @var array<string, array<string, 'cost.view'|'margin.view'>>
     */
    private const ENTITY_FIELDS = [
        'tag' => [
            'cost_metal' => self::PERMISSION_COST,
            'cost_making' => self::PERMISSION_COST,
            'cost_stone' => self::PERMISSION_COST,
            'cost_other' => self::PERMISSION_COST,
            'cost_total' => self::PERMISSION_COST,
            'cost_code' => self::PERMISSION_COST,
            'stock_value' => self::PERMISSION_COST,
        ],
        'purchase_document' => [
            'purchase_rate' => self::PERMISSION_COST,
            'purchase_price' => self::PERMISSION_COST,
            'purchase_amount' => self::PERMISSION_COST,
            'purchase_subtotal' => self::PERMISSION_COST,
            'purchase_taxable' => self::PERMISSION_COST,
            'purchase_tax_total' => self::PERMISSION_COST,
            'purchase_total' => self::PERMISSION_COST,
        ],
        'job_card' => [
            'karigar_labour_rate' => self::PERMISSION_COST,
            'karigar_labour_charge' => self::PERMISSION_COST,
            'karigar_labour_amount' => self::PERMISSION_COST,
            'cost_metal' => self::PERMISSION_COST,
            'cost_making' => self::PERMISSION_COST,
            'cost_stone' => self::PERMISSION_COST,
            'cost_other' => self::PERMISSION_COST,
            'cost_total' => self::PERMISSION_COST,
        ],
        'sales_document' => [
            'cost_total' => self::PERMISSION_COST,
            'profit' => self::PERMISSION_MARGIN,
            'profit_amount' => self::PERMISSION_MARGIN,
            'margin' => self::PERMISSION_MARGIN,
            'margin_amount' => self::PERMISSION_MARGIN,
            'margin_percent' => self::PERMISSION_MARGIN,
            'gross_profit' => self::PERMISSION_MARGIN,
            'gross_margin' => self::PERMISSION_MARGIN,
            'gross_margin_percent' => self::PERMISSION_MARGIN,
        ],
        'valuation' => [
            'cost_metal' => self::PERMISSION_COST,
            'cost_making' => self::PERMISSION_COST,
            'cost_stone' => self::PERMISSION_COST,
            'cost_other' => self::PERMISSION_COST,
            'cost_total' => self::PERMISSION_COST,
            'stock_value' => self::PERMISSION_COST,
            'valuation_rate' => self::PERMISSION_COST,
            'valuation_amount' => self::PERMISSION_COST,
        ],
    ];

    /**
     * @return array<string, 'cost.view'|'margin.view'>
     */
    public static function allFields(): array
    {
        $fields = self::GLOBAL_FIELDS;
        ksort($fields);

        return $fields;
    }

    /**
     * @return array<string, array<string, 'cost.view'|'margin.view'>>
     */
    public static function allEntities(): array
    {
        return self::ENTITY_FIELDS;
    }

    /**
     * @return array<string, 'cost.view'|'margin.view'>
     */
    public static function fieldsForEntity(string $entity): array
    {
        return self::ENTITY_FIELDS[strtolower(trim($entity))] ?? [];
    }

    /**
     * @return list<string>
     */
    public static function fieldsForPermission(string $permission): array
    {
        $matches = [];
        foreach (self::GLOBAL_FIELDS as $field => $required) {
            if ($required === $permission) {
                $matches[] = $field;
            }
        }
        sort($matches);

        return $matches;
    }

    /**
     * Structured metadata payload for API clients, report builders, and designers.
     *
     * @return array{
     *     global: array<string, 'cost.view'|'margin.view'>,
     *     entities: array<string, array<string, 'cost.view'|'margin.view'>>
     * }
     */
    public static function definition(): array
    {
        return [
            'global' => self::allFields(),
            'entities' => self::allEntities(),
        ];
    }

    public static function normalizeFieldName(string $field): string
    {
        $normalized = strtolower(trim($field));
        if (str_contains($normalized, '.')) {
            $parts = explode('.', $normalized);
            $normalized = end($parts);
        }

        return $normalized;
    }

    public static function requiredPermission(string $field, ?string $entity = null): ?string
    {
        $key = self::normalizeFieldName($field);

        if ($entity !== null && $entity !== '') {
            $entityMap = self::fieldsForEntity($entity);
            if (isset($entityMap[$key])) {
                return $entityMap[$key];
            }
        }

        return self::GLOBAL_FIELDS[$key] ?? null;
    }

    public static function canViewCost(?User $user): bool
    {
        return $user !== null && $user->is_active && $user->can(self::PERMISSION_COST);
    }

    public static function canViewMargin(?User $user): bool
    {
        return $user !== null && $user->is_active && $user->can(self::PERMISSION_MARGIN);
    }

    public static function userCanView(string $field, ?User $user, ?string $entity = null): bool
    {
        $required = self::requiredPermission($field, $entity);
        if ($required === null) {
            return true;
        }

        return $required === self::PERMISSION_COST
            ? self::canViewCost($user)
            : self::canViewMargin($user);
    }

    /**
     * @return list<string>
     */
    public static function restrictedFieldsForUser(?User $user, ?string $entity = null): array
    {
        $source = ($entity !== null && $entity !== '')
            ? array_merge(self::GLOBAL_FIELDS, self::fieldsForEntity($entity))
            : self::GLOBAL_FIELDS;

        $denied = [];
        foreach (array_keys($source) as $field) {
            if (! self::userCanView($field, $user, $entity)) {
                $denied[] = $field;
            }
        }
        sort($denied);

        return $denied;
    }

    /**
     * Recursively omit restricted cost/margin keys from API, audit, or notification payloads.
     * When $redactWithPlaceholder is true, keeps the key with REDACTED_VALUE instead of omitting it.
     *
     * @param  array<mixed>  $payload
     * @return array<mixed>
     */
    public static function filterPayload(
        array $payload,
        ?User $user,
        ?string $entity = null,
        bool $redactWithPlaceholder = false,
    ): array {
        $canCost = self::canViewCost($user);
        $canMargin = self::canViewMargin($user);

        if ($canCost && $canMargin) {
            return $payload;
        }

        $result = [];

        foreach ($payload as $key => $value) {
            if (is_string($key)) {
                $required = self::requiredPermission($key, $entity);
                $allowed = match ($required) {
                    self::PERMISSION_COST => $canCost,
                    self::PERMISSION_MARGIN => $canMargin,
                    default => true,
                };

                if (! $allowed) {
                    if ($redactWithPlaceholder) {
                        $result[$key] = self::REDACTED_VALUE;
                    }

                    continue;
                }
            }

            if (is_array($value)) {
                $result[$key] = self::filterPayloadWithFlags($value, $canCost, $canMargin, $entity, $redactWithPlaceholder);
            } else {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    /**
     * Drop restricted columns from Excel, PDF, or report column registries.
     * Supports plain string column keys or associative column definition arrays containing `key` and/or `permission`.
     *
     * @param  list<string|array<string, mixed>>  $columns
     * @return list<string|array<string, mixed>>
     */
    public static function filterColumns(array $columns, ?User $user, ?string $entity = null): array
    {
        $canCost = self::canViewCost($user);
        $canMargin = self::canViewMargin($user);

        $filtered = [];

        foreach ($columns as $column) {
            if (is_string($column)) {
                $required = self::requiredPermission($column, $entity);
                if ($required === self::PERMISSION_COST && ! $canCost) {
                    continue;
                }
                if ($required === self::PERMISSION_MARGIN && ! $canMargin) {
                    continue;
                }
                $filtered[] = $column;

                continue;
            }

            $explicitPermission = isset($column['permission']) && is_string($column['permission'])
                ? trim($column['permission'])
                : '';

            if ($explicitPermission !== '') {
                if ($explicitPermission === self::PERMISSION_COST && ! $canCost) {
                    continue;
                }
                if ($explicitPermission === self::PERMISSION_MARGIN && ! $canMargin) {
                    continue;
                }
                if (
                    $explicitPermission !== self::PERMISSION_COST
                    && $explicitPermission !== self::PERMISSION_MARGIN
                    && ($user === null || ! $user->is_active || ! $user->can($explicitPermission))
                ) {
                    continue;
                }
            }

            if (isset($column['key']) && is_string($column['key'])) {
                $required = self::requiredPermission($column['key'], $entity);
                if ($required === self::PERMISSION_COST && ! $canCost) {
                    continue;
                }
                if ($required === self::PERMISSION_MARGIN && ! $canMargin) {
                    continue;
                }
            }

            $filtered[] = $column;
        }

        return $filtered;
    }

    /**
     * Invoice designer catalogues must never contain cost or margin fields for any user (docs/10-designers.md).
     */
    public static function isInvoiceFieldAllowed(string $fieldKey): bool
    {
        return self::requiredPermission($fieldKey) === null;
    }

    /**
     * Guard tag template edits: adding or editing `cost_code` (or any cost/margin field) requires permission.
     */
    public static function assertTagTemplateFieldAllowed(string $fieldKey, ?User $user): void
    {
        $required = self::requiredPermission($fieldKey, 'tag');
        if ($required === null) {
            return;
        }

        if (! self::userCanView($fieldKey, $user, 'tag')) {
            throw ApiException::forbidden(
                "You do not have permission to use tag field '{$fieldKey}'.",
                'COST_FIELD_FORBIDDEN',
            );
        }
    }

    /**
     * Guard tag print job payloads: print jobs may send `cost_code`, never raw numeric cost or margin figures.
     *
     * @param  array<mixed>  $payload
     */
    public static function assertPrintPayloadHasNoRawCost(array $payload): void
    {
        foreach ($payload as $key => $value) {
            if (is_string($key)) {
                $normalized = self::normalizeFieldName($key);
                if ($normalized !== 'cost_code' && isset(self::GLOBAL_FIELDS[$normalized])) {
                    throw new LogicException(sprintf(
                        'Tag print job payload must never include raw cost or margin field "%s". Use "cost_code" instead.',
                        $key,
                    ));
                }
            }

            if (is_array($value)) {
                self::assertPrintPayloadHasNoRawCost($value);
            }
        }
    }

    /**
     * @param  array<mixed>  $payload
     * @return array<mixed>
     */
    private static function filterPayloadWithFlags(
        array $payload,
        bool $canCost,
        bool $canMargin,
        ?string $entity,
        bool $redactWithPlaceholder,
    ): array {
        $result = [];

        foreach ($payload as $key => $value) {
            if (is_string($key)) {
                $required = self::requiredPermission($key, $entity);
                $allowed = match ($required) {
                    self::PERMISSION_COST => $canCost,
                    self::PERMISSION_MARGIN => $canMargin,
                    default => true,
                };

                if (! $allowed) {
                    if ($redactWithPlaceholder) {
                        $result[$key] = self::REDACTED_VALUE;
                    }

                    continue;
                }
            }

            if (is_array($value)) {
                $result[$key] = self::filterPayloadWithFlags($value, $canCost, $canMargin, $entity, $redactWithPlaceholder);
            } else {
                $result[$key] = $value;
            }
        }

        return $result;
    }
}
