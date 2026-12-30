import { ApiDataResponse, ApiListResponse } from './organization.model';

export interface AuditActorRef {
  readonly id: number;
  readonly name: string;
  readonly email: string;
}

export interface AuditAreaRef {
  readonly id: number;
  readonly code: string;
  readonly name: string;
}

export interface AuditLogItem {
  readonly id: number;
  readonly action: string;
  readonly entity: string;
  readonly entity_id: string | null;
  readonly user: AuditActorRef | null;
  readonly location: AuditAreaRef | null;
  readonly department: AuditAreaRef | null;
  readonly old: Readonly<Record<string, unknown>> | null;
  readonly new: Readonly<Record<string, unknown>> | null;
  readonly changed_fields: readonly string[];
  readonly ip: string | null;
  readonly user_agent: string | null;
  readonly created_at: string;
}

export interface AuditLogQuery {
  readonly page?: number;
  readonly per_page?: number;
  readonly search?: string;
  readonly sort?: string;
  readonly action?: string;
  readonly entity?: string;
  readonly date_from?: string;
  readonly date_to?: string;
}

export type AuditLogResponse = ApiDataResponse<AuditLogItem>;
export type AuditLogListResponse = ApiListResponse<AuditLogItem>;
