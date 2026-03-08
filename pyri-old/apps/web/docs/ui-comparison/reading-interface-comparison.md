# Reading Interface UI Comparison: Readwise Reader vs Pyri

**Date:** January 2026
**Purpose:** Identify UI improvements for Pyri's reading interface based on Readwise Reader
**Book used for comparison:** "Ancien Regime and the French Revolution" by Alexis de Tocqueville

---

## Executive Summary

This document provides a comprehensive comparison of UI elements between Readwise Reader and Pyri's reading interface. Each section identifies specific improvements that can enhance Pyri's user experience.

---

## 1. Overall Layout Comparison

### Readwise Reader
- Three-pane layout: Left sidebar (TOC) | Center (Content) | Right sidebar (Info/Notebook/Chat)
- Clean, minimal design with subtle borders
- Consistent gray/white color scheme
- Purple accent color for navigation elements

### Pyri
- Three-pane layout: Left sidebar (TOC) | Center (Content) | Right sidebar (Ask Pyri/Notes/Objectives)
- Blue accent color theme
- Similar structure but different visual polish

### Improvements Needed
| Priority | Item | Description |
|----------|------|-------------|
| Medium | Visual polish | Readwise has more refined spacing and subtle shadows |
| Low | Color consistency | Consider more muted accent colors |

---

## 2. Left Sidebar / Table of Contents

### Readwise Reader
- Book title prominently displayed at top
- Flat list of chapters without checkmarks
- Subtle indentation for nested items
- Current chapter highlighted in blue
- Truncated chapter names with ellipsis
- No search functionality visible
- Compact font sizing

### Pyri
- "Table of Contents" header with blue underline
- Search chapters input field
- Checkmarks (✓) showing completed chapters
- Current chapter highlighted in blue (more prominent)
- Longer chapter titles wrap to multiple lines
- Nested structure more visible

### Improvements Needed
| Priority | Item | Description |
|----------|------|-------------|
| High | **Chapter title truncation** | Pyri shows full chapter titles which can be very long. Readwise truncates with ellipsis |
| Medium | **Remove checkmarks or make optional** | Checkmarks add visual noise; consider making them toggleable |
| Medium | **Compact TOC mode** | Allow users to toggle between compact/expanded view |
| Low | Search placement | Search is useful but could be collapsed by default |

---

## 3. Top Toolbar / Header

### Readwise Reader (Left to Right)
1. Back arrow (←) - return to library
2. Up/Down arrows (^/v) - navigate between highlights or chapters
3. Document icon - unknown function
4. "Aa" typography button
5. (Center area - empty)
6. Four icons on right: checkbox, clock, calendar, more (...)
7. Right panel tabs: Info | Notebook | Chat | collapse button

### Pyri (Left to Right)
1. Book icon (blue) - toggle left sidebar
2. Collapse button (<)
3. Bookmark icon (green border)
4. "Aa" dropdown - typography settings
5. Info icon (i) - book info
6. Progress rings (circular indicator)
7. Two-page view icon
8. Right panel tabs: Ask Pyri | Notes | Objectives | collapse (>)

### Improvements Needed
| Priority | Item | Description |
|----------|------|-------------|
| High | **Navigation arrows** | Readwise has up/down arrows to jump between highlights - Pyri lacks this |
| High | **Back to library button** | Readwise has prominent back arrow; Pyri has no clear way to return |
| Medium | **Reading timer/clock** | Readwise shows reading time tracking |
| Medium | **Calendar/scheduling** | Readwise has reading schedule feature |
| Medium | **Checkbox/task icon** | Readwise has task completion tracking |
| Low | More menu (...) | Consolidate less-used options into overflow menu |

---

## 4. Main Content / Reading Area

### Readwise Reader
- Vertical blue line on left margin indicating current section
- Justified text alignment
- Generous margins
- Clear chapter headings with proper hierarchy
- Subtle paragraph spacing

### Pyri
- No section indicator line
- Justified text alignment (similar)
- Chapter headings in ALL CAPS (different styling)
- Similar margins and spacing

