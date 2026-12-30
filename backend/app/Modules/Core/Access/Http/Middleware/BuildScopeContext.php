<?php

declare(strict_types=1);

namespace App\Modules\Core\Access\Http\Middleware;

use App\Models\User;
use App\Modules\Core\Access\Scope\ScopeContext;
use App\Modules\Core\Access\Scope\ScopeContextHolder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Builds the request ScopeContext from the authenticated user's user_scopes rows
 * and validated session active pair, restoring prior holder state after the request.
 */
final class BuildScopeContext
{
    public const SESSION_LOCATION_KEY = 'auth.scope.location_id';

    public const SESSION_DEPARTMENT_KEY = 'auth.scope.department_id';

    public function __construct(
        private readonly ScopeContextHolder $holder,
    ) {
    }

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return $this->holder->runWith(null, static fn (): Response => $next($request));
        }

        $sessionLocationId = null;
        $sessionDepartmentId = null;

        if ($request->hasSession()) {
            $rawLoc = $request->session()->get(self::SESSION_LOCATION_KEY);
            $rawDept = $request->session()->get(self::SESSION_DEPARTMENT_KEY);
            if (is_numeric($rawLoc) && is_numeric($rawDept)) {
                $sessionLocationId = (int) $rawLoc;
                $sessionDepartmentId = (int) $rawDept;
            }
        }

        $context = ScopeContext::forUser($user, $sessionLocationId, $sessionDepartmentId);

        // If the session held a pair that was revoked (or deactivated), clear the stale selection.
        if (
            $request->hasSession()
            && $sessionLocationId !== null
            && ! $context->hasActivePair()
        ) {
            $request->session()->forget([self::SESSION_LOCATION_KEY, self::SESSION_DEPARTMENT_KEY]);
        }

        return $this->holder->runWith($context, static fn (): Response => $next($request));
    }
}
