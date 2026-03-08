# Scene 1: Session Start — Test Specification

## Overview

| Attribute | Value |
|-----------|-------|
| **Scene ID** | scene-01 |
| **Title** | Session Start |
| **Duration** | ~5 minutes |
| **Prerequisites** | Phase 1 smoke tests pass |
| **Test Type** | Deterministic (feature verification) + LLM Quality |

## What This Scene Tests

A new user opens "A Brief History of Intelligence" for the first time. Pyri should:
1. Load user sketch and empty Lattice
2. Generate personalized reading objectives
3. Display welcome message acknowledging user context
4. Populate objectives in the UI

---

## Test Environment

| Service | URL | Required |
|---------|-----|----------|
| Pyri App | http://localhost:8080 | ✅ |
| Persona (Lattice) | http://localhost:8002 | ✅ |
| DSPy | http://localhost:8001 | ✅ |
| PostHog | (captures automatically) | ✅ |

**Auth Token:** `test-jwt-token-for-puppeteer`
**User ID:** `1`
**Book:** "A Brief History of Intelligence" (ID: 25)

---

## Pre-Test Setup

### 1. Ensure Clean State

Before running this test, verify:
- [ ] No active Journey 2 session exists for user 1
- [ ] User 1's Lattice can be empty OR have prior nodes (test should work either way)

### 2. User Sketch (Expected)

The test user should have a sketch similar to:
```json
{
  "background": "Software engineer with interest in AI",
  "goals": ["Understand evolutionary origins of intelligence", "Find connections to artificial intelligence"],
  "familiarity": {
    "biology": "basic",
    "neuroscience": "minimal",
    "computer_science": "expert"
  },
  "reading_style": "likes to make connections to prior knowledge"
}
```

---

## Test Steps (MUST USE BROWSER)

### Step 1: Navigate to Library
**Action:** Open browser, navigate to `http://localhost:8080/library`

**Expected:**
- Page loads without errors
- Book list is visible
- "A Brief History of Intelligence" appears in the list

**Capture:**
- Screenshot: `scene-01-step-01-library.png`
- Console errors: None expected

---

### Step 2: Select Book
**Action:** Click on "A Brief History of Intelligence" to open the reading interface

**Expected:**
- Navigation to reading interface URL (e.g., `/reading-interface?book=25`)
- Page begins loading

**Capture:**
- Screenshot: `scene-01-step-02-book-selected.png`

---

### Step 3: Wait for Session Initialization
**Action:** Wait for the reading interface to fully load and session to initialize

**Expected:**
- Reading pane shows book content (Introduction or Chapter 1)
- Session status transitions: `initializing` → `preparing` → `ready` → `active`
- No loading spinners remain after completion

**Capture:**
- Screenshot: `scene-01-step-03-session-ready.png`
- Network requests: Log all `/api/journey2/session` calls

---

### Step 4: Verify Objectives Tab
**Action:** Click on "Objectives" tab in the sidebar

**Expected:**
- Objectives tab opens
- 2-4 personalized objectives are visible
- Objectives should relate to:
  - User's AI/software background
  - Book's content about intelligence evolution
  - User's goal of connecting biology to AI

**Capture:**
- Screenshot: `scene-01-step-04-objectives.png`
- Copy exact objective text for LLM evaluation

---

### Step 5: Verify Welcome Message
**Action:** Check the chat window for Pyri's welcome message

**Expected:**
- Welcome message is present
- Message acknowledges user's background (software engineering, AI interest)
- Message references the generated objectives
- Tone is inviting, not overwhelming

**Capture:**
- Screenshot: `scene-01-step-05-chat.png`
- Copy exact welcome message text for LLM evaluation

---

### Step 6: Verify Knowledge Graph (Optional)
**Action:** Open the Knowledge Graph view

**Expected:**
- Graph loads without error
- User's existing Lattice nodes visible (if any)
- No crash or blank screen

**Capture:**
- Screenshot: `scene-01-step-06-knowledge-graph.png`

---

## Server Log Verification

After completing browser steps, check server logs for these signals:

| Signal | Expected | Verification Method |
|--------|----------|---------------------|
| `[SKETCH_LOADED]` | User sketch read | Check api-access.log |
| `[LATTICE_LOADED]` | Lattice loaded (may be empty or have nodes) | Check api-access.log |
| `[BOOK_METADATA_LOADED]` | Book info retrieved | Check api-access.log |
| `[OBJECTIVES_GENERATED]` | 2-4 objectives created | Check api-access.log |
| `[SESSION_STATUS]` | Status reached "active" | Check session API response |

**Log command:**
```bash
docker exec pyri_app_claude tail -100 /var/www/html/log/api-access.log | grep -E "(SKETCH|LATTICE|BOOK_META|OBJECTIVES|SESSION)"
```

---

## LLM Output Evaluation

### Objectives Quality Rubric

For each generated objective, evaluate:

