# Pyri vs Readwise PDF Parity — Highlight Workflow

## Application Overview

Comparative test plan for Pyri's PDF reading interface against Readwise Reader. Tests the complete highlight workflow: create highlight, add note, create second highlight, delete highlight. Also compares header layout and right-pane notebook/notes tab between Pyri and Readwise using the same books (Bayesian Models book_id=27, Mental Models book_id=28).

## Test Scenarios

### 1. Pyri Header vs Readwise Header

**Seed:** `tests/seed.spec.ts`

#### 1.1. should display compact header with book title, PDF badge, page input, zoom, and font controls

**File:** `tests/parity/header-comparison.spec.ts`

**Steps:**
  1. Navigate to /reading-interface?book_id=27
    - expect: Page loads with Syncfusion PDF viewer
    - expect: Header bar is visible at top
  2. Take element screenshot of the Pyri header bar (#pdf-header-controls)
    - expect: Header shows: book title, PDF badge, page input with '/ 628', zoom percentage button, Aa font button
  3. Verify PDF badge shows 'PDF'
    - expect: Badge element with text 'PDF' is visible
  4. Verify page input shows current page number with total
    - expect: Spinbutton shows a page number
    - expect: Text shows '/ 628'
  5. Verify zoom button shows '100%'
    - expect: Zoom button is visible with percentage text
  6. Verify no prev/next navigation arrows in header (removed in parity update)
    - expect: No .pdf-prev-btn or .pdf-next-btn elements exist
  7. -
    - expect: COMPARISON NOTE: Readwise header has: back arrow, prev/next document arrows, left panel toggle, Appearance/Tag/Views/Snapshot buttons, zoom dropdown with %, page 'X of Y' display, inbox management buttons (Remove/Later/Archive), and a More menu. Pyri header is more compact — single bar with title + controls. Readwise separates navigation chrome from document controls.

### 2. Pyri Notes Tab vs Readwise Notebook Tab

**Seed:** `tests/seed.spec.ts`

#### 2.1. should display right pane with highlights list and note capability

**File:** `tests/parity/notebook-comparison.spec.ts`

**Steps:**
  1. Navigate to /reading-interface?book_id=27 and wait for PDF to load
    - expect: Syncfusion viewer container is visible
  2. Click the 'Notes' tab in the right pane
    - expect: Notes tab becomes active
    - expect: Right pane shows 'Highlights & Notes' heading
  3. Verify existing highlights are listed with dates
    - expect: Each highlight entry shows: date (e.g. '2/17/2026'), a delete button, and the highlighted text in quotes
  4. Take screenshot of the Notes pane
    - expect: Notes pane is visible with highlight entries
  5. -
    - expect: COMPARISON NOTE: Readwise Notebook tab shows: 'Document note' text input at top (for whole-document notes), then 'Highlights (N)' section with each highlight as yellow-highlighted text. Highlights show the highlight text, a note input below it, and tag chips. Pyri Notes tab shows: 'Highlights & Notes' heading, then a flat list of highlights with date + delete button + quoted text. Pyri is missing: (1) document-level note input, (2) per-highlight inline note input, (3) highlight count badge on tab, (4) yellow color coding of highlight text in the list.

### 3. Highlight Workflow — Create, Note, Second Highlight, Delete

**Seed:** `tests/seed.spec.ts`

#### 3.1. should create a highlight by selecting text on page 10

**File:** `tests/parity/highlight-create.spec.ts`

**Steps:**
  1. Navigate to /reading-interface?book_id=27
    - expect: PDF viewer loads
  2. Navigate to page 10 using the page input field
    - expect: Page input shows '10'
    - expect: Preface text is visible
  3. Click the Notes tab to open the right pane
    - expect: Notes pane is visible with 'Highlights & Notes' heading
  4. Count the current number of highlights in the Notes pane
    - expect: Initial highlight count is recorded
  5. Select text 'This book is about how the human mind comes to understand the world' by clicking and dragging across the first line of the Preface on page 10
    - expect: Text becomes selected with blue selection highlight
    - expect: Selection toolbar appears near the selected text
  6. Click the highlight button on the selection toolbar (#pyri-selection-toolbar)
    - expect: Yellow highlight is rendered on the selected text in the PDF viewer
    - expect: The highlight overlay appears on the exact text that was selected, not displaced
  7. Verify the new highlight appears in the Notes pane
    - expect: Notes pane now shows one additional highlight entry
    - expect: The new entry contains the selected text
  8. Take screenshot of the viewer showing the highlight on the text
    - expect: Yellow highlight is visually overlaying the correct text on page 10
  9. Take screenshot of the Notes pane showing the new highlight entry
    - expect: New highlight entry is visible with date and text

#### 3.2. should add a note to the created highlight

**File:** `tests/parity/highlight-add-note.spec.ts`

**Steps:**
  1. Navigate to /reading-interface?book_id=27 and go to page 10
    - expect: PDF viewer loads on page 10
  2. Click the Notes tab
    - expect: Notes pane shows highlights
  3. Click on the most recent highlight entry in the Notes pane to select it
    - expect: Highlight entry is selected or expanded
  4. Find the note input area for this highlight (if a text input or edit button exists)
    - expect: A way to add a note to the highlight is available
  5. Type 'This is a test note about Bayesian cognition' into the note field
    - expect: Text appears in the note input
  6. Save the note (press Enter or click save)
    - expect: Note is saved and displayed under the highlight text
  7. Take screenshot of the highlight with its note in the Notes pane
    - expect: Highlight shows both the highlighted text and the note below it
  8. -
    - expect: COMPARISON NOTE: In Readwise, clicking a highlight in the Notebook reveals an inline note field directly below the highlight text. The note is saved automatically on blur. Readwise also shows a 'Tags' area below the note. The note is displayed in a lighter font below the yellow highlight text. Pyri's note editing flow should be compared for friction — how many clicks to add a note?

#### 3.3. should create a second highlight on different text

**File:** `tests/parity/highlight-create-second.spec.ts`

**Steps:**
  1. Navigate to /reading-interface?book_id=27 and go to page 10
    - expect: PDF viewer loads on page 10 with existing highlight visible
  2. Click the Notes tab
    - expect: Notes pane shows existing highlights
  3. Count the current number of highlights
    - expect: Current count is recorded
  4. Select different text further down the page — 'The fields of AI and cognitive science were born together in the late 1950s'
    - expect: Text becomes selected
    - expect: Selection toolbar appears
  5. Click the highlight button on the selection toolbar
    - expect: Second yellow highlight renders on the newly selected text
    - expect: Highlight is positioned correctly on the text
  6. Verify both highlights are visible in the PDF viewer
    - expect: First highlight on 'This book is about...' is still visible
    - expect: Second highlight on 'The fields of AI...' is also visible
  7. Verify both highlights appear in the Notes pane
    - expect: Notes pane shows one additional highlight
    - expect: Both highlight texts are listed
  8. Take screenshot showing both highlights on the page
    - expect: Two distinct yellow highlights are visible on page 10

#### 3.4. should delete a highlight from the Notes pane

**File:** `tests/parity/highlight-delete.spec.ts`

**Steps:**
  1. Navigate to /reading-interface?book_id=27 and go to page 10
    - expect: PDF viewer loads with highlights visible
  2. Click the Notes tab
    - expect: Notes pane shows highlights
  3. Count the current number of highlights
    - expect: Current count is recorded
  4. Find the delete button (trash icon) on the first highlight entry
    - expect: Delete button is visible on the highlight entry
  5. Click the delete button
    - expect: Highlight is removed from the list
    - expect: A confirmation dialog may appear — if so, confirm the deletion
  6. Verify the highlight count decreased by one
    - expect: Notes pane shows one fewer highlight
  7. Verify the deleted highlight is no longer rendered in the PDF viewer
    - expect: The yellow highlight overlay for the deleted text is gone from the page
  8. Take screenshot of the page after deletion
    - expect: Only the remaining highlight is visible, deleted highlight is gone
  9. -
    - expect: COMPARISON NOTE: In Readwise, deleting a highlight is done via a '...' menu on the highlight entry in the Notebook, which shows 'Delete highlight' option. The highlight disappears from both the Notebook list and the PDF view immediately. No confirmation dialog. Pyri uses a trash icon button directly on each highlight entry — fewer clicks but potentially more accidental deletions.
