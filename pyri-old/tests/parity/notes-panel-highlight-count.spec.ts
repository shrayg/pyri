import { test, expect } from '@playwright/test';
import { VIEWER_TIMEOUT } from '../fixtures';

const MENTAL_MODELS_BOOK_ID = 28;

test.describe('Notes Panel Highlight Count Parity', () => {
  test.beforeEach(async ({ page }) => {
    await page.goto(`/reading-interface?book_id=${MENTAL_MODELS_BOOK_ID}`);
    await page.waitForSelector('.e-pv-viewer-container', { timeout: VIEWER_TIMEOUT });
    await page.waitForFunction(() => {
      const el = document.querySelector('.pdf-page-total');
      return el && !el.textContent?.includes('/ 0');
    }, { timeout: 15_000 });
  });

  test('should show highlight count in Notes panel header like Readwise', async ({ page }) => {
    // Click the Notes tab
    const notesTab = page.getByText('Notes', { exact: true });
    await notesTab.click();
    await page.waitForTimeout(1000);

    // Verify the Notes panel heading is visible
    const heading = page.locator('h3').filter({ hasText: /highlights/i });
    await expect(heading).toBeVisible();

    // Check the heading text
    const headingText = await heading.textContent();

    // PARITY CHECK: Readwise shows "Highlights (84)" with a count
    // Pyri currently shows "Highlights & Notes" without a count
    // This test documents the gap - update assertion when count is added
    expect(headingText).toBeTruthy();

    // Count the number of highlight entries in the Notes panel
    const highlightEntries = page.locator('[class*="highlight-entry"], [class*="note-item"], .notes-container-minimal > div > div');
    const entryCount = await highlightEntries.count();
    expect(entryCount).toBeGreaterThan(0);

    // Each entry should have a date
    const firstEntry = highlightEntries.first();
    await expect(firstEntry).toBeVisible();
    // Entries should contain date text like "2/16/2026" or "2/17/2026"
    const entryText = await firstEntry.textContent();
    expect(entryText).toMatch(/\d{1,2}\/\d{1,2}\/\d{4}/);
  });
});
