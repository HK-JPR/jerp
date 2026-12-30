<?php

declare(strict_types=1);

namespace App\Modules\Masters\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Masters\Http\Requests\ChangeMasterStatusRequest;
use App\Modules\Masters\Http\Requests\ListMastersRequest;
use App\Modules\Masters\Http\Requests\SavePartyRequest;
use App\Modules\Masters\Http\Resources\PartyResource;
use App\Modules\Masters\Models\Party;
use App\Modules\Masters\Services\PartyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class PartyController extends Controller
{
    public function __construct(
        private readonly PartyService $service,
    ) {
    }

    public function index(ListMastersRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Party::class);
        $paginator = $this->service->list($request->validated());

        return response()->json([
            'data' => PartyResource::collection($paginator->items())->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function show(Request $request, Party $party): JsonResponse
    {
        Gate::authorize('view', $party);

        return response()->json(['data' => (new PartyResource($party))->resolve($request)]);
    }

    public function store(SavePartyRequest $request): JsonResponse
    {
        Gate::authorize('create', Party::class);
        /** @var User $actor */
        $actor = $request->user();
        $created = $this->service->create($request->validated(), $actor);

        return response()->json(['data' => (new PartyResource($created))->resolve($request)], 201);
    }

    public function update(SavePartyRequest $request, Party $party): JsonResponse
    {
        Gate::authorize('update', $party);
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->service->update($party, $request->validated(), $actor);

        return response()->json(['data' => (new PartyResource($updated))->resolve($request)]);
    }

    public function activate(ChangeMasterStatusRequest $request, Party $party): JsonResponse
    {
        Gate::authorize('update', $party);
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->service->setActive($party, true, (int) $request->validated('version'), $actor);

        return response()->json(['data' => (new PartyResource($updated))->resolve($request)]);
    }

    public function deactivate(ChangeMasterStatusRequest $request, Party $party): JsonResponse
    {
        Gate::authorize('update', $party);
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->service->setActive($party, false, (int) $request->validated('version'), $actor);

        return response()->json(['data' => (new PartyResource($updated))->resolve($request)]);
    }

    public function revealPan(Request $request, Party $party): JsonResponse
    {
        Gate::authorize('revealPan', $party);
        /** @var User $actor */
        $actor = $request->user();
        $pan = $this->service->revealPan($party, $actor);

        return response()->json([
            'data' => [
                'party_id' => $party->id,
                'pan' => $pan,
                'pan_masked' => $party->pan_masked,
            ],
        ]);
    }
}
