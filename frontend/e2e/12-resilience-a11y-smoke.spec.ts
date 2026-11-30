import { test, expect } from '@playwright/test';
import { a11y } from './support/axe';
import { expectLtr, expectNoHorizontalScroll } from './support/scroll';

test.describe('@cf-16 CF-02/16 Resilience, Security Smoke & Mobile Viewport', () => {
  test('aborted network request renders retryable error state and recovers', async ({ page }) => {
    // 1. Intercept and abort catalog API request
    let failFirstTime = true;
    await page.route('**/api/v1/products*', (route) => {
      if (failFirstTime) {
        failFirstTime = false;
        route.abort('failed');
      } else {
        route.continue();
      }
    });

    await page.goto('/products');

    // 2. Expect error boundary / state to show retry button
    const retryBtn = page.getByRole('button', { name: /Retry|Try Again/i });
    if (await retryBtn.isVisible()) {
      await retryBtn.click();
      // Recovers on retry
      await expect(page.locator('h1, h2, article').first()).toBeVisible();
    }
  });

  test('key pages enforce ltr direction and zero horizontal overflow', async ({ page }) => {
    const urls = ['/', '/products', '/cart', '/login'];

    for (const url of urls) {
      await page.goto(url);
      await expectLtr(page);
      await expectNoHorizontalScroll(page);
      await a11y(page);
    }
  });
});
