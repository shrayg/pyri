# Scene 1 Bugs - Claude Code Execution

## BUG-001: Objectives not auto-generated on session start

**Severity:** HIGH

**Description:** When a user opens a book in the reading interface, no reading objectives are automatically generated. The Objectives tab shows "No reading objectives yet" and requires the user to manually click "Generate".

**Expected Behavior:** Per test spec, Pyri should automatically generate 2-4 personalized reading objectives based on user sketch + book metadata when the session starts.

**Actual Behavior:** Objectives tab is empty. User must manually trigger generation.

**Screenshot:** scene-01-step-04-objectives.png

---

## BUG-002: Objective generation API returns 400 Bad Request

**Severity:** HIGH

**Description:** When clicking the "Generate" button in the Objectives tab, the API call fails with HTTP 400.

**API Endpoint:** `POST /api/reading-interface---?action=generate_objective`

**HTTP Status:** 400 Bad Request

**Console Error:** `Failed to generate objective: Object`

**Root Cause:** Unknown - need to check backend logs for details.

**Screenshot:** N/A (no visible error in UI, only console)

---

## BUG-003: Welcome message is generic, not personalized

**Severity:** MEDIUM

**Description:** The welcome message in the Ask Pyri chat tab is generic and does not acknowledge the user's background, goals, or the generated objectives.

**Expected Behavior:** Per test spec, welcome message should:
- Acknowledge user's background (software engineering, AI interest)
- Reference the generated objectives
- Be contextually relevant to the book

**Actual Behavior:** Generic message: "Hello! I'm Pyri, your reading companion. Highlight text or ask a question and I'll help you unpack it."

**Screenshot:** scene-01-step-05-chat.png

---

## BUG-004: Socket authentication fails on page load

**Severity:** LOW (for this test, may be higher for other features)

**Description:** On page load, socket connection fails due to missing JWT token.

**Console Errors:**
```
Failed to connect socket: Error: No JWT token available for socket authentication
ThoughtCaptureManager: Failed to initialize socket: Error: No JWT token available for socket authentication
```

**Impact:** ThoughtCaptureManager cannot initialize. May affect real-time features.

**Note:** Setting auth_token in localStorage before navigation may resolve this, but the app should handle authentication more gracefully.

---

## Summary

| Bug ID | Severity | Component | Status |
|--------|----------|-----------|--------|
| BUG-001 | HIGH | Objectives auto-generation | Open |
| BUG-002 | HIGH | Objectives API | Open |
| BUG-003 | MEDIUM | Welcome message personalization | Open |
| BUG-004 | LOW | Socket authentication | Open |
