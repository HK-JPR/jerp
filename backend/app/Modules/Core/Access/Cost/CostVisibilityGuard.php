<?php

declare(strict_types=1);

namespace App\Modules\Core\Access\Cost;

use App\Models\User;
use App\Support\Exceptions\ApiException;
use Illuminate\Http\Request;

/**
 * Blocks sorting, filtering, or field selection on restricted cost/margin keys with HTTP 403.
 */
final class CostVisibilityGuard
{
    /**
     * Common range/comparison suffixes appended to filter query keys (e.g., filter[cost_metal_min]).
     *
     * @var list<string>
     */
    private const FILTER_SUFFIXES = ['_min', '_max', '_from', '_to', '_gte', '_lte', '_gt', '_lt'];

    /**
     * Assert that sort, filter, fields, and columns query parameters do not reference unauthorized cost/margin fields.
     *
     * @param  Request|array<string, mixed>  $input
     * @param  array<string, string>  $extraFieldPermissions
     */
    public static function assertQueryAllowed(
        Request|array $input,
        ?User $user,
        ?string $entity = null,
        array $extraFieldPermissions = [],
    ): void {
        $params = $input instanceof Request ? $input->query() : $input;

        $sortRaw = $params['sort'] ?? null;
        if (is_string($sortRaw) && trim($sortRaw) !== '') {
            foreach (explode(',', $sortRaw) as $segment) {
                $field = ltrim(trim($segment), '+-');
                if ($field !== '') {
                    self::assertFieldAllowed($field, $user, $entity, $extraFieldPermissions, 'sort');
                }
            }
        }

        $filterRaw = $params['filter'] ?? null;
        if (is_array($filterRaw)) {
            self::assertFilterKeysAllowed($filterRaw, $user, $entity, $extraFieldPermissions);
        }

        foreach (['fields', 'columns'] as $selectorParam) {
            $raw = $params[$selectorParam] ?? null;
            if (is_string($raw) && trim($raw) !== '') {
                foreach (explode(',', $raw) as $field) {
                    $trimmed = trim($field);
                    if ($trimmed !== '') {
                        self::assertFieldAllowed($trimmed, $user, $entity, $extraFieldPermissions, 'select');
                    }
                }
            } elseif (is_array($raw)) {
                foreach ($raw as $field) {
                    if (is_string($field) && trim($field) !== '') {
                        self::assertFieldAllowed(trim($field), $user, $entity, $extraFieldPermissions, 'select');
                    }
                }
            }
        }
    }

    /**
     * @param  array<mixed>  $filters
     * @param  array<string, string>  $extraFieldPermissions
     */
    private static function assertFilterKeysAllowed(
        array $filters,
        ?User $user,
        ?string $entity,
        array $extraFieldPermissions,
    ): void {
        foreach ($filters as $key => $value) {
            if (is_string($key) && trim($key) !== '') {
                $baseKey = self::stripFilterSuffix($key);
                self::assertFieldAllowed($baseKey, $user, $entity, $extraFieldPermissions, 'filter');
            }

            if (is_array($value)) {
                self::assertFilterKeysAllowed($value, $user, $entity, $extraFieldPermissions);
            }
        }
    }

    /**
     * @param  array<string, string>  $extraFieldPermissions
     */
    private static function assertFieldAllowed(
        string $rawField,
        ?User $user,
        ?string $entity,
        array $extraFieldPermissions,
        string $operation,
    ): void {
        $normalized = CostFieldRegistry::normalizeFieldName($rawField);
        $required = $extraFieldPermissions[$normalized]
            ?? CostFieldRegistry::requiredPermission($normalized, $entity);

        if ($required === null) {
            return;
        }

        $allowed = match ($required) {
            CostFieldRegistry::PERMISSION_COST => CostFieldRegistry::canViewCost($user),
            CostFieldRegistry::PERMISSION_MARGIN => CostFieldRegistry::canViewMargin($user),
            default => $user !== null && $user->is_active && $user->can($required),
        };

        if (! $allowed) {
            throw ApiException::forbidden(
                "You do not have permission to {$operation} by '{$normalized}'.",
                'COST_FIELD_FORBIDDEN',
            );
        }
    }

    private static function stripFilterSuffix(string $key): string
    {
        $normalized = CostFieldRegistry::normalizeFieldName($key);

        foreach (self::FILTER_SUFFIXES as $suffix) {
            if (str_ends_with($normalized, $suffix)) {
                $candidate = substr($normalized, 0, -strlen($suffix));
                if ($candidate !== '' && CostFieldRegistry::requiredPermission($candidate) !== null) {
                    return $candidate;
                }
            }
        }

        return $normalized;
    }
}
