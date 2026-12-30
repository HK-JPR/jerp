<?php

declare(strict_types=1);

namespace App\Modules\Masters\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Masters\Http\Requests\ChangeMasterStatusRequest;
use App\Modules\Masters\Http\Requests\ListMastersRequest;
use App\Modules\Masters\Http\Requests\SaveStoneRequest;
use App\Modules\Masters\Http\Resources\StoneResource;
use App\Modules\Masters\Models\Stone;
use App\Modules\Masters\Services\StoneService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class StoneController extends Controller
{
    public function __construct(
        private readonly StoneService $service,
    ) {
    }

    public function index(ListMastersRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Stone::class);
        $paginator = $this->service->list($request->validated());

        return response()->json([
            'data' => StoneResource::collection($paginator->items())->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function show(Request $request, Stone $stone): JsonResponse
    {
        Gate::authorize('view', $stone);

        return response()->json(['data' => (new StoneResource($stone))->resolve($request)]);
    }

    public function store(SaveStoneRequest $request): JsonResponse
    {
        Gate::authorize('create', Stone::class);
        /** @var User $actor */
        $actor = $request->user();
        $created = $this->service->create($request->validated(), $actor);

        return response()->json(['data' => (new StoneResource($created))->resolve($request)], 201);
    }

    public function update(SaveStoneRequest $request, Stone $stone): JsonResponse
    {
        Gate::authorize('update', $stone);
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->service->update($stone, $request->validated(), $actor);

        return response()->json(['data' => (new StoneResource($updated))->resolve($request)]);
    }

    public function activate(ChangeMasterStatusRequest $request, Stone $stone): JsonResponse
    {
        Gate::authorize('update', $stone);
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->service->setActive($stone, true, (int) $request->validated('version'), $actor);

        return response()->json(['data' => (new StoneResource($updated))->resolve($request)]);
    }

    public function deactivate(ChangeMasterStatusRequest $request, Stone $stone): JsonResponse
    {
        Gate::authorize('update', $stone);
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->service->setActive($stone, false, (int) $request->validated('version'), $actor);

        return response()->json(['data' => (new StoneResource($updated))->resolve($request)]);
    }
}
