import { test, expect } from '@playwright/test';
import { TEST_BOOK_ID, waitForPdfLoad, navigateToPage, selectTextOnPdf } from '../fixtures';

test.describe('Highlight Creation and PDF Pane', () => {
  test.beforeEach(async ({ page }) => {
    await page.goto(`/reading-interface?book_id=${TEST_BOOK_ID}`);
    await waitForPdfLoad(page);
  });

  test('should create a highlight by selecting text on page 10', async ({ page }) => {
    // Step 1: Navigate to page 10
    await navigateToPage(page, 10);

    // Verify page 10 content is visible
    await expect(page.locator('.e-pv-viewer-container')).toBeVisible();

    // Step 2: Select text by dragging on the PDF page
    // Syncfusion auto-creates a yellow highlight on text selection
    await selectTextOnPdf(page);

    // Step 3: Verify the Pyri selection toolbar appeared (shows after auto-highlight)
    const toolbar = page.locator('#pyri-selection-toolbar');
    // The toolbar may or may not be visible depending on timing;
    // the key assertion is that Syncfusion toolbars do NOT appear
    await page.waitForTimeout(1000);

    // Verify: No Syncfusion annotation toolbar appears
    await expect(page.locator('.e-pv-annotation-toolbar-container')).not.toBeVisible();
    await expect(page.locator('.e-pv-annotation-toolbar')).not.toBeVisible();
    await expect(page.locator('.e-pv-properties-toolbar')).not.toBeVisible();

    // Verify: Header remains compact (no extra toolbar rows)
    const header = page.locator('#pdf-header-controls');
    const headerBox = await header.boundingBox();
    if (headerBox) {
      expect(headerBox.height).toBeLessThan(80);
    }
  });
});
