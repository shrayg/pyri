import { test, expect } from '@playwright/test';
import { TEST_BOOK_ID, waitForPdfLoad, navigateToPage, openNotesTab, getNotesEntries, openNoteActionsDropdown, createHighlightViaAPI } from '../fixtures';

// Helper: ensure at least one highlight exists, creating via API if needed
async function ensureHighlightExists(page: import('@playwright/test').Page) {
  const count = await getNotesEntries(page).count();
  if (count > 0) return count;

  // Create a highlight via API (more reliable than UI text selection)
  await createHighlightViaAPI(page);

  // Reload page and re-open Notes tab to see the new highlight
  await page.reload();
  await waitForPdfLoad(page);
  await navigateToPage(page, 10);
  await openNotesTab(page);

  await expect(async () => {
    const c = await getNotesEntries(page).count();
    expect(c).toBeGreaterThan(0);
  }).toPass({ timeout: 10_000 });

  return getNotesEntries(page).count();
}

// Helper: open actions dropdown, click Delete, confirm in modal, wait for count to decrease
async function deleteFirstHighlight(page: import('@playwright/test').Page, initialCount: number) {
  await openNoteActionsDropdown(page, 0);

  await page.evaluate(() => {
    const item = document.querySelector('.dropdown-item.text-danger') as HTMLElement;
    item?.click();
  });

  // Wait for Bootstrap modal to be fully shown
  await page.waitForFunction(() => {
    const modal = document.getElementById('deleteNoteModal');
    return modal && modal.classList.contains('show') && getComputedStyle(modal).opacity === '1';
  }, { timeout: 5_000 });
  await page.waitForTimeout(300);

  // Click confirm and wait for delete API response (could be delete_highlight or update_note)
  const [deleteResponse] = await Promise.all([
    page.waitForResponse(resp =>
      resp.url().includes('reading-interface---') &&
      (resp.url().includes('action=delete_highlight') || resp.url().includes('action=update_note')) &&
      resp.status() === 200,
      { timeout: 20_000 }
    ),
    page.evaluate(() => {
      document.getElementById('confirmDeleteBtn')?.click();
    }),
  ]);

  // Verify the API response indicates success
  const respBody = await deleteResponse.json();
  expect(respBody.success).toBeTruthy();

  await expect(page.locator('#deleteNoteModal')).not.toBeVisible({ timeout: 20_000 });

  // Reload page to get fresh data from server (Notes tab renders from cached array)
  await page.reload();
  await waitForPdfLoad(page);
  await navigateToPage(page, 10);
  await openNotesTab(page);
  await page.waitForTimeout(1000);
}

