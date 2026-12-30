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
    'masters.metal.view',
    'masters.metal.create',
    'masters.metal.edit',
    'masters.item.view',
    'masters.item.create',
    'masters.item.edit',
    'masters.tax.view',
    'masters.tax.create',
    'masters.tax.edit',
    'masters.payment_mode.view',
    'masters.payment_mode.create',
    'masters.payment_mode.edit',
  ],
  max_discount_percent: '100.00',
  last_login_at: '2026-12-30T08:00:00Z',
  password_changed_at: '2026-12-30T08:00:00Z',
};

const EMPTY_META = { current_page: 1, per_page: 100, total: 0, last_page: 1 };

test.describe('P1.10 masters (mocked)', () => {
  test('redirects users without any masters view permission to /forbidden', async ({ page }) => {
    await page.route('**/api/v1/auth/me', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: {
            user: { ...OWNER_USER, roles: ['Guest'], permissions: [] },
            session: { idle_timeout_minutes: 120 },
            scope: { scopes: [], active_scope: null },
          },
        }),
      }),
    );
    await page.addInitScript(() => sessionStorage.setItem('erp_auth_active', '1'));
    await page.goto('/settings/masters');
    await expect(page).toHaveURL(/\/forbidden$/);
  });

  test('browses tabs and creates a slabbed charge chart', async ({ page }) => {
    const charts = [
      {
        id: 1,
        name: 'Standard Gold Per-Gram',
        party_id: null,
        rules: { making_type: 'per_gram', making_value: '800.00', wastage_percent: '0.000', slabs: [] },
        is_active: true,
        version: 1,
        updated_at: null,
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

    await page.route('**/api/v1/masters/metals?**', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: [{ id: 1, code: 'GOLD', name: 'Gold', purities_count: 4, is_active: true, version: 1, updated_at: null }],
          meta: { current_page: 1, per_page: 100, total: 1, last_page: 1 },
        }),
      }),
    );
    await page.route('**/api/v1/masters/tax-codes?**', (route) =>
      route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [], meta: EMPTY_META }) }),
    );
    await page.route('**/api/v1/masters/categories?**', (route) =>
      route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [], meta: EMPTY_META }) }),
    );
    await page.route('**/api/v1/masters/charge-charts?**', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({ data: charts, meta: { current_page: 1, per_page: 100, total: charts.length, last_page: 1 } }),
      }),
    );
    await page.route('**/api/v1/masters/charge-charts', (route) => {
      if (route.request().method() === 'POST') {
        const body = route.request().postDataJSON() as { name: string; rules: typeof charts[0]['rules'] };
        const created = { id: 2, name: body.name, party_id: null, rules: body.rules, is_active: true, version: 1, updated_at: null };
        charts.push(created);
        return route.fulfill({ status: 201, contentType: 'application/json', body: JSON.stringify({ data: created }) });
      }
      return route.continue();
    });

    await page.addInitScript(() => sessionStorage.setItem('erp_auth_active', '1'));
    await page.goto('/settings/masters');
    await expect(page.getByRole('gridcell', { name: 'Gold', exact: true })).toBeVisible();

    await page.getByTestId('tab-charge-charts').click();
    await expect(page.getByRole('gridcell', { name: 'Standard Gold Per-Gram' })).toBeVisible();

    await page.getByTestId('add-master-btn').click();
    await page.locator('#f-name').fill('Bridal Slab Chart');
    await page.getByRole('button', { name: 'Add Slab' }).click();
    await page.getByTestId('save-master-btn').click();

    await expect(page.getByRole('gridcell', { name: 'Bridal Slab Chart' })).toBeVisible();
  });
});
