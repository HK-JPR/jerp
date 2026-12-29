<?php

declare(strict_types=1);

namespace App\Modules\Core\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Organization\Http\Requests\StoreLocationRequest;
use App\Modules\Core\Organization\Http\Requests\UpdateLocationRequest;
use App\Modules\Core\Organization\Http\Resources\LocationResource;
use App\Modules\Core\Organization\Models\Location;
use App\Modules\Core\Organization\Services\LocationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

final class LocationController extends Controller
{
    public function __construct(
        private readonly LocationService $locationService,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Location::class);

        $filter = $request->input('filter', []);
        $filterArray = is_array($filter) ? $filter : [];

        $paginator = $this->locationService->list([
            'q' => $request->query('q'),
            'is_active' => $filterArray['is_active'] ?? null,
            'state_code' => $filterArray['state_code'] ?? null,
            'sort' => $request->query('sort'),
            'per_page' => $request->query('per_page', 25),
        ]);

        return response()->json([
            'data' => LocationResource::collection($paginator->items())->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function show(Location $location): JsonResponse
    {
        Gate::authorize('view', $location);

        return response()->json([
            'data' => new LocationResource($location),
        ]);
    }

    public function store(StoreLocationRequest $request): JsonResponse
    {
        Gate::authorize('create', Location::class);

        /** @var User $actor */
        $actor = $request->user();

        $location = $this->locationService->create($request->validated(), $actor);

        return response()->json([
            'data' => new LocationResource($location),
        ], Response::HTTP_CREATED);
    }

    public function update(UpdateLocationRequest $request, Location $location): JsonResponse
    {
        Gate::authorize('update', $location);

        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->locationService->update(
            $location,
            $request->validated(),
            $request->integer('version'),
            $actor,
        );

        return response()->json([
            'data' => new LocationResource($updated),
        ]);
    }
}
