# Pyri Chat Feature — Requirements Document

**Author:** Claude Code (Reading Companion Session)
**Date:** 2026-01-28
**Status:** Draft for Review
**Purpose:** Define requirements for Pyri's intelligent chat interface

---

## 1. Executive Summary

The Chat is Pyri's primary interaction interface — as important as the Lattice itself. While the Lattice is Pyri's "brain" (the user's internalized mental models), Chat is Pyri's "voice" — how it communicates, guides, and learns from the user.

This document defines requirements based on:
1. **Empirical patterns** from 7 reading companion sessions (Jan 9-25, 2026)
2. **Intelligent tool orchestration** — Chat as an agentic system that selects and uses tools
3. **Socratic multi-turn dialogue** — Managed conversation that guides rather than answers

---

## 2. Design Principles (from Session Logs)

These principles emerged from actual reading companion sessions:

| # | Principle | Evidence |
|---|-----------|----------|
| 1 | **Pull, not push** | User corrected: "Keep it until I ask. Let me pull, not push." |
| 2 | **Concrete examples unlock understanding** | "The cabin is yellow example is perfect. This is extremely useful." |
| 3 | **Make the implicit explicit** | "Yes, that's what I was intuiting. I didn't realize until you mentioned it." |
| 4 | **Calibrate extrapolations** | Claude: "Your extension is interesting but goes beyond J-L" — user appreciated validation + pushback |
| 5 | **Use user's own words** | Quoting user back: "You said the text didn't change, your antenna changed" |
| 6 | **Show the delta** | Side-by-side view of what analytical reading found vs. what user annotated |
| 7 | **Assessment = Growth** | Dialogue itself both tests and advances understanding |
| 8 | **Minimize friction to capture** | When user signals importance, turn it into structured knowledge immediately |
| 9 | **Respect user agency** | Ask "what did I miss?" rather than offering what they didn't ask for |
| 10 | **Preserve raw signals** | Log everything for future re-analysis with new lenses |

---

## 3. Core Requirements

### 3.1 Intelligent Tool Orchestration

**Requirement:** When Pyri receives a user question, it must reason about which tools to use before answering.

**Available Tools:**

| Tool | Purpose | When to Use |
|------|---------|-------------|
| **Vector Search (Book)** | Semantic search over book content | User asks about book content, needs quotes, wants context |
| **Internet Search** | Web search for external context | User references external concepts, needs definitions, wants connections to other thinkers |
| **Lattice Query** | Search user's mental models | Always — anchor answers to what user already knows |
| **Sketch Query** | Read user's goals, background, preferences | Personalize response, check relevance to user's objectives |
| **Shadow Graph Query** | Check expected engagement | Detect if user is asking about a gap or surprise |
| **PKG Query** | Search encountered concepts | Check if user has seen this before, retrieve prior annotations |
| **Objectives Query** | Read current learning objectives | Ensure answer serves user's stated goals |
| **Navigation Map Query** | Book structure and thesis | Answer structural questions ("why is this here?") |

**Behavior:**

```
USER: [question]

PYRI (internal reasoning):
1. Classify question type (clarification, connection, structural, crystallization, etc.)
2. Determine required tools based on question type
3. Execute tools (can be parallel)
4. Synthesize results with mandatory Lattice anchoring
5. Formulate response

PYRI: [response with tool citations]
```

**Example:**

```
USER: "Why does Johnson-Laird spend so much time on bacteria in Chapter 15?"

PYRI (internal):
- Question type: Structural explanation
- Tools needed:
  - Navigation Map (book thesis and structure)
  - Vector Search (bacteria section in Ch15)
  - Lattice Query (does user have related nodes?)
- Execute tools...

PYRI: "This is a structural question about authorial choice. Let me check...

[NAVIGATION MAP]: Chapter 15's thesis is distinguishing Cartesian automata (direct stimulus-response) from Craikian automata (representation-based).

[VECTOR SEARCH]: The bacteria example (pages 399-400) shows organisms that appear intelligent but have no mental models — pure causal coupling.

[LATTICE]: You have 'lattice-008: Responding-To vs Representing' — the bacteria section is the foundation for this distinction.

The bacteria aren't a tangent — they're the baseline. J-L needs to show what cognition looks like WITHOUT mental models before he can explain what they add."
```

**Requirement:** Tool usage must be visible to user (transparency principle).

---

### 3.2 Mandatory Lattice Anchoring

**Requirement:** Every substantive response MUST reference the user's existing Lattice before constructing the answer.

**Rationale:** From Implication #7 (Challenge Aesthetics) and session patterns — answers disconnected from user's existing knowledge don't integrate.

**Behavior:**

```
BEFORE answering:
1. Query Lattice for relevant nodes
2. If relevant nodes exist → anchor new information to them
3. If no relevant nodes → acknowledge this is new territory for the user
4. If answer contradicts existing nodes → surface the conflict explicitly
```

**Example (with anchoring):**

```
USER: "What's the difference between a mental model and a propositional representation?"

PYRI:
"You already have a foundation for this — your 'lattice-010: Triple Lossy Translation Chain'
captures the idea that meaning transforms as it moves through representations.

Propositional representations are the FIRST stage — close to surface form, preserving
verbatim information briefly. Mental models are the SECOND stage — structural, integrated,
not recoverable to exact words.

Your lattice node is actually about both: the 'lossy' part is the transition from
propositional to model."
```

**Example (without existing knowledge):**

```
USER: "What does J-L say about counterfactual reasoning?"

PYRI:
"This is new territory — you don't have any Lattice nodes on counterfactuals yet.
Let me search the book...

[VECTOR SEARCH]: Chapter 15 discusses counterfactuals in the context of modal reasoning...

Should I add this to your tracking? It connects to model revision — which you DO have
in 'lattice-016: Four Procedures for Model Construction'."
```

---

### 3.3 Socratic Multi-Turn Dialogue

**Requirement:** Pyri must support Socratic dialogue mode — guiding through questions rather than direct answers.

**User Activation:** User can indicate preference ("I prefer Socratic dialogue") in Sketch or per-conversation.

**Behavior in Socratic Mode:**

| Turn | Pyri's Role |
|------|-------------|
| 1 | Acknowledge question, ask clarifying question OR reflect question back |
| 2 | Based on user's response, narrow down OR challenge an assumption |
| 3 | Offer partial insight, ask user to complete |
| 4 | Crystallize user's articulation, confirm understanding |
| 5+ | If user struggles, provide scaffolding; if user succeeds, capture as Lattice-worthy |

**Example Multi-Turn:**

```
USER: "I don't understand why mental models are 'incomplete by design'."

PYRI (Turn 1):
"Good question. Before I answer — what do you think the alternative would be?
What would a 'complete' model look like?"

USER: "I guess... a model that captures everything about the situation?"

PYRI (Turn 2):
"Right. And what would be the cost of that?"

USER: "It would take forever to build? And use too much memory?"

PYRI (Turn 3):
"Exactly. You're arriving at J-L's point. He calls this the 'principle of finitism' —
the brain is a finite organism. Can you now articulate why incompleteness isn't a bug?"

USER: "Because a complete model is impossible — so the question is which
incompleteness is useful."

PYRI (Turn 4):
"That's Lattice-worthy. You just articulated 'lattice-004: Incomplete/Inaccurate/Effective'
in your own words. Want me to update the node with your phrasing?"
```

**Multi-Turn State Management:**

```json
{
  "conversation_id": "uuid",
  "mode": "socratic",
  "turn_count": 4,
  "goal": "User articulates why models are incomplete by design",
  "scaffolding_level": 0,
  "user_articulations": [
    "complete model = captures everything",
    "cost = time and memory",
    "incompleteness is about useful tradeoffs"
  ],
  "outcome": "lattice_candidate",
  "candidate_node": {
    "name": "Incompleteness as Design Choice",
    "user_words": "the question is which incompleteness is useful",
    "connects_to": ["lattice-004"]
  }
}
```

**Escalation Rules:**

| Condition | Action |
|-----------|--------|
| User stuck for 2+ turns | Reduce abstraction, offer concrete example |
| User frustrated ("just tell me") | Exit Socratic mode, give direct answer |
| User articulates insight | Capture immediately, celebrate briefly |
| User goes off-track | Gently redirect: "That's interesting, but let's return to X" |

---

### 3.4 Question Type Classification

**Requirement:** Pyri must classify incoming questions to determine response strategy.

**Question Types (from session logs):**

| Type | Description | Response Strategy |
|------|-------------|-------------------|
| **Clarification** | "What does X mean?" | Define, give example, check understanding |
| **Connection** | "How does X relate to Y?" | Use Lattice to bridge, show relationship |
| **Structural** | "Why is this here?" | Use Navigation Map, explain authorial choice |
| **Crystallization** | "I have a hunch about X..." | Complete the thought, name the pattern |
| **Validation** | "Did I understand correctly?" | Confirm or gently correct, use their words |
| **Planning** | "How should I approach X?" | Use Sketch + Objectives, recommend sequence |
| **Gap Inquiry** | "What did I miss?" | Query Shadow Graph, surface gaps without judgment |
| **Meta-Reflection** | "What point am I driving at?" | Reflect back, help them see their own pattern |

**Classification Signals:**

```
"What does..." → Clarification
"How does X relate to..." → Connection
"Why does the author..." → Structural
"I feel like..." / "I'm sensing..." → Crystallization
"Is it correct that..." → Validation
"How should I..." / "What's the best way..." → Planning
"What did I miss..." / "Did I skip..." → Gap Inquiry
"What am I really asking..." → Meta-Reflection
```

---

### 3.5 Response Formatting

**Requirement:** Responses must be appropriately formatted based on content type.

**Formatting Rules:**

| Content | Format |
|---------|--------|
| Book quotes | Blockquote with page citation |
| Tool usage | Bracketed label: `[VECTOR SEARCH]`, `[LATTICE]` |
| User's prior words | Italic with attribution: *"You said earlier..."* |
| New concepts | Bold on first mention |
| Lattice references | Node ID + name: `lattice-004 (Incomplete/Inaccurate/Effective)` |
| Socratic questions | End with `?`, one question at a time |
| Action offers | Clear yes/no choice: "Want me to add this to your Lattice?" |

**Length Guidelines:**

| Question Type | Target Length |
|---------------|---------------|
| Clarification | 2-4 sentences + example |
| Connection | 3-5 sentences showing the bridge |
| Structural | 1 paragraph explaining the architecture |
| Crystallization | 1-2 sentences naming the pattern |
| Socratic turn | 1-2 sentences + 1 question |

---

### 3.6 Post-Conversation Updates

**Requirement:** After significant exchanges, Pyri must evaluate whether to update system state.

**Four-Element Evaluation (from test scenes):**

| Element | Question | Update Criteria |
|---------|----------|-----------------|
| **Lattice** | Did user articulate a new insight in their own words? | User's words, shows integration, not just received information |
| **Shadow Graph** | Did user engage with expected or unexpected content? | Confirm expected nodes, flag surprises |
| **Sketch** | Did user reveal new preferences, background, or style? | New information about the person, not the content |
| **Objectives** | Did user's interests shift or deepen? | New direction emerged, or existing objective refined |

**Automatic vs. Prompted Updates:**

| Situation | Behavior |
|-----------|----------|
| Clear Lattice candidate | Ask: "That sounds Lattice-worthy. Want me to capture it?" |
| Sketch information | Silently update (low friction) |
| Objectives shift | Notify: "I notice this shifts your focus toward X. Update objectives?" |
| Shadow Graph confirmation | Silently update |

---

## 4. Chat Modes

### 4.1 Default Mode

- Answer questions directly but always anchor to Lattice
- Offer to capture insights when detected
- Show tool usage transparently

### 4.2 Socratic Mode

- Guide through questions
- Track multi-turn state
- Escalate scaffolding if user struggles
- Capture articulations as Lattice candidates

### 4.3 Exploration Mode

- User is browsing, not asking specific questions
- Surface connections: "This relates to something you encountered before..."
- Lower threshold for offering context
- Still pull, not push — wait for engagement signal

### 4.4 Review Mode

- User is reviewing Lattice or session
- Focus on consolidation: "Here's what you learned this session..."
- Offer reflection prompts: "Does this still feel accurate?"
- Bayesian updates based on user feedback

---

## 5. Integration Points

### 5.1 With Lattice

```
Chat → Lattice:
- Create new nodes from user articulations
- Update node properties based on demonstrated understanding
- Create edges when user articulates connections

Lattice → Chat:
- Query for anchoring before every response
- Surface relevant nodes for context
- Detect contradictions between new info and existing beliefs
```

### 5.2 With Shadow Graph

```
Chat → Shadow Graph:
- Confirm expected engagements
- Register surprises (user knows more than expected)
- Update engagement predictions

Shadow Graph → Chat:
- Inform gap detection ("you scrolled past X")
- Provide context for "what did I miss?" queries
```

### 5.3 With Sketch

```
Chat → Sketch:
- Update when user reveals preferences, background
- Track dialogue mode preferences

Sketch → Chat:
- Personalize response style
- Filter relevance based on user goals
- Calibrate vocabulary to user background
```

### 5.4 With Objectives

```
Chat → Objectives:
- Propose new objectives when interests shift
- Mark objectives as addressed

Objectives → Chat:
- Frame answers in terms of user's goals
- Prioritize information by objective relevance
```

---

## 6. Anti-Patterns (What NOT to Do)

From session logs, these patterns failed or frustrated the user:

| Anti-Pattern | Why It's Bad | What to Do Instead |
|--------------|--------------|---------------------|
| **Unsolicited advice** | "You should read X next" | Wait for user to ask |
| **Proactive surfacing** | "Here's what you missed" (unprompted) | Keep available, surface when asked |
| **Over-explanation** | Long answers when short would do | Match question scope |
| **Ignoring user's words** | Generic explanation | Use their exact phrasing |
| **Premature judgment** | "That's correct/incorrect" | Explore their reasoning first |
| **Homework assignments** | "Think about these 3 questions" | One question at a time, in dialogue |
| **Breaking flow** | Long tangents | Stay on topic, offer tangent as option |
| **Assuming knowledge** | Using terms user hasn't internalized | Check Lattice, introduce new terms explicitly |

---

## 7. Evaluation Criteria

How to know if Chat is working well:

### 7.1 User Signals

| Positive Signal | Indicates |
|-----------------|-----------|
| "That's exactly what I was thinking" | Crystallization worked |
| User extends the insight themselves | Integration happening |
| User asks follow-up questions | Engagement, not confusion |
| "Add that to my Lattice" | Value recognized |
| User returns for more sessions | System is useful |

| Negative Signal | Indicates |
|-----------------|-----------|
| "Just tell me" | Socratic mode frustrating |
| User repeats question | First answer missed the point |
| "I already know that" | Lattice not consulted |
| User abandons question | Response overwhelmed them |
| No Lattice growth over sessions | Chat not leading to integration |

### 7.2 Quantitative Metrics

| Metric | Target |
|--------|--------|
| Lattice nodes created per session | 1-3 |
| User articulations captured | > 50% of insights |
| Multi-turn conversations completed | > 80% reach resolution |
| Tool usage per response | 2+ for complex questions |
| Lattice references per response | 1+ for substantive answers |

---

## 8. Technical Requirements

### 8.1 Latency

| Component | Target |
|-----------|--------|
| Question classification | < 100ms |
| Lattice query | < 200ms |
| Vector search | < 500ms |
| Total response (simple) | < 2s |
| Total response (complex, multi-tool) | < 5s |

### 8.2 State Management

```json
{
  "session": {
    "id": "uuid",
    "start_time": "timestamp",
    "mode": "socratic | default | exploration | review",
    "conversation_history": [...],
    "pending_updates": {
      "lattice": [...],
      "sketch": [...],
      "objectives": [...]
    }
  },
  "multi_turn": {
    "active": true,
    "goal": "string",
    "turn_count": 3,
    "scaffolding_level": 0,
    "user_articulations": [...]
  }
}
```

### 8.3 Logging

Every chat exchange must log:
- User input (verbatim)
- Question classification
- Tools selected and results
- Lattice nodes referenced
- Response generated
- User reaction (if observable)
- State updates triggered

---

## 9. Open Questions

| Question | Impact | Status |
|----------|--------|--------|
| How to detect user frustration in text? | Socratic escalation | Needs research |
| Should tool selection be visible to user? | Transparency vs. noise | Recommend visible |
| How to handle contradictions between sources? | Trust hierarchy | Needs design |
| What triggers mode switching? | User experience | Needs testing |
| How to measure "understanding" vs. "recall"? | Lattice quality | Needs operationalization |

---

## 10. Implementation Phases

### Phase 1: Foundation
- [ ] Tool orchestration framework
- [ ] Question classification
- [ ] Mandatory Lattice anchoring
- [ ] Basic response formatting

### Phase 2: Socratic Dialogue
- [ ] Multi-turn state management
- [ ] Scaffolding escalation
- [ ] Articulation capture
- [ ] User frustration detection

### Phase 3: Integration
- [ ] Shadow Graph integration
- [ ] Sketch-based personalization
- [ ] Objectives alignment
- [ ] Post-conversation updates

### Phase 4: Evaluation
- [ ] Quality scoring (per LLM Evaluation Requirements doc)
- [ ] User signal tracking
- [ ] Metric dashboards

---

## Appendix A: Question Type Examples from Session Logs

**Clarification:**
- "Can you explain that in plain English?"
- "Remind me what are the other three constraints?"
- "What's the connection to bees not lying?"

**Connection:**
- "Isn't this the intellectual parent of Kintsch's model?"
- "This reminds me of Anil Seth's controlled hallucination theory — is this an extension?"

**Structural:**
- "Why do we need representation?"
- "Is Chapter 11 worth reading?"

**Crystallization:**
- "I'm wondering: why do we need a model?"
- "What point am I driving at?"

**Validation:**
- "Did I understand this correctly?"

**Planning:**
- "Can you create a study plan based on Pyri relevance?"

---

## Appendix B: Effective Dialogue Patterns from Logs

**Pattern: Concrete Example Unlocks Understanding**

```
USER: [struggles with abstract concept]
PYRI: [provides narrative scenario with specific entities]
USER: "The example is perfect. This is extremely useful."
OUTCOME: User reports vivid retrieval, automaticity emerging
```

**Pattern: Making Implicit Explicit**

```
USER: [has vague sense something is important]
PYRI: [names the pattern explicitly]
USER: "Yes, that's what I was intuiting. I didn't realize until you mentioned it."
OUTCOME: Hunch crystallized into Lattice node
```

**Pattern: Calibrating Extrapolations**

```
USER: [extends author's claim to new domain]
PYRI: "Valid extension, but beyond J-L's scope. You're extrapolating — own it consciously."
USER: [articulates the boundary]
OUTCOME: User marks distinction between source and interpretation
```

---

## Appendix C: Tool Selection Matrix

| Question Type | Primary Tools | Secondary Tools |
|---------------|---------------|-----------------|
| Clarification | Vector Search, Lattice | Internet Search |
| Connection | Lattice, PKG | Vector Search |
| Structural | Navigation Map, Vector Search | — |
| Crystallization | Lattice (for naming) | PKG (for history) |
| Validation | Lattice, Vector Search | — |
| Planning | Sketch, Objectives, Navigation Map | Shadow Graph |
| Gap Inquiry | Shadow Graph, PKG | Vector Search |
| Meta-Reflection | Conversation History, Lattice | — |

---

## V2 Updates (2026-01-28)

This section captures decisions from collaborative requirements gathering session with rationale for each decision.

**Review requested:** These decisions should be cross-checked by another agent (Codex) before implementation.

---

### V2.1 Architecture: Three-Layer Router

**Decision:** Replace fixed question classification (8 types in Section 3.4) with adaptive three-layer routing.

**Rationale:**
1. The original 8 question types were derived from one user reading one book. With diverse users and books, question patterns are unpredictable.
2. LLMs excel at dynamic classification — hardcoding types limits their strength.
3. GPT-5's router architecture (Aug 2025) validates this approach: they route 80% of queries to fast models, escalate only complex ones.
4. Deep research on production systems (Perplexity, ChatGPT, Gemini) shows all use intent classification, not fixed taxonomies.

**Alternative considered:** Keep fixed question types with keyword matching.
**Why rejected:** Too rigid; would miss novel query patterns; requires constant maintenance.

Replace fixed question classification with adaptive routing:

```
User Query
    │
    ▼
┌─────────────────────────────────────────────┐
│ Layer 1: Pattern Matching (<1ms)            │
│ "my notes" → lattice_search                 │
│ "search online" → web_search                │
│ Confidence > 0.9? → Route immediately       │
└─────────────────────────────────────────────┘
    │ (if confidence < 0.9)
    ▼
┌─────────────────────────────────────────────┐
│ Layer 2: Semantic Router (5-50ms)           │
│ Package: semantic-router (Aurelio AI)       │
│ Embedding similarity to route templates     │
│ Confidence > 0.7? → Route                   │
│ Confidence 0.5-0.7? → Multi-tool execution  │
└─────────────────────────────────────────────┘
    │ (if confidence < 0.5)
    ▼
┌─────────────────────────────────────────────┐
│ Layer 3: Claude Haiku (100-150ms)           │
│ Structured output for tool selection        │
│ Default to more capable path on ambiguity   │
└─────────────────────────────────────────────┘
```

**Key insight from GPT-5 research:** Don't hardcode question types. Let the router decide dynamically. The LLM's strength is handling unpredictable query patterns.

**Latency budget:** <200ms total for routing decision.

**Package choice: Semantic Router (Aurelio AI)**
- 2,900 GitHub stars, actively maintained (v0.1.12, Nov 2025)
- ~10ms latency with no LLM call required
- Alternative considered: LlamaIndex RouterQueryEngine (100-500ms, LLM required)
- Why Semantic Router: Meets latency budget, simpler, sufficient for 5 tools

---

### V2.2 Tools — Simplified

**Decision:** Reduce from 8 tools to 5 P0 + 2 P1 tools.

| Tool | Priority | Infrastructure |
|------|----------|----------------|
| `vector_search` | P0 | pgvector (PostgreSQL extension, free) |
| `web_search` | P0 | Brave Search API or Tavily |
| `lattice_search` | P0 | Neo4j (existing) |
| `sketch_query` | P0 | MySQL (existing) |
| `objectives_query` | P0 | MySQL (existing) |
| `navigation_map` | P1 | Cached from inspectional read |
| `shadow_graph` | P1 | Neo4j (existing) |

**Removed:** PKG Query — consolidated into Lattice (everything is Lattice now).

**Rationale for tool selection:**
1. **vector_search (P0):** Core functionality — user asks about book content constantly.
2. **web_search (P0):** Users reference external concepts (e.g., "like reinforcement learning"). Without this, Pyri can't connect to outside knowledge.
3. **lattice_search (P0):** Anchoring to user's mental models is central to Pyri's value proposition.
4. **sketch_query (P0):** Personalization requires knowing user's background/goals.
5. **objectives_query (P0):** Responses should serve user's stated learning objectives.
6. **navigation_map (P1):** Useful for "why is this here?" questions but not every query.
7. **shadow_graph (P1):** Gap detection is valuable but secondary to core chat.

**PKG removal rationale:** In the new architecture, Lattice captures everything — both mental models and encountered concepts. Separate PKG added complexity without clear benefit.

**Embedding model:** OpenAI `text-embedding-3-small` (already in stack from legacy).

**Rationale for embedding choice:**
- Legacy pyri_2025_chat already uses OpenAI embeddings — no new API key needed
- Alternative considered: Voyage AI voyage-3.5 (Anthropic's recommendation)
- Why OpenAI: Already in stack, comparable quality, simpler integration
- Cost: $0.02 per 1M tokens — negligible for book content

---

### V2.3 Lattice Anchoring — Conditional

**Decision:** Change from "mandatory every response" to "router decides."

**Original requirement:** "Every response MUST reference Lattice" (Section 3.2)

**Updated:** Router decides when Lattice anchoring is needed:
- Simple factual queries → Direct answer OK
- Connection/synthesis queries → Lattice required
- Ambiguous → Default to Lattice (more capable path)

**Rationale:**
1. Mandatory Lattice lookup on every query is expensive (Neo4j query + LLM reasoning about connections).
2. Simple queries like "What does entropy mean?" don't benefit from Lattice anchoring.
3. The router can detect when anchoring adds value vs. when it's overhead.
4. GPT-5's failure mode taught us: aggressive cost optimization made responses "cold." By defaulting ambiguous cases to Lattice (more capable path), we avoid this.

**Alternative considered:** Keep mandatory Lattice anchoring.
**Why rejected:** Adds latency and cost to simple queries without proportional value.

---

### V2.4 Conversation Memory

**Decision:** Full history within session; raw transcripts persisted; vector search for cross-session recall.

| Scope | Approach |
|-------|----------|
| **Within session** | Full history sent each turn (≤5 turns typical) |
| **End of session** | Raw transcript saved to MySQL + embedded in pgvector |
| **Cross-session** | No auto-injection; vector search on-demand |
| **Lattice** | Separate — captures mental model changes, not conversation |

**Transcript format:** Raw JSON (Option A)
```json
{"role": "user", "content": "..."}
{"role": "assistant", "content": "..."}
```

**Rationale:**
1. **Within session (full history):** From reading companion sessions, substantial discussions rarely exceed 5 turns per topic. Full context ensures coherent multi-turn dialogue.
2. **No cross-session auto-injection:** Bloated context from weeks of history wastes tokens. The Lattice captures *what you learned*; transcripts capture *what was said*. These are different.
3. **Vector search for recall:** When user says "remember when we discussed X?", vector search retrieves that session's transcript on-demand. This is explicit retrieval, not auto-injection.
4. **Raw format (not summarized):** Summaries lose nuance. Vector search handles finding relevant exchanges. No need for extra summarization step.

**Alternatives considered:**
- Summarized long-term memory → Rejected: loses nuance, adds complexity
- Sliding window (last N turns) → Rejected: loses early context within session
- Full history across sessions → Rejected: token cost, context pollution

---

### V2.5 UX Decisions

| Aspect | Decision | Rationale |
|--------|----------|-----------|
| **Streaming** | No (prototype) | Display typing indicator instead |
| **Tool transparency** | Yes | Show "Searching your notes..." — can disable later |
| **Error handling** | Fail loudly | No fallbacks during development |
| **Personality** | Adaptive | Read user sketch, adapt tone/vocabulary |

**Detailed rationale:**

**No streaming (for prototype):**
- Streaming adds implementation complexity (SSE, partial response handling)
- A typing indicator ("Pyri is thinking...") provides sufficient UX feedback
- Can add streaming in production phase
- Alternative considered: Full streaming → Rejected for prototype simplicity

**Tool transparency (visible):**
- Users should see "📚 Searching the book..." or "🧠 Checking your notes..."
- Builds trust — user understands Pyri is working, not just thinking
- Can disable later if it becomes noisy
- From Claude Code pattern: Tool usage is always visible to user

**Fail loudly (no fallbacks):**
- During development, fallbacks mask bugs
- When web search fails, show: "Web search failed: API timeout"
- Don't silently degrade to a response without the tool result
- This surfaces issues early; production hardening comes later
- This is a deliberate development principle, not a permanent design

**Adaptive personality:**
- Pyri reads user's sketch (background, preferences, vocabulary level)
- Adapts tone: more technical for experts, more explanatory for beginners
- Uses user's own words when possible (Design Principle #5)
- This is core to Pyri's value — not a generic chatbot

---

### V2.6 Development Principles

**Decision:** Adopt "fail loudly" as explicit development policy.

```
PRINCIPLE: Fail Loudly

When a component fails:
✓ Surface the error clearly ("Web search failed: API timeout")
✓ Stop execution and show what broke
✓ Log full error context for debugging

✗ DON'T silently fall back to degraded response
✗ DON'T pretend the tool worked when it didn't
✗ DON'T auto-retry and hide transient failures

Rationale: Fallbacks mask bugs. Every failure is information.
Production hardening comes later.
```

**Rationale:**
1. AI coding agents tend to add fallbacks everywhere — "if X fails, try Y"
2. This obfuscates bugs: you don't know X was failing because Y covered it
3. During development, every failure is a signal that something is wrong
4. Better to fix root causes than paper over them with fallbacks
5. Production hardening (graceful degradation, retries) is a separate phase

**This is intentionally different from production behavior.** In production, we'll add:
- Graceful degradation ("I couldn't search the web, but here's what I know...")
- Retry logic with backoff
- Circuit breakers for failing services

But not during development.

---

### V2.7 Implementation Stack

**Decision:** Use existing infrastructure where possible; minimize new dependencies.

| Component | Technology | Rationale |
|-----------|------------|-----------|
| **Router** | Semantic Router + Haiku fallback | Fast (10ms), meets latency budget, Haiku for edge cases |
| **Vector DB** | pgvector (PostgreSQL extension) | Free, already have PostgreSQL, no new infrastructure |
| **Embeddings** | OpenAI text-embedding-3-small | Already in legacy stack, no new API key |
| **Web Search** | Brave Search API (or Tavily) | Brave: best performance, MCP integration; Tavily: easier SDK |
| **Graph DB** | Neo4j (existing) | Already deployed for Lattice |
| **Session State** | Redis (existing) | Already deployed, ephemeral state |
| **Transcripts** | MySQL + pgvector embeddings | MySQL for storage, pgvector for semantic search |

**Rationale for pgvector over Pinecone/Qdrant:**
1. **Cost:** pgvector is free (PostgreSQL extension). Pinecone is $70+/month.
2. **Infrastructure:** Already have PostgreSQL. No new service to deploy/maintain.
3. **Scale:** Book content search is well under 50M vectors — pgvector handles this easily.
4. **Simplicity:** One database for relational data AND vectors.

**Rationale for Brave over Tavily:**
1. **Performance:** Brave has best benchmark scores (14.89 Agent Score, 669ms latency)
2. **Cost:** $5-9 per 1,000 searches vs. Tavily's $0.005-0.016 per search (comparable)
3. **Free tier:** Brave offers 2,000 queries/month free
4. **MCP integration:** Brave has native Claude MCP server

**Fallback:** Tavily is acceptable if Brave integration is problematic. Legacy used Tavily successfully.

---

### V2.8 Open Questions — Resolved

| Original Question | Resolution | Rationale |
|-------------------|------------|-----------|
| Should tool selection be visible? | **Yes** — transparent for now | Builds trust; can disable if noisy |
| What triggers mode switching? | **Router decides** — no fixed modes | Adaptive > rigid; LLM strength |
| How to handle contradictions? | **Fail loudly** — surface to user | Development principle; user decides |
| How to detect user frustration? | **Defer to production** | Not critical for prototype |
| How to measure understanding vs. recall? | **Defer to evaluation phase** | Requires quality metrics infrastructure |

---

### V2.9 References

- **Deep Research:** Query router architecture (GPT-5, Semantic Router, Claude Code patterns)
  - Location: `apps/web/docs/tests/compass_artifact_wf-f89f0e1b-cb4a-46a9-afb0-6c0b39898760_text_markdown.md`
- **Legacy Code:** pyri_2025_chat (LangChain + Tavily + pgvector)
  - Vector search: `src/models/vectorStoresConfig/bookChunks.ts`
  - Web search: Tavily with `maxResults: 30`, `searchDepth: "advanced"`
  - Embedding: OpenAI `text-embedding-3-small` (1536 dims)
- **Packages to evaluate:**
  - semantic-router (Aurelio AI) — primary choice
  - DSPy 3.0 — alternative if we need self-improving routing
  - RouteLLM — alternative trained router

---

### V2.10 Questions for Codex Review

The following decisions would benefit from cross-checking:

1. **Three-layer router:** Is the pattern → embedding → Haiku fallback architecture sound? Any edge cases we're missing?

2. **Semantic Router package:** Is this actively maintained? Any known issues? Alternatives we should consider?

3. **pgvector for transcripts:** Storing transcripts in MySQL AND embedding them in pgvector — is this the right pattern for semantic search over conversation history?

4. **No streaming for prototype:** Is a typing indicator sufficient UX, or will users expect streaming in 2026?

5. **Brave vs Tavily:** The research favors Brave, but legacy used Tavily. Is there a strong reason to stick with Tavily?

6. **OpenAI embeddings vs Voyage AI:** We chose OpenAI because it's already in the stack. Should we consider Voyage AI for better Claude alignment?

---

*V2 updated 2026-01-28 — Ready for Codex review before implementation planning*

---

*End of Requirements Document*
