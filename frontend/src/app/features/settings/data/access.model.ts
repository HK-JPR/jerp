import { ApiDataResponse, ApiListResponse } from './organization.model';

export interface PermissionEntityDefinition {
  readonly key: string;
  readonly label: string;
  readonly actions: readonly string[];
}

export interface PermissionModuleDefinition {
  readonly key: string;
  readonly label: string;
  readonly entities: readonly PermissionEntityDefinition[];
}

export interface SpecialPermissionDefinition {
  readonly name: string;
  readonly label: string;
  readonly description: string;
}

export interface PermissionRegistryDefinition {
  readonly actions: readonly string[];
  readonly modules: readonly PermissionModuleDefinition[];
  readonly special: readonly SpecialPermissionDefinition[];
}

export interface RoleItem {
  readonly id: number;
  readonly name: string;
  readonly is_system: boolean;
  readonly max_discount_percent: string | null;
  readonly permissions_count: number;
  readonly users_count: number;
  readonly permissions: readonly string[];
  readonly version: number;
  readonly created_at: string | null;
  readonly updated_at: string | null;
}

export interface SaveRolePayload {
  readonly name: string;
  readonly permissions: readonly string[];
  readonly max_discount_percent: string | null;
  readonly version?: number;
}

export interface UserRoleRef {
  readonly id: number;
  readonly name: string;
}

export interface ManagedUserItem {
  readonly id: number;
  readonly name: string;
  readonly email: string;
  readonly mobile: string | null;
  readonly is_active: boolean;
  readonly two_factor_enabled: boolean;
  readonly roles: readonly UserRoleRef[];
  readonly permissions: readonly string[];
  readonly max_discount_percent: string | null;
  readonly version: number;
  readonly last_login_at: string | null;
  readonly password_changed_at: string | null;
  readonly created_at: string | null;
  readonly updated_at: string | null;
}

export interface SaveUserPayload {
  readonly name: string;
  readonly email: string;
  readonly mobile: string | null;
  readonly password?: string;
  readonly role_ids: readonly number[];
  readonly is_active?: boolean;
  readonly version?: number;
}

export interface UserListQuery {
  readonly page?: number;
  readonly per_page?: number;
  readonly search?: string;
  readonly sort?: string;
  readonly is_active?: '' | 'true' | 'false';
  readonly role_id?: string;
}

export interface ScopeLocationOption {
  readonly id: number;
  readonly code: string;
  readonly name: string;
  readonly city: string | null;
  readonly state_code: string;
  readonly is_active: boolean;
}

export interface ScopeDepartmentOption {
  readonly id: number;
  readonly code: string;
  readonly name: string;
  readonly is_general: boolean;
  readonly is_active: boolean;
}

export interface UserScopePair {
  readonly location_id: number;
  readonly department_id: number;
  readonly is_active?: boolean;
}

export interface UserScopeMatrix {
  readonly user_id: number;
  readonly version: number;
  readonly locations: readonly ScopeLocationOption[];
  readonly departments: readonly ScopeDepartmentOption[];
  readonly scopes: readonly UserScopePair[];
}

export interface SaveUserScopesPayload {
  readonly version: number;
  readonly scopes: readonly { readonly location_id: number; readonly department_id: number }[];
}

export type PermissionRegistryResponse = ApiDataResponse<PermissionRegistryDefinition>;
export type RoleResponse = ApiDataResponse<RoleItem>;
export type RoleListResponse = ApiListResponse<RoleItem>;
export type UserResponse = ApiDataResponse<ManagedUserItem>;
export type UserListResponse = ApiListResponse<ManagedUserItem>;
export type UserScopeMatrixResponse = ApiDataResponse<UserScopeMatrix>;
