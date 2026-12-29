import { provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';

import { sanctumInterceptor } from '../../core/http/sanctum.interceptor';
import { EN_MESSAGES } from '../../core/i18n/en';
import { HomePage } from './home.page';

function clearXsrfCookie(): void {
  document.cookie = 'XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/';
}

describe('HomePage', () => {
  let httpTesting: HttpTestingController;

  beforeEach(async () => {
    clearXsrfCookie();

    await TestBed.configureTestingModule({
      imports: [HomePage],
      providers: [
        provideExperimentalZonelessChangeDetection(),
        provideRouter([]),
        provideHttpClient(withInterceptors([sanctumInterceptor])),
        provideHttpClientTesting(),
      ],
    }).compileComponents();

    httpTesting = TestBed.inject(HttpTestingController);
  });

  afterEach(() => {
    httpTesting.verify();
    clearXsrfCookie();
  });

  it('shows loading state then healthy API, database, and Sanctum CSRF status', async () => {
    const fixture = TestBed.createComponent(HomePage);
    fixture.detectChanges();

    const element = fixture.nativeElement as HTMLElement;
    expect(element.querySelector('h1')?.textContent?.trim()).toBe(EN_MESSAGES['home.title']);
    expect(element.querySelector('[data-testid="runtime-status"]')?.textContent?.trim()).toBe(
      EN_MESSAGES['home.statusReady'],
    );
    expect(element.querySelector('[data-testid="api-status"]')?.textContent?.trim()).toBe(
      EN_MESSAGES['home.apiChecking'],
    );

    const csrfReq = httpTesting.expectOne('/sanctum/csrf-cookie');
    const healthReq = httpTesting.expectOne('/api/v1/health');
    expect(csrfReq.request.withCredentials).toBeTrue();
    expect(healthReq.request.withCredentials).toBeTrue();

    document.cookie = 'XSRF-TOKEN=token-123; path=/';
    csrfReq.flush('', { status: 204, statusText: 'No Content' });
    healthReq.flush({
      status: 'ok',
      checks: { database: 'ok' },
      timestamp: '2026-12-26T10:15:00Z',
    });

    await fixture.whenStable();

    expect(element.querySelector('[data-testid="api-status"]')?.textContent?.trim()).toBe(
      EN_MESSAGES['home.apiHealthy'],
    );
    expect(element.querySelector('[data-testid="db-status"]')?.textContent?.trim()).toBe(
      EN_MESSAGES['home.databaseOk'],
    );
    expect(element.querySelector('[data-testid="csrf-status"]')?.textContent?.trim()).toBe(
      EN_MESSAGES['home.csrfReady'],
    );
    expect(element.querySelector('[data-testid="health-timestamp"]')?.textContent?.trim()).toBe(
      '2026-12-26T10:15:00Z',
    );
  });

  it('shows degraded state when health endpoint returns 503 error payload', async () => {
    const fixture = TestBed.createComponent(HomePage);
    fixture.detectChanges();

    httpTesting.expectOne('/sanctum/csrf-cookie').flush('', { status: 204, statusText: 'No Content' });
    httpTesting.expectOne('/api/v1/health').flush(
      {
        status: 'error',
        checks: { database: 'error' },
        timestamp: '2026-12-26T10:15:00Z',
      },
      { status: 503, statusText: 'Service Unavailable' },
    );

    await fixture.whenStable();

    const element = fixture.nativeElement as HTMLElement;
    expect(element.querySelector('[data-testid="api-status"]')?.textContent?.trim()).toBe(
      EN_MESSAGES['home.apiDegraded'],
    );
    expect(element.querySelector('[data-testid="db-status"]')?.textContent?.trim()).toBe(
      EN_MESSAGES['home.databaseError'],
    );
    expect(element.querySelector('[data-testid="api-error-banner"]')).toBeNull();
  });

  it('shows unreachable error banner and recovers on recheck', async () => {
    const fixture = TestBed.createComponent(HomePage);
    fixture.detectChanges();

    httpTesting.expectOne('/sanctum/csrf-cookie').flush('Down', { status: 504, statusText: 'Gateway Timeout' });
    httpTesting.expectOne('/api/v1/health').flush('Down', { status: 504, statusText: 'Gateway Timeout' });

    await fixture.whenStable();

    const element = fixture.nativeElement as HTMLElement;
    expect(element.querySelector('[data-testid="api-status"]')?.textContent?.trim()).toBe(
      EN_MESSAGES['home.apiUnreachable'],
    );
    expect(element.querySelector('[data-testid="csrf-status"]')?.textContent?.trim()).toBe(
      EN_MESSAGES['home.csrfError'],
    );
    expect(element.querySelector('[data-testid="api-error-banner"]')?.textContent?.trim()).toBe(
      EN_MESSAGES['home.errorHint'],
    );

    const recheckBtn = element.querySelector('[data-testid="recheck-health-btn"]') as HTMLButtonElement;
    recheckBtn.click();
    fixture.detectChanges();

    document.cookie = 'XSRF-TOKEN=recovered-token; path=/';
    httpTesting.expectOne('/sanctum/csrf-cookie').flush('', { status: 204, statusText: 'No Content' });
    httpTesting.expectOne('/api/v1/health').flush({
      status: 'ok',
      checks: { database: 'ok' },
      timestamp: '2026-12-26T10:20:00Z',
    });

    await fixture.whenStable();

    expect(element.querySelector('[data-testid="api-status"]')?.textContent?.trim()).toBe(
      EN_MESSAGES['home.apiHealthy'],
    );
    expect(element.querySelector('[data-testid="api-error-banner"]')).toBeNull();
  });
});
