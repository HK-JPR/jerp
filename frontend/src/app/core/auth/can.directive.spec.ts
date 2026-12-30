import { ChangeDetectionStrategy, Component, provideExperimentalZonelessChangeDetection } from '@angular/core';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';

import { AuthStore } from './auth.store';
import { CanDirective } from './can.directive';

@Component({
  selector: 'app-can-test-host',
  standalone: true,
  imports: [CanDirective],
  template: `
    <div *appCan="'cost.view'" data-testid="cost-secret">Secret Cost</div>
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
class TestHostComponent {}

describe('CanDirective', () => {
  let httpTesting: HttpTestingController;
  let authStore: AuthStore;

  beforeEach(async () => {
    sessionStorage.clear();
    await TestBed.configureTestingModule({
      imports: [TestHostComponent],
      providers: [
        provideExperimentalZonelessChangeDetection(),
        provideHttpClient(),
        provideHttpClientTesting(),
      ],
    }).compileComponents();

    httpTesting = TestBed.inject(HttpTestingController);
    authStore = TestBed.inject(AuthStore);
  });

  afterEach(() => {
    httpTesting.verify();
    sessionStorage.clear();
  });

  it('fails closed when unauthenticated and toggles reactively with AuthStore permissions', async () => {
    const fixture = TestBed.createComponent(TestHostComponent);
    fixture.detectChanges();
    await fixture.whenStable();

    const element = fixture.nativeElement as HTMLElement;
    expect(element.querySelector('[data-testid="cost-secret"]')).toBeNull();

    sessionStorage.setItem('erp_auth_active', '1');
    const restore = authStore.restoreSession(true);
    httpTesting.expectOne('/api/v1/auth/me').flush({
      data: {
        user: {
          id: 1,
          name: 'Owner',
          email: 'owner@alankarjewels.in',
          mobile: null,
          is_active: true,
          two_factor_enabled: false,
          roles: ['Owner'],
          permissions: ['cost.view'],
          max_discount_percent: '100.00',
          last_login_at: null,
          password_changed_at: null,
        },
        session: { idle_timeout_minutes: 120 },
      },
    });
    await restore;
    fixture.detectChanges();
    await fixture.whenStable();

    expect(element.querySelector('[data-testid="cost-secret"]')).not.toBeNull();

    authStore.clearSession(null);
    fixture.detectChanges();
    await fixture.whenStable();

    expect(element.querySelector('[data-testid="cost-secret"]')).toBeNull();
  });
});
