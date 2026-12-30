import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';

import { AuthUser } from './auth.model';
import { AuthStore } from './auth.store';

const MOCK_USER: AuthUser = {
  id: 1,
  name: 'Aarav Mehta',
  email: 'aarav@alankarjewels.in',
  mobile: '+91 98200 11223',
  is_active: true,
  two_factor_enabled: false,
  last_login_at: '2026-12-27T10:00:00Z',
  password_changed_at: '2026-12-20T08:00:00Z',
};

describe('AuthStore', () => {
  let store: AuthStore;
  let httpTesting: HttpTestingController;

  beforeEach(() => {
    sessionStorage.clear();
    TestBed.configureTestingModule({
      providers: [
        provideExperimentalZonelessChangeDetection(),
        provideHttpClient(),
        provideHttpClientTesting(),
      ],
    });
    store = TestBed.inject(AuthStore);
    httpTesting = TestBed.inject(HttpTestingController);
  });

  afterEach(() => {
    httpTesting.verify();
    sessionStorage.clear();
  });

  it('skips /api/v1/auth/me during boot when no active session hint exists', async () => {
    await store.restoreSession();

    httpTesting.expectNone('/api/v1/auth/me');
    expect(store.initialized()).toBeTrue();
    expect(store.isAuthenticated()).toBeFalse();
  });

  it('restores session via /api/v1/auth/me when session hint exists', async () => {
    sessionStorage.setItem('erp_auth_active', '1');

    const promise = store.restoreSession();
    const req = httpTesting.expectOne('/api/v1/auth/me');
    req.flush({
      data: {
        user: MOCK_USER,
        session: { idle_timeout_minutes: 90 },
      },
    });
    await promise;

    expect(store.isAuthenticated()).toBeTrue();
    expect(store.user()?.email).toBe('aarav@alankarjewels.in');
    expect(store.idleTimeoutMinutes()).toBe(90);
  });

  it('supports two-factor pending flow and logout cleanup', async () => {
    const loginPromise = store.login({
      email: 'aarav@alankarjewels.in',
      password: 'Alankar@2026!',
    });

    await Promise.resolve();
    httpTesting.expectOne('/sanctum/csrf-cookie').flush('', { status: 204, statusText: 'No Content' });
    httpTesting.expectOne('/api/v1/auth/login').flush({
      data: { two_factor: true, user: null, session: null },
    });

    const outcome = await loginPromise;
    expect(outcome).toBe('two_factor');
    expect(store.twoFactorPending()).toBeTrue();
    expect(store.isAuthenticated()).toBeFalse();

    const verifyPromise = store.verifyTwoFactor({ code: '123456' });
    await Promise.resolve();
    httpTesting.expectOne('/sanctum/csrf-cookie').flush('', { status: 204, statusText: 'No Content' });
    httpTesting.expectOne('/api/v1/auth/two-factor-challenge').flush({
      data: {
        two_factor: false,
        user: { ...MOCK_USER, two_factor_enabled: true },
        session: { idle_timeout_minutes: 60 },
      },
    });

    await verifyPromise;
    expect(store.isAuthenticated()).toBeTrue();
    expect(store.twoFactorPending()).toBeFalse();
    expect(store.idleTimeoutMinutes()).toBe(60);
    expect(sessionStorage.getItem('erp_auth_active')).toBe('1');

    const logoutPromise = store.logout();
    await Promise.resolve();
    httpTesting.expectOne('/sanctum/csrf-cookie').flush('', { status: 204, statusText: 'No Content' });
    httpTesting.expectOne('/api/v1/auth/logout').flush('', { status: 204, statusText: 'No Content' });
    await logoutPromise;

    expect(store.isAuthenticated()).toBeFalse();
    expect(sessionStorage.getItem('erp_auth_active')).toBeNull();
  });

  it('derives canViewCost and canViewMargin independently from user permissions', async () => {
    expect(store.canViewCost()).toBeFalse();
    expect(store.canViewMargin()).toBeFalse();

    sessionStorage.setItem('erp_auth_active', '1');
    const restoreCostOnly = store.restoreSession(true);
    httpTesting.expectOne('/api/v1/auth/me').flush({
      data: {
        user: { ...MOCK_USER, permissions: ['cost.view'] },
        session: { idle_timeout_minutes: 120 },
      },
    });
    await restoreCostOnly;

    expect(store.canViewCost()).toBeTrue();
    expect(store.canViewMargin()).toBeFalse();

    const restoreBoth = store.restoreSession(true);
    httpTesting.expectOne('/api/v1/auth/me').flush({
      data: {
        user: { ...MOCK_USER, permissions: ['cost.view', 'margin.view'] },
        session: { idle_timeout_minutes: 120 },
      },
    });
    await restoreBoth;

    expect(store.canViewCost()).toBeTrue();
    expect(store.canViewMargin()).toBeTrue();

    store.clearSession(null);
    expect(store.canViewCost()).toBeFalse();
    expect(store.canViewMargin()).toBeFalse();
  });
});
