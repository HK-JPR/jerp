<?php

declare(strict_types=1);

namespace App\Modules\Masters\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Masters\Http\Requests\ChangeMasterStatusRequest;
use App\Modules\Masters\Http\Requests\ListMastersRequest;
use App\Modules\Masters\Http\Requests\SaveTaxCodeRequest;
use App\Modules\Masters\Http\Resources\TaxCodeResource;
use App\Modules\Masters\Models\TaxCode;
use App\Modules\Masters\Services\TaxCodeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class TaxCodeController extends Controller
{
    public function __construct(
        private readonly TaxCodeService $service,
    ) {
    }

    public function effective(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', TaxCode::class);
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:24'],
            'as_of' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);

        $taxCode = $this->service->resolveEffective(
            (string) $validated['code'],
            isset($validated['as_of']) && is_string($validated['as_of']) ? $validated['as_of'] : null,
        );

        return response()->json([
            'data' => $taxCode !== null ? (new TaxCodeResource($taxCode))->resolve($request) : null,
        ]);
    }

    public function index(ListMastersRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', TaxCode::class);
        $paginator = $this->service->list($request->validated());

        return response()->json([
            'data' => TaxCodeResource::collection($paginator->items())->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function show(Request $request, TaxCode $taxCode): JsonResponse
    {
        Gate::authorize('view', $taxCode);

        return response()->json(['data' => (new TaxCodeResource($taxCode))->resolve($request)]);
    }

    public function store(SaveTaxCodeRequest $request): JsonResponse
    {
        Gate::authorize('create', TaxCode::class);
        /** @var User $actor */
        $actor = $request->user();
        $created = $this->service->create($request->validated(), $actor);

        return response()->json(['data' => (new TaxCodeResource($created))->resolve($request)], 201);
    }

    public function update(SaveTaxCodeRequest $request, TaxCode $taxCode): JsonResponse
    {
        Gate::authorize('update', $taxCode);
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->service->update($taxCode, $request->validated(), $actor);

        return response()->json(['data' => (new TaxCodeResource($updated))->resolve($request)]);
    }

    public function activate(ChangeMasterStatusRequest $request, TaxCode $taxCode): JsonResponse
    {
        Gate::authorize('update', $taxCode);
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->service->setActive($taxCode, true, (int) $request->validated('version'), $actor);

        return response()->json(['data' => (new TaxCodeResource($updated))->resolve($request)]);
    }

    public function deactivate(ChangeMasterStatusRequest $request, TaxCode $taxCode): JsonResponse
    {
        Gate::authorize('update', $taxCode);
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->service->setActive($taxCode, false, (int) $request->validated('version'), $actor);

        return response()->json(['data' => (new TaxCodeResource($updated))->resolve($request)]);
    }
}
