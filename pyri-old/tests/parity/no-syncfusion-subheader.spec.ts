import { test, expect } from '@playwright/test';
import { TEST_BOOK_ID, waitForPdfLoad, navigateToPage, selectTextOnPdf } from '../fixtures';

test.describe('No Syncfusion Annotation Sub-header', () => {
  test.beforeEach(async ({ page }) => {
    await page.goto(`/reading-interface?book_id=${TEST_BOOK_ID}`);
    await waitForPdfLoad(page);
  });

  test('should not show Syncfusion annotation sub-header after creating highlight', async ({ page }) => {
    // Navigate to page 10
    await navigateToPage(page, 10);

    // Assert: No Syncfusion annotation toolbar visible on page load
    const annotationToolbarSelectors = [
      '.e-pv-annotation-toolbar-container',
      '.e-pv-annotation-toolbar',
      '.e-pv-properties-toolbar',
      '.e-pv-comment-panel',
      '[class*="e-pv-annotation"]',
      '[class*="e-toolbar"][class*="annotation"]'
    ];

    for (const selector of annotationToolbarSelectors) {
      const el = page.locator(selector);
      const count = await el.count();
      if (count > 0) {
        await expect(el.first()).not.toBeVisible();
      }
    }

    // Create a highlight via text selection — Syncfusion auto-creates highlight
    await selectTextOnPdf(page);

    // CRITICAL: Verify NO Syncfusion annotation sub-header appeared after highlighting
    for (const selector of annotationToolbarSelectors) {
      const el = page.locator(selector);
      const count = await el.count();
      if (count > 0) {
        await expect(el.first()).not.toBeVisible();
      }
    }

    // Measure header height — should not have grown
    const headerHeight = await page.evaluate(() => {
      const header = document.querySelector('#pdf-header-controls') ||
                     document.querySelector('.pdf-viewer-header') ||
                     document.querySelector('.book-header');
      return header ? header.getBoundingClientRect().height : 0;
    });
    // Header should be compact (< 80px), not expanded with annotation toolbar (~120px+)
    expect(headerHeight).toBeLessThan(80);
  });

  test('should not show Syncfusion annotation sub-header on double-click of highlight', async ({ page }) => {
    // Navigate to page 10 where existing highlights should be
    await navigateToPage(page, 10);

    // Wait for highlights/annotations to render
    await page.waitForTimeout(2000);

    // Look for highlight elements (Syncfusion renders highlights on annotation canvases)
    const highlightElements = page.locator(
      '.e-pv-annotation-canvas, ' +
      '[class*="highlight"][class*="annotation"], ' +
      '.e-pv-text-layer [style*="background"]'
    );

    // If highlights exist, double-click one
    if (await highlightElements.count() > 0) {
      const firstHighlight = highlightElements.first();
      const highlightBounds = await firstHighlight.boundingBox();

      if (highlightBounds) {
        // Double-click on the highlight
        await page.mouse.dblclick(
          highlightBounds.x + highlightBounds.width / 2,
          highlightBounds.y + highlightBounds.height / 2
        );
        await page.waitForTimeout(1000);

        // CRITICAL: No Syncfusion toolbar should appear
        const annotationToolbar = page.locator(
          '.e-pv-annotation-toolbar-container, ' +
          '.e-pv-annotation-toolbar, ' +
          '.e-pv-properties-toolbar'
        );
        const toolbarCount = await annotationToolbar.count();
        if (toolbarCount > 0) {
          await expect(annotationToolbar.first()).not.toBeVisible();
        }
      }
    }

    // Final: header should remain compact with no extra toolbars
    const headerHeight = await page.evaluate(() => {
      const header = document.querySelector('#pdf-header-controls') ||
                     document.querySelector('.pdf-viewer-header') ||
                     document.querySelector('.book-header');
      return header ? header.getBoundingClientRect().height : 0;
    });
    expect(headerHeight).toBeLessThan(80);
  });
});
