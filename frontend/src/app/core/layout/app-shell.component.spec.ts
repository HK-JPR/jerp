import { BreakpointObserver, BreakpointState } from '@angular/cdk/layout';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideRouter, Router } from '@angular/router';
import { BehaviorSubject } from 'rxjs';

import { AuthStore } from '../auth/auth.store';
import { PrototypeSessionStore } from '../prototype/prototype-session.store';
import { AppShellComponent } from './app-shell.component';

describe('AppShellComponent', () => {
  let store: PrototypeSessionStore;
  let authStore: AuthStore;
  let httpTesting: HttpTestingController;
  let router: Router;
  let breakpoint$: BehaviorSubject<BreakpointState>;

  beforeEach(async () => {
    sessionStorage.clear();
    breakpoint$ = new BehaviorSubject<BreakpointState>({
      matches: false,
      breakpoints: {},
    });

    await TestBed.configureTestingModule({
      imports: [AppShellComponent],
      providers: [
        provideExperimentalZonelessChangeDetection(),
        provideRouter([{ path: '**', component: AppShellComponent }]),
        provideHttpClient(),
        provideHttpClientTesting(),
        {
          provide: BreakpointObserver,
          useValue: {
            observe: () => breakpoint$.asObservable(),
          },
        },
      ],
    }).compileComponents();

    store = TestBed.inject(PrototypeSessionStore);
    authStore = TestBed.inject(AuthStore);
    httpTesting = TestBed.inject(HttpTestingController);
    router = TestBed.inject(Router);
  });

  afterEach(() => {
    httpTesting.verify();
    sessionStorage.clear();
  });

  it('renders 8 navigation links for owner and hides restricted links for salesperson', async () => {
    const fixture = TestBed.createComponent(AppShellComponent);
    fixture.detectChanges();
    await fixture.whenStable();

    const element = fixture.nativeElement as HTMLElement;
    expect(element.querySelectorAll('.erp-nav__link').length).toBe(8);
    expect(element.querySelector('[data-testid="nav-accounts"]')).not.toBeNull();

    store.setRole('salesperson');
    fixture.detectChanges();
    await fixture.whenStable();

    expect(element.querySelectorAll('.erp-nav__link').length).toBe(3);
    expect(element.querySelector('[data-testid="nav-accounts"]')).toBeNull();
    expect(element.querySelector('[data-testid="nav-sales"]')).not.toBeNull();
    expect(element.querySelector('[data-testid="nav-stock"]')).not.toBeNull();
  });

  it('collapses sidebar into a toggleable drawer on compact viewports (768px-1023px)', async () => {
    breakpoint$.next({ matches: true, breakpoints: {} });

    const fixture = TestBed.createComponent(AppShellComponent);
    fixture.detectChanges();
    await fixture.whenStable();

    const element = fixture.nativeElement as HTMLElement;
    expect(element.querySelector('#shell-sidebar')).toBeNull();

    const toggleBtn = element.querySelector('[data-testid="menu-toggle-btn"]') as HTMLButtonElement;
    expect(toggleBtn).not.toBeNull();
    toggleBtn.click();
    fixture.detectChanges();
    await fixture.whenStable();

    expect(element.querySelector('#shell-sidebar')).not.toBeNull();

    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', cancelable: true }));
    fixture.detectChanges();
    await fixture.whenStable();

    expect(element.querySelector('#shell-sidebar')).toBeNull();
  });

  it('routes quick search TAG codes to billing and free text to stock list', async () => {
    const navigateSpy = spyOn(router, 'navigate').and.resolveTo(true);
    const fixture = TestBed.createComponent(AppShellComponent);
    fixture.detectChanges();
    await fixture.whenStable();

    const element = fixture.nativeElement as HTMLElement;
    const input = element.querySelector('[data-testid="topbar-search-input"]') as HTMLInputElement;
    const form = input.closest('form') as HTMLFormElement;

    input.value = 'tag-1002';
    input.dispatchEvent(new Event('input'));
    form.dispatchEvent(new Event('submit'));

    expect(navigateSpy).toHaveBeenCalledWith(['/sales/billing'], {
      queryParams: { scan: 'TAG-1002' },
    });

    input.value = 'necklace';
    input.dispatchEvent(new Event('input'));
    form.dispatchEvent(new Event('submit'));

    expect(navigateSpy).toHaveBeenCalledWith(['/stock/tags'], {
      queryParams: { q: 'necklace' },
    });
  });

  it('displays missing rates badge when ratesConfigured is false', async () => {
    const fixture = TestBed.createComponent(AppShellComponent);
    store.setRatesConfigured(false);
    fixture.detectChanges();
    await fixture.whenStable();

    const element = fixture.nativeElement as HTMLElement;
    expect(element.querySelector('[data-testid="topbar-rates-missing"]')).not.toBeNull();
  });

  it('displays authenticated user metadata and signs out from sidebar', async () => {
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
          two_factor_enabled: true,
          last_login_at: null,
          password_changed_at: null,
        },
        session: { idle_timeout_minutes: 120 },
      },
    });
    await restore;

    const navigateSpy = spyOn(router, 'navigate').and.resolveTo(true);
    const fixture = TestBed.createComponent(AppShellComponent);
    fixture.detectChanges();
    await fixture.whenStable();

    const element = fixture.nativeElement as HTMLElement;
    expect(element.querySelector('[data-testid="shell-user-email"]')?.textContent).toContain(
      'aarav@alankarjewels.in',
    );
    expect(element.querySelector('[data-testid="sidebar-security-link"]')).not.toBeNull();

    (element.querySelector('[data-testid="sidebar-logout-btn"]') as HTMLButtonElement).click();
    await Promise.resolve();

    httpTesting.expectOne('/sanctum/csrf-cookie').flush('', { status: 204, statusText: 'No Content' });
    httpTesting.expectOne('/api/v1/auth/logout').flush('', { status: 204, statusText: 'No Content' });

    await fixture.whenStable();
    expect(authStore.isAuthenticated()).toBeFalse();
    expect(navigateSpy).toHaveBeenCalledWith(['/login']);
  });
});
