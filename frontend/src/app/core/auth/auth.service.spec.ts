import { provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';

import { sanctumInterceptor } from '../http/sanctum.interceptor';
import { AuthService } from './auth.service';

describe('AuthService', () => {
  let service: AuthService;
  let httpTesting: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [
        provideExperimentalZonelessChangeDetection(),
        provideHttpClient(withInterceptors([sanctumInterceptor])),
        provideHttpClientTesting(),
      ],
    });

    service = TestBed.inject(AuthService);
    httpTesting = TestBed.inject(HttpTestingController);
  });

  afterEach(() => {
    httpTesting.verify();
  });

  it('fetches current session user via /api/v1/auth/me', () => {
    let email = '';
    service.me().subscribe((response) => {
      email = response.data.user.email;
    });

    const req = httpTesting.expectOne('/api/v1/auth/me');
    expect(req.request.method).toBe('GET');
    req.flush({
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

    expect(email).toBe('aarav@alankarjewels.in');
  });

  it('requests CSRF cookie before login, 2FA challenge, password update, 2FA manage, and logout', () => {
    let twoFactor = false;
    service
      .login({ email: 'aarav@alankarjewels.in', password: 'Alankar@2026!', remember: true })
      .subscribe((res) => {
        twoFactor = res.data.two_factor;
      });

    httpTesting.expectOne('/sanctum/csrf-cookie').flush('', { status: 204, statusText: 'No Content' });
    const loginReq = httpTesting.expectOne('/api/v1/auth/login');
    expect(loginReq.request.method).toBe('POST');
    expect(loginReq.request.body).toEqual({
      email: 'aarav@alankarjewels.in',
      password: 'Alankar@2026!',
      remember: true,
    });
    loginReq.flush({ data: { two_factor: true, user: null, session: null } });
    expect(twoFactor).toBeTrue();

    service.verifyTwoFactorChallenge({ code: '123456' }).subscribe();
    httpTesting.expectOne('/sanctum/csrf-cookie').flush('', { status: 204, statusText: 'No Content' });
    const challengeReq = httpTesting.expectOne('/api/v1/auth/two-factor-challenge');
    expect(challengeReq.request.method).toBe('POST');
    expect(challengeReq.request.body).toEqual({ code: '123456' });
    challengeReq.flush({ data: { two_factor: false, user: null, session: null } });

    service
      .changePassword({
        current_password: 'Alankar@2026!',
        password: 'NewPassword@2027!',
        password_confirmation: 'NewPassword@2027!',
      })
      .subscribe();
    httpTesting.expectOne('/sanctum/csrf-cookie').flush('', { status: 204, statusText: 'No Content' });
    const pwReq = httpTesting.expectOne('/api/v1/auth/password');
    expect(pwReq.request.method).toBe('PUT');
    pwReq.flush({ data: { user: { id: 1 } } });

    service.enableTwoFactor('Alankar@2026!').subscribe();
    httpTesting.expectOne('/sanctum/csrf-cookie').flush('', { status: 204, statusText: 'No Content' });
    const enableReq = httpTesting.expectOne('/api/v1/auth/two-factor/enable');
    expect(enableReq.request.method).toBe('POST');
    enableReq.flush({ data: { secret: 'ABC', otpauth_url: 'otpauth://', recovery_codes: [] } });

    service.confirmTwoFactor('654321').subscribe();
    httpTesting.expectOne('/sanctum/csrf-cookie').flush('', { status: 204, statusText: 'No Content' });
    const confirmReq = httpTesting.expectOne('/api/v1/auth/two-factor/confirm');
    expect(confirmReq.request.method).toBe('POST');
    confirmReq.flush({ data: { user: { id: 1 } } });

    service.disableTwoFactor('Alankar@2026!').subscribe();
    httpTesting.expectOne('/sanctum/csrf-cookie').flush('', { status: 204, statusText: 'No Content' });
    const disableReq = httpTesting.expectOne('/api/v1/auth/two-factor');
    expect(disableReq.request.method).toBe('DELETE');
    expect(disableReq.request.body).toEqual({ current_password: 'Alankar@2026!' });
    disableReq.flush({ data: { user: { id: 1 } } });

    service.logout().subscribe();
    httpTesting.expectOne('/sanctum/csrf-cookie').flush('', { status: 204, statusText: 'No Content' });
    const logoutReq = httpTesting.expectOne('/api/v1/auth/logout');
    expect(logoutReq.request.method).toBe('POST');
    logoutReq.flush('', { status: 204, statusText: 'No Content' });
  });
});
