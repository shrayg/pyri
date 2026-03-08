# Pyri PDF Highlight Lifecycle - Readwise Parity

## Application Overview

Comprehensive end-to-end test plan for Pyri's PDF highlight lifecycle, targeting parity with Readwise Reader. Tests cover: creating highlights via text selection, the resulting state across all three panes (left TOC, middle PDF viewer, right Notes panel), adding notes to highlights, creating multiple highlights, clicking/double-clicking highlights, deleting highlights, and verifying no unwanted Syncfusion sub-header appears. The goal is seamless behavior whether the book format is PDF or EPUB. Reference behavior is documented from Readwise screenshots captured during planning.

## Test Scenarios

### 1. Highlight Creation

**Seed:** `tests/seed.spec.ts`

#### 1.1. should create a highlight by selecting text and verify all three panes update

**File:** `tests/parity/highlight-create-lifecycle.spec.ts`

**Steps:**
  1. Navigate to book 27 page 10 where text content is visible
    - expect: PDF viewer shows page 10 with readable text content
    - expect: Page input shows 10, page total shows /628
  2. Select a paragraph of text in the PDF viewer by clicking and dragging across text starting from 'This book is about' through 'reverse-engineering'
    - expect: Text selection appears with blue highlight over the selected text
    - expect: A highlight toolbar/popup appears near the selection with highlight color options (like Readwise's inline toolbar)
  3. Click the highlight button/color in the toolbar to confirm the highlight
    - expect: The selected text becomes permanently highlighted with a yellow/colored background on the PDF page
    - expect: No Syncfusion annotation sub-header bar appears (parity: Readwise has no extra toolbar after highlighting)
    - expect: The highlight is visible on the PDF canvas without needing to scroll or navigate away
  4. Check the right pane Notes tab
    - expect: Notes tab shows the new highlight entry with the highlighted text
    - expect: Highlight entry includes a date stamp
    - expect: Highlight entry includes a delete button
    - expect: The highlight count or list updates to include the new entry
  5. Check the left pane page thumbnails area
    - expect: The page thumbnail for page 10 should show the highlight mark if thumbnails are visible
    - expect: Left pane state should not change unexpectedly
  6. Verify the header bar remains clean
    - expect: The main header still shows: book title, PDF badge, page input, /628, zoom %, Aa button
    - expect: No additional Syncfusion toolbar/sub-header has appeared
    - expect: Header matches the state before highlighting was performed

#### 1.2. should not show Syncfusion annotation sub-header after creating highlight

**File:** `tests/parity/no-syncfusion-subheader.spec.ts`

**Steps:**
  1. Navigate to book 27 page 10
    - expect: Page loads with only the main Pyri header bar visible
    - expect: No Syncfusion annotation toolbar is visible below the header
  2. Select text and create a highlight
    - expect: Highlight is created successfully
    - expect: No additional toolbar or sub-header bar appears between the main header and the PDF content
    - expect: The e-pv-annotation-toolbar or similar Syncfusion toolbar element either does not exist or is hidden
  3. Double-click on the created highlight in the PDF viewer
    - expect: No Syncfusion annotation editing sub-header appears (CRITICAL: this is the known regression)
    - expect: The highlight interaction should match Readwise behavior: clicking a highlight in Readwise scrolls the Notebook to that highlight and shows edit options in the right pane, NOT a toolbar above the PDF

### 2. Highlight Note Management

**Seed:** `tests/seed.spec.ts`

#### 2.1. should add a note to an existing highlight via the Notes panel

**File:** `tests/parity/highlight-add-note.spec.ts`

**Steps:**
  1. Navigate to book 27 page 10 and create a highlight on the first paragraph
    - expect: Highlight appears on page and in Notes tab
  2. Click on the highlight entry in the Notes tab (right pane)
    - expect: The highlight entry expands or shows a note input area
    - expect: Parity gap: Readwise shows a 'Add a note...' placeholder text input directly under each highlight in the Notebook tab
  3. Type a note: 'Key premise of the book - reverse engineering cognition'
    - expect: Note text appears in the input field
  4. Save the note (click save button or press Enter)
    - expect: The note is saved and displayed under the highlight text in the Notes panel
    - expect: The note persists after scrolling away and back
    - expect: Parity target: Readwise shows the note directly below the highlight text with a Cancel/Save button pair
  5. Reload the page and navigate back to Notes tab
    - expect: The highlight still exists with the saved note text visible
    - expect: Data persistence is confirmed

#### 2.2. should create a second highlight and verify both appear in Notes

**File:** `tests/parity/highlight-create-second.spec.ts`

**Steps:**
  1. Navigate to book 27 page 10 where existing highlights are present
    - expect: Page loads showing previously created highlights
    - expect: Notes tab shows existing highlight entries
  2. Select different text on the same page - the second paragraph starting with 'The fields of AI'
    - expect: New text selection appears
    - expect: Highlight toolbar/popup appears
  3. Confirm the second highlight
    - expect: Second highlight appears on the PDF with a colored background
    - expect: The second highlight is visually distinct from the first
    - expect: No Syncfusion sub-header appears
  4. Open the Notes tab and verify both highlights are listed
    - expect: Notes tab shows both highlights in chronological order
    - expect: Each highlight shows its text excerpt, date, and delete button
    - expect: Parity target: Readwise Notebook shows 'Highlights (N)' count header that updates
  5. Click each highlight entry in Notes tab
    - expect: Clicking a highlight entry in Notes scrolls the PDF to show that highlight
    - expect: The clicked highlight is visually indicated as active/selected
    - expect: Parity: Readwise scrolls to the highlight location when clicking it in Notebook

### 3. Highlight Interaction and Deletion

**Seed:** `tests/seed.spec.ts`

#### 3.1. should handle single-click and double-click on highlights correctly

**File:** `tests/parity/highlight-click-behavior.spec.ts`

**Steps:**
  1. Navigate to book 27 page 10 with existing highlights visible on the PDF
    - expect: Highlights are visible as colored regions on the PDF page
  2. Single-click on a highlight in the PDF viewer
    - expect: The highlight is selected/activated
    - expect: The Notes panel scrolls to or indicates the corresponding highlight entry
    - expect: No Syncfusion annotation toolbar appears
    - expect: Parity: Readwise single-click on highlight opens a small popup with highlight color, note, tag options
  3. Double-click on a highlight in the PDF viewer
    - expect: CRITICAL: No Syncfusion annotation editing toolbar/sub-header appears
    - expect: The behavior should be consistent with single-click or show an edit interface in the RIGHT pane, not a toolbar in the header area
    - expect: Parity: Readwise double-click behavior is similar to single-click - shows popup near highlight
  4. Click elsewhere on the PDF (on unhighlighted text)
    - expect: Any highlight selection is deselected
    - expect: Any popup or tooltip disappears
    - expect: The UI returns to the default reading state

#### 3.2. should delete a highlight and verify removal from all panes

**File:** `tests/parity/highlight-delete.spec.ts`

**Steps:**
  1. Navigate to book 27 page 10 and verify at least one highlight exists
    - expect: At least one highlight is visible on the PDF page
    - expect: Notes tab shows the highlight entry with a delete button
  2. Count the number of highlights in the Notes tab before deletion
    - expect: The count of highlight entries is recorded (e.g., N highlights)
  3. Click the delete button on the first highlight in the Notes tab
    - expect: A confirmation dialog may appear (if so, confirm deletion)
    - expect: The highlight entry is removed from the Notes tab
    - expect: The highlight count decreases by 1
  4. Verify the highlight is removed from the PDF viewer
    - expect: The previously highlighted text on page 10 no longer shows the highlight color
    - expect: The PDF page renders the text as normal unhighlighted text
    - expect: No visual artifacts remain where the highlight was
  5. Verify the header remains clean after deletion
    - expect: No Syncfusion toolbar appeared during the deletion process
    - expect: The main header bar is unchanged
  6. Reload the page and verify the deletion persisted
    - expect: After reload, the deleted highlight does not reappear in Notes tab or on the PDF page
    - expect: The deletion was saved to the backend
