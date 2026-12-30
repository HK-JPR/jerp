<?php

declare(strict_types=1);

namespace App\Modules\Core\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Access\Services\UserScopeService;
use App\Modules\Core\Auth\Http\Requests\ChangePasswordRequest;
use App\Modules\Core\Auth\Http\Requests\LoginRequest;
use App\Modules\Core\Auth\Http\Requests\TwoFactorChallengeRequest;
use App\Modules\Core\Auth\Http\Resources\AuthUserResource;
use App\Modules\Core\Auth\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly UserScopeService $userScopeService,
    ) {
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->authService->login(
            $request,
            $request->string('email')->toString(),
            $request->string('password')->toString(),
            $request->boolean('remember'),
        );

        if ($result['two_factor']) {
            return response()->json([
                'data' => [
                    'two_factor' => true,
                    'user' => null,
                    'session' => null,
                    'scope' => null,
                ],
            ]);
        }

        /** @var User $user */
        $user = $result['user'];

        return response()->json([
            'data' => [
                'two_factor' => false,
                'user' => new AuthUserResource($user),
                'session' => $this->sessionPayload(),
                'scope' => $this->userScopeService->switcherPayload($request, $user),
            ],
        ]);
    }

    public function twoFactorChallenge(TwoFactorChallengeRequest $request): JsonResponse
    {
        $code = $request->filled('code') ? $request->string('code')->toString() : null;
        $recoveryCode = $request->filled('recovery_code') ? $request->string('recovery_code')->toString() : null;

        $user = $this->authService->verifyTwoFactorChallenge($request, $code, $recoveryCode);

        return response()->json([
            'data' => [
                'two_factor' => false,
                'user' => new AuthUserResource($user),
                'session' => $this->sessionPayload(),
                'scope' => $this->userScopeService->switcherPayload($request, $user),
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => [
                'user' => new AuthUserResource($user),
                'session' => $this->sessionPayload(),
                'scope' => $this->userScopeService->switcherPayload($request, $user),
            ],
        ]);
    }

    public function logout(Request $request): Response
    {
        $this->authService->logout($request);

        return response()->noContent();
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $updatedUser = $this->authService->changePassword(
            $request,
            $user,
            $request->string('password')->toString(),
        );

        return response()->json([
            'data' => [
                'user' => new AuthUserResource($updatedUser),
            ],
        ]);
    }

    /**
     * @return array{idle_timeout_minutes: int}
     */
    private function sessionPayload(): array
    {
        return [
            'idle_timeout_minutes' => (int) config('security.session.idle_timeout_minutes', 120),
        ];
    }
}
