# Critical UI Bugs in Pyri Reading Interface

**Date:** January 16, 2026
**Tested on:** http://localhost:8080/reading-interface?book_id=18
**Reference:** Compared against Readwise Reader

---

## Summary

This document identifies **critical UI bugs** found during testing of Pyri's reading interface. These are functional bugs that break expected user experience, not feature comparisons.

---

## Bug #1: TOC Navigation Off-by-One Error (CRITICAL)

**Severity:** CRITICAL
**Location:** Table of Contents navigation

### Description
When clicking on a chapter in the Table of Contents, the wrong chapter content is displayed. Clicking on Chapter 1 displays Chapter 2 content.

### Steps to Reproduce
1. Navigate to `/reading-interface?book_id=18`
2. In the TOC, click on "CHAPTER 1 CONFLICTING OPINIONS OF THE REVOLUTION AT ITS OUTSET"
3. Observe that the content area shows "CHAPTER 2 HOW THE FUNDAMENTAL AND ULTIMATE INTENTION..."

### Expected Behavior
Content should match the selected TOC item.

### Actual Behavior
- TOC shows Chapter 1 highlighted (blue text)
- Content area displays Chapter 2 text

### Impact
Users cannot navigate to the correct chapter - fundamental reading navigation is broken.

---

## Bug #2: Duplicate "BOOK ONE" Headers in Content

**Severity:** HIGH
**Location:** Main content area

### Description
"BOOK ONE" appears twice in the content area when viewing Book 1 chapters.

### Steps to Reproduce
1. Navigate to `/reading-interface?book_id=18`
2. Click on "BOOK 1" or any chapter under BOOK 1 in the TOC
3. Observe duplicate "BOOK ONE" headers in the content

### Expected Behavior
"BOOK ONE" should appear only once.

### Actual Behavior
"BOOK ONE" text is rendered twice consecutively.

### Impact
Confusing and unprofessional appearance; indicates parsing/rendering issue with EPUB content.

---

## Bug #3: Duplicate Highlight Entries in Notes Panel

**Severity:** HIGH
**Location:** Notes panel (right sidebar)

### Description
After creating/merging highlights, multiple duplicate entries appear in the Notes panel showing the same or similar text.

### Steps to Reproduce
1. Create a highlight by selecting text
2. Create another highlight that overlaps the first (system merges them)
3. Open Notes tab in right sidebar
4. Observe multiple duplicate entries for the same highlight

### Expected Behavior (Readwise behavior)
When highlights are merged, only ONE entry should appear in the notebook/notes panel.

### Actual Behavior
Multiple duplicate entries with very similar long text are displayed, making the Notes panel cluttered and confusing.

### Impact
- Notes panel becomes unusable with many duplicates
- Users can't easily find their actual highlights
- Indicates underlying data/state management issue

---

## Bug #4: Book Detail Page "Error loading book"

**Severity:** HIGH
**Location:** Book Detail page (`/pyri-book-detail?book_id=18`)

### Description
When clicking the info (i) button in the reading interface toolbar, the Book Detail page shows "Error loading book" and "Loading..." for the title.

### Steps to Reproduce
1. In reading interface, click the info (i) button in the toolbar
2. Observe the Book Detail page

### Expected Behavior
Book title, author, and metadata should display correctly.

### Actual Behavior
- Title shows "Loading..."
- Author shows "by ..."
- Error message "Error loading book" appears

### Impact
Users cannot view book metadata/information.

---

## Bug #5: Typeface Dropdown Appears Empty

**Severity:** MEDIUM
**Location:** Typography settings ("Aa" dropdown)

### Description
The Typeface dropdown in typography settings appears empty/blank - no selected font is shown.

### Steps to Reproduce
1. Click "Aa" button in toolbar
2. Look at the Typeface dropdown

### Expected Behavior
The currently selected typeface should be displayed (e.g., "Literata", "Georgia", etc.)

### Actual Behavior
Dropdown appears empty/blank.

### Impact
Users don't know which font is currently selected; confusing UX.

---

## Bug #6: Note May Not Save Properly

**Severity:** MEDIUM
**Location:** Highlight note creation

### Description
When adding a note to a highlight via the context menu, the note text does not appear to be saved or displayed in the Notes panel.

### Steps to Reproduce
1. Select text and click Comment icon in toolbar
2. Enter note text in the popup
3. Click Save
4. Open Notes tab - note text is not visible with the highlight

### Expected Behavior
Note text should appear below the highlight in the Notes panel.

### Actual Behavior
Note text is not visible in the Notes panel after saving.

### Impact
Users cannot add persistent notes to their highlights.

---

## Bug #7: Unexpected Note Popup on Click

**Severity:** LOW
**Location:** Reading content area

### Description
Clicking on certain areas of the content can unexpectedly trigger a note popup for an existing highlight, even when the user didn't intend to edit it.

### Steps to Reproduce
1. Have highlights in the content
2. Click near a highlight (not directly on it)
3. Note popup may appear unexpectedly

### Expected Behavior
Note popup should only appear when explicitly clicking on a highlight or using the context menu.

### Actual Behavior
Note popup appears unexpectedly, disrupting reading flow.

### Impact
Minor UX annoyance; interrupts reading.

---

## Comparison: Pyri vs Readwise Reader

| Feature | Readwise | Pyri | Status |
|---------|----------|------|--------|
| TOC navigation | Correct chapter displayed | Wrong chapter (off-by-one) | **BUG** |
| Duplicate headers | None | "BOOK ONE" appears twice | **BUG** |
| Highlight merging | Works, single entry in notebook | Works, but creates duplicates | **BUG** |
| Book metadata | Loads correctly | "Error loading book" | **BUG** |
| Typeface display | Shows selected font | Empty dropdown | **BUG** |
| Note saving | Saved and displayed | May not save | **BUG** |
| Highlight creation | Manual (click highlighter) | Automatic on selection | Different (not bug) |
| Reading position indicator | Vertical blue line | None | Missing feature |

---

## Priority Recommendations

### Fix Immediately (Blockers)
1. **TOC Navigation Bug** - Core functionality broken
2. **Duplicate Highlight Entries** - Data integrity issue

### Fix Before Release
3. **Book Detail Error** - Important feature broken
4. **Duplicate "BOOK ONE" Headers** - Content parsing issue
5. **Note Saving** - Core feature may be broken

### Fix When Possible
6. **Typeface Dropdown** - Visual issue
7. **Unexpected Note Popup** - UX polish

---

*Document generated: January 16, 2026*
*Tested by: Claude Code*
