<?php

declare(strict_types=1);

namespace App\Modules\Core\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Auth\Http\Requests\ConfirmTwoFactorRequest;
use App\Modules\Core\Auth\Http\Requests\DisableTwoFactorRequest;
use App\Modules\Core\Auth\Http\Requests\EnableTwoFactorRequest;
use App\Modules\Core\Auth\Http\Resources\AuthUserResource;
use App\Modules\Core\Auth\Services\AuthService;
use Illuminate\Http\JsonResponse;

final class TwoFactorController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
    ) {
    }

    public function enable(EnableTwoFactorRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => $this->authService->enableTwoFactor($user),
        ]);
    }

    public function confirm(ConfirmTwoFactorRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $updated = $this->authService->confirmTwoFactor($user, $request->string('code')->toString());

        return response()->json([
            'data' => [
                'user' => new AuthUserResource($updated),
            ],
        ]);
    }

    public function disable(DisableTwoFactorRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $updated = $this->authService->disableTwoFactor($user);

        return response()->json([
            'data' => [
                'user' => new AuthUserResource($updated),
            ],
        ]);
    }
}
