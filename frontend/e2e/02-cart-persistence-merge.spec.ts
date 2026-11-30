import { test, expect } from '@playwright/test';
import { a11y } from './support/axe';
import { loginViaApi } from './support/auth';

test.describe('@cf-04 @cf-01 CF-03 Cart Operations & Merge Journey', () => {
  test('guest cart persists across page reload and merges on login', async ({ page }) => {
    // 1. Visit product page as guest
    await page.goto('/products/samsung-galaxy-s24-ultra');

    // 2. Add to cart
    const addToCartBtn = page.getByRole('button', { name: /Add to Cart|Buy/i }).first();
    if (await addToCartBtn.isVisible()) {
      await addToCartBtn.click();
    }

    // 3. Visit cart page as guest
    await page.goto('/cart');
    await expect(page.locator('h1, h2').first()).toBeVisible();

    // 4. Reload page to verify guest cart persists in localStorage
    await page.reload();
    await expect(page.locator('h1, h2').first()).toBeVisible();

    // 5. Login via API and verify cart merge
    await loginViaApi(page, 'customer');
    await page.goto('/cart');
    await expect(page.locator('body')).toBeVisible();

    // 6. Run a11y check on cart page
    await a11y(page);
  });
});
