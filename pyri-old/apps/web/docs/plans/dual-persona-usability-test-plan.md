# Dual-Persona Usability Test Plan: Laws of Thought in Pyri

## Overview

Two agents test Pyri from complementary perspectives:

- **Dr. Maryanne Wolf** — World-renowned reading researcher. Browser-only. Non-technical. Reads *The Laws of Thought* by Tom Griffiths in Pyri and experiences the product as a real user would.
- **Backend Developer** — Senior engineer who built Pyri. Observes every backend event triggered by Dr. Wolf's actions. Logs, APIs, database state, Neo4j graph changes. Documents bugs without fixing them.

**Deliverables:** Two separate reports. No bugs are fixed during this test.

**Execution:** Interleaved. Dr. Wolf performs each step. After each critical step (book open, highlights, chat, KG visit), the backend developer immediately checks logs and DB state before Dr. Wolf continues. This prevents log staleness and enables step-by-step correlation.

---

## Chapter Mapping (EPUB → DB → Files)

The EPUB parser splits the book into numbered sections. These DO NOT match the book's own chapter numbering.

| Book Section | TOC Label in Pyri | `chapter_number` (DB) | HTML File |
|---|---|---|---|
| Cover | Cover | 1 | `chapter_1.html` |
| Title Page | Title Page | 2 | `chapter_2.html` |
| Copyright | Copyright Notice | 3 | `chapter_3.html` |
| Dedication | To my teachers and my students | 4 | `chapter_4.html` |
| **Epigraph** | **Epigraph** | **5** | `chapter_5.html` |
| **Introduction** | **So let's begin ...** | **6** | `chapter_6.html` |
| **Chapter 1** | **1. Turning Aristotle into Arithmetic** | **7** | `chapter_7.html` |
| Chapter 2 | 2. Computing a Cognitive Revolution | 8 | `chapter_8.html` |

**Important:** When querying `highlights` or `book_content` tables, use `chapter_number` values from this table, NOT the book's own chapter numbers.

---

## Known Bug Reference

These bugs were found during the Feb 14, 2026 testing session. Bugs #1, #3, #4 are fixed in the working tree but NOT yet committed.

| Bug # | Description | Root Cause | Fix Location | Fix Status |
|-------|-------------|------------|--------------|------------|
| 1 | "GEORGE OOLE" — B missing from epigraph | `HTMLNormalizer.php` regex `[\s&nbsp;]` is a character class that matches individual letters b,n,s,p — stripping `<span class="CAP">B</span>` | `apps/web/components/parsers/robust/HTMLNormalizer.php` — 3 regex patterns changed from `[\s&nbsp;]*` to `(\s|&nbsp;)*` | Fixed, uncommitted |
| 2 | Highlight embedding fails — `cannot adapt type 'dict'` | `postgres_service.py:146` — psycopg2 can't serialize Python dict as SQL parameter | `apps/ai/app/services/postgres_service.py` + `apps/ai/app/routers/embeddings_router.py` | **OPEN — not fixed** |
| 3 | Journey 2 session stuck at `initializing` forever | `reading-interface-modular.js:298-300` — resume logic grouped `initializing` with `preparing`, skipping the prepare step | `apps/web/s3/assets/js/reading-interface-modular.js` — `initializing` now falls through to prepare | Fixed, uncommitted |
| 4 | Lattice graph endpoint returns 500 | `lattice_schema.py` — V3 fields (confidence_alpha, etc.) had no defaults, causing Pydantic validation failure for pre-V3 Neo4j nodes | `apps/ai/app/models/lattice_schema.py` — added backward-compatible defaults | Fixed, uncommitted |

---

## Pre-Flight Checklist

Before launching, verify each item with the provided command:

- [x] Failed Journey 2 session deleted from MySQL
- [ ] AI service healthy:
  ```bash
  curl -s http://localhost:8003/lattice/health
  # Expected: {"status":"healthy","neo4j_connected":true,...}
  ```
- [ ] Neo4j connected (check `neo4j_connected: true` in health response)
- [ ] Book 29 exists and has content:
  ```bash
  docker exec pyri_mysql_2026_claude mysql -u root -ppyri_root_pw pyri \
    -e "SELECT COUNT(*) as chapters FROM book_content WHERE book_id=29" 2>/dev/null
  # Expected: 31 rows (30 numbered chapters + 1 metadata row with NULL chapter_number)
  ```
- [ ] Bug #1 fix applied — verify regex in HTMLNormalizer:
  ```bash
  grep -c '(\s|&nbsp;)' apps/web/components/parsers/robust/HTMLNormalizer.php
  # Expected: 3 (three occurrences of the fixed pattern)
  ```
- [ ] Bug #3 fix applied — verify session resume logic:
  ```bash
  grep "serverStatus === 'initializing'" apps/web/s3/assets/js/reading-interface-modular.js
  # Should show the line with 'failed' (fall-through), NOT grouped with 'preparing'
  ```
- [ ] Bug #4 fix applied — verify lattice defaults:
  ```bash
  grep "default=1.0, ge=1.0" apps/ai/app/models/lattice_schema.py
  # Should match confidence_alpha default
  ```
- [ ] No stale Journey 2 sessions for user 1 / book 29:
  ```bash
  docker exec pyri_mysql_2026_claude mysql -u root -ppyri_root_pw pyri \
    -e "SELECT id, status FROM journey2_sessions WHERE user_id=1 AND book_id=29" 2>/dev/null
  # Expected: Empty set
  ```

---

## UI Element Reference (CSS Selectors for Browser Agent)

The Dr. Wolf agent uses Chrome browser tools. All interactions target these DOM elements:

### Reading Interface Layout
| Element | Selector | Type | Notes |
|---------|----------|------|-------|
| Left pane (TOC) | `#left-pane` | div | Contains TOC list |
| Center pane (text) | `.center-pane` (wrapper) or `#book-content` (scrollable content) | div | Main reading area |
| Right pane (sidebar) | `#right-pane` | div | Chat/Notes/Objectives |
| TOC list items | `#toc-container .toc-item` | div elements | Click to navigate chapters |

### Typography Controls (inside settings dropdown)
| Element | Selector | Type | Notes |
|---------|----------|------|-------|
| Font family dropdown | `#font-family-select` | `<select>` | Options: Source Serif Pro, Georgia, Literata, Inter, Open Sans, OpenDyslexic |
| Font size decrease | `#font-size-decrease` | button | `-` button |
| Font size increase | `#font-size-increase` | button | `+` button |
| Font size display | `#font-size-display` | span | Shows current px, default "18px" |
| Line spacing decrease | `#line-spacing-decrease` | button | `-` button |
| Line spacing increase | `#line-spacing-increase` | button | `+` button |
| Line spacing display | `#line-spacing-display` | span | Shows current value, default "1.7" |

