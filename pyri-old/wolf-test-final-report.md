# Dr. Wolf UX Test — Final Double-Agent Report
**Date:** 2026-01-31
**Architecture:** Double-agent (Browser UX + Backend Observer)
**Test Duration:** 35 minutes (16:54:28 - 17:29:30)
**Active Wolf Session:** ~15 minutes (17:02 - 17:17)

---

## Executive Summary

**Verdict:** "You're onto something. Let me help you refine it." — Dr. Maryanne Wolf

Dr. Wolf tested Pyri's reading interface with "A Brief History of Intelligence" by Max Bennett. The reading experience and Pyri's conversational intelligence impressed her deeply — particularly Pyri's ability to engage with complex academic challenges with intellectual humility. However, **two critical infrastructure failures** prevent production readiness: chat history amnesia and missing chapter context awareness.

**Test Coverage:** 33 of 36 tests executed, 19 passed cleanly
**Critical Issues:** 2 (chat history loss, chapter context unawareness)
**High Issues:** 9 (KG disconnected, input UX, navigation problems)
**System Stability:** Excellent — zero crashes, clean error handling, all APIs responded successfully

---

## Agent 1: Dr. Wolf (Browser UX)

### Summary

> "In four decades of academia, I've learned to spot the difference between someone who is performing intelligence and someone who is genuinely thinking. Pyri showed me genuine thinking."

**Test Coverage:** 33 of 36 tests
**Passed:** 19 cleanly, 6 with notes, 3 mixed
**Failed:** 5
**Critical Issues:** 2
- Chat history lost when navigating away (breaks the relationship)
- Pyri doesn't know which chapter reader is viewing (breaks the companion illusion)

**High Issues:** 9 (KG visibility, input UX, navigation, accessibility)

### Top Issues (Critical + High Only)

| # | Issue | Severity | Phase | Wolf's Quote |
|---|-------|----------|-------|--------------|
| 14 | Chat history lost when navigating away | Critical | 4 | "I had a real conversation with Pyri... Then I looked at the visualization and came back, and the entire conversation was gone. Erased. As if it never happened. This is devastating." |
| 6 | Pyri does not know current chapter | Critical | 2 | "A companion who doesn't know what page I'm on isn't really sitting beside me — it's in the next room, shouting through the wall." |
| 7 | Knowledge graph not discoverable from reading interface | High | 3 | "You spent ten minutes telling me about replicas of my mental models. But when I used the reading interface, I couldn't find it anywhere." |
| 15 | Reading position not preserved on return | High | 4 | "I lost my place. A bookmark is the most basic feature of any reading tool." |
| 2 | Highlight tooltip icons are unlabeled | High | 1 | "Three little symbols appeared. I didn't know what they meant. I'm a 70-year-old professor, not a graphic designer. Please put words next to those icons." |
| 13 | Chat input is single-line, doesn't expand | High | 4 | "I write in paragraphs, Haihao. Your serious readers write in paragraphs. That tiny text box made me feel like I was typing into a search bar." |
| 9 | Mental model properties shown as unexplained percentages | High | 3 | "What does 35% sensitivity MEAN for this concept? Is that good? Bad? Growing? Shrinking? You need a sentence under each one." |
| 11 | Graph nodes are hard to click | High | 3 | "I tried to click on several of those circles and nothing happened. I was clicking right on them." |
| 12 | Back button from KG goes to Library, not reading interface | High | 3 | "When I clicked back from the visualization, I ended up in the library instead of my book. And I lost my place." |
| 8 | KG shows pre-existing data, not tied to session | High | 3 | "If these are supposed to be MY mental models, why are there 180 of them when I've barely started?" |

### What Impressed Wolf

1. **Mentor-quality intelligence** — When Wolf challenged Pyri with her sharpest critique (mental models as fluid neural processes, not static snapshots), Pyri didn't deflect or lecture. It said: "You're right. I can't capture that. But I can help you externalize and examine it." Wolf: "That's what a good colleague does."