### Improvements Needed
| Priority | Item | Description |
|----------|------|-------------|
| Medium | **Section indicator** | Add vertical line showing current reading position |
| Low | Chapter heading styling | Consider matching Readwise's chapter heading style |

---

## 5. Highlight & Selection UI

### Readwise Reader Selection Toolbar
- Appears above selected text
- Four icons: Highlighter | Comment | Tag | More (...)
- Minimal, clean design
- White background with subtle shadow
- Creates highlight immediately when clicking highlighter

### Pyri Selection Toolbar
- Appears above selected text
- Three icons: X (delete) | Comment | Copy
- Similar minimal design
- Creates highlight immediately on text selection

### Improvements Needed
| Priority | Item | Description |
|----------|------|-------------|
| High | **Tag support** | Readwise has tagging for highlights - Pyri lacks this |
| High | **Highlight colors in toolbar** | Readwise allows choosing highlight color; Pyri auto-creates yellow |
| Medium | **More options menu** | Add overflow menu for additional actions |
| Medium | **Delete vs X** | Consider clearer delete icon or label |

### Highlight Display
| Feature | Readwise | Pyri |
|---------|----------|------|
| Highlight colors | Yellow (primary), can change | Yellow, Green, Blue, Purple (in notes panel) |
| Draggable handles | Yes (at start/end) | Yes (recently added) |
| Inline note indicator | Shows note icon | Shows note text below |
| Highlight hover state | Subtle darkening | Has handles appear |

---

## 6. Right Sidebar / Notes Panel

### Readwise Reader - "Info" Tab
- Book title and author with avatar
- "SUMMARY" section with AI-generated summary (Ghostreader)
- "METADATA" section: Type, Published, Length, Saved, Progress, Language
- "Edit metadata" link at bottom

### Readwise Reader - "Notebook" Tab
- "Document note" field - add notes about entire document
- "Highlights" section - list of all highlights
- "Export" and "Open" buttons at bottom

### Readwise Reader - "Chat" Tab
- AI chat interface (Ghostreader)

### Pyri - "Ask Pyri" Tab
- AI chat interface with greeting message
- Text input at bottom

### Pyri - "Notes" Tab
- "Highlights & Notes" header with color filter buttons (5 colors)
- List of highlights showing chapter info and timestamp
- Highlight text shown in cards

### Pyri - "Objectives" Tab
- Reading objectives feature (unique to Pyri)

### Improvements Needed
| Priority | Item | Description |
|----------|------|-------------|
| High | **Book info/metadata panel** | Pyri lacks the Info tab with book metadata, summary |
| High | **AI-generated summary** | Ghostreader provides chapter/book summaries |
| High | **Document-level notes** | Ability to add notes about the entire document |
| High | **Export functionality** | Button to export highlights/notes |
| Medium | **Author avatar/profile** | Visual author information |
| Medium | **Reading statistics** | Progress percentage, time remaining |
| Low | "Open" button | Open document in external app |

---

## 7. Typography Settings

### Readwise Reader
- System theme: Light | Dark | Auto (with icons)
- Text styles section:
  - Typeface: Source Serif (dropdown)
  - Font size: 18px (with +/- buttons)
  - Line spacing: 1.7 (with +/- buttons)
  - Line width: Medium (with +/- buttons)

### Pyri
- System theme: Light | Dark | Auto (with icons) ✓ Same
- Text styles section:
  - Typeface: (dropdown, appears empty)
  - Font size: 18px (with +/- buttons) ✓ Same
  - Line spacing: 2.0 (with +/- buttons) ✓ Same
  - Line width: Wide (with +/- buttons) ✓ Same

### Improvements Needed
| Priority | Item | Description |
|----------|------|-------------|
| Medium | **Typeface options** | Ensure typeface dropdown shows available fonts |
| Low | Default values | Consider matching Readwise defaults (1.7 line spacing, Medium width) |

---

## 8. Interactive Elements & Behaviors

