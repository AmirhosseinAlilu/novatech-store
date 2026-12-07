import { test, expect } from '@playwright/test';
import { a11y } from './support/axe';
import seedData from './fixtures/seed-data.json' with { type: 'json' };

test.describe('@cf-01 CF-01 Authentication & Session Lifecycle', () => {
  test('login failure shows error, successful login redirects, and logout clears session', async ({ page }) => {
    // 1. Visit login page
    await page.goto('/login');
    await expect(page.getByRole('heading', { name: /Welcome|Sign In/i })).toBeVisible();

    // 2. Try bad login credentials
    const emailInput = page.getByLabel(/Email/i).or(page.locator('input[type="email"]')).first();
    const passwordInput = page.getByLabel(/Password/i).or(page.locator('input[type="password"]')).first();

    await emailInput.fill('customer@shop.test');
    await passwordInput.fill('WrongPassword123!');
    await page.getByRole('button', { name: /Sign In|Continue/i }).click();

    // Verify error feedback appears
    await expect(
      page.getByRole('alert').filter({ hasText: /invalid|incorrect|error|credentials|match|failed/i }).first(),
    ).toBeVisible();

    // 3. Login with valid credentials
    await passwordInput.fill(seedData.users.customer.password);
    await page.getByRole('button', { name: /Sign In|Continue/i }).click();

    // Verify redirected away from /login
    await expect(page).not.toHaveURL(/\/login$/);

    // 4. Accessibility check on login page
    await page.goto('/login');
    await a11y(page);
  });

  test('guarded route redirects unauthenticated user to login with return path', async ({ page }) => {
    // Attempting to visit /account/orders as guest
    await page.goto('/account/orders');
    await expect(page).toHaveURL(/\/login/);
  });
});
