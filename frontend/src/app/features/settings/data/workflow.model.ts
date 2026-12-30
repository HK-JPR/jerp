export type WorkflowConditionFieldType = 'decimal' | 'boolean' | 'string';

export interface WorkflowConditionField {
  readonly key: string;
  readonly label: string;
  readonly type: WorkflowConditionFieldType;
  readonly scale?: number;
}

export interface WorkflowDocTypeSpec {
  readonly key: string;
  readonly label: string;
  readonly module: string;
  readonly approve_permission: string | null;
  readonly required_post_effects: readonly string[];
  readonly condition_fields: readonly WorkflowConditionField[];
}

export interface WorkflowRegistryMetadata {
  readonly doc_types: readonly WorkflowDocTypeSpec[];
  readonly effects: readonly string[];
  readonly operators: readonly string[];
  readonly equality_operators: readonly string[];
  readonly permissions: readonly string[];
  readonly roles: readonly string[];
}

export interface WorkflowCondition {
  readonly field: string;
  readonly op: string;
  readonly value: string | boolean;
}

export interface WorkflowApprovalRule {
  readonly when: readonly WorkflowCondition[];
  readonly role: string;
}

export interface WorkflowTransition {
  readonly from: string;
  readonly to: string;
  readonly action: string;
  readonly permission: string;
  readonly effects: readonly string[];
  readonly notify: readonly string[];
  readonly approval?: WorkflowApprovalRule | null;
}

export interface WorkflowDefinitionPayload {
  readonly doc_type: string;
  readonly statuses: readonly string[];
  readonly transitions: readonly WorkflowTransition[];
}

export type WorkflowStatus = 'draft' | 'published';

export interface WorkflowDefinitionItem {
  readonly id: number;
  readonly doc_type: string;
  readonly doc_type_label: string;
  readonly version: number;
  readonly lock_version: number;
  readonly status: WorkflowStatus;
  readonly definition: WorkflowDefinitionPayload;
  readonly required_post_effects: readonly string[];
  readonly published_at: string | null;
  readonly published_by_name?: string | null;
  readonly created_at: string | null;
  readonly updated_at: string | null;
}

export interface PaginationMeta {
  readonly current_page: number;
  readonly per_page: number;
  readonly total: number;
  readonly last_page: number;
}

export interface PaginatedResponse<T> {
  readonly data: readonly T[];
  readonly meta: PaginationMeta;
}

export type ApprovalStatus = 'pending' | 'approved' | 'rejected' | 'cancelled';

export interface ApprovalMatchedCondition {
  readonly field: string;
  readonly op: string;
  readonly value: string | boolean;
  readonly actual: string | boolean | null;
}

export interface ApprovalRuleSnapshot {
  readonly role?: string;
  readonly matched_conditions?: readonly ApprovalMatchedCondition[];
  readonly evaluated_values?: Record<string, string | boolean | null>;
}

export interface ApprovalDocumentSummary {
  readonly id: number;
  readonly doc_type: string;
  readonly doc_type_label: string;
  readonly number: string | null;
  readonly fin_year: string | null;
  readonly doc_date: string;
  readonly status: string;
  readonly total?: string;
  readonly purchase_total?: string;
  readonly discount?: string;
  readonly location_id: number;
  readonly location_code: string | null;
  readonly location_name: string | null;
  readonly department_id: number;
  readonly department_code: string | null;
  readonly department_name: string | null;
}

export interface ApprovalItem {
  readonly id: number;
  readonly document_id: number;
  readonly document: ApprovalDocumentSummary | null;
  readonly workflow_version_id: number;
  readonly workflow_version?: number;
  readonly transition_action: string;
  readonly target_status: string;
  readonly rule: ApprovalRuleSnapshot;
  readonly required_role: string;
  readonly status: ApprovalStatus;
  readonly decision: string | null;
  readonly note: string | null;
  readonly version: number;
  readonly requested_by: number;
  readonly requested_by_name?: string;
  readonly requested_at: string;
  readonly decided_by: number | null;
  readonly decided_by_name?: string | null;
  readonly decided_at: string | null;
  readonly can_decide: boolean;
}

export interface WorkflowListFilters {
  readonly doc_type?: string;
  readonly status?: string;
  readonly search?: string;
  readonly page?: number;
  readonly per_page?: number;
}

export interface ApprovalListFilters {
  readonly status?: string;
  readonly doc_type?: string;
  readonly mine_only?: boolean;
  readonly search?: string;
  readonly page?: number;
  readonly per_page?: number;
}
