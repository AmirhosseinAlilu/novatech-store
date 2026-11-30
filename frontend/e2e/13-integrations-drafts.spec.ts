import { test, expect } from '@playwright/test';
import { a11y } from './support/axe';
import { loginViaApi } from './support/auth';

test.describe('@cf-17 @cf-18 CF-17/18 Integrations, Webhook Endpoints, Kill Switch & Agent Drafts Queue', () => {
  test('admin accesses integrations management, views kill switch, and reviews drafts queue', async ({ page }) => {
    // 1. Authenticate as Admin
    await loginViaApi(page, 'admin');

    // 2. Visit admin integrations page
    await page.goto('/admin/integrations');
    await expect(page.locator('body')).toBeVisible();
    await expect(page.getByRole('heading', { name: /Webhooks, API Keys & AI Automation/i })).toBeVisible();
    await a11y(page);

    // 3. Visit admin agent drafts review page
    await page.goto('/admin/drafts');
    await expect(page.locator('body')).toBeVisible();
    await expect(page.getByRole('heading', { name: /AI Draft Review Queue/i })).toBeVisible();
    await a11y(page);

    // 4. Authenticate as Order Manager (does not possess integrations.manage permission)
    await loginViaApi(page, 'order_manager');

    // 5. Verify non-admin role cannot access integrations API
    const res = await page.request.get('/api/v1/admin/integrations/api-clients');
    expect([403, 404]).toContain(res.status());
  });
});
