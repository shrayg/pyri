import { test, expect } from '@playwright/test';
import { TEST_BOOK_ID, waitForPdfLoad, navigateToPage, selectTextOnPdf } from '../fixtures';

test.describe('Highlight Click Behavior', () => {
  test.beforeEach(async ({ page }) => {
    await page.goto(`/reading-interface?book_id=${TEST_BOOK_ID}`);
    await waitForPdfLoad(page);

    // Navigate to page 10 where highlights exist
    await navigateToPage(page, 10);

    // Wait for highlights/annotations to render
    await page.waitForTimeout(2000);
  });

  test('should handle single-click on highlight without showing Syncfusion toolbar', async ({ page }) => {
    // Ensure we have highlights on this page
    const hasHighlights = await page.evaluate(() => {
      const canvases = document.querySelectorAll('[id*="annotationCanvas"], [id*="blendAnnotations"]');
      const entries = document.querySelectorAll('#notes-list .note-item-minimal');
      return canvases.length > 0 || entries.length > 0;
    });

    if (!hasHighlights) {
      // Create a highlight first via text selection (auto-created by Syncfusion)
      await selectTextOnPdf(page);
    }

    // Get the position of a highlight on the canvas
    const highlightPos = await page.evaluate(() => {
      const pageContainers = document.querySelectorAll('.e-pv-page-container, [id^="page_"]');
      for (const container of pageContainers) {
        const canvas = container.querySelector('[id*="annotationCanvas"], [id*="blendAnnotations"]');
        if (canvas) {
          const rect = canvas.getBoundingClientRect();
          if (rect.width > 0 && rect.height > 0) {
            return { x: rect.x + rect.width / 2, y: rect.y + rect.height / 2 };
          }
        }
      }
      return null;
    });

    if (highlightPos) {
      // Single-click on the highlight area
      await page.mouse.click(highlightPos.x, highlightPos.y);
      await page.waitForTimeout(1000);

      // CRITICAL: No Syncfusion annotation toolbar should appear
      const annotationToolbar = page.locator(
        '.e-pv-annotation-toolbar-container, ' +
        '.e-pv-annotation-toolbar, ' +
        '.e-pv-properties-toolbar'
      );
      const toolbarCount = await annotationToolbar.count();
      if (toolbarCount > 0) {
        await expect(annotationToolbar.first()).not.toBeVisible();
      }

      // Verify header is still compact
      const headerHeight = await page.evaluate(() => {
        const header = document.querySelector('#pdf-header-controls') ||
                       document.querySelector('.pdf-viewer-header') ||
                       document.querySelector('.book-header');
        return header ? header.getBoundingClientRect().height : 0;
      });
      expect(headerHeight).toBeLessThan(80);
    }
  });

  test('should handle double-click on highlight without showing Syncfusion toolbar', async ({ page }) => {
    // Wait for any annotation canvases
    await page.waitForTimeout(2000);

    const highlightPos = await page.evaluate(() => {
      const pageContainers = document.querySelectorAll('.e-pv-page-container, [id^="page_"]');
      for (const container of pageContainers) {
        const canvas = container.querySelector('[id*="annotationCanvas"], [id*="blendAnnotations"]');
        if (canvas) {
          const rect = canvas.getBoundingClientRect();
          if (rect.width > 0 && rect.height > 0) {
            return { x: rect.x + rect.width / 2, y: rect.y + rect.height / 2 };
          }
        }
      }
      return null;
    });

    if (highlightPos) {
      // DOUBLE-click on the highlight (this is the known regression trigger)
      await page.mouse.dblclick(highlightPos.x, highlightPos.y);
      await page.waitForTimeout(1500);

      // CRITICAL ASSERTION: No Syncfusion annotation editing toolbar should appear
      const annotationToolbar = page.locator(
        '.e-pv-annotation-toolbar-container, ' +
        '.e-pv-annotation-toolbar, ' +
        '.e-pv-properties-toolbar, ' +
        '.e-pv-comment-panel'
      );

      const toolbarCount = await annotationToolbar.count();
      if (toolbarCount > 0) {
        for (let i = 0; i < toolbarCount; i++) {
          await expect(annotationToolbar.nth(i)).not.toBeVisible();
        }
      }

      // Header must remain compact
      const headerHeight = await page.evaluate(() => {
        const header = document.querySelector('#pdf-header-controls') ||
                       document.querySelector('.pdf-viewer-header') ||
                       document.querySelector('.book-header');
        return header ? header.getBoundingClientRect().height : 0;
      });
      expect(headerHeight).toBeLessThan(80);

      // Click elsewhere to deselect
      await page.mouse.click(50, 400);
      await page.waitForTimeout(500);

      // UI should return to default reading state
      const anyPopup = page.locator(
        '.highlight-popup, .annotation-popup, [class*="selection-menu"]:visible'
      );
      const popupCount = await anyPopup.count();
      if (popupCount > 0) {
        for (let i = 0; i < popupCount; i++) {
          await expect(anyPopup.nth(i)).not.toBeVisible();
        }
      }
    }
  });
});
