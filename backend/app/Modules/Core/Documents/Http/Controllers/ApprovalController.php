<?php

declare(strict_types=1);

namespace App\Modules\Core\Documents\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Documents\Http\Requests\DecideApprovalRequest;
use App\Modules\Core\Documents\Http\Requests\ListApprovalsRequest;
use App\Modules\Core\Documents\Http\Resources\ApprovalResource;
use App\Modules\Core\Documents\Models\Approval;
use App\Modules\Core\Documents\Services\ApprovalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class ApprovalController extends Controller
{
    public function __construct(
        private readonly ApprovalService $approvalService,
    ) {
    }

    public function index(ListApprovalsRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Approval::class);

        /** @var User $viewer */
        $viewer = $request->user();
        $paginator = $this->approvalService->list($request->validated(), $viewer);

        return response()->json([
            'data' => ApprovalResource::collection($paginator->items())->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function show(Request $request, Approval $approval): JsonResponse
    {
        Gate::authorize('view', $approval);

        $visible = $this->approvalService->findVisible($approval);

        return response()->json([
            'data' => (new ApprovalResource($visible))->resolve($request),
        ]);
    }

    public function approve(DecideApprovalRequest $request, Approval $approval): JsonResponse
    {
        Gate::authorize('decide', $approval);

        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();

        $decided = $this->approvalService->decide(
            $approval,
            Approval::STATUS_APPROVED,
            isset($validated['note']) && is_string($validated['note']) ? $validated['note'] : null,
            (int) $validated['version'],
            $actor,
        );

        return response()->json([
            'data' => (new ApprovalResource($decided))->resolve($request),
        ]);
    }

    public function reject(DecideApprovalRequest $request, Approval $approval): JsonResponse
    {
        Gate::authorize('decide', $approval);

        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();

        $decided = $this->approvalService->decide(
            $approval,
            Approval::STATUS_REJECTED,
            isset($validated['note']) && is_string($validated['note']) ? $validated['note'] : null,
            (int) $validated['version'],
            $actor,
        );

        return response()->json([
            'data' => (new ApprovalResource($decided))->resolve($request),
        ]);
    }
}
