import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { ActivatedRouteSnapshot, provideRouter, Router, RouterStateSnapshot, UrlTree } from '@angular/router';

import { AuthStore } from './auth.store';
import { permissionGuard } from './permission.guard';

describe('permissionGuard', () => {
  let httpTesting: HttpTestingController;
  let authStore: AuthStore;
  let router: Router;

  const dummyRoute = {} as ActivatedRouteSnapshot;
  const dummyState = { url: '/settings/access' } as RouterStateSnapshot;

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
    httpTesting = TestBed.inject(HttpTestingController);
    authStore = TestBed.inject(AuthStore);
    router = TestBed.inject(Router);
  });

  afterEach(() => {
    httpTesting.verify();
    sessionStorage.clear();
  });

  it('redirects guests to /login', async () => {
    const guard = permissionGuard('core.user.view');
    const result = await TestBed.runInInjectionContext(() => guard(dummyRoute, dummyState));
    expect(result instanceof UrlTree).toBeTrue();
    expect(router.serializeUrl(result as UrlTree)).toBe('/login?redirect=%2Fsettings%2Faccess');
  });

  it('redirects authenticated users without permission to /forbidden and allows granted users', async () => {
    sessionStorage.setItem('erp_auth_active', '1');
    const restore = authStore.restoreSession(true);
    httpTesting.expectOne('/api/v1/auth/me').flush({
      data: {
        user: {
          id: 2,
          name: 'Sales User',
          email: 'sales@alankarjewels.in',
          mobile: null,
          is_active: true,
          two_factor_enabled: false,
          roles: ['Sales'],
          permissions: ['sales.invoice.view'],
          max_discount_percent: '3.00',
          last_login_at: null,
          password_changed_at: null,
        },
        session: { idle_timeout_minutes: 120 },
      },
    });
    await restore;

    const denied = await TestBed.runInInjectionContext(() =>
      permissionGuard('core.role.view')(dummyRoute, dummyState),
    );
    expect(denied instanceof UrlTree).toBeTrue();
    expect(router.serializeUrl(denied as UrlTree)).toBe('/forbidden');

    const allowed = await TestBed.runInInjectionContext(() =>
      permissionGuard(['core.role.view', 'sales.invoice.view'])(dummyRoute, dummyState),
    );
    expect(allowed).toBeTrue();
  });
});
