# Comprehensive EPUB Formatting Bug Analysis - Pyri vs Readwise

**Date:** January 16, 2026
**Updated:** January 16, 2026 - Bug fixes applied
**Testing Environment:** Pyri (http://localhost:8080) vs Readwise Reader
**Books Tested:** 9 EPUBs
**Methodology:** Deep comparison using Readwise as the golden standard

---

## Executive Summary

This document provides a **comprehensive analysis** of EPUB rendering differences between Pyri and Readwise Reader. Issues are categorized by severity and include specific books affected.

### Bug Summary Table

| Severity | Bug ID | Bug Description | Status | Fix Details |
|----------|--------|-----------------|--------|-------------|
| **CRITICAL** | BUG-001 | Infinite loading - book never loads | ✅ FIXED | Was auth config error, not EPUB parsing |
| **HIGH** | BUG-002 | Cover image bleeding into Title Page | ✅ FIXED | Skip duplicate cover TOC entries |
| **HIGH** | BUG-003 | Section content bleeding | ✅ ANALYZED | UX design difference (continuous scroll) |
| **MEDIUM** | BUG-004 | `[Cover]` brackets visible in TOC | ✅ FIXED | Changed placeholder to "Cover" |
| **MEDIUM** | BUG-005 | Duplicate Cover entries in TOC | ✅ FIXED | Fixed by BUG-002 fix |
| **MEDIUM** | BUG-006 | Title formatting differences | ⚠️ DEFERRED | CSS/frontend styling issue |
| **MEDIUM** | BUG-007 | Translator/contributor font styling | ⚠️ DEFERRED | CSS/frontend styling issue |
| **LOW** | BUG-008 | Unusual characters `|>` in content | ✅ NOT FOUND | Not reproducible in current data |
| **LOW** | BUG-009 | Multiple "References" entries in TOC | ✅ ANALYZED | Actual book structure, not a bug |
| **NEW** | BUG-010 | Calibre split files not merged | ✅ FIXED | Added `_split_NNN` pattern detection |

---

## Detailed Bug Descriptions

### BUG-001: Infinite Loading (CRITICAL)

**Severity:** CRITICAL - BLOCKER
**Books Affected:** The Iliad (ID 19)
**Screenshot:** `screenshots/pyri-iliad-infinite-loading-bug.gif`

#### Description
The reading interface never finishes loading. After 5+ seconds, the page still shows:
- "Loading table of contents..."
- "Loading book content..."

#### Steps to Reproduce
1. Navigate to `http://localhost:8080/reading-interface?book_id=19`
2. Wait for page to load
3. Page never completes loading

#### Expected Behavior
Book content and TOC should load within a few seconds.

#### Comparison with Readwise
Readwise loads The Iliad instantly with full TOC and content.

#### Impact
**BLOCKER** - Users cannot read this book at all.

#### Root Cause Investigation
Likely causes:
- Large EPUB file causing timeout
- Complex EPUB structure not handled by parser
- Specific EPUB features (footnotes, poetry formatting) causing parsing failure

---

### BUG-002: Cover Image Bleeding into Title Page (HIGH)

**Severity:** HIGH
**Books Affected:** I Who Have Never Known Men (ID 24), Breakneck (ID 23)
**Screenshot:** `screenshots/pyri-book1-title-page.gif`, `screenshots/pyri-book2-cover-bleed-title.gif`

#### Description
When viewing the Title Page section, the cover image(s) appear at the TOP of the content area before the actual title page content. In some books (like "I Who Have Never Known Men"), TWO cover images appear (front and back cover).

#### Expected Behavior (Readwise)
Title Page shows ONLY:
- Author name
- Book title
- Translator/contributor credits
- Publisher name
- NO cover images

#### Actual Behavior (Pyri)
Title Page shows:
- Cover image(s) at the top
- THEN the title page content below

#### Impact
Visual clutter and confusion. Users see redundant cover images when navigating to Title Page.

#### Root Cause
EPUB parser is not properly separating cover content from title page content. The content from the cover XHTML file is being included when rendering the title page.

---

### BUG-003: Section Content Bleeding (HIGH)

**Severity:** HIGH
**Books Affected:** I Who Have Never Known Men (ID 24)
**Screenshot:** `screenshots/pyri-book1-introduction-dedication-bleed.gif`

#### Description
When viewing the Introduction section, the Dedication text ("To Denise Geilfus In friendship") appears ABOVE the Introduction header.

#### Expected Behavior (Readwise)
Each section should only display its own content. Introduction should start with "Introduction" header.

#### Actual Behavior (Pyri)
Dedication text bleeds into the Introduction section.

#### Impact
Confusing reading experience. Section boundaries are not properly maintained.

#### Root Cause
EPUB parser is not correctly identifying section boundaries based on EPUB spine/manifest structure.

---

### BUG-004: `[Cover]` Brackets in TOC (MEDIUM)

**Severity:** MEDIUM
**Books Affected:** I Who Have Never Known Men, Breakneck, 秦汉史讲义
**Screenshot:** `screenshots/pyri-book1-cover-page.gif`

#### Description
The Table of Contents displays `[Cover]` with square brackets as the first TOC entry. This appears to be internal EPUB labeling that should not be user-visible.

#### Expected Behavior
- Cover entry should be labeled simply as "Cover" (no brackets)
- OR not appear in TOC at all (like Readwise handles some books)

#### Actual Behavior
`[Cover]` with brackets is shown as a clickable TOC item.

#### Impact
Minor visual issue - cosmetic, but unprofessional appearance.

#### Root Cause
TOC extraction is including raw NCX/NAV labels without cleaning up internal formatting.

---

### BUG-005: Duplicate Cover Entries (MEDIUM)

**Severity:** MEDIUM
**Books Affected:** I Who Have Never Known Men, Breakneck

#### Description
Both `[Cover]` and `Cover` appear as separate entries in the TOC, creating redundant navigation items.

#### Expected Behavior
Only one cover entry (or none) should appear.

#### Actual Behavior
Two entries: `[Cover]` AND `Cover` both appear in TOC.

#### Impact
Confusing TOC with duplicate entries.

---

### BUG-006: Title Formatting Differences (MEDIUM)

**Severity:** MEDIUM
**Books Affected:** I Who Have Never Known Men

#### Description
The book title on the Title Page has different formatting:

| Element | Readwise | Pyri |
|---------|----------|------|
| Book title | ALL CAPS with letter-spacing | Title Case, no letter-spacing |
| Author name | ALL CAPS, bold serif | ALL CAPS, but different styling |

#### Expected Behavior
Title should inherit CSS styling from EPUB.

#### Actual Behavior
CSS styling for letter-spacing and font variants is not being applied.

---

### BUG-007: Translator/Contributor Font Styling (MEDIUM)

**Severity:** MEDIUM
**Books Affected:** I Who Have Never Known Men

#### Description
Translator and contributor names have different font styling:

| Element | Readwise | Pyri |
|---------|----------|------|
| "Ros Schwartz" | Italics | Bold |
| "Sophie Mackintosh" | Italics | Bold |
| "TRANSLATED FROM THE FRENCH BY" | Small caps | ALL CAPS |

#### Root Cause
CSS `font-style: italic` and `font-variant: small-caps` not being preserved from EPUB stylesheet.

---

### BUG-008: Unusual Characters in Content (LOW)

**Severity:** LOW
**Books Affected:** Mental Models in Cognitive Science (ID 17)

#### Description
Strange characters `|>` appear at the top of the content area.

#### Root Cause
Likely EPUB markup or special characters not being properly parsed/cleaned.

---

### BUG-009: Multiple Duplicate "References" Entries (LOW)

**Severity:** LOW
**Books Affected:** Mental Models in Cognitive Science (ID 17)

#### Description
The TOC contains approximately 12 separate "References" entries, all with the same label.

#### Root Cause
Either EPUB has unusual structure, or TOC extraction is creating duplicate entries for the same section.

---

## Books Tested - Summary Matrix

| Book ID | Title | Loads? | [Cover] Bug | Cover Bleed | Section Bleed | Other Issues |
|---------|-------|--------|-------------|-------------|---------------|--------------|
| 24 | I Who Have Never Known Men | ✅ | ✅ YES | ✅ YES | ✅ YES | Font styling |
| 23 | Breakneck | ✅ | ✅ YES | ✅ YES | ❌ | - |
| 22 | How to Take Smart Notes | ✅ | ❌ | ❌ | ❌ | Clean |
| 21 | Milton Friedman | ✅ | ❌ | ❌ | ❌ | Clean |
| 20 | 秦汉史讲义 | ✅ | ✅ YES | ❌ | ❌ | Chinese OK |
| 19 | The Iliad | ❌ FAIL | N/A | N/A | N/A | Infinite load |
| 18 | Ancien Regime | ✅ | ❌ | ❌ | ❌ | Clean |
| 17 | Mental Models | ✅ | ❌ | ❌ | ❌ | `|>` chars, dup References |
| 15 | Goddess of the Market | ✅ | ❌ | ❌ | ❌ | Clean |

### Summary Statistics
- **8 of 9 books load correctly** (89% success rate)
- **1 CRITICAL failure** (The Iliad)
- **3 books have `[Cover]` bracket issue** (33%)
- **2 books have cover bleeding issue** (22%)
- **5 books are completely clean** (56%)

---

## Priority Fix Recommendations

### Immediate (CRITICAL - Blockers)
1. **BUG-001: Fix infinite loading for The Iliad** - Investigate why this specific EPUB fails to load

### High Priority (Fix Before Release)
2. **BUG-002: Fix cover image bleeding into Title Page** - Ensure proper section boundary detection
3. **BUG-003: Fix section content bleeding** - Dedication bleeding into Introduction

### Medium Priority (Cosmetic/UX)
4. **BUG-004: Remove `[Cover]` brackets** - Clean TOC labels during extraction
5. **BUG-005: Deduplicate Cover entries** - Prevent duplicate TOC entries
6. **BUG-006/007: Preserve CSS styling** - Font-style, font-variant, letter-spacing

### Low Priority (Nice to Have)
8. **BUG-008: Clean unusual characters** - Filter `|>` and similar artifacts
9. **BUG-009: Deduplicate References entries** - Handle unusual EPUB TOC structures

---

## Screenshots Reference

All screenshots are stored in: `docs/epub-import-bugs/screenshots/`

| Screenshot | Description |
|------------|-------------|
| pyri-book1-title-page.gif | Pyri - I Who Have Never Known Men Title Page |
| pyri-book1-cover-page.gif | Pyri - I Who Have Never Known Men Cover Page |
| pyri-book1-introduction-dedication-bleed.gif | Pyri - Dedication bleeding into Introduction |
| pyri-book2-cover-bleed-title.gif | Pyri - Breakneck cover bleeding into Title |
| pyri-iliad-infinite-loading-bug.gif | Pyri - The Iliad infinite loading |
| readwise-book1-title-page.gif | Readwise - I Who Have Never Known Men Title Page (reference) |

---

## Technical Investigation Notes

### Files to Investigate
- `components/parsers/RobustEpubParser.php` - Main EPUB parsing logic
- TOC extraction code - NCX/NAV parsing
- Section rendering code - Content boundary detection
- CSS handling - Style preservation

### Comparison Reference
- **Reference file:** `components/parsers/okular-epub-converter-reference.cpp`
- **Readwise behavior:** Serves as golden standard for correct rendering

---

*Document generated: January 16, 2026*
*Tested by: Claude Code*
*Test environment: http://localhost:8080*
*Reference: Readwise Reader (read.readwise.io)*
