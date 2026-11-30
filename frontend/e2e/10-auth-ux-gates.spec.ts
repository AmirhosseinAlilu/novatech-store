import { test, expect } from '@playwright/test';
import { a11y } from './support/axe';
import { loginViaApi } from './support/auth';

test.describe('@cf-02 CF-01 Authorization UX & Security Gates', () => {
  test('guest is redirected to login, customer receives 403 forbidden on admin surfaces', async ({ page }) => {
    // 1. Guest visits /admin => Redirects to /login
    await page.goto('/admin');
    await expect(page).toHaveURL(/\/login/);

    // 2. Authenticate as regular customer
    await loginViaApi(page, 'customer');

    // 3. Customer visits /admin => Navigates to /403 Forbidden page
    await page.goto('/admin');
    await expect(page).toHaveURL(/\/403/);
    await expect(page.locator('h1, h2').first()).toBeVisible();

    // 4. Accessibility check on 403 Forbidden page
    await a11y(page);

    // 5. Customer token hitting admin API directly receives 403 Forbidden
    const apiRes = await page.request.get('/api/v1/admin/me');
    expect(apiRes.status()).toBe(403);
  });
});
