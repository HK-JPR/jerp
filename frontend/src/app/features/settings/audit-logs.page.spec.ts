import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';

import { AuthStore } from '../../core/auth/auth.store';
import { AuditLogsPage } from './audit-logs.page';
import { AuditLogItem } from './data/audit.model';

const SAMPLE_LOG: AuditLogItem = {
  id: 42,
  action: 'location.updated',
  entity: 'location',
  entity_id: '1',
  user: { id: 1, name: 'Aarav Shah', email: 'aarav@alankarjewels.in' },
  location: null,
  department: null,
  old: { city: 'Mumbai' },
  new: { city: 'Jaipur' },
  changed_fields: ['city'],
  ip: '127.0.0.1',
  user_agent: 'Jasmine',
  created_at: '2026-12-30T08:00:00Z',
};

describe('AuditLogsPage', () => {
  let httpTesting: HttpTestingController;
  let authStore: AuthStore;

  beforeEach(async () => {
    sessionStorage.clear();
    await TestBed.configureTestingModule({
      imports: [AuditLogsPage],
      providers: [
        provideExperimentalZonelessChangeDetection(),
        provideRouter([]),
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

  it('shows no-permission state when user lacks core.audit.view', async () => {
    sessionStorage.setItem('erp_auth_active', '1');
    const restore = authStore.restoreSession(true);
    httpTesting.expectOne('/api/v1/auth/me').flush({
      data: {
        user: {
          id: 2,
          name: 'Rohan',
          email: 'rohan@alankarjewels.in',
          mobile: null,
          is_active: true,
          two_factor_enabled: false,
          permissions: ['sales.invoice.view'],
          last_login_at: null,
          password_changed_at: null,
        },
        session: { idle_timeout_minutes: 120 },
      },
    });
    await restore;

    const fixture = TestBed.createComponent(AuditLogsPage);
    fixture.detectChanges();
    await fixture.whenStable();

    expect(fixture.componentInstance.state()).toBe('no-permission');
  });

  it('loads audit logs, opens Old/New diff dialog, and handles empty/error states', async () => {
    sessionStorage.setItem('erp_auth_active', '1');
    const restore = authStore.restoreSession(true);
    httpTesting.expectOne('/api/v1/auth/me').flush({
      data: {
        user: {
          id: 1,
          name: 'Aarav Shah',
          email: 'aarav@alankarjewels.in',
          mobile: null,
          is_active: true,
          two_factor_enabled: false,
          permissions: ['core.audit.view', 'core.audit.export'],
          last_login_at: null,
          password_changed_at: null,
        },
        session: { idle_timeout_minutes: 120 },
      },
    });
    await restore;

    const fixture = TestBed.createComponent(AuditLogsPage);
    fixture.detectChanges();

    httpTesting.expectOne((r) => r.url === '/api/v1/audit-logs').flush({
      data: [SAMPLE_LOG],
      meta: { current_page: 1, per_page: 100, total: 1, last_page: 1 },
    });
    await Promise.resolve();
    await fixture.whenStable();

    const component = fixture.componentInstance;
    expect(component.state()).toBe('ready');

    component.onRowSelected(SAMPLE_LOG);
    expect(component.detailOpen()).toBeTrue();
    expect(component.diffRows()).toEqual([
      { field: 'city', oldValue: 'Mumbai', newValue: 'Jaipur' },
    ]);

    const emptyLoad = component.loadLogs();
    httpTesting.expectOne((r) => r.url === '/api/v1/audit-logs').flush({
      data: [],
      meta: { current_page: 1, per_page: 100, total: 0, last_page: 1 },
    });
    await emptyLoad;
    expect(component.state()).toBe('empty');

    const errorLoad = component.loadLogs();
    httpTesting
      .expectOne((r) => r.url === '/api/v1/audit-logs')
      .flush({ message: 'Server error' }, { status: 500, statusText: 'Error' });
    await errorLoad;
    expect(component.state()).toBe('error');
  });
});
