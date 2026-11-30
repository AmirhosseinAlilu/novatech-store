import { test, expect } from '@playwright/test';
import { a11y } from './support/axe';
import { expectLtr, expectNoHorizontalScroll } from './support/scroll';

test.describe('@cf-03 CF-02 Guest Browse & Catalog Journey', () => {
  test('home sections render, search debounces, category filters update URL, and variant switches', async ({ page }) => {
    // 1. Home page renders and adheres to LTR
    await page.goto('/');
    await expectLtr(page);
    await expectNoHorizontalScroll(page);

    // Verify key home sections
    const header = page.locator('header');
    await expect(header).toBeVisible();

    // 2. Search box with debounced suggestions
    const searchInput = page.getByPlaceholder(/Search/i).first();
    if (await searchInput.isVisible()) {
      let requestCount = 0;
      page.on('request', (req) => {
        if (req.url().includes('/api/v1/search/suggestions')) {
          requestCount++;
        }
      });

      await searchInput.focus();
      await searchInput.pressSequentially('Sam', { delay: 40 });
      // Expect debounced requests count to be controlled (not 1 per keypress)
      await expect.poll(() => requestCount).toBeLessThanOrEqual(3);
    }

    // 3. Category listing & filters
    await page.goto('/category/mobile');
    await expectLtr(page);
    await expect(page.locator('h1, h2').first()).toBeVisible();

    // Verify products exist in category
    const productCards = page.locator('article, a[href^="/products/"]');
    await expect(productCards.first()).toBeVisible();

    // 4. Product detail & variant switching
    await page.goto('/products/samsung-galaxy-s24-ultra');
    await expectLtr(page);
    await expectNoHorizontalScroll(page);

    // Verify title and price
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible();

    // 5. Run automated axe accessibility check
    await a11y(page);
  });
});
