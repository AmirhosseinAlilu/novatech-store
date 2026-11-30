import { expect, Page } from '@playwright/test';

/**
 * Asserts that the document has dir="ltr" and lang="en".
 */
export async function expectLtr(page: Page): Promise<void> {
  const html = page.locator('html');
  await expect(html).toHaveAttribute('dir', 'ltr');
  await expect(html).toHaveAttribute('lang', 'en');
}

/**
 * Asserts that the page body does not have horizontal overflow.
 */
export async function expectNoHorizontalScroll(page: Page): Promise<void> {
  const hasOverflow = await page.evaluate(() => {
    return document.documentElement.scrollWidth > document.documentElement.clientWidth;
  });
  expect(hasOverflow, 'Expected page to have zero horizontal scroll').toBe(false);
}
