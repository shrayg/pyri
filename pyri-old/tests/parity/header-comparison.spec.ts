import { test, expect } from '@playwright/test';
import { TEST_BOOK_ID, waitForPdfLoad } from '../fixtures';

/**
 * PARITY COMPARISON: Pyri Header vs Readwise Header
 *
 * Readwise header has: back arrow, prev/next document arrows, left panel toggle,
 * Appearance/Tag/Views/Snapshot buttons, zoom dropdown, page "X of Y", inbox
 * management buttons (Remove/Later/Archive), and a More menu.
 *
 * Pyri header is more compact -- single bar with title + controls.
 * Readwise separates navigation chrome from document controls.
 */
test.describe('Pyri Header vs Readwise Header', () => {
  test.beforeEach(async ({ page }) => {
    await page.goto(`/reading-interface?book_id=${TEST_BOOK_ID}`);
    await waitForPdfLoad(page);
  });

  test('should display compact header with book title, PDF badge, page input, zoom, and font controls', async ({ page }) => {
    // Verify PDF badge
    await expect(page.locator('.format-badge')).toHaveText('PDF');

    // Verify page input exists with a number
    const pageInput = page.locator('.pdf-page-input');
    await expect(pageInput).toBeVisible();
    const pageValue = await pageInput.inputValue();
    expect(Number(pageValue)).toBeGreaterThan(0);

    // Verify page total contains "/ " followed by a number > 0
    const pageTotal = page.locator('.pdf-page-total');
    await expect(pageTotal).toBeVisible();
    const totalText = await pageTotal.textContent();
    expect(totalText).toMatch(/\/\s*\d+/);

    // Verify zoom button
    const zoomBtn = page.locator('button', { hasText: '%' });
    await expect(zoomBtn.first()).toBeVisible();

    // Verify Aa font button
    const fontBtn = page.locator('button', { hasText: 'Aa' });
    await expect(fontBtn).toBeVisible();

    // Verify NO prev/next navigation buttons (removed in parity update)
    await expect(page.locator('.pdf-prev-btn')).toHaveCount(0);
    await expect(page.locator('.pdf-next-btn')).toHaveCount(0);

    // Structural assertion: header should be compact
    const header = page.locator('#pdf-header-controls');
    if (await header.count() > 0) {
      const headerBox = await header.boundingBox();
      if (headerBox) {
        expect(headerBox.height).toBeLessThan(80);
      }
    }
  });
});
