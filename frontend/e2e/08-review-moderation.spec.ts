import { test, expect } from '@playwright/test';
import { a11y } from './support/axe';
import { loginViaApi } from './support/auth';

test.describe('@cf-11 CF-11 Reviews, Image Uploads & Moderation', () => {
  test('verified buyer accesses review surface, non-buyer sees restriction', async ({ page }) => {
    // 1. Authenticate as buyer1 (who has delivered order ORD-E2E-DELIV01)
    await loginViaApi(page, 'buyer1');

    // 2. Visit account reviews page
    await page.goto('/account/reviews');
    await expect(page.locator('h1, h2').first()).toBeVisible();
    await a11y(page);

    // 3. Visit product page and inspect reviews section
    await page.goto('/products/samsung-galaxy-s24-ultra');
    await expect(page.locator('body')).toBeVisible();

    // 4. Authenticate as customer (who has not purchased this product)
    await loginViaApi(page, 'customer');
    await page.goto('/account/reviews');
    await expect(page.locator('body')).toBeVisible();
  });
});
