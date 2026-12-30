<?php

declare(strict_types=1);

namespace App\Modules\Masters\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Masters\Http\Requests\ChangeMasterStatusRequest;
use App\Modules\Masters\Http\Requests\ListMastersRequest;
use App\Modules\Masters\Http\Requests\SaveChargeChartRequest;
use App\Modules\Masters\Http\Resources\ChargeChartResource;
use App\Modules\Masters\Models\ChargeChart;
use App\Modules\Masters\Services\ChargeChartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class ChargeChartController extends Controller
{
    public function __construct(
        private readonly ChargeChartService $service,
    ) {
    }

    public function index(ListMastersRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', ChargeChart::class);
        $paginator = $this->service->list($request->validated());

        return response()->json([
            'data' => ChargeChartResource::collection($paginator->items())->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function show(Request $request, ChargeChart $chargeChart): JsonResponse
    {
        Gate::authorize('view', $chargeChart);

        return response()->json(['data' => (new ChargeChartResource($chargeChart))->resolve($request)]);
    }

    public function store(SaveChargeChartRequest $request): JsonResponse
    {
        Gate::authorize('create', ChargeChart::class);
        /** @var User $actor */
        $actor = $request->user();
        $created = $this->service->create($request->validated(), $actor);

        return response()->json(['data' => (new ChargeChartResource($created))->resolve($request)], 201);
    }

    public function update(SaveChargeChartRequest $request, ChargeChart $chargeChart): JsonResponse
    {
        Gate::authorize('update', $chargeChart);
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->service->update($chargeChart, $request->validated(), $actor);

        return response()->json(['data' => (new ChargeChartResource($updated))->resolve($request)]);
    }

    public function activate(ChangeMasterStatusRequest $request, ChargeChart $chargeChart): JsonResponse
    {
        Gate::authorize('update', $chargeChart);
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->service->setActive($chargeChart, true, (int) $request->validated('version'), $actor);

        return response()->json(['data' => (new ChargeChartResource($updated))->resolve($request)]);
    }

    public function deactivate(ChangeMasterStatusRequest $request, ChargeChart $chargeChart): JsonResponse
    {
        Gate::authorize('update', $chargeChart);
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->service->setActive($chargeChart, false, (int) $request->validated('version'), $actor);

        return response()->json(['data' => (new ChargeChartResource($updated))->resolve($request)]);
    }
}
