import { test, expect } from '@playwright/test';
import { TEST_BOOK_ID, waitForPdfLoad, navigateToPage, selectTextOnPdf, openNotesTab, getNotesEntries } from '../fixtures';

test.describe('Highlight Creation Lifecycle', () => {
  test.beforeEach(async ({ page }) => {
    await page.goto(`/reading-interface?book_id=${TEST_BOOK_ID}`);
    await waitForPdfLoad(page);
  });

  test('should create a highlight by selecting text and verify all three panes update', async ({ page }) => {
    // Step 1: Navigate to page 10
    await navigateToPage(page, 10);

    // Record state of header BEFORE highlight
    const headerChildCountBefore = await page.evaluate(() => {
      const header = document.querySelector('#pdf-header-controls') ||
                     document.querySelector('.pdf-viewer-header') ||
                     document.querySelector('.book-header');
      return header ? header.children.length : 0;
    });

    // Step 2: Select text by dragging — Syncfusion auto-creates highlight
    await selectTextOnPdf(page);

    // Step 3: Verify NO Syncfusion annotation sub-header appeared
    const syncfusionToolbar = page.locator('.e-pv-annotation-toolbar-container, .e-pv-annotation-toolbar, [class*="e-pv-properties"]');
    const stCount = await syncfusionToolbar.count();
    if (stCount > 0) {
      await expect(syncfusionToolbar.first()).not.toBeVisible();
    }

    // Step 4: Verify header bar hasn't changed
    const headerChildCountAfter = await page.evaluate(() => {
      const header = document.querySelector('#pdf-header-controls') ||
                     document.querySelector('.pdf-viewer-header') ||
                     document.querySelector('.book-header');
      return header ? header.children.length : 0;
    });
    expect(headerChildCountAfter).toBe(headerChildCountBefore);

    // Step 5: Check the Notes tab in right pane
    await openNotesTab(page);

    // Verify highlight appears in Notes
    const notesPanel = page.locator('#notes-tab');
    await expect(notesPanel).toBeVisible();

    // Check for highlight entries
    const highlightEntries = getNotesEntries(page);
    const entryCount = await highlightEntries.count();
    expect(entryCount).toBeGreaterThan(0);

    // Verify the header still shows expected elements
    await expect(page.locator('.format-badge').first()).toBeVisible();
    await expect(page.locator('.pdf-page-input')).toBeVisible();
  });
});
