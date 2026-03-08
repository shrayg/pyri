import { test, expect } from '@playwright/test';
import { TEST_BOOK_ID, VIEWER_TIMEOUT } from './fixtures';

// Visual snapshots must run serially — parallel workers cause viewport size jitter
test.describe.configure({ mode: 'serial' });

test.describe('Visual Regression — Element Snapshots', () => {
  test.beforeEach(async ({ page }) => {
    await page.goto(`/reading-interface?book_id=${TEST_BOOK_ID}`);
    await page.waitForSelector('.e-pv-viewer-container', { timeout: VIEWER_TIMEOUT });
    // Wait for Syncfusion WASM rendering + layout to fully stabilize
    await page.waitForTimeout(3000);
  });

  test('header controls snapshot', async ({ page }) => {
    const header = page.locator('#pdf-header-controls');
    await expect(header).toHaveScreenshot('pdf-header-controls.png');
  });

  test('annotation canvas is correctly positioned', async ({ page }) => {
    // Syncfusion creates annotation canvases per visible page
    // Wait for at least one to appear after WASM init
    const canvas = page.locator('.e-pv-annotation-canvas').first();
    await expect(canvas).toBeAttached({ timeout: 10_000 });
    // Verify position is absolute (our #1 CSS bug — displaced 1000px by rogue CSS rule)
    const position = await canvas.evaluate(el => window.getComputedStyle(el).position);
    expect(position).toBe('absolute');
  });
});
