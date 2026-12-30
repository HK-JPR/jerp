<?php

declare(strict_types=1);

namespace App\Modules\Core\Access\Scope;

use App\Support\Exceptions\ApiException;
use Illuminate\Database\Eloquent\Builder;

/**
 * Adds fail-closed location-department scoping (AreaScope) to an Eloquent model.
 *
 * Models using this trait must have `location_id` and `department_id` columns
 * (or override getScopeLocationColumn() / getScopeDepartmentColumn()).
 *
 * Exercised by Pest feature tests; first production models adopt it in Phase 2 (Inventory).
 */
trait ScopedByArea // @phpstan-ignore trait.unused
{
    public static function bootScopedByArea(): void
    {
        static::addGlobalScope(new AreaScope());
    }

    public function getScopeLocationColumn(): string
    {
        return 'location_id';
    }

    public function getScopeDepartmentColumn(): string
    {
        return 'department_id';
    }

    /**
     * Query records visible to an explicit ScopeContext (e.g., reports or queued jobs).
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeVisibleTo(
        Builder $query,
        ?ScopeContext $context,
        bool $respectActiveSelection = false,
    ): Builder {
        $query->withoutGlobalScope(AreaScope::class);

        ScopeQueryHelper::applyVisibleTo(
            $query,
            $context,
            $this->qualifyColumn($this->getScopeLocationColumn()),
            $this->qualifyColumn($this->getScopeDepartmentColumn()),
            $respectActiveSelection,
        );

        return $query;
    }

    /**
     * Further narrow results to the active location-department selected in the switcher.
     * Always remains bounded by the global AreaScope EXISTS check.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeInActiveArea(Builder $query): Builder
    {
        /** @var ScopeContextHolder $holder */
        $holder = app(ScopeContextHolder::class);
        $context = $holder->current();

        if ($context === null) {
            return $query->whereRaw('1 = 0');
        }

        if ($context->hasActivePair()) {
            $query->where($this->qualifyColumn($this->getScopeLocationColumn()), $context->activeLocationId)
                ->where($this->qualifyColumn($this->getScopeDepartmentColumn()), $context->activeDepartmentId);
        }

        return $query;
    }

    /**
     * Explicitly remove AreaScope. Use only in named system services with a justifying comment;
     * prefer ScopeContextHolder::bypass($reason, ...) so every bypass states its reason.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeWithoutAreaScope(Builder $query): Builder
    {
        return $query->withoutGlobalScope(AreaScope::class);
    }

    public function isInScope(?ScopeContext $context = null): bool
    {
        $resolved = $context ?? app(ScopeContextHolder::class)->current();
        if ($resolved === null) {
            return false;
        }

        $locationId = (int) $this->getAttribute($this->getScopeLocationColumn());
        $departmentId = (int) $this->getAttribute($this->getScopeDepartmentColumn());

        return $resolved->contains($locationId, $departmentId);
    }

    public function assertInScope(?ScopeContext $context = null, string $message = 'Resource not found.'): void
    {
        $resolved = $context ?? app(ScopeContextHolder::class)->current();
        if ($resolved === null) {
            throw ApiException::notFound($message);
        }

        $locationId = (int) $this->getAttribute($this->getScopeLocationColumn());
        $departmentId = (int) $this->getAttribute($this->getScopeDepartmentColumn());

        $resolved->assertPairInScope($locationId, $departmentId, $message);
    }
}
