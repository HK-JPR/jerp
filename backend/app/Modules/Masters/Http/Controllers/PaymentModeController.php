<?php

declare(strict_types=1);

namespace App\Modules\Masters\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Masters\Http\Requests\ChangeMasterStatusRequest;
use App\Modules\Masters\Http\Requests\ListMastersRequest;
use App\Modules\Masters\Http\Requests\SavePaymentModeRequest;
use App\Modules\Masters\Http\Resources\PaymentModeResource;
use App\Modules\Masters\Models\PaymentMode;
use App\Modules\Masters\Services\PaymentModeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class PaymentModeController extends Controller
{
    public function __construct(
        private readonly PaymentModeService $service,
    ) {
    }

    public function index(ListMastersRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', PaymentMode::class);
        $paginator = $this->service->list($request->validated());

        return response()->json([
            'data' => PaymentModeResource::collection($paginator->items())->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function show(Request $request, PaymentMode $paymentMode): JsonResponse
    {
        Gate::authorize('view', $paymentMode);

        return response()->json(['data' => (new PaymentModeResource($paymentMode))->resolve($request)]);
    }

    public function store(SavePaymentModeRequest $request): JsonResponse
    {
        Gate::authorize('create', PaymentMode::class);
        /** @var User $actor */
        $actor = $request->user();
        $created = $this->service->create($request->validated(), $actor);

        return response()->json(['data' => (new PaymentModeResource($created))->resolve($request)], 201);
    }

    public function update(SavePaymentModeRequest $request, PaymentMode $paymentMode): JsonResponse
    {
        Gate::authorize('update', $paymentMode);
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->service->update($paymentMode, $request->validated(), $actor);

        return response()->json(['data' => (new PaymentModeResource($updated))->resolve($request)]);
    }

    public function activate(ChangeMasterStatusRequest $request, PaymentMode $paymentMode): JsonResponse
    {
        Gate::authorize('update', $paymentMode);
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->service->setActive($paymentMode, true, (int) $request->validated('version'), $actor);

        return response()->json(['data' => (new PaymentModeResource($updated))->resolve($request)]);
    }

    public function deactivate(ChangeMasterStatusRequest $request, PaymentMode $paymentMode): JsonResponse
    {
        Gate::authorize('update', $paymentMode);
        /** @var User $actor */
        $actor = $request->user();
        $updated = $this->service->setActive($paymentMode, false, (int) $request->validated('version'), $actor);

        return response()->json(['data' => (new PaymentModeResource($updated))->resolve($request)]);
    }
}
