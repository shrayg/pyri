import { test, expect } from '@playwright/test';
import { MENTAL_MODELS_BOOK_ID, waitForPdfLoad, openNotesTab, getNotesEntries } from '../fixtures';

test.describe('No Syncfusion Sub-Header on Double-Click', () => {
  test.beforeEach(async ({ page }) => {
    await page.goto(`/reading-interface?book_id=${MENTAL_MODELS_BOOK_ID}`);
    await waitForPdfLoad(page);
  });

  test('should not show Syncfusion sub-header when double-clicking a highlight in PDF', async ({ page }) => {
    // Book 28 has existing highlights - navigate to a page with highlights
    // First check Notes tab to find which pages have highlights
    await openNotesTab(page);

    // Click the first highlight entry to navigate to a highlighted page
    const entries = getNotesEntries(page);
    const entryCount = await entries.count();
    expect(entryCount).toBeGreaterThan(0);
    // Use evaluate — note entries are in the right pane, often outside viewport at 1280x800
    await page.evaluate(() => {
      const entry = document.querySelector('#notes-list .note-item-minimal') as HTMLElement;
      entry?.click();
    });
    await page.waitForTimeout(2000);

    // Double-click on the PDF viewer area where highlights exist
    const viewer = page.locator('.e-pv-viewer-container');
    const viewerBox = await viewer.boundingBox();
    if (!viewerBox) throw new Error('Viewer not found');

    // Double-click in the center of the viewer (where highlighted text should be)
    await page.mouse.dblclick(
      viewerBox.x + viewerBox.width / 2,
      viewerBox.y + viewerBox.height / 2
    );
    await page.waitForTimeout(1000);

    // CRITICAL ASSERTION: No Syncfusion annotation toolbar should appear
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

    // Verify header remains compact
    const header = page.locator('#pdf-header-controls');
    const headerBox = await header.boundingBox();
    if (headerBox) {
      expect(headerBox.height).toBeLessThan(80);
    }

    // Click elsewhere to deselect
    await page.mouse.click(viewerBox.x + 10, viewerBox.y + 10);
    await page.waitForTimeout(500);

    // Header should still be compact after deselection
    const headerBoxAfter = await header.boundingBox();
    if (headerBoxAfter) {
      expect(headerBoxAfter.height).toBeLessThan(80);
    }
  });
});