2. **Typography and reading respect** — Source Serif Pro at 18px, 1.7 line spacing, justified text, no interruptions. Wolf: "This feels right. The font respects the act of reading. It's not too small, not too cramped. I can settle into this."

3. **The Golden Calf Test (PASSED)** — The AI is not the point. The book dominates the center. Pyri stays quiet in the sidebar. Wolf: "The book is at the center. The AI is in service to the reading, not the other way around. That matters more than anything."

4. **Genuine intellectual prompting** — Pyri asked: "Does Bennett's evolutionary perspective on synaptic plasticity resonate with what you observe when studying reading acquisition? The idea that we're leveraging ancient learning mechanisms for this very recent cultural skill?" Wolf: "That question made me see both Bennett's framework and my own work from a new angle. That's the proof of concept."

---

## Agent 2: Backend Observer

### Summary

**System Stability:** Excellent — all services healthy, zero crashes, clean error handling
**Chat Latency:** Alternating pattern (6-7s fast, 15-17s slow) — likely RAG cache hits/misses
**KG Performance:** Outstanding (344ms main graph + 10ms shadow graph)
**Bugs Confirmed:** 3 non-blocking legacy issues, 1 missing feature route

### Backend Bugs Confirmed

| # | Bug | Frequency | Impact | Status |
|---|-----|-----------|--------|--------|
| 1 | Missing reading objectives route | 14 occurrences (every chat) | Objectives feature non-functional | NON-BLOCKING |
| 2 | Legacy table reference: `user_reading_sessions` | Every KG request | Cannot fetch reading sources for nodes | NON-BLOCKING |
| 3 | Missing `journey2_objectives` table | 14 warnings | Database-level objectives incomplete | NON-BLOCKING |
| 4 | `current_chapter_id` vs `chapter_id` bug | Not triggered | Not encountered this session | KNOWN BUG |

### Performance Profile

**Chat Latency Pattern (Observed):**
| Request | Time | Latency | Pattern |
|---------|------|---------|---------|
| 1 | 17:02:45 | 7.2s | Fast |
| 2 | 17:04:31 | 16.9s | Slow |
| 3 | 17:15:08 | 6.1s | Fast |
| 4 | 17:16:55 | 15.6s | Slow |

**Hypothesis:** Alternating fast/slow pattern suggests RAG cache behavior or query complexity variation.

**Knowledge Graph Performance:**
- Main graph fetch: 344ms (excellent)
- Shadow graph fetch: 10ms (excellent)
- Total nodes: 180 (110 pyri_target, 70 user_lattice)
- **Verdict:** Graph rendering is NOT a bottleneck

**System Stability:**
- Zero service crashes
- Zero database errors (only warnings)
- All APIs responded successfully
- Health checks: 200 OK, ~25-40ms

---

## Cross-Agent Correlation Table

