import { expect, test } from '@playwright/test';

const OWNER_USER = {
  id: 1,
  name: 'Aarav Shah',
  email: 'aarav@alankarjewels.in',
  mobile: '+919820144510',
  is_active: true,
  two_factor_enabled: false,
  roles: ['Owner'],
  permissions: ['core.setting.view', 'core.setting.edit', 'core.audit.view', 'cost.view', 'margin.view'],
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

test.describe('P1.08 settings & number series (mocked)', () => {
  test('redirects users without core.setting.view to /forbidden', async ({ page }) => {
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

    await page.goto('/settings/configuration');
    await expect(page).toHaveURL(/\/forbidden$/);
    await expect(page.getByTestId('forbidden-page')).toBeVisible();
  });

  test('edits a dated setting and creates a number series with GST cap preview', async ({ page }) => {
    const pageErrors: string[] = [];
    page.on('pageerror', (err) => pageErrors.push(err.message));

    let gstRate = '3.00';
    let createdSeries = false;

    await page.route('**/api/v1/auth/me', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: { user: OWNER_USER, session: { idle_timeout_minutes: 120 }, scope: { scopes: [], active_scope: null } },
        }),
      }),
    );

    await page.route('**/api/v1/settings?*', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: {
            as_of: '2026-12-30',
            location_id: null,
            groups: [
              { key: 'compliance', label: 'Compliance & Tax', description: 'Dated GST rates and cash limits.' },
            ],
            settings: [
              {
                key: 'gst.jewellery_rate',
                group: 'compliance',
                label: 'GST Jewellery Rate (%)',
                description: 'GST percentage applied to jewellery sales.',
                type: 'decimal',
                default: '3.00',
                allow_location_override: false,
                options: null,
                scale: 2,
                min: '0.00',
                max: '100.00',
                unit: '%',
                effective_value: gstRate,
                source: gstRate === '3.00' ? 'default' : 'company',
                effective_from: gstRate === '3.00' ? null : '2027-01-01',
                effective_location_id: null,
                history: [],
              },
            ],
          },
          meta: {
            locations: [{ id: 1, code: 'MAIN', name: 'Main Showroom', is_active: true }],
            current_fin_year: '2026-27',
          },
        }),
      }),
    );

    await page.route('**/api/v1/settings', async (route) => {
      if (route.request().method() === 'PUT') {
        const body = route.request().postDataJSON() as { value: string };
        gstRate = body.value;
        await route.fulfill({
          status: 200,
          contentType: 'application/json',
          body: JSON.stringify({
            data: {
              id: 1,
              key: 'gst.jewellery_rate',
              location_id: null,
              value: gstRate,
              effective_from: '2027-01-01',
              updated_at: '2026-12-30T09:00:00Z',
            },
          }),
        });
        return;
      }
      await route.continue();
    });

    await page.route('**/api/v1/number-series?*', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: [
            {
              id: 1,
              doc_type: 'sales_invoice',
              doc_type_label: 'Sales Invoice',
              is_gst_document: true,
              location_id: 1,
              location_code: 'MAIN',
              location_name: 'Main Showroom',
              fin_year: '2026-27',
              prefix: 'SI/MAIN/',
              next_number: 1,
              padding: 5,
              preview: 'SI/MAIN/00001',
              max_length: 13,
              version: 1,
              created_at: null,
              updated_at: null,
            },
          ],
          meta: {
            current_page: 1,
            per_page: 200,
            total: 1,
            last_page: 1,
            doc_types: [
              { key: 'sales_invoice', label: 'Sales Invoice', default_prefix_stem: 'SI', is_gst_document: true },
            ],
            locations: [{ id: 1, code: 'MAIN', name: 'Main Showroom', is_active: true }],
            current_fin_year: '2026-27',
            gst_max_length: 16,
          },
        }),
      }),
    );

    await page.route('**/api/v1/number-series', async (route) => {
      if (route.request().method() === 'POST') {
        createdSeries = true;
        await route.fulfill({
          status: 201,
          contentType: 'application/json',
          body: JSON.stringify({ data: { id: 2 } }),
        });
        return;
      }
      await route.continue();
    });

    await page.addInitScript(() => sessionStorage.setItem('erp_auth_active', '1'));
    await page.goto('/settings/configuration');

    await expect(page.getByTestId('setting-val-gst.jewellery_rate')).toHaveText('3.00 %');
    await page.getByTestId('edit-setting-gst.jewellery_rate').click();
    await page.getByTestId('setting-edit-value').fill('3.50');
    await page.getByTestId('setting-save-btn').click();
    await expect(page.getByTestId('setting-val-gst.jewellery_rate')).toHaveText('3.50 %');

    await page.getByTestId('tab-series').click();
    await expect(page.getByRole('gridcell', { name: 'SI/MAIN/00001' })).toBeVisible();

    await page.getByTestId('add-series-btn').click();
    await expect(page.getByTestId('ns-preview-box')).toContainText('SI/MAIN/00001');
    await page.getByTestId('ns-prefix').fill('SI/MAIN/26/');
    await page.getByTestId('ns-padding').fill('5');
    await page.getByTestId('ns-save-btn').click();
    await expect.poll(() => createdSeries).toBe(true);

    expect(pageErrors).toEqual([]);
  });
});
