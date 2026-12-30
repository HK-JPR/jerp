<?php

declare(strict_types=1);

namespace App\Modules\Masters\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Masters\Http\Requests\ChangeMasterStatusRequest;
use App\Modules\Masters\Http\Requests\ListMastersRequest;
use App\Modules\Masters\Http\Requests\SaveCategoryRequest;
use App\Modules\Masters\Http\Resources\CategoryResource;
use App\Modules\Masters\Models\Category;
use App\Modules\Masters\Services\CategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class CategoryController extends Controller
{
    public function __construct(
        private readonly CategoryService $service,
    ) {
    }

    public function index(ListMastersRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Category::class);
        $paginator = $this->service->list($request->validated());

        return response()->json([
            'data' => CategoryResource::collection($paginator->items())->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function show(Request $request, Category $category): JsonResponse
    {
        Gate::authorize('view', $category);
        $category->load(['parent:id,name', 'metal:id,code,name', 'taxCode:id,code,name,rate'])->loadCount(['children', 'items']);

        return response()->json(['data' => (new CategoryResource($category))->resolve($request)]);
    }

    public function store(SaveCategoryRequest $request): JsonResponse
    {
        Gate::authorize('create', Category::class);
        /** @var User $actor */
        $actor = $request->user();
        $created = $this->service->create($request->validated(), $actor);

        return response()->json(['data' => (new CategoryResource($created))->resolve($request)], 201);
    }

    public function update(SaveCategoryRequest $request, Category $category): JsonResponse
    {
        Gate::authorize('update', $category);
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->service->update($category, $request->validated(), $actor);

        return response()->json(['data' => (new CategoryResource($updated))->resolve($request)]);
    }

    public function activate(ChangeMasterStatusRequest $request, Category $category): JsonResponse
    {
        Gate::authorize('update', $category);
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->service->setActive($category, true, (int) $request->validated('version'), $actor);

        return response()->json(['data' => (new CategoryResource($updated))->resolve($request)]);
    }

    public function deactivate(ChangeMasterStatusRequest $request, Category $category): JsonResponse
    {
        Gate::authorize('update', $category);
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->service->setActive($category, false, (int) $request->validated('version'), $actor);

        return response()->json(['data' => (new CategoryResource($updated))->resolve($request)]);
    }
}
