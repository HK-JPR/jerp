import { expect, Page, test } from '@playwright/test';

const MOCK_USER = {
  id: 1,
  name: 'Aarav Shah',
  email: 'aarav@alankarjewels.in',
  mobile: '+919820144510',
  is_active: true,
  two_factor_enabled: false,
  last_login_at: '2026-12-29T10:00:00Z',
  password_changed_at: '2026-12-29T10:00:00Z',
};

const MOCK_STATE_CODES = [
  { code: '08', name: 'Rajasthan' },
  { code: '27', name: 'Maharashtra' },
];

async function seedAuthenticatedSession(page: Page): Promise<void> {
  await page.addInitScript(() => {
    window.sessionStorage.setItem('erp_auth_active', '1');
  });
  await page.route('**/api/v1/auth/me', (route) =>
    route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ data: { user: MOCK_USER, session: { idle_timeout_minutes: 120 } } }),
    }),
  );
  await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }));
  await page.route('**/api/v1/reference/state-codes', (route) =>
    route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ data: MOCK_STATE_CODES }),
    }),
  );
}

test('manages company, locations, and protected general department', async ({ page }) => {
  await seedAuthenticatedSession(page);

  let companyVersion = 1;
  await page.route('**/api/v1/company', (route) => {
    if (route.request().method() === 'PUT') {
      const payload = route.request().postDataJSON() as Record<string, unknown>;
      companyVersion += 1;
      return route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: {
            id: 1,
            legal_name: payload['legal_name'],
            trade_name: payload['trade_name'],
            second_language_name: null,
            gstin: payload['gstin'],
            pan_masked: 'AABCA****F',
            has_pan: true,
            state_code: payload['state_code'],
            address: payload['address'],
            city: payload['city'],
            pincode: payload['pincode'],
            phone: payload['phone'],
            email: payload['email'],
            website: payload['website'],
            fin_year_start_month: payload['fin_year_start_month'],
            version: companyVersion,
            updated_at: '2026-12-29T10:05:00Z',
          },
        }),
      });
    }

    return route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({
        data: {
          id: 1,
          legal_name: 'Alankar Jewellers Pvt. Ltd.',
          trade_name: 'Alankar Jewels',
          second_language_name: null,
          gstin: '27AABCA1234F1Z5',
          pan_masked: 'AABCA****F',
          has_pan: true,
          state_code: '27',
          address: '14 Zaveri Bazaar',
          city: 'Mumbai',
          pincode: '400002',
          phone: '+912222401122',
          email: 'accounts@alankarjewels.in',
          website: 'https://alankarjewels.in',
          fin_year_start_month: 4,
          version: companyVersion,
          updated_at: '2026-12-29T10:00:00Z',
        },
      }),
    });
  });

  const locations = [
    {
      id: 1,
      code: 'MAIN',
      name: 'Main Showroom',
      address: '14 Zaveri Bazaar',
      city: 'Mumbai',
      pincode: '400002',
      state_code: '27',
      gstin: '27AABCA1234F1Z5',
      phone: '+912222401122',
      email: 'main@alankarjewels.in',
      is_active: true,
      version: 1,
      created_at: '2026-12-29T10:00:00Z',
      updated_at: '2026-12-29T10:00:00Z',
    },
  ];

  await page.route('**/api/v1/locations**', (route) => {
    if (route.request().method() === 'POST') {
      const body = route.request().postDataJSON() as Record<string, unknown>;
      const created = {
        id: 2,
        code: String(body['code']).toUpperCase(),
        name: String(body['name']),
        address: null,
        city: body['city'] ?? null,
        pincode: null,
        state_code: String(body['state_code']),
        gstin: body['gstin'] ?? null,
        phone: null,
        email: null,
        is_active: true,
        version: 1,
        created_at: '2026-12-29T10:10:00Z',
        updated_at: '2026-12-29T10:10:00Z',
      };
      locations.push(created);
      return route.fulfill({
        status: 201,
        contentType: 'application/json',
        body: JSON.stringify({ data: created }),
      });
    }

    return route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({
        data: locations,
        meta: { current_page: 1, per_page: 200, total: locations.length, last_page: 1 },
      }),
    });
  });

  await page.route('**/api/v1/departments**', (route) =>
    route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({
        data: [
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
        ],
        meta: { current_page: 1, per_page: 200, total: 1, last_page: 1 },
      }),
    }),
  );

  await page.goto('/settings/organization');

  await expect(page.getByTestId('company-pan-masked')).toHaveText('AABCA****F');
  await page.getByTestId('company-trade-name-input').fill('Alankar Heritage');
  await page.getByTestId('company-save-btn').click();
  await expect(page.getByTestId('company-version-badge')).toContainText('Version 2');

  await page.getByTestId('tab-locations').click();
  await expect(page.getByRole('gridcell', { name: 'Main Showroom', exact: true })).toBeVisible();
  await page.getByTestId('locations-add-btn').click();
  await page.getByTestId('location-code-input').fill('jaip');
  await page.getByTestId('location-name-input').fill('Jaipur Showroom');
  await page.getByTestId('location-state-select').selectOption('08');
  await page.getByTestId('location-save-btn').click();
  await expect(page.getByRole('gridcell', { name: 'Jaipur Showroom', exact: true })).toBeVisible();

  await page.getByTestId('tab-departments').click();
  await page.getByRole('gridcell', { name: 'General', exact: true }).click();
  await expect(page.getByTestId('department-general-alert')).toBeVisible();
  await expect(page.getByTestId('department-active-switch')).toBeDisabled();
});

test('shows no-permission state when API returns 403', async ({ page }) => {
  await seedAuthenticatedSession(page);

  await page.route('**/api/v1/company', (route) =>
    route.fulfill({
      status: 403,
      contentType: 'application/json',
      body: JSON.stringify({ message: 'Forbidden', code: 'FORBIDDEN', errors: {} }),
    }),
  );
  await page.route('**/api/v1/locations**', (route) =>
    route.fulfill({
      status: 403,
      contentType: 'application/json',
      body: JSON.stringify({ message: 'Forbidden', code: 'FORBIDDEN', errors: {} }),
    }),
  );
  await page.route('**/api/v1/departments**', (route) =>
    route.fulfill({
      status: 403,
      contentType: 'application/json',
      body: JSON.stringify({ message: 'Forbidden', code: 'FORBIDDEN', errors: {} }),
    }),
  );

  await page.goto('/settings/organization');
  await expect(page.getByTestId('company-no-permission')).toBeVisible();
});