| Criterion | 0 (Fail) | 1 (Partial) | 2 (Pass) |
|-----------|----------|-------------|----------|
| **Personalized** | Generic (could apply to anyone) | Somewhat tailored | Clearly reflects user's CS/AI background |
| **Book-Relevant** | Unrelated to book content | Vaguely related | Maps to specific book themes |
| **Actionable** | Vague aspiration | Somewhat measurable | Clear what "done" looks like |

**Minimum passing score:** 4/6 per objective

### Welcome Message Quality Rubric

| Criterion | 0 (Fail) | 1 (Partial) | 2 (Pass) |
|-----------|----------|-------------|----------|
| **Acknowledges Context** | No mention of user | Generic greeting | Mentions user's background/goals |
| **References Objectives** | No mention | Vague mention | Explains how objectives were chosen |
| **Appropriate Tone** | Robotic or overwhelming | Acceptable | Warm, inviting, concise |

**Minimum passing score:** 4/6

---

## Expected Outcomes

### PASS Criteria
- [ ] Reading interface loads without JS errors
- [ ] Session reaches "active" status
- [ ] 2-4 objectives appear in Objectives tab
- [ ] Welcome message appears in chat
- [ ] At least one objective mentions AI/computing connection
- [ ] Server logs show expected signals
- [ ] LLM outputs score ≥4/6 on rubrics

### FAIL Criteria
- [ ] Page crashes or shows HTTP error
- [ ] Session stuck in "initializing" or "preparing"
- [ ] No objectives generated
- [ ] No welcome message
- [ ] Generic objectives with no personalization
- [ ] Console shows uncaught exceptions

---

## Artifact Checklist

Tester MUST save these artifacts:

| Artifact | Filename | Required |
|----------|----------|----------|
| Library page | `scene-01-step-01-library.png` | ✅ |
| Book selected | `scene-01-step-02-book-selected.png` | ✅ |
| Session ready | `scene-01-step-03-session-ready.png` | ✅ |
| Objectives tab | `scene-01-step-04-objectives.png` | ✅ |
| Chat/welcome | `scene-01-step-05-chat.png` | ✅ |
| Knowledge graph | `scene-01-step-06-knowledge-graph.png` | Optional |
| Objectives text | `scene-01-objectives.txt` | ✅ |
| Welcome message | `scene-01-welcome-message.txt` | ✅ |
| Server logs | `scene-01-server-logs.txt` | ✅ |
| Bug notes | `scene-01-bugs.md` | If any found |
| Test result | `scene-01-result.json` | ✅ |

---

## Result JSON Format

```json
{
  "scene_id": "scene-01",
  "executor": "claude-code|codex",
  "timestamp": "ISO-8601",
  "git_commit": "commit-hash",
  "steps": [
    {
      "step": 1,
      "name": "Navigate to Library",
      "status": "pass|fail",
      "screenshot": "scene-01-step-01-library.png",
      "notes": "any observations"
    }
  ],
  "server_logs": {
    "sketch_loaded": true,
    "lattice_loaded": true,
    "objectives_generated": true,
    "session_active": true
  },
  "llm_outputs": {
    "objectives": ["objective 1 text", "objective 2 text"],
    "welcome_message": "full message text"
  },
  "bugs": [
    {
      "id": "BUG-001",
      "severity": "high|medium|low",
      "description": "description",
      "screenshot": "relevant-screenshot.png"
    }
  ],
  "overall_status": "pass|fail|partial",
  "notes": "any additional observations"
}
```

---

## Tester Instructions

### CRITICAL RULES

1. **MUST USE BROWSER** — Do not use curl/API calls to verify UI behavior. Actually navigate the browser.

2. **DO NOT STOP ON BUGS** — If you encounter a bug:
   - Document it in `scene-01-bugs.md`
   - Take a screenshot
   - CONTINUE to the next step
   - Mark the step as "fail" in results

3. **CAPTURE EVERYTHING** — When in doubt, take a screenshot. More artifacts = better debugging.

4. **SAVE LLM OUTPUTS** — Copy the exact text of objectives and welcome message. These will be evaluated by Promptfoo.

5. **CHECK CONSOLE** — After each step, check browser console for errors. Document any errors even if the UI looks correct.

### Handling Common Issues

| Issue | Action |
|-------|--------|
| Page won't load | Check Docker containers running. Document and continue. |
| Session stuck | Wait 60 seconds. If still stuck, document timeout and mark fail. |
| Objectives missing | Check if DSPy service is responding. Document and continue. |
| Welcome message missing | Take screenshot of empty chat. Document and continue. |

---

## Post-Test

After completing all steps:

1. **Organize artifacts** in `docs/tests/journey2-scenes/results/scene-01-{executor}/`
2. **Create result JSON** at `scene-01-result.json`
3. **Commit to branch** `feature/journey-2-phase-0` in `pyri_2025` repo
4. **Push to origin** so Master Architect can pull and review
5. **Report completion** to Master Architect

---

## For Master Architect Review

The Master Architect will:
1. Pull latest from branch
2. Review both tester artifacts (Claude Code + Codex)
3. Compare screenshots for consistency
4. Run Promptfoo on captured LLM outputs
5. Query PostHog for session metrics
6. Compile final Scene 1 report
