<?php

declare(strict_types=1);

namespace App\Modules\Core\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Access\Http\Requests\SwitchActiveScopeRequest;
use App\Modules\Core\Access\Http\Requests\UpdateUserScopesRequest;
use App\Modules\Core\Access\Services\UserScopeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class UserScopeController extends Controller
{
    public function __construct(
        private readonly UserScopeService $userScopeService,
    ) {
    }

    public function show(User $user): JsonResponse
    {
        Gate::authorize('viewScope', $user);

        return response()->json([
            'data' => $this->userScopeService->matrixForUser($user),
        ]);
    }

    public function update(UpdateUserScopesRequest $request, User $user): JsonResponse
    {
        Gate::authorize('updateScope', $user);

        /** @var User $actor */
        $actor = $request->user();

        /** @var list<array{location_id: int|string, department_id: int|string}> $scopes */
        $scopes = $request->validated('scopes');

        $matrix = $this->userScopeService->syncScopes(
            $user,
            $scopes,
            $request->integer('version'),
            $actor,
        );

        return response()->json([
            'data' => $matrix,
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => $this->userScopeService->switcherPayload($request, $user),
        ]);
    }

    public function switchActive(SwitchActiveScopeRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $locationId = $request->filled('location_id') ? $request->integer('location_id') : null;
        $departmentId = $request->filled('department_id') ? $request->integer('department_id') : null;

        return response()->json([
            'data' => $this->userScopeService->switchActiveScope($request, $user, $locationId, $departmentId),
        ]);
    }
}
