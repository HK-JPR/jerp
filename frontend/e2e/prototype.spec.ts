import { expect, test } from '@playwright/test';

async function stubHealthRoutes(page: import('@playwright/test').Page): Promise<void> {
  await page.route('**/sanctum/csrf-cookie', async (route) => {
    await route.fulfill({
      status: 204,
      headers: {
        'set-cookie': 'XSRF-TOKEN=playwright-xsrf-token; Path=/; SameSite=Lax',
      },
    });
  });

  await page.route('**/api/v1/health', async (route) => {
    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({
        status: 'ok',
        checks: { database: 'ok' },
        timestamp: '2026-12-26T10:00:00Z',
      }),
    });
  });
}

test.describe('P0.08 clickable prototype flows', () => {
  test('renders responsive shell at 768px and 1280px without horizontal overflow or console errors', async ({
    page,
  }) => {
    const consoleErrors: string[] = [];
    const pageErrors: string[] = [];

    page.on('console', (message) => {
      if (message.type() === 'error') {
        consoleErrors.push(message.text());
      }
    });
    page.on('pageerror', (error) => {
      pageErrors.push(error.message);
    });

    await stubHealthRoutes(page);

    await page.setViewportSize({ width: 1280, height: 800 });
    await page.goto('/');
    await expect(page.getByTestId('nav-sales')).toBeVisible();
    await expect(page.getByTestId('topbar-rates')).toContainText('10,800.00');

    const desktopOverflow = await page.evaluate(
      () => document.documentElement.scrollWidth > window.innerWidth,
    );
    expect(desktopOverflow).toBe(false);

    await page.setViewportSize({ width: 768, height: 1024 });
    await expect(page.getByTestId('menu-toggle-btn')).toBeVisible();
    await page.getByTestId('menu-toggle-btn').click();
    await expect(page.getByTestId('nav-stock')).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(page.getByTestId('nav-stock')).toBeHidden();

    const tabletOverflow = await page.evaluate(
      () => document.documentElement.scrollWidth > window.innerWidth,
    );
    expect(tabletOverflow).toBe(false);

    expect(consoleErrors).toEqual([]);
    expect(pageErrors).toEqual([]);
  });

  test('supports login validation, 2FA verification, and role-based menu + cost gating', async ({
    page,
  }) => {
    await stubHealthRoutes(page);

    await page.route('**/api/v1/auth/login', async (route) => {
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: {
            two_factor: true,
            user: null,
            session: null,
          },
        }),
      });
    });

    await page.route('**/api/v1/auth/two-factor-challenge', async (route) => {
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: {
            two_factor: false,
            user: {
              id: 2,
              name: 'Neha Verma',
              email: 'neha@alankarjewels.in',
              mobile: null,
              is_active: true,
              two_factor_enabled: true,
              last_login_at: '2026-12-27T10:00:00Z',
              password_changed_at: null,
            },
            session: { idle_timeout_minutes: 120 },
          },
        }),
      });
    });

    await page.goto('/login');

    await page.getByTestId('login-submit-btn').click();
    await expect(page.getByText('Enter your work email address.')).toBeVisible();

    await page.getByTestId('login-email').fill('neha@alankarjewels.in');
    await page.getByTestId('login-password').fill('Alankar@2026!');
    await page.getByTestId('login-submit-btn').click();

    await expect(page.getByTestId('login-totp-input')).toBeVisible();
    await page.getByTestId('login-totp-input').fill('123456');
    await page.getByTestId('login-totp-submit').click();

    await expect(page).toHaveURL(/\/$/);
    await expect(page.getByTestId('shell-user-email')).toHaveText('neha@alankarjewels.in');

    await page.getByTestId('role-switcher').selectOption('salesperson');
    await expect(page.getByTestId('nav-accounts')).toBeHidden();

    await page.getByTestId('nav-stock').click();
    await expect(page).toHaveURL(/\/stock\/tags$/);
    await expect(page.getByTestId('stock-cost-hidden-badge')).toBeVisible();
    await expect(page.getByText('Temple Bridal Necklace')).toBeVisible();

    // Switch state views on list page
    await page.getByTestId('stock-state-select').selectOption('loading');
    await expect(page.locator('[data-state="loading"]')).toBeVisible();
    await page.getByTestId('stock-state-select').selectOption('error');
    await expect(page.locator('[data-state="error"]')).toBeVisible();
    await page.getByTestId('stock-state-select').selectOption('empty');
    await expect(page.locator('[data-state="empty"]')).toBeVisible();
    await page.getByTestId('stock-state-select').selectOption('no-permission');
    await expect(page.locator('[data-state="no-permission"]')).toBeVisible();
  });

  test('drives retail counter billing with scan focus, Example A + Old Gold, shortcuts, and missing-rate block', async ({
    page,
  }) => {
    await stubHealthRoutes(page);
    await page.goto('/sales/billing');

    const scanInput = page.getByTestId('tag-scan-input');
    await expect(scanInput).toBeFocused();
    await expect(page.getByTestId('billing-invoice-total')).toContainText('143788.00');

    // F6 Old Gold exchange reduces payable to 100588.00
    await page.keyboard.press('F6');
    await expect(page.getByTestId('old-gold-apply-btn')).toBeVisible();
    await page.getByTestId('old-gold-apply-btn').click();
    await expect(page.getByTestId('billing-net-payable')).toContainText('100588.00');

    // F4 Customer modal switches to Karnataka IGST
    await page.keyboard.press('F4');
    await page.getByTestId('select-customer-cust-priya').click();
    await expect(page.getByTestId('billing-igst')).toContainText('4188.00');

    // F9 Save shows prototype toast
    await page.keyboard.press('F9');
    await expect(page.getByTestId('ui-toast').last()).toContainText('100588.00');

    // F2 clears bill and keeps scan box focused
    await page.keyboard.press('F2');
    await expect(page.getByTestId('billing-empty-state')).toBeVisible();
    await expect(scanInput).toBeFocused();

    // Missing rate blocks billing
    await page.getByTestId('billing-toggle-rate-btn').click();
    await expect(page.getByTestId('billing-rate-missing-alert')).toBeVisible();
    await expect(page.getByTestId('billing-save-btn')).toBeDisabled();
  });
});
