<?php

declare(strict_types=1);

namespace App\Modules\Core\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Access\Http\Requests\DeleteRoleRequest;
use App\Modules\Core\Access\Http\Requests\ListRolesRequest;
use App\Modules\Core\Access\Http\Requests\StoreRoleRequest;
use App\Modules\Core\Access\Http\Requests\UpdateRoleRequest;
use App\Modules\Core\Access\Http\Resources\RoleResource;
use App\Modules\Core\Access\Models\Role;
use App\Modules\Core\Access\Services\RoleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class RoleController extends Controller
{
    public function __construct(
        private readonly RoleService $roleService,
    ) {
    }

    public function index(ListRolesRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Role::class);

        $paginator = $this->roleService->list($request->validated());

        return response()->json([
            'data' => RoleResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function store(StoreRoleRequest $request): JsonResponse
    {
        Gate::authorize('create', Role::class);

        /** @var User $actor */
        $actor = $request->user();
        $role = $this->roleService->create($request->validated(), $actor);

        return response()->json([
            'data' => new RoleResource($role),
        ], HttpResponse::HTTP_CREATED);
    }

    public function show(Role $role): JsonResponse
    {
        Gate::authorize('view', $role);

        return response()->json([
            'data' => new RoleResource($role->load('permissions')->loadCount(['permissions', 'users'])),
        ]);
    }

    public function update(UpdateRoleRequest $request, Role $role): JsonResponse
    {
        Gate::authorize('update', $role);

        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->roleService->update($role, $request->validated(), $actor);

        return response()->json([
            'data' => new RoleResource($updated),
        ]);
    }

    public function destroy(DeleteRoleRequest $request, Role $role): Response
    {
        Gate::authorize('delete', $role);

        $this->roleService->delete($role, $request->integer('version'));

        return response()->noContent();
    }
}
