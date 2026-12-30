<?php

declare(strict_types=1);

namespace App\Modules\Core\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Organization\Http\Requests\ChangeDepartmentStatusRequest;
use App\Modules\Core\Organization\Http\Requests\ListDepartmentsRequest;
use App\Modules\Core\Organization\Http\Requests\StoreDepartmentRequest;
use App\Modules\Core\Organization\Http\Requests\UpdateDepartmentRequest;
use App\Modules\Core\Organization\Http\Resources\DepartmentResource;
use App\Modules\Core\Organization\Models\Department;
use App\Modules\Core\Organization\Services\DepartmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

final class DepartmentController extends Controller
{
    public function __construct(
        private readonly DepartmentService $departmentService,
    ) {
    }

    public function index(ListDepartmentsRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Department::class);

        $paginator = $this->departmentService->list($request->validated());

        return response()->json([
            'data' => DepartmentResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function store(StoreDepartmentRequest $request): JsonResponse
    {
        Gate::authorize('create', Department::class);

        /** @var User $user */
        $user = $request->user();
        $department = $this->departmentService->create($request->validated(), $user);

        return response()->json([
            'data' => new DepartmentResource($department),
        ], Response::HTTP_CREATED);
    }

    public function show(Department $department): JsonResponse
    {
        Gate::authorize('view', $department);

        return response()->json([
            'data' => new DepartmentResource($department),
        ]);
    }

    public function update(UpdateDepartmentRequest $request, Department $department): JsonResponse
    {
        Gate::authorize('update', $department);

        /** @var User $user */
        $user = $request->user();
        $updated = $this->departmentService->update($department, $request->validated(), $user);

        return response()->json([
            'data' => new DepartmentResource($updated),
        ]);
    }

    public function activate(ChangeDepartmentStatusRequest $request, Department $department): JsonResponse
    {
        Gate::authorize('update', $department);

        /** @var User $user */
        $user = $request->user();
        $updated = $this->departmentService->setActive($department, true, $request->integer('version'), $user);

        return response()->json([
            'data' => new DepartmentResource($updated),
        ]);
    }

    public function deactivate(ChangeDepartmentStatusRequest $request, Department $department): JsonResponse
    {
        Gate::authorize('update', $department);

        /** @var User $user */
        $user = $request->user();
        $updated = $this->departmentService->setActive($department, false, $request->integer('version'), $user);

        return response()->json([
            'data' => new DepartmentResource($updated),
        ]);
    }
}
