import { HttpClient, HttpParams } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { firstValueFrom } from 'rxjs';

import { AuditLogListResponse, AuditLogQuery, AuditLogResponse } from './audit.model';

@Injectable({ providedIn: 'root' })
export class AuditService {
  private readonly http = inject(HttpClient);

  list(query: AuditLogQuery = {}): Promise<AuditLogListResponse> {
    return firstValueFrom(
      this.http.get<AuditLogListResponse>('/api/v1/audit-logs', {
        params: this.buildParams(query),
      }),
    );
  }

  getById(id: number): Promise<AuditLogResponse> {
    return firstValueFrom(this.http.get<AuditLogResponse>(`/api/v1/audit-logs/${id}`));
  }

  exportCsv(query: AuditLogQuery = {}): Promise<Blob> {
    return firstValueFrom(
      this.http.get('/api/v1/audit-logs/export', {
        params: this.buildParams(query),
        responseType: 'blob',
      }),
    );
  }

  private buildParams(query: AuditLogQuery): HttpParams {
    let params = new HttpParams();

    if (query.page !== undefined) {
      params = params.set('page', String(query.page));
    }
    if (query.per_page !== undefined) {
      params = params.set('per_page', String(query.per_page));
    }
    if (query.search && query.search.trim() !== '') {
      params = params.set('search', query.search.trim());
    }
    if (query.sort) {
      params = params.set('sort', query.sort);
    }
    if (query.action && query.action.trim() !== '') {
      params = params.set('filter[action]', query.action.trim());
    }
    if (query.entity && query.entity.trim() !== '') {
      params = params.set('filter[entity]', query.entity.trim());
    }
    if (query.date_from && query.date_from.trim() !== '') {
      params = params.set('filter[date_from]', query.date_from.trim());
    }
    if (query.date_to && query.date_to.trim() !== '') {
      params = params.set('filter[date_to]', query.date_to.trim());
    }

    return params;
  }
}
