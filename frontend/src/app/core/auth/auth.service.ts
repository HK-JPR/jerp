import { HttpClient } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { map, Observable, switchMap } from 'rxjs';

import { CsrfService } from './csrf.service';
import {
  AuthUserResponse,
  ChangePasswordPayload,
  LoginPayload,
  LoginResponse,
  MeResponse,
  ScopeStateResponse,
  TwoFactorChallengePayload,
  TwoFactorEnableResponse,
} from './auth.model';

@Injectable({ providedIn: 'root' })
export class AuthService {
  private readonly http = inject(HttpClient);
  private readonly csrfService = inject(CsrfService);

  me(): Observable<MeResponse> {
    return this.http.get<MeResponse>('/api/v1/auth/me');
  }

  getMyScopes(): Observable<ScopeStateResponse> {
    return this.http.get<ScopeStateResponse>('/api/v1/auth/scopes');
  }

  switchActiveScope(
    locationId: number | null,
    departmentId: number | null,
  ): Observable<ScopeStateResponse> {
    return this.csrfService.ensureCsrfCookie().pipe(
      switchMap(() =>
        this.http.put<ScopeStateResponse>('/api/v1/auth/scope', {
          location_id: locationId,
          department_id: departmentId,
        }),
      ),
    );
  }

  login(payload: LoginPayload): Observable<LoginResponse> {
    return this.csrfService.ensureCsrfCookie().pipe(
      switchMap(() => this.http.post<LoginResponse>('/api/v1/auth/login', payload)),
    );
  }

  verifyTwoFactorChallenge(payload: TwoFactorChallengePayload): Observable<LoginResponse> {
    return this.csrfService.ensureCsrfCookie().pipe(
      switchMap(() =>
        this.http.post<LoginResponse>('/api/v1/auth/two-factor-challenge', payload),
      ),
    );
  }

  logout(): Observable<void> {
    return this.csrfService.ensureCsrfCookie().pipe(
      switchMap(() => this.http.post('/api/v1/auth/logout', {}, { responseType: 'text' })),
      map(() => undefined),
    );
  }

  changePassword(payload: ChangePasswordPayload): Observable<AuthUserResponse> {
    return this.csrfService.ensureCsrfCookie().pipe(
      switchMap(() => this.http.put<AuthUserResponse>('/api/v1/auth/password', payload)),
    );
  }

  enableTwoFactor(currentPassword: string): Observable<TwoFactorEnableResponse> {
    return this.csrfService.ensureCsrfCookie().pipe(
      switchMap(() =>
        this.http.post<TwoFactorEnableResponse>('/api/v1/auth/two-factor/enable', {
          current_password: currentPassword,
        }),
      ),
    );
  }

  confirmTwoFactor(code: string): Observable<AuthUserResponse> {
    return this.csrfService.ensureCsrfCookie().pipe(
      switchMap(() =>
        this.http.post<AuthUserResponse>('/api/v1/auth/two-factor/confirm', { code }),
      ),
    );
  }

  disableTwoFactor(currentPassword: string): Observable<AuthUserResponse> {
    return this.csrfService.ensureCsrfCookie().pipe(
      switchMap(() =>
        this.http.delete<AuthUserResponse>('/api/v1/auth/two-factor', {
          body: { current_password: currentPassword },
        }),
      ),
    );
  }
}
