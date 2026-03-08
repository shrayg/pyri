# EPUB Import Bugs - Pyri vs Readwise Comparison

**Date:** January 16, 2026
**Testing Environment:** Pyri (localhost:8080) vs Readwise Reader
**Books Tested:** 8 EPUBs

---

## Executive Summary

This document identifies **NEW bugs** found during EPUB import comparison between Pyri (port 8080) and Readwise Reader. Bugs already documented in `critical-ui-bugs.md` (TOC off-by-one, duplicate "BOOK ONE" headers, duplicate highlights, Book Detail error, typeface dropdown, note saving, unexpected note popup) are NOT repeated here.

### Critical Findings

| Severity | Bug | Books Affected |
|----------|-----|----------------|
| **CRITICAL** | Infinite loading - book never loads | The Iliad (ID 19) |
| **LOW** | `[Cover]` brackets visible in TOC | 秦汉史讲义, Breakneck, I Who Have Never Known Men |
| **LOW** | Duplicate Cover entries in TOC | Breakneck, I Who Have Never Known Men |

---

## Bug #1: Infinite Loading (CRITICAL)

**Severity:** CRITICAL
**Book:** The Iliad (ID 19)
**URL:** http://localhost:8080/reading-interface?book_id=19

### Description
The reading interface never finishes loading. The page shows "Loading table of contents..." and "Loading book content..." indefinitely (tested for 5+ seconds).

### Steps to Reproduce
1. Navigate to `http://localhost:8080/reading-interface?book_id=19`
2. Wait for page to load
3. Page never completes loading - spinners continue indefinitely

### Expected Behavior
Book content and TOC should load within a few seconds.

### Actual Behavior
Infinite loading spinner/state. Book is completely unreadable.

### Comparison with Readwise
Readwise loads The Iliad instantly with full TOC and beautiful cover image display.

### Impact
**BLOCKER** - Users cannot read this book at all.

---

## Bug #2: `[Cover]` Brackets in TOC (LOW)

**Severity:** LOW
**Books Affected:** 秦汉史讲义 (ID 20), Breakneck (ID 23), I Who Have Never Known Men (ID 24)

### Description
The Table of Contents displays `[Cover]` with square brackets as a TOC entry, which appears to be internal labeling that should not be user-visible.

### Expected Behavior
Cover entry should either:
- Be labeled simply as "Cover" (no brackets)
- Not appear in TOC at all (like Readwise)

### Actual Behavior
`[Cover]` with brackets is shown as a clickable TOC item.

### Impact
Minor visual issue - cosmetic only.

---

## Bug #3: Duplicate Cover Entries (LOW)

**Severity:** LOW
**Books Affected:** Breakneck (ID 23), I Who Have Never Known Men (ID 24)

### Description
Both `[Cover]` and `Cover` appear as separate entries in the TOC.

### Expected Behavior
Only one cover entry (or none) should appear.

### Actual Behavior
Two entries: `[Cover]` and `Cover` both appear in TOC.

### Impact
Minor visual issue - cosmetic only.

---

## Books Tested on Port 8080 - Summary

| Book ID | Title | Status | Notes |
|---------|-------|--------|-------|
| 15 | Goddess of the Market | ✅ WORKS | No issues found |
| 18 | Ancien Regime | ✅ WORKS | Has known TOC off-by-one bug (documented elsewhere) |
| 19 | The Iliad | ❌ **CRITICAL BUG** | Infinite loading |
| 20 | 秦汉史讲义 | ✅ WORKS | Cover displays! Minor: `[Cover]` in TOC |
| 21 | Milton Friedman | ✅ WORKS | No issues found |
| 22 | How to Take Smart Notes | ✅ WORKS | No issues found |
| 23 | Breakneck | ✅ WORKS | Cover displays! Minor: `[Cover]` + duplicate entries |
| 24 | I Who Have Never Known Men | ✅ WORKS | Minor: `[Cover]` + duplicate entries |

### Summary: 7 of 8 books work correctly on port 8080

---

## Comparison with Readwise

| Feature | Readwise | Pyri (Port 8080) |
|---------|----------|------------------|
| Cover images | ✅ Always displays | ✅ Works for most books |
| TOC structure | ✅ Clean labels | ⚠️ `[Cover]` brackets on some books |
| Content formatting | ✅ Excellent | ✅ Good |
| Load reliability | ✅ All books load | ❌ The Iliad fails to load |
| Chinese book support | ✅ Works | ✅ Works |

---

## Priority Fix Recommendations

### Immediate (Blocker)
1. **Fix infinite loading for The Iliad (ID 19)** - Investigate why this specific book never loads

### Nice to Have (Cosmetic)
2. Remove `[Cover]` brackets from TOC labels
3. Deduplicate Cover entries in TOC

---

*Document generated: January 16, 2026*
*Tested by: Claude Code*
*All testing performed on http://localhost:8080*
*Reference: Readwise Reader (read.readwise.io)*
