import { computed, inject, Injectable, signal } from '@angular/core';
import { firstValueFrom } from 'rxjs';

import {
  AuthScopeState,
  AuthUser,
  ChangePasswordPayload,
  LoginPayload,
  TwoFactorChallengePayload,
  TwoFactorSetupData,
  UserScopeOption,
} from './auth.model';
import { AuthService } from './auth.service';

const SESSION_HINT_KEY = 'erp_auth_active';

export type SessionExpiredReason = 'timeout' | 'unauthenticated' | null;

export function scopeOptionKey(locationId: number, departmentId: number): string {
  return `${locationId}:${departmentId}`;
}

@Injectable({ providedIn: 'root' })
export class AuthStore {
  private readonly authService = inject(AuthService);

  private readonly _user = signal<AuthUser | null>(null);
  private readonly _scopes = signal<readonly UserScopeOption[]>([]);
  private readonly _activeScope = signal<UserScopeOption | null>(null);
  private readonly _scopeSwitching = signal<boolean>(false);
  private readonly _initialized = signal<boolean>(false);
  private readonly _twoFactorPending = signal<boolean>(false);
  private readonly _idleTimeoutMinutes = signal<number>(120);
  private readonly _sessionExpiredReason = signal<SessionExpiredReason>(null);

  private restoreInFlight: Promise<void> | null = null;

  readonly user = this._user.asReadonly();
  readonly scopes = this._scopes.asReadonly();
  readonly activeScope = this._activeScope.asReadonly();
  readonly scopeSwitching = this._scopeSwitching.asReadonly();
  readonly activeScopeKey = computed<string>(() => {
    const active = this._activeScope();
    return active ? scopeOptionKey(active.location_id, active.department_id) : '';
  });
  readonly isAuthenticated = computed<boolean>(() => this._user() !== null);
  readonly initialized = this._initialized.asReadonly();
  readonly twoFactorPending = this._twoFactorPending.asReadonly();
  readonly idleTimeoutMinutes = this._idleTimeoutMinutes.asReadonly();
  readonly sessionExpiredReason = this._sessionExpiredReason.asReadonly();
  readonly roles = computed<readonly string[]>(() => this._user()?.roles ?? []);
  readonly permissions = computed<readonly string[]>(() => this._user()?.permissions ?? []);
  readonly canViewCost = computed<boolean>(() => this.hasPermission('cost.view'));
  readonly canViewMargin = computed<boolean>(() => this.hasPermission('margin.view'));
  readonly maxDiscountPercent = computed<string | null>(
    () => this._user()?.max_discount_percent ?? null,
  );

  hasPermission(required: string | readonly string[]): boolean {
    const active = this._user();
    if (!active) {
      return false;
    }

    const granted = active.permissions ?? [];
    if (typeof required === 'string') {
      return granted.includes(required);
    }

    return required.some((permission) => granted.includes(permission));
  }

  restoreSession(force = false): Promise<void> {
    if (this.restoreInFlight) {
      return this.restoreInFlight;
    }

    if (!force && !this.hasSessionHint()) {
      this._initialized.set(true);
      return Promise.resolve();
    }

    const request = firstValueFrom(this.authService.me())
      .then((response) => {
        this._user.set(response.data.user);
        this.applyScopeState(response.data.scope);
        this._idleTimeoutMinutes.set(response.data.session.idle_timeout_minutes);
        this._twoFactorPending.set(false);
        this._sessionExpiredReason.set(null);
        this.writeSessionHint(true);
      })
      .catch(() => {
        this._user.set(null);
        this._scopes.set([]);
        this._activeScope.set(null);
        this._twoFactorPending.set(false);
        this.writeSessionHint(false);
      })
      .finally(() => {
        this._initialized.set(true);
        this.restoreInFlight = null;
      });

    this.restoreInFlight = request;
    return request;
  }

