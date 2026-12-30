<?php

declare(strict_types=1);

namespace App\Modules\Core\Access\Scope;

use InvalidArgumentException;

/**
 * Request/job-scoped holder for the active ScopeContext.
 * Registered as a scoped singleton in AppServiceProvider so state never leaks across requests.
 */
final class ScopeContextHolder
{
    private ?ScopeContext $context = null;

    private int $bypassDepth = 0;

    public function current(): ?ScopeContext
    {
        return $this->context;
    }

    public function set(?ScopeContext $context): void
    {
        $this->context = $context;
    }

    public function isBypassed(): bool
    {
        return $this->bypassDepth > 0;
    }

    /**
     * Run a callback inside an explicit ScopeContext, restoring the previous context afterward.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function runWith(?ScopeContext $context, callable $callback): mixed
    {
        $previous = $this->context;
        $this->context = $context;

        try {
            return $callback();
        } finally {
            $this->context = $previous;
        }
    }

    /**
     * Explicitly bypass AreaScope for named system services only.
     * Always requires a non-empty reason so bypasses are intentional and auditable in code review.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function bypass(string $reason, callable $callback): mixed
    {
        if (trim($reason) === '') {
            throw new InvalidArgumentException('A non-empty reason is required to bypass location-department scope.');
        }

        $this->bypassDepth++;

        try {
            return $callback();
        } finally {
            $this->bypassDepth--;
        }
    }
}
