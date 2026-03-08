// Shared test constants — single source of truth across all spec files
import { expect } from '@playwright/test';

export const TEST_BOOK_ID = 27;
export const MENTAL_MODELS_BOOK_ID = 28;
export const VIEWER_TIMEOUT = 45_000;

/** Wait for PDF viewer to fully load (page count > 0) */
export async function waitForPdfLoad(page: import('@playwright/test').Page) {
  await page.waitForSelector('.e-pv-viewer-container', { timeout: VIEWER_TIMEOUT });
  await page.waitForFunction(() => {
    const el = document.querySelector('.pdf-page-total');
    return el && !el.textContent?.includes('/ 0');
  }, { timeout: 15_000 });
}

/** Navigate to a specific page and wait for it to render */
export async function navigateToPage(page: import('@playwright/test').Page, pageNum: number) {
  const pageInput = page.locator('.pdf-page-input');
  await pageInput.fill(String(pageNum));
  await pageInput.press('Enter');
  // Wait for page navigation to complete - check spinbutton value
  await page.waitForFunction(
    (expected) => {
      const input = document.querySelector('.pdf-page-input') as HTMLInputElement;
      return input && input.value === String(expected);
    },
    pageNum,
    { timeout: 10_000 }
  );
  // Wait for text layer to render on the new page
  await page.waitForSelector('.e-pv-text-layer', { timeout: 10_000 });
  await page.waitForTimeout(1000); // Allow Syncfusion rendering to complete
}

/** Click the Notes tab and wait for it to become active */
export async function openNotesTab(page: import('@playwright/test').Page) {
  // Use evaluate to click — the tab can be outside viewport at 1280x800
  await page.evaluate(() => {
    const tab = document.querySelector('.pane-tab[data-target="notes-tab"]') as HTMLElement;
    if (tab) tab.click();
  });
  await page.waitForSelector('#notes-tab', { state: 'visible', timeout: 5_000 });
  await page.waitForTimeout(500); // Allow notes to render
}

/** Get all highlight entries in the Notes panel */
export function getNotesEntries(page: import('@playwright/test').Page) {
  return page.locator('#notes-list .note-item-minimal');
}

/** Open the actions dropdown on the nth note entry (0-indexed) via JS — bypasses viewport/hover issues */
export async function openNoteActionsDropdown(page: import('@playwright/test').Page, index = 0) {
  await page.evaluate((idx) => {
    const entries = document.querySelectorAll('#notes-list .note-item-minimal');
    const entry = entries[idx] as HTMLElement;
    if (!entry) throw new Error(`Note entry at index ${idx} not found`);
    entry.scrollIntoView({ block: 'center' });
    // Make the actions button visible (it's shown on hover via CSS)
    const btn = entry.querySelector('.note-actions-btn') as HTMLElement;
    if (btn) {
      btn.style.display = 'inline-block';
      btn.style.opacity = '1';
      btn.click();
    }
  }, index);
  await page.waitForTimeout(300);
}

/** Create a highlight via the API — more reliable than UI text selection for test setup */
export async function createHighlightViaAPI(page: import('@playwright/test').Page, bookId = TEST_BOOK_ID) {
  const response = await page.request.post(`/api/reading-interface---?action=save_note&book_id=${bookId}`, {
    headers: {
      'Authorization': 'Bearer test-jwt-token-for-puppeteer',
      'User-Agent': 'Puppeteer',
      'Content-Type': 'application/json',
    },
    data: {
      selected_text: 'Test highlight for automated testing',
      highlight_color: 'yellow',
      chapter_number: 1,
      page_number: 10,
      character_start: 100,
      character_end: 140,
    },
  });
  expect(response.ok()).toBeTruthy();
  return response.json();
}

/** Select text on the PDF by dragging across the text layer */
export async function selectTextOnPdf(page: import('@playwright/test').Page) {
  const textLayer = page.locator('.e-pv-text-layer').first();
  await expect(textLayer).toBeVisible({ timeout: 10_000 });
  const box = await textLayer.boundingBox();
  if (!box) throw new Error('Text layer bounding box not found');

  // Drag across a region of text
  const startX = box.x + 50;
  const startY = box.y + 50;
  const endX = box.x + box.width - 50;
  const endY = startY + 20;

  await page.mouse.move(startX, startY);
  await page.mouse.down();
  await page.mouse.move(endX, endY, { steps: 20 });
  await page.mouse.up();

  // Syncfusion fires textSelectionEnd which auto-creates highlight
  // Wait for the selection toolbar to appear (it shows after highlight is saved)
  await page.waitForTimeout(2000);
}