  async login(payload: LoginPayload): Promise<'authenticated' | 'two_factor'> {
    const response = await firstValueFrom(this.authService.login(payload));
    this._sessionExpiredReason.set(null);

    if (response.data.two_factor || response.data.user === null) {
      this._user.set(null);
      this._scopes.set([]);
      this._activeScope.set(null);
      this._twoFactorPending.set(true);
      this.writeSessionHint(false);
      return 'two_factor';
    }

    this._user.set(response.data.user);
    this.applyScopeState(response.data.scope);
    this._twoFactorPending.set(false);
    this._idleTimeoutMinutes.set(response.data.session?.idle_timeout_minutes ?? 120);
    this._initialized.set(true);
    this.writeSessionHint(true);
    return 'authenticated';
  }

  async verifyTwoFactor(payload: TwoFactorChallengePayload): Promise<AuthUser> {
    const response = await firstValueFrom(this.authService.verifyTwoFactorChallenge(payload));
    if (response.data.user === null) {
      throw new Error('Missing user payload after two-factor verification.');
    }

    this._user.set(response.data.user);
    this.applyScopeState(response.data.scope);
    this._twoFactorPending.set(false);
    this._idleTimeoutMinutes.set(response.data.session?.idle_timeout_minutes ?? 120);
    this._sessionExpiredReason.set(null);
    this._initialized.set(true);
    this.writeSessionHint(true);
    return response.data.user;
  }

  async refreshScopes(): Promise<void> {
    if (!this._user()) {
      return;
    }

    const response = await firstValueFrom(this.authService.getMyScopes());
    this.applyScopeState(response.data);
  }

  async switchScope(locationId: number | null, departmentId: number | null): Promise<UserScopeOption | null> {
    this._scopeSwitching.set(true);
    try {
      const response = await firstValueFrom(
        this.authService.switchActiveScope(locationId, departmentId),
      );
      this.applyScopeState(response.data);
      return response.data.active_scope;
    } finally {
      this._scopeSwitching.set(false);
    }
  }

  async logout(): Promise<void> {
    try {
      await firstValueFrom(this.authService.logout());
    } catch {
      // Clear local state even if the backend session already expired.
    } finally {
      this.clearSession(null);
    }
  }

  async changePassword(payload: ChangePasswordPayload): Promise<AuthUser> {
    const response = await firstValueFrom(this.authService.changePassword(payload));
    this._user.set(response.data.user);
    return response.data.user;
  }

  async enableTwoFactor(currentPassword: string): Promise<TwoFactorSetupData> {
    const response = await firstValueFrom(this.authService.enableTwoFactor(currentPassword));
    return response.data;
  }

  async confirmTwoFactor(code: string): Promise<AuthUser> {
    const response = await firstValueFrom(this.authService.confirmTwoFactor(code));
    this._user.set(response.data.user);
    return response.data.user;
  }

  async disableTwoFactor(currentPassword: string): Promise<AuthUser> {
    const response = await firstValueFrom(this.authService.disableTwoFactor(currentPassword));
    this._user.set(response.data.user);
    return response.data.user;
  }

  clearTwoFactorPending(): void {
    this._twoFactorPending.set(false);
  }

  clearSession(reason: SessionExpiredReason = null): void {
    this._user.set(null);
    this._scopes.set([]);
    this._activeScope.set(null);
    this._twoFactorPending.set(false);
    this._sessionExpiredReason.set(reason);
    this._initialized.set(true);
    this.writeSessionHint(false);
  }

  private applyScopeState(scope: AuthScopeState | null | undefined): void {
    if (!scope) {
      this._scopes.set([]);
      this._activeScope.set(null);
      return;
    }

    this._scopes.set(scope.scopes);
    this._activeScope.set(scope.active_scope);
  }

  private hasSessionHint(): boolean {
    try {
      return globalThis.sessionStorage?.getItem(SESSION_HINT_KEY) === '1';
    } catch {
      return false;
    }
  }

  private writeSessionHint(active: boolean): void {
    try {
      if (!globalThis.sessionStorage) {
        return;
      }
      if (active) {
        globalThis.sessionStorage.setItem(SESSION_HINT_KEY, '1');
      } else {
        globalThis.sessionStorage.removeItem(SESSION_HINT_KEY);
      }
    } catch {
      // Ignore storage access errors in restricted contexts.
    }
  }
}
