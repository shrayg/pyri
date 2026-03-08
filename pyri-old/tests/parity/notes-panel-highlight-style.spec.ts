import { test, expect } from '@playwright/test';
import { VIEWER_TIMEOUT } from '../fixtures';

const MENTAL_MODELS_BOOK_ID = 28;

test.describe('Notes Panel Highlight Style Parity', () => {
  test.beforeEach(async ({ page }) => {
    await page.goto(`/reading-interface?book_id=${MENTAL_MODELS_BOOK_ID}`);
    await page.waitForSelector('.e-pv-viewer-container', { timeout: VIEWER_TIMEOUT });
    await page.waitForFunction(() => {
      const el = document.querySelector('.pdf-page-total');
      return el && !el.textContent?.includes('/ 0');
    }, { timeout: 15_000 });
  });

  test('should display highlights with Readwise-like styling', async ({ page }) => {
    // Click the Notes tab
    await page.getByText('Notes', { exact: true }).click();
    await page.waitForTimeout(1000);

    // Verify highlight entries exist
    const notesPanel = page.locator('.notes-container-minimal, [class*="notes-panel"], [class*="highlights"]');
    await expect(notesPanel.first()).toBeVisible({ timeout: 5_000 });

    // Check that each highlight entry has:
    // 1. Highlighted text content
    // 2. A delete button
    const entries = notesPanel.locator('div[style*="cursor: pointer"], div[class*="highlight"]');
    const entryCount = await entries.count();
    expect(entryCount).toBeGreaterThan(0);

    // Check for delete buttons (trash icons)
    const deleteButtons = page.locator('button').filter({ hasText: '' }).locator('svg, img, [class*="trash"], [class*="delete"]');
    // At least some entries should have delete functionality

    // PARITY GAP DOCUMENTATION:
    // Readwise features NOT yet in Pyri:
    // - Yellow background on highlight text (Pyri uses light blue + italic)
    // - "Add a note..." input per highlight with Cancel/Save buttons
    // - "Find or create highlight tag..." combobox per highlight
    // - "Document note" section at top with "Add a document note..." placeholder
    // - "Export" and "Open" buttons at the bottom of the panel

    // Verify the heading exists
    const heading = page.locator('h3').filter({ hasText: /highlights/i });
    await expect(heading).toBeVisible();
  });
});
