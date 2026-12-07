import { defineConfig, devices } from '@playwright/test';

/**
 * Playwright E2E configuration for NovaTech Store E-Commerce Platform.
 * Supports Desktop Chrome (1280x720) and Mobile Chrome (Pixel 5, 375x667, touch) with English/LTR locale.
 */
export default defineConfig({
  testDir: './e2e',
  fullyParallel: false,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 1 : 0,
  workers: process.env.CI ? 1 : 2,
  timeout: 45_000,
  expect: {
    timeout: 5_000,
  },
  globalSetup: './e2e/support/global-setup.ts',
  reporter: [
    ['list'],
    ['html', { outputFolder: 'playwright-report', open: 'never' }],
  ],
  use: {
    baseURL: process.env.E2E_BASE_URL || 'http://localhost:4173',
    trace: 'on-first-retry',
    screenshot: 'only-on-failure',
    video: 'off',
    locale: 'en-US',
    timezoneId: 'UTC',
  },
  projects: [
    {
      name: 'desktop-chromium',
      use: {
        ...devices['Desktop Chrome'],
        viewport: { width: 1280, height: 720 },
      },
    },
    {
      name: 'mobile-chromium',
      use: {
        ...devices['Pixel 5'],
        viewport: { width: 375, height: 667 },
        hasTouch: true,
      },
    },
  ],
  webServer: [
    {
      command: 'php artisan serve --env=e2e --port=8001',
      cwd: '../backend',
      port: 8001,
      reuseExistingServer: !process.env.CI,
      timeout: 120_000,
    },
    {
      command: 'npx vite preview --mode e2e --outDir dist-e2e --port 4173',
      port: 4173,
      reuseExistingServer: !process.env.CI,
      timeout: 120_000,
    },
  ],
});
