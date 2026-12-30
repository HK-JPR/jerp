<?php

declare(strict_types=1);

namespace App\Modules\Core\Documents\Http\Resources;

use App\Models\User;
use App\Modules\Core\Access\Cost\CostFieldRegistry;
use App\Modules\Core\Documents\Models\Approval;
use App\Modules\Core\Documents\Support\WorkflowDocTypeRegistry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Approval
 */
final class ApprovalResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $viewerUser = $viewer instanceof User ? $viewer : null;

        $document = $this->whenLoaded('document') ? $this->document : null;
        $docType = $document !== null ? $document->doc_type : ($this->workflowVersion->doc_type ?? '');

        $filteredRule = CostFieldRegistry::filterPayload($this->rule, $viewerUser, $docType !== '' ? $docType : null);

        $docPayload = null;
        if ($document !== null) {
            $rawDoc = [
                'id' => $document->id,
                'doc_type' => $document->doc_type,
                'doc_type_label' => WorkflowDocTypeRegistry::label($document->doc_type),
                'number' => $document->number,
                'fin_year' => $document->fin_year,
                'doc_date' => $document->doc_date->format('Y-m-d'),
                'status' => $document->status,
                'total' => $document->total,
                'discount' => $document->discount,
                'location_id' => $document->location_id,
                'location_code' => $document->location->code ?? null,
                'location_name' => $document->location->name ?? null,
                'department_id' => $document->department_id,
                'department_code' => $document->department->code ?? null,
                'department_name' => $document->department->name ?? null,
            ];

            // For purchase documents, total/amount are cost fields hidden without cost.view.
            if ($document->doc_type === 'purchase_bill') {
                $rawDoc['purchase_total'] = $document->total;
                unset($rawDoc['total']);
            }

            $docPayload = CostFieldRegistry::filterPayload($rawDoc, $viewerUser, $document->doc_type === 'purchase_bill' ? 'purchase_document' : null);
        }

        $approvePermission = $docType !== '' ? WorkflowDocTypeRegistry::approvePermission($docType) : null;
        $canDecide = false;
        if ($viewerUser !== null && $this->isPending() && $this->requested_by !== $viewerUser->id) {
            $hasPerm = $approvePermission === null || $viewerUser->can($approvePermission);
            $hasRole = $viewerUser->hasRole($this->required_role) || $viewerUser->hasRole('Owner');
            $canDecide = $hasPerm && $hasRole;
        }

        return [
            'id' => $this->id,
            'document_id' => $this->document_id,
            'document' => $docPayload,
            'workflow_version_id' => $this->workflow_version_id,
            'workflow_version' => $this->whenLoaded('workflowVersion', fn (): int => $this->workflowVersion->version),
            'transition_action' => $this->transition_action,
            'target_status' => $this->target_status,
            'rule' => $filteredRule,
            'required_role' => $this->required_role,
            'status' => $this->status,
            'decision' => $this->decision,
            'note' => $this->note,
            'version' => $this->version,
            'requested_by' => $this->requested_by,
            'requested_by_name' => $this->whenLoaded('requester', fn (): string => $this->requester->name),
            'requested_at' => $this->requested_at->utc()->format('Y-m-d\TH:i:s\Z'),
            'decided_by' => $this->decided_by,
            'decided_by_name' => $this->whenLoaded('decider', fn (): ?string => $this->decider?->name),
            'decided_at' => $this->decided_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            'can_decide' => $canDecide,
        ];
    }
}
