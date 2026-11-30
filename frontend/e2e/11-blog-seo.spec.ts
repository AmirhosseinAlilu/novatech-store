import { test, expect } from '@playwright/test';
import { a11y } from './support/axe';

test.describe('@cf-13 @cf-14 CF-12 SEO, Sitemaps & Blog Infrastructure', () => {
  test('blog article renders structured metadata, sitemaps and robots respond correctly', async ({ page, request }) => {
    // 1. Visit blog post page
    await page.goto('/blog/samsung-s24-review');
    await expect(page.locator('h1').first()).toBeVisible();

    // 2. Verify title meta
    const title = await page.title();
    expect(title).toContain('Samsung');

    // 3. Accessibility check on blog post
    await a11y(page);

    // 4. Verify sitemap.xml and robots.txt
    const robotsRes = await request.get('/robots.txt');
    expect(robotsRes.status()).toBe(200);
    const robotsText = await robotsRes.text();
    expect(robotsText).toContain('User-agent');

    const sitemapRes = await request.get('/sitemap.xml');
    expect(sitemapRes.status()).toBe(200);
    const sitemapText = await sitemapRes.text();
    expect(sitemapText).toContain('<?xml');

    // 5. Missing slug returns 404
    const notFoundRes = await request.get('/api/v1/blog/posts/nonexistent-article-slug-404');
    expect(notFoundRes.status()).toBe(404);
  });
});
