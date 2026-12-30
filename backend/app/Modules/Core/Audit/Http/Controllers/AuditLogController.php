<?php

declare(strict_types=1);

namespace App\Modules\Core\Audit\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Access\Cost\CostVisibilityGuard;
use App\Modules\Core\Audit\Http\Requests\ListAuditLogsRequest;
use App\Modules\Core\Audit\Http\Resources\AuditLogResource;
use App\Modules\Core\Audit\Models\AuditLog;
use App\Modules\Core\Audit\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AuditLogController extends Controller
{
    public function __construct(
        private readonly AuditService $auditService,
    ) {
    }

    public function index(ListAuditLogsRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', AuditLog::class);

        /** @var User $viewer */
        $viewer = $request->user();
        CostVisibilityGuard::assertQueryAllowed($request, $viewer);

        $paginator = $this->auditService->list($request->validated(), $viewer);

        return response()->json([
            'data' => AuditLogResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function export(ListAuditLogsRequest $request): StreamedResponse
    {
        Gate::authorize('export', AuditLog::class);

        /** @var User $viewer */
        $viewer = $request->user();
        CostVisibilityGuard::assertQueryAllowed($request, $viewer);

        return $this->auditService->streamCsvExport($request->validated(), $viewer);
    }

    public function show(Request $request, AuditLog $auditLog): JsonResponse
    {
        Gate::authorize('view', $auditLog);

        /** @var User $viewer */
        $viewer = $request->user();
        $visible = $this->auditService->findVisible($auditLog, $viewer);

        return response()->json([
            'data' => new AuditLogResource($visible),
        ]);
    }
}
