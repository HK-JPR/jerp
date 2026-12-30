<?php

declare(strict_types=1);

namespace App\Modules\Core\Documents\Services;

use App\Models\User;
use App\Modules\Core\Audit\Services\AuditService;
use App\Modules\Core\Documents\Models\Approval;
use App\Modules\Core\Documents\Models\Document;
use App\Modules\Core\Documents\Support\WorkflowDocTypeRegistry;
use App\Support\Exceptions\ApiException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class ApprovalService
{
    /**
     * @var list<string>
     */
    private const ALLOWED_SORTS = ['requested_at', 'decided_at', 'status', 'required_role'];

    public function __construct(
        private readonly AuditService $auditService,
    ) {
    }

    /**
     * @param  array<string, mixed>  $params
     * @return LengthAwarePaginator<int, Approval>
     */
    public function list(array $params, User $viewer): LengthAwarePaginator
    {
        // Document carries ScopedByArea (fail-closed EXISTS against user_scopes).
        $query = Approval::query()
            ->whereHas('document')
            ->with([
                'document' => static function ($docQuery): void {
                    $docQuery->with([
                        'location:id,code,name',
                        'department:id,code,name',
                    ]);
                },
                'workflowVersion:id,doc_type,version',
                'requester:id,name,email',
                'decider:id,name,email',
            ]);

        $filters = isset($params['filter']) && is_array($params['filter']) ? $params['filter'] : [];

        if (isset($filters['status']) && is_string($filters['status']) && trim($filters['status']) !== '' && trim($filters['status']) !== 'all') {
            $query->where('approvals.status', trim($filters['status']));
        }

        if (isset($filters['doc_type']) && is_string($filters['doc_type']) && trim($filters['doc_type']) !== '') {
            $docType = trim($filters['doc_type']);
            $query->whereHas('document', static function (Builder $docQuery) use ($docType): void {
                $docQuery->where('doc_type', $docType);
            });
        }

        if (isset($filters['required_role']) && is_string($filters['required_role']) && trim($filters['required_role']) !== '') {
            $query->where('approvals.required_role', trim($filters['required_role']));
        }

        $mineOnly = filter_var($filters['mine_only'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if ($mineOnly) {
            if (! $viewer->hasRole('Owner')) {
                /** @var list<string> $roleNames */
                $roleNames = $viewer->getRoleNames()
                    ->map(static fn (mixed $name): string => (string) $name)
                    ->values()
                    ->all();
                if ($roleNames === []) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->whereIn('approvals.required_role', $roleNames);
                }
            }
        }

        if (isset($filters['date_from']) && is_string($filters['date_from']) && trim($filters['date_from']) !== '') {
            $query->where('approvals.requested_at', '>=', Carbon::parse(trim($filters['date_from']))->startOfDay());
        }

        if (isset($filters['date_to']) && is_string($filters['date_to']) && trim($filters['date_to']) !== '') {
            $query->where('approvals.requested_at', '<=', Carbon::parse(trim($filters['date_to']))->endOfDay());
        }

        $search = isset($params['search']) && is_string($params['search']) ? trim($params['search']) : '';
        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $like = '%'.$escaped.'%';
            $query->where(static function (Builder $builder) use ($like): void {
                $builder->where('approvals.required_role', 'like', $like)
                    ->orWhere('approvals.transition_action', 'like', $like)
                    ->orWhere('approvals.note', 'like', $like)
                    ->orWhereHas('document', static function (Builder $docQuery) use ($like): void {
                        $docQuery->where('number', 'like', $like)
                            ->orWhere('doc_type', 'like', $like);
                    })
                    ->orWhereHas('requester', static function (Builder $userQuery) use ($like): void {
                        $userQuery->where('name', 'like', $like)
                            ->orWhere('email', 'like', $like);
                    });
            });
        }

        $sortRaw = isset($params['sort']) && is_string($params['sort']) ? trim($params['sort']) : '-requested_at';
        $direction = str_starts_with($sortRaw, '-') ? 'desc' : 'asc';
        $column = ltrim($sortRaw, '-');
        if (! in_array($column, self::ALLOWED_SORTS, true)) {
            $column = 'requested_at';
            $direction = 'desc';
        }
        $query->orderBy('approvals.'.$column, $direction)->orderByDesc('approvals.id');

        $perPage = isset($params['per_page']) ? (int) $params['per_page'] : 25;
        $perPage = max(1, min(200, $perPage));

        return $query->paginate($perPage);
    }

    public function findVisible(Approval $approval): Approval
    {
        $visible = Approval::query()
            ->whereKey($approval->id)
            ->whereHas('document')
            ->with([
                'document' => static function ($docQuery): void {
                    $docQuery->with([
                        'location:id,code,name',
                        'department:id,code,name',
                    ]);
                },
                'workflowVersion:id,doc_type,version',
                'requester:id,name,email',
                'decider:id,name,email',
            ])
            ->first();

        if ($visible === null) {
            throw ApiException::notFound('Approval request not found.');
        }

        return $visible;
    }

    public function decide(
        Approval $approval,
        string $decision,
        ?string $note,
        int $expectedVersion,
        User $actor,
    ): Approval {
        if (! in_array($decision, [Approval::STATUS_APPROVED, Approval::STATUS_REJECTED], true)) {
            throw ApiException::unprocessable(
                'Decision must be approved or rejected.',
                'VALIDATION_ERROR',
                ['decision' => ['Decision must be approved or rejected.']],
            );
        }

        $trimmedNote = $note !== null ? trim($note) : null;
        if ($decision === Approval::STATUS_REJECTED && ($trimmedNote === null || $trimmedNote === '')) {
            throw ApiException::unprocessable(
                'A rejection note is required.',
                'VALIDATION_ERROR',
                ['note' => ['Please explain why this approval request is being rejected.']],
            );
        }

        $audit = $this->auditService;

        return DB::transaction(static function () use ($approval, $decision, $trimmedNote, $expectedVersion, $actor, $audit): Approval {
            $locked = Approval::query()
                ->whereKey($approval->id)
                ->lockForUpdate()
                ->first();

            if ($locked === null) {
                throw ApiException::notFound('Approval request not found.');
            }

            // Fail-closed area scope enforced by Document's AreaScope.
            $document = Document::query()
                ->whereKey($locked->document_id)
                ->lockForUpdate()
                ->first();

            if ($document === null) {
                throw ApiException::notFound('Approval request not found.');
            }

            if ($locked->version !== $expectedVersion) {
                throw ApiException::conflict(
                    'This approval request was updated by another user. Reload and try again.',
                    'VERSION_CONFLICT',
                );
            }

            if (! $locked->isPending()) {
                throw ApiException::conflict(
                    "Approval request has already been {$locked->status}.",
                    'APPROVAL_ALREADY_DECIDED',
                );
            }

            // Segregation of duties: requester can never approve or reject their own request.
            if ($locked->requested_by === $actor->id) {
                throw ApiException::forbidden(
                    'You cannot decide an approval request that you submitted.',
                    'SELF_APPROVAL_FORBIDDEN',
                );
            }

            $approvePermission = WorkflowDocTypeRegistry::approvePermission($document->doc_type);
            if ($approvePermission !== null && ! $actor->can($approvePermission)) {
                throw ApiException::forbidden(
                    "Missing required permission '{$approvePermission}' to decide this approval.",
                    'FORBIDDEN',
                );
            }

            $hasRole = $actor->hasRole($locked->required_role) || $actor->hasRole('Owner');
            if (! $hasRole) {
                throw ApiException::forbidden(
                    "Only users with the '{$locked->required_role}' role (or Owner) can decide this approval.",
                    'APPROVAL_ROLE_REQUIRED',
                );
            }

            $locked->forceFill([
                'status' => $decision,
                'decision' => $decision,
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'note' => $trimmedNote !== '' ? $trimmedNote : $locked->note,
                'version' => $locked->version + 1,
                'updated_by' => $actor->id,
            ])->save();

            // On rejection, return the document from pending_approval back to draft for correction.
            if ($decision === Approval::STATUS_REJECTED && $document->status === Document::STATUS_PENDING_APPROVAL) {
                $document->forceFill([
                    'status' => Document::STATUS_DRAFT,
                    'version' => $document->version + 1,
                    'updated_by' => $actor->id,
                ])->save();
            }

            $audit->record(
                action: $decision === Approval::STATUS_APPROVED ? 'approval.approved' : 'approval.rejected',
                entity: 'approval',
                entityId: $locked->id,
                old: ['status' => Approval::STATUS_PENDING],
                new: [
                    'status' => $decision,
                    'decision' => $decision,
                    'document_id' => $document->id,
                    'doc_type' => $document->doc_type,
                    'required_role' => $locked->required_role,
                    'note' => $trimmedNote,
                ],
                actor: $actor,
                locationId: $document->location_id,
                departmentId: $document->department_id,
            );

            $locked->load([
                'document' => static function ($docQuery): void {
                    $docQuery->with([
                        'location:id,code,name',
                        'department:id,code,name',
                    ]);
                },
                'workflowVersion:id,doc_type,version',
                'requester:id,name,email',
                'decider:id,name,email',
            ]);

            return $locked;
        });
    }
}
