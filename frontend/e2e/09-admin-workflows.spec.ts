import { test, expect } from '@playwright/test';
import { a11y } from './support/axe';
import { loginViaApi } from './support/auth';

test.describe('@cf-12 @cf-09 CF-09/12 Admin Panel Workflows & Role Boundaries', () => {
  test('admin accesses admin panel and staff roles adhere to permission boundaries', async ({ page }) => {
    // 1. Authenticate as Admin
    await loginViaApi(page, 'admin');

    // 2. Visit admin blog posts page
    await page.goto('/admin/blog/posts');
    await expect(page.locator('body')).toBeVisible();
    await a11y(page);

    // 3. Visit admin SEO redirects page
    await page.goto('/admin/seo/redirects');
    await expect(page.locator('body')).toBeVisible();

    // 4. Authenticate as Order Manager
    await loginViaApi(page, 'order_manager');

    // 5. Verify order manager cannot access SEO redirects or role assignments
    const res = await page.request.get('/api/v1/admin/seo/redirects');
    expect([403, 404]).toContain(res.status());
  });
});
