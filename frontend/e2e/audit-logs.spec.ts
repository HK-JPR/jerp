import { expect, test } from '@playwright/test';

const OWNER_USER = {
  id: 1,
  name: 'Aarav Shah',
  email: 'aarav@alankarjewels.in',
  mobile: '+919820144510',
  is_active: true,
  two_factor_enabled: false,
  roles: ['Owner'],
  permissions: ['core.audit.view', 'core.audit.export', 'cost.view', 'margin.view'],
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

test.describe('P1.07 audit log (mocked)', () => {
  test('redirects users without core.audit.view to /forbidden', async ({ page }) => {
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

    await page.goto('/settings/audit');
    await expect(page).toHaveURL(/\/forbidden$/);
    await expect(page.getByTestId('forbidden-page')).toBeVisible();
  });

  test('loads audit events, displays Old/New diff dialog, and exports CSV', async ({ page }) => {
    const pageErrors: string[] = [];
    page.on('pageerror', (err) => pageErrors.push(err.message));

    let exported = false;
    await page.route('**/api/v1/auth/me', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: { user: OWNER_USER, session: { idle_timeout_minutes: 120 }, scope: { scopes: [], active_scope: null } },
        }),
      }),
    );
    await page.route('**/api/v1/audit-logs/export*', (route) => {
      exported = true;
      return route.fulfill({
        status: 200,
        contentType: 'text/csv; charset=UTF-8',
        body: 'ID,Action\n42,location.updated\n',
      });
    });
    await page.route('**/api/v1/audit-logs?*', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: [
            {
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
              user_agent: 'Playwright',
              created_at: '2026-12-30T08:00:00Z',
            },
          ],
          meta: { current_page: 1, per_page: 100, total: 1, last_page: 1 },
        }),
      }),
    );

    await page.addInitScript(() => sessionStorage.setItem('erp_auth_active', '1'));
    await page.goto('/settings/audit');

    await expect(page.getByRole('gridcell', { name: 'location.updated' })).toBeVisible();
    await page.getByRole('gridcell', { name: 'location.updated' }).click();
    await expect(page.getByTestId('audit-detail-dialog')).toBeVisible();
    await expect(page.getByTestId('audit-diff-table')).toContainText('Mumbai');
    await expect(page.getByTestId('audit-diff-table')).toContainText('Jaipur');

    await page.keyboard.press('Escape');
    await expect(page.getByTestId('audit-detail-dialog')).toBeHidden();

    await page.getByTestId('audit-export-btn').click();
    await expect.poll(() => exported).toBe(true);
    expect(pageErrors).toEqual([]);
  });
});
