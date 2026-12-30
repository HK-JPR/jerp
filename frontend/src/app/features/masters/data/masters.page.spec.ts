import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';

import { AuthStore } from '../../../core/auth/auth.store';
import { MastersPage } from '../masters.page';

describe('MastersPage', () => {
  let httpTesting: HttpTestingController;
  let authStore: AuthStore;

  beforeEach(async () => {
    sessionStorage.clear();
    await TestBed.configureTestingModule({
      imports: [MastersPage],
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

  it('shows no-permission state when user lacks any masters view permission', async () => {
    sessionStorage.setItem('erp_auth_active', '1');
    const restore = authStore.restoreSession(true);
    httpTesting.expectOne('/api/v1/auth/me').flush({
      data: {
        user: {
          id: 9,
          name: 'Restricted',
          email: 'r@alankarjewels.in',
          mobile: null,
          is_active: true,
          two_factor_enabled: false,
          roles: ['Custom'],
          permissions: [],
          max_discount_percent: null,
          last_login_at: null,
          password_changed_at: null,
        },
        session: { idle_timeout_minutes: 120 },
        scope: { scopes: [], active_scope: null },
      },
    });
    await restore;

    const fixture = TestBed.createComponent(MastersPage);
    fixture.detectChanges();
    expect(fixture.componentInstance.tableState()).toBe('no-permission');
    expect(fixture.componentInstance.visibleTabMetas().length).toBe(0);
  });

  it('loads metals and switches tabs lazily for authorized owner', async () => {
    sessionStorage.setItem('erp_auth_active', '1');
    const restore = authStore.restoreSession(true);
    httpTesting.expectOne('/api/v1/auth/me').flush({
      data: {
        user: {
          id: 1,
          name: 'Owner',
          email: 'aarav@alankarjewels.in',
          mobile: null,
          is_active: true,
          two_factor_enabled: false,
          roles: ['Owner'],
          permissions: [
            'masters.metal.view',
            'masters.metal.create',
            'masters.metal.edit',
            'masters.item.view',
            'masters.item.create',
            'masters.item.edit',
            'masters.tax.view',
            'masters.payment_mode.view',
          ],
          max_discount_percent: '100.00',
          last_login_at: null,
          password_changed_at: null,
        },
        session: { idle_timeout_minutes: 120 },
        scope: { scopes: [], active_scope: null },
      },
    });
    await restore;

    const fixture = TestBed.createComponent(MastersPage);
    fixture.detectChanges();

    const empty = { data: [], meta: { current_page: 1, per_page: 100, total: 0, last_page: 1 } };
    const metalReqs = httpTesting.match((r) => r.url === '/api/v1/masters/metals');
    expect(metalReqs.length).toBe(2);
    metalReqs.forEach((req) =>
      req.flush({
        data: [{ id: 1, code: 'GOLD', name: 'Gold', purities_count: 4, is_active: true, version: 1, updated_at: null }],
        meta: { current_page: 1, per_page: 100, total: 1, last_page: 1 },
      }),
    );
    httpTesting.expectOne((r) => r.url === '/api/v1/masters/tax-codes').flush(empty);
    httpTesting.expectOne((r) => r.url === '/api/v1/masters/categories').flush(empty);
    httpTesting.expectOne((r) => r.url === '/api/v1/masters/charge-charts').flush(empty);

    expect(fixture.componentInstance.tableState()).toBe('ready');
    expect(fixture.componentInstance.metals().length).toBe(1);

    fixture.componentInstance.onTabChange('stones');
    httpTesting.expectOne((r) => r.url === '/api/v1/masters/stones').flush({
      data: [{ id: 1, name: 'Diamond', type: 'diamond', unit: 'carat', rate: '4000.00', is_active: true, version: 1, updated_at: null }],
      meta: { current_page: 1, per_page: 100, total: 1, last_page: 1 },
    });
    expect(fixture.componentInstance.stones().length).toBe(1);
  });
});
