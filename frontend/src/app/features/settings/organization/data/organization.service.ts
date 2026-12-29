import { HttpClient, HttpParams } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { Observable } from 'rxjs';

import {
  ApiItemResponse,
  ApiListResponse,
  CompanyProfile,
  DepartmentRecord,
  ListQueryParams,
  LocationRecord,
  SaveDepartmentPayload,
  SaveLocationPayload,
  StateCodeOption,
  UpdateCompanyPayload,
} from './organization.model';

@Injectable({ providedIn: 'root' })
export class OrganizationService {
  private readonly http = inject(HttpClient);

  getStateCodes(): Observable<ApiItemResponse<readonly StateCodeOption[]>> {
    return this.http.get<ApiItemResponse<readonly StateCodeOption[]>>('/api/v1/reference/state-codes');
  }

  getCompany(): Observable<ApiItemResponse<CompanyProfile>> {
    return this.http.get<ApiItemResponse<CompanyProfile>>('/api/v1/company');
  }

  updateCompany(payload: UpdateCompanyPayload): Observable<ApiItemResponse<CompanyProfile>> {
    return this.http.put<ApiItemResponse<CompanyProfile>>('/api/v1/company', payload);
  }

  listLocations(params: ListQueryParams = {}): Observable<ApiListResponse<LocationRecord>> {
    return this.http.get<ApiListResponse<LocationRecord>>('/api/v1/locations', {
      params: this.buildListParams(params),
    });
  }

  createLocation(payload: SaveLocationPayload): Observable<ApiItemResponse<LocationRecord>> {
    return this.http.post<ApiItemResponse<LocationRecord>>('/api/v1/locations', payload);
  }

  updateLocation(id: number, payload: SaveLocationPayload): Observable<ApiItemResponse<LocationRecord>> {
    return this.http.put<ApiItemResponse<LocationRecord>>(`/api/v1/locations/${id}`, payload);
  }

  listDepartments(params: ListQueryParams = {}): Observable<ApiListResponse<DepartmentRecord>> {
    return this.http.get<ApiListResponse<DepartmentRecord>>('/api/v1/departments', {
      params: this.buildListParams(params),
    });
  }

  createDepartment(payload: SaveDepartmentPayload): Observable<ApiItemResponse<DepartmentRecord>> {
    return this.http.post<ApiItemResponse<DepartmentRecord>>('/api/v1/departments', payload);
  }

  updateDepartment(id: number, payload: SaveDepartmentPayload): Observable<ApiItemResponse<DepartmentRecord>> {
    return this.http.put<ApiItemResponse<DepartmentRecord>>(`/api/v1/departments/${id}`, payload);
  }

  private buildListParams(query: ListQueryParams): HttpParams {
    let params = new HttpParams().set('per_page', String(query.perPage ?? 200));

    if (query.q && query.q.trim() !== '') {
      params = params.set('q', query.q.trim());
    }

    if (query.isActive === '1' || query.isActive === '0') {
      params = params.set('filter[is_active]', query.isActive);
    }

    if (query.stateCode && query.stateCode.trim() !== '') {
      params = params.set('filter[state_code]', query.stateCode.trim());
    }

    if (query.sort && query.sort.trim() !== '') {
      params = params.set('sort', query.sort.trim());
    }

    return params;
  }
}
