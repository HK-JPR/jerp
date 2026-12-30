<?php

declare(strict_types=1);

namespace App\Modules\Masters\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Masters\Http\Requests\ChangeMasterStatusRequest;
use App\Modules\Masters\Http\Requests\ListMastersRequest;
use App\Modules\Masters\Http\Requests\SaveItemRequest;
use App\Modules\Masters\Http\Resources\ItemResource;
use App\Modules\Masters\Models\Item;
use App\Modules\Masters\Services\ItemService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class ItemController extends Controller
{
    public function __construct(
        private readonly ItemService $service,
    ) {
    }

    public function index(ListMastersRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Item::class);
        $paginator = $this->service->list($request->validated());

        return response()->json([
            'data' => ItemResource::collection($paginator->items())->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function show(Request $request, Item $item): JsonResponse
    {
        Gate::authorize('view', $item);
        $item->load(['category:id,name,hsn_code', 'defaultMakingChart:id,name']);

        return response()->json(['data' => (new ItemResource($item))->resolve($request)]);
    }

    public function store(SaveItemRequest $request): JsonResponse
    {
        Gate::authorize('create', Item::class);
        /** @var User $actor */
        $actor = $request->user();
        $created = $this->service->create($request->validated(), $actor);

        return response()->json(['data' => (new ItemResource($created))->resolve($request)], 201);
    }

    public function update(SaveItemRequest $request, Item $item): JsonResponse
    {
        Gate::authorize('update', $item);
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->service->update($item, $request->validated(), $actor);

        return response()->json(['data' => (new ItemResource($updated))->resolve($request)]);
    }

    public function activate(ChangeMasterStatusRequest $request, Item $item): JsonResponse
    {
        Gate::authorize('update', $item);
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->service->setActive($item, true, (int) $request->validated('version'), $actor);

        return response()->json(['data' => (new ItemResource($updated))->resolve($request)]);
    }

    public function deactivate(ChangeMasterStatusRequest $request, Item $item): JsonResponse
    {
        Gate::authorize('update', $item);
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->service->setActive($item, false, (int) $request->validated('version'), $actor);

        return response()->json(['data' => (new ItemResource($updated))->resolve($request)]);
    }
}
