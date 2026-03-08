# Dr. Wolf's UX Audit: Pyri PDF Reader vs. Readwise

**Date:** 2026-02-13
**Auditor:** Dr. Wolf (UX Review Persona)
**Subject:** Pyri PDF reading experience — first impressions after importing "Mental Models" by Philip Johnson-Laird
**Benchmark:** Readwise Reader (same book, same session)
**Screenshots:** `apps/web/docs/plans/ux-audit-screenshots/`

---

## Executive Summary

The Pyri PDF reader is **functional but not production-ready**. It loads and renders the PDF, but the reading experience has 6 critical gaps compared to Readwise that make it unusable for serious annotation work. The text is fuzzy, selection doesn't work in the browser, the table of contents shows only page ranges instead of chapter titles, and the library metadata is incomplete.

**Overall Score: 3/10** (Readwise baseline: 8/10)

---

## 1. Library Page — Book Card Quality

### Screenshot: `01-library-main.png`

| Aspect | Pyri | Readwise | Gap |
|--------|------|----------|-----|
| Cover image | Generic plant icon (no real cover) | Actual book cover extracted from PDF | **P0 Critical** |
| Author | "Unknown Author" | "Philip Johnson-Laird" | **P0 Critical** |
| Title | Truncated with "..." | Full title or smart truncation | P2 Minor |
| Progress indicator | "0% Complete" with bar | Similar | OK |

### Root Cause
When a PDF is uploaded, Pyri doesn't extract metadata from the PDF's `info` dictionary (which contains `Title`, `Author`, `Subject`, `Creator`). It also doesn't generate a cover image from the first page. The upload handler stores the file but falls back to "Unknown Author" and a generic icon.

### Fix Required
1. During PDF upload, call `PDFDocument.getMetadata()` to extract author/title from the PDF info dict
2. Render page 1 to a canvas and save as cover image (JPEG thumbnail)
3. Store extracted metadata in the `books` table

---

## 2. "Add New Item" Tab — Layout Broken

### Screenshot: `02-library-add-new-item.png`

| Aspect | Current | Expected |
|--------|---------|----------|
| Card layout | Two `col-md-4` cards with empty space on right | Two `col-md-6` cards filling full width |
| Visual balance | Looks like something is missing (Gutenberg was removed) | Two equal cards, centered and balanced |
| Card height | Short, lots of whitespace below | Taller cards or better vertical centering |

### Root Cause
The Gutenberg card was removed but the remaining two cards still use `col-md-4` (33% width each). With 3 → 2 cards, there's a visible 33% gap on the right side.

### Fix Required
Change both cards from `col-md-4` to `col-md-6` so they fill the row evenly.

---

## 3. Text Rendering Quality — Fuzzy vs. Sharp

### Screenshots: `03-pdf-reader-initial.png`, `06-pdf-page10.png`

| Aspect | Pyri | Readwise | Gap |
|--------|------|----------|-----|
| Text sharpness | Fuzzy/blurry on Retina displays | Crisp, pixel-perfect | **P0 Critical** |
| Zoom level | 228% (fit-to-width) | Automatic fit | OK |
| Text on page 10 | Readable but soft edges | Sharp serifs and clean baselines | **P0** |

### Root Cause (Technical)
The canvas renders at **1x resolution** regardless of the display's `devicePixelRatio` (DPR). On a Retina display (DPR=2), this means the canvas has half the pixels needed, and the browser upscales it — causing the fuzzy appearance.

**Current code** (`pdf-viewer-manager.js:270-274`):
```javascript
canvas.width = viewport.width;    // e.g., 1120px
canvas.height = viewport.height;
canvas.style.display = 'block';
```

**What it should be:**
```javascript
const dpr = window.devicePixelRatio || 1;
canvas.width = viewport.width * dpr;      // e.g., 2240px on Retina
canvas.height = viewport.height * dpr;
canvas.style.width = `${viewport.width}px`;   // CSS constrains display size
canvas.style.height = `${viewport.height}px`;
context.scale(dpr, dpr);                  // Scale drawing commands
```

