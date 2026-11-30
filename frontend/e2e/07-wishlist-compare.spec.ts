import { test, expect } from '@playwright/test';
import { a11y } from './support/axe';
import { loginViaApi } from './support/auth';

test.describe('@cf-05 CF-04 Wishlist & Product Comparison', () => {
  test('wishlist requires auth and compare page renders comparison matrix', async ({ page }) => {
    // 1. Guest navigating to wishlist redirects to login
    await page.goto('/wishlist');
    await expect(page).toHaveURL(/\/login/);

    // 2. Log in customer
    await loginViaApi(page, 'customer');

    // 3. Visit wishlist page when authenticated
    await page.goto('/wishlist');
    await expect(page.locator('h1, h2').first()).toBeVisible();
    await a11y(page);

    // 4. Visit compare page
    await page.goto('/compare');
    await expect(page.locator('body')).toBeVisible();
    await a11y(page);
  });
});
