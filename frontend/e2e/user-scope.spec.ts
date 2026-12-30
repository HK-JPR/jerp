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
  ],
  max_discount_percent: '100.00',
  last_login_at: '2026-12-30T07:00:00Z',
  password_changed_at: '2026-12-30T07:00:00Z',
};

const SCOPE_OPTIONS = [
  {
    location_id: 1,
    location_code: 'MAIN',
    location_name: 'Main Showroom',
    state_code: '27',
    department_id: 1,
    department_code: 'GEN',
    department_name: 'General',
    is_general: true,
    label: 'Main Showroom · General',
  },
  {
    location_id: 1,
    location_code: 'MAIN',
    location_name: 'Main Showroom',
    state_code: '27',
    department_id: 2,
    department_code: 'RET',
    department_name: 'Retail',
    is_general: false,
    label: 'Main Showroom · Retail',
  },
];

test.describe('P1.05 user scope matrix and switcher (mocked)', () => {
  test('switches active scope in top bar and saves user scope matrix from /settings/access', async ({ page }) => {
    const pageErrors: string[] = [];
    page.on('pageerror', (err) => pageErrors.push(err.message));

    let activeScope: (typeof SCOPE_OPTIONS)[number] | null = null;
    let savedPairs: { location_id: number; department_id: number }[] = [
      { location_id: 1, department_id: 1 },
    ];

    await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }));
    await page.route('**/api/v1/auth/me', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: {
            user: OWNER_USER,
            session: { idle_timeout_minutes: 120 },
            scope: { scopes: SCOPE_OPTIONS, active_scope: activeScope },
          },
        }),
      }),
    );
    await page.route('**/api/v1/auth/scopes', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: { scopes: SCOPE_OPTIONS, active_scope: activeScope },
        }),
      }),
    );
    await page.route('**/api/v1/auth/scope', async (route) => {
      const body = route.request().postDataJSON() as {
        location_id: number | null;
        department_id: number | null;
      };
      activeScope =
        SCOPE_OPTIONS.find(
          (opt) => opt.location_id === body.location_id && opt.department_id === body.department_id,
        ) ?? null;
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: { scopes: SCOPE_OPTIONS, active_scope: activeScope },
        }),
      });
    });

    await page.route('**/api/v1/access/permissions', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({ data: { actions: ['view'], modules: [], special: [] } }),
      }),
    );
    await page.route('**/api/v1/roles*', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({ data: [], meta: { current_page: 1, per_page: 200, total: 0, last_page: 1 } }),
      }),
    );
    await page.route('**/api/v1/users/1/scopes', async (route) => {
      if (route.request().method() === 'PUT') {
        const body = route.request().postDataJSON() as {
          version: number;
          scopes: { location_id: number; department_id: number }[];
        };
        savedPairs = body.scopes;
      }
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: {
            user_id: 1,
            version: route.request().method() === 'PUT' ? 2 : 1,
            locations: [
              { id: 1, code: 'MAIN', name: 'Main Showroom', city: 'Mumbai', state_code: '27', is_active: true },
              { id: 2, code: 'WH01', name: 'Wholesale Vault', city: 'Jaipur', state_code: '08', is_active: true },
            ],
            departments: [
              { id: 1, code: 'GEN', name: 'General', is_general: true, is_active: true },
              { id: 2, code: 'RET', name: 'Retail', is_general: false, is_active: true },
            ],
            scopes: savedPairs.map((pair) => ({ ...pair, is_active: true })),
          },
        }),
      });
    });
    await page.route('**/api/v1/users?*', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: [{ ...OWNER_USER, roles: [{ id: 1, name: 'Owner' }], version: 1, created_at: null, updated_at: null }],
          meta: { current_page: 1, per_page: 200, total: 1, last_page: 1 },
        }),
      }),
    );

    await page.addInitScript(() => sessionStorage.setItem('erp_auth_active', '1'));
    await page.goto('/settings/access');

    // Switch top-bar active scope.
    const switcher = page.getByTestId('scope-switcher');
    await expect(switcher).toBeVisible();
    await switcher.selectOption('1:2');
    await expect(switcher).toHaveValue('1:2');

    // Select user row in AG Grid and open scope matrix dialog.
    await page.getByRole('gridcell', { name: 'Aarav Shah' }).click();
    await page.getByTestId('manage-scope-btn').click();
    await expect(page.getByTestId('scope-matrix-table')).toBeVisible();

    await page.getByTestId('scope-cell-WH01-RET').check();
    await page.getByTestId('scope-save-btn').click();
    await expect(page.getByTestId('scope-matrix-table')).toBeHidden();

    expect(savedPairs).toContainEqual({ location_id: 2, department_id: 2 });
    expect(pageErrors).toEqual([]);
  });
});
