// Playwright smoke-test config — runs against TEST_URL (default: local dev).
// Per-project: drop concrete specs into `tests/`, set TEST_URL=https://staging.example.com.
import { defineConfig, devices } from '@playwright/test';

const baseURL = process.env.TEST_URL || 'http://localhost:10003';

export default defineConfig({
  testDir: './tests',
  fullyParallel: true,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 2 : 0,
  workers: process.env.CI ? 2 : undefined,
  reporter: process.env.CI ? [['list'], ['html', { outputFolder: 'tests/report', open: 'never' }]] : 'list',
  use: {
    baseURL,
    trace: 'on-first-retry',
    screenshot: 'only-on-failure',
  },
  projects: [
    { name: 'chromium', use: { ...devices['Desktop Chrome'] } },
  ],
});
