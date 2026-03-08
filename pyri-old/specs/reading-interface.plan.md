# Reading Interface Test Plan

**Target**: `/reading-interface?book_id=27` (PDF — Bayesian Models of Cognition)
**Generated**: 2026-02-17

## Scenario 1: PDF Viewer Initialization

**Goal**: Verify Syncfusion PDF viewer loads correctly with WASM.

Steps:
1. Navigate to `/reading-interface?book_id=27`
2. Wait for `.e-pv-viewer-container` to appear (30s timeout for WASM)
3. Verify viewer container is visible
4. Verify format badge shows "PDF"
5. Take element-level screenshot of viewer container

Expected: PDF renders in viewer, format badge reads "PDF".

## Scenario 2: Header Controls Layout

**Goal**: Verify header controls render correctly after parity update.

Steps:
1. Navigate to reading interface
2. Wait for viewer to load
3. Verify `#pdf-header-controls` is visible
4. Verify `.pdf-page-input` exists with a numeric value
5. Verify `.pdf-page-total` contains "/"
6. Verify `.format-badge` shows "PDF"
7. Verify no `.pdf-prev-btn` or `.pdf-next-btn` exist (removed)
8. Take element-level screenshot of header controls

Expected: Compact header with page input, total, and PDF badge. No nav buttons.

## Scenario 3: Page Navigation via Input

**Goal**: Verify typing a page number navigates to that page.

Steps:
1. Navigate to reading interface, wait for viewer
2. Read current page number from `.pdf-page-input`
3. Clear input and type "5"
4. Press Enter
5. Wait for page to change
6. Verify page input value is "5"

Expected: PDF viewer navigates to page 5.

## Scenario 4: Zoom Controls

**Goal**: Verify zoom in/out functionality.

Steps:
1. Navigate to reading interface, wait for viewer
2. Locate zoom controls (Syncfusion built-in `.e-pv-zoom-in-btn`, `.e-pv-zoom-out-btn`)
3. Click zoom in
4. Verify zoom level changed
5. Click zoom out
6. Verify zoom level returned

Expected: Zoom buttons work and the viewer scales accordingly.

## Scenario 5: Table of Contents

**Goal**: Verify TOC navigation works.

Steps:
1. Navigate to reading interface, wait for viewer
2. Click TOC toggle button
3. Wait for TOC panel to appear
4. Click a TOC entry
5. Verify page changes to the target section

Expected: TOC opens, entries are clickable, navigation works.

## Scenario 6: Notes Tab

**Goal**: Verify notes tab is accessible and displays content.

Steps:
1. Navigate to reading interface, wait for viewer
2. Click Notes tab
3. Wait for `#notes-tab` to be visible
4. Verify notes container exists (`#notes-tab .notes-container-minimal`)

Expected: Notes tab opens and shows note container.

## Scenario 7: Visual Regression — Annotation Canvas Position

**Goal**: Catch CSS rules that displace annotation canvases (our #1 bug).

Steps:
1. Navigate to reading interface, wait for viewer
2. Wait for annotation canvas (`.e-pv-annotation-canvas`) to exist
3. Verify its computed `position` is `absolute`
4. Take element-level screenshot

Expected: Annotation canvas is positioned absolutely within the page container, not displaced.

## Do NOT Test

- Ask Pyri tab (requires Journey 2 session)
- Color picker (removed — only yellow highlights)
- Text View toggle (removed in parity update)
- Prev/Next nav buttons (removed in parity update)
