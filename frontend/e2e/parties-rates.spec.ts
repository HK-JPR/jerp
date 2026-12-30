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
    'masters.party.view',
    'masters.party.create',
    'masters.party.edit',
    'masters.rate.view',
    'masters.rate.create',
  ],
  max_discount_percent: '100.00',
  last_login_at: '2026-12-30T08:00:00Z',
  password_changed_at: '2026-12-30T08:00:00Z',
};

test.describe('P1.11 parties and rate board (mocked)', () => {
  test('redirects users without masters.party.view or masters.rate.view to /forbidden', async ({
    page,
  }) => {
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
    await page.goto('/settings/parties');
    await expect(page).toHaveURL(/\/forbidden$/);

    await page.goto('/settings/rates');
    await expect(page).toHaveURL(/\/forbidden$/);
  });

  test('displays masked PAN, reveals PAN via audited endpoint, and creates a party', async ({
    page,
  }) => {
    const parties = [
      {
        id: 1,
        code: 'PTY-0001',
        name: 'Meera Deshmukh',
        mobile: '+919820112233',
        email: 'meera@example.in',
        types: ['customer'],
        state_code: '27',
        state_name: 'Maharashtra',
        gstin: null,
        pan_masked: '******234F',
        has_pan: true,
        address: 'Bandra West, Mumbai',
        credit_limit_money: '250000.00',
        credit_limit_fine: null,
        is_active: true,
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
          data: {
            user: OWNER_USER,
            session: { idle_timeout_minutes: 120 },
            scope: { scopes: [], active_scope: null },
          },
        }),
      }),
    );
    await page.route('**/api/v1/masters/rates/today**', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: {
            date: '2026-12-30',
            timezone: 'Asia/Kolkata',
            location_id: null,
            has_any_today_rate: true,
            has_all_today_rates: true,
            rates: [],
          },
        }),
      }),
    );
    await page.route('**/api/v1/organization/states', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({ data: [{ code: '27', name: 'Maharashtra' }] }),
      }),
    );
    await page.route('**/api/v1/masters/parties?**', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: parties,
          meta: { current_page: 1, per_page: 100, total: parties.length, last_page: 1 },
        }),
      }),
    );
    await page.route('**/api/v1/masters/parties/1/reveal-pan', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: { party_id: 1, pan: 'ABCDE1234F', pan_masked: '******234F' },
        }),
      }),
    );
    await page.route('**/api/v1/masters/parties', (route) => {
      if (route.request().method() === 'POST') {
        const body = route.request().postDataJSON() as { name: string; types: string[] };
        const created = {
          id: 2,
          code: 'PTY-0002',
          name: body.name,
          mobile: null,
          email: null,
          types: body.types,
          state_code: '27',
          state_name: 'Maharashtra',
          gstin: null,
          pan_masked: null,
          has_pan: false,
          address: null,
          credit_limit_money: null,
          credit_limit_fine: null,
          is_active: true,
          version: 1,
          created_at: null,
          updated_at: null,
        };
        parties.push(created);
        return route.fulfill({
          status: 201,
          contentType: 'application/json',
          body: JSON.stringify({ data: created }),
        });
      }
      return route.continue();
    });

    await page.addInitScript(() => sessionStorage.setItem('erp_auth_active', '1'));
    await page.goto('/settings/parties');

    await expect(page.getByRole('gridcell', { name: 'Meera Deshmukh', exact: true })).toBeVisible();
    await expect(page.getByRole('gridcell', { name: '******234F', exact: true })).toBeVisible();

    await page.getByRole('gridcell', { name: 'Meera Deshmukh', exact: true }).click();
    await expect(page.getByTestId('party-pan-display')).toContainText('******234F');
    await page.getByTestId('party-reveal-pan-btn').click();
    await expect(page.getByTestId('party-pan-display')).toContainText('ABCDE1234F');
    await page.getByRole('button', { name: 'Cancel' }).click();

    await page.getByTestId('add-party-btn').click();
    await page.getByTestId('party-name-input').fill('Surya Bullion');
    await page.getByTestId('party-save-btn').click();

    await expect(page.getByRole('gridcell', { name: 'Surya Bullion', exact: true })).toBeVisible();
  });

  test('displays today rate board, publishes a new rate, and updates topbar chip and history', async ({
    page,
  }) => {
    let currentSale = '7040.00';
    const history = [
      {
        id: 1,
        metal_id: 1,
        metal_code: 'GOLD',
        metal_name: 'Gold',
        purity_id: 2,
        purity_name: '22K',
        purity_percent: '91.600',
        location_id: null,
        location_name: null,
        sale_rate: '7040.00',
        buy_rate: '6840.00',
        effective_at: '2026-12-30T04:30:00Z',
        user_id: 1,
        user_name: 'Aarav Shah',
        created_at: '2026-12-30T04:30:00Z',
      },
    ];

    await page.route('**/api/v1/auth/me', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: {
            user: OWNER_USER,
            session: { idle_timeout_minutes: 120 },
            scope: { scopes: [], active_scope: null },
          },
        }),
      }),
    );
    await page.route('**/api/v1/organization/locations?**', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({ data: [] }),
      }),
    );
    await page.route('**/api/v1/masters/rates/today**', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: {
            date: '2026-12-30',
            timezone: 'Asia/Kolkata',
            location_id: null,
            has_any_today_rate: true,
            has_all_today_rates: true,
            rates: [
              {
                metal_id: 1,
                metal_code: 'GOLD',
                metal_name: 'Gold',
                purity_id: 2,
                purity_name: '22K',
                purity_percent: '91.600',
                rate_id: history.length,
                location_id: null,
                location_name: null,
                sale_rate: currentSale,
                buy_rate: '6840.00',
                effective_at: '2026-12-30T04:30:00Z',
                source: 'company',
                is_today: true,
              },
            ],
          },
        }),
      }),
    );
    await page.route('**/api/v1/masters/rates?**', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: history,
          meta: { current_page: 1, per_page: 100, total: history.length, last_page: 1 },
        }),
      }),
    );
    await page.route('**/api/v1/masters/rates', (route) => {
      if (route.request().method() === 'POST') {
        const body = route.request().postDataJSON() as { sale_rate: string; buy_rate: string };
        currentSale = body.sale_rate;
        const created = {
          id: 2,
          metal_id: 1,
          metal_code: 'GOLD',
          metal_name: 'Gold',
          purity_id: 2,
          purity_name: '22K',
          purity_percent: '91.600',
          location_id: null,
          location_name: null,
          sale_rate: body.sale_rate,
          buy_rate: body.buy_rate,
          effective_at: '2026-12-30T06:00:00Z',
          user_id: 1,
          user_name: 'Aarav Shah',
          created_at: '2026-12-30T06:00:00Z',
        };
        history.unshift(created);
        return route.fulfill({
          status: 201,
          contentType: 'application/json',
          body: JSON.stringify({ data: created }),
        });
      }
      return route.continue();
    });

    await page.addInitScript(() => sessionStorage.setItem('erp_auth_active', '1'));
    await page.goto('/settings/rates');

    await expect(page.getByTestId('rate-card-2')).toContainText('₹7040.00');
    await expect(page.getByTestId('live-rate-22K')).toContainText('7040');

    await page.getByTestId('update-rate-2').click();
    await page.getByTestId('rate-sale-input').fill('7125.00');
    await page.getByTestId('rate-buy-input').fill('6925.00');
    await page.getByTestId('rate-save-btn').click();

    await expect(page.getByTestId('rate-card-2')).toContainText('₹7125.00');
    await expect(page.getByTestId('live-rate-22K')).toContainText('7125');
    await expect(page.getByRole('gridcell', { name: '₹7125.00', exact: true })).toBeVisible();
  });
});
