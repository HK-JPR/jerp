import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideExperimentalZonelessChangeDetection } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';

import { AuthStore } from '../../core/auth/auth.store';
import { ApprovalsPage } from './approvals.page';
import { ApprovalItem } from './data/workflow.model';

const SAMPLE_APPROVAL: ApprovalItem = {
  id: 11,
  document_id: 50,
  document: {
    id: 50,
    doc_type: 'sales_invoice',
    doc_type_label: 'Sales Invoice',
    number: null,
    fin_year: '2026-27',
    doc_date: '2026-12-30',
    status: 'pending_approval',
    total: '25000.00',
    location_id: 1,
    location_code: 'MUM',
    location_name: 'Mumbai Flagship',
    department_id: 1,
    department_code: 'GOLD',
    department_name: 'Gold',
  },
  workflow_version_id: 1,
  workflow_version: 1,
  transition_action: 'post',
  target_status: 'posted',
  rule: {
    role: 'Store manager',
    matched_conditions: [{ field: 'discount_percent', op: '>', value: '5.00', actual: '8.00' }],
    evaluated_values: { discount_percent: '8.00' },
  },
  required_role: 'Store manager',
  status: 'pending',
  decision: null,
  note: null,
  version: 1,
  requested_by: 3,
  requested_by_name: 'Rohan',
  requested_at: '2026-12-30T08:00:00Z',
  decided_by: null,
  decided_by_name: null,
  decided_at: null,
  can_decide: true,
};

describe('ApprovalsPage', () => {
  let httpTesting: HttpTestingController;
  let authStore: AuthStore;

  beforeEach(async () => {
    sessionStorage.clear();
    await TestBed.configureTestingModule({
      imports: [ApprovalsPage],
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

  it('shows no-permission state when user lacks core.approval.view', async () => {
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

    const fixture = TestBed.createComponent(ApprovalsPage);
    fixture.detectChanges();
    expect(fixture.componentInstance.tableState()).toBe('no-permission');
  });

  it('requires a note when rejecting and reloads list after approving', async () => {
    sessionStorage.setItem('erp_auth_active', '1');
    const restore = authStore.restoreSession(true);
    httpTesting.expectOne('/api/v1/auth/me').flush({
      data: {
        user: {
          id: 1,
          name: 'Manager',
          email: 'manager@alankarjewels.in',
          mobile: null,
          is_active: true,
          two_factor_enabled: false,
          roles: ['Store manager'],
          permissions: ['core.approval.view', 'sales.invoice.approve'],
          max_discount_percent: '10.00',
          last_login_at: null,
          password_changed_at: null,
        },
        session: { idle_timeout_minutes: 120 },
        scope: { scopes: [], active_scope: null },
      },
    });
    await restore;

    const fixture = TestBed.createComponent(ApprovalsPage);
    fixture.detectChanges();

    httpTesting
      .expectOne((r) => r.url === '/api/v1/approvals')
      .flush({
        data: [SAMPLE_APPROVAL],
        meta: { current_page: 1, per_page: 50, total: 1, last_page: 1 },
      });

    const comp = fixture.componentInstance;
    expect(comp.tableState()).toBe('ready');

    comp.selected.set(SAMPLE_APPROVAL);
    comp.rejectSelected();
    expect(comp.decisionError()).toContain('reason');

    comp.decisionForm.setValue({ note: 'Approved' });
    comp.approveSelected();
    httpTesting.expectOne('/api/v1/approvals/11/approve').flush({
      data: { ...SAMPLE_APPROVAL, status: 'approved', can_decide: false },
    });
    httpTesting
      .expectOne((r) => r.url === '/api/v1/approvals')
      .flush({
        data: [],
        meta: { current_page: 1, per_page: 50, total: 0, last_page: 1 },
      });

    expect(comp.tableState()).toBe('empty');
  });
});
