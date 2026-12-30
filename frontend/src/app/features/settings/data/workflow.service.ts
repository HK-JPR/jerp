import { HttpClient, HttpParams } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { map, Observable } from 'rxjs';

import {
  ApprovalItem,
  ApprovalListFilters,
  PaginatedResponse,
  WorkflowDefinitionItem,
  WorkflowDefinitionPayload,
  WorkflowListFilters,
  WorkflowRegistryMetadata,
} from './workflow.model';

@Injectable({ providedIn: 'root' })
export class WorkflowService {
  private readonly http = inject(HttpClient);

  getRegistry(): Observable<WorkflowRegistryMetadata> {
    return this.http
      .get<{ data: WorkflowRegistryMetadata }>('/api/v1/workflows/registry')
      .pipe(map((res) => res.data));
  }

  listWorkflows(
    filters: WorkflowListFilters = {},
  ): Observable<PaginatedResponse<WorkflowDefinitionItem>> {
    let params = new HttpParams().set('per_page', String(filters.per_page ?? 50));
    if (filters.page) {
      params = params.set('page', String(filters.page));
    }
    if (filters.search) {
      params = params.set('search', filters.search);
    }
    if (filters.doc_type) {
      params = params.set('filter[doc_type]', filters.doc_type);
    }
    if (filters.status) {
      params = params.set('filter[status]', filters.status);
    }

    return this.http.get<PaginatedResponse<WorkflowDefinitionItem>>('/api/v1/workflows', {
      params,
    });
  }

  createDraft(
    docType: string,
    definition: WorkflowDefinitionPayload,
  ): Observable<WorkflowDefinitionItem> {
    return this.http
      .post<{ data: WorkflowDefinitionItem }>('/api/v1/workflows', {
        doc_type: docType,
        definition,
      })
      .pipe(map((res) => res.data));
  }

  updateDraft(
    id: number,
    definition: WorkflowDefinitionPayload,
    lockVersion: number,
  ): Observable<WorkflowDefinitionItem> {
    return this.http
      .put<{ data: WorkflowDefinitionItem }>(`/api/v1/workflows/${id}`, {
        definition,
        lock_version: lockVersion,
      })
      .pipe(map((res) => res.data));
  }

  publishWorkflow(id: number, lockVersion: number): Observable<WorkflowDefinitionItem> {
    return this.http
      .post<{ data: WorkflowDefinitionItem }>(`/api/v1/workflows/${id}/publish`, {
        lock_version: lockVersion,
      })
      .pipe(map((res) => res.data));
  }

  cloneWorkflow(id: number): Observable<WorkflowDefinitionItem> {
    return this.http
      .post<{ data: WorkflowDefinitionItem }>(`/api/v1/workflows/${id}/clone`, {})
      .pipe(map((res) => res.data));
  }

  listApprovals(filters: ApprovalListFilters = {}): Observable<PaginatedResponse<ApprovalItem>> {
    let params = new HttpParams().set('per_page', String(filters.per_page ?? 50));
    if (filters.page) {
      params = params.set('page', String(filters.page));
    }
    if (filters.search) {
      params = params.set('search', filters.search);
    }
    if (filters.status) {
      params = params.set('filter[status]', filters.status);
    }
    if (filters.doc_type) {
      params = params.set('filter[doc_type]', filters.doc_type);
    }
    if (filters.mine_only) {
      params = params.set('filter[mine_only]', '1');
    }

    return this.http.get<PaginatedResponse<ApprovalItem>>('/api/v1/approvals', {
      params,
    });
  }

  approve(id: number, version: number, note?: string): Observable<ApprovalItem> {
    return this.http
      .post<{ data: ApprovalItem }>(`/api/v1/approvals/${id}/approve`, {
        version,
        note: note?.trim() ? note.trim() : null,
      })
      .pipe(map((res) => res.data));
  }

  reject(id: number, version: number, note: string): Observable<ApprovalItem> {
    return this.http
      .post<{ data: ApprovalItem }>(`/api/v1/approvals/${id}/reject`, {
        version,
        note: note.trim(),
      })
      .pipe(map((res) => res.data));
  }
}
