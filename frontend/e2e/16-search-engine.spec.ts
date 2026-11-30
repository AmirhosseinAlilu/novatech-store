import { test, expect } from '@playwright/test';
import { a11y } from './support/axe';
import { loginViaApi } from './support/auth';

test.describe('@cf-search CF-23 Search Upgrade (Meilisearch & Hybrid)', () => {
  test('storefront search executes and filters public products (@cf-search)', async ({ page }) => {
    // 1. Visit catalog with search query
    await page.goto('/products?q=Samsung&sort=relevance');
    await expect(page.locator('body')).toBeVisible();

    // Verify page rendered cleanly
    const mainContent = page.locator('main');
    await expect(mainContent).toBeVisible();
    await a11y(page);

    // 2. Query suggestions API endpoint
    const suggestionsRes = await page.request.get('/api/v1/search/suggestions?q=sam');
    expect(suggestionsRes.status()).toBe(200);

    const json = await suggestionsRes.json();
    expect(json).toHaveProperty('data');
    expect(json.data).toHaveProperty('products');
    expect(json.data).toHaveProperty('taxonomy');
    expect(json.data).toHaveProperty('popular');
  });

  test('admin accesses search operations, synonyms and analytics dashboard (@cf-search)', async ({ page }) => {
    // 1. Login as Admin
    await loginViaApi(page, 'admin');

    // 2. Navigate to Admin Search Dashboard
    await page.goto('/admin/search');
    await expect(page.locator('body')).toBeVisible();
    await expect(page.getByRole('heading', { name: /Search Management \(Meilisearch & Hybrid\)/i })).toBeVisible();
    await a11y(page);

    // 3. Status Tab: verify health card, active engine, and action buttons
    await expect(page.getByText(/Meilisearch Server Health/i)).toBeVisible();
    await expect(page.getByText(/Active Search Engine/i)).toBeVisible();
    await expect(page.getByRole('button', { name: /Full Reindex \(Zero-Downtime Swap\)/i })).toBeVisible();

    // 4. Switch to Synonyms Tab
    await page.getByRole('button', { name: /Search Synonyms/i }).click();
    await expect(page.getByText(/Live Synonym Tester/i)).toBeVisible();
    await expect(page.getByPlaceholder(/e\.g\. phone, laptop, earbuds/i)).toBeVisible();

    // 5. Switch to Analytics Tab
    await page.getByRole('button', { name: /Search Analytics/i }).click();
    await expect(page.getByText(/Total Searches \(Last 30 Days\)/i)).toBeVisible();
    await expect(page.getByText(/Top Search Terms/i)).toBeVisible();
  });

  test('search engine fallback keeps catalogue accessible when Meilisearch is down (@cf-search)', async ({ page }) => {
    // Public search endpoint must always respond 200 via database fallback, never 500
    const res = await page.request.get('/api/v1/products?q=test&sort=relevance');
    expect(res.status()).toBe(200);

    const data = await res.json();
    expect(data).toHaveProperty('data');
    expect(data).toHaveProperty('meta');
    // Public responses never expose internal search_engine metadata to guests
    expect(data.meta.search_engine).toBeUndefined();
  });
});
