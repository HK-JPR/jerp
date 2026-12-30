<?php

declare(strict_types=1);

namespace App\Modules\Core\Calculations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Calculations\Http\Requests\PreviewCalculationRequest;
use App\Modules\Core\Calculations\Services\CalculationPreviewService;
use Illuminate\Http\JsonResponse;

final class CalculationPreviewController extends Controller
{
    public function __construct(
        private readonly CalculationPreviewService $service,
    ) {
    }

    public function __invoke(PreviewCalculationRequest $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return response()->json([
            'data' => $this->service->preview($request->validated(), $actor),
        ]);
    }
}
