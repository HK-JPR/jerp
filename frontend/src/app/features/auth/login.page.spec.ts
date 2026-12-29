import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter, Router } from '@angular/router';

import { AuthStore } from '../../core/auth/auth.store';
import { EN_MESSAGES } from '../../core/i18n/en';
import { LoginPage } from './login.page';

describe('LoginPage', () => {
  let httpTesting: HttpTestingController;
  let router: Router;
  let authStore: AuthStore;

  async function setup(queryParams: Record<string, string> = {}): Promise<void> {
    await TestBed.configureTestingModule({
      imports: [LoginPage],
      providers: [
        provideExperimentalZonelessChangeDetection(),
        provideRouter([{ path: '**', component: LoginPage }]),
        provideHttpClient(),
        provideHttpClientTesting(),
        {
          provide: ActivatedRoute,
          useValue: {
            snapshot: {
              queryParamMap: convertToParamMap(queryParams),
            },
          },
        },
      ],
    }).compileComponents();

    httpTesting = TestBed.inject(HttpTestingController);
    router = TestBed.inject(Router);
    authStore = TestBed.inject(AuthStore);
  }

  afterEach(() => {
    httpTesting.verify();
    sessionStorage.clear();
  });

  it('validates required email and password fields and shows timeout banner', async () => {
    await setup({ reason: 'timeout' });
    const fixture = TestBed.createComponent(LoginPage);
    fixture.detectChanges();

    const element = fixture.nativeElement as HTMLElement;
    expect(element.querySelector('[data-testid="login-timeout-alert"]')?.textContent).toContain(
      EN_MESSAGES['login.timeoutBanner'],
    );

    const submitBtn = element.querySelector('[data-testid="login-submit-btn"]') as HTMLButtonElement;
    submitBtn.click();
    fixture.detectChanges();
    await fixture.whenStable();

    expect(element.textContent).toContain(EN_MESSAGES['login.emailRequired']);
    expect(element.textContent).toContain(EN_MESSAGES['login.passwordRequired']);
  });

  it('shows server error on invalid credentials and completes 2FA login challenge', async () => {
    await setup();
    const navigateSpy = spyOn(router, 'navigateByUrl').and.resolveTo(true);
    const fixture = TestBed.createComponent(LoginPage);
    fixture.detectChanges();

    const element = fixture.nativeElement as HTMLElement;
    const emailInput = element.querySelector('[data-testid="login-email"]') as HTMLInputElement;
    const passwordInput = element.querySelector('[data-testid="login-password"]') as HTMLInputElement;

    emailInput.value = 'aarav@alankarjewels.in';
    emailInput.dispatchEvent(new Event('input'));
    passwordInput.value = 'WrongPass@1';
    passwordInput.dispatchEvent(new Event('input'));
    fixture.detectChanges();

    const submitBtn = element.querySelector('[data-testid="login-submit-btn"]') as HTMLButtonElement;
    submitBtn.click();
    await Promise.resolve();

    httpTesting.expectOne('/sanctum/csrf-cookie').flush('', { status: 204, statusText: 'No Content' });
    httpTesting
      .expectOne('/api/v1/auth/login')
      .flush(
        {
          message: 'These credentials do not match our records.',
          code: 'AUTH_INVALID_CREDENTIALS',
          errors: { email: ['These credentials do not match our records.'] },
        },
        { status: 422, statusText: 'Unprocessable Entity' },
      );

    await fixture.whenStable();
    fixture.detectChanges();

    expect(element.querySelector('[data-testid="login-error-alert"]')?.textContent).toContain(
      'These credentials do not match our records.',
    );

    // Retry with valid credentials requiring 2FA
    passwordInput.value = 'Alankar@2026!';
    passwordInput.dispatchEvent(new Event('input'));
    submitBtn.click();
    await Promise.resolve();

    httpTesting.expectOne('/sanctum/csrf-cookie').flush('', { status: 204, statusText: 'No Content' });
    httpTesting.expectOne('/api/v1/auth/login').flush({
      data: { two_factor: true, user: null, session: null },
    });

    await fixture.whenStable();
    fixture.detectChanges();

    const totpInput = element.querySelector('[data-testid="login-totp-input"]') as HTMLInputElement;
    expect(totpInput).not.toBeNull();
    totpInput.value = '123456';
    totpInput.dispatchEvent(new Event('input'));
    fixture.detectChanges();

    const verifyBtn = element.querySelector('[data-testid="login-totp-submit"]') as HTMLButtonElement;
    verifyBtn.click();
    await Promise.resolve();

    httpTesting.expectOne('/sanctum/csrf-cookie').flush('', { status: 204, statusText: 'No Content' });
    httpTesting.expectOne('/api/v1/auth/two-factor-challenge').flush({
      data: {
        two_factor: false,
        user: {
          id: 1,
          name: 'Aarav Mehta',
          email: 'aarav@alankarjewels.in',
          mobile: null,
          is_active: true,
          two_factor_enabled: true,
          last_login_at: '2026-12-27T10:00:00Z',
          password_changed_at: null,
        },
        session: { idle_timeout_minutes: 120 },
      },
    });

    await fixture.whenStable();
    expect(authStore.isAuthenticated()).toBeTrue();
    expect(navigateSpy).toHaveBeenCalledWith('/');
  });
});
