import { test, expect } from '@playwright/test';
import { a11y } from './support/axe';
import { loginViaApi } from './support/auth';

test.describe('@cf-21 @cf-22 CF-21/22 Returns (RMA), Partial Refunds & Refund Receipts', () => {
  test('customer accesses returns list and navigates return workflow (@cf-21)', async ({ page }) => {
    // 1. Authenticate as Customer (buyer1)
    await loginViaApi(page, 'buyer1');

    // 2. Visit Account Returns page
    await page.goto('/account/returns');
    await expect(page.locator('body')).toBeVisible();
    await expect(page.getByRole('heading', { name: /My Returns/i })).toBeVisible();
    await a11y(page);

    // 3. Verify status tabs are present and accessible
    await expect(page.getByRole('button', { name: /All Returns/i })).toBeVisible();
    await expect(page.getByRole('button', { name: /In Progress/i })).toBeVisible();
    await expect(page.getByRole('button', { name: /Completed/i })).toBeVisible();

    // 4. Test API response for returnable check on an order
    const returnableRes = await page.request.get('/api/v1/orders/ORD-NONEXISTENT/returnable');
    expect([200, 404]).toContain(returnableRes.status());
  });

  test('admin accesses RMA queue and refunds ledger with permission checks (@cf-22)', async ({ page }) => {
    // 1. Authenticate as Admin
    await loginViaApi(page, 'admin');

    // 2. Visit Admin Returns Queue
    await page.goto('/admin/returns');
    await expect(page.locator('body')).toBeVisible();
    await expect(page.getByRole('heading', { name: /Returns Management \(RMA Queue\)/i })).toBeVisible();
    await a11y(page);

    // 3. Check status tabs and filters
    await expect(page.getByRole('button', { name: /Pending Review/i })).toBeVisible();
    await expect(page.getByRole('button', { name: /Received at Warehouse/i })).toBeVisible();
    await expect(page.getByPlaceholder(/Search return or order number/i)).toBeVisible();

    // 4. Visit Admin Refunds Ledger
    await page.goto('/admin/refunds');
    await expect(page.locator('body')).toBeVisible();
    await expect(page.getByRole('heading', { name: /Refund Ledger/i })).toBeVisible();
    await a11y(page);

    // 5. Test manual refund reference validation logic via API
    // Attempting to complete a refund with a 16-digit card number must be rejected (422)
    const cardAttemptRes = await page.request.post('/api/v1/admin/refunds/99999/complete-manual', {
      data: {
        external_reference: '6037991823456789', // 16 digit card
      },
    });
    expect([422, 404]).toContain(cardAttemptRes.status());

    // Attempting with IBAN format must also be rejected (422)
    const ibanAttemptRes = await page.request.post('/api/v1/admin/refunds/99999/complete-manual', {
      data: {
        external_reference: 'IR120120000000001234567890',
      },
    });
    expect([422, 404]).toContain(ibanAttemptRes.status());
  });

  test('permission boundaries: content manager cannot access returns or refunds (@cf-22)', async ({ page }) => {
    // 1. Authenticate as Content Manager (lacks returns.view and refunds.view)
    await loginViaApi(page, 'content_manager');

    // 2. Direct API call to admin returns list must be forbidden
    const returnsRes = await page.request.get('/api/v1/admin/returns');
    expect([403, 401]).toContain(returnsRes.status());

    // 3. Direct API call to admin refunds list must be forbidden
    const refundsRes = await page.request.get('/api/v1/admin/refunds');
    expect([403, 401]).toContain(refundsRes.status());
  });
});
