import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { ActivatedRouteSnapshot, provideRouter, RouterStateSnapshot, UrlTree } from '@angular/router';

import { authGuard } from './auth.guard';
import { AuthStore } from './auth.store';

describe('authGuard', () => {
  let authStore: AuthStore;
  let httpTesting: HttpTestingController;

  beforeEach(() => {
    sessionStorage.clear();
    TestBed.configureTestingModule({
      providers: [
        provideExperimentalZonelessChangeDetection(),
        provideRouter([]),
        provideHttpClient(),
        provideHttpClientTesting(),
      ],
    });

    authStore = TestBed.inject(AuthStore);
    httpTesting = TestBed.inject(HttpTestingController);
  });

  afterEach(() => {
    httpTesting.verify();
    sessionStorage.clear();
  });

  it('redirects unauthenticated users to /login preserving target url and reason', async () => {
    authStore.clearSession('timeout');

    const result = await TestBed.runInInjectionContext(() =>
      authGuard({} as ActivatedRouteSnapshot, { url: '/account/security' } as RouterStateSnapshot),
    );

    expect(result instanceof UrlTree).toBeTrue();
    expect((result as UrlTree).toString()).toBe('/login?reason=timeout&redirect=%2Faccount%2Fsecurity');
  });

  it('allows authenticated users after session restore', async () => {
    sessionStorage.setItem('erp_auth_active', '1');

    const guardPromise = TestBed.runInInjectionContext(() =>
      authGuard({} as ActivatedRouteSnapshot, { url: '/account/security' } as RouterStateSnapshot),
    );

    httpTesting.expectOne('/api/v1/auth/me').flush({
      data: {
        user: {
          id: 1,
          name: 'Aarav',
          email: 'aarav@alankarjewels.in',
          mobile: null,
          is_active: true,
          two_factor_enabled: false,
          last_login_at: null,
          password_changed_at: null,
        },
        session: { idle_timeout_minutes: 120 },
      },
    });

    const result = await guardPromise;
    expect(result).toBeTrue();
  });
});