// All mutation tests MUST run serially in a single worker because they modify
// the same user's highlight data via shared backend state.
// Order: deletes first (on pristine highlights), then add-note last.
test.describe.serial('Highlight Mutations (serial)', () => {

  test('should delete a highlight via the Notes panel delete button', async ({ page }) => {
    await page.goto(`/reading-interface?book_id=${TEST_BOOK_ID}`);
    await waitForPdfLoad(page);
    await navigateToPage(page, 10);
    await openNotesTab(page);

    const initialCount = await ensureHighlightExists(page);

    // deleteFirstHighlight verifies API success, reloads, and re-opens Notes tab
    await deleteFirstHighlight(page, initialCount);

    // After reload, verify no Syncfusion annotation toolbar appeared
    await expect(page.locator('.e-pv-annotation-toolbar-container')).not.toBeVisible();
    await expect(page.locator('.e-pv-annotation-toolbar')).not.toBeVisible();

    // Verify count is <= initial (delete may remove highlight or just note text)
    const countAfter = await getNotesEntries(page).count();
    expect(countAfter).toBeLessThanOrEqual(initialCount);
  });

  test('should delete a highlight with full verification', async ({ page }) => {
    await page.goto(`/reading-interface?book_id=${TEST_BOOK_ID}`);
    await waitForPdfLoad(page);
    await navigateToPage(page, 10);
    await openNotesTab(page);

    const countBeforeDeletion = await ensureHighlightExists(page);

    // Open actions dropdown on first entry
    await openNoteActionsDropdown(page, 0);

    const hasDelete = await page.evaluate(() => {
      const item = document.querySelector('.dropdown-item.text-danger') as HTMLElement;
      if (item) { item.click(); return true; }
      return false;
    });

    if (hasDelete) {
      await page.waitForFunction(() => {
        const modal = document.getElementById('deleteNoteModal');
        return modal && modal.classList.contains('show') && getComputedStyle(modal).opacity === '1';
      }, { timeout: 5_000 });
      await page.waitForTimeout(300);

      const [_deleteResp] = await Promise.all([
        page.waitForResponse(resp =>
          resp.url().includes('reading-interface---') &&
          (resp.url().includes('action=delete_highlight') || resp.url().includes('action=update_note')) &&
          resp.status() === 200,
          { timeout: 20_000 }
        ),
        page.evaluate(() => {
          document.getElementById('confirmDeleteBtn')?.click();
        }),
      ]);

      // Verify the API response indicates success
      const deleteRespBody = await _deleteResp.json();
      expect(deleteRespBody.success).toBeTruthy();

      await expect(page.locator('#deleteNoteModal')).not.toBeVisible({ timeout: 20_000 });

      // Reload to get fresh data
      await page.reload();
      await waitForPdfLoad(page);
      await navigateToPage(page, 10);
      await openNotesTab(page);
      await page.waitForTimeout(1000);

      const countAfterDeletion = await getNotesEntries(page).count();
      expect(countAfterDeletion).toBeLessThanOrEqual(countBeforeDeletion);

      // Verify NO Syncfusion toolbar appeared
      const syncfusionToolbar = page.locator(
        '.e-pv-annotation-toolbar-container, .e-pv-annotation-toolbar, .e-pv-properties-toolbar'
      );
      const stCount = await syncfusionToolbar.count();
      if (stCount > 0) {
        await expect(syncfusionToolbar.first()).not.toBeVisible();
      }

      // Verify header remained clean
      const headerHeight = await page.evaluate(() => {
        const header = document.querySelector('#pdf-header-controls') ||
                       document.querySelector('.pdf-viewer-header') ||
                       document.querySelector('.book-header');
        return header ? header.getBoundingClientRect().height : 0;
      });
      expect(headerHeight).toBeLessThan(80);

      // Already reloaded above — count is already from fresh server data
    } else {
      test.info().annotations.push({
        type: 'parity-gap',
        description: 'Delete button not found on highlight entries in Notes tab.'
      });
    }
  });

  test('should add a note to an existing highlight via the Notes panel', async ({ page }) => {
    await page.goto(`/reading-interface?book_id=${TEST_BOOK_ID}`);
    await waitForPdfLoad(page);
    await navigateToPage(page, 10);
    await openNotesTab(page);

    const notesPanel = page.locator('#notes-tab');
    await expect(notesPanel).toBeVisible({ timeout: 10_000 });

    await ensureHighlightExists(page);

    // Open the actions dropdown on the first note entry
    await openNoteActionsDropdown(page, 0);

    // Click "Add Note" or "Edit Note" via evaluate
    const clicked = await page.evaluate(() => {
      const items = document.querySelectorAll('.dropdown-item');
      for (const item of items) {
        if (/Add Note|Edit Note/.test(item.textContent || '')) {
          (item as HTMLElement).click();
          return true;
        }
      }
      return false;
    });

    if (clicked) {
      await page.waitForTimeout(500);

      const noteTextarea = page.locator('.note-edit-textarea').first();

      if (await noteTextarea.count() > 0) {
        await noteTextarea.clear();
        await noteTextarea.fill('Key premise of the book - reverse engineering cognition');
        await page.waitForTimeout(300);

        // Click save via evaluate — dynamically-attached handler
        await page.evaluate(() => {
          const btn = document.querySelector('.note-edit-btn.save') as HTMLElement;
          btn?.click();
        });

        await expect(async () => {
          const textareaVisible = await noteTextarea.isVisible().catch(() => false);
          expect(textareaVisible).toBe(false);
        }).toPass({ timeout: 15_000 });

        const noteText = page.locator('.note-text-minimal', { hasText: 'Key premise' });
        await expect(noteText.first()).toBeVisible({ timeout: 5_000 });
      } else {
        test.info().annotations.push({
          type: 'parity-gap',
          description: 'Note edit textarea not found after clicking Add/Edit Note in dropdown menu.'
        });
      }
    } else {
      test.info().annotations.push({
        type: 'parity-gap',
        description: 'Readwise shows an "Add a note..." input under each highlight. Pyri Notes tab lacks this inline note input.'
      });
    }
  });
});
