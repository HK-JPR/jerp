import { expect, test } from '@playwright/test';

const MOCK_USER = {
  id: 1,
  name: 'Aarav Shah',
  email: 'aarav@alankarjewels.in',
  mobile: '+919820144510',
  is_active: true,
  two_factor_enabled: false,
  roles: ['Owner'],
  permissions: ['core.company.view', 'core.company.edit', 'core.location.view', 'core.location.create', 'core.location.edit', 'core.department.view', 'core.department.create', 'core.department.edit'],
  max_discount_percent: '100.00',
  last_login_at: '2026-12-29T10:00:00Z',
  password_changed_at: '2026-12-29T10:00:00Z',
};

const STATES = [
  { code: '08', name: 'Rajasthan' },
  { code: '27', name: 'Maharashtra' },
];

test.describe('P1.03 organization settings (mocked)', () => {
  test('edits company profile, creates location, and verifies protected General department', async ({
    page,
  }) => {
    const pageErrors: string[] = [];
    page.on('pageerror', (err) => pageErrors.push(err.message));

    let company = {
      id: 1,
      legal_name: 'Alankar Jewels Pvt. Ltd.',
      trade_name: 'Alankar Jewels',
      address: '142 Zaveri Bazaar',
      city: 'Mumbai',
      state_code: '27',
      state_name: 'Maharashtra',
      pincode: '400002',
      gstin: '27AAACA1234A1Z5',
      pan: 'AAACA1234A',
      phone: '+912240012345',
      email: 'accounts@alankarjewels.in',
      website: 'https://alankarjewels.in',
      financial_year_start_month: 4,
      timezone: 'Asia/Kolkata',
      currency_code: 'INR',
      version: 1,
      created_at: '2026-12-29T10:00:00Z',
      updated_at: '2026-12-29T10:00:00Z',
    };

    const locations = [
      {
        id: 1,
        code: 'MAIN',
        name: 'Main Showroom',
        address: '142 Zaveri Bazaar',
        city: 'Mumbai',
        state_code: '27',
        state_name: 'Maharashtra',
        pincode: '400002',
        gstin: '27AAACA1234A1Z5',
        phone: null,
        email: null,
        is_active: true,
        version: 1,
        created_at: '2026-12-29T10:00:00Z',
        updated_at: '2026-12-29T10:00:00Z',
      },
    ];

    const departments = [
      {
        id: 1,
        code: 'GEN',
        name: 'General',
        is_general: true,
        is_active: true,
        version: 1,
        created_at: '2026-12-29T10:00:00Z',
        updated_at: '2026-12-29T10:00:00Z',
      },
    ];

    await page.route('**/sanctum/csrf-cookie', (route) =>
      route.fulfill({
        status: 204,
        headers: { 'set-cookie': 'XSRF-TOKEN=e2e-token; Path=/; SameSite=Lax' },
      }),
    );

    await page.route('**/api/v1/auth/me', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: { user: MOCK_USER, session: { idle_timeout_minutes: 120 } },
        }),
      }),
    );

    await page.route('**/api/v1/organization/states', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({ data: STATES }),
      }),
    );

    await page.route('**/api/v1/company', async (route) => {
      if (route.request().method() === 'PUT') {
        const body = JSON.parse(route.request().postData() ?? '{}') as Record<string, unknown>;
        company = {
          ...company,
          legal_name: String(body['legal_name'] ?? company.legal_name),
          version: company.version + 1,
        };
      }
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({ data: company }),
      });
    });

    await page.route('**/api/v1/locations*', async (route) => {
      if (route.request().method() === 'POST') {
        const body = JSON.parse(route.request().postData() ?? '{}') as Record<string, unknown>;
        const created = {
          id: 2,
          code: String(body['code']),
          name: String(body['name']),
          address: null,
          city: body['city'] ? String(body['city']) : null,
          state_code: String(body['state_code']),
          state_name: body['state_code'] === '08' ? 'Rajasthan' : 'Maharashtra',
          pincode: null,
          gstin: null,
          phone: null,
          email: null,
          is_active: true,
          version: 1,
          created_at: '2026-12-29T10:00:00Z',
          updated_at: '2026-12-29T10:00:00Z',
        };
        locations.push(created);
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
          data: locations,
          meta: { current_page: 1, per_page: 200, total: locations.length, last_page: 1 },
        }),
      });
    });

    await page.route('**/api/v1/departments*', async (route) => {
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: departments,
          meta: { current_page: 1, per_page: 200, total: departments.length, last_page: 1 },
        }),
      });
    });

    await page.addInitScript(() => {
      sessionStorage.setItem('erp_auth_active', '1');
    });

    await page.goto('/settings/organization');

    await expect(page.getByTestId('company-legal-name')).toHaveValue('Alankar Jewels Pvt. Ltd.');
    await expect(page.getByTestId('company-version-badge')).toContainText('Version 1');

    await page.getByTestId('company-legal-name').fill('Alankar Heritage Jewels Pvt. Ltd.');
    await page.getByTestId('company-save-btn').click();
    await expect(page.getByTestId('company-version-badge')).toContainText('Version 2');

    // Switch to Locations tab and add Jaipur location
    await page.getByTestId('tab-locations').click();
    await expect(page.getByRole('gridcell', { name: 'Main Showroom', exact: true })).toBeVisible();

    await page.getByTestId('add-location-btn').click();
    await page.getByTestId('location-code-input').fill('rj01');
    await page.getByTestId('location-name-input').fill('Jaipur Vault');
    await page.getByTestId('location-state-select').selectOption('08');
    await page.getByTestId('location-city-input').fill('Jaipur');
    await page.getByTestId('location-save-btn').click();

    await expect(page.getByTestId('selected-location-bar')).toContainText('Jaipur Vault (RJ01)');

    // Switch to Departments tab, select GEN, verify deactivation button is disabled
    await page.getByTestId('tab-departments').click();
    await page.getByRole('gridcell', { name: 'General', exact: true }).click();
    await expect(page.getByTestId('selected-department-bar')).toContainText('General Default');
    await expect(page.getByTestId('toggle-department-status-btn')).toBeDisabled();

    expect(pageErrors).toEqual([]);
  });
});
