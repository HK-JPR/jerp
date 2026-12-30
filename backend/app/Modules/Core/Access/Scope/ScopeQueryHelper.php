<?php

declare(strict_types=1);

namespace App\Modules\Core\Access\Scope;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use InvalidArgumentException;

/**
 * Single source of truth for applying user_scopes EXISTS filtering to Eloquent, Query Builder, and report queries.
 */
final class ScopeQueryHelper
{
    private const COLUMN_PATTERN = '/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)?$/';

    /**
     * Apply fail-closed location-department scope filtering using EXISTS against user_scopes.
     *
     * @param  EloquentBuilder<covariant Model>|QueryBuilder  $query
     * @return EloquentBuilder<covariant Model>|QueryBuilder
     */
    public static function applyVisibleTo(
        EloquentBuilder|QueryBuilder $query,
        ?ScopeContext $context,
        string $locationColumn = 'location_id',
        string $departmentColumn = 'department_id',
        bool $respectActiveSelection = false,
    ): EloquentBuilder|QueryBuilder {
        $locCol = self::qualifyColumnForQuery($query, $locationColumn);
        $deptCol = self::qualifyColumnForQuery($query, $departmentColumn);

        if ($context === null || $context->userId <= 0) {
            // Fail closed: no user context means zero rows.
            return $query->whereRaw('1 = 0');
        }

        $query->whereRaw(
            sprintf(
                'EXISTS (SELECT 1 FROM user_scopes s WHERE s.user_id = ? AND s.location_id = %s AND s.department_id = %s)',
                $locCol,
                $deptCol,
            ),
            [$context->userId],
        );

        if ($respectActiveSelection && $context->hasActivePair()) {
            $query->where($locCol, $context->activeLocationId)
                ->where($deptCol, $context->activeDepartmentId);
        }

        return $query;
    }

    /**
     * Apply fail-closed visibility for dual-sided records (e.g., stock transfers)
     * where a row is visible if source OR destination pair is in the user's scope.
     *
     * @param  EloquentBuilder<covariant Model>|QueryBuilder  $query
     * @return EloquentBuilder<covariant Model>|QueryBuilder
     */
    public static function applyVisibleToAnyPair(
        EloquentBuilder|QueryBuilder $query,
        ?ScopeContext $context,
        string $sourceLocationColumn,
        string $sourceDepartmentColumn,
        string $targetLocationColumn,
        string $targetDepartmentColumn,
    ): EloquentBuilder|QueryBuilder {
        $srcLoc = self::qualifyColumnForQuery($query, $sourceLocationColumn);
        $srcDept = self::qualifyColumnForQuery($query, $sourceDepartmentColumn);
        $dstLoc = self::qualifyColumnForQuery($query, $targetLocationColumn);
        $dstDept = self::qualifyColumnForQuery($query, $targetDepartmentColumn);

        if ($context === null || $context->userId <= 0) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereRaw(
            sprintf(
                '(EXISTS (SELECT 1 FROM user_scopes s WHERE s.user_id = ? AND s.location_id = %s AND s.department_id = %s)'
                .' OR EXISTS (SELECT 1 FROM user_scopes s WHERE s.user_id = ? AND s.location_id = %s AND s.department_id = %s))',
                $srcLoc,
                $srcDept,
                $dstLoc,
                $dstDept,
            ),
            [$context->userId, $context->userId],
        );
    }

    /**
     * Ensure column references in correlated EXISTS subqueries are always table-qualified.
     * Without qualification, `s.location_id = location_id` self-resolves to `user_scopes.location_id`.
     *
     * @param  EloquentBuilder<covariant Model>|QueryBuilder  $query
     */
    private static function qualifyColumnForQuery(EloquentBuilder|QueryBuilder $query, string $column): string
    {
        $safe = self::assertSafeIdentifier($column);
        if (str_contains($safe, '.')) {
            return $safe;
        }

        if ($query instanceof EloquentBuilder) {
            return self::assertSafeIdentifier($query->getModel()->qualifyColumn($safe));
        }

        $from = $query->from;
        if (! is_string($from) || trim($from) === '') {
            throw new InvalidArgumentException(sprintf(
                'Cannot qualify scope column "%s" because the outer query table is missing.',
                $safe,
            ));
        }

        // Handle "table as alias" or "table alias" syntax.
        $parts = preg_split('/\s+(?:as\s+)?/i', trim($from));
        $tableOrAlias = is_array($parts) && $parts !== [] ? end($parts) : trim($from);

        return self::assertSafeIdentifier($tableOrAlias.'.'.$safe);
    }

    private static function assertSafeIdentifier(string $identifier): string
    {
        if (preg_match(self::COLUMN_PATTERN, $identifier) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid SQL column identifier "%s".', $identifier));
        }

        return $identifier;
    }
}
