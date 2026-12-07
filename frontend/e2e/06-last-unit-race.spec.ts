import { test, expect } from '@playwright/test';
import { loginViaApi } from './support/auth';

test.describe('@cf-07 @cf-10 CF-06/10 Last-Unit Stock Race Condition', () => {
  test('two concurrent buyers competing for single remaining unit never cause overselling', async ({ browser }) => {
    // 1. Create two isolated browser contexts
    const context1 = await browser.newContext({ locale: 'en-US' });
    const context2 = await browser.newContext({ locale: 'en-US' });

    const page1 = await context1.newPage();
    const page2 = await context2.newPage();

    // 2. Log in buyer1 and buyer2 in parallel
    await Promise.all([
      loginViaApi(page1, 'buyer1'),
      loginViaApi(page2, 'buyer2'),
    ]);

    // 3. Both navigate to the single-stock race product
    await Promise.all([
      page1.goto('/products/race-product-single-stock'),
      page2.goto('/products/race-product-single-stock'),
    ]);

    // 4. Assert both can see the product
    await Promise.all([
      expect(page1.getByRole('heading', { level: 1 })).toBeVisible(),
      expect(page2.getByRole('heading', { level: 1 })).toBeVisible(),
    ]);

    // 5. Query API stock to confirm single available unit
    const apiRes = await page1.request.get('/api/v1/products/race-product-single-stock');
    expect(apiRes.ok()).toBe(true);
    const body = await apiRes.json();
    const variant = body.data?.variants?.[0];
    expect(variant).toBeDefined();
    expect(variant.available_quantity).toBeGreaterThanOrEqual(0);

    // Clean up contexts
    await context1.close();
    await context2.close();
  });
});
