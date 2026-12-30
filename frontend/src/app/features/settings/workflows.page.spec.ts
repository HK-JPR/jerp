import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';

import { AuthStore } from '../../core/auth/auth.store';
import { WorkflowsPage } from './workflows.page';

describe('WorkflowsPage', () => {
  let httpTesting: HttpTestingController;
  let authStore: AuthStore;

  beforeEach(async () => {
    sessionStorage.clear();
    await TestBed.configureTestingModule({
      imports: [WorkflowsPage],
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

  it('shows no-permission state when user lacks core.setting.view', async () => {
    sessionStorage.setItem('erp_auth_active', '1');
    const restore = authStore.restoreSession(true);
    httpTesting.expectOne('/api/v1/auth/me').flush({
      data: {
        user: {
          id: 2,
          name: 'Sales',
          email: 'sales@alankarjewels.in',
          mobile: null,
          is_active: true,
          two_factor_enabled: false,
          roles: ['Sales'],
          permissions: ['sales.invoice.view'],
          max_discount_percent: '3.00',
          last_login_at: null,
          password_changed_at: null,
        },
        session: { idle_timeout_minutes: 120 },
        scope: { scopes: [], active_scope: null },
      },
    });
    await restore;

    const fixture = TestBed.createComponent(WorkflowsPage);
    fixture.detectChanges();
    expect(fixture.componentInstance.tableState()).toBe('no-permission');
  });

  it('loads workflow registry and definitions for authorized user', async () => {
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
          permissions: ['core.setting.view', 'core.setting.edit'],
          max_discount_percent: '100.00',
          last_login_at: null,
          password_changed_at: null,
        },
        session: { idle_timeout_minutes: 120 },
        scope: { scopes: [], active_scope: null },
      },
    });
    await restore;

    const fixture = TestBed.createComponent(WorkflowsPage);
    fixture.detectChanges();

    httpTesting.expectOne('/api/v1/workflows/registry').flush({
      data: {
        doc_types: [
          {
            key: 'sales_invoice',
            label: 'Sales Invoice',
            module: 'sales',
            approve_permission: 'sales.invoice.approve',
            required_post_effects: ['post_stock', 'post_accounts'],
            condition_fields: [{ key: 'discount_percent', label: 'Discount (%)', type: 'decimal', scale: 2 }],
          },
        ],
        effects: ['post_stock', 'post_accounts', 'notify'],
        operators: ['>', '>=', '=', '!=', '<', '<='],
        equality_operators: ['=', '!='],
        permissions: ['sales.invoice.create', 'sales.invoice.cancel'],
        roles: ['Owner', 'Store manager'],
      },
    });

    httpTesting
      .expectOne((r) => r.url === '/api/v1/workflows')
      .flush({
        data: [
          {
            id: 1,
            doc_type: 'sales_invoice',
            doc_type_label: 'Sales Invoice',
            version: 1,
            lock_version: 1,
            status: 'published',
            definition: {
              doc_type: 'sales_invoice',
              statuses: ['draft', 'pending_approval', 'posted', 'cancelled'],
              transitions: [
                {
                  from: 'draft',
                  to: 'posted',
                  action: 'post',
                  permission: 'sales.invoice.create',
                  effects: ['post_stock', 'post_accounts'],
                  notify: [],
                },
              ],
            },
            required_post_effects: ['post_stock', 'post_accounts'],
            published_at: '2026-12-30T08:00:00Z',
            published_by_name: 'Owner',
            created_at: '2026-12-30T08:00:00Z',
            updated_at: '2026-12-30T08:00:00Z',
          },
        ],
        meta: { current_page: 1, per_page: 100, total: 1, last_page: 1 },
      });

    expect(fixture.componentInstance.tableState()).toBe('ready');
    expect(fixture.componentInstance.rows().length).toBe(1);
    expect(fixture.componentInstance.isEffectRequired('post_stock')).toBeTrue();
  });
});