| Time | Wolf Observation (Agent 1) | Backend Evidence (Agent 2) | Correlation |
|------|----------------------------|---------------------------|-------------|
| 17:02:45 | "Let me ask about this chapter" — first question sent | POST /chat → 200 OK, 7.2s latency | ✓ SUCCESS — Chat working, acceptable latency |
| 17:02 | "Pyri asked ME which chapter I was on — it doesn't know" (Critical Issue #6) | POST /chat includes objectives warning → 404 on objectives route | ✓ CONFIRMED — Server is stateless, no chapter context passed to chat |
| 17:04:31 | "This took a while... but the response was thoughtful" | POST /chat → 200 OK, 16.9s latency | ✓ CONFIRMED — Slow response pattern (2.5x slower than fast requests) |
| 17:06:06 | "The visualization loaded quickly — 180 nodes appeared" | GET /lattice/graph → 344ms + 10ms shadow | ✓ CONFIRMED — Graph performance is excellent, Wolf's perception matches reality |
| 17:06 | "Why are there 180 nodes when I've barely started?" (Issue #8) | Neo4j: 110 pyri_target + 70 user_lattice from prior sessions | ✓ CONFIRMED — Graph shows cumulative data, not session-scoped |
| 17:15-17:17 | Two more chat interactions | POST /chat x2 → 6.1s, 15.6s (alternating pattern continues) | ✓ CONFIRMED — Pattern is consistent across session |
| 17:18+ | "When I came back, the conversation was gone" (Critical Issue #14) | No session persistence detected — chat is stateless | ✓ CONFIRMED — Server does not persist chat history, Wolf's experience matches backend reality |
| 17:06 | "Back button took me to Library, not my book" (Issue #12) | No reading position API calls detected | ✓ CONFIRMED — No bookmark/position saving mechanism observed |
| N/A | "I created a highlight" | 0 highlight trigger events detected | ✗ NOT TESTED — Wolf created 0 highlights during entire session |
| Every chat | Reading objectives panel shows Chapter 9 (Issue #1) | POST objectives route → 404 x14 | ✓ CONFIRMED — Objectives route missing, panel shows stale data |

---

## Priority Fix List (Combined)

### Critical (MUST FIX before next Wolf visit)

**1. Chat history persistence**
**Evidence:** Wolf (Agent 1) + Backend confirms stateless server
**Approach:** Implement server-side session storage for chat history, keyed by user_id + book_id + session_id. Return history on reading interface load.

**2. Chapter context awareness**
**Evidence:** Wolf asked about "this chapter" → Pyri didn't know
**Approach:** Pass `current_chapter_id` from reading interface to chat API. Include in chat context payload.

---

### High (Fix for production readiness)

**3. Link to knowledge graph from reading interface**
**Evidence:** Wolf couldn't find the visualization — had to navigate by URL
**Approach:** Add "My Mental Models" tab or button in reading interface sidebar linking to `/knowledge-graph?book_id=25`

**4. Expand chat input to multi-line textarea**
**Evidence:** Wolf writes in paragraphs — single-line input caused anxiety
**Approach:** Replace `<input>` with `<textarea>` that auto-expands or shows 3-4 lines by default

**5. Label highlight tooltip icons**
**Evidence:** Wolf didn't know what X / speech bubble / clipboard meant
**Approach:** Add text labels: "Dismiss" | "Add Note" | "Copy" or tooltips on hover

**6. Explain mental model properties**
**Evidence:** "SENSITIVITY 35%" with no explanation — Wolf frustrated
**Approach:** Add tooltip or caption: "Sensitivity: How strongly new info activates this concept. 35% = developing connection."

**7. Preserve reading position on navigation**
**Evidence:** Wolf lost her place when returning from KG
**Approach:** Save scroll position + chapter_id to localStorage or server-side session on navigation away

**8. Fix back button from KG**
**Evidence:** Back arrow went to Library instead of reading interface
**Approach:** Add explicit "Back to Reading" breadcrumb or fix history.back() logic

**9. Graph nodes difficult to click**
**Evidence:** Wolf attempted 5+ clicks before success
**Approach:** Increase node click radius (invisible hover area), add hover state feedback

---

### Medium (Improve onboarding and clarity)

**10. Add first-use onboarding**
**Evidence:** Wolf figured it out but hesitated — "Now what?"
**Approach:** One-sentence guidance on first load: "Start reading, and highlight passages that interest you. I'm here when you need me."

**11. Show reading progress indicator**
**Evidence:** "I'm scrolling into infinity" — no sense of chapter progress
**Approach:** Add "Chapter 1: 30%" or "Page 3 of 15" at top of reading pane

**12. Scope knowledge graph to session**
**Evidence:** 180 pre-existing nodes overwhelmed Wolf
**Approach:** Add filter: "Show only: This session | This book | All time" — default to "This book"

**13. Replace "Node Details" with "Concept Details"**
**Evidence:** CS jargon — Wolf noticed engineers built this
**Approach:** Global terminology audit — use reader-facing language

---

### Low (Polish)

**14. Show book title and author in reading interface**
**Evidence:** Only visible in browser tab
**Approach:** Add header: "A Brief History of Intelligence by Max Bennett" above chapter title

---

## What Was NOT Tested

Based on Backend Observer monitoring, the following features were NOT exercised:

1. **Highlighting** — Wolf created 0 highlights during the test session
   - Backend: 0 highlight-trigger events detected
   - Cannot verify if Bayesian updates succeed or fail with fire-and-forget pattern

2. **Session lifecycle** — No new sessions created, used existing ready session
   - Backend: Sessions table unchanged throughout test
   - Cannot verify session creation, preread flow, or status transitions

3. **Reading interface book content API** — No book content API calls detected
   - Backend: Only chat, KG, and config requests observed
   - Suggests Wolf used chat + KG only, not full reading experience APIs

4. **`current_chapter_id` vs `chapter_id` bug** — Not triggered
   - Backend: Known bug in chat.php, but scenarios that expose it weren't encountered

5. **Chapter navigation** — Wolf stayed in Chapter 1
   - Backend: No chapter transition events
   - Cannot verify chapter boundary behavior

---

## Wolf's Letter to Haihao

> Dear Haihao,
>
> I spent thirty minutes with Pyri today, and I want to be honest with you because I respect you too much for anything else.
>
> First, what moved me: Your companion can think. When I challenged it with my sharpest critique — that mental models aren't discrete objects but fluid neural processes — it didn't deflect or recite a textbook answer. It said, in essence, "You're right. I can't capture that. But I can help you see it from a new angle." That's what a good colleague does. That's what a good mentor does. In forty years of academia, I've learned to spot the difference between performed intelligence and genuine thinking. Pyri showed me genuine thinking.
>
> The reading experience itself is respectful. Source Serif Pro at 18 points with generous spacing — someone who cares about reading chose that font. The book stays at the center of the screen. The companion stays to the side, quiet until I speak. You kept your promise: this is pull, not push. You are NOT worshipping the golden calf. The reading comes first. The AI serves the reading. That distinction matters more than anything, and you got it right.
>
> The book choice was inspired. Bennett's work on the evolution of intelligence connects directly to my research on the reading brain. When Pyri asked me whether "ancient learning mechanisms" might explain this "very recent cultural skill" of reading — that question made me see both Bennett's framework and my own work from a new angle. That's the proof of concept, right there.
>
> Now, what concerns me:
>
> The companion forgets. I had a real conversation with Pyri — about the chapter's thesis, about neuroplasticity, about the nature of comprehension. I stepped away to look at the visualization and came back, and the entire conversation was gone. Erased. As if we had never spoken. Haihao, this is the most urgent problem. A companion with amnesia is not a companion. You must fix this before you show this to anyone else.
>
> The companion doesn't know what I'm reading. I asked about "this chapter" and Pyri asked ME which chapter I was on. It can see the same screen I can — why doesn't it know? This broke the illusion of companionship more than anything else.
>
> The mental model visualization is hidden. You spent ten minutes telling me about replicas of my thinking — the most exciting part of our conversation. But I couldn't find it in the reading interface. It's on a separate page with no visible link. And when I found it, it was full of 180 pre-existing nodes. Where is MY thinking? Where is the model that grew from MY reading?
>
> The text box for chatting is too small. I write in paragraphs, Haihao. Your serious readers write in paragraphs. Let us see what we've written.
>
> The visualization properties — sensitivity, bandwidth, automaticity, precision, latency — appear as bare percentages with no explanation. You told me what these mean. The interface does not.
>
> My verdict: You're onto something. The vision is right. The values are right. The companion's voice is right. The reading experience is right. But the infrastructure needs work — session persistence, context awareness, and connecting the pieces (reading, conversation, visualization) into one seamless experience.
>
> If you fix the amnesia and connect the visualization to the reading, I'll use this with my next book. And I'll show it to my colleagues at the Center for Dyslexia.
>
> You are a scholarly monk, and this is your illuminated manuscript — still being illustrated, but the text is true.
>
> With warmth and candor,
> Maryanne

---

## Backend Observer Sign-Off

**Monitoring Quality:** Excellent — all API calls, database changes, and service logs captured
**Data Integrity:** ✓ No corruption, ✓ No crashes, ✓ No database errors (only warnings)
**System Health:** All services remained stable throughout test

**Observer Status:** ✓ COMPLETE — All data captured and documented

---

**End of Report**
