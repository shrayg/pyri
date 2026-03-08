# Pyri vs Readwise Highlight Parity

## Application Overview

End-to-end comparison tests for PDF highlight lifecycle between Pyri (Syncfusion EJ2) and Readwise (PDFTron). Tests cover highlight creation, Notes panel display, click/double-click behavior, note adding, and deletion. Two books tested: Book 27 (Bayesian Models, few highlights) and Book 28 (Mental Models, 26 highlights). Key parity gaps: missing highlight count in header, no document note, no per-highlight tag/note input, no export button, Syncfusion sub-header regression on double-click.

## Test Scenarios

### 1. Highlight Creation and PDF Pane

**Seed:** `tests/seed.spec.ts`

#### 1.1. should create a highlight by selecting text on page 10

**File:** `tests/parity/highlight-create-and-verify.spec.ts`

**Steps:**
  1. Navigate to page 10 using the page input field
    - expect: Page 10 content is visible in the PDF viewer
  2. Select a paragraph of text by clicking and dragging across 'This book is about how the human mind comes to understand the world'
    - expect: Text selection is visible with blue highlight overlay
    - expect: The Pyri selection toolbar appears with a Highlight button
  3. Click the Highlight button on the Pyri selection toolbar
    - expect: The selected text becomes highlighted with a persistent yellow/colored overlay on the PDF page
    - expect: The Pyri selection toolbar disappears
    - expect: No Syncfusion annotation toolbar or sub-header appears in the header area
    - expect: The header height remains compact (under 80px)

#### 1.2. should not show Syncfusion sub-header after highlight creation

**File:** `tests/parity/no-syncfusion-toolbar-on-create.spec.ts`

**Steps:**
  1. Create a highlight by selecting text and clicking the highlight button
    - expect: No element matching .e-pv-annotation-toolbar-container is visible
    - expect: No element matching .e-pv-annotation-toolbar is visible
    - expect: No element matching .e-pv-properties-toolbar is visible
    - expect: No element matching .e-pv-comment-panel is visible
    - expect: The header area between the title bar and PDF content has no extra toolbar rows

### 2. Notes Panel Parity

**Seed:** `tests/seed.spec.ts`

#### 2.1. should show highlight count in Notes panel header like Readwise

**File:** `tests/parity/notes-panel-highlight-count.spec.ts`

**Steps:**
  1. Open book 28 (Mental Models) which has 26 existing highlights
    - expect: The book loads with PDF content visible
  2. Click the Notes tab in the right panel
    - expect: The Notes panel opens showing 'Highlights & Notes' heading
    - expect: Highlight entries are listed with date stamps and text excerpts
    - expect: PARITY GAP: Readwise shows 'Highlights (84)' with a count - Pyri shows 'Highlights & Notes' without a count
  3. Count the number of highlight entries visible in the Notes panel
    - expect: Multiple highlight entries are visible
    - expect: Each entry has a date (e.g. 2/16/2026 or 2/17/2026) and quoted text

#### 2.2. should display highlights with Readwise-like styling

**File:** `tests/parity/notes-panel-highlight-style.spec.ts`

**Steps:**
  1. Open the Notes tab for book 28 and examine highlight entries
    - expect: Each highlight entry shows the highlighted text
    - expect: Each highlight entry has a delete button
    - expect: PARITY GAP: Readwise shows highlight text with yellow background - Pyri shows italic quoted text with light blue background
    - expect: PARITY GAP: Readwise has 'Add a note...' input per highlight - Pyri has no per-highlight note input
    - expect: PARITY GAP: Readwise has 'Find or create highlight tag...' per highlight - Pyri has no tag input

### 3. Highlight Click and Double-Click Behavior

**Seed:** `tests/seed.spec.ts`

#### 3.1. should scroll to highlight location when clicking a Notes panel entry

**File:** `tests/parity/click-notes-entry-scrolls.spec.ts`

**Steps:**
  1. Open book 27 which has highlights and click the Notes tab
    - expect: Notes panel shows highlight entries
  2. Click on a highlight entry in the Notes panel
    - expect: The PDF viewer scrolls to the page containing that highlight
    - expect: The highlight is visible on the PDF page
    - expect: No Syncfusion annotation toolbar appears
    - expect: REFERENCE: In Readwise clicking a Notebook highlight scrolls the PDF to that highlight location

#### 3.2. should not show Syncfusion sub-header when double-clicking a highlight in PDF

**File:** `tests/parity/no-syncfusion-toolbar-on-doubleclick.spec.ts`

**Steps:**
  1. Navigate to a page with an existing highlight in the PDF viewer
    - expect: A highlighted section of text is visible on the page
  2. Double-click on the highlighted text in the PDF viewer
    - expect: No Syncfusion annotation toolbar or sub-header appears
    - expect: No .e-pv-annotation-toolbar-container becomes visible
    - expect: No .e-pv-properties-toolbar becomes visible
    - expect: The header remains compact with no extra toolbar rows
    - expect: CRITICAL: This is a known regression - double-clicking highlights currently shows the Syncfusion annotation sub-header which breaks parity with Readwise
  3. Click elsewhere on the PDF page to deselect
    - expect: Any selection is cleared
    - expect: The header remains compact

### 4. Highlight Deletion

**Seed:** `tests/seed.spec.ts`

#### 4.1. should delete a highlight via the Notes panel delete button

**File:** `tests/parity/highlight-delete-from-notes.spec.ts`

**Steps:**
  1. Open book 27, click Notes tab, count existing highlights
    - expect: Notes panel shows highlight entries with a known count
  2. Click the delete button (trash icon) on the first highlight entry
    - expect: If a confirmation dialog appears, confirm the deletion
    - expect: The highlight entry is removed from the Notes panel
    - expect: The highlight count decreases by one
  3. Check the PDF viewer on the page where the highlight was
    - expect: The highlight overlay is no longer visible on that text
    - expect: No Syncfusion toolbar or sub-header appeared during deletion
  4. Reload the page and check the Notes tab again
    - expect: The deleted highlight does not reappear
    - expect: The deletion was persisted to the backend
