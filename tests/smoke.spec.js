// Minimal smoke test — replace with per-project assertions.
// Verifies the homepage returns 200, has a <title>, and no console errors.
import { test, expect } from '@playwright/test';

test('homepage renders without console errors', async ({ page }) => {
  const errors = [];
  page.on('pageerror', (e) => errors.push(`pageerror: ${e.message}`));
  page.on('console', (msg) => {
    if (msg.type() === 'error') errors.push(`console.error: ${msg.text()}`);
  });

  const response = await page.goto('/', { waitUntil: 'domcontentloaded' });
  expect(response?.status()).toBe(200);
  await expect(page).toHaveTitle(/.+/);
  expect(errors).toEqual([]);
});
