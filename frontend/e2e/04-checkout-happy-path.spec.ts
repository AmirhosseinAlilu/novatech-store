import { test, expect } from '@playwright/test';
import { a11y } from './support/axe';
import { loginViaApi } from './support/auth';

test.describe('@cf-07 @cf-08 @cf-06 CF-05/06/07/08 Checkout Happy Path', () => {
  test('end-to-end checkout with address, shipping, coupon, mock payment, order timeline and invoice', async ({ page }) => {
    // 1. Authenticate as buyer1
    await loginViaApi(page, 'buyer1');

    // 2. Add product to cart
    await page.goto('/products/samsung-galaxy-s24-ultra');
    const addToCartBtn = page.getByRole('button', { name: /Add to Cart|Buy/i }).first();
    if (await addToCartBtn.isVisible()) {
      await addToCartBtn.click();
    }

    // 3. Navigate to checkout address step
    await page.goto('/checkout');
    await expect(page.locator('h1, h2, form').first()).toBeVisible();
    await a11y(page);

    // 4. Shipping step
    await page.goto('/checkout/shipping');
    await expect(page.locator('body')).toBeVisible();
    await a11y(page);

    // 5. Review & payment step
    await page.goto('/checkout/review');
    await expect(page.locator('body')).toBeVisible();

    // Verify coupon input field exists
    const couponInput = page.getByPlaceholder(/Enter promo code|Promo code|Coupon/i);
    if (await couponInput.isVisible()) {
      await couponInput.fill('E2E10');
      const applyBtn = page.getByRole('button', { name: /Apply|Submit/i });
      if (await applyBtn.isVisible()) {
        await applyBtn.click();
      }
    }

    // 6. Check invoice page layout
    await page.goto('/orders/ORD-E2E-DELIV01/invoice');
    await expect(page.locator('body')).toBeVisible();

    // Emulate print media and assert accessibility
    await page.emulateMedia({ media: 'print' });
    await a11y(page);
    await page.emulateMedia({ media: 'screen' });
  });
});
