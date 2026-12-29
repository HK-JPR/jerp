import { expect, test } from '@playwright/test';

const isLiveBackend = process.env['E2E_LIVE_BACKEND'] === '1';

const MOCK_USER = {
  id: 1,
  name: 'Aarav Mehta',
  email: 'aarav@alankarjewels.in',
  mobile: null,
  is_active: true,
  two_factor_enabled: false,
  last_login_at: '2026-12-27T10:00:00Z',
  password_changed_at: null,
};

async function stubBaseRoutes(page: import('@playwright/test').Page): Promise<void> {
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
        timestamp: '2026-12-27T10:00:00Z',
      }),
    });
  });
}

test.describe('P1.02 authentication workflows (mocked)', () => {
  test('redirects guest from /account/security to /login and enables 2FA after sign-in', async ({
    page,
  }) => {
    const pageErrors: string[] = [];
    page.on('pageerror', (err) => pageErrors.push(err.message));

    await stubBaseRoutes(page);

    await page.route('**/api/v1/auth/login', async (route) => {
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: {
            two_factor: false,
            user: MOCK_USER,
            session: { idle_timeout_minutes: 120 },
          },
        }),
      });
    });

    await page.route('**/api/v1/auth/two-factor/enable', async (route) => {
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: {
            secret: 'JBSWY3DPEHPK3PXP',
            otpauth_url:
              'otpauth://totp/JewelleryERP:aarav@alankarjewels.in?secret=JBSWY3DPEHPK3PXP',
            recovery_codes: ['AAAA-1111', 'BBBB-2222', 'CCCC-3333', 'DDDD-4444'],
          },
        }),
      });
    });

    await page.route('**/api/v1/auth/two-factor/confirm', async (route) => {
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: {
            user: { ...MOCK_USER, two_factor_enabled: true },
          },
        }),
      });
    });

    await page.goto('/account/security');
    await expect(page).toHaveURL(/\/login\?redirect=%2Faccount%2Fsecurity/);

    await page.getByTestId('login-email').fill('aarav@alankarjewels.in');
    await page.getByTestId('login-password').fill('Alankar@2026!');
    await page.getByTestId('login-submit-btn').click();

    await expect(page).toHaveURL(/\/account\/security$/);
    await expect(page.getByTestId('security-user-email')).toHaveText('aarav@alankarjewels.in');

    await page.getByTestId('security-enable-2fa-btn').click();
    await page.getByTestId('security-setup-password').fill('Alankar@2026!');
    await page.getByTestId('security-generate-secret-btn').click();

    await expect(page.getByTestId('security-2fa-secret')).toHaveText('JBSWY3DPEHPK3PXP');
    await expect(page.getByTestId('security-recovery-codes')).toContainText('AAAA-1111');

    await page.getByTestId('security-confirm-2fa-input').fill('123456');
    await page.getByTestId('security-confirm-2fa-btn').click();

    await expect(page.getByTestId('security-2fa-enabled-alert')).toBeVisible();
    expect(pageErrors).toEqual([]);
  });

  test('redirects to /login?reason=timeout when API returns 401 SESSION_TIMEOUT', async ({
    page,
  }) => {
    const pageErrors: string[] = [];
    page.on('pageerror', (err) => pageErrors.push(err.message));

    await stubBaseRoutes(page);

    await page.route('**/api/v1/auth/login', async (route) => {
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          data: {
            two_factor: false,
            user: MOCK_USER,
            session: { idle_timeout_minutes: 120 },
          },
        }),
      });
    });

    await page.route('**/api/v1/auth/password', async (route) => {
      await route.fulfill({
        status: 401,
        contentType: 'application/json',
        body: JSON.stringify({
          message: 'Session timed out due to inactivity.',
          code: 'SESSION_TIMEOUT',
          errors: {},
        }),
      });
    });

    await page.goto('/login');
    await page.getByTestId('login-email').fill('aarav@alankarjewels.in');
    await page.getByTestId('login-password').fill('Alankar@2026!');
    await page.getByTestId('login-submit-btn').click();
    await expect(page).toHaveURL(/\/$/);

    await page.getByTestId('sidebar-security-link').click();
    await expect(page).toHaveURL(/\/account\/security$/);

    await page.getByTestId('security-current-password').fill('Alankar@2026!');
    await page.getByTestId('security-new-password').fill('NewStrong@2027!');
    await page.getByTestId('security-confirm-password').fill('NewStrong@2027!');
    await page.getByTestId('security-update-password-btn').click();

    await expect(page).toHaveURL(/\/login\?reason=timeout/);
    await expect(page.getByTestId('login-timeout-alert')).toBeVisible();
    expect(pageErrors).toEqual([]);
  });
});

test.describe('live backend authentication lifecycle', () => {
  test.skip(!isLiveBackend, 'Set E2E_LIVE_BACKEND=1 with Laravel running on 127.0.0.1:8000.');

  test('signs in seeded user via Sanctum SPA session, persists across reload, and logs out', async ({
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

    await page.goto('/login');
    await page.getByTestId('login-email').fill('aarav@alankarjewels.in');
    await page.getByTestId('login-password').fill('Alankar@2026!');

    const loginResponsePromise = page.waitForResponse(
      (res) => res.url().includes('/api/v1/auth/login') && res.request().method() === 'POST',
    );
    await page.getByTestId('login-submit-btn').click();

    const loginResponse = await loginResponsePromise;
    expect(loginResponse.status()).toBe(200);

    await expect(page).toHaveURL(/\/$/);
    await expect(page.getByTestId('shell-user-email')).toHaveText('aarav@alankarjewels.in');

    await page.getByTestId('sidebar-security-link').click();
    await expect(page).toHaveURL(/\/account\/security$/);
    await expect(page.getByTestId('security-user-email')).toHaveText('aarav@alankarjewels.in');

    // Full page reload restores session cleanly via /api/v1/auth/me
    const meResponsePromise = page.waitForResponse(
      (res) => res.url().includes('/api/v1/auth/me') && res.request().method() === 'GET',
    );
    await page.reload();
    const meResponse = await meResponsePromise;
    expect(meResponse.status()).toBe(200);
    await expect(page.getByTestId('security-user-email')).toHaveText('aarav@alankarjewels.in');

    // Sign out revokes session and protects /account/security again
    const logoutResponsePromise = page.waitForResponse(
      (res) => res.url().includes('/api/v1/auth/logout') && res.request().method() === 'POST',
    );
    await page.getByTestId('sidebar-logout-btn').click();
    const logoutResponse = await logoutResponsePromise;
    expect(logoutResponse.status()).toBe(204);

    await expect(page).toHaveURL(/\/login$/);
    await page.goto('/account/security');
    await expect(page).toHaveURL(/\/login\?redirect=%2Faccount%2Fsecurity/);

    expect(consoleErrors).toEqual([]);
    expect(pageErrors).toEqual([]);
  });
});
