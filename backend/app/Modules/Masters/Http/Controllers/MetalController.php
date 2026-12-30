<?php

declare(strict_types=1);

namespace App\Modules\Masters\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Masters\Http\Requests\ChangeMasterStatusRequest;
use App\Modules\Masters\Http\Requests\ListMastersRequest;
use App\Modules\Masters\Http\Requests\SaveMetalRequest;
use App\Modules\Masters\Http\Resources\MetalResource;
use App\Modules\Masters\Models\Metal;
use App\Modules\Masters\Services\MetalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class MetalController extends Controller
{
    public function __construct(
        private readonly MetalService $service,
    ) {
    }

    public function index(ListMastersRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Metal::class);
        $paginator = $this->service->list($request->validated());

        return response()->json([
            'data' => MetalResource::collection($paginator->items())->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function show(Request $request, Metal $metal): JsonResponse
    {
        Gate::authorize('view', $metal);
        $metal->loadCount('purities');

        return response()->json(['data' => (new MetalResource($metal))->resolve($request)]);
    }

    public function store(SaveMetalRequest $request): JsonResponse
    {
        Gate::authorize('create', Metal::class);
        /** @var User $actor */
        $actor = $request->user();
        $created = $this->service->create($request->validated(), $actor);

        return response()->json(['data' => (new MetalResource($created))->resolve($request)], 201);
    }

    public function update(SaveMetalRequest $request, Metal $metal): JsonResponse
    {
        Gate::authorize('update', $metal);
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->service->update($metal, $request->validated(), $actor);

        return response()->json(['data' => (new MetalResource($updated))->resolve($request)]);
    }

    public function activate(ChangeMasterStatusRequest $request, Metal $metal): JsonResponse
    {
        Gate::authorize('update', $metal);
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->service->setActive($metal, true, (int) $request->validated('version'), $actor);

        return response()->json(['data' => (new MetalResource($updated))->resolve($request)]);
    }

    public function deactivate(ChangeMasterStatusRequest $request, Metal $metal): JsonResponse
    {
        Gate::authorize('update', $metal);
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->service->setActive($metal, false, (int) $request->validated('version'), $actor);

        return response()->json(['data' => (new MetalResource($updated))->resolve($request)]);
    }
}
