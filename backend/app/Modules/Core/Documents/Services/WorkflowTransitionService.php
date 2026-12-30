<?php

declare(strict_types=1);

namespace App\Modules\Core\Documents\Services;

use App\Models\User;
use App\Modules\Core\Audit\Services\AuditService;
use App\Modules\Core\Documents\Models\Approval;
use App\Modules\Core\Documents\Models\Document;
use App\Modules\Core\Documents\Models\WorkflowDefinition;
use App\Modules\Core\Documents\Support\ApprovalRuleEvaluator;
use App\Support\Exceptions\ApiException;
use Illuminate\Support\Facades\DB;

/**
 * Executes document state transitions strictly against the document's pinned
 * workflow_version_id, inside one DB transaction with row locks (docs/06-configuration.md).
 */
final class WorkflowTransitionService
{
    public function __construct(
        private readonly AuditService $auditService,
    ) {
    }

    /**
     * @param  array<string, string|bool|null>  $evaluationContext
     * @param  (callable(Document, list<string>): void)|null  $effectRunner
     * @return array{
     *     outcome: 'transitioned'|'approval_required',
     *     document: Document,
     *     approval: Approval|null,
     *     effects: list<string>
     * }
     */
    public function attemptTransition(
        Document $document,
        string $action,
        User $actor,
        array $evaluationContext = [],
        ?string $note = null,
        ?callable $effectRunner = null,
    ): array {
        $audit = $this->auditService;

        return DB::transaction(static function () use ($document, $action, $actor, $evaluationContext, $note, $effectRunner, $audit): array {
            $locked = Document::query()
                ->whereKey($document->id)
                ->lockForUpdate()
                ->first();

            if ($locked === null) {
                throw ApiException::notFound('Document not found.');
            }

            $locked->assertInScope(null, 'Document not found.');

            $workflow = WorkflowDefinition::query()->findOrFail($locked->workflow_version_id);

            // If the document is pending_approval with an approved record for this action,
            // execute the target transition from the pinned workflow definition.
            $approvedApproval = null;
            if ($locked->status === Document::STATUS_PENDING_APPROVAL) {
                $approvedApproval = Approval::query()
                    ->where('document_id', $locked->id)
                    ->where('workflow_version_id', $workflow->id)
                    ->where('transition_action', $action)
                    ->where('status', Approval::STATUS_APPROVED)
                    ->orderByDesc('decided_at')
                    ->first();

                if ($approvedApproval === null) {
                    throw ApiException::conflict(
                        'Document is awaiting approval before this transition can complete.',
                        'APPROVAL_PENDING',
                    );
                }
            }

            $sourceStatus = $approvedApproval !== null
                ? Document::STATUS_DRAFT
                : $locked->status;

            $transition = $workflow->findTransition($sourceStatus, $action);
            if ($transition === null) {
                throw ApiException::unprocessable(
                    "Action '{$action}' is not allowed from status '{$locked->status}'.",
                    'WORKFLOW_INVALID_TRANSITION',
                    ['action' => ["Transition '{$action}' is not defined for status '{$locked->status}'."]],
                );
            }

            $permission = is_string($transition['permission'] ?? null) ? $transition['permission'] : '';
            if ($permission === '' || ! $actor->can($permission)) {
                throw ApiException::forbidden(
                    'You do not have permission to perform this transition.',
                    'FORBIDDEN',
                );
            }

            /** @var list<string> $effects */
            $effects = [];
            if (is_array($transition['effects'] ?? null)) {
                foreach ($transition['effects'] as $effect) {
                    if (is_string($effect)) {
                        $effects[] = $effect;
                    }
                }
            }

            if ($approvedApproval === null) {
                /** @var array{when?: list<array{field: string, op: string, value: string|bool}>, role?: string}|null $approvalRule */
                $approvalRule = is_array($transition['approval'] ?? null) ? $transition['approval'] : null;
                $evaluation = ApprovalRuleEvaluator::evaluate($locked->doc_type, $approvalRule, $evaluationContext);

                if ($evaluation['required'] && $evaluation['role'] !== null) {
                    $existingPending = Approval::query()
                        ->where('document_id', $locked->id)
                        ->where('workflow_version_id', $workflow->id)
                        ->where('transition_action', $action)
                        ->where('status', Approval::STATUS_PENDING)
                        ->first();

                    if ($existingPending !== null) {
                        return [
                            'outcome' => 'approval_required',
                            'document' => $locked,
                            'approval' => $existingPending,
                            'effects' => [],
                        ];
                    }

                    $approval = Approval::query()->create([
                        'document_id' => $locked->id,
                        'workflow_version_id' => $workflow->id,
                        'transition_action' => $action,
                        'target_status' => (string) $transition['to'],
                        'rule' => [
                            'role' => $evaluation['role'],
                            'matched_conditions' => $evaluation['matched_conditions'],
                            'evaluated_values' => $evaluation['evaluated_values'],
                        ],
                        'required_role' => $evaluation['role'],
                        'status' => Approval::STATUS_PENDING,
                        'requested_by' => $actor->id,
                        'requested_at' => now(),
                        'note' => $note,
                        'version' => 1,
                        'created_by' => $actor->id,
                        'updated_by' => $actor->id,
                    ]);

                    $oldStatus = $locked->status;
                    $locked->forceFill([
                        'status' => Document::STATUS_PENDING_APPROVAL,
                        'version' => $locked->version + 1,
                        'updated_by' => $actor->id,
                    ])->save();

                    $audit->record(
                        action: 'document.approval_requested',
                        entity: 'document',
                        entityId: $locked->id,
                        old: ['status' => $oldStatus],
                        new: [
                            'status' => $locked->status,
                            'action' => $action,
                            'approval_id' => $approval->id,
                            'required_role' => $approval->required_role,
                            'workflow_version' => $workflow->version,
                        ],
                        actor: $actor,
                        locationId: $locked->location_id,
                        departmentId: $locked->department_id,
                    );

                    return [
                        'outcome' => 'approval_required',
                        'document' => $locked->refresh(),
                        'approval' => $approval,
                        'effects' => [],
                    ];
                }
            }

            $oldStatus = $locked->status;
            $targetStatus = (string) $transition['to'];

            $updates = [
                'status' => $targetStatus,
                'version' => $locked->version + 1,
                'updated_by' => $actor->id,
            ];

            if ($targetStatus === Document::STATUS_POSTED) {
                $updates['posted_at'] = now();
                $updates['posted_by'] = $actor->id;
            } elseif ($targetStatus === Document::STATUS_CANCELLED) {
                $updates['cancelled_at'] = now();
                $updates['cancelled_by'] = $actor->id;
                if ($note !== null && trim($note) !== '') {
                    $updates['cancelled_reason'] = trim($note);
                }
            }

            $locked->forceFill($updates)->save();

            if ($effectRunner !== null) {
                $effectRunner($locked, $effects);
            }

            $audit->record(
                action: 'document.transitioned',
                entity: 'document',
                entityId: $locked->id,
                old: ['status' => $oldStatus],
                new: [
                    'status' => $targetStatus,
                    'action' => $action,
                    'workflow_version' => $workflow->version,
                    'effects' => $effects,
                    'approval_id' => $approvedApproval?->id,
                ],
                actor: $actor,
                locationId: $locked->location_id,
                departmentId: $locked->department_id,
            );

            return [
                'outcome' => 'transitioned',
                'document' => $locked->refresh(),
                'approval' => $approvedApproval,
                'effects' => $effects,
            ];
        });
    }
}
