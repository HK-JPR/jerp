import { HttpClient, HttpParams } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { firstValueFrom } from 'rxjs';

import {
  ApiDataResponse,
  ApiListResponse,
  Company,
  DepartmentItem,
  DepartmentListQuery,
  GstStateOption,
  LocationItem,
  LocationListQuery,
  SaveDepartmentPayload,
  SaveLocationPayload,
  UpdateCompanyPayload,
} from './organization.model';

@Injectable({ providedIn: 'root' })
export class OrganizationService {
  private readonly http = inject(HttpClient);

  getStates(): Promise<ApiDataResponse<readonly GstStateOption[]>> {
    return firstValueFrom(
      this.http.get<ApiDataResponse<readonly GstStateOption[]>>('/api/v1/organization/states'),
    );
  }

  getCompany(): Promise<ApiDataResponse<Company | null>> {
    return firstValueFrom(this.http.get<ApiDataResponse<Company | null>>('/api/v1/company'));
  }

  saveCompany(payload: UpdateCompanyPayload): Promise<ApiDataResponse<Company>> {
    return firstValueFrom(this.http.put<ApiDataResponse<Company>>('/api/v1/company', payload));
  }

  listLocations(query: LocationListQuery = {}): Promise<ApiListResponse<LocationItem>> {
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
    if (query.is_active === 'true' || query.is_active === 'false') {
      params = params.set('filter[is_active]', query.is_active);
    }
    if (query.state_code && query.state_code.trim() !== '') {
      params = params.set('filter[state_code]', query.state_code.trim());
    }

    return firstValueFrom(
      this.http.get<ApiListResponse<LocationItem>>('/api/v1/locations', { params }),
    );
  }

  createLocation(payload: SaveLocationPayload): Promise<ApiDataResponse<LocationItem>> {
    return firstValueFrom(
      this.http.post<ApiDataResponse<LocationItem>>('/api/v1/locations', payload),
    );
  }

  updateLocation(id: number, payload: SaveLocationPayload): Promise<ApiDataResponse<LocationItem>> {
    return firstValueFrom(
      this.http.put<ApiDataResponse<LocationItem>>(`/api/v1/locations/${id}`, payload),
    );
  }

  activateLocation(id: number, version: number): Promise<ApiDataResponse<LocationItem>> {
    return firstValueFrom(
      this.http.post<ApiDataResponse<LocationItem>>(`/api/v1/locations/${id}/activate`, {
        version,
      }),
    );
  }

  deactivateLocation(id: number, version: number): Promise<ApiDataResponse<LocationItem>> {
    return firstValueFrom(
      this.http.post<ApiDataResponse<LocationItem>>(`/api/v1/locations/${id}/deactivate`, {
        version,
      }),
    );
  }

  listDepartments(query: DepartmentListQuery = {}): Promise<ApiListResponse<DepartmentItem>> {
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
    if (query.is_active === 'true' || query.is_active === 'false') {
      params = params.set('filter[is_active]', query.is_active);
    }
    if (query.is_general === 'true' || query.is_general === 'false') {
      params = params.set('filter[is_general]', query.is_general);
    }

    return firstValueFrom(
      this.http.get<ApiListResponse<DepartmentItem>>('/api/v1/departments', { params }),
    );
  }

  createDepartment(payload: SaveDepartmentPayload): Promise<ApiDataResponse<DepartmentItem>> {
    return firstValueFrom(
      this.http.post<ApiDataResponse<DepartmentItem>>('/api/v1/departments', payload),
    );
  }

  updateDepartment(
    id: number,
    payload: SaveDepartmentPayload,
  ): Promise<ApiDataResponse<DepartmentItem>> {
    return firstValueFrom(
      this.http.put<ApiDataResponse<DepartmentItem>>(`/api/v1/departments/${id}`, payload),
    );
  }

  activateDepartment(id: number, version: number): Promise<ApiDataResponse<DepartmentItem>> {
    return firstValueFrom(
      this.http.post<ApiDataResponse<DepartmentItem>>(`/api/v1/departments/${id}/activate`, {
        version,
      }),
    );
  }

  deactivateDepartment(id: number, version: number): Promise<ApiDataResponse<DepartmentItem>> {
    return firstValueFrom(
      this.http.post<ApiDataResponse<DepartmentItem>>(`/api/v1/departments/${id}/deactivate`, {
        version,
      }),
    );
  }
}
