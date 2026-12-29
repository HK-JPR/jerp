export interface GstStateOption {
  readonly code: string;
  readonly name: string;
}

export interface PaginationMeta {
  readonly current_page: number;
  readonly per_page: number;
  readonly total: number;
  readonly last_page: number;
}

export interface ApiDataResponse<T> {
  readonly data: T;
}

export interface ApiListResponse<T> {
  readonly data: readonly T[];
  readonly meta: PaginationMeta;
}

export interface Company {
  readonly id: number;
  readonly legal_name: string;
  readonly trade_name: string | null;
  readonly address: string | null;
  readonly city: string | null;
  readonly state_code: string | null;
  readonly state_name: string | null;
  readonly pincode: string | null;
  readonly gstin: string | null;
  readonly pan: string | null;
  readonly phone: string | null;
  readonly email: string | null;
  readonly website: string | null;
  readonly financial_year_start_month: number;
  readonly timezone: string;
  readonly currency_code: string;
  readonly version: number;
  readonly created_at: string | null;
  readonly updated_at: string | null;
}

export interface UpdateCompanyPayload {
  readonly legal_name: string;
  readonly trade_name: string | null;
  readonly address: string | null;
  readonly city: string | null;
  readonly state_code: string | null;
  readonly pincode: string | null;
  readonly gstin: string | null;
  readonly pan: string | null;
  readonly phone: string | null;
  readonly email: string | null;
  readonly website: string | null;
  readonly financial_year_start_month: number;
  readonly version?: number;
}

export interface LocationItem {
  readonly id: number;
  readonly code: string;
  readonly name: string;
  readonly address: string | null;
  readonly city: string | null;
  readonly state_code: string;
  readonly state_name: string | null;
  readonly pincode: string | null;
  readonly gstin: string | null;
  readonly phone: string | null;
  readonly email: string | null;
  readonly is_active: boolean;
  readonly version: number;
  readonly created_at: string | null;
  readonly updated_at: string | null;
}

export interface SaveLocationPayload {
  readonly code: string;
  readonly name: string;
  readonly address: string | null;
  readonly city: string | null;
  readonly state_code: string;
  readonly pincode: string | null;
  readonly gstin: string | null;
  readonly phone: string | null;
  readonly email: string | null;
  readonly version?: number;
}

export interface LocationListQuery {
  readonly page?: number;
  readonly per_page?: number;
  readonly search?: string;
  readonly sort?: string;
  readonly is_active?: '' | 'true' | 'false';
  readonly state_code?: string;
}

export interface DepartmentItem {
  readonly id: number;
  readonly code: string;
  readonly name: string;
  readonly is_general: boolean;
  readonly is_active: boolean;
  readonly version: number;
  readonly created_at: string | null;
  readonly updated_at: string | null;
}

export interface SaveDepartmentPayload {
  readonly code: string;
  readonly name: string;
  readonly is_general: boolean;
  readonly version?: number;
}

export interface DepartmentListQuery {
  readonly page?: number;
  readonly per_page?: number;
  readonly search?: string;
  readonly sort?: string;
  readonly is_active?: '' | 'true' | 'false';
  readonly is_general?: '' | 'true' | 'false';
}
