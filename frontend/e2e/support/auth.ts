import { Page } from '@playwright/test';
import seedData from '../fixtures/seed-data.json' with { type: 'json' };

export type SeedUserKey = keyof typeof seedData.users;

/**
 * Fast API login helper via Sanctum CSRF and session cookie.
 */
export async function loginViaApi(page: Page, userKey: SeedUserKey = 'customer'): Promise<void> {
  const user = seedData.users[userKey];
  if (!user) {
    throw new Error(`Unknown seed user key: ${String(userKey)}`);
  }

  // 1. Visit base URL so cookies attach to the origin
  await page.goto('/login');
  const origin = new URL(page.url()).origin;

  // 2. Fetch CSRF cookie
  await page.request.get('/sanctum/csrf-cookie', {
    headers: {
      Origin: origin,
      Referer: `${origin}/login`,
    },
  });

  const cookies = await page.context().cookies();
  const xsrfCookie = cookies.find((c) => c.name === 'XSRF-TOKEN');
  const xsrfToken = xsrfCookie ? decodeURIComponent(xsrfCookie.value) : '';

  // 3. Post login credentials
  const res = await page.request.post('/api/v1/auth/login', {
    data: {
      email: user.email,
      password: user.password,
    },
    headers: {
      Accept: 'application/json',
      Origin: origin,
      Referer: `${origin}/login`,
      ...(xsrfToken ? { 'X-XSRF-TOKEN': xsrfToken } : {}),
    },
  });

  if (!res.ok()) {
    throw new Error(`Failed to login via API for ${user.email}: ${res.status()} ${await res.text()}`);
  }

  // 4. Reload page to let frontend pick up authenticated user state
  await page.reload();
}
