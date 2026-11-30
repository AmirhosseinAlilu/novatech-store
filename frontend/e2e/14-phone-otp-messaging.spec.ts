import { test, expect } from '@playwright/test';
import { a11y } from './support/axe';
import { loginViaApi } from './support/auth';
import { execSync } from 'child_process';
import path from 'path';
import fs from 'fs';

test.describe('@cf-19 @cf-20 CF-19/20 Phone-First Auth, Messaging Management & Stock Alerts', () => {
  test('customer requests phone OTP, completes challenge, and logs in (@cf-19)', async ({ page }) => {
    // 1. Visit Login page
    await page.goto('/login');
    await expect(page.locator('body')).toBeVisible();

    // Switch to SMS Code (OTP) auth tab and verify phone input renders
    await page.getByRole('button', { name: /SMS Code \(OTP\)/i }).click();
    const phoneInput = page.locator('input#phone');
    await expect(phoneInput).toBeVisible();
    await a11y(page);

    // 2. Enter phone and request OTP
    const testPhone = '+15559990001';
    await phoneInput.fill(testPhone);

    const submitBtn = page.getByRole('button', { name: /Send Verification Code/i });
    await submitBtn.click();

    // 3. Wait for OTP verify step to render
    await expect(page.getByText(/Enter the 6-digit verification code/i)).toBeVisible();
    await expect(page.getByText(/Code sent to:/i)).toBeVisible();
    await a11y(page);

    // 4. Retrieve generated OTP code via dev command
    let otpCode = '123456';
    try {
      const backendDir = fs.existsSync(path.resolve(process.cwd(), 'backend'))
        ? path.resolve(process.cwd(), 'backend')
        : path.resolve(process.cwd(), '..', 'backend');
      const cmdOutput = execSync(`php artisan e2e:last-otp ${testPhone}`, {
        cwd: backendDir,
        encoding: 'utf-8',
      });
      const match = cmdOutput.match(/\b\d{6}\b/);
      if (match) {
        otpCode = match[0];
      }
    } catch {
      // In mock/test environments if helper command returns fallback
    }

    // 5. Fill OTP digits
    const digitInputs = page.locator('div[role="group"] input[type="text"]');
    const count = await digitInputs.count();
    expect(count).toBe(6);

    for (let i = 0; i < 6; i++) {
      await digitInputs.nth(i).fill(otpCode[i] || '1');
    }

    // 6. Confirm and verify session
    const confirmBtn = page.getByRole('button', { name: /Verify & Sign In/i });
    await confirmBtn.click();

    // User is redirected or toast appears
    await expect(page).toHaveURL(/\/(account)?$/);
  });

  test('customer manages preferences and admin reviews messaging dashboard (@cf-20)', async ({ page }) => {
    // 1. Authenticate customer
    await loginViaApi(page, 'customer');

    // 2. Visit Account Preferences
    await page.goto('/account/preferences');
    await expect(page.locator('body')).toBeVisible();
    await expect(page.getByRole('heading', { name: /Messaging & Notifications/i })).toBeVisible();
    await a11y(page);

    // 3. Visit Account Security
    await page.goto('/account/security');
    await expect(page.locator('body')).toBeVisible();
    await expect(page.getByRole('heading', { name: /Security & Sign-in/i })).toBeVisible();
    await a11y(page);

    // 4. Authenticate as Admin
    await loginViaApi(page, 'admin');

    // 5. Visit Admin Messaging Dashboard
    await page.goto('/admin/messaging');
    await expect(page.locator('body')).toBeVisible();
    await expect(page.getByRole('heading', { name: /SMS & Messaging/i })).toBeVisible();
    await expect(page.getByText(/SMS Gateway Active/i)).toBeVisible();
    await a11y(page);
  });
});
