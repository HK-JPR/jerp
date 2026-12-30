<?php

declare(strict_types=1);

namespace App\Modules\Masters\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Masters\Http\Requests\ChangeMasterStatusRequest;
use App\Modules\Masters\Http\Requests\ListMastersRequest;
use App\Modules\Masters\Http\Requests\SavePurityRequest;
use App\Modules\Masters\Http\Resources\PurityResource;
use App\Modules\Masters\Models\Purity;
use App\Modules\Masters\Services\PurityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class PurityController extends Controller
{
    public function __construct(
        private readonly PurityService $service,
    ) {
    }

    public function index(ListMastersRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Purity::class);
        $paginator = $this->service->list($request->validated());

        return response()->json([
            'data' => PurityResource::collection($paginator->items())->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function show(Request $request, Purity $purity): JsonResponse
    {
        Gate::authorize('view', $purity);
        $purity->load('metal:id,code,name');

        return response()->json(['data' => (new PurityResource($purity))->resolve($request)]);
    }

    public function store(SavePurityRequest $request): JsonResponse
    {
        Gate::authorize('create', Purity::class);
        /** @var User $actor */
        $actor = $request->user();
        $created = $this->service->create($request->validated(), $actor);

        return response()->json(['data' => (new PurityResource($created))->resolve($request)], 201);
    }

    public function update(SavePurityRequest $request, Purity $purity): JsonResponse
    {
        Gate::authorize('update', $purity);
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->service->update($purity, $request->validated(), $actor);

        return response()->json(['data' => (new PurityResource($updated))->resolve($request)]);
    }

    public function activate(ChangeMasterStatusRequest $request, Purity $purity): JsonResponse
    {
        Gate::authorize('update', $purity);
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->service->setActive($purity, true, (int) $request->validated('version'), $actor);

        return response()->json(['data' => (new PurityResource($updated))->resolve($request)]);
    }

    public function deactivate(ChangeMasterStatusRequest $request, Purity $purity): JsonResponse
    {
        Gate::authorize('update', $purity);
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->service->setActive($purity, false, (int) $request->validated('version'), $actor);

        return response()->json(['data' => (new PurityResource($updated))->resolve($request)]);
    }
}
