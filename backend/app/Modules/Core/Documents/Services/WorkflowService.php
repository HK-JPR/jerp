<?php

declare(strict_types=1);

namespace App\Modules\Core\Documents\Services;

use App\Models\User;
use App\Modules\Core\Access\Models\Role;
use App\Modules\Core\Access\Support\PermissionRegistry;
use App\Modules\Core\Audit\Services\AuditService;
use App\Modules\Core\Documents\Models\WorkflowDefinition;
use App\Modules\Core\Documents\Support\WorkflowDocTypeRegistry;
use App\Modules\Core\Documents\Support\WorkflowValidator;
use App\Support\Exceptions\ApiException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class WorkflowService
{
    /**
     * @var list<string>
     */
    private const ALLOWED_SORTS = ['doc_type', 'version', 'status', 'published_at', 'updated_at'];

    public function __construct(
        private readonly AuditService $auditService,
    ) {
    }

    /**
     * Return fixed building blocks for the structured workflow editor UI.
     *
     * @return array{
     *     doc_types: list<array<string, mixed>>,
     *     effects: list<string>,
     *     operators: list<string>,
     *     equality_operators: list<string>,
     *     permissions: list<string>,
     *     roles: list<string>
     * }
     */
    public function registryMetadata(): array
    {
        /** @var list<string> $roles */
        $roles = Role::query()
            ->orderBy('name')
            ->pluck('name')
            ->map(static fn (mixed $name): string => (string) $name)
            ->values()
            ->all();

        return [
            'doc_types' => WorkflowDocTypeRegistry::all(),
            'effects' => WorkflowDocTypeRegistry::EFFECTS,
            'operators' => WorkflowDocTypeRegistry::OPERATORS,
            'equality_operators' => WorkflowDocTypeRegistry::EQUALITY_OPERATORS,
            'permissions' => PermissionRegistry::allPermissionNames(),
            'roles' => $roles,
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return LengthAwarePaginator<int, WorkflowDefinition>
     */
    public function list(array $params): LengthAwarePaginator
    {
        $query = WorkflowDefinition::query()->with('publisher:id,name,email');

        $search = isset($params['search']) && is_string($params['search']) ? trim($params['search']) : '';
        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $like = '%'.$escaped.'%';
            $query->where(static function (Builder $builder) use ($like): void {
                $builder->where('doc_type', 'like', $like)
                    ->orWhere('status', 'like', $like);
            });
        }

        $filters = isset($params['filter']) && is_array($params['filter']) ? $params['filter'] : [];

        if (isset($filters['doc_type']) && is_string($filters['doc_type']) && trim($filters['doc_type']) !== '') {
            $query->where('doc_type', trim($filters['doc_type']));
        }

        if (isset($filters['status']) && is_string($filters['status']) && trim($filters['status']) !== '') {
            $query->where('status', trim($filters['status']));
        }

        $sortRaw = isset($params['sort']) && is_string($params['sort']) ? trim($params['sort']) : 'doc_type';
        $direction = str_starts_with($sortRaw, '-') ? 'desc' : 'asc';
        $column = ltrim($sortRaw, '-');
        if (! in_array($column, self::ALLOWED_SORTS, true)) {
            $column = 'doc_type';
            $direction = 'asc';
        }
        $query->orderBy($column, $direction)->orderByDesc('version');

        $perPage = isset($params['per_page']) ? (int) $params['per_page'] : 50;
        $perPage = max(1, min(200, $perPage));

        return $query->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    public function createDraft(string $docType, array $definition, User $actor): WorkflowDefinition
    {
        $normalized = WorkflowValidator::validate($docType, $definition);
        $audit = $this->auditService;

        return DB::transaction(static function () use ($docType, $normalized, $actor, $audit): WorkflowDefinition {
            $latestVersion = (int) WorkflowDefinition::query()
                ->where('doc_type', $docType)
                ->lockForUpdate()
                ->max('version');

            $created = WorkflowDefinition::query()->create([
                'doc_type' => $docType,
                'version' => $latestVersion + 1,
                'definition' => $normalized,
                'status' => WorkflowDefinition::STATUS_DRAFT,
                'lock_version' => 1,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $audit->record(
                action: 'workflow.created',
                entity: 'workflow_definition',
                entityId: $created->id,
                new: [
                    'doc_type' => $created->doc_type,
                    'version' => $created->version,
                    'status' => $created->status,
                    'definition' => $created->definition,
                ],
                actor: $actor,
            );

            return $created;
        });
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    public function updateDraft(
        WorkflowDefinition $workflow,
        array $definition,
        int $expectedLockVersion,
        User $actor,
    ): WorkflowDefinition {
        $normalized = WorkflowValidator::validate($workflow->doc_type, $definition);
        $audit = $this->auditService;

        return DB::transaction(static function () use ($workflow, $normalized, $expectedLockVersion, $actor, $audit): WorkflowDefinition {
            $locked = WorkflowDefinition::query()
                ->whereKey($workflow->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->isPublished()) {
                throw ApiException::conflict(
                    'Published workflow definitions are immutable. Clone to a new draft version to make changes.',
                    'WORKFLOW_NOT_DRAFT',
                );
            }

            if ($locked->lock_version !== $expectedLockVersion) {
                throw ApiException::conflict(
                    'Workflow definition was updated by another user. Reload the latest version and try again.',
                    'VERSION_CONFLICT',
                );
            }

            $old = [
                'definition' => $locked->definition,
                'lock_version' => $locked->lock_version,
            ];

            $locked->forceFill([
                'definition' => $normalized,
                'lock_version' => $locked->lock_version + 1,
                'updated_by' => $actor->id,
            ])->save();

            $audit->record(
                action: 'workflow.updated',
                entity: 'workflow_definition',
                entityId: $locked->id,
                old: $old,
                new: [
                    'definition' => $locked->definition,
                    'lock_version' => $locked->lock_version,
                ],
                actor: $actor,
                diffOnly: false,
            );

            return $locked->refresh();
        });
    }

    public function publish(
        WorkflowDefinition $workflow,
        int $expectedLockVersion,
        User $actor,
    ): WorkflowDefinition {
        $audit = $this->auditService;

        return DB::transaction(static function () use ($workflow, $expectedLockVersion, $actor, $audit): WorkflowDefinition {
            $locked = WorkflowDefinition::query()
                ->whereKey($workflow->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->isPublished()) {
                throw ApiException::conflict(
                    'Workflow definition is already published.',
                    'WORKFLOW_ALREADY_PUBLISHED',
                );
            }

            if ($locked->lock_version !== $expectedLockVersion) {
                throw ApiException::conflict(
                    'Workflow definition was updated by another user. Reload the latest version and try again.',
                    'VERSION_CONFLICT',
                );
            }

            /** @var list<string> $existingRoles */
            $existingRoles = Role::query()
                ->pluck('name')
                ->map(static fn (mixed $name): string => (string) $name)
                ->values()
                ->all();

            $normalized = WorkflowValidator::validateForPublish(
                $locked->doc_type,
                $locked->definition,
                $existingRoles,
            );

            $locked->forceFill([
                'definition' => $normalized,
                'status' => WorkflowDefinition::STATUS_PUBLISHED,
                'lock_version' => $locked->lock_version + 1,
                'published_at' => now(),
                'published_by' => $actor->id,
                'updated_by' => $actor->id,
            ])->save();

            $locked->load('publisher:id,name,email');

            $audit->record(
                action: 'workflow.published',
                entity: 'workflow_definition',
                entityId: $locked->id,
                old: ['status' => WorkflowDefinition::STATUS_DRAFT],
                new: [
                    'doc_type' => $locked->doc_type,
                    'version' => $locked->version,
                    'status' => $locked->status,
                    'published_at' => $locked->published_at?->utc()->format('Y-m-d\TH:i:s\Z'),
                ],
                actor: $actor,
            );

            return $locked;
        });
    }

    public function cloneToDraft(WorkflowDefinition $workflow, User $actor): WorkflowDefinition
    {
        $audit = $this->auditService;

        return DB::transaction(static function () use ($workflow, $actor, $audit): WorkflowDefinition {
            $latestVersion = (int) WorkflowDefinition::query()
                ->where('doc_type', $workflow->doc_type)
                ->lockForUpdate()
                ->max('version');

            $created = WorkflowDefinition::query()->create([
                'doc_type' => $workflow->doc_type,
                'version' => $latestVersion + 1,
                'definition' => $workflow->definition,
                'status' => WorkflowDefinition::STATUS_DRAFT,
                'lock_version' => 1,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $audit->record(
                action: 'workflow.cloned',
                entity: 'workflow_definition',
                entityId: $created->id,
                new: [
                    'doc_type' => $created->doc_type,
                    'version' => $created->version,
                    'cloned_from_id' => $workflow->id,
                    'cloned_from_version' => $workflow->version,
                ],
                actor: $actor,
            );

            return $created;
        });
    }

    public function latestPublishedFor(string $docType): WorkflowDefinition
    {
        WorkflowDocTypeRegistry::getOrFail($docType);

        $workflow = WorkflowDefinition::query()
            ->where('doc_type', $docType)
            ->where('status', WorkflowDefinition::STATUS_PUBLISHED)
            ->orderByDesc('version')
            ->first();

        if ($workflow === null) {
            throw ApiException::unprocessable(
                "No published workflow definition exists for '{$docType}'.",
                'WORKFLOW_MISSING',
                ['workflow' => ["Publish a workflow for '{$docType}' before creating documents."]],
            );
        }

        return $workflow;
    }
}
