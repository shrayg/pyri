# Plan: PDF Reading in Pyri

**Author:** Claude Code (Research + Planning Session)
**Date:** 2026-02-13
**Status:** APPROVED (Momus Round 5 — avg 9.4/10: Clarity 9, Verifiability 9, Completeness 9, Big Picture 10, Feedback Response 10)
**Target:** Days 1-2 (weekend): PDF viewer + navigation + zoom. Days 3-5: Highlights + marks + chat integration. Track 2 (OCR) follows.

---

## 1. Context

The study plan for computational cognitive science includes papers and books that only exist as PDFs (J-L 1994 paper, Marr "Vision", Kintsch, Oaksford & Chater, Chung spectral graph theory).

### 1.1 Existing PDF Infrastructure in Pyri (To Be Replaced)

Pyri has an existing PDF pipeline via `PdfParser.php` (`apps/web/components/parsers/PdfParser.php`) using the `smalot/pdfparser` library. It extracts text, splits into chapters, and stores in `book_content` as HTML — the same flow as EPUBs.

**This pipeline is inadequate and will be replaced:**
- Text extraction loses all visual formatting (layout, images, math, tables)
- Output is plain text wrapped in HTML — nothing like the original PDF
- Image-based/scanned PDFs produce empty output
- Quality is too low for academic papers with formulas, tables, and figures

**Key existing infrastructure we DO keep:**
- `highlights` table — already has `page_number`, `chapter_number`, `character_start`, `character_end`, `before_text`, `after_text` columns (`apps/web/migrations/20250826062826_separate_highlights_from_notes.php`)
- `user_events` table — already has event ENUM types for `highlight`, `mark`, `session_start`, `session_end`, etc. (`apps/web/migrations/20260211100000_create_user_events_table.php`)
- `reading-interface.html` — existing CDN-based script loading pattern, `ReadingInterface` class in `reading-interface-modular.js`
- Book upload/library flow — books are already stored and served; we just need a new endpoint to serve the raw PDF file

### 1.2 What This Plan Adds

Track 1 **replaces** the existing PDF rendering with a PDF.js-based in-browser viewer, so users see the actual PDF document with all its visual formatting. All existing Pyri features (highlights, marks, Ask Pyri chat, events) work on the PDF view.

Track 2 **replaces** `smalot/pdfparser` text extraction with high-quality DeepSeek-OCR API output, providing markdown with preserved layout, math formulas, and tables — used for "Reading Mode" (reflowable text), search, and chat context.

**Goal:** Add visual PDF reading to Pyri with highlighting, marks, and future server-side OCR extraction.

**Constraint:** No GPU available. Budget-conscious (startup). Must be usable this weekend.

---

## 2. Architecture Decision: Two Tracks

### Track 1: Client-Side PDF Rendering (Days 1-5)

Add a PDF.js-based viewer as an alternative rendering mode in the reading interface. When a user opens a PDF book, Pyri detects the format and renders the original PDF visually (instead of the extracted-text HTML chapters). All existing features (highlights, marks, Ask Pyri, events) work on the PDF view.

**This replaces the current `smalot/pdfparser` → HTML rendering for PDFs.**

### Track 2: Server-Side OCR Extraction (Next Week+)

Replace `smalot/pdfparser` text extraction with DeepSeek-OCR API. Provides "Reading Mode" (reflowable markdown with layout, math, tables) alongside the original PDF. Handles scanned/image PDFs that Track 1 can't highlight.

**Why two tracks:**
- Track 1 adds visual fidelity to an already-working pipeline
- Track 2 upgrades extraction quality for search, chat, and mobile reflow
- They compose well: user can toggle between "Original PDF" and "Reading Mode" (OCR-extracted markdown)

---

## 3. Track 1: PDF.js Viewer (Days 1-5)

### 3.1 Technology Choice