### Selection Toolbar (appears on text selection)
| Element | Selector | Type | Notes |
|---------|----------|------|-------|
| Toolbar container | `#pyri-selection-toolbar` | div | Appears near selected text |
| Delete highlight | `#dismiss-selection` | button | X icon — removes highlight |
| **Add note** | **`#add-note`** | **button** | **Speech bubble icon — opens note modal** |
| Copy text | `#copy-text` | button | Clipboard icon |
| Chat with Pyri | `#talk-to-pyri` | button | Chat bubble icon — sends selection to chat |

### Note Modal (Bootstrap modal, opened by `#add-note`)
| Element | Selector | Type | Notes |
|---------|----------|------|-------|
| Modal container | `#noteModal` | div | Bootstrap `.modal` |
| Selected text preview | `#selected-text-preview` | div | Shows what was selected |
| Note text area | `#note-content` | textarea | Optional note text |
| Yellow color button | `.color-btn[data-color="yellow"]` | button | In `.color-picker` div |
| Green color button | `.color-btn[data-color="green"]` | button | |
| Blue color button | `.color-btn[data-color="blue"]` | button | |
| Purple color button | `.color-btn[data-color="purple"]` | button | |
| Save button | `#save-note` | button | Saves highlight + optional note |
| Cancel button | `[data-bs-dismiss="modal"]` | button | Closes without saving |

### Sidebar Tabs
| Element | Selector | Type | Notes |
|---------|----------|------|-------|
| Ask Pyri tab trigger | `.pane-tab[data-target="chat-tab"]` | div | Click to show chat |
| Notes tab trigger | `.pane-tab[data-target="notes-tab"]` | div | Click to show highlights |
| Objectives tab trigger | `.pane-tab[data-target="objectives-tab"]` | div | Click to show objectives |
| Chat tab content | `#chat-tab` | div | Contains chat panel |
| Notes tab content | `#notes-tab` | div | Contains highlights list |
| Chat input | `.pyri-message-input` | textarea | Type message here |
| Notes list | `#notes-list` | div | Contains highlight items |

### Knowledge Graph
| Element | Selector | Notes |
|---------|----------|-------|
| Mental Model button | `#mental-model-btn` | In left pane toolbar. Navigates to `/knowledge-graph?return_to=reading-interface&book_id=29` |

### Highlight UX Flow (CRITICAL — applies to ALL highlight steps)

There are NO color buttons in the selection toolbar. The ONLY way to create a highlight is through the note modal:

1. **Select text** in the reading area (click and drag)
2. **Selection toolbar** (`#pyri-selection-toolbar`) appears near the selection
3. **Click `#add-note`** (speech bubble icon) — this opens the note modal
4. **Note modal** (`#noteModal`) opens showing:
   - Selected text preview at top
   - Note textarea (optional — leave blank for highlight-only)
   - Color picker with 4 buttons: yellow, green, blue, purple
5. **Click a color button** (e.g., `.color-btn[data-color="yellow"]`)
6. **Optionally type a note** in `#note-content`
7. **Click `#save-note`** to save

For "highlight-only" steps (no annotation): open the modal, select color, leave note blank, click Save.

---

## Timing & Wait Instructions

| After This Action | Wait For | How to Check | Max Wait |
|---|---|---|---|
| Open book (Step 4) | Journey 2 session creation + prepare | Query `journey2_sessions` table | 30 seconds |
| Session prepare | Pre-read pipeline to start (`analytical_running`) | Check AI service logs for `inspectionalRead` | 60 seconds |
| Save a highlight | Highlight in MySQL + trigger fire | Query `highlights` table | 5 seconds |
| Send chat message | Pyri response | Watch chat panel for response text | 30 seconds |
| Navigate to KG page | Graph API response + render | Screenshot shows graph nodes | 15 seconds |

If any wait exceeds max, record as a bug and continue.

---

## Agent 1: Dr. Maryanne Wolf — Full Script

### Persona Brief

Dr. Wolf is a cognitive neuroscientist who authored *Proust and the Squid* and *Reader, Come Home*. She met Haihao on January 30, 2026, where she described comprehension as: attention → perception → language → analogical checking → inference → empathy → critical analysis → integration → insight/contemplation. She called deep reading "everything everywhere all at once." She is warm, intellectually curious, deeply humanistic, and slightly skeptical of technology. She forces herself off screens daily. She agreed to test Pyri because she believes in its mission — but will judge it on whether it genuinely supports deep reading.

From the meeting, she knows Pyri tracks mental model construction, is a "reading companion" (scaffolding, not replacement), and the effortful vs. efficient distinction. She does NOT know what the interface looks like, how highlighting works, what a "lattice" is, or any technical terminology.

### Scripted Steps

Each step has: **Action** (what she does), **Expected Result** (what should happen), **Actual Result** (filled in during test), **Emotion** (filled in during test).

---

#### STEP 1: Navigate to Library

**Action:** Open Chrome. Navigate to `http://localhost:8090/library`.

**Expected Result:** Library page loads. May show empty or existing books. Need to set auth first.

| Field | Value |
|-------|-------|
| Actual Result | *(fill during test)* |
| Emotion | *(fill during test)* |
| Bug? | *(yes/no + description)* |

---

#### STEP 2: Authenticate

