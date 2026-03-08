import { test, expect } from '@playwright/test';
import { TEST_BOOK_ID, waitForPdfLoad, navigateToPage, selectTextOnPdf } from '../fixtures';

test.describe('No Syncfusion Sub-Header on Highlight Creation', () => {
  test.beforeEach(async ({ page }) => {
    await page.goto(`/reading-interface?book_id=${TEST_BOOK_ID}`);
    await waitForPdfLoad(page);
  });

  test('should not show Syncfusion sub-header after highlight creation', async ({ page }) => {
    // Navigate to page 10
    await navigateToPage(page, 10);

    // Select text by dragging — Syncfusion auto-creates highlight
    await selectTextOnPdf(page);

    // Verify NO Syncfusion annotation toolbars are visible
    const syncfusionSelectors = [
      '.e-pv-annotation-toolbar-container',
      '.e-pv-annotation-toolbar',
      '.e-pv-properties-toolbar',
      '.e-pv-comment-panel',
    ];

    for (const selector of syncfusionSelectors) {
      const el = page.locator(selector);
      const count = await el.count();
      if (count > 0) {
        await expect(el.first()).not.toBeVisible();
      }
    }

    // Verify header area has no extra toolbar rows
    const header = page.locator('#pdf-header-controls');
    const headerBox = await header.boundingBox();
    if (headerBox) {
      expect(headerBox.height).toBeLessThan(80);
    }
  });
});
