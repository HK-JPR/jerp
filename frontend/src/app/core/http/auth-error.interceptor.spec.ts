import { HttpClient, provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ChangeDetectionStrategy, Component, provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideRouter, Router } from '@angular/router';

import { AuthStore } from '../auth/auth.store';
import { ToastService } from '../../shared/ui/toast/toast.service';
import { authErrorInterceptor } from './auth-error.interceptor';

@Component({
  standalone: true,
  template: '',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
class DummyRouteComponent {}

describe('authErrorInterceptor', () => {
  let http: HttpClient;
  let httpTesting: HttpTestingController;
  let authStore: AuthStore;
  let router: Router;
  let toastService: ToastService;

  beforeEach(async () => {
    sessionStorage.clear();
    await TestBed.configureTestingModule({
      providers: [
        provideExperimentalZonelessChangeDetection(),
        provideRouter([
          { path: 'login', component: DummyRouteComponent },
          { path: 'dashboard', component: DummyRouteComponent },
        ]),
        provideHttpClient(withInterceptors([authErrorInterceptor])),
        provideHttpClientTesting(),
      ],
    }).compileComponents();

    http = TestBed.inject(HttpClient);
    httpTesting = TestBed.inject(HttpTestingController);
    authStore = TestBed.inject(AuthStore);
    router = TestBed.inject(Router);
    toastService = TestBed.inject(ToastService);

    await router.navigate(['/dashboard']);
  });

  afterEach(() => {
    httpTesting.verify();
    sessionStorage.clear();
  });

  it('clears session, shows toast, and redirects to /login?reason=timeout on 401 SESSION_TIMEOUT', () => {
    const toastSpy = spyOn(toastService, 'show');
    const navigateSpy = spyOn(router, 'navigate').and.resolveTo(true);
    const clearSpy = spyOn(authStore, 'clearSession').and.callThrough();

    let status = 0;
    http.get('/api/v1/stock/tags').subscribe({
      error: (err: { status: number }) => {
        status = err.status;
      },
    });

    const req = httpTesting.expectOne('/api/v1/stock/tags');
    req.flush(
      { message: 'Session timed out.', code: 'SESSION_TIMEOUT', errors: {} },
      { status: 401, statusText: 'Unauthorized' },
    );

    expect(status).toBe(401);
    expect(clearSpy).toHaveBeenCalledWith('timeout');
    expect(toastSpy).toHaveBeenCalled();
    expect(navigateSpy).toHaveBeenCalledWith(['/login'], { queryParams: { reason: 'timeout' } });
  });

  it('does not redirect on 401 from /api/v1/auth/login', () => {
    const navigateSpy = spyOn(router, 'navigate').and.resolveTo(true);

    http.post('/api/v1/auth/login', {}).subscribe({ error: () => undefined });
    httpTesting
      .expectOne('/api/v1/auth/login')
      .flush({ message: 'Invalid' }, { status: 401, statusText: 'Unauthorized' });

    expect(navigateSpy).not.toHaveBeenCalled();
  });

  it('keeps silent /api/v1/auth/me unauthenticated probe free of redirect or toast', () => {
    const toastSpy = spyOn(toastService, 'show');
    const navigateSpy = spyOn(router, 'navigate').and.resolveTo(true);

    http.get('/api/v1/auth/me').subscribe({ error: () => undefined });
    httpTesting
      .expectOne('/api/v1/auth/me')
      .flush(
        { message: 'Unauthenticated.', code: 'UNAUTHENTICATED', errors: {} },
        { status: 401, statusText: 'Unauthorized' },
      );

    expect(toastSpy).not.toHaveBeenCalled();
    expect(navigateSpy).not.toHaveBeenCalled();
  });
});
