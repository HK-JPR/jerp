<?php

declare(strict_types=1);

namespace App\Modules\Core\Settings\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Organization\Models\Company;
use App\Modules\Core\Organization\Models\Location;
use App\Modules\Core\Settings\Http\Requests\ListNumberSeriesRequest;
use App\Modules\Core\Settings\Http\Requests\StoreNumberSeriesRequest;
use App\Modules\Core\Settings\Http\Requests\UpdateNumberSeriesRequest;
use App\Modules\Core\Settings\Http\Resources\NumberSeriesResource;
use App\Modules\Core\Settings\Models\NumberSeries;
use App\Modules\Core\Settings\Services\NumberSeriesService;
use App\Modules\Core\Settings\Support\DocTypeRegistry;
use App\Support\India\FinancialYear;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

final class NumberSeriesController extends Controller
{
    public function __construct(
        private readonly NumberSeriesService $numberSeriesService,
    ) {
    }

    public function index(ListNumberSeriesRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', NumberSeries::class);

        $paginator = $this->numberSeriesService->list($request->validated());
        $locations = Location::query()
            ->select(['id', 'code', 'name', 'is_active'])
            ->orderBy('code')
            ->get();
        $startMonth = (int) (Company::query()->value('financial_year_start_month') ?? FinancialYear::DEFAULT_START_MONTH);

        return response()->json([
            'data' => NumberSeriesResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'doc_types' => DocTypeRegistry::all(),
                'locations' => $locations,
                'current_fin_year' => FinancialYear::current($startMonth),
                'gst_max_length' => DocTypeRegistry::GST_MAX_NUMBER_LENGTH,
            ],
        ]);
    }

    public function store(StoreNumberSeriesRequest $request): JsonResponse
    {
        Gate::authorize('create', NumberSeries::class);

        /** @var User $user */
        $user = $request->user();
        $created = $this->numberSeriesService->create($request->validated(), $user);

        return response()->json([
            'data' => new NumberSeriesResource($created),
        ], Response::HTTP_CREATED);
    }

    public function update(UpdateNumberSeriesRequest $request, NumberSeries $numberSeries): JsonResponse
    {
        Gate::authorize('update', $numberSeries);

        /** @var User $user */
        $user = $request->user();
        $updated = $this->numberSeriesService->update($numberSeries, $request->validated(), $user);

        return response()->json([
            'data' => new NumberSeriesResource($updated),
        ]);
    }
}
