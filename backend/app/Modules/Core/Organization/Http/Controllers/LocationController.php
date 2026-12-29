<?php

declare(strict_types=1);

namespace App\Modules\Core\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Organization\Http\Requests\ChangeLocationStatusRequest;
use App\Modules\Core\Organization\Http\Requests\ListLocationsRequest;
use App\Modules\Core\Organization\Http\Requests\StoreLocationRequest;
use App\Modules\Core\Organization\Http\Requests\UpdateLocationRequest;
use App\Modules\Core\Organization\Http\Resources\LocationResource;
use App\Modules\Core\Organization\Models\Location;
use App\Modules\Core\Organization\Services\LocationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

final class LocationController extends Controller
{
    public function __construct(
        private readonly LocationService $locationService,
    ) {
    }

    public function index(ListLocationsRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Location::class);

        $paginator = $this->locationService->list($request->validated());

        return response()->json([
            'data' => LocationResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function store(StoreLocationRequest $request): JsonResponse
    {
        Gate::authorize('create', Location::class);

        /** @var User $user */
        $user = $request->user();
        $location = $this->locationService->create($request->validated(), $user);

        return response()->json([
            'data' => new LocationResource($location),
        ], Response::HTTP_CREATED);
    }

    public function show(Location $location): JsonResponse
    {
        Gate::authorize('view', $location);

        return response()->json([
            'data' => new LocationResource($location),
        ]);
    }

    public function update(UpdateLocationRequest $request, Location $location): JsonResponse
    {
        Gate::authorize('update', $location);

        /** @var User $user */
        $user = $request->user();
        $updated = $this->locationService->update($location, $request->validated(), $user);

        return response()->json([
            'data' => new LocationResource($updated),
        ]);
    }

    public function activate(ChangeLocationStatusRequest $request, Location $location): JsonResponse
    {
        Gate::authorize('update', $location);

        /** @var User $user */
        $user = $request->user();
        $updated = $this->locationService->setActive($location, true, $request->integer('version'), $user);

        return response()->json([
            'data' => new LocationResource($updated),
        ]);
    }

    public function deactivate(ChangeLocationStatusRequest $request, Location $location): JsonResponse
    {
        Gate::authorize('update', $location);

        /** @var User $user */
        $user = $request->user();
        $updated = $this->locationService->setActive($location, false, $request->integer('version'), $user);

        return response()->json([
            'data' => new LocationResource($updated),
        ]);
    }
}
