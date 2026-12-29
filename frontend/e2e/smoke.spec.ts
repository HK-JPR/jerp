import { expect, test } from '@playwright/test';

test('loads the Jewellery ERP shell and renders healthy API + Sanctum status without console errors', async ({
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

  await page.goto('/');

  await expect(page).toHaveTitle('Jewellery ERP');
  await expect(page.getByRole('heading', { name: 'Jewellery ERP' })).toBeVisible();
  await expect(page.getByTestId('runtime-status')).toHaveText('Ready (Angular 19 zoneless)');
  await expect(page.getByTestId('api-status')).toHaveText('Healthy (ok)');
  await expect(page.getByTestId('db-status')).toHaveText('Connected (ok)');
  await expect(page.getByTestId('csrf-status')).toHaveText('Cookie ready');
  await expect(page.getByTestId('health-timestamp')).toHaveText('2026-12-26T10:00:00Z');

  const bodyBg = await page.evaluate(() => getComputedStyle(document.body).backgroundColor);
  expect(bodyBg).toBe('rgb(238, 240, 244)');

  expect(consoleErrors).toEqual([]);
  expect(pageErrors).toEqual([]);
});

test('displays unreachable error banner and recovers when backend responds on recheck', async ({ page }) => {
  const pageErrors: string[] = [];

  page.on('pageerror', (error) => {
    pageErrors.push(error.message);
  });

  let healthy = false;

  await page.route('**/sanctum/csrf-cookie', async (route) => {
    if (!healthy) {
      await route.fulfill({ status: 504, body: 'Gateway Timeout' });
      return;
    }

    await route.fulfill({
      status: 204,
      headers: {
        'set-cookie': 'XSRF-TOKEN=playwright-xsrf-token; Path=/; SameSite=Lax',
      },
    });
  });

  await page.route('**/api/v1/health', async (route) => {
    if (!healthy) {
      await route.fulfill({ status: 504, body: 'Gateway Timeout' });
      return;
    }

    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({
        status: 'ok',
        checks: { database: 'ok' },
        timestamp: '2026-12-26T10:05:00Z',
      }),
    });
  });

  await page.goto('/');

  await expect(page.getByTestId('api-status')).toHaveText('Unreachable');
  await expect(page.getByTestId('csrf-status')).toHaveText('Unavailable');
  await expect(page.getByTestId('api-error-banner')).toBeVisible();

  healthy = true;
  await page.getByTestId('recheck-health-btn').click();

  await expect(page.getByTestId('api-status')).toHaveText('Healthy (ok)');
  await expect(page.getByTestId('csrf-status')).toHaveText('Cookie ready');
  await expect(page.getByTestId('api-error-banner')).toBeHidden();
  expect(pageErrors).toEqual([]);
});