### Features in Readwise NOT in Pyri
| Priority | Feature | Description |
|----------|---------|-------------|
| High | **Highlight navigation** | Up/down arrows to jump between highlights |
| High | **Ghostreader AI** | AI summarization, Q&A, flashcard generation |
| High | **Tags for highlights** | Organize highlights with tags |
| High | **Daily Review** | Spaced repetition for highlights |
| Medium | **Reading timer** | Track time spent reading |
| Medium | **Reading goals/streaks** | Gamification elements |
| Medium | **Keyboard shortcuts** | Extensive keyboard navigation |
| Low | **Split view** | View highlights alongside content |

### Features in Pyri NOT in Readwise
| Feature | Description |
|---------|-------------|
| **Reading Objectives** | Set and track chapter-by-chapter objectives |
| **Progress Rings** | Apple-style visual progress indicators |
| **Comprehension/Engagement Scores** | AI-calculated reading effectiveness metrics |
| **Chapter Completion Checkmarks** | Visual progress in TOC |

---

## 9. Priority Improvement Roadmap

### Phase 1: Critical (High Priority)
1. **Highlight Navigation** - Add up/down arrows to jump between highlights
2. **Back to Library Button** - Clear navigation back to library
3. **Tag Support** - Allow tagging highlights for organization
4. **Highlight Color Picker** - Choose color when creating highlight
5. **Book Info Panel** - Add metadata/info tab to right sidebar
6. **Export Highlights** - Button to export notes/highlights

### Phase 2: Important (Medium Priority)
1. **AI Summary** - Generate chapter/book summaries
2. **Document Notes** - Add notes about entire book
3. **Reading Timer** - Track reading time
4. **Chapter Title Truncation** - Truncate long titles in TOC
5. **Section Indicator** - Add reading position indicator
6. **Compact TOC Mode** - Toggle between compact/expanded

### Phase 3: Nice to Have (Low Priority)
1. **Keyboard Shortcuts** - Enhanced keyboard navigation
2. **Daily Review** - Spaced repetition system
3. **Reading Streaks** - Gamification
4. **Split View** - Side-by-side highlights view
5. **Color Theme Refinement** - More subtle accent colors

---

## 10. Screenshots Reference

All screenshots are stored in: `docs/ui-comparison/screenshots/`

| Screenshot | Description |
|------------|-------------|
| readwise-overview.jpg | Full Readwise Reader interface |
| pyri-overview.jpg | Full Pyri reading interface |
| readwise-toolbar.jpg | Readwise top toolbar |
| pyri-toolbar.jpg | Pyri top toolbar |
| readwise-selection-toolbar.jpg | Readwise highlight creation toolbar |
| pyri-selection-toolbar.jpg | Pyri highlight creation toolbar |
| readwise-typography.jpg | Readwise typography settings |
| pyri-typography.jpg | Pyri typography settings |
| readwise-notebook.jpg | Readwise Notebook panel |
| pyri-notes.jpg | Pyri Notes panel |
| readwise-info.jpg | Readwise Info panel with metadata |

---

## Appendix: Feature Mapping

| Readwise Feature | Pyri Equivalent | Status |
|------------------|-----------------|--------|
| Table of Contents | Table of Contents | ✓ Implemented |
| Highlights | Highlights | ✓ Implemented |
| Notes | Notes | ✓ Implemented |
| Draggable handles | Draggable handles | ✓ Implemented (Jan 2026) |
| Typography settings | Typography settings | ✓ Implemented |
| Dark mode | Dark mode | ✓ Implemented |
| AI Chat | Ask Pyri | ✓ Implemented |
| Ghostreader Summary | - | Not implemented |
| Tags | - | Not implemented |
| Export | - | Not implemented |
| Daily Review | - | Not implemented |
| Reading timer | - | Not implemented |
| Highlight navigation | - | Not implemented |
| Document notes | - | Not implemented |
| Book metadata panel | - | Not implemented |

---

*Document generated: January 2026*
*Next review: After Phase 1 implementation*
