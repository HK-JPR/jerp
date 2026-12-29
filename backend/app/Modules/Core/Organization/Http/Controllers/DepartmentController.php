<?php

declare(strict_types=1);

namespace App\Modules\Core\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Organization\Http\Requests\StoreDepartmentRequest;
use App\Modules\Core\Organization\Http\Requests\UpdateDepartmentRequest;
use App\Modules\Core\Organization\Http\Resources\DepartmentResource;
use App\Modules\Core\Organization\Models\Department;
use App\Modules\Core\Organization\Services\DepartmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

final class DepartmentController extends Controller
{
    public function __construct(
        private readonly DepartmentService $departmentService,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Department::class);

        $filter = $request->input('filter', []);
        $filterArray = is_array($filter) ? $filter : [];

        $paginator = $this->departmentService->list([
            'q' => $request->query('q'),
            'is_active' => $filterArray['is_active'] ?? null,
            'sort' => $request->query('sort'),
            'per_page' => $request->query('per_page', 25),
        ]);

        return response()->json([
            'data' => DepartmentResource::collection($paginator->items())->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function show(Department $department): JsonResponse
    {
        Gate::authorize('view', $department);

        return response()->json([
            'data' => new DepartmentResource($department),
        ]);
    }

    public function store(StoreDepartmentRequest $request): JsonResponse
    {
        Gate::authorize('create', Department::class);

        /** @var User $actor */
        $actor = $request->user();

        $department = $this->departmentService->create($request->validated(), $actor);

        return response()->json([
            'data' => new DepartmentResource($department),
        ], Response::HTTP_CREATED);
    }

    public function update(UpdateDepartmentRequest $request, Department $department): JsonResponse
    {
        Gate::authorize('update', $department);

        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->departmentService->update(
            $department,
            $request->validated(),
            $request->integer('version'),
            $actor,
        );

        return response()->json([
            'data' => new DepartmentResource($updated),
        ]);
    }
}
