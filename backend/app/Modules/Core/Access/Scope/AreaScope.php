<?php

declare(strict_types=1);

namespace App\Modules\Core\Access\Scope;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * @implements Scope<Model>
 */
final class AreaScope implements Scope
{
    /**
     * @param  Builder<covariant Model>  $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        /** @var ScopeContextHolder $holder */
        $holder = app(ScopeContextHolder::class);

        if ($holder->isBypassed()) {
            return;
        }

        $locationColumn = method_exists($model, 'getScopeLocationColumn')
            ? (string) $model->getScopeLocationColumn()
            : 'location_id';

        $departmentColumn = method_exists($model, 'getScopeDepartmentColumn')
            ? (string) $model->getScopeDepartmentColumn()
            : 'department_id';

        ScopeQueryHelper::applyVisibleTo(
            $builder,
            $holder->current(),
            $model->qualifyColumn($locationColumn),
            $model->qualifyColumn($departmentColumn),
        );
    }
}