**PDF.js v5.4.624** (Mozilla) — the clear winner:
- 51,400+ GitHub stars, Apache 2.0 license
- Used by Firefox, Dropbox, Slack, LinkedIn Learning
- Text selection, search, zoom, page navigation out of the box
- Mobile-friendly
- Latest stable: v5.4.624 (Feb 2026) on [jsDelivr](https://www.jsdelivr.com/package/npm/pdfjs-dist)

**RESOLVED — PDF.js Annotation API is Insufficient for Programmatic Use.**

Research confirmed ([GitHub issue #14975](https://github.com/mozilla/pdf.js/issues/14975), closed as "not planned"):
1. **No public API** for programmatic highlight creation — `AnnotationEditorLayer` has no `addAnnotation()` method
2. **Serialization doesn't restore rendering** — annotations can be stored in `annotationStorage` but don't render when loaded programmatically ([Discussion #17649](https://github.com/mozilla/pdf.js/discussions/17649), [Discussion #18962](https://github.com/mozilla/pdf.js/discussions/18962))
3. **User-created annotations only** — the built-in editor is interactive-only, not programmable

**Decision: Custom DOM Overlay Approach** (same as react-pdf-highlighter and all production implementations):

1. **Capture**: On text selection, use `window.getSelection().getRangeAt(0).getClientRects()` to get screen coordinates, then `viewport.convertToPdfPoint()` to convert to PDF coordinates
2. **Store**: Save as JSON array of `{page, x1, y1, x2, y2}` rects in PDF coordinate space (zoom-independent)
3. **Restore**: On page render, convert stored PDF coordinates back to viewport coordinates via `viewport.convertToViewportRectangle()`, create positioned `<div>` overlays

This approach is proven, zoom-independent (stores in PDF coordinate space), and requires no PDF.js internal API access.

### 3.2 Loading PDF.js (CDN — No npm)

**Pyri's frontend does NOT use npm.** All JS is loaded via CDN `<script>` tags (Bootstrap, SimpleBar, Iconify, SuperAgent, Socket.io) or local vendored files. The single ES module entry point is `reading-interface-modular.js`.

**Decision:** Use dynamic `import()` inside the new `PdfViewerManager` class so PDF.js is only loaded when a PDF book is opened — not for every EPUB.

```js
// Inside pdf-viewer-manager.js
const pdfjsLib = await import('https://cdn.jsdelivr.net/npm/pdfjs-dist@5.4.624/build/pdf.min.mjs');
pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdn.jsdelivr.net/npm/pdfjs-dist@5.4.624/build/pdf.worker.min.mjs';
```

**CSS:** PDF.js requires `pdf_viewer.css` for text layer and annotation layer styling. Load dynamically:
```js
const link = document.createElement('link');
link.rel = 'stylesheet';
link.href = 'https://cdn.jsdelivr.net/npm/pdfjs-dist@5.4.624/web/pdf_viewer.css';
document.head.appendChild(link);
```

### 3.3 Format-Aware Routing

The reading interface currently assumes all books render as HTML chapters. For PDFs, we need to detect the format and swap in the PDF.js viewer.

**Key file:** `apps/web/s3/assets/js/reading-interface-modular.js` — the `ReadingInterface` class.

**Confirmed:** The `books` table already has `format ENUM('epub','pdf','txt','article','mobi','azw3')` and `get_book_info` already returns `format` in the API response. No migration needed for format detection.

**Exact Branching Point in init() Flow:**

The current `init()` flow in `reading-interface-modular.js` runs:
1. **Lines 108-142:** Initialize managers (`eventManager`, `uiManager`, `selectionHandleManager`, `marksManager`, Journey 2 components), bind non-scroll events
2. **Lines 147-154:** `Promise.all([loadBookInfo(), loadUserProfile(), loadTableOfContents(), loadAnchorMap(), loadNotes(), loadProgressData()])` — parallel data load. After this resolves, `this.bookInfo.format` is available.
3. **Lines 158-163:** `objectivesManager.initialize()` (non-blocking), `uiManager.initializeThemeControls()`
4. **Lines 166-175:** Navigate to content — calls into `chapterManager.loadChapterContent()` which fetches and injects HTML chapters

The PDF branch must go **after line 154** (when `bookInfo.format` is available from the resolved Promise.all) and **before line 166** (which triggers the chapter-based HTML rendering pipeline).

**Modified init() — insert after the Promise.all data load completes:**

**Init timing issue:** `selectionHandleManager.init()` (line 124) and `marksManager.initialize()` (line 127) currently run BEFORE the `Promise.all` on line 147, so `isPdfMode` is not yet known. Solution: move both calls into the EPUB branch below (they are only needed for HTML chapter content). In the PDF branch, `PdfViewerManager` handles its own selection and mark logic.

```js
// After parallel data load completes (after loadBookInfo, loadNotes, etc.):
if (this.bookInfo.format === 'pdf') {
    this.isPdfMode = true;
    // NOTE: selectionHandleManager.init() and marksManager.initialize()
    // must be MOVED here from pre-Promise.all — skip them in PDF mode.
    // They bind DOM events for HTML chapter content that doesn't exist in PDF mode.
    const { PdfViewerManager } = await import('./pdf-viewer-manager.js');
    this.pdfViewer = new PdfViewerManager(this);
    await this.pdfViewer.init();
    // PdfViewerManager.init() is responsible for:
    //   1. Rendering the PDF into #book-content
    //   2. Extracting text from first visible pages via page.getTextContent()
    //   3. Calling this.initializeJourney2Session() with extracted text
    //   4. Setting up page-based progress tracking
    //   5. Binding PDF-specific scroll/selection/keyboard events
    return; // Exit init() early — PdfViewerManager handles the rest
} else {
    // EPUB/HTML chapter rendering (unchanged)
    // Move selectionHandleManager.init() and marksManager.initialize() here
    this.selectionHandleManager.init();
    this.marksManager.initialize();
    this.navigateToContent();
    // ... rest of existing init flow
}
```

**New file: `apps/web/s3/assets/js/pdf-viewer-manager.js`**

Responsibilities:
- Dynamically import PDF.js v5.4.624 from CDN
- Fetch raw PDF binary via authenticated `fetch()` (see 3.4)
- Render PDF into `#book-content` container with `.pdf-viewer-mode` CSS class
- Handle page navigation, zoom, scroll
- Provide text extraction via `page.getTextContent()` for Journey 2 and Ask Pyri
- Wire up highlight creation/saving using DOM overlay approach (see 3.1)
- Wire up Mark button (press M) using page-based positioning
- Log events to `user_events` via existing event API

### 3.4 Backend: Serve Raw PDF Files

The current reading interface API serves extracted HTML chapters. For PDF.js, we need to serve the **raw PDF binary file**.

**New API endpoint:**

| Endpoint | Method | Response | File |
|----------|--------|----------|------|
| `/api/reading-interface---?action=serve_pdf&book_id=N` | GET | Raw PDF file (Content-Type: application/pdf) | `apps/web/api/reading-interface---.php` (add new case) |

**Implementation:** Add `case 'serve_pdf':` to the action switch in `reading-interface---.php`. Read `$book['file_path']`, construct full path, set `Content-Type: application/pdf` + `Content-Disposition: inline`, call `readfile()`. The `$book` variable is already loaded at line 58 with all columns. Auth check already happens at the top of the file.

**CRITICAL — Fetching the PDF Binary (Not via OpenAPI Client):**

The OpenAPI-generated `pyri-api-client-bundle.js` hardcodes `returnType: ReadingInterfaceGet200Response` which JSON-parses all responses. It **cannot** fetch raw PDF binary data.

**Solution: Use raw `fetch()` with manual JWT header:**

```js
// In PdfViewerManager
async fetchPdfBinary(bookId) {
    const token = localStorage.getItem('auth_token');
    const response = await fetch(
        `/api/reading-interface---?action=serve_pdf&book_id=${bookId}`,
        {
            headers: {
                'Authorization': `Bearer ${token}`,
                'User-Agent': 'Puppeteer'  // Required by auth check
            }
        }
    );
    if (!response.ok) throw new Error(`PDF fetch failed: ${response.status}`);
    return await response.arrayBuffer();
}

// Then pass to PDF.js:
const pdfData = await this.fetchPdfBinary(this.readingInterface.bookId);
const pdf = await pdfjsLib.getDocument({ data: pdfData }).promise;
```

**Note on `.htaccess`:** The rule `RewriteRule ^books/ - [F,L]` blocks direct access to the `books/` directory. This is correct — PDFs must be served through the authenticated API endpoint, never via direct URL.

### 3.4.1 Full API Integration Spec

Every API interaction for PDF mode, with exact request/response format and backend gotchas.

**Common context:** `reading-interface---.php` sets `Content-Type: application/json` on line 8, authenticates via JWT on line 20, validates book access on lines 42-58, loads `$book` (all columns including `file_path`, `format`) on line 58, then enters a `switch ($action)` on line 70.

---

**API 1: Serve PDF Binary** (`NEW` — add case before `default:` at line 308)

```
GET /api/reading-interface---?action=serve_pdf&book_id=123
Authorization: Bearer {token}
```

```php
case 'serve_pdf':
    if ($book['format'] !== 'pdf') {
        throw new Exception('Book is not a PDF');
    }
    $fullPath = BOOKS_BASE_DIR . '/' . $book['file_path'];
    if (!file_exists($fullPath)) {
        throw new Exception('PDF file not found on disk');
    }
    // Override JSON Content-Type set on line 8
    header('Content-Type: application/pdf');
    header('Content-Length: ' . filesize($fullPath));
    header('Content-Disposition: inline; filename="' . basename($book['file_path']) . '"');
    readfile($fullPath);
    exit; // CRITICAL: prevents echo json_encode($response) at end of file
```

Response: Raw PDF binary stream. No JSON wrapper.

---

**API 2: Save PDF Highlight** (`MODIFY` existing `save_note` action, line 213)

The existing `saveNote()` function (line 929) has two gotchas for PDF highlights:

**Gotcha 1 — `chapter_number` NOT NULL constraint:** The highlights table requires `chapter_number INT NOT NULL`. The overlap detection query (lines 967-982) also uses `chapter_number`. **Decision: Set `chapter_number = page_number` for PDF highlights.** This satisfies the NOT NULL constraint and makes overlap detection scope per-page (reasonable behavior). **Backend guard** (add to `saveNote()` after line 940): `$chapterNumber = $chapterNumber ?? $pageNumber;` — ensures that even if the frontend forgets to copy `page_number` to `chapter_number`, the INSERT won't fail with a NOT NULL violation.

**Gotcha 2 — Overlap detection uses character positions:** Lines 967-982 query `WHERE character_start < ? AND character_end > ?`. For PDF highlights, `character_start`/`character_end` are null (we use `pdf_highlight_rects` instead). **Decision: Skip overlap detection when `pdf_highlight_rects` is present.** Add guard:

```php
// Line ~962: Add guard before overlap detection block
if ($characterStart !== null && $characterEnd !== null && $chapterNumber !== null) {
    // Existing overlap detection (unchanged)
}
// PDF highlights with pdf_highlight_rects skip this block entirely
```

Request (PDF highlight):
```json
POST /api/reading-interface---?action=save_note
{
    "book_id": 123,
    "selected_text": "highlighted text from PDF",
    "highlight_color": "yellow",
    "chapter_number": 5,
    "page_number": 5,
    "character_start": null,
    "character_end": null,
    "before_text": null,
    "after_text": null,
    "pdf_highlight_rects": [
        {"page": 5, "x1": 72.5, "y1": 680.2, "x2": 520.1, "y2": 695.8},
        {"page": 5, "x1": 72.5, "y1": 660.0, "x2": 340.3, "y2": 675.6}
    ],
    "content": ""
}
```

Modify INSERT (line 1062) to include `pdf_highlight_rects`:
```sql
INSERT INTO highlights (
    user_id, book_id, selected_text, highlight_color,
    chapter_number, page_number, character_start, character_end,
    before_text, after_text, pdf_highlight_rects, created_at
) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
```

Response (unchanged format):
```json
{"success": true, "data": {"highlight_id": 789, "note_id": null, "message": "Note saved successfully"}}
```

---

**API 3: Update PDF Highlight** (`MODIFY` existing `update_highlight` action, line 223)

The existing `updateHighlight()` function (line 1576) validates:
```php
if ($selectedText === null || $chapterNumber === null ||
    $characterStart === null || $characterEnd === null) {
    throw new Exception('Selected text, chapter number, and character positions are required');
}
```

**For PDF highlights, this validation will throw.** Modify to accept either character positions OR pdf_highlight_rects:

```php
$pdfHighlightRects = $highlightData['pdf_highlight_rects'] ?? null;

if ($pdfHighlightRects !== null) {
    // PDF mode: require selected_text and page_number only
    if ($selectedText === null) {
        throw new Exception('Selected text is required');
    }
    $chapterNumber = $highlightData['page_number'] ?? $chapterNumber; // page = chapter
} else {
    // EPUB mode: existing validation (unchanged)
    if ($selectedText === null || $chapterNumber === null ||
        $characterStart === null || $characterEnd === null) {
        throw new Exception('Selected text, chapter number, and character positions are required');
    }
}
```

Modify UPDATE (line 1634) to include `pdf_highlight_rects`:
```sql
UPDATE highlights
SET selected_text = ?, highlight_color = ?, chapter_number = ?,
    character_start = ?, character_end = ?, before_text = ?, after_text = ?,
    pdf_highlight_rects = ?
WHERE id = ? AND user_id = ? AND book_id = ?
```

---

**API 4: Get Highlights for Book** (`MODIFY` existing `get_notes` action, line 209)

Modify `getBookNotes()` SELECT (line 850) to include `pdf_highlight_rects`:
```sql
SELECT
    h.id as highlight_id, h.selected_text, h.highlight_color,
    h.character_start, h.character_end, h.before_text, h.after_text,
    h.chapter_number, h.page_number, h.pdf_highlight_rects, -- NEW column
    h.created_at, h.updated_at,
    un.id as id, un.note_text, un.note_type, un.page_number as note_page,
    un.is_private, bc.chapter_title
FROM highlights h
LEFT JOIN user_notes un ON h.id = un.highlight_id
LEFT JOIN book_content bc ON h.book_id = bc.book_id AND h.chapter_number = bc.chapter_number
WHERE h.user_id = ? AND h.book_id = ?
ORDER BY h.created_at DESC
```

Frontend filtering: `PdfViewerManager` filters highlights where `pdf_highlight_rects !== null` and renders DOM overlays. `NotesManager` handles the rest (EPUB highlights with character positions).

**OpenAPI Client Decision:** PDF highlight CRUD (`save_note`, `update_highlight`, `get_notes`) will use **raw `fetch()` with manual JWT headers** for PDF mode, NOT the generated `pyri-api-client-bundle.js`. Reason: the OpenAPI schema in `apps/web/openapi/` does not include `pdf_highlight_rects`, and updating the schema + regenerating the client bundle (`npm run build-client`) adds unnecessary coupling for a new field. `PdfViewerManager` will have its own `apiCall()` helper that wraps `fetch()` with auth headers. The existing `NotesManager` continues using the OpenAPI client for EPUB highlights — no changes needed there.

### 3.5 Database Migrations and Backend Changes

**Migration 1: Extend `user_events` ENUM for PDF events**

```sql
ALTER TABLE user_events MODIFY event_type ENUM(
    'highlight','mark','chat_message','session_start','session_end',
    'scroll_position','objective_set','lattice_update','heartbeat_correction',
    'pdf_page_view','pdf_zoom'
) NOT NULL;
```

**Migration file:** `apps/web/migrations/20260213_add_pdf_event_types.php`

**CRITICAL — Also update `event_logger.php` allowlist:**

The file `apps/web/api/shared/event_logger.php` (lines 32-42) has a **hardcoded PHP array** that validates event types. If only the DB ENUM is updated but the PHP allowlist is not, new PDF events will be **rejected with an error log** (`"Invalid event type: pdf_page_view"`).

```php
// apps/web/api/shared/event_logger.php — add to $allowedEventTypes array (line 32-42):
$allowedEventTypes = [
    'highlight',
    'mark',
    'chat_message',
    'session_start',
    'session_end',
    'scroll_position',
    'objective_set',
    'lattice_update',
    'heartbeat_correction',
    'pdf_page_view',      // NEW
    'pdf_zoom'            // NEW
];
```

**Migration 2: Add `pdf_highlight_rects` to highlights table**

The `highlights` table already has `page_number INT NULL`. For PDF.js highlights, we additionally need the visual bounding rectangles in PDF coordinate space to re-render highlights at exact positions across zoom levels:

```sql
ALTER TABLE highlights ADD COLUMN pdf_highlight_rects JSON NULL
    COMMENT 'PDF coordinate rects [{page, x1, y1, x2, y2}, ...] for DOM overlay rendering'
    AFTER before_text;
```

**Migration file:** `apps/web/migrations/20260213_add_pdf_highlight_rects_to_highlights.php`

**Backend API changes:** See Section 3.4.1 for full request/response spec covering all 4 API interactions (`serve_pdf`, `save_note`, `update_highlight`, `get_notes`) with exact SQL modifications, validation changes, and gotcha resolution.

### 3.6 PDF Mode Behavior Matrix

Every module in the ReadingInterface must have explicit PDF mode behavior. The `this.isPdfMode` flag (set in `init()` from `bookInfo.format === 'pdf'`) controls routing.

**REPLACED / DISABLED (2 modules):**

| Module | File | Current Role | PDF Mode |
|--------|------|-------------|----------|
| **ChapterManager** | `ChapterManager.js` | Fetches HTML chapters, injects into DOM, infinite scroll | **REPLACED** by `PdfViewerManager`. Not initialized in PDF mode. |
| **SelectionHandleManager** | `SelectionHandleManager.js` | Drag handles on highlight spans, character position recalculation | **DISABLED**. Skip `init()` call when `isPdfMode`. Highlight resizing not supported in PDF mode v1. |

**MODIFIED (10 modules):**

| Module | File | What Changes | How |
|--------|------|-------------|-----|
| **NotesManager** | `NotesManager.js` | In-content highlight rendering replaced by DOM overlays; right-pane note list/modal/editing works as-is | `PdfViewerManager` handles highlight creation/restoration via DOM overlays. NotesManager still manages note CRUD, note list rendering, and floating notes in right pane. |
| **UIManager** | `UIManager.js` | `applyContentStyles()` must not style PDF.js elements | Add `if (this.readingInterface.isPdfMode) return;` guard in `applyContentStyles()` |
| **TOCManager** | `TOCManager.js` | Navigation targets pages not chapters; active tracking uses PDF.js page | Rewire `navigateToChapter()` → `pdfViewer.goToPage()`. Active detection via PDF.js `pagechanging` event |
| **ProgressTracker** | `ProgressTracker.js` | Word counts from server metadata, page-based progress, page-based position save/restore | Page progress = `currentPage / totalPages`. Reading position = `{page, scrollOffset}`. Word counts from server (or estimate ~250 words/page) |
| **EventManager** | `EventManager.js` | Selection events use PDF.js text layer; scroll events use PDF.js page change | PDF branch in `handleTextSelection()`: get selection from PDF.js text layer. Scroll: use `pagechanging` event instead of raw scroll |
| **SearchManager** | `SearchManager.js` | Result navigation uses PDF.js findController | Server-side search API works as-is. Navigation: `pdfViewer.findController.executeCommand('find', {query})` or navigate to page + scroll |
| **MarksManager** | `MarksManager.js` | Mark position is page-based, not paragraph-based | Press M → capture `{page_number, viewport_y_position}` instead of `{chapter_number, paragraph_index}` |
| **ThoughtCaptureManager** | `ThoughtCaptureManager.js` | Indicator positioning uses PDF annotation layer coordinates | Anchor to page margin at vertical position instead of highlight span bounding rect |
| **Journey2SessionManager** | `Journey2SessionManager.js` | Receives text from PDF.js extraction, not DOM innerText | `PdfViewerManager` provides text via `page.getTextContent()` API. Send concatenated page text to session prepare |
| **SelectionPopup** | `SelectionPopup.js` | Positioning must work with PDF.js text layer selection | `getBoundingClientRect()` from native selection should work on PDF.js text layer divs — verify during implementation |

**WORKS AS-IS (7 modules):**

| Module | File | Why No Change |
|--------|------|--------------|
| **ObjectivesManager** | `ObjectivesManager.js` | Renders in right pane, no `#book-content` dependency |
| **AudioNotificationManager** | `AudioNotificationManager.js` | Pure Web Audio API, no DOM dependency |
| **AskPyriTab** | `AskPyriTab.js` | Chat UI in right pane, context comes from session manager |
| **NotesTab** | `NotesTab.js` | Journey 2 notes in right pane, localStorage-based |
| **SessionSummaryModal** | `SessionSummaryModal.js` | Bootstrap modal, no content dependency |
| **AppleRingsComponent** | `AppleRingsComponent.js` | Canvas rendering, receives pre-calculated percentages |
| **PyriChat** | `pyri-chat.js` | Inactive when `PYRI_JOURNEY2_UI = true` |

#### 3.6.1 CSS Isolation for PDF Mode

The `#book-content` container has text-centric CSS (`reading-interface.css` lines 834-861) that conflicts with PDF.js canvas rendering:
- `max-width: 900px` — constrains PDF canvas
- `padding: 2rem` — adds unwanted margins
- `line-height: 1.6`, `font-size: 18px` — irrelevant for canvas
- Child selectors for `p`, `img`, `blockquote` — would style PDF.js internals

**Solution:** `PdfViewerManager.init()` adds `.pdf-viewer-mode` class to `#book-content`:

```css
/* Add to reading-interface.css */
#book-content.pdf-viewer-mode {
    max-width: 100% !important;
    padding: 0 !important;
    line-height: normal !important;
    font-size: inherit !important;
}

#book-content.pdf-viewer-mode .page {
    margin: 0 auto 10px auto;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
}
```

### 3.7 Implementation Plan (Revised Timeline)

**Days 1-2 (Weekend): MVP — PDF Viewer + Navigation**

| Task | Detail | Files |
|------|--------|-------|
| Create `PdfViewerManager` | New ES module. Dynamic import PDF.js v5.4.624 from CDN. Load `pdf_viewer.css`. | `apps/web/s3/assets/js/pdf-viewer-manager.js` (new) |
| Format-aware routing | In `ReadingInterface.init()`, after `loadBookInfo()` resolves, check `bookInfo.format === 'pdf'` → set `isPdfMode`, load `PdfViewerManager`, return early | `reading-interface-modular.js` |
| CSS isolation | Add `.pdf-viewer-mode` class and overrides | `reading-interface.css` |
| Serve raw PDF endpoint | New `case 'serve_pdf':` in API, serve via `readfile()` with auth | `reading-interface---.php` |
| Fetch PDF binary | Raw `fetch()` with JWT header → `ArrayBuffer` → `pdfjsLib.getDocument({data})` | `pdf-viewer-manager.js` |
| Render PDF pages | Render pages with canvas + text layer into `#book-content.pdf-viewer-mode` | `pdf-viewer-manager.js` |
| Page navigation | Page up/down, zoom controls, scroll between pages, keyboard arrows | `pdf-viewer-manager.js` |
| TOC sidebar | Extract PDF outline via `pdf.getOutline()`, wire to `TOCManager` with page-based navigation | `pdf-viewer-manager.js`, `TOCManager.js` |
| Disable incompatible modules | Skip `selectionHandleManager.init()`, guard `uiManager.applyContentStyles()`, skip `chapterManager` | `reading-interface-modular.js` |
| Page-based progress | Simple `currentPage / totalPages` progress bar and Apple Rings. Save current page number to progress API on page change (basic position persistence). | `pdf-viewer-manager.js`, `ProgressTracker.js` |

**Days 3-4: Highlights + Marks + Persistence**

| Task | Detail | Files |
|------|--------|-------|
| Run database migrations | Add PDF event types to ENUM, add `pdf_highlight_rects` to highlights, **update event_logger.php allowlist** | Migration files, `event_logger.php` |
| DOM overlay highlights — capture | On text selection in PDF text layer → get client rects → convert to PDF coordinates via `viewport.convertToPdfPoint()` → save to API with `pdf_highlight_rects` JSON | `pdf-viewer-manager.js` |
| DOM overlay highlights — restore | On page render → GET highlights for book → filter by page → convert PDF coords to viewport via `viewport.convertToViewportRectangle()` → create positioned `<div>` overlays | `pdf-viewer-manager.js` |
| Update highlights API backend | Add `pdf_highlight_rects` to `getBookNotes()` SELECT, `saveNote()` INSERT, `updateHighlight()` UPDATE | `reading-interface---.php` |
| Mark button for PDF | Press M → capture `{page_number, viewport_y}` → POST to marks API | `pdf-viewer-manager.js`, `MarksManager.js` |
| Event logging | Log `pdf_page_view`, `pdf_zoom` via event API | `pdf-viewer-manager.js` |

**Day 5: Chat Integration + Polish**

| Task | Detail | Files |
|------|--------|-------|
| PDF text extraction | Use `page.getTextContent()` to extract current page text | `pdf-viewer-manager.js` |
| Journey 2 session | Send extracted page text to `Journey2SessionManager.prepareSession()` | `pdf-viewer-manager.js`, `Journey2SessionManager.js` |
| Ask Pyri context | Chat sidebar sends current page text as context | `pdf-viewer-manager.js`, `AskPyriTab.js` |
| Search integration | Wire `SearchManager` result navigation to PDF page navigation | `SearchManager.js` |
| Reading position save/restore (enhanced) | Upgrade Days 1-2 page-only save to include `{page, scrollOffset}` for sub-page precision. Restore exact scroll position within page on reopen. | `pdf-viewer-manager.js`, `ProgressTracker.js` |

### 3.8 Risk Assessment

**Frontend Risks:**

| Risk | Severity | Likelihood | Mitigation |
|------|----------|-----------|------------|
| PDF.js text layer selection coordinates don't align with `SelectionPopup` positioning | Medium | Medium | Verify `getBoundingClientRect()` on PDF.js text layer divs during Day 1. Fallback: position popup relative to PDF page container. |
| Large PDFs (500+ pages) cause memory issues in browser | Medium | Low | PDF.js renders pages on demand; offscreen pages are destroyed. Test with largest study plan PDF. |
| PDF.js CDN version changes break API | Low | Low | Pin exact version (v5.4.624). Don't use `@latest`. |
| ThoughtCapture indicators mispositioned without highlight span anchors | Low | Medium | Anchor to page margin at viewport Y position instead. |

**Backend Risks:**

| Risk | Severity | Likelihood | Mitigation |
|------|----------|-----------|------------|
| `readfile()` on large PDFs causes PHP memory limit error | High | Medium | Use `readfile()` (streams without loading into memory). Verify `memory_limit` is not artificially low. For PDFs >100MB, use chunked streaming via `fread()` loop. |
| `Content-Type: application/json` header leaks into PDF response | High | High (if forgotten) | The JSON header is set unconditionally on line 8. Must override in `serve_pdf` case AND call `exit;`. See Section 3.4.1 API 1 for exact code. |
| `chapter_number NOT NULL` constraint rejects PDF highlights | High | Certain (if not handled) | Decision made: set `chapter_number = page_number` for PDF highlights. See Section 3.4.1 API 2. |
| Overlap detection query fails on null character positions | Medium | Certain (if not handled) | Decision made: skip overlap detection when `pdf_highlight_rects` is present. See Section 3.4.1 API 2. |
| `updateHighlight()` validation rejects PDF highlights | High | Certain (if not handled) | Decision made: accept either character positions OR `pdf_highlight_rects`. See Section 3.4.1 API 3. |
| Context extraction query (lines 1035-1060) fails for PDF highlights | Low | Medium | Context extraction reads from `book_content` table by chapter_number. For PDF books, `book_content` may not have entries (PdfParser.php output). Gracefully handle null context (already does via `??` null coalesce). |
| CORS headers sent with PDF binary response | None | Certain | `reading-interface---.php` lines 9-11 set CORS headers unconditionally (`Access-Control-Allow-Origin: *`). These will be sent alongside the `Content-Type: application/pdf` response. This is harmless for same-origin requests and does not affect the PDF binary stream. No action needed — noted for developer awareness only. |

**Known Limitations (Track 1):**

| Limitation | Impact | Mitigation |
|-----------|--------|------------|
| Scanned/image PDFs have no text layer | Can't highlight or select text | Track 2 (OCR extraction) |
| No highlight resizing in PDF mode | SelectionHandleManager disabled | Accept for v1; implement if needed |
| Large PDFs may have highlight position drift | Highlights land in wrong spot on page 200+ | Store in PDF coordinates (zoom-independent); accept minor drift |
| No text reflow on mobile | Must zoom/pan to read | Track 2 provides "Reading Mode" |
| Annotations stored separately from PDF | Can't export annotated PDF (yet) | Store in DB; export feature is future work |
| ThoughtCapture indicators may be less precise | No highlight span to anchor to in PDF mode | Anchor to page margin position instead |

### 3.9 Success Criteria

**Weekend MVP (Days 1-2):**
- [ ] Open a PDF from Pyri's library → renders with full visual fidelity
- [ ] Navigate pages (arrows, scroll, page input), zoom in/out
- [ ] TOC sidebar shows PDF outline (if available)
- [ ] Progress bar shows current page / total pages
- [ ] Theme toggle (light/dark/sepia) applies to chrome, not PDF content
- [ ] Reading position saved and restored on reopen

**Full Feature (Days 3-5):**
- [ ] Select text and highlight it → persists in database with PDF coordinates
- [ ] Highlights render on page reload via DOM overlays
- [ ] Press M to place a Mark → stored with page number
- [ ] Events (`pdf_page_view`, `pdf_zoom`) logged to `user_events`
- [ ] Ask Pyri chat receives current page text as context
- [ ] Journey 2 session initializes with PDF text

---

## 4. Track 2: Server-Side OCR Extraction (Next Week)

### 4.1 Technology Choice: DeepSeek-OCR via API

**DeepSeek-OCR-2** is the target model:
- Apache 2.0 license, 961K downloads/month on HuggingFace
- "Visual Causal Flow" — human-like visual encoding
- Handles math, tables, multi-column layouts, curved/rotated text
- Outputs markdown with layout preservation

**API Providers** (no GPU required — all are cloud-hosted):

| Provider | OCR v1 | OCR v2 | Input Price | Output Price | Notes |
|----------|--------|--------|-------------|-------------|-------|
| **[Novita AI](https://novita.ai/)** | ✅ | **✅** | $0.03/M tokens | $0.03/M tokens | **Only v2 provider.** OpenAI-compatible endpoint. Cheapest. |
| [DeepInfra](https://deepinfra.com/deepseek-ai/DeepSeek-OCR/api) | ✅ | ❌ | $0.03/M tokens | $0.10/M tokens | Fastest for v1. Expect v2 soon. |
| [Clarifai](https://www.clarifai.com/blog/run-deepseek-ocr-with-an-api) | ✅ | ❌ | Check pricing | — | OpenAI-compatible |
| [Google Vertex AI](https://docs.cloud.google.com/vertex-ai/generative-ai/docs/maas/deepseek/deepseek-ocr) | ✅ | ❌ | GCP pricing | — | Enterprise option |

**UPDATE (from Deep Research, Feb 2026): Novita AI hosts DeepSeek-OCR-2** as a serverless API at `deepseek/deepseek-ocr-2`, with an OpenAI-compatible endpoint at `https://api.novita.ai/openai`. Other providers (DeepInfra, Clarifai, Vertex AI) still only host v1 — likely a timing issue (v2 released only ~2 weeks ago; providers typically take 2-8 weeks to deploy new models). Expect more providers to add v2 in coming weeks.

**DeepSeek does NOT host OCR on their own API** (api.deepseek.com only offers deepseek-chat and deepseek-reasoner — strategic choice, not technical limitation).

**Cost estimate (using v2 via Novita AI):**
- DeepSeek-OCR-2 uses 256-1,120 visual tokens per page
- 3,000 pages ≈ 1-3M input tokens + 2-6M output tokens → **under $0.50 total** at $0.03/M for both input and output
- Single 300-page book: ~$0.01-0.05
- Latency is irrelevant — OCR is an async background job

**Caveat:** Research from Tohoku University found DeepSeek-OCR accuracy drops from ~90% to ~20% without linguistic context (the model heavily leverages language priors). For well-formatted academic papers, this is fine — language priors help. But for heavily degraded scans or non-text-dominant pages, results may be weaker than benchmarks suggest.

### 4.1b Benchmark Data (as of Feb 2026)

**OmniDocBench v1.5** (CVPR 2025 — the primary academic benchmark, 1355 PDF pages, 9 doc types):

| Model | Overall Score | Edit Distance | Tokens/Page | Self-Hostable? |
|-------|-------------|---------------|-------------|----------------|
| **DeepSeek-OCR-2** | **91.09%** | 0.100 | <800 | GPU only |
| Gemini-3 Pro | — | 0.115 | Similar | API only |
| DeepSeek-OCR v1 | 87.36% | 0.129 | <800 | API available |
| GOT-OCR 2.0 | Lower | — | 256 | GPU only |
| MinerU 2.0 | — | — | 6000+ | CPU or GPU |

**olmOCR-Bench** (Allen AI):

| Model | Score |
|-------|-------|
| Marker 1.10.1 | 76.1 ± 1.1 |
| DeepSeek-OCR v1 | 75.7 ± 1.0 |
| MinerU 2.5.4 | 75.2 ± 1.1 |

(Note: DeepSeek-OCR-2 not yet evaluated on olmOCR-Bench)

**Commercial Models (olmOCR-Bench):**

| Model | olmOCR-Bench Score | API Cost | Notes |
|-------|--------------------|----------|-------|
| Mistral OCR 3 | 78.0 | $1/1K pages (batch) | OmniDocBench: 79.75 — trails open-source leaders by 11+ pts |
| Google Vision OCR | — | GCP pricing | Traditional OCR, not VLM-based |

**Note:** "DeltOCR Bench 2026" does not exist — no benchmark by that name was found in deep research. The two primary benchmarks are OmniDocBench v1.5 and olmOCR-Bench.

**Additional models from deep research:**

| Model | OmniDocBench v1.5 | olmOCR-Bench | CPU? | License |
|-------|-------------------|-------------|------|---------|
| olmOCR v0.4.0 | Not tested | **82.4** | GPU only | Apache 2.0 |
| Surya/Chandra | — | **83.1** | CPU OK | GPL-3.0 |
| Docling v2.72 | Evaluated | Not tested | CPU OK | MIT |

**Key takeaways:**
1. DeepSeek-OCR-2 (91.09) and MinerU 2.5 (90.67) are the clear leaders on OmniDocBench
2. Chandra (83.1) and olmOCR (82.4) lead on olmOCR-Bench — different benchmarks measure different things
3. Open-source models now **decisively beat** commercial APIs: DeepSeek-OCR-2 at 91.09 vs Mistral OCR 3 at 79.75
4. Novita AI hosts DeepSeek-OCR-2 at $0.03/M tokens — cheapest high-quality option
5. Two primary benchmarks exist (OmniDocBench, olmOCR-Bench); they are not directly comparable

### 4.2 Alternative OCR Tools (Fallbacks)

If DeepSeek-OCR quality is insufficient:

| Tool | Stars | License | GPU Needed? | Notes |
|------|-------|---------|-------------|-------|
| [Marker](https://github.com/VikParuchuri/marker) | 31.6K | GPL-3.0 | No (CPU works, slower) | 25 pg/s on H100, ~2-3 min/book on CPU. Best documented. |
| [MinerU](https://github.com/opendatalab/MinerU) | High | Open | No (CPU mode) | Best all-rounder in benchmarks. 109 languages. Docker support. |
| [olmOCR 2](https://olmocr.allenai.org/) | New | Open | API available cheaply | SOTA English. 10K pages < $2 via DeepInfra/Parasail. |
| [Docling](https://github.com/docling-project/docling) | Active | MIT | No | IBM. Best license (MIT). Good for knowledge graphs. |

**Recommendation:** Start with DeepSeek-OCR-2 via Novita AI ($0.03/M tokens, OpenAI-compatible). If Novita proves unreliable, fall back to DeepSeek-OCR v1 via DeepInfra. If API quality is insufficient, try Marker on CPU locally. For privacy-sensitive users, Docling (MIT, CPU) is the best local option.

### 4.3 Implementation Plan

**Prerequisite:** Track 1 must be working first.

**Step 0: Deprecate `smalot/pdfparser`**

Once Track 2 is working, update `PdfParser.php` to skip text extraction for new PDFs (or remove it entirely). The OCR pipeline replaces `smalot/pdfparser` as the text extraction backend. Existing books with `smalot/pdfparser` extractions can be re-extracted with the OCR pipeline.

**Step 1: OCR Pipeline Backend**

| Task | Detail | Files |
|------|--------|-------|
| Create OCR service | Python service (or PHP wrapper) that: (1) takes a PDF, (2) splits into page images, (3) sends each page to DeepSeek-OCR API, (4) collects markdown output, (5) stores result | `apps/ai/app/services/ocr_service.py` (new) |
| PDF page-to-image conversion | Use `pdf2image` (Python) or `pdftoppm` to convert PDF pages to images for the OCR API | Same service |
| Store extracted markdown | Save per-book markdown alongside original PDF. Schema: `pdf_extractions` table with book_id, page_number, markdown_content, extraction_model, extraction_date | New migration |
| Async processing | On PDF import → queue OCR job → process in background → notify when done | Existing task queue or simple cron |

**Step 2: "Reading Mode" Frontend**

| Task | Detail | Files |
|------|--------|-------|
| Reading Mode toggle | Button in PDF viewer toolbar: "Original PDF" / "Reading Mode" | `apps/web/s3/assets/js/pdf-viewer.js` |
| Markdown renderer | Render extracted markdown as HTML. Use existing markdown renderer. Handle: LaTeX (MathJax), tables (HTML), images (embedded). | New module or extend existing |
| Highlight on markdown | Same highlight system as EPUB (already exists in Pyri!) | Existing highlight code |
| Coordinate mapping | Map highlights between PDF view and Reading Mode (best-effort; paragraph-level matching) | New utility |

**Step 3: Quality Feedback Loop**

| Task | Detail |
|------|--------|
| User correction UI | If OCR output has errors, user can flag/correct specific passages |
| Re-extraction option | "Re-extract with better model" button (uses olmOCR 2 or Claude Vision for specific pages) |
| Store corrections | Corrections stored as user edits on the markdown — ground truth for future model evaluation |

### 4.4 Success Criteria (Track 2)

- [ ] Upload a PDF → OCR extraction starts automatically in background
- [ ] When extraction completes → "Reading Mode" button appears
- [ ] Click "Reading Mode" → clean reflowable text with correct structure
- [ ] Math formulas render correctly (MathJax)
- [ ] Highlights work in Reading Mode (same as EPUB)
- [ ] Toggle back to "Original PDF" → highlights visible in both views
- [ ] Works well on mobile (Reading Mode reflows to screen width)

---

## 5. What This Means for the Study Plan

| Study Plan Item | Format | Track 1 (This Weekend) | Track 2 (Next Week) |
|----------------|--------|----------------------|---------------------|
| Griffiths "Laws of Thought" | EPUB | N/A (use EPUB viewer) | N/A |
| Griffiths "Bayesian Models" | EPUB | N/A (use EPUB viewer) | N/A |
| J-L "Mental Models" | Already in Pyri | N/A | N/A |
| J-L 1994 paper | Digital PDF | Works perfectly | Reading Mode bonus |
| Marr "Vision" Ch 1 | Digital PDF | Works perfectly | Reading Mode bonus |
| Kintsch "Comprehension" | Possibly scanned | Basic viewing only | Reading Mode essential |
| Carey "Origin of Concepts" | Possibly scanned | Basic viewing only | Reading Mode essential |
| Oaksford & Chater | Digital PDF | Works perfectly | Reading Mode bonus |
| Chung spectral graph theory | Digital PDF (math-heavy) | Works, math in images | Reading Mode + MathJax |
| Wolf "Reader, Come Home" | Already in Pyri (EPUB) | N/A | N/A |

**Bottom line:** Track 1 alone covers ~80% of the study plan. Track 2 handles the remaining scanned books and provides a better mobile experience.

---

## 6. Connections to Pyri Architecture

This plan aligns with the broader Pyri architecture:

- **Implication #31 (Context-Adaptive Surface):** Reading Mode is exactly the "adapt the surface to the context" principle. Desktop users get the PDF; mobile users get reflowable markdown. Same intelligence layer underneath.

- **Three-Layer Data Architecture:** Raw events (highlights, marks, page views) go to `user_events`. The extracted markdown is a derived artifact (recomputable with better OCR). The lattice, heartbeat, and gap diagnosis work identically whether the source is EPUB, PDF, or extracted markdown.

- **Heartbeat/Marks:** Work on both PDF and Reading Mode views. The confusion signal is format-independent.

---

## 7. Open Questions

| # | Question | Impact | Blocking? | Status |
|---|----------|--------|-----------|--------|
| 1 | PDF.js annotation API — programmatic save/load? | Highlight approach | No | **RESOLVED** — No public API. Use custom DOM overlay approach (see 3.1). Proven by react-pdf-highlighter. |
| 2 | DeepSeek-OCR v1 vs v2 quality gap? | Whether to use v2 | No | **RESOLVED** — v2 (91.09) vs v1 (87.36). Use v2 via Novita AI. |
| 3 | How to handle PDF page images for OCR API? | Implementation detail | No | **Open** — standard `pdf2image` approach exists |
| 4 | Can we reuse EPUB highlight code for Reading Mode? | Code reuse | No | **Open** — likely yes, Reading Mode renders HTML like EPUB |
| 5 | PDF library storage — upload or file path? | Book import UX | No | **Open** — start with upload |
| 6 | Why does NO provider host DeepSeek-OCR-2? | — | — | **RESOLVED** — Novita AI hosts v2. |
| 7 | Does `SelectionPopup` positioning work with PDF.js text layer? | Selection toolbar | No | **Open** — `getBoundingClientRect()` from native selection on PDF.js text layer divs should work but needs verification |
| 8 | PDF.js `getOutline()` reliability for academic papers? | TOC sidebar quality | No | **Open** — many papers lack structured outlines; degrade gracefully to page-number-only TOC |

---

## 8. Resources

### PDF.js
- [GitHub](https://github.com/mozilla/pdf.js) — 51.4K stars, Apache 2.0
- [Complete Guide](https://www.nutrient.io/blog/complete-guide-to-pdfjs/)
- [Text Layer Guide](https://usefulangle.com/post/90/javascript-pdfjs-enable-text-layer)
- [Highlight Editor Issue](https://github.com/mozilla/pdf.js/issues/14975)

### DeepSeek-OCR
- [DeepSeek-OCR-2 on HuggingFace](https://huggingface.co/deepseek-ai/DeepSeek-OCR-2) — Apache 2.0, 961K downloads/mo
- [DeepSeek-OCR-2 Paper](https://arxiv.org/abs/2601.20552) — Visual Causal Flow
- [DeepInfra API](https://deepinfra.com/deepseek-ai/DeepSeek-OCR/api) — $0.03-0.10/M tokens
- [Provider Comparison](https://artificialanalysis.ai/models/deepseek-ocr/providers) — DeepInfra vs Novita

### Fallback OCR Tools
- [Marker](https://github.com/VikParuchuri/marker) — 31.6K stars, GPL-3.0, runs on CPU
- [MinerU](https://github.com/opendatalab/MinerU) — best all-rounder, Docker support
- [olmOCR 2](https://olmocr.allenai.org/) — SOTA English, cheap API
- [Docling](https://github.com/docling-project/docling) — MIT license, IBM

### Annotation Libraries (if PDF.js built-in is insufficient)
- [react-pdf-highlighter-plus](https://react-pdf-highlighter-plus-demo.vercel.app/) — richest features, requires React
- [react-pdf-highlighter-extended](https://github.com/DanielArnould/react-pdf-highlighter-extended) — actively maintained
- [EmbedPDF](https://github.com/embedpdf/embed-pdf-viewer) — 3.3K stars, MIT, PDFium-based

### Benchmarks
- [OmniDocBench (CVPR 2025)](https://github.com/opendatalab/OmniDocBench) — primary academic benchmark
- [DeepSeek-OCR-2 Benchmarks](https://proxnox.github.io/deepseek-ocr-2-benchmarks-and-performances) — 91.09% on OmniDocBench v1.5
- [olmOCR-Bench Review](https://www.llamaindex.ai/blog/olmocr-bench-review-insights-and-pitfalls-on-an-ocr-benchmark)
- [AI OCR Models Comparison](https://intuitionlabs.ai/articles/ai-ocr-models-pdf-structured-text-comparison) — DeltOCR Bench 2026
- [DeepSeek-OCR Paper](https://arxiv.org/abs/2510.18234) — Contexts Optical Compression
- [DeepSeek-OCR-2 Paper](https://arxiv.org/abs/2601.20552) — Visual Causal Flow

---

## 9. Deep Research Prompt (for Claude Desktop)

**UPDATE: Deep research completed.** Question 2 (OCR-2 hosting) is RESOLVED — Novita AI hosts it. The benchmark comparison data has been integrated into Section 4.1b. The prompt below is preserved for reference, and can be reused if further investigation is needed on OCR quality for specific document types.

Original prompt for reference:

> **Deep Research Prompt:**
>
> I'm building Pyri, a reading companion app for studying academic papers and textbooks. I need to add PDF reading with server-side OCR extraction. I have NO GPU — I need either API-hosted models or CPU-capable tools. Help me answer two questions:
>
> **Question 1: OCR Quality Comparison**
>
> Compare the OCR/PDF extraction accuracy of these specific tools on academic documents (papers with math formulas, tables, two-column layouts, figures):
>
> 1. DeepSeek-OCR-2 (open-source, released Jan 27, 2026, Apache 2.0)
> 2. DeepSeek-OCR v1 (the original)
> 3. olmOCR 2 (Allen AI, 2026)
> 4. Marker v1.10 (VikParuchuri, GPL-3.0)
> 5. MinerU 2.5+ (OpenDataLab)
> 6. Mistral OCR 3 (commercial API, $2/1K pages)
> 7. Docling (IBM, MIT license)
> 8. GOT-OCR 2.0
> 9. Surya (datalab-to)
>
> Use these benchmarks as primary sources:
> - OmniDocBench v1.5 (CVPR 2025, 1355 PDF pages) — https://github.com/opendatalab/OmniDocBench
> - olmOCR-Bench (Allen AI) — https://www.llamaindex.ai/blog/olmocr-bench-review-insights-and-pitfalls-on-an-ocr-benchmark
> - DeltOCR Bench 2026
> - Any other 2025-2026 benchmarks you can find
>
> For each model, provide: overall accuracy score, math/formula accuracy, table extraction accuracy, reading order accuracy, speed (pages/sec), and whether it runs on CPU or needs GPU.
>
> **Question 2: DeepSeek-OCR-2 API Hosting**
>
> DeepSeek-OCR-2 was released Jan 27, 2026 on HuggingFace (961K downloads/month, Apache 2.0 license). It scores 91.09% on OmniDocBench v1.5 vs v1's 87.36% — a significant improvement.
>
> Yet as of Feb 2026, NO inference provider appears to host OCR-2:
> - DeepInfra: only hosts DeepSeek-OCR v1
> - Novita: only hosts v1
> - Clarifai: only hosts v1
> - Google Vertex AI: only hosts v1
> - DeepSeek's own API (api.deepseek.com): doesn't host ANY OCR model
>
> Investigate:
> 1. Is DeepSeek-OCR-2 actually hosted anywhere as an API that I'm missing? Check: Replicate, Together.ai, Fireworks, Modal, RunPod serverless, HuggingFace Inference Endpoints, SambaNova, Cerebras, any other providers.
> 2. Why might providers not have added v2 yet? Is it a model size issue? Licensing issue? Technical barrier?
> 3. Can I deploy DeepSeek-OCR-2 on a serverless GPU platform (like Replicate or Modal) cheaply, paying only per-inference?
> 4. What is the cheapest way to get DeepSeek-OCR-2 quality without owning a GPU?
>
> My budget is startup-level. I'm processing ~10 academic books (total ~3000 pages). I don't need real-time — OCR is a one-time background job per book. I'd happily pay a few dollars total for the best quality.

---

*Pyri — The book stays at the center. The effort stays with the reader.*
