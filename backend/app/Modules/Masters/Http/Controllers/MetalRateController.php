<?php

declare(strict_types=1);

namespace App\Modules\Masters\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Masters\Http\Requests\ListMastersRequest;
use App\Modules\Masters\Http\Requests\StoreMetalRateRequest;
use App\Modules\Masters\Http\Resources\MetalRateResource;
use App\Modules\Masters\Models\MetalRate;
use App\Modules\Masters\Services\MetalRateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class MetalRateController extends Controller
{
    public function __construct(
        private readonly MetalRateService $service,
    ) {
    }

    public function today(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', MetalRate::class);

        $validated = $request->validate([
            'location_id' => ['sometimes', 'nullable', 'integer', 'exists:locations,id'],
            'date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);

        $locationId = isset($validated['location_id']) ? (int) $validated['location_id'] : null;
        $date = isset($validated['date']) && is_string($validated['date']) ? $validated['date'] : null;

        return response()->json([
            'data' => $this->service->todayBoard($locationId, $date),
        ]);
    }

    public function index(ListMastersRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', MetalRate::class);
        $paginator = $this->service->listHistory($request->validated());

        return response()->json([
            'data' => MetalRateResource::collection($paginator->items())->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function store(StoreMetalRateRequest $request): JsonResponse
    {
        Gate::authorize('create', MetalRate::class);
        /** @var User $actor */
        $actor = $request->user();
        $created = $this->service->create($request->validated(), $actor);

        return response()->json(['data' => (new MetalRateResource($created))->resolve($request)], 201);
    }
}
