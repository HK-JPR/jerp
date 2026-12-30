import { HttpErrorResponse } from '@angular/common/http';

export interface AuthUser {
  readonly id: number;
  readonly name: string;
  readonly email: string;
  readonly mobile: string | null;
  readonly is_active: boolean;
  readonly two_factor_enabled: boolean;
  readonly roles?: readonly string[];
  readonly permissions?: readonly string[];
  readonly max_discount_percent?: string | null;
  readonly last_login_at: string | null;
  readonly password_changed_at: string | null;
}

export interface AuthSessionInfo {
  readonly idle_timeout_minutes: number;
}

export interface LoginPayload {
  readonly email: string;
  readonly password: string;
  readonly remember?: boolean;
}

export interface LoginResponse {
  readonly data: {
    readonly two_factor: boolean;
    readonly user: AuthUser | null;
    readonly session: AuthSessionInfo | null;
  };
}

export interface TwoFactorChallengePayload {
  readonly code?: string;
  readonly recovery_code?: string;
}

export interface MeResponse {
  readonly data: {
    readonly user: AuthUser;
    readonly session: AuthSessionInfo;
  };
}

export interface ChangePasswordPayload {
  readonly current_password: string;
  readonly password: string;
  readonly password_confirmation: string;
}

export interface AuthUserResponse {
  readonly data: {
    readonly user: AuthUser;
  };
}

export interface TwoFactorEnableResponse {
  readonly data: {
    readonly secret: string;
    readonly otpauth_url: string;
    readonly recovery_codes: readonly string[];
  };
}

export interface TwoFactorSetupData {
  readonly secret: string;
  readonly otpauth_url: string;
  readonly recovery_codes: readonly string[];
}

export interface ParsedApiError {
  readonly status: number;
  readonly message: string;
  readonly code: string | null;
  readonly fieldErrors: Readonly<Record<string, readonly string[]>>;
}

interface RawApiErrorBody {
  readonly message?: unknown;
  readonly code?: unknown;
  readonly errors?: unknown;
}

export function extractApiError(error: unknown): ParsedApiError {
  if (!(error instanceof HttpErrorResponse)) {
    return {
      status: 0,
      message: 'Unexpected error communicating with server.',
      code: null,
      fieldErrors: {},
    };
  }

  const rawBody =
    error.error !== null && typeof error.error === 'object'
      ? (error.error as RawApiErrorBody)
      : null;

  const code = typeof rawBody?.code === 'string' && rawBody.code !== '' ? rawBody.code : null;
  const message =
    typeof rawBody?.message === 'string' && rawBody.message !== ''
      ? rawBody.message
      : error.message || 'Request failed.';

  const fieldErrors: Record<string, readonly string[]> = {};
  if (rawBody?.errors !== null && rawBody?.errors !== undefined && typeof rawBody.errors === 'object') {
    for (const [field, messages] of Object.entries(rawBody.errors as Record<string, unknown>)) {
      if (Array.isArray(messages)) {
        const cleanMessages = messages.filter((item): item is string => typeof item === 'string');
        if (cleanMessages.length > 0) {
          fieldErrors[field] = cleanMessages;
        }
      }
    }
  }

  return {
    status: error.status,
    message,
    code,
    fieldErrors,
  };
}
