import { expect, test } from '@playwright/test';

const OWNER_USER = {
  id: 1,
  name: 'Aarav Shah',
  email: 'aarav@alankarjewels.in',
  mobile: '+919820144510',
  is_active: true,
  two_factor_enabled: false,
  roles: ['Owner'],
  permissions: [
    'core.setting.view',
    'core.setting.edit',
    'core.approval.view',
    'core.audit.view',
    'sales.invoice.approve',
    'cost.view',
    'margin.view',
  ],
  max_discount_percent: '100.00',
  last_login_at: '2026-12-30T08:00:00Z',
  password_changed_at: '2026-12-30T08:00:00Z',
};

const SALES_USER = {
  ...OWNER_USER,
  id: 2,
  name: 'Rohan Verma',
  email: 'rohan@alankarjewels.in',
  roles: ['Sales'],
  permissions: ['sales.invoice.view'],
};

const SAMPLE_WORKFLOW = {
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
        approval: {
          when: [{ field: 'discount_percent', op: '>', value: '5.00' }],
          role: 'Store manager',
        },
        effects: ['post_stock', 'post_accounts'],
        notify: ['customer_invoice'],
      },
      {
        from: 'posted',
        to: 'cancelled',
        action: 'cancel',
        permission: 'sales.invoice.cancel',
        effects: ['post_stock', 'post_accounts'],
        notify: [],
      },
    ],
  },
  required_post_effects: ['post_stock', 'post_accounts'],
  published_at: '2026-12-30T08:00:00Z',
  published_by_name: 'Aarav Shah',
  created_at: '2026-12-30T08:00:00Z',
  updated_at: '2026-12-30T08:00:00Z',
};

test.describe('P1.09 workflows & approvals (mocked)', () => {
  test('redirects users without core.setting.view or core.approval.view to /forbidden', async ({ page }) => {
    await page.route('**/api/v1/auth/me', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: { user: SALES_USER, session: { idle_timeout_minutes: 120 }, scope: { scopes: [], active_scope: null } },
        }),
      }),
    );
    await page.addInitScript(() => sessionStorage.setItem('erp_auth_active', '1'));

    await page.goto('/settings/workflows');
    await expect(page).toHaveURL(/\/forbidden$/);

    await page.goto('/settings/approvals');
    await expect(page).toHaveURL(/\/forbidden$/);
  });

  test('clones published workflow into draft v2 and approves a pending request', async ({ page }) => {
    const workflows = [SAMPLE_WORKFLOW];
    const approvals = [
      {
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
        requested_by: 2,
        requested_by_name: 'Rohan Verma',
        requested_at: '2026-12-30T08:00:00Z',
        decided_by: null,
        decided_by_name: null,
        decided_at: null,
        can_decide: true,
      },
    ];

    await page.route('**/api/v1/auth/me', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: { user: OWNER_USER, session: { idle_timeout_minutes: 120 }, scope: { scopes: [], active_scope: null } },
        }),
      }),
    );

    await page.route('**/api/v1/workflows/registry', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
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
            effects: ['reserve_stock', 'release_stock', 'post_stock', 'post_accounts', 'post_metal', 'print', 'notify'],
            operators: ['>', '>=', '=', '!=', '<', '<='],
            equality_operators: ['=', '!='],
            permissions: ['sales.invoice.create', 'sales.invoice.cancel'],
            roles: ['Owner', 'Store manager'],
          },
        }),
      }),
    );

    await page.route('**/api/v1/workflows?**', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: workflows,
          meta: { current_page: 1, per_page: 100, total: workflows.length, last_page: 1 },
        }),
      }),
    );

    await page.route('**/api/v1/workflows/1/clone', (route) => {
      const v2 = { ...SAMPLE_WORKFLOW, id: 2, version: 2, status: 'draft', published_at: null, published_by_name: null };
      workflows.push(v2);
      return route.fulfill({
        status: 201,
        contentType: 'application/json',
        body: JSON.stringify({ data: v2 }),
      });
    });

    await page.route('**/api/v1/approvals?**', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: approvals.filter((a) => a.status === 'pending'),
          meta: { current_page: 1, per_page: 50, total: approvals.filter((a) => a.status === 'pending').length, last_page: 1 },
        }),
      }),
    );

    await page.route('**/api/v1/approvals/11/approve', (route) => {
      approvals[0].status = 'approved';
      return route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({ data: approvals[0] }),
      });
    });

    await page.addInitScript(() => sessionStorage.setItem('erp_auth_active', '1'));

    await page.goto('/settings/workflows');
    const wfCell = page.getByRole('gridcell', { name: 'Sales Invoice' }).first();
    await expect(wfCell).toBeVisible();
    await wfCell.click();
    await expect(page.getByTestId('clone-workflow-btn')).toBeVisible();
    await page.getByTestId('clone-workflow-btn').click();
    await expect(page.getByTestId('publish-workflow-btn')).toBeVisible();

    await page.goto('/settings/approvals');
    const apprCell = page.getByRole('gridcell', { name: 'Rohan Verma' }).first();
    await expect(apprCell).toBeVisible();
    await apprCell.click();
    await expect(page.getByTestId('approve-approval-btn')).toBeVisible();
    await page.getByTestId('approve-approval-btn').click();
    await expect(page.getByText('No approval requests', { exact: true })).toBeVisible();
  });
});
