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

test.describe('P1.01 UI kit and shell controls', () => {
  test('renders all shared/ui components across tabs, string decimals, confirm dialog, and 768px layout', async ({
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
    await page.setViewportSize({ width: 1280, height: 860 });
    await page.goto('/ui-kit');

    await expect(page.getByRole('heading', { name: 'UI Kit & Component Library' })).toBeVisible();

    // Autocomplete selection + Money/Weight string normalization
    const ac = page.getByTestId('uikit-autocomplete');
    await ac.click();
    await ac.fill('Priya');
    await ac.press('Enter');

    const money = page.getByTestId('uikit-money');
    await money.fill('12500.5');
    await money.blur();

    const weight = page.getByTestId('uikit-weight-g');
    await weight.fill('14.25');
    await weight.blur();

    await expect(page.getByTestId('uikit-form-payload')).toContainText('"partyId": "cust-priya"');
    await expect(page.getByTestId('uikit-form-payload')).toContainText('"makingAmount": "12500.50"');
    await expect(page.getByTestId('uikit-form-payload')).toContainText('"grossWeight": "14.250"');

    // Switch & Checkbox
    await page.getByTestId('uikit-switch').click();
    await expect(page.getByTestId('uikit-form-payload')).toContainText('"applyRoundOff": false');

    // Feedback tab + Confirm dialog + Toast
    await page.getByTestId('tab-feedback').click();
    await page.getByTestId('uikit-confirm-btn').click();
    await expect(page.getByTestId('confirm-dialog-message')).toBeVisible();
    await page.getByTestId('confirm-dialog-accept').click();
    await expect(page.getByTestId('uikit-confirm-result')).toContainText('Confirmed');

    // Data table tab + state transitions
    await page.getByTestId('tab-table').click();
    await expect(page.getByText('Temple Bridal Necklace')).toBeVisible();
    await page.getByTestId('uikit-table-state').selectOption('empty');
    await expect(page.locator('[data-state="empty"]')).toBeVisible();

    // 768px tablet check without horizontal overflow
    await page.setViewportSize({ width: 768, height: 1024 });
    const overflow = await page.evaluate(
      () => document.documentElement.scrollWidth > window.innerWidth,
    );
    expect(overflow).toBe(false);
    expect(consoleErrors).toEqual([]);
    expect(pageErrors).toEqual([]);
  });
});
