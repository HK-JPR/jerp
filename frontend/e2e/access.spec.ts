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
    'core.user.view',
    'core.user.create',
    'core.user.edit',
    'core.role.view',
    'core.role.create',
    'core.role.edit',
    'core.role.cancel',
    'discount.limit',
  ],
  max_discount_percent: '100.00',
  last_login_at: '2026-12-29T10:00:00Z',
  password_changed_at: '2026-12-29T10:00:00Z',
};

const SALES_USER = {
  ...OWNER_USER,
  id: 2,
  name: 'Rohan Verma',
  email: 'rohan@alankarjewels.in',
  roles: ['Sales'],
  permissions: ['sales.invoice.view'],
  max_discount_percent: null,
};

const REGISTRY = {
  actions: ['view', 'create', 'edit', 'cancel'],
  modules: [
    {
      key: 'sales',
      label: 'Retail Sales',
      entities: [
        { key: 'sales.invoice', label: 'Sales Invoices', actions: ['view', 'create', 'edit', 'cancel'] },
      ],
    },
  ],
  special: [
    {
      name: 'discount.limit',
      label: 'Discount Limit',
      description: 'Apply discounts up to the role maximum percent.',
    },
  ],
};

test.describe('P1.04 access control (mocked)', () => {
  test('redirects users without permission to /forbidden', async ({ page }) => {
    await page.route('**/api/v1/auth/me', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: { user: SALES_USER, session: { idle_timeout_minutes: 120 } },
        }),
      }),
    );
    await page.addInitScript(() => sessionStorage.setItem('erp_auth_active', '1'));

    await page.goto('/settings/access');
    await expect(page).toHaveURL(/\/forbidden$/);
    await expect(page.getByTestId('forbidden-page')).toBeVisible();
  });

  test('manages roles permission grid, locks Owner, and shows discount limit field', async ({ page }) => {
    const pageErrors: string[] = [];
    page.on('pageerror', (err) => pageErrors.push(err.message));

    const roles = [
      {
        id: 1,
        name: 'Owner',
        is_system: true,
        max_discount_percent: '100.00',
        permissions_count: 5,
        users_count: 1,
        permissions: ['sales.invoice.view', 'sales.invoice.create', 'sales.invoice.edit', 'sales.invoice.cancel', 'discount.limit'],
        version: 1,
        created_at: null,
        updated_at: null,
      },
    ];

    await page.route('**/api/v1/auth/me', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: { user: OWNER_USER, session: { idle_timeout_minutes: 120 } },
        }),
      }),
    );
    await page.route('**/api/v1/users*', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: [{ ...OWNER_USER, roles: [{ id: 1, name: 'Owner' }], version: 1, created_at: null, updated_at: null }],
          meta: { current_page: 1, per_page: 200, total: 1, last_page: 1 },
        }),
      }),
    );
    await page.route('**/api/v1/access/permissions', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({ data: REGISTRY }),
      }),
    );
    await page.route('**/api/v1/roles*', async (route) => {
      if (route.request().method() === 'POST') {
        const body = JSON.parse(route.request().postData() ?? '{}') as Record<string, unknown>;
        const created = {
          id: 2,
          name: String(body['name']),
          is_system: false,
          max_discount_percent: body['max_discount_percent'] ? String(body['max_discount_percent']) : null,
          permissions_count: Array.isArray(body['permissions']) ? body['permissions'].length : 0,
          users_count: 0,
          permissions: Array.isArray(body['permissions']) ? body['permissions'].map(String) : [],
          version: 1,
          created_at: null,
          updated_at: null,
        };
        roles.push(created);
        await route.fulfill({
          status: 201,
          contentType: 'application/json',
          body: JSON.stringify({ data: created }),
        });
        return;
      }
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: roles,
          meta: { current_page: 1, per_page: 200, total: roles.length, last_page: 1 },
        }),
      });
    });

    await page.addInitScript(() => sessionStorage.setItem('erp_auth_active', '1'));
    await page.goto('/settings/access');

    await page.getByTestId('tab-roles').click();
    await expect(page.getByTestId('delete-role-btn')).toBeDisabled();

    await page.getByTestId('add-role-btn').click();
    await page.getByTestId('role-name-input').fill('Counter Lead');
    await page.getByTestId('perm-special-discount.limit').click();
    await expect(page.getByTestId('role-discount-input')).toBeVisible();
    await page.getByTestId('role-discount-input').fill('5.50');
    await page.getByTestId('role-save-btn').click();

    await expect(page.getByTestId('role-item-Counter Lead')).toBeVisible();
    expect(pageErrors).toEqual([]);
  });
});
