import { Page } from '@playwright/test';

/**
 * Helper to simulate payment outcome on the mock gateway page.
 */
export async function payMock(page: Page, outcome: 'success' | 'failure' | 'cancel'): Promise<void> {
  await page.waitForURL(/\/mock-gateway|\/checkout\/payment|\/orders\/.*\/payment/);

  if (outcome === 'success') {
    const successBtn = page.getByRole('button', { name: /Authorize Payment|Payment Successful/i });
    if (await successBtn.isVisible()) {
      await successBtn.click();
    }
  } else if (outcome === 'failure') {
    const failBtn = page.getByRole('button', { name: /Declined|Failed/i });
    if (await failBtn.isVisible()) {
      await failBtn.click();
    }
  } else if (outcome === 'cancel') {
    const cancelBtn = page.getByRole('button', { name: /Cancel/i });
    if (await cancelBtn.isVisible()) {
      await cancelBtn.click();
    }
  }
}
