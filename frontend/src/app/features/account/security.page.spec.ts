import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';

import { AuthStore } from '../../core/auth/auth.store';
import { ConfirmService } from '../../shared/ui/confirm/confirm.service';
import { SecurityPage } from './security.page';

describe('SecurityPage', () => {
  let httpTesting: HttpTestingController;
  let authStore: AuthStore;
  let confirmService: ConfirmService;

  beforeEach(async () => {
    sessionStorage.clear();
    await TestBed.configureTestingModule({
      imports: [SecurityPage],
      providers: [
        provideExperimentalZonelessChangeDetection(),
        provideRouter([]),
        provideHttpClient(),
        provideHttpClientTesting(),
      ],
    }).compileComponents();

    httpTesting = TestBed.inject(HttpTestingController);
    authStore = TestBed.inject(AuthStore);
    confirmService = TestBed.inject(ConfirmService);

    sessionStorage.setItem('erp_auth_active', '1');
    const restore = authStore.restoreSession();
    httpTesting.expectOne('/api/v1/auth/me').flush({
      data: {
        user: {
          id: 1,
          name: 'Aarav Mehta',
          email: 'aarav@alankarjewels.in',
          mobile: null,
          is_active: true,
          two_factor_enabled: false,
          last_login_at: '2026-12-27T10:00:00Z',
          password_changed_at: null,
        },
        session: { idle_timeout_minutes: 120 },
      },
    });
    await restore;
  });

  afterEach(() => {
    httpTesting.verify();
    sessionStorage.clear();
  });

  it('displays live password policy checklist and submits valid password update', async () => {
    const fixture = TestBed.createComponent(SecurityPage);
    fixture.detectChanges();
    const element = fixture.nativeElement as HTMLElement;

    expect(element.querySelector('[data-testid="security-user-email"]')?.textContent).toContain(
      'aarav@alankarjewels.in',
    );

    const newPwInput = element.querySelector('[data-testid="security-new-password"]') as HTMLInputElement;
    newPwInput.value = 'abc';
    newPwInput.dispatchEvent(new Event('input'));
    fixture.detectChanges();
    expect(element.querySelectorAll('.rule-item.is-met').length).toBe(1);

    const currentPwInput = element.querySelector(
      '[data-testid="security-current-password"]',
    ) as HTMLInputElement;
    const confirmPwInput = element.querySelector(
      '[data-testid="security-confirm-password"]',
    ) as HTMLInputElement;

    currentPwInput.value = 'Alankar@2026!';
    currentPwInput.dispatchEvent(new Event('input'));
    newPwInput.value = 'StrongPass@2027!';
    newPwInput.dispatchEvent(new Event('input'));
    confirmPwInput.value = 'StrongPass@2027!';
    confirmPwInput.dispatchEvent(new Event('input'));
    fixture.detectChanges();

    expect(element.querySelectorAll('.rule-item.is-met').length).toBe(5);

    (element.querySelector('[data-testid="security-update-password-btn"]') as HTMLButtonElement).click();
    await Promise.resolve();

    httpTesting.expectOne('/sanctum/csrf-cookie').flush('', { status: 204, statusText: 'No Content' });
    const req = httpTesting.expectOne('/api/v1/auth/password');
    expect(req.request.method).toBe('PUT');
    req.flush({
      data: {
        user: {
          ...authStore.user()!,
          password_changed_at: '2026-12-27T11:00:00Z',
        },
      },
    });

    await fixture.whenStable();
    expect(authStore.user()?.password_changed_at).toBe('2026-12-27T11:00:00Z');
  });

  it('enables, confirms, and disables two-factor authentication', async () => {
    const fixture = TestBed.createComponent(SecurityPage);
    fixture.detectChanges();
    const element = fixture.nativeElement as HTMLElement;

    (element.querySelector('[data-testid="security-enable-2fa-btn"]') as HTMLButtonElement).click();
    fixture.detectChanges();

    const setupPwInput = element.querySelector(
      '[data-testid="security-setup-password"]',
    ) as HTMLInputElement;
    setupPwInput.value = 'Alankar@2026!';
    setupPwInput.dispatchEvent(new Event('input'));
    fixture.detectChanges();

    (element.querySelector('[data-testid="security-generate-secret-btn"]') as HTMLButtonElement).click();
    await Promise.resolve();

    httpTesting.expectOne('/sanctum/csrf-cookie').flush('', { status: 204, statusText: 'No Content' });
    httpTesting.expectOne('/api/v1/auth/two-factor/enable').flush({
      data: {
        secret: 'JBSWY3DPEHPK3PXP',
        otpauth_url: 'otpauth://totp/JewelleryERP:aarav@alankarjewels.in?secret=JBSWY3DPEHPK3PXP',
        recovery_codes: ['AAAA-1111', 'BBBB-2222'],
      },
    });

    await fixture.whenStable();
    fixture.detectChanges();

    expect(element.querySelector('[data-testid="security-2fa-secret"]')?.textContent).toContain(
      'JBSWY3DPEHPK3PXP',
    );

    const codeInput = element.querySelector('[data-testid="security-confirm-2fa-input"]') as HTMLInputElement;
    codeInput.value = '123456';
    codeInput.dispatchEvent(new Event('input'));
    fixture.detectChanges();

    (element.querySelector('[data-testid="security-confirm-2fa-btn"]') as HTMLButtonElement).click();
    await Promise.resolve();

    httpTesting.expectOne('/sanctum/csrf-cookie').flush('', { status: 204, statusText: 'No Content' });
    httpTesting.expectOne('/api/v1/auth/two-factor/confirm').flush({
      data: {
        user: {
          ...authStore.user()!,
          two_factor_enabled: true,
        },
      },
    });

    await fixture.whenStable();
    fixture.detectChanges();

    expect(authStore.user()?.two_factor_enabled).toBeTrue();
    expect(element.querySelector('[data-testid="security-2fa-enabled-alert"]')).not.toBeNull();

    // Disable 2FA with confirmation
    spyOn(confirmService, 'confirm').and.resolveTo(true);
    const disablePwInput = element.querySelector(
      '[data-testid="security-disable-password"]',
    ) as HTMLInputElement;
    disablePwInput.value = 'Alankar@2026!';
    disablePwInput.dispatchEvent(new Event('input'));
    fixture.detectChanges();

    (element.querySelector('[data-testid="security-disable-2fa-btn"]') as HTMLButtonElement).click();
    await Promise.resolve();
    await Promise.resolve();

    httpTesting.expectOne('/sanctum/csrf-cookie').flush('', { status: 204, statusText: 'No Content' });
    httpTesting.expectOne('/api/v1/auth/two-factor').flush({
      data: {
        user: {
          ...authStore.user()!,
          two_factor_enabled: false,
        },
      },
    });

    await fixture.whenStable();
    expect(authStore.user()?.two_factor_enabled).toBeFalse();
  });
});
