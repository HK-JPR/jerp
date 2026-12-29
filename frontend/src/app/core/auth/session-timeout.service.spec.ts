import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ChangeDetectionStrategy, Component, provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideRouter, Router } from '@angular/router';

import { ToastService } from '../../shared/ui/toast/toast.service';
import { AuthStore } from './auth.store';
import { SessionTimeoutService } from './session-timeout.service';

@Component({
  standalone: true,
  template: '',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
class DummyPage {}

describe('SessionTimeoutService', () => {
  let service: SessionTimeoutService;
  let authStore: AuthStore;
  let router: Router;
  let toastService: ToastService;
  let httpTesting: HttpTestingController;

  beforeEach(async () => {
    sessionStorage.clear();
    await TestBed.configureTestingModule({
      providers: [
        provideExperimentalZonelessChangeDetection(),
        provideRouter([
          { path: 'login', component: DummyPage },
          { path: 'dashboard', component: DummyPage },
        ]),
        provideHttpClient(),
        provideHttpClientTesting(),
      ],
    }).compileComponents();

    service = TestBed.inject(SessionTimeoutService);
    authStore = TestBed.inject(AuthStore);
    router = TestBed.inject(Router);
    toastService = TestBed.inject(ToastService);
    httpTesting = TestBed.inject(HttpTestingController);
    await router.navigate(['/dashboard']);
  });

  afterEach(() => {
    service.stop();
    httpTesting.verify();
    sessionStorage.clear();
  });

  it('shows warning near idle threshold and logs out on idle timeout', async () => {
    sessionStorage.setItem('erp_auth_active', '1');
    const restore = authStore.restoreSession();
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
        session: { idle_timeout_minutes: 10 },
      },
    });
    await restore;

    const baseTime = Date.now() + 20_000;
    const toastSpy = spyOn(toastService, 'show');
    const navigateSpy = spyOn(router, 'navigate').and.resolveTo(true);

    service.recordActivity(baseTime);

    // 8 minutes elapsed -> 2 minute warning fires once
    await service.checkIdleTimeout(baseTime + 8 * 60_000);
    expect(service.warningShown()).toBeTrue();
    expect(toastSpy).toHaveBeenCalledTimes(1);

    // Activity resets warning
    service.recordActivity(baseTime + 8 * 60_000 + 20_000);
    expect(service.warningShown()).toBeFalse();

    // 10 minutes after last activity -> full timeout logout + redirect
    const checkPromise = service.checkIdleTimeout(baseTime + 18 * 60_000 + 25_000);
    await Promise.resolve();
    httpTesting.expectOne('/sanctum/csrf-cookie').flush('', { status: 204, statusText: 'No Content' });
    await Promise.resolve();
    httpTesting.expectOne('/api/v1/auth/logout').flush('', { status: 204, statusText: 'No Content' });
    await checkPromise;

    expect(authStore.isAuthenticated()).toBeFalse();
    expect(navigateSpy).toHaveBeenCalledWith(['/login'], { queryParams: { reason: 'timeout' } });
  });
});
