<?php

declare(strict_types=1);

use App\Modules\Core\Auth\Exceptions\AuthFlowException;
use App\Modules\Core\Organization\Exceptions\OrganizationException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        $middleware->redirectGuestsTo(
            static function (Request $request): ?string {
                if ($request->is('api/*') || $request->expectsJson()) {
                    return null;
                }

                return Route::has('login') ? route('login') : '/';
            },
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            static fn (Request $request, Throwable $exception): bool => $request->is('api/*') || $request->expectsJson(),
        );

        $isApiRequest = static fn (Request $request): bool => $request->is('api/*') || $request->expectsJson();

        $exceptions->render(static function (AuthFlowException $exception, Request $request) use ($isApiRequest): ?JsonResponse {
            if (! $isApiRequest($request)) {
                return null;
            }

            return response()->json([
                'message' => $exception->getMessage(),
                'code' => $exception->errorCode,
                'errors' => $exception->errors === [] ? new stdClass() : $exception->errors,
            ], $exception->statusCode);
        });

        $exceptions->render(static function (OrganizationException $exception, Request $request) use ($isApiRequest): ?JsonResponse {
            if (! $isApiRequest($request)) {
                return null;
            }

            return response()->json([
                'message' => $exception->getMessage(),
                'code' => $exception->errorCode,
                'errors' => $exception->errors === [] ? new stdClass() : $exception->errors,
            ], $exception->statusCode);
        });

        $exceptions->render(static function (UnauthorizedException $exception, Request $request) use ($isApiRequest): ?JsonResponse {
            if (! $isApiRequest($request)) {
                return null;
            }

            return response()->json([
                'message' => $exception->getMessage() !== '' ? $exception->getMessage() : 'This action is unauthorized.',
                'code' => 'FORBIDDEN',
                'errors' => new stdClass(),
            ], Response::HTTP_FORBIDDEN);
        });

        $exceptions->render(static function (AccessDeniedHttpException $exception, Request $request) use ($isApiRequest): ?JsonResponse {
            if (! $isApiRequest($request)) {
                return null;
            }

            return response()->json([
                'message' => $exception->getMessage() !== '' ? $exception->getMessage() : 'This action is unauthorized.',
                'code' => 'FORBIDDEN',
                'errors' => new stdClass(),
            ], Response::HTTP_FORBIDDEN);
        });

        $exceptions->render(static function (ValidationException $exception, Request $request) use ($isApiRequest): ?JsonResponse {
            if (! $isApiRequest($request)) {
                return null;
            }

            return response()->json([
                'message' => $exception->getMessage(),
                'code' => 'VALIDATION_ERROR',
                'errors' => $exception->errors(),
            ], $exception->status);
        });

        $exceptions->render(static function (AuthenticationException $exception, Request $request) use ($isApiRequest): ?JsonResponse {
            if (! $isApiRequest($request)) {
                return null;
            }

            return response()->json([
                'message' => $exception->getMessage() !== '' ? $exception->getMessage() : 'Unauthenticated.',
                'code' => 'UNAUTHENTICATED',
                'errors' => new stdClass(),
            ], Response::HTTP_UNAUTHORIZED);
        });

        $exceptions->render(static function (AuthorizationException $exception, Request $request) use ($isApiRequest): ?JsonResponse {
            if (! $isApiRequest($request)) {
                return null;
            }

            return response()->json([
                'message' => $exception->getMessage() !== '' ? $exception->getMessage() : 'This action is unauthorized.',
                'code' => 'FORBIDDEN',
                'errors' => new stdClass(),
            ], Response::HTTP_FORBIDDEN);
        });

        $exceptions->render(static function (ThrottleRequestsException $exception, Request $request) use ($isApiRequest): ?JsonResponse {
            if (! $isApiRequest($request)) {
                return null;
            }

            return response()->json([
                'message' => 'Too many attempts. Please try again later.',
                'code' => 'RATE_LIMITED',
                'errors' => new stdClass(),
            ], Response::HTTP_TOO_MANY_REQUESTS, $exception->getHeaders());
        });
    })->create();
