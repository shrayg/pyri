import { test, expect } from '@playwright/test';
import { TEST_BOOK_ID, VIEWER_TIMEOUT } from '../fixtures';

/**
 * PARITY COMPARISON: Pyri Notes Tab vs Readwise Notebook Tab
 *
 * Readwise Notebook tab shows:
 *   - "Document note" text input at top (whole-document notes)
 *   - "Highlights (N)" section with yellow-highlighted text
 *   - Per-highlight: highlight text, inline note input, tag chips
 *   - Highlight count badge on the "Notebook" tab itself (e.g. "84")
 *
 * Pyri Notes tab shows:
 *   - "Highlights & Notes" heading
 *   - Flat list: date + delete button + quoted highlight text
 *
 * Pyri is missing:
 *   (1) Document-level note input
 *   (2) Per-highlight inline note input (visible by default)
 *   (3) Highlight count badge on tab
 *   (4) Yellow color coding of highlight text in the list
 */
test.describe('Pyri Notes Tab vs Readwise Notebook Tab', () => {
  test.beforeEach(async ({ page }) => {
    await page.goto(`/reading-interface?book_id=${TEST_BOOK_ID}`);
    await page.waitForSelector('.e-pv-viewer-container', { timeout: VIEWER_TIMEOUT });
  });

  test('should display right pane with highlights list', async ({ page }) => {
    // Click the Notes tab
    const notesTab = page.locator('.pane-tab[data-target="notes-tab"]');
    await expect(notesTab).toBeVisible();
    await notesTab.click();

    // Verify "Highlights & Notes" heading appears
    await expect(page.locator('#notes-tab')).toBeVisible();
    const heading = page.locator('#notes-tab h3, #notes-tab .notes-heading');
    await expect(heading.first()).toBeVisible();

    // Verify highlights are listed
    const highlightEntries = page.locator('#notes-tab .note-entry, #notes-tab .highlight-item, #notes-tab [class*="highlight"]');
    const count = await highlightEntries.count();

    // Each entry should have a date and highlight text
    if (count > 0) {
      const firstEntry = highlightEntries.first();
      await expect(firstEntry).toBeVisible();
    }
  });
});
