<?php

declare(strict_types=1);

namespace App\Modules\Core\Documents\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Documents\Http\Requests\ListWorkflowsRequest;
use App\Modules\Core\Documents\Http\Requests\PublishWorkflowRequest;
use App\Modules\Core\Documents\Http\Requests\StoreWorkflowRequest;
use App\Modules\Core\Documents\Http\Requests\UpdateWorkflowRequest;
use App\Modules\Core\Documents\Http\Resources\WorkflowDefinitionResource;
use App\Modules\Core\Documents\Models\WorkflowDefinition;
use App\Modules\Core\Documents\Services\WorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class WorkflowController extends Controller
{
    public function __construct(
        private readonly WorkflowService $workflowService,
    ) {
    }

    public function registry(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', WorkflowDefinition::class);

        return response()->json([
            'data' => $this->workflowService->registryMetadata(),
        ]);
    }

    public function index(ListWorkflowsRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', WorkflowDefinition::class);

        $paginator = $this->workflowService->list($request->validated());

        return response()->json([
            'data' => WorkflowDefinitionResource::collection($paginator->items())->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function show(Request $request, WorkflowDefinition $workflow): JsonResponse
    {
        Gate::authorize('view', $workflow);
        $workflow->load('publisher:id,name,email');

        return response()->json([
            'data' => (new WorkflowDefinitionResource($workflow))->resolve($request),
        ]);
    }

    public function store(StoreWorkflowRequest $request): JsonResponse
    {
        Gate::authorize('create', WorkflowDefinition::class);

        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();

        /** @var array<string, mixed> $definition */
        $definition = $validated['definition'];

        $created = $this->workflowService->createDraft(
            (string) $validated['doc_type'],
            $definition,
            $actor,
        );

        return response()->json([
            'data' => (new WorkflowDefinitionResource($created))->resolve($request),
        ], 201);
    }

    public function update(UpdateWorkflowRequest $request, WorkflowDefinition $workflow): JsonResponse
    {
        Gate::authorize('update', $workflow);

        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();

        /** @var array<string, mixed> $definition */
        $definition = $validated['definition'];

        $updated = $this->workflowService->updateDraft(
            $workflow,
            $definition,
            (int) $validated['lock_version'],
            $actor,
        );

        return response()->json([
            'data' => (new WorkflowDefinitionResource($updated))->resolve($request),
        ]);
    }

    public function publish(PublishWorkflowRequest $request, WorkflowDefinition $workflow): JsonResponse
    {
        Gate::authorize('publish', $workflow);

        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();

        $published = $this->workflowService->publish(
            $workflow,
            (int) $validated['lock_version'],
            $actor,
        );

        return response()->json([
            'data' => (new WorkflowDefinitionResource($published))->resolve($request),
        ]);
    }

    public function clone(Request $request, WorkflowDefinition $workflow): JsonResponse
    {
        Gate::authorize('clone', $workflow);

        /** @var User $actor */
        $actor = $request->user();

        $cloned = $this->workflowService->cloneToDraft($workflow, $actor);

        return response()->json([
            'data' => (new WorkflowDefinitionResource($cloned))->resolve($request),
        ], 201);
    }
}