**Action:** Set auth tokens via browser console (this simulates Dr. Wolf being logged in — she wouldn't actually do this, but the test agent must):
```javascript
localStorage.setItem('auth_token', 'test-jwt-token-for-puppeteer');
localStorage.setItem('user_id', '1');
```
Then refresh the page.

**Expected Result:** Library loads with books visible. Book cards appear in a grid or list. "The Laws of Thought" should be among them.

| Field | Value |
|-------|-------|
| Actual Result | *(fill during test)* |
| Emotion | *(fill during test)* |
| Bug? | *(yes/no + description)* |

---

#### STEP 3: First Impression of Library

**Action:** Look at the library page. Take a screenshot. Observe: layout, colors, typography, book covers, navigation, filters.

**Dr. Wolf's inner monologue (expected):** *"Is this a place for serious reading? Or does it feel like a tech dashboard? Haihao told me this was about deep reading — does the environment set that tone?"*

**What she's looking for:**
- Does it feel like a bookshelf or a spreadsheet?
- Are the book covers visible and inviting?
- Is the typography warm or clinical?
- Can she quickly find "The Laws of Thought"?

| Field | Value |
|-------|-------|
| Actual Result | *(fill during test)* |
| Emotion | *(first impression — one sentence)* |
| Bug? | *(yes/no + description)* |

---

#### STEP 4: Find and Open "The Laws of Thought"

**Action:** Locate book 29 ("The Laws of Thought" by Tom Griffiths) in the library. Click on it.

**Expected Result:** Navigates to `http://localhost:8090/reading-interface?book_id=29`. Reading interface loads with three-pane layout: left (TOC), center (book text), right (chat/notes sidebar).

| Field | Value |
|-------|-------|
| Actual Result | *(fill during test)* |
| Emotion | *(fill during test)* |
| Bug? | *(yes/no + description)* |

---

#### STEP 5: First Impression of Reading Interface

**Action:** Take a screenshot of the reading interface. Observe: the three-pane layout, font, font size, line spacing, the sidebar tabs (Ask Pyri, Notes, Objectives), the TOC on the left, the progress bar.

**Dr. Wolf's inner monologue (expected):** *"Three panes... that's a lot happening on screen. When I read, I want the text to breathe. Is there enough whitespace? The sidebar — is it inviting or distracting? Can I collapse it?"*

**What she's evaluating:**
- Does the reading area feel spacious enough for deep reading?
- Is the font a serif or sans-serif? (She'd strongly prefer serif for sustained reading)
- Is the line spacing comfortable?
- Does the sidebar feel like a companion or an intrusion?
- Can she see the table of contents and navigate easily?

| Field | Value |
|-------|-------|
| Actual Result | *(fill during test)* |
| Emotion | *(describe: inviting? overwhelming? clinical? warm?)* |
| Bug? | *(yes/no + description)* |

---

#### STEP 6: Adjust Reading Preferences

**Action:** Find the typography controls (font selector, size, line spacing). Change the font to a serif typeface (Source Serif Pro or Georgia or Literata). Increase line spacing one notch. Adjust line width if possible.

**Dr. Wolf's inner monologue (expected):** *"Good — they let me choose a font. I want something that feels like a book, not a screen. Let me open up the spacing... yes, that's better. Now the text can breathe."*

**Expected Result:** Text updates immediately in the reading area. No page reload. The changes persist.

| Field | Value |
|-------|-------|
| Font chosen | *(fill during test)* |
| Actual Result | *(did styling controls work? responsive?)* |
| Emotion | *(satisfied? frustrated? delighted?)* |
| Bug? | *(yes/no + description)* |

---

#### STEP 7: Navigate to the Epigraph

**Action:** Using the TOC on the left, or by scrolling/navigating, find the Epigraph. It should be one of the early sections.

**The text she should see:**

> *To unfold the secret laws and relations of those high faculties of thought by which all beyond the merely perceptive knowledge of the world and of ourselves is attained or matured, is an object which does not stand in need of commendation to a rational mind.*
> — GEORGE BOOLE

**Dr. Wolf's inner monologue (expected):** *"George Boole... the father of Boolean algebra. Griffiths is starting with him. And this quote — 'the secret laws and relations of those high faculties of thought' — that's exactly what we're all still chasing."*

**What to verify:** The name "GEORGE BOOLE" should display with the B present (Bug #1 was fixed). If the B is missing, this is a regression.

| Field | Value |
|-------|-------|
| Actual Result | *(is "GEORGE BOOLE" rendered correctly with the B?)* |
| Emotion | *(fill during test)* |
| Bug? | *(yes/no — specifically check for missing B)* |

---

#### STEP 8: Navigate to the Introduction

**Action:** Click on "So let's begin ..." in the TOC (this is the Introduction, `chapter_number=6` in the DB).

**The text she encounters (opening):**

> *Everyone has a basic understanding of how the physical world works. We learn about physics and chemistry in school, letting us explain the world around us in terms of concepts like force, acceleration, and gravity--the Laws of Nature. But we don't have the same fluency with the concepts needed to understand the world inside us--the Laws of Thought.*

**Dr. Wolf's inner monologue (expected):** *"A clear opening. Griffiths is setting up the parallel between laws of nature and laws of thought. I like that he's immediately accessible — no jargon wall."*

**Expected Result:** Introduction text renders cleanly. No missing characters. Formatting is readable.

| Field | Value |
|-------|-------|
| Actual Result | *(text renders correctly? formatting OK?)* |
| Emotion | *(engaged? neutral? already reading deeply?)* |
| Bug? | *(yes/no + description)* |

---

#### STEP 9: Read and Highlight — Leibniz Passage

**Action:** Read through the Introduction until reaching this passage:

> *"Gottfried Wilhelm Leibniz spent his life trying, and ultimately failing, to find a way to use arithmetic to describe human reason."*

Select this text (click and drag). The selection toolbar (`#pyri-selection-toolbar`) should appear near the selection. Click the "Add note" button (`#add-note`, speech bubble icon). The note modal (`#noteModal`) opens. Click the yellow color button (`.color-btn[data-color="yellow"]`). Leave the note textarea blank. Click "Save" (`#save-note`).

**Dr. Wolf's inner monologue (expected):** *"Leibniz! I've taught about him for years — the dream of a calculus ratiocinator. And Griffiths captures it perfectly: 'ultimately failing.' The limits of formalization... this is exactly the tension I feel with Pyri itself. Can you really compute understanding?"*

**Expected Result:**
1. Text selection triggers `#pyri-selection-toolbar` popup near selection
2. Clicking `#add-note` opens `#noteModal` with selected text preview
3. Color picker shows 4 color buttons (yellow/green/blue/purple)
4. After clicking yellow + Save, modal closes and text gets yellow background
5. No page flicker, no console errors

| Field | Value |
|-------|-------|
| Actual Result | *(did highlight save? color applied? any lag?)* |
| Emotion | *(intellectually engaged — this passage matters to her)* |
| Bug? | *(yes/no + description)* |

---

#### STEP 10: Highlight with Annotation — Neural Networks & Bayesian Models

**Action:** Continue reading to this passage:

> *"artificial neural networks, which illustrate the power of continuous representations and statistical learning, and Bayesian models, which reveal how to capture prior knowledge and deal with uncertainty"*

Select this text (click and drag). Selection toolbar appears. Click `#add-note` (speech bubble icon). Note modal opens. Click yellow color (`.color-btn[data-color="yellow"]`). In the note textarea (`#note-content`), type:

> *"This is the tension I see in all AI work — networks learn from data, Bayesian models formalize what we already know. But neither captures the moment of genuine understanding. Where does insight live in these frameworks?"*

Click "Save" (`#save-note`).

**Dr. Wolf's inner monologue (expected):** *"I want to annotate this. In my physical books I'd write in the margin. Can I do that here? How?"*

**Expected Result:**
1. Text selection → `#pyri-selection-toolbar` appears
2. Click `#add-note` → `#noteModal` opens with selected text preview
3. Color picker shows 4 buttons; she clicks yellow
4. She types note in `#note-content` textarea
5. Click `#save-note` → modal closes, text gets yellow highlight with note indicator
6. No console errors

| Field | Value |
|-------|-------|
| Actual Result | *(did annotation modal work? save successfully?)* |
| Emotion | *(satisfied if it works like margin notes; frustrated if clunky)* |
| Bug? | *(yes/no + description)* |

---

#### STEP 11: Highlight with Emotion — "Fall Short of Human Abilities"

**Action:** Continue to this passage:

> *"By the end of this book you will know the basic principles behind how modern artificial intelligence systems work, and know exactly where they are likely to continue to fall short of human abilities."*

Select text. Click `#add-note`. In modal, click green color (`.color-btn[data-color="green"]`). Type note in `#note-content`:

> *"Yes! This is the question worth asking. Not what AI can do — but where it falls short. That gap IS the human."*

Click `#save-note`.

**Dr. Wolf's inner monologue (expected):** *"This is Griffiths at his best — he's not a booster. He wants to understand the limits. This is exactly why I agreed to test Pyri — because Haihao understands that the effortful part must stay with the reader."*

**Expected Result:** Modal closes. Text gets green highlight. Note indicator visible. Highlight appears in Notes tab (`#notes-tab`) on the right sidebar.

| Field | Value |
|-------|-------|
| Actual Result | *(fill during test)* |
| Emotion | *(excitement — this passage validates her worldview)* |
| Bug? | *(yes/no + description)* |

---

#### STEP 12: Highlight — Behaviorism Passage

**Action:** Continue reading to:

> *"Instead, we apply the methods of science to what we can see and touch, namely external behaviors and the environmental stimuli that produce them."*

Select text. Click `#add-note`. In modal, click blue color (`.color-btn[data-color="blue"]`). Type note in `#note-content`:

> *"This is exactly what I do with reading research — we can't see comprehension directly, but we can observe eye movements, recall patterns, brain activation. The behavior IS the window into the mind."*

Click `#save-note`.

**Dr. Wolf's inner monologue (expected):** *"Griffiths is explaining behaviorism as a methodological necessity, not a philosophical position. Smart. And it connects directly to my work — I study deep reading through its observable traces."*

| Field | Value |
|-------|-------|
| Actual Result | *(fill during test)* |
| Emotion | *(connection — she sees her own work reflected)* |
| Bug? | *(yes/no + description)* |

---

#### STEP 13: Highlight — Chomsky's Formal Grammars

**Action:** Continue to:

> *"Noam Chomsky showed how simple formal grammars could be used to generate complex sentences, and he used judgments that any English-speaker could make to argue for one kind of grammar over another."*

Select text. Click `#add-note`. In modal, click yellow color (`.color-btn[data-color="yellow"]`). Leave `#note-content` blank. Click `#save-note`. (Highlight-only, no annotation.)

**Dr. Wolf's inner monologue (expected):** *"Chomsky formalized syntax. But meaning? Comprehension? That's where formalization breaks down. And that's the heart of Pyri's challenge — can you track understanding computationally?"*

| Field | Value |
|-------|-------|
| Actual Result | *(fill during test)* |
| Emotion | *(thoughtful skepticism)* |
| Bug? | *(yes/no + description)* |

---

#### STEP 14: Chat with Pyri — First Conversation

**Action:** After reading the passage about Chomsky and the limits of rule-based approaches, Dr. Wolf clicks on the "Ask Pyri" tab (`.pane-tab[data-target="chat-tab"]`) in the right sidebar. She clicks the chat input textarea (`.pyri-message-input`) and types:

> *"Griffiths describes three frameworks for understanding the mind — rules and symbols, neural networks, and Bayesian models. But I study reading comprehension, which involves all of these simultaneously. When I read a sentence, I'm parsing syntax (rules), activating associations (networks), AND updating my beliefs about what the author means (Bayesian). Does Griffiths ever address how these frameworks come together, or does he treat them as separate?"*

**Why this question:** Dr. Wolf is a synthesizer. She doesn't think in isolated frameworks — her comprehension model (attention → perception → language → inference → empathy → critical analysis → integration) is inherently integrative. She'd challenge any book that presents frameworks in silos.

**Expected Pyri Response (approximate):** Pyri should:
1. Acknowledge the question with genuine interest
2. Reference the Introduction text (Griffiths does mention convergence: "over the last few years the insights offered by these different frameworks have begun to converge on a more complete picture")
3. Possibly reference the user's lattice/knowledge graph
4. Keep response to 2-4 paragraphs

**Plausible Pyri response:**
> *"That's a wonderful observation — and you're touching on something Griffiths himself acknowledges. In the Introduction, he writes that 'over the last few years the insights offered by these different frameworks have begun to converge on a more complete picture.' He structures the book by exploring each framework in turn, but his ultimate argument is that they need to come together. The rules capture structure, the networks capture learning from experience, and the Bayesian models capture how prior knowledge constrains what we learn. Your reading comprehension example is actually a perfect illustration of why integration matters — parsing syntax, activating associations, and updating beliefs about meaning are happening in parallel, not sequentially. Griffiths will get deeper into this convergence as the book progresses."*

**Dr. Wolf's reaction to Pyri's response:**

*If Pyri gives a good, contextual answer:* She'd feel a spark of respect. *"It actually referenced what I was reading. It didn't just generate a generic answer — it pointed me back to a specific passage. That's what a good reading companion does."*

*If Pyri gives a generic, Wikipedia-like answer:* Disappointment. *"This is just a chatbot. It doesn't know what I'm reading or why I'm asking. It's not a companion — it's a search engine with a friendly face."*

*If Pyri errors or times out:* Confusion, then annoyance. *"It's broken. Haihao showed me something more polished than this."*

| Field | Value |
|-------|-------|
| What she typed | *(confirm exact text)* |
| Pyri's actual response | *(paste full response)* |
| Response quality | *(contextual/generic/error)* |
| Did it reference the book? | *(yes/no — specifically which passage?)* |
| Did it reference her learning? | *(yes/no — lattice concepts?)* |
| Emotion | *(respect / disappointment / confusion)* |
| Bug? | *(yes/no + description)* |

---

#### STEP 15: Follow-up Chat — Deeper Probing

**Action:** Based on Pyri's response, Dr. Wolf follows up. Two scenarios:

**If Pyri gave a good answer**, she pushes deeper:
> *"You mentioned Griffiths sees convergence. But here's my concern — integration isn't just combining three models. When I read deeply, something happens that none of these frameworks capture: I feel my way into the author's perspective. Empathy. Cognitive empathy isn't rule-following, it isn't pattern-matching, and it isn't Bayesian updating. It's something else entirely. Do you think there's a fourth framework waiting to be discovered?"*

**If Pyri gave a generic answer**, she tests if it knows the book:
> *"Let me ask you something more specific. In this Introduction, Griffiths mentions a 'universal law of generalization' by Shepard. Can you tell me what it is and why Griffiths thinks it's as important as Newton's law of gravitation?"*

**Expected Pyri response to the empathy question:**
> *"That's a profound challenge to the three-framework structure. You're right that cognitive empathy — truly inhabiting another mind's perspective — doesn't reduce neatly to rules, statistics, or Bayesian inference. It might involve what some researchers call 'simulation theory' — mentally simulating the author's state. Interestingly, this connects to the Bayesian framework in a subtle way: when you empathize with an author, you're building a generative model of their intentions and updating it as you read. But you're pointing at something that goes beyond the math — the phenomenal experience of understanding. That may be what makes deep reading irreducibly human."*

**Expected Pyri response to the Shepard question:**
Should reference the Introduction text directly. If it can't, that reveals a limitation in the vector search / book content tool.

**Dr. Wolf's reaction:**

*If the empathy answer is thoughtful:* Deep satisfaction. *"Now we're having a real conversation. This is what Haihao meant by 'reading companion.' It's not just answering — it's thinking with me."*

*If it's surface-level:* *"It repeated my words back to me with different syntax. That's not companionship — that's mirroring."*

| Field | Value |
|-------|-------|
| What she typed | *(confirm exact text — which scenario triggered?)* |
| Pyri's actual response | *(paste full response)* |
| Response quality | *(deep/surface/error)* |
| Emotion | *(fill during test)* |
| Bug? | *(yes/no + description)* |

---

#### STEP 16: Check Notes Tab

**Action:** Click on the "Notes" tab (`.pane-tab[data-target="notes-tab"]`) in the right sidebar. The notes panel (`#notes-tab`) should show. Verify that all 5 highlights from Steps 9-13 appear in `#notes-list` with their annotations.

**Expected Result:**
1. All 5 highlights listed with their text snippets (Steps 9-13)
2. Notes visible for the 3 annotated highlights (Steps 10, 11, 12)
3. Color coding matches what was chosen
4. Clicking a highlight jumps to its position in the text

| Field | Value |
|-------|-------|
| Actual Result | *(all highlights present? notes visible? colors correct?)* |
| Emotion | *(satisfied that her annotations are preserved — or frustrated if missing)* |
| Bug? | *(yes/no + description)* |

---

#### STEP 17: Navigate to Chapter 1 — "Turning Aristotle into Arithmetic"

**Action:** Click on "1. Turning Aristotle into Arithmetic" in the TOC (`#toc-container .toc-item` with this label — this is `chapter_number=7` in the DB). The text should load.

**The text she encounters (opening):**

> *"Gottfried Wilhelm Leibniz is arguably one of the most intelligent people who have ever lived. He was born in Leipzig in 1646, and his father--a professor of moral philosophy--died when Leibniz was six."*

**Dr. Wolf's inner monologue (expected):** *"Good narrative writing. Griffiths isn't just explaining — he's storytelling. Leibniz as a character, not just a citation. This is how you get people to care about the history of ideas."*

**Expected Result:** Chapter 1 text loads cleanly. Navigation updates. Progress indicator changes.

| Field | Value |
|-------|-------|
| Actual Result | *(text loads? navigation updated? any errors?)* |
| Emotion | *(engaged — Griffiths is a good writer)* |
| Bug? | *(yes/no + description)* |

---

#### STEP 18: Highlight in Chapter 1 — Leibniz's Contributions

**Action:** Select this passage:

> *"making contributions not just to these disciplines but also to mathematics, astronomy, physics, chemistry, geology, botany, psychology, medicine, natural history, jurisprudence, ethics, political philosophy, history, linguistics, and theology"*

Click `#add-note`. In modal, click yellow color (`.color-btn[data-color="yellow"]`). Type note in `#note-content`:

> *"The range is staggering. And yet — thought itself defeated him. The hardest thing to formalize is the thing we do most naturally."*

Click `#save-note`.

| Field | Value |
|-------|-------|
| Actual Result | *(fill during test)* |
| Emotion | *(awe at Leibniz's breadth; poignancy at his failure)* |
| Bug? | *(yes/no + description)* |

---

#### STEP 19: Highlight — "Rules and Symbols"

**Action:** Read further to:

> *"trying to explain the mind as a system of rules and symbols"*

Select text. Click `#add-note`. In modal, click purple color (`.color-btn[data-color="purple"]`). Type note in `#note-content`:

> *"That's the ultimate question for Pyri too. Is understanding rule-following? Or is it something that rules can only approximate?"*

Click `#save-note`.

**Dr. Wolf's inner monologue (expected):** *"This connects directly to what Haihao is building. Pyri tracks my 'mental model' — but is my mental model a system of rules and symbols? Or is it something more fluid, more embodied, more... alive?"*

| Field | Value |
|-------|-------|
| Actual Result | *(fill during test)* |
| Emotion | *(deep reflection — connecting Griffiths to Pyri's mission)* |
| Bug? | *(yes/no + description)* |

---

#### STEP 20: Chat with Pyri — Second Conversation (in Chapter 1)

**Action:** After reading about Leibniz's repeated failures in his 1679 notes, Dr. Wolf types in the chat:

> *"There's something beautiful about Leibniz failing over and over in those 1679 notes. Each attempt has the same structure — a new scheme, initial success, then a snag, and the writing stops abruptly. It reminds me of how children learn to read — they master one pattern, hit an exception, and have to restructure their entire understanding. Is there a connection between Leibniz's struggle to formalize thought and the cognitive restructuring that happens in learning?"*

**Why this question:** Dr. Wolf sees developmental parallels everywhere. She spent her career studying how children's brains reorganize during literacy acquisition. Leibniz's iterative failure-and-restart pattern mirrors the process of conceptual change she's studied.

**Expected Pyri response (approximate):**
> *"What a beautiful parallel you've drawn. Leibniz's pattern — scheme, test, snag, restart — does mirror what developmental psychologists call 'conceptual change.' When children learn to read, they go through similar cycles of assimilation (fitting new information into existing schemas) and accommodation (restructuring schemas when they fail). Susan Carey's work on knowledge acquisition describes exactly this process — moving from placeholder concepts to genuine understanding through repeated encounters that force restructuring. Griffiths will explore this more as the book progresses, particularly through the lens of Bayesian models, which provide a mathematical framework for exactly this kind of belief updating. Your insight about the connection between Leibniz's struggle and learning is precisely the kind of integrative thinking that makes deep reading so powerful."*

**Dr. Wolf's reaction:**

*If Pyri mentions Susan Carey or conceptual change:* She'd be genuinely impressed. *"It connected Leibniz to Carey — that's not a standard association. Either this system is very well-read, or it actually picked up on something in my highlights and notes. That's... startling."*

*If Pyri gives a reasonable but generic answer:* *"Fine. It got the gist. But it didn't surprise me with a connection I hadn't seen. A good reading companion should sometimes see what I'm missing."*

| Field | Value |
|-------|-------|
| What she typed | *(confirm exact text)* |
| Pyri's actual response | *(paste full response)* |
| Did it make a novel connection? | *(yes/no — what?)* |
| Emotion | *(impressed / neutral / disappointed)* |
| Bug? | *(yes/no + description)* |

---

#### STEP 21: Visit Knowledge Graph

**Action:** Find and click the "Mental Model" button (`#mental-model-btn`) in the left sidebar pane. This navigates to `/knowledge-graph?return_to=reading-interface&book_id=29`.

**Expected Result:** Navigates to `/knowledge-graph?return_to=reading-interface&book_id=29`. A graph visualization loads showing nodes (concepts) and edges (relationships).

**Dr. Wolf's inner monologue (expected):** *"Mental Model... this must be what Haihao was describing — the knowledge graph that tracks how I build understanding. Let me see what it thinks I know."*

| Field | Value |
|-------|-------|
| Actual Result | *(page loaded? graph visible? any errors?)* |
| Emotion | *(curiosity — or confusion if the page doesn't load)* |
| Bug? | *(yes/no + description)* |

---

#### STEP 22: Explore the Knowledge Graph

**Action:** Take a screenshot of the graph. Click on a node. Examine the node detail panel that appears.

**Expected Result:**
1. Graph shows nodes with labels (concept names)
2. Edges connect related concepts
3. Clicking a node opens a detail panel with property bars:
   - Confidence (derived from alpha/beta)
   - Evidence Weight
   - Prior Strength
   - Generativity
4. Property bars have values between 0 and 1

**Dr. Wolf's inner monologue (expected):** *"Interesting — there are nodes for different concepts. Let me click one... 'Confidence'? 'Evidence Weight'? 'Generativity'? These labels are meaningful to me as a researcher, but would a regular reader understand them? 'Evidence Weight' — that means how much evidence supports this understanding. 'Generativity' — can the reader produce novel instances? That's straight from Carey's taxonomy. Haihao has been reading the developmental literature."*

*But also:* *"Wait — am I supposed to understand what these numbers mean? 0.3 confidence in 'Bayesian inference'? That feels arbitrary. How was this computed? From my highlights? From how long I spent on a passage? The black box makes me nervous."*

| Field | Value |
|-------|-------|
| Nodes visible | *(count and some names)* |
| Property bars visible | *(which properties? values?)* |
| Actual Result | *(fill during test)* |
| Emotion | *(intellectual curiosity mixed with opacity concern)* |
| Bug? | *(yes/no + description)* |

---

#### STEP 23: Return to Reading

**Action:** Click "Return to Reading" or use the back button to go back to the reading interface.

**Expected Result:** Returns to the reading interface with position preserved (or at least the correct chapter loaded).

| Field | Value |
|-------|-------|
| Actual Result | *(position preserved? chapter correct?)* |
| Emotion | *(fill during test)* |
| Bug? | *(yes/no + description)* |

---

#### STEP 24: Session End Assessment

**Action:** Dr. Wolf looks for a way to end or pause her reading session. She might look for a "Complete Session" button, or simply navigate away from the page.

**Dr. Wolf's final inner monologue:**

*"Okay. Let me step back and think about this experience as a whole. Did I read deeply? Or did the tools keep pulling me out of the text? The highlighting was natural — close to margin notes. The chat... it had moments. When it connected to what I was reading, it felt like having a thoughtful colleague nearby. But there were moments where it felt like talking to a machine. The Knowledge Graph is intriguing but opaque — I'd want to understand the model behind those numbers before I trusted them. Would I come back? Probably yes — because I'm curious. But I'm not sure yet if this makes me a better reader or just a more documented one."*

| Field | Value |
|-------|-------|
| How she ended the session | *(button? navigation? close tab?)* |
| Progress saved? | *(check on return)* |
| Overall emotion | *(one sentence)* |
| Would she return? | *(yes/no/maybe + why)* |
| Bug? | *(yes/no + description)* |

---

### Dr. Wolf Report Template

After completing all steps, compile into:

```markdown
# Dr. Wolf's Reading Session Report
## Date: [date]
## Book: The Laws of Thought — Tom Griffiths (Introduction + Chapter 1)

### Summary
[2-3 sentences: overall experience]

### Step-by-Step Results
| Step | Action | Actual Result | Emotion | Bug? |
|------|--------|---------------|---------|------|
| 1 | Navigate to library | | | |
| 2 | Authenticate | | | |
| 3 | First impression of library | | | |
| 4 | Open Laws of Thought | | | |
| 5 | First impression of reading interface | | | |
| 6 | Adjust typography | | | |
| 7 | Navigate to Epigraph | | | |
| 8 | Read Introduction opening | | | |
| 9 | Highlight Leibniz passage | | | |
| 10 | Highlight + annotate neural networks passage | | | |
| 11 | Highlight "fall short" passage | | | |
| 12 | Highlight behaviorism passage | | | |
| 13 | Highlight Chomsky passage | | | |
| 14 | Chat with Pyri — first question | | | |
| 15 | Chat follow-up | | | |
| 16 | Check Notes tab | | | |
| 17 | Navigate to Chapter 1 | | | |
| 18 | Highlight Leibniz contributions | | | |
| 19 | Highlight "rules and symbols" | | | |
| 20 | Chat with Pyri — second question | | | |
| 21 | Visit Knowledge Graph | | | |
| 22 | Explore graph nodes | | | |
| 23 | Return to reading | | | |
| 24 | End session | | | |

### Emotional Journey
| Step | Moment | Emotion |
|------|--------|---------|
| 3 | First sight of library | |
| 5 | First sight of reading interface | |
| 9 | First highlight | |
| 14 | Pyri's first response | |
| 20 | Pyri's second response | |
| 22 | First sight of Knowledge Graph | |
| 24 | Session end | |

### Chat Transcripts
#### Conversation 1 (Step 14-15)
- **Wolf:** [exact text]
- **Pyri:** [exact response]
- **Wolf follow-up:** [exact text]
- **Pyri:** [exact response]
- **Assessment:** [contextual/generic/error]

#### Conversation 2 (Step 20)
- **Wolf:** [exact text]
- **Pyri:** [exact response]
- **Assessment:** [contextual/generic/error]

### Bugs Observed (User Perspective)
| # | Step | What Happened | Severity | Notes |
|---|------|---------------|----------|-------|
| | | | | |

### Would She Return?
[assessment]
```

---

## Agent 2: Backend Developer — Observation Script

The backend developer monitors every action Dr. Wolf takes. For each step in Dr. Wolf's script, he has a corresponding check.

### Monitoring Commands Reference

```bash
# AI service health
curl -s http://localhost:8003/lattice/health

# Journey 2 session state
docker exec pyri_mysql_2026_claude mysql -u root -ppyri_root_pw pyri \
  -e "SELECT id, status, preread_phase, sections_total, sections_completed FROM journey2_sessions WHERE user_id=1 AND book_id=29 ORDER BY created_at DESC LIMIT 3" 2>/dev/null

# Lattice node count
curl -s http://localhost:8003/lattice/users/1/lattice | python3 -c "import sys,json; d=json.load(sys.stdin); print(f'{len(d.get(\"nodes\",[]))} nodes')"

# Recent highlights (table: highlights, NOT reading_highlights)
# Notes are in separate user_notes table joined on highlight_id
docker exec pyri_mysql_2026_claude mysql -u root -ppyri_root_pw pyri \
  -e "SELECT h.id, h.book_id, h.chapter_number, LEFT(h.selected_text,60) as text_preview, LEFT(un.note_text,40) as note_preview, h.highlight_color, h.created_at FROM highlights h LEFT JOIN user_notes un ON h.id = un.highlight_id WHERE h.user_id=1 AND h.book_id=29 ORDER BY h.created_at DESC LIMIT 10" 2>/dev/null

# AI service logs (last 50 lines)
docker logs --tail 50 pyri_ai_2026_claude 2>&1

# Browser console errors
mcp__claude-in-chrome__read_console_messages (with pattern filter)

# Browser network requests
mcp__claude-in-chrome__read_network_requests
```

---

### Observation Steps (Corresponding to Dr. Wolf's Script)

#### OBS-0: Pre-Flight Check

**Action:** Verify all services before Dr. Wolf begins.

**Expected:**
| Check | Expected | Actual | Status |
|-------|----------|--------|--------|
| AI service health | `{"status":"healthy","neo4j_connected":true}` | | |
| Neo4j connected | true | | |
| Lattice node count | ~71 nodes | | |
| Journey 2 sessions for book 29 | None (deleted) | | |
| Highlights for book 29 | None or existing from earlier | | |

**Automated Gate Check:**
```bash
./scripts/j2-test-gates.sh preflight
# Runs GATE-0 (Neo4j health) and GATE-1 (baseline lattice snapshot)
# STOP if any FAIL — do not proceed with test
```

---

#### OBS-4: Book Open — Session Creation (matches Dr. Wolf Step 4)

**Action:** After Dr. Wolf opens the book, check:

1. Journey 2 session created in MySQL
2. AI service logs show session start
3. Browser network tab shows `/api/journey2/session?action=start`

**Expected:**
| Check | Expected | Actual | Status |
|-------|----------|--------|--------|
| Session created in MySQL | `status: initializing` | | |
| Session ID format | `j2-YYYYMMDD-*` | | |
| API call: session start | 200 OK | | |
| AI logs: session init | No errors | | |

---

#### OBS-4b: Session Prepare (seconds after Step 4)

**Action:** Check session transition from `initializing` to `preparing`.

**Expected:**
| Check | Expected | Actual | Status |
|-------|----------|--------|--------|
| Session status | `preparing` | | |
| preread_phase | `analytical_running` | | |
| API call: session prepare | 200 OK | | |
| AI logs: pipeline start | inspectionalRead or objectiveInference calls | | |
| Bug #3 regression? | Session should NOT stick at `initializing` | | |

**Automated Gate Check (after pre-read completes):**
```bash
# Get session ID from MySQL first
SESSION_ID=$(docker exec pyri_mysql_2026_claude mysql -u root -ppyri_root_pw pyri -N -e \
  "SELECT id FROM journey2_sessions WHERE user_id=1 ORDER BY created_at DESC LIMIT 1;" 2>/dev/null)

./scripts/j2-test-gates.sh post-preread "$SESSION_ID"
# Runs GATE-2 (session created), GATE-3 (pre-read complete), GATE-4 (shadow targets in Neo4j),
# GATE-5 (node count > baseline), GATE-5B (no silent persist errors)
# STOP if any FAIL — pre-read is the primary write path
```

---

#### OBS-9 through OBS-13: Highlights (matches Dr. Wolf Steps 9-13)

**Action:** After each highlight, check:

1. Highlight saved in MySQL `highlights` table
2. Network request to save highlight returns 200
3. `/api/journey2/highlight-trigger` fires (Bayesian lattice update)
4. Check AI logs for embedding attempt (Bug #2 expected to fail)

**For each highlight:**
| Check | Expected | Actual | Status |
|-------|----------|--------|--------|
| Row in `highlights` table | `selected_text` matches, `highlight_color` correct, `chapter_number=6` (Intro) or `7` (Ch1) | | |
| Row in `user_notes` table | `note_text` matches (if annotated), `highlight_id` links to `highlights.id` | | |
| Save API response | POST to `/api/reading-interface---` returns 200 | | |
| Highlight trigger fires | POST to `/api/journey2/highlight-trigger` visible in network | | |
| Lattice update triggered | AI logs show bayesian update call | | |
| Embedding attempt | **EXPECT FAILURE** — `cannot adapt type 'dict'` in AI logs (Bug #2) | | |
| Console errors | None (embedding failure is backend-only, not surfaced to user) | | |

**Run after all 5 Introduction highlights (expect `chapter_number=6`):**
```bash
docker exec pyri_mysql_2026_claude mysql -u root -ppyri_root_pw pyri \
  -e "SELECT h.id, h.chapter_number, LEFT(h.selected_text,60) as text_preview, LEFT(un.note_text,40) as note_preview, h.highlight_color, h.created_at FROM highlights h LEFT JOIN user_notes un ON h.id = un.highlight_id WHERE h.user_id=1 AND h.book_id=29 ORDER BY h.created_at DESC LIMIT 10" 2>/dev/null
```
**Expected:** 5 rows, all with `chapter_number=6` (Introduction). Colors: yellow, yellow, green, blue, yellow. 3 rows have notes, 2 don't.

**Automated Gate Check (after all highlights + chats complete, i.e. after Step 19/OBS-19):**
```bash
./scripts/j2-test-gates.sh post-highlights "$SESSION_ID"
# Runs GATE-6A (Neo4j still connected mid-session), GATE-6 (highlight lattice updates),
# GATE-6B (nodes have source_session_id matching this session)
# If GATE-6A fails: Neo4j dropped — run: docker restart pyri_ai_2026_claude && sleep 30
```

---

#### OBS-14: First Chat (matches Dr. Wolf Step 14)

**Action:** After Dr. Wolf sends her first chat message, check:

1. Network request to chat endpoint
2. AI service logs — which tools were routed
3. Response time
4. Any errors

**Expected:**
| Check | Expected | Actual | Status |
|-------|----------|--------|--------|
| Chat API call | POST to `/api/journey2/chat`, 200 OK | | |
| Response time | < 15 seconds | | |
| Tools routed | book_search and/or lattice_search | | |
| AI logs: tool execution | No errors | | |
| AI logs: model used | Should show Claude model | | |
| Response references book? | Should cite Introduction text | | |

---

#### OBS-20: Second Chat (matches Dr. Wolf Step 20)

**Same checks as OBS-14**, but for the Chapter 1 context. Verify that Pyri's context has updated to Chapter 1 (not still stuck on Introduction).

| Check | Expected | Actual | Status |
|-------|----------|--------|--------|
| Chat API call | 200 OK | | |
| Chapter context | Should reference Chapter 1, not Introduction | | |
| Response time | < 15 seconds | | |
| Tools used | book_search | | |

---

#### OBS-21: Knowledge Graph Page (matches Dr. Wolf Step 21)

**Action:** Check the API call when KG page loads.

**Expected:**
| Check | Expected | Actual | Status |
|-------|----------|--------|--------|
| API: get_user_graph | 200 OK | | |
| Response has nodes | > 0 nodes returned | | |
| Nodes have V3 properties | confidence_alpha, confidence_beta present | | |
| No old properties | sensitivity, bandwidth absent | | |
| Shadow graph available? | Depends on preread_phase = complete | | |
| Console errors on KG page | None | | |
| Bug #4 regression? | Should NOT return 500 | | |

---

#### OBS-24: Session End (matches Dr. Wolf Step 24)

**Action:** After Dr. Wolf ends her session, check:

1. Session status in MySQL
2. Lattice node changes (before vs after)
3. Total highlights saved
4. Any lingering errors in logs

**Expected:**
| Check | Expected | Actual | Status |
|-------|----------|--------|--------|
| Session status | `active` or `completed` | | |
| preread_phase | `complete` (if pipeline finished) | | |
| Highlights saved | ~7 highlights (Steps 9-13, 18-19) | | |
| Lattice nodes delta | May have new nodes from pre-read | | |
| Unresolved errors in logs | Document all | | |

**Automated Gate Check (final verification):**
```bash
./scripts/j2-test-gates.sh final "$SESSION_ID"
# Runs GATE-7 (KG shows session impact), GATE-8 (final node count > baseline),
# GATE-9 (no silent failures in logs)
# CRITICAL FAIL if delta = 0 — exact reproduction of the original bug
```

---

### Backend Developer Report Template

```markdown
# Backend Developer Observation Report
## Date: [date]
## Session: Dr. Wolf reading Laws of Thought (book 29)
## Session ID: [j2-XXXXXXXX-XXXXXXXXXXXXXXXX]

### Environment Status
| Service | Status | Details |
|---------|--------|---------|
| AI service | | |
| Neo4j | | |
| MySQL | | |
| PostgreSQL | | |

### Session Lifecycle
| Timestamp | Event | Expected State | Actual State | Status |
|-----------|-------|----------------|--------------|--------|
| | Session created | initializing | | |
| | Prepare called | preparing | | |
| | Pre-read starts | analytical_running | | |
| | Pre-read completes | complete | | |
| | Session activated | active | | |

### Highlights Saved (table: `highlights` + `user_notes`)
| # | Dr. Wolf Step | chapter_number | Text Preview | Note Preview (in `user_notes`) | Color | In `highlights`? | In `user_notes`? | Trigger Fired? | Embedding? |
|---|---------------|----------------|-------------|-------------------------------|-------|-------------------|-------------------|----------------|------------|
| 1 | Step 9 | 6 (Intro) | Leibniz spent his life... | (none) | yellow | | N/A | | |
| 2 | Step 10 | 6 (Intro) | artificial neural networks... | "This is the tension..." | yellow | | | | |
| 3 | Step 11 | 6 (Intro) | fall short of human... | "Yes! This is..." | green | | | | |
| 4 | Step 12 | 6 (Intro) | external behaviors... | "This is exactly..." | blue | | | | |
| 5 | Step 13 | 6 (Intro) | Noam Chomsky showed... | (none) | yellow | | N/A | | |
| 6 | Step 18 | 7 (Ch1) | contributions not just... | "The range is..." | yellow | | | | |
| 7 | Step 19 | 7 (Ch1) | rules and symbols | "That's the ultimate..." | purple | | | | |

### Chat Interactions
| # | Dr. Wolf Step | Endpoint | Status | Response Time | Tools Used | Error? |
|---|---------------|----------|--------|---------------|------------|--------|
| 1 | Step 14 | | | | | |
| 2 | Step 15 | | | | | |
| 3 | Step 20 | | | | | |

### Knowledge Graph API
| Check | Result |
|-------|--------|
| get_user_graph status | |
| Node count | |
| V3 properties present? | |
| Old properties absent? | |
| Shadow graph available? | |
| Console errors? | |

### Known Bug Verification
| Bug | Expected | Actual | Confirmed? |
|-----|----------|--------|------------|
| #1: GEORGE BOOLE B missing | Fixed — B should be present | | |
| #2: Highlight embedding dict error | Still broken — `cannot adapt type 'dict'` | | |
| #3: Session stuck at initializing | Fixed — should progress to preparing | | |
| #4: Lattice graph 500 | Fixed — should return 200 | | |

### New Bugs Found
| # | Category | Description | Endpoint/File | Severity | Step |
|---|----------|-------------|---------------|----------|------|
| | | | | | |

### Console Errors (Full Session)
| Timestamp | Error | Source | Impact | Step |
|-----------|-------|--------|--------|------|
| | | | | |

### Network Anomalies
| Request | Expected | Actual | Impact | Step |
|---------|----------|--------|--------|------|
| | | | | |

### Recommendations (Don't Fix — Just Note)
1. ...
2. ...
```

---

## Success Criteria

This test succeeds if we produce:

1. **Dr. Wolf's report** — all 24 steps filled in with actual results, emotions, and bugs
2. **Backend developer's report** — all observation steps filled in with actual backend state
3. **Known bugs verified** — all 4 bugs confirmed as fixed or still broken
4. **New bugs documented** — any new issues captured with step reference
5. **Chat transcripts preserved** — full text of all Pyri conversations
6. **No bugs fixed** — document only, don't modify code
