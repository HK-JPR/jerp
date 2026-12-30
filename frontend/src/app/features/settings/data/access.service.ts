import { HttpClient, HttpParams } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { firstValueFrom } from 'rxjs';

import {
  PermissionRegistryResponse,
  RoleListResponse,
  RoleResponse,
  SaveRolePayload,
  SaveUserPayload,
  SaveUserScopesPayload,
  UserListQuery,
  UserListResponse,
  UserResponse,
  UserScopeMatrixResponse,
} from './access.model';

@Injectable({ providedIn: 'root' })
export class AccessService {
  private readonly http = inject(HttpClient);

  getPermissionRegistry(): Promise<PermissionRegistryResponse> {
    return firstValueFrom(
      this.http.get<PermissionRegistryResponse>('/api/v1/access/permissions'),
    );
  }

  listRoles(perPage = 200): Promise<RoleListResponse> {
    const params = new HttpParams().set('per_page', String(perPage));
    return firstValueFrom(this.http.get<RoleListResponse>('/api/v1/roles', { params }));
  }

  createRole(payload: SaveRolePayload): Promise<RoleResponse> {
    return firstValueFrom(this.http.post<RoleResponse>('/api/v1/roles', payload));
  }

  updateRole(id: number, payload: SaveRolePayload): Promise<RoleResponse> {
    return firstValueFrom(this.http.put<RoleResponse>(`/api/v1/roles/${id}`, payload));
  }

  deleteRole(id: number, version: number): Promise<void> {
    return firstValueFrom(
      this.http.delete<void>(`/api/v1/roles/${id}`, {
        body: { version },
      }),
    );
  }

  listUsers(query: UserListQuery = {}): Promise<UserListResponse> {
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
    if (query.role_id && query.role_id.trim() !== '') {
      params = params.set('filter[role_id]', query.role_id.trim());
    }

    return firstValueFrom(this.http.get<UserListResponse>('/api/v1/users', { params }));
  }

  createUser(payload: SaveUserPayload): Promise<UserResponse> {
    return firstValueFrom(this.http.post<UserResponse>('/api/v1/users', payload));
  }

  updateUser(id: number, payload: SaveUserPayload): Promise<UserResponse> {
    return firstValueFrom(this.http.put<UserResponse>(`/api/v1/users/${id}`, payload));
  }

  activateUser(id: number, version: number): Promise<UserResponse> {
    return firstValueFrom(
      this.http.post<UserResponse>(`/api/v1/users/${id}/activate`, { version }),
    );
  }

  deactivateUser(id: number, version: number): Promise<UserResponse> {
    return firstValueFrom(
      this.http.post<UserResponse>(`/api/v1/users/${id}/deactivate`, { version }),
    );
  }

  getUserScopes(userId: number): Promise<UserScopeMatrixResponse> {
    return firstValueFrom(
      this.http.get<UserScopeMatrixResponse>(`/api/v1/users/${userId}/scopes`),
    );
  }

  updateUserScopes(
    userId: number,
    payload: SaveUserScopesPayload,
  ): Promise<UserScopeMatrixResponse> {
    return firstValueFrom(
      this.http.put<UserScopeMatrixResponse>(`/api/v1/users/${userId}/scopes`, payload),
    );
  }
}
