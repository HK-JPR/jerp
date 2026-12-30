<?php

declare(strict_types=1);

namespace App\Modules\Core\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Access\Http\Requests\ChangeUserStatusRequest;
use App\Modules\Core\Access\Http\Requests\ListUsersRequest;
use App\Modules\Core\Access\Http\Requests\StoreUserRequest;
use App\Modules\Core\Access\Http\Requests\UpdateUserRequest;
use App\Modules\Core\Access\Http\Resources\UserResource;
use App\Modules\Core\Access\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

final class UserController extends Controller
{
    public function __construct(
        private readonly UserService $userService,
    ) {
    }

    public function index(ListUsersRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        $paginator = $this->userService->list($request->validated());

        return response()->json([
            'data' => UserResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        Gate::authorize('create', User::class);

        /** @var User $actor */
        $actor = $request->user();
        $user = $this->userService->create($request->validated(), $actor);

        return response()->json([
            'data' => new UserResource($user),
        ], Response::HTTP_CREATED);
    }

    public function show(User $user): JsonResponse
    {
        Gate::authorize('view', $user);

        return response()->json([
            'data' => new UserResource($user->load(['roles.permissions'])),
        ]);
    }

    public function update(UpdateUserRequest $request, User $user): JsonResponse
    {
        Gate::authorize('update', $user);

        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->userService->update($user, $request->validated(), $actor);

        return response()->json([
            'data' => new UserResource($updated),
        ]);
    }

    public function activate(ChangeUserStatusRequest $request, User $user): JsonResponse
    {
        Gate::authorize('update', $user);

        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->userService->setActive($user, true, $request->integer('version'), $actor);

        return response()->json([
            'data' => new UserResource($updated),
        ]);
    }

    public function deactivate(ChangeUserStatusRequest $request, User $user): JsonResponse
    {
        Gate::authorize('update', $user);

        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->userService->setActive($user, false, $request->integer('version'), $actor);

        return response()->json([
            'data' => new UserResource($updated),
        ]);
    }
}
