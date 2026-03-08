import { test, expect } from '@playwright/test';
import { TEST_BOOK_ID, VIEWER_TIMEOUT } from './fixtures';

test('seed: reading interface loads with PDF', async ({ page }) => {
  await page.goto(`/reading-interface?book_id=${TEST_BOOK_ID}`);

  // Wait for Syncfusion WASM to initialize (can take 5-15s on first load)
  await page.waitForSelector('.e-pv-viewer-container', { timeout: VIEWER_TIMEOUT });

  // Verify PDF loaded
  await expect(page.locator('.e-pv-viewer-container')).toBeVisible();

  // Verify our custom header controls (from PDF parity changes)
  await expect(page.locator('.format-badge')).toHaveText('PDF');
  await expect(page.locator('.pdf-page-input')).toBeVisible();
  await expect(page.locator('.pdf-page-total')).toContainText('/');
});

test('seed: verify no prev/next buttons (removed in parity update)', async ({ page }) => {
  await page.goto(`/reading-interface?book_id=${TEST_BOOK_ID}`);
  await page.waitForSelector('.e-pv-viewer-container', { timeout: VIEWER_TIMEOUT });

  // These were removed in the PDF ↔ EPUB parity plan
  await expect(page.locator('.pdf-prev-btn')).toHaveCount(0);
  await expect(page.locator('.pdf-next-btn')).toHaveCount(0);
});
