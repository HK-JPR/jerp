export interface StateCodeOption {
  readonly code: string;
  readonly name: string;
}

export interface PaginationMeta {
  readonly current_page: number;
  readonly per_page: number;
  readonly total: number;
  readonly last_page: number;
}

export interface ApiItemResponse<T> {
  readonly data: T;
}

export interface ApiListResponse<T> {
  readonly data: readonly T[];
  readonly meta: PaginationMeta;
}

export interface CompanyProfile {
  readonly id: number;
  readonly legal_name: string;
  readonly trade_name: string | null;
  readonly second_language_name: string | null;
  readonly gstin: string | null;
  readonly pan_masked: string | null;
  readonly has_pan: boolean;
  readonly state_code: string;
  readonly address: string | null;
  readonly city: string | null;
  readonly pincode: string | null;
  readonly phone: string | null;
  readonly email: string | null;
  readonly website: string | null;
  readonly fin_year_start_month: number;
  readonly version: number;
  readonly updated_at: string | null;
}

export interface UpdateCompanyPayload {
  readonly legal_name: string;
  readonly trade_name: string | null;
  readonly second_language_name: string | null;
  readonly state_code: string;
  readonly gstin: string | null;
  readonly pan?: string | null;
  readonly clear_pan?: boolean;
  readonly address: string | null;
  readonly city: string | null;
  readonly pincode: string | null;
  readonly phone: string | null;
  readonly email: string | null;
  readonly website: string | null;
  readonly fin_year_start_month: number;
  readonly version: number;
}

export interface LocationRecord {
  readonly id: number;
  readonly code: string;
  readonly name: string;
  readonly address: string | null;
  readonly city: string | null;
  readonly pincode: string | null;
  readonly state_code: string;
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
  readonly state_code: string;
  readonly gstin: string | null;
  readonly address: string | null;
  readonly city: string | null;
  readonly pincode: string | null;
  readonly phone: string | null;
  readonly email: string | null;
  readonly is_active: boolean;
  readonly version?: number;
}

export interface DepartmentRecord {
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
  readonly is_active: boolean;
  readonly version?: number;
}

export interface ListQueryParams {
  readonly q?: string;
  readonly isActive?: '' | '1' | '0';
  readonly stateCode?: string;
  readonly sort?: string;
  readonly perPage?: number;
}

export interface ApiErrorDetail {
  readonly status: number;
  readonly code: string | null;
  readonly message: string;
  readonly fieldErrors: Readonly<Record<string, readonly string[]>>;
}

export function extractOrganizationApiError(error: unknown, fallbackMessage: string): ApiErrorDetail {
  const err = error as { status?: unknown; error?: unknown } | null;
  const status = typeof err?.status === 'number' ? err.status : 0;
  const body =
    err?.error && typeof err.error === 'object'
      ? (err.error as { message?: unknown; code?: unknown; errors?: unknown })
      : null;

  const code = typeof body?.code === 'string' ? body.code : null;
  const message =
    typeof body?.message === 'string' && body.message.trim() !== ''
      ? body.message
      : fallbackMessage;

  const fieldErrors: Record<string, string[]> = {};
  if (body?.errors && typeof body.errors === 'object' && !Array.isArray(body.errors)) {
    for (const [key, value] of Object.entries(body.errors as Record<string, unknown>)) {
      if (Array.isArray(value)) {
        const messages = value.filter((item): item is string => typeof item === 'string');
        if (messages.length > 0) {
          fieldErrors[key] = messages;
        }
      }
    }
  }

  return { status, code, message, fieldErrors };
}
