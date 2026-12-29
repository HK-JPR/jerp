import { expect, test } from '@playwright/test';

const isLiveBackend = process.env['E2E_LIVE_BACKEND'] === '1';

test.describe('live proxy and sanctum cookie integration', () => {
  test.skip(!isLiveBackend, 'Set E2E_LIVE_BACKEND=1 with Laravel running on 127.0.0.1:8000.');

  test('calls /sanctum/csrf-cookie and /api/v1/health through the Angular dev proxy', async ({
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

    const csrfResponsePromise = page.waitForResponse(
      (response) =>
        response.url().includes('/sanctum/csrf-cookie') && response.request().method() === 'GET',
    );
    const healthResponsePromise = page.waitForResponse(
      (response) =>
        response.url().includes('/api/v1/health') && response.request().method() === 'GET',
    );

    await page.goto('/');

    const [csrfResponse, healthResponse] = await Promise.all([
      csrfResponsePromise,
      healthResponsePromise,
    ]);

    expect(csrfResponse.status()).toBe(204);
    expect(healthResponse.status()).toBe(200);

    const healthBody = (await healthResponse.json()) as {
      status: string;
      checks: { database: string };
      timestamp: string;
    };
    expect(healthBody.status).toBe('ok');
    expect(healthBody.checks.database).toBe('ok');
    expect(healthBody.timestamp).toMatch(/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/);

    await expect(page.getByTestId('api-status')).toHaveText('Healthy (ok)');
    await expect(page.getByTestId('db-status')).toHaveText('Connected (ok)');
    await expect(page.getByTestId('csrf-status')).toHaveText('Cookie ready');
    await expect(page.getByTestId('health-timestamp')).toHaveText(healthBody.timestamp);

    const cookies = await page.context().cookies('http://127.0.0.1:4200');
    const xsrfCookie = cookies.find((cookie) => cookie.name === 'XSRF-TOKEN');
    const sessionCookie = cookies.find((cookie) => cookie.name === 'jewellery-erp-session');

    expect(xsrfCookie).toBeDefined();
    expect(xsrfCookie?.httpOnly).toBe(false);
    expect(xsrfCookie?.sameSite).toBe('Lax');

    expect(sessionCookie).toBeDefined();
    expect(sessionCookie?.httpOnly).toBe(true);
    expect(sessionCookie?.sameSite).toBe('Lax');

    expect(consoleErrors).toEqual([]);
    expect(pageErrors).toEqual([]);
  });
});
