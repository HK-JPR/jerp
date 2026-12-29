<?php

declare(strict_types=1);

namespace App\Modules\Core\Auth\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

final class EnforceSessionIdleTimeout
{
    private const LAST_ACTIVITY_KEY = 'auth.last_activity_at';

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() === null || ! $request->hasSession()) {
            return $next($request);
        }

        $idleMinutes = (int) config('security.session.idle_timeout_minutes', 120);
        if ($idleMinutes <= 0) {
            return $next($request);
        }

        $session = $request->session();
        $lastActivity = $session->get(self::LAST_ACTIVITY_KEY);

        if ($lastActivity !== null && (now()->timestamp - (int) $lastActivity) > ($idleMinutes * 60)) {
            Auth::guard('web')->logout();
            Auth::forgetGuards();
            $session->invalidate();
            $session->regenerateToken();

            return response()->json([
                'message' => 'Session timed out due to inactivity.',
                'code' => 'SESSION_TIMEOUT',
                'errors' => new stdClass(),
            ], Response::HTTP_UNAUTHORIZED);
        }

        $session->put(self::LAST_ACTIVITY_KEY, now()->timestamp);

        return $next($request);
    }
}