This is the single biggest visual quality issue. Every PDF reader (Readwise, Chrome's built-in, Preview.app) does HiDPI rendering. Without it, the text will always look fuzzy.

---

## 4. Text Selection — Completely Broken

### Screenshot: `05-pdf-selection-attempt.png` (identical to `04` — no visible selection)

| Aspect | Pyri | Readwise | Gap |
|--------|------|----------|-----|
| Text selection | **Does not work** — no text can be selected | Smooth native selection with blue highlight | **P0 Blocker** |
| Selection toolbar | Never appears | Readwise shows highlight colors + note option | **P0 Blocker** |
| Highlight creation | Impossible (selection prerequisite broken) | Select → pick color → done | **P0 Blocker** |

### Root Cause (Technical)
Three compounding CSS issues prevent text selection:

1. **Opacity too low** (`reading-interface.css:4830`):
   ```css
   #book-content.pdf-viewer-mode .textLayer {
       opacity: 0.25;
   }
   ```
   While PDF.js default is `opacity: 0.25` for the text layer (text is invisible, only selection highlight shows), the PDF.js CDN stylesheet (`pdf_viewer.css`) that's loaded at line 129 of `pdf-viewer-manager.js` may be conflicting or not loading properly.

2. **PDF.js CDN CSS may override our styles**: The `pdf_viewer.css` from the CDN contains its own `.textLayer` rules. If those rules set `position: relative` or `height: 0`, they would break the overlay. Our inline styles (`position: absolute`, etc.) set at JS creation time should win, but CSS specificity issues could cause problems.

3. **The text layer works in Playwright headless but not in real Chrome**: The Playwright test script showed that text spans exist (count > 0) and `selectedText` returned content programmatically, but actual mouse-driven selection in a real browser fails. This suggests a z-index or pointer-events issue where the canvas is intercepting mouse events before they reach the text layer.

### Diagnostic Data (from Playwright audit):
```json
{
  "textLayerCount": 3,
  "textSpanCount": 149,
  "textLayerStyles": {
    "position": "relative",   // ← WRONG, should be "absolute"
    "height": "0px",          // ← WRONG, should match canvas height
    "opacity": "0.25",
    "pointerEvents": "auto"
  }
}
```

**The `position: relative` and `height: 0px` are the smoking gun.** Despite setting `position: absolute` in JavaScript (line 284), the computed style shows `relative` — meaning the CDN CSS or another rule is overriding it.

### Fix Required
1. Add `!important` to critical text layer CSS or increase specificity
2. Ensure text layer dimensions match canvas dimensions
3. Set `z-index` to place text layer above canvas
4. Verify the CDN CSS isn't fighting with our styles

---

## 5. Table of Contents — Shows Page Ranges, Not Chapters

### Screenshot: `04-pdf-toc-sidebar.png`

| Aspect | Pyri | Readwise | Gap |
|--------|------|----------|-----|
| TOC content | "Pages 1 - 10", "Pages 11 - 20", ... | Real chapter titles: "Preface", "1. Introduction", etc. | **P1 Major** |
| Navigation | Jumps to page range start | Jumps to exact chapter start | P1 |
| Hierarchy | Flat list | Nested chapters/sections | P2 |
| Search | "Search chapters" placeholder | Functional chapter search | P2 |

### Root Cause
The code at `pdf-viewer-manager.js:551` calls `pdfDoc.getOutline()` which returns the PDF's bookmark tree. For this particular PDF, `getOutline()` returns `null` or an empty array (the PDF lacks embedded bookmarks). The fallback (`_initOutline`, line 637-645) generates synthetic page ranges:

```javascript
// Fallback: generate page chunks
for (let start = 1; start <= this.totalPages; start += chunkSize) {
    html += `<div class="toc-item pdf-toc-item" data-page="${start}">
        <span class="toc-title">Pages ${start} - ${end}</span>
    </div>`;
}
```

### Fix Required
**Short-term:** Improve the fallback to extract text from the first line of each page and look for chapter-like headings (lines starting with numbers, "Chapter", "Part", or text in larger font sizes).

**Medium-term:** Use the AI service to analyze the PDF text and generate a proper chapter structure. This aligns with the consolidation rule — LLM-based extraction goes in `apps/ai/`.

---

## 6. Annotation Workflow — Readwise Comparison

Since text selection is broken, the entire annotation workflow is non-functional. Here's what Readwise offers that Pyri should match:

| Feature | Readwise | Pyri (Target) | Pyri (Current) |
|---------|----------|---------------|-----------------|
| Select text | Native browser selection | Same approach | **Broken** |
| Highlight colors | 4 colors (yellow, blue, green, red) | 4 colors (yellow, green, blue, pink) | Toolbar exists but unreachable |
| Quick note | Inline note after highlight | "Add Note" button in toolbar | Not testable |
| Ask AI | "Ghostreader" summarize/explain | "Ask Pyri" sends to chat | Not testable |
| Highlight list | Side panel with all highlights | Notes tab in right pane | Not testable |
| Click to delete | Click highlight → delete option | Click overlay → toolbar | Not testable |
| Export | Markdown, Notion, Obsidian | Not planned yet | N/A |

---

## 7. Additional UX Gaps

### 7a. Page Navigation
- The `< >` arrow buttons in the toolbar work but are small
- Page number input exists and works (`1 of 530`)
- Missing: keyboard shortcuts display (arrow keys, Page Up/Down)

### 7b. Zoom Controls
- Zoom dropdown works (228% default)
- Missing: pinch-to-zoom on trackpad
- Missing: Ctrl+scroll zoom

### 7c. Dark Mode
- Dark theme CSS exists but untested
- The PDF content itself doesn't invert (white pages on dark background looks jarring)

### 7d. Right Pane
- "Ask Pyri", "Notes", "Objectives" tabs exist
- Journey 2 reading objectives show correctly
- The right pane width feels cramped for the objectives text

---

## Priority-Ordered Fix List

| Priority | Issue | Effort | Impact |
|----------|-------|--------|--------|
| **P0-1** | HiDPI canvas rendering (fuzzy text) | 30 min | Transforms visual quality |
| **P0-2** | Text layer CSS fix (selection broken) | 1 hour | Unblocks all annotation features |
| **P0-3** | Library PDF metadata extraction (author, cover) | 2 hours | Professional library appearance |
| **P1-1** | TOC chapter extraction fallback | 2 hours | Navigable long documents |
| **P1-2** | Add New Item layout (col-md-4 → col-md-6) | 5 min | Visual polish |
| **P2-1** | Keyboard shortcut hints | 30 min | Discoverability |
| **P2-2** | Dark mode PDF rendering | 1 hour | Theme consistency |

---

## Conclusion

The PDF reader has a solid **architectural foundation** — PDF.js integration, three-pane layout, toolbar, page navigation, and the highlight/chat infrastructure code is in place. But the two critical rendering issues (fuzzy text + broken selection) make the current experience feel broken. Fixing P0-1 and P0-2 alone would transform this from "prototype" to "usable beta."

The library metadata issue (P0-3) is important for first impressions — users see "Unknown Author" before they even open the book, which undermines confidence in the product.

**Recommended next step:** Fix P0-1 (HiDPI) and P0-2 (text selection) first, then retest. These two changes will make 80% of the remaining features work correctly.
