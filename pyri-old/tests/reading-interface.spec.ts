import { test, expect } from '@playwright/test';
import { TEST_BOOK_ID, VIEWER_TIMEOUT } from './fixtures';

test.describe('Reading Interface — PDF Viewer', () => {
  test.beforeEach(async ({ page }) => {
    await page.goto(`/reading-interface?book_id=${TEST_BOOK_ID}`);
    await page.waitForSelector('.e-pv-viewer-container', { timeout: VIEWER_TIMEOUT });
  });

  test('PDF viewer initializes with Syncfusion WASM', async ({ page }) => {
    await expect(page.locator('.e-pv-viewer-container')).toBeVisible();
  });

  test('format badge shows PDF', async ({ page }) => {
    await expect(page.locator('.format-badge')).toHaveText('PDF');
  });

  test('header controls layout', async ({ page }) => {
    const header = page.locator('#pdf-header-controls');
    await expect(header).toBeVisible();
    await expect(page.locator('.pdf-page-input')).toBeVisible();
    await expect(page.locator('.pdf-page-total')).toContainText('/');
  });

  test('no prev/next nav buttons (removed in parity update)', async ({ page }) => {
    await expect(page.locator('.pdf-prev-btn')).toHaveCount(0);
    await expect(page.locator('.pdf-next-btn')).toHaveCount(0);
  });

  test('page navigation via input field', async ({ page }) => {
    const pageInput = page.locator('.pdf-page-input');
    await pageInput.fill('5');
    await pageInput.press('Enter');
    // Wait for navigation to complete
    await page.waitForTimeout(2000);
    await expect(pageInput).toHaveValue('5');
  });

  test('notes tab is accessible', async ({ page }) => {
    // Notes tab uses custom data-target attribute — click via evaluate since it can be outside viewport
    const notesTab = page.locator('.pane-tab[data-target="notes-tab"]');
    await expect(notesTab).toBeVisible();
    await page.evaluate(() => {
      (document.querySelector('.pane-tab[data-target="notes-tab"]') as HTMLElement)?.click();
    });
    await expect(page.locator('#notes-tab')).toBeVisible();
  });
});
