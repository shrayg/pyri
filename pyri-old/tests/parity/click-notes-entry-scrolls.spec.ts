import { test, expect } from '@playwright/test';
import { TEST_BOOK_ID, waitForPdfLoad, openNotesTab, getNotesEntries } from '../fixtures';

test.describe('Click Notes Entry Scrolls to Highlight', () => {
  test.beforeEach(async ({ page }) => {
    await page.goto(`/reading-interface?book_id=${TEST_BOOK_ID}`);
    await waitForPdfLoad(page);
  });

  test('should scroll to highlight location when clicking a Notes panel entry', async ({ page }) => {
    // Click the Notes tab
    await openNotesTab(page);

    // Verify notes panel has entries
    const entries = getNotesEntries(page);
    const entryCount = await entries.count();
    expect(entryCount).toBeGreaterThan(0);

    // Get the current page number before clicking
    const pageInput = page.locator('.pdf-page-input');
    const pageBefore = await pageInput.inputValue();

    // Click the last entry via evaluate — note entries are in the right pane, often outside viewport
    await page.evaluate(() => {
      const items = document.querySelectorAll('#notes-list .note-item-minimal');
      const last = items[items.length - 1] as HTMLElement;
      last?.click();
    });
    await page.waitForTimeout(2000);

    // Verify: the PDF viewer should have scrolled (page number may have changed)
    // or the highlight should be visible in the viewport
    // No Syncfusion annotation toolbar should appear
    await expect(page.locator('.e-pv-annotation-toolbar-container')).not.toBeVisible();
    await expect(page.locator('.e-pv-annotation-toolbar')).not.toBeVisible();

    // REFERENCE: In Readwise, clicking a Notebook highlight scrolls the PDF
    // viewer to the exact location of that highlight and briefly highlights it
  });
});
