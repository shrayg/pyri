# Pyri Test Scenes

10 scenes designed to test Pyri's implemented features using "A Brief History of Intelligence" (Chapters 1-2).

These scenes are grounded in actual reading companion sessions from the Mental Models book project.

---

## Scene Overview

| Scene | Title | What It Tests | Grounded In |
|-------|-------|---------------|-------------|
| 1 | **Session Start** | Pyri reads user sketch + empty lattice, generates reading objectives | Architecture as described |
| 2 | **Shadow Graph Spawns** | User reads intro; background pre-reads Ch1-2 section by section, builds target mental models | Architecture as described |
| 3 | **Aligned Highlight — Entropy & DNA** | User highlights passage about entropy/DNA origins (genuine Ch1 content); matches shadow graph | Ch1 content: "the first true rebellion against entropy" |
| 4 | **Gap Detection — Scrolling Past Important Concept** | User scrolls past "bilateral symmetry" section (Ch2); shadow graph flags as important, Pyri detects gap | Ch2 content: bilaterians, body plans |
| 5 | **Gap Surfaced via Pull** | User asks "what did I miss?"; Pyri surfaces the gap without feeling like homework | Implication #4: pull not push |
| 6 | **Surprise Highlight — User Brings External Knowledge** | User highlights something and connects to external podcast (like Ned Block); Pyri evaluates if shadow graph needs updating | Ned Block moment in logs |
| 7a | **Chat: Clarification Question** | User asks "I don't understand X" — Pyri uses vector search of book to find relevant passages | Confusion about correspondence/coherence in logs |
| 7b | **Chat: Connection Question** | User asks how concepts relate — Pyri uses lattice + web search for external context | Kintsch → J-L connection in logs |
| 8 | **Crystallizing a Hunch** | User has vague sense of something, articulates partial understanding; Pyri makes implicit explicit | "I had a hunch... you made it explicit" moment |
| 3b | **Study Plan Generation** | User finishes Ch1, asks for study plan; Pyri uses lattice + sketch + book structure to recommend chapter priorities | User request in Mental Models sessions |
| 9 | **Structural Explanation — "Why is this here?"** | User asks why a section exists in the book's structure; Pyri explains how it serves the thesis | Turing machine question (Implication #15) |
| 10 | **Lattice Promotion & Session End** | Insight gets promoted to Lattice with properties; user views updated Knowledge Graph | Assessment = Growth, Bayesian updates |

---

## Detailed Scenes

### Scene 1: Session Start

**Context:** A new user opens "A Brief History of Intelligence" for the first time. This is a cold start — new user, empty Lattice.

**User Sketch (stub for testing):**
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

**Current Lattice:** Empty (new user)

---

#### Step 1: User Action
User navigates to Pyri and selects "A Brief History of Intelligence" from the library. The book loads in the reading interface.

#### Step 2: Pyri Backend Processing
1. **Read user sketch** — Pyri loads the user profile
2. **Read user Lattice** — Empty for this new user
3. **Read book metadata** — Title, author (Max Bennett), table of contents, introduction
4. **Generate reading objectives** — Based on:
   - User is a software engineer interested in AI (from sketch)
   - User has basic biology, minimal neuroscience (knowledge gaps)
   - Book traces evolution of intelligence through 5 "breakthroughs"
   - User wants to connect to AI (explicit goal)

#### Step 3: Pyri Generates Objectives
Pyri produces 3 personalized reading objectives:

| Objective | Rationale |
|-----------|-----------|
| "Understand what 'intelligence' meant before brains existed" | Addresses knowledge gap in biology; foundational for the book |
| "Trace the 5 evolutionary breakthroughs that led to human intelligence" | Maps to book structure; gives user a scaffold |
| "Identify parallels between biological intelligence and artificial intelligence" | Directly addresses user's stated goal; leverages CS expertise |

#### Step 4: UI Updates
- **Objectives tab** populates with the 3 generated objectives
- **Chat window** displays welcome message:

  > "Welcome to *A Brief History of Intelligence*. Based on your background in software engineering and interest in AI, I've suggested three reading objectives to guide your session. You can modify these or add your own. Ready when you are."

- **Reading pane** shows the book, starting at the Introduction or Chapter 1

#### Step 5: User Can Interact
User may:
- Accept the objectives and start reading
- Modify or add objectives via the "Create" button
- Ask Pyri a question in chat before starting

---

#### What We're Testing

| Component | Expected Behavior |
|-----------|-------------------|
| User sketch loading | Pyri correctly reads sketch from storage |
| Lattice loading | Pyri correctly reads (empty) Lattice |
| Objective generation | Objectives are personalized to sketch + book, not generic |
| UI: Objectives tab | Generated objectives appear in the Objectives panel |
| UI: Chat | Welcome message acknowledges user context |

---

#### Server Log Signals (for verification)
- `[SKETCH_LOADED]` — user sketch successfully read
- `[LATTICE_LOADED]` — user Lattice loaded (node_count: 0)
- `[BOOK_METADATA_LOADED]` — book info retrieved
- `[OBJECTIVES_GENERATED]` — 3 objectives created with reasoning
- `[UI_UPDATED]` — objectives and chat rendered

---

### Scene 2: Shadow Graph Spawns

**Context:** User has started reading — they scroll into the Introduction or beginning of Chapter 1. This triggers Pyri's background pre-reading process.

---

#### Step 1: User Action
User scrolls down and begins reading the Introduction. They spend 30+ seconds on the page, indicating genuine engagement (not just skimming past).

#### Step 2: Pyri Detects Engagement
Pyri detects that the user has started reading:
- Scroll position has moved into content
- Dwell time exceeds threshold
- This triggers the shadow graph generation process

#### Step 3: Background Process Spawns
Pyri spawns an asynchronous process that:

1. **Loads context:**
   - User sketch (software engineer, interested in AI, basic biology)
   - Current Lattice (empty)

2. **Pre-reads Chapter 1: "The World Before Brains"** section by section:
   - Section 1: Life before brains, entropy, DNA origins
   - Section 2: Early cellular intelligence, Paramecium
   - Section 3: (continues through chapter)

3. **For each section, simulates:**
   > "Given this user's sketch and current Lattice, if they read this section, what mental models should update or form?"

4. **Pre-reads Chapter 2: "The Birth of Good and Bad"** section by section:
   - Section 1: Bilateral symmetry, bilaterians
   - Section 2: Pain and pleasure, Bentham quote
   - Section 3: (continues through chapter)

#### Step 4: Shadow Graph Produced
The background process produces a **shadow graph** (target mental models):

| Shadow Node | Source Section | Why Important for This User |
|-------------|----------------|----------------------------|
| "Entropy as the enemy of life" | Ch1, Section 1 | Foundational concept; CS background helps (thermodynamics in computing) |
| "DNA as information storage" | Ch1, Section 1 | Direct parallel to computer memory — connects to user's expertise |
| "Intelligence without brains" | Ch1, Section 2 | Challenges assumptions; relevant to AI (intelligence ≠ neural networks) |
| "Bilateral symmetry → directed movement" | Ch2, Section 1 | Key evolutionary breakthrough; structural insight |
| "Valence: good/bad as navigation primitive" | Ch2, Section 2 | Foundation for reward signals — connects to reinforcement learning in AI |

Shadow graph also includes **expected connections**:
- "DNA as information storage" → "Intelligence without brains" (information processing predates neurons)
- "Valence" → "Bilateral symmetry" (moving toward good, away from bad requires directionality)

#### Step 5: Shadow Graph Stored
Shadow graph is saved and associated with:
- This user
- This book
- Chapters 1-2 scope
- Timestamp

It's now available for delta comparisons as the user reads and interacts.

#### Step 6: What the User Sees
- **Reading pane:** User continues reading normally, uninterrupted
- **Knowledge Graph (if opened):** User can see the shadow graph nodes appearing
  - Nodes may be visually distinguished (e.g., lighter color, "target" label) to indicate they're shadow/expected nodes, not yet confirmed by user engagement
- **Chat:** No interruption — Pyri works silently in background

---

#### What We're Testing

| Component | Expected Behavior |
|-----------|-------------------|
| Engagement detection | Pyri correctly detects when user starts reading |
| Background process spawn | Pre-reading process starts without blocking UI |
| Section-by-section processing | Each section processed with user context |
| Shadow node generation | Nodes are relevant to user's sketch (e.g., CS parallels) |
| Shadow connections | Edges between nodes are logical |
| Knowledge Graph UI | Shadow graph visible when user opens graph view |
| Non-interruption | User's reading flow is not disrupted |

---

#### Server Log Signals (for verification)
- `[ENGAGEMENT_DETECTED]` — user started reading
- `[SHADOW_PROCESS_SPAWNED]` — background process initiated
- `[SECTION_PROCESSED]` — for each section: "Ch1.S1 processed, 2 shadow nodes generated"
- `[SHADOW_GRAPH_COMPLETE]` — full shadow graph ready, node_count: X, edge_count: Y
- `[SHADOW_GRAPH_STORED]` — persisted for delta comparisons

---

### Scene 3: Aligned Highlight with Note — Entropy & DNA

**Context:** User is reading Chapter 1 and encounters the passage about entropy and DNA. They highlight it AND add a note explaining their thinking. This concept exists in the shadow graph, making it an "aligned" engagement.

---

#### Step 1: User Action
User reads the following passage in Chapter 1:

> "Such is the consequence of the second law of thermodynamics. That unbreakable law of physics which declares that entropy--the amount of disorder in a system--always and unavoidably increases; the universe cannot help but tend toward decay. After countless random nucleotide chains were constructed and destroyed, a lucky sequence was stumbled upon, one that marked, at least on Earth, the first true rebellion against the seemingly inexorable onslaught of entropy."

User **highlights** the text: "the first true rebellion against the seemingly inexorable onslaught of entropy"

User **adds a note**:
> "This is fascinating — DNA as a rebellion against entropy. It's like how we use error-correction codes in computing to fight data degradation. Life invented information preservation 4 billion years before we did."

#### Step 2: Pyri Captures the Engagement
Pyri records:
- **Highlight text:** "the first true rebellion against the seemingly inexorable onslaught of entropy"
- **User note:** "DNA as a rebellion against entropy... error-correction codes in computing... Life invented information preservation"
- **Location:** Chapter 1, Section 1, page ~2
- **Timestamp:** [current time]

#### Step 3: Pyri Compares to Shadow Graph
Pyri checks shadow graph and finds a match:
- **Shadow node:** "Entropy as the enemy of life"
- **Match type:** Direct alignment — user engaged with expected concept
- **User's note adds signal:** User made a connection to computing (error-correction codes) — this confirms the shadow graph's prediction that CS parallels would resonate

#### Step 4: Bayesian Update — Lattice Node Created
Since user's Lattice was empty, Pyri **creates a new Lattice node**:

```json
{
  "id": "lattice-001",
  "name": "Life as Entropy Rebellion",
  "description": "Living systems represent a local reversal of entropy through information preservation (DNA). This is analogous to error-correction in computing.",
  "source": {
    "book": "A Brief History of Intelligence",
    "chapter": 1,
    "highlight": "the first true rebellion against the seemingly inexorable onslaught of entropy"
  },
  "user_note": "DNA as a rebellion against entropy. It's like how we use error-correction codes in computing to fight data degradation. Life invented information preservation 4 billion years before we did.",
  "created": "[timestamp]",
  "properties": {
    "sensitivity": 0.3,
    "bandwidth": 0.2,
    "automaticity": 0.1,
    "precision": 0.4,
    "latency": 0.2
  }
}
```

**Property Reasoning:**

| Property | Value | Reasoning |
|----------|-------|-----------|
| **Sensitivity** | 0.3 | User noticed this concept and found it striking enough to highlight and annotate. But this is first exposure — they can't yet detect subtle instances of this pattern elsewhere. |
| **Bandwidth** | 0.2 | User made one connection (to error-correction codes). Limited breadth so far — haven't connected to other domains yet. |
| **Automaticity** | 0.1 | Very low — this is a brand new concept. User would need to consciously recall it; won't apply automatically. |
| **Precision** | 0.4 | Relatively higher because user's note shows accurate understanding — they correctly grasped the core idea (information preservation against decay). The CS analogy is apt. |
| **Latency** | 0.2 | Low — if asked about this tomorrow, user would need time to recall and articulate. Not yet quick-access knowledge. |

#### Step 5: Shadow Graph Updated
The shadow node "Entropy as the enemy of life" is marked as **confirmed**:
- Status changes from "expected" to "engaged"
- Linked to the new Lattice node (lattice-001)
- Delta tracking: shadow prediction was correct

#### Step 6: What the User Sees

**Notes Tab:**
- New entry appears: "Chapter 1 • [timestamp]"
- Shows the highlighted text with yellow background
- Shows user's note beneath it

**Knowledge Graph (if opened):**
- New node "Life as Entropy Rebellion" appears in the user's Lattice
- Node might glow or animate to indicate it's new
- The corresponding shadow node shows as "confirmed"

**Chat:**
- Pyri remains silent — user is in flow, no interruption needed
- (Alternative: subtle acknowledgment like "✓ Noted" appears briefly)

---

#### What We're Testing

| Component | Expected Behavior |
|-----------|-------------------|
| Highlight capture | Pyri records the exact highlighted text |
| Note capture | Pyri records the user's annotation |
| Shadow graph matching | Pyri finds the corresponding shadow node |
| Lattice node creation | New node created with correct structure |
| Property initialization | Five properties set with reasonable initial values |
| Property reasoning | Values reflect first-exposure state (low automaticity, etc.) |
| Notes UI | Highlight + note appear in Notes tab |
| Knowledge Graph UI | New Lattice node visible; shadow node marked confirmed |
| Non-interruption | User's reading flow preserved |

---

#### Server Log Signals (for verification)
- `[HIGHLIGHT_CAPTURED]` — text: "the first true rebellion...", location: Ch1.S1
- `[NOTE_CAPTURED]` — user note recorded
- `[SHADOW_MATCH_FOUND]` — matched to shadow node "Entropy as the enemy of life"
- `[LATTICE_NODE_CREATED]` — lattice-001 "Life as Entropy Rebellion"
- `[PROPERTIES_INITIALIZED]` — sensitivity: 0.3, bandwidth: 0.2, automaticity: 0.1, precision: 0.4, latency: 0.2
- `[SHADOW_NODE_CONFIRMED]` — shadow node status updated
- `[UI_UPDATED]` — Notes tab, Knowledge Graph refreshed

---

### Scene 3b: Study Plan Generation

**Context:** User has just finished Chapter 1 and pauses before continuing. They ask Pyri to help them plan how to approach the rest of the book. This tests Pyri's ability to generate a **personalized study plan** using multiple inputs.

**What we're testing:**
1. Can Pyri combine user's Lattice (what they've learned) + Sketch (their goals/background) + book structure to recommend chapter priorities?
2. Does Pyri use web search to understand chapter content beyond the table of contents?
3. Is the output actionable — clear tiers (deep read, skim, defer) with rationales tied to user's interests?

**Grounded in:** Your Mental Models reading sessions where you asked for a study plan and received a tiered recommendation (DEEP READ / FOCUSED SKIM / DEFER) with Pyri-specific rationales.

---

#### Current State: After Chapter 1

**User's Lattice (5 nodes from Ch1):**
| Node | Name |
|------|------|
| lattice-001 | Life as Entropy Rebellion |
| lattice-002 | DNA as Information Storage |
| lattice-003 | Intelligence Without Neurons |
| lattice-004 | Evolution as Blind Optimization |
| lattice-005 | Thermodynamics Constrains Life |

**User's Sketch:**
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

**Book Structure (from navigation map):**
- Chapter 1: The World Before Brains (Breakthrough 1: Steering) ✓ COMPLETED
- Chapter 2: The Birth of Good and Bad (Breakthrough 2: Reinforcement Learning)
- Chapter 3: Making Predictions (Breakthrough 3: Simulating)
- Chapter 4: Minds That Read Minds (Breakthrough 4: Mentalizing)
- Chapter 5: The Human Brain (Breakthrough 5: Language)
- Chapters 6-10: [Various applications and implications]

---

#### Step 1: User Action

User finishes Chapter 1 and types in chat:

> "I just finished Chapter 1. Before I dive into the rest of the book, can you help me plan my reading? Which chapters should I focus on deeply vs. skim vs. maybe skip for now? I want to prioritize based on what's most relevant to understanding intelligence from a computational perspective."

#### Step 2: Pyri Gathers Inputs

**2a. Reads User's Lattice:**
```json
{
  "source": "lattice",
  "insights": [
    "User has strong grasp of entropy/life relationship",
    "User naturally makes CS parallels (error-correction codes, information storage)",
    "User generated own insight about evolution as optimization (surprise node)",
    "Pattern: User thinks computationally about biological concepts"
  ]
}
```

**2b. Reads User's Sketch:**
```json
{
  "source": "sketch",
  "insights": [
    "Primary goal: AI connections",
    "CS expert, biology basic, neuroscience minimal",
    "Learning style: connection-making",
    "Implication: Will benefit most from chapters with clear computational analogues"
  ]
}
```

**2c. Reads Book Table of Contents:**
```json
{
  "source": "book_toc",
  "chapters": [
    {"ch": 1, "title": "The World Before Brains", "status": "completed"},
    {"ch": 2, "title": "The Birth of Good and Bad", "topic": "Reinforcement learning origins"},
    {"ch": 3, "title": "Making Predictions", "topic": "Predictive processing, internal models"},
    {"ch": 4, "title": "Minds That Read Minds", "topic": "Theory of mind, social cognition"},
    {"ch": 5, "title": "The Human Brain", "topic": "Language, symbolic reasoning"},
    {"ch": 6, "title": "The Rise of AI", "topic": "Artificial intelligence parallels"},
    {"ch": 7, "title": "Machine Learning", "topic": "ML algorithms and biology"},
    {"ch": 8, "title": "The Future of Intelligence", "topic": "Speculation, AGI"},
    {"ch": 9, "title": "Consciousness", "topic": "Hard problem, philosophical"},
    {"ch": 10, "title": "Ethics of AI", "topic": "Moral implications"}
  ]
}
```

**2d. Performs Web Search:**

**Query:** "A Brief History of Intelligence Max Bennett chapter summary AI machine learning"

**Retrieved information:**
- Chapter 2-3 directly parallel RL and predictive coding in AI
- Chapter 6-7 explicitly address AI/ML connections
- Chapter 4 (Theory of Mind) relevant to AI alignment and multi-agent systems
- Chapter 9 (Consciousness) more philosophical, less directly applicable to AI engineering
- Chapter 10 (Ethics) important but not about mechanisms

#### Step 3: Pyri Generates Personalized Study Plan

**Pyri's response:**

> "Based on what you've learned in Chapter 1 and your goals, here's a personalized reading plan:
>
> ---
>
> ## DEEP READ (core chapters for your goals)
>
> | Chapter | Title | Why Deep Read |
> |---------|-------|---------------|
> | **2** | The Birth of Good and Bad | Directly maps to **reinforcement learning**. You already made the Bentham → reward signal connection in Ch1. This chapter will deepen that parallel. |
> | **3** | Making Predictions | **Predictive processing** — how organisms build internal models. This is the biological basis for what we call 'world models' in AI. Given your lattice node about 'Intelligence Without Neurons,' you'll find this fascinating. |
> | **6** | The Rise of AI | Bennett explicitly draws the parallels you're looking for. This is where your biological learning pays off — you'll see how evolution 'discovered' the same algorithms AI researchers invented. |
> | **7** | Machine Learning | Deep dive into how ML algorithms mirror evolutionary solutions. Your 'Evolution as Blind Optimization' insight (lattice-004) will get a lot of validation here. |
>
> ---
>
> ## FOCUSED SKIM (valuable but secondary)
>
> | Chapter | Title | Why Skim |
> |---------|-------|----------|
> | **4** | Minds That Read Minds | Theory of Mind is relevant to multi-agent AI and alignment, but less directly computational. Worth understanding the biological basis; don't need to memorize details. |
> | **5** | The Human Brain | Language and symbolic reasoning matter for LLMs, but this chapter is more neuroscience-heavy. Skim for the high-level story of how language emerged. |
>
> ---
>
> ## DEFER (read later if interested)
>
> | Chapter | Title | Why Defer |
> |---------|-------|-----------|
> | **9** | Consciousness | Philosophically interesting, but the 'hard problem' won't help you build better AI systems right now. Return to this after you've absorbed the mechanistic chapters. |
> | **10** | Ethics of AI | Important topic, but orthogonal to understanding intelligence mechanisms. You can read this anytime — it doesn't depend on the other chapters. |
>
> ---
>
> ## Recommended Sequence
>
> **Ch2 → Ch3 → Ch6 → Ch7** (the computational core)
>
> Then optionally: **Ch4 → Ch5** (the social/language layer)
>
> Defer: **Ch9, Ch10** (philosophy and ethics)
>
> ---
>
> This sequence follows the book's dependency chain (each breakthrough builds on the previous) while front-loading the chapters most relevant to your AI interest.
>
> Want me to update your objectives to reflect this plan?"

#### Step 4: User Responds

User responds:

> "This is great. Yes, update the objectives. And actually, I'm especially interested in Chapter 3 — predictive processing sounds like it connects to my work on forecasting models. Can you tell me more about what to expect there?"

#### Step 5: Pyri Updates Objectives and Provides Preview

**5a. Objectives Updated:**
```json
{
  "objectives_before": [
    "Understand what 'intelligence' meant before brains existed",
    "Trace the 5 evolutionary breakthroughs that led to human intelligence",
    "Identify parallels between biological intelligence and artificial intelligence"
  ],
  "objectives_after": [
    "Understand what 'intelligence' meant before brains existed",
    "Trace the 5 evolutionary breakthroughs that led to human intelligence",
    "Identify parallels between biological intelligence and artificial intelligence",
    "**NEW:** Deep dive on predictive processing (Ch3) and its connection to forecasting models",
    "**NEW:** Map biological reward systems (Ch2) to reinforcement learning architectures"
  ]
}
```

**5b. Chapter 3 Preview:**

> "Chapter 3 is about **predictive processing** — the idea that brains are fundamentally prediction machines. Here's what you'll encounter:
>
> - **Core concept:** Organisms don't just react to stimuli; they predict what's coming and only notice when predictions fail (prediction error)
> - **Evolutionary origin:** This emerged in early vertebrates — the ability to simulate 'what happens if I do X?'
> - **AI parallel:** This maps directly to **world models** in model-based RL and **predictive coding** in neuroscience-inspired AI
>
> Given your work on forecasting models, you'll probably find the 'prediction error minimization' framework interesting — it's the same principle applied to biological cognition.
>
> Ready to start Chapter 2, or do you want to jump to Chapter 3?"

#### Step 6: Post-Conversation Update Routine

**6a. Lattice Evaluation:**
```json
{
  "element": "Lattice",
  "evaluation": "NO_UPDATE_NEEDED",
  "reasoning": "User received information about book structure and made a plan. No new conceptual insight was articulated or internalized. Study planning ≠ learning.",
  "action": "NONE"
}
```

**6b. Shadow Graph Evaluation:**
```json
{
  "element": "Shadow Graph",
  "evaluation": "NO_UPDATE_NEEDED",
  "reasoning": "Shadow graph tracks conceptual engagement within chapters. Study planning is meta-level, not content engagement. No nodes to confirm or add.",
  "action": "NONE"
}
```

**6c. Sketch Evaluation:**
```json
{
  "element": "Sketch",
  "evaluation": "UPDATE_REQUIRED",
  "reasoning": "User revealed specific professional interest: 'my work on forecasting models'. This is new information about their background that should inform future personalization.",
  "action": "UPDATE",
  "changes": {
    "professional_work": "forecasting models",
    "specific_interests": ["predictive processing", "world models"]
  }
}
```

**6d. Objectives Evaluation:**
```json
{
  "element": "Objectives",
  "evaluation": "UPDATE_REQUIRED",
  "reasoning": "User explicitly approved objective updates. Two new objectives added based on study plan discussion.",
  "action": "CREATE_OBJECTIVES",
  "new_objectives": [
    "Deep dive on predictive processing (Ch3) and its connection to forecasting models",
    "Map biological reward systems (Ch2) to reinforcement learning architectures"
  ]
}
```

---

#### What We're Testing

| Component | Expected Behavior |
|-----------|-------------------|
| Multi-input synthesis | Pyri combines Lattice + Sketch + TOC + web search |
| Web search for chapter content | Goes beyond TOC to understand chapter substance |
| Tiered recommendations | Clear DEEP READ / SKIM / DEFER structure |
| Personalized rationales | Each recommendation tied to user's specific interests |
| Dependency awareness | Respects book's chapter dependencies |
| Objective update | Can add new objectives based on study plan |
| Sketch update | Captures new professional information |
| Chapter preview | Can preview upcoming content on request |

---

#### Server Log Signals (for verification)

**Input Gathering:**
- `[STUDY_PLAN_REQUESTED]` — user asked for reading plan
- `[LATTICE_READ]` — 5 nodes, patterns: computational_thinking, cs_parallels
- `[SKETCH_READ]` — goals: AI_connections, background: CS_expert
- `[TOC_READ]` — 10 chapters loaded
- `[WEB_SEARCH_START]` — query: chapter summaries + AI relevance
- `[WEB_SEARCH_RESULTS]` — chapter content insights retrieved

**Plan Generation:**
- `[STUDY_PLAN_GENERATED]` — tiers: deep_read=4, skim=2, defer=2
- `[RATIONALES_PERSONALIZED]` — each tied to user lattice/sketch
- `[SEQUENCE_RECOMMENDED]` — Ch2 → Ch3 → Ch6 → Ch7

**User Follow-up:**
- `[USER_INTEREST_SIGNAL]` — "my work on forecasting models"
- `[CHAPTER_PREVIEW_REQUESTED]` — Chapter 3
- `[PREVIEW_GENERATED]` — predictive processing summary

**Post-Conversation Updates:**
```
[LATTICE_EVAL] status=NO_UPDATE_NEEDED reason="Planning, not learning"
[LATTICE_EVAL] action=NONE

[SHADOW_EVAL] status=NO_UPDATE_NEEDED reason="Meta-level, not content engagement"
[SHADOW_EVAL] action=NONE

[SKETCH_EVAL] status=UPDATE_REQUIRED reason="New professional info: forecasting models"
[SKETCH_EVAL] action=UPDATE changes={professional_work: forecasting_models}

[OBJECTIVES_EVAL] status=UPDATE_REQUIRED reason="User approved new objectives"
[OBJECTIVES_EVAL] action=CREATE_OBJECTIVES count=2
```

- `[UPDATE_ROUTINE_COMPLETE]` — Lattice: unchanged, Shadow: unchanged, Sketch: updated, Objectives: updated
- `[UI_UPDATED]` — Objectives tab refreshed

---

### Scene 4: Gap Detection — Scrolling Past Important Concept

**Context:** User has read through most of Chapter 1 and is now entering Chapter 2. Before this scene, the user engaged with several concepts — some aligned with the shadow graph, some user-initiated surprises. Now the user scrolls past an important section without engaging, and Pyri detects the gap.

---

#### State Transition: Lattice Before Scene 4

After reading Chapter 1, the user's Lattice now has 5 nodes:

| Node | Source | Shadow Aligned? | Notes |
|------|--------|-----------------|-------|
| lattice-001: "Life as Entropy Rebellion" | Ch1 highlight + note | ✓ Yes | From Scene 3 |
| lattice-002: "DNA as Information Storage" | Ch1 highlight + note | ✓ Yes | User noted parallel to computer memory |
| lattice-003: "Intelligence Without Neurons" | Ch1 highlight + note | ✓ Yes | Paramecium example struck user |
| lattice-004: "Evolution as Blind Optimization" | Ch1 user note only | ✗ Surprise | User's own insight — wasn't in shadow graph |
| lattice-005: "Thermodynamics Constrains Life" | Ch1 highlight | ✓ Yes | Brief engagement, lower property values |

**Shadow Graph Status (Ch1-2):**
- 4 shadow nodes confirmed (matched user engagement)
- 1 surprise node added (user insight not predicted)
- 3 shadow nodes still "expected" (user hasn't engaged yet)

---

#### Shadow Graph Structure Refinement

The shadow graph tracks **expected actions at specific locations**:

```json
{
  "shadow_nodes": [
    {
      "id": "shadow-006",
      "name": "Bilateral Symmetry as Evolutionary Breakthrough",
      "expected_location": "Chapter 2, Section 1, paragraphs 2-4",
      "expected_action": "create_node",
      "importance": "high",
      "rationale": "Key breakthrough; enables directed movement; foundation for goal-seeking behavior relevant to AI interest"
    },
    {
      "id": "shadow-007",
      "name": "Valence: Good/Bad as Navigation Primitive",
      "expected_location": "Chapter 2, Section 2",
      "expected_action": "create_node",
      "importance": "high",
      "rationale": "Connects to reinforcement learning; user's AI background makes this highly relevant"
    }
  ]
}
```

---

#### Step 1: User Action
User finishes Chapter 1 and scrolls into Chapter 2: "The Birth of Good and Bad."

User reads the Bentham epigraph ("Nature has placed mankind under the governance of two sovereign masters, pain and pleasure") but continues scrolling.

User scrolls through the section on **bilateral symmetry**:

> "Evolutionary biologists call animals with this body plan *bilaterians* because of their bilateral symmetry. This is in contrast to our most distant animal cousins--coral polyps, anemones, and jellyfish--which have body plans with *radial* symmetry..."

User **does not** highlight, does not add a note, does not slow down. Normal scroll speed through this section (~5 seconds of visibility).

#### Step 2: Pyri Tracks Reading Position
Pyri monitors:
- Scroll position: User has passed Chapter 2, Section 1, paragraphs 2-4
- Dwell time: ~5 seconds (below engagement threshold of 15+ seconds)
- Interactions: None (no highlight, no note, no click)

#### Step 3: Pyri Detects Lack of Engagement
Pyri checks shadow graph for this location:
- **Shadow node:** "Bilateral Symmetry as Evolutionary Breakthrough" (shadow-006)
- **Expected action:** create_node
- **Importance:** high
- **User engagement:** None detected

**Gap identified:**
```json
{
  "gap_id": "gap-001",
  "shadow_node": "shadow-006",
  "concept": "Bilateral Symmetry as Evolutionary Breakthrough",
  "location": "Chapter 2, Section 1",
  "expected_action": "create_node",
  "actual_action": "none",
  "importance": "high",
  "timestamp": "[current time]"
}
```

#### Step 4: Gap Stored (No Interruption)
Pyri records the gap but does **NOT** interrupt the user:
- Gap added to `pending_gaps` list
- User continues reading normally
- Pyri respects the "pull, not push" principle

#### Step 5: What the User Sees

**Reading Pane:**
- No interruption — user continues scrolling normally

**Gap Indicator (new UI element):**
- A small dot appears in the corner of the reading interface (or near the chat icon)
- **Before this scene:** Dot was blue/solid (no gaps)
- **After gap detected:** Dot transitions to amber with gentle "breathing" animation (pulse in/out)
- This signals: "There's something to discuss when you're ready" without demanding attention

**Knowledge Graph (if opened):**
- Shadow node "Bilateral Symmetry as Evolutionary Breakthrough" remains in "expected" state (not confirmed)
- Visually distinct from confirmed nodes (perhaps grayed out or dashed border)

**Chat:**
- Silent — no message pushed to user

---

#### What We're Testing

| Component | Expected Behavior |
|-----------|-------------------|
| Scroll tracking | Pyri correctly tracks user's position in book |
| Dwell time measurement | Pyri measures time spent on each section |
| Engagement detection | Pyri correctly identifies absence of highlight/note |
| Shadow graph location matching | Pyri maps scroll position to shadow node locations |
| Gap identification | Pyri flags mismatch: shadow expected engagement, user didn't engage |
| Gap storage | Gap recorded with full context (node, location, importance) |
| Non-interruption | User's reading flow NOT disrupted |
| Gap indicator UI | Dot changes from blue/solid to amber/breathing |
| Knowledge Graph | Shadow node remains "expected" (not confirmed) |

---

#### Server Log Signals (for verification)
- `[SCROLL_POSITION]` — user at Chapter 2, Section 1
- `[DWELL_TIME]` — 5 seconds (below threshold)
- `[NO_ENGAGEMENT_DETECTED]` — location: Ch2.S1.p2-4
- `[SHADOW_NODE_CHECK]` — checking shadow-006 "Bilateral Symmetry"
- `[GAP_IDENTIFIED]` — gap-001 created, importance: high
- `[GAP_STORED]` — added to pending_gaps (count: 1)
- `[UI_INDICATOR_UPDATED]` — gap indicator: blue → amber/breathing
- `[NO_USER_INTERRUPTION]` — push suppressed per design

---

### Scene 5: Gap Surfaced via Pull

**Context:** User notices the amber breathing dot and asks Pyri what they might have missed. This is the "pull" moment — user initiates, Pyri responds. The tone of Pyri's response is critical: it must feel like a helpful mentor offering a gift, not a teacher assigning homework.

**Design Principles Being Tested (from Implication #4: Challenge Aesthetics):**
- Reactive, not proactive — user asked, Pyri responds
- Pull, not push — user initiated the request
- Tone: curious, not directive
- Never feels like homework or criticism
- Connected to user's interests (why this matters to THEM)
- Offers choice (engage or skip, no pressure)

---

#### Step 1: User Action
User notices the amber breathing dot in the corner of the interface. They click on it (or type in chat):

> "What did I miss?"

#### Step 2: Pyri Retrieves Pending Gaps
Pyri checks `pending_gaps`:
```json
{
  "gaps": [
    {
      "gap_id": "gap-001",
      "concept": "Bilateral Symmetry as Evolutionary Breakthrough",
      "location": "Chapter 2, Section 1",
      "importance": "high",
      "user_relevance": "Connects to goal-directed behavior; parallels to AI agents"
    }
  ]
}
```

#### Step 3: Pyri Constructs Response
Pyri generates a response that:
1. Acknowledges the user's question
2. Surfaces the gap WITHOUT judgment
3. Connects to user's stated interests (AI, from sketch)
4. Offers choice — engage or continue

**Pyri's Message:**

> "You moved pretty quickly through the section on bilateral symmetry — which is fair, it's a lot of biology terminology.
>
> But here's why it might be worth a second look: bilateral symmetry is what gave organisms a *front* — a direction to move toward. Before this, life was radially symmetric (like jellyfish), responding to the environment but not *pursuing* anything.
>
> For your interest in AI, this is interesting: bilateralism is arguably when goal-directed behavior first became possible. An agent that has a front can move *toward* something. Sound familiar?
>
> Want me to pull up that section, or are you good to keep moving?"

**Tone Analysis:**

| Element | How It Achieves Good Tone |
|---------|---------------------------|
| "which is fair, it's a lot of biology terminology" | Non-judgmental; normalizes skipping |
| "might be worth a second look" | Suggestion, not directive |
| "Here's why" | Offers reasoning, not commands |
| "For your interest in AI" | Connects to user's stated goals |
| "Sound familiar?" | Curious, inviting connection |
| "Want me to... or are you good to keep moving?" | Explicit choice; no pressure |

#### Step 4: What the User Sees

**Chat Window:**
- Pyri's message appears with the friendly, curious tone
- Two options presented (implicitly or as buttons):
  - "Pull up that section" → navigates to bilateral symmetry passage
  - "Keep moving" → dismisses the gap, dot returns to blue

**Gap Indicator:**
- Remains amber while gap is being discussed
- Returns to blue/solid if user dismisses OR engages

**Reading Pane:**
- No change unless user asks to revisit the section

#### Step 5: User Can Respond

**Option A: User engages**
> "Yeah, pull it up — that does sound relevant."

Pyri navigates to the section, and this becomes a new engagement opportunity (potential highlight + note, leading to Lattice update).

**Option B: User declines**
> "I'm good, let's keep going."

Pyri responds:
> "No problem. It'll be here if you want to revisit later."

Gap is marked as "user-declined" (not deleted — might resurface if relevant later).

---

#### What We're Testing

| Component | Expected Behavior |
|-----------|-------------------|
| Gap retrieval | Pyri correctly fetches pending gaps when asked |
| Response tone | Message feels helpful, not judgmental |
| User relevance | Gap connected to user's sketch/goals (AI interest) |
| Choice offered | User can engage or decline without pressure |
| No homework feeling | Message framed as opportunity, not assignment |
| Curious, not directive | Language uses "might", "interesting", questions |
| UI: Chat | Message renders with appropriate formatting |
| UI: Gap indicator | Dot behavior responds to user's choice |
| Navigation option | User can jump to missed section if desired |

---

#### Anti-Patterns to Avoid (What Pyri Should NOT Say)

| Bad Response | Why It's Wrong |
|--------------|----------------|
| "You missed an important section on bilateral symmetry." | Judgmental; implies failure |
| "You should go back and read about bilateral symmetry." | Directive; feels like homework |
| "Make sure you understand bilateral symmetry before continuing." | Blocking; removes user agency |
| "Here are 3 things you should think about regarding bilateral symmetry..." | Proactive homework assignment |
| "The bilateral symmetry section is important for understanding the rest of the book." | Pressure tactic |

---

#### Server Log Signals (for verification)
- `[USER_QUERY]` — "What did I miss?"
- `[GAPS_RETRIEVED]` — pending_gaps count: 1
- `[RESPONSE_GENERATED]` — tone: curious, user_relevance: AI connection
- `[CHOICE_OFFERED]` — engage or continue options presented
- `[USER_RESPONSE]` — engaged OR declined
- `[GAP_STATUS_UPDATED]` — gap-001 status: engaged | user-declined
- `[UI_INDICATOR_UPDATED]` — amber → blue (if resolved)

---

### Scene 6: Surprise Highlight — User Brings External Knowledge

**Context:** User is reading Chapter 2 and highlights a passage, adding a note that connects to external knowledge (a podcast about reinforcement learning). This connection was NOT predicted by the shadow graph — it's a "surprise" that reveals a more specific interest than Pyri anticipated.

---

#### Step 1: User Action

User reads Chapter 2, Section 2, which opens with the Bentham epigraph:

> "Nature has placed mankind under the governance of two sovereign masters, pain and pleasure."
> --JEREMY BENTHAM, AN INTRODUCTION TO THE PRINCIPLES OF MORALS AND LEGISLATION

User **highlights**: "two sovereign masters, pain and pleasure"

User **adds note**:
> "This reminds me of the Lex Fridman podcast with Pieter Abbeel about reinforcement learning. He said reward signals are the 'pain and pleasure' of AI agents — the only way they know what's good or bad. Bentham in 1789 basically described the reward function!"

#### Step 2: Pyri Captures the Engagement

```json
{
  "highlight": "two sovereign masters, pain and pleasure",
  "location": "Chapter 2, Section 2, epigraph",
  "user_note": "This reminds me of the Lex Fridman podcast with Pieter Abbeel about reinforcement learning. He said reward signals are the 'pain and pleasure' of AI agents — the only way they know what's good or bad. Bentham in 1789 basically described the reward function!",
  "timestamp": "[current time]",
  "external_references": ["Lex Fridman podcast", "Pieter Abbeel", "reinforcement learning"]
}
```

#### Step 3: Pyri Compares to Shadow Graph

**Shadow graph node for this location:**
```json
{
  "id": "shadow-007",
  "name": "Valence: Good/Bad as Navigation Primitive",
  "expected_location": "Chapter 2, Section 2",
  "expected_framing": "Biological — early organisms moving toward beneficial stimuli, away from harmful ones",
  "expected_connection": "General AI interest — goal-directed behavior"
}
```

**Comparison result:**

| Aspect | Shadow Predicted | User Engaged With |
|--------|------------------|-------------------|
| Location | Ch2.S2 ✓ | Ch2.S2 ✓ |
| Core concept | Pain/pleasure as navigation | Pain/pleasure as navigation ✓ |
| Framing | Biological evolution | **Reinforcement learning** ✗ |
| Connection | General "AI interest" | **Specific: reward functions, RL** ✗ |
| External reference | None predicted | **Podcast, specific researcher** ✗ |

**Verdict:** Partial match on location and concept, but **surprise on framing and connection depth**. User has a more specific interest than the sketch indicated.

#### Step 4: Pyri Updates User's Lattice

New Lattice node created:

```json
{
  "id": "lattice-006",
  "name": "Reward Signals as Evolutionary Pain/Pleasure",
  "description": "The biological pain/pleasure system that evolved for navigation is structurally equivalent to reward signals in reinforcement learning. Bentham (1789) described what AI researchers now call the reward function.",
  "source": {
    "book": "A Brief History of Intelligence",
    "chapter": 2,
    "highlight": "two sovereign masters, pain and pleasure"
  },
  "user_note": "This reminds me of the Lex Fridman podcast with Pieter Abbeel about reinforcement learning...",
  "external_connections": ["Lex Fridman podcast", "Pieter Abbeel", "reinforcement learning"],
  "created": "[timestamp]",
  "properties": {
    "sensitivity": 0.5,
    "bandwidth": 0.4,
    "automaticity": 0.2,
    "precision": 0.5,
    "latency": 0.3
  }
}
```

**Property Reasoning:**

| Property | Value | Reasoning |
|----------|-------|-----------|
| **Sensitivity** | 0.5 | Higher than Scene 3 — user made a non-obvious cross-domain connection |
| **Bandwidth** | 0.4 | Connected to multiple domains: biology, philosophy (Bentham), AI/RL, specific podcast |
| **Automaticity** | 0.2 | Still low — new insight, but user clearly already thinks in RL terms |
| **Precision** | 0.5 | The analogy is apt — reward functions ARE the AI equivalent of pain/pleasure |
| **Latency** | 0.3 | Slightly higher — user made this connection quickly, suggesting prior RL familiarity |

#### Step 5: Pyri Updates Objectives

**Original objectives (from Scene 1):**
1. "Understand what 'intelligence' meant before brains existed"
2. "Trace the 5 evolutionary breakthroughs that led to human intelligence"
3. "Identify parallels between biological intelligence and artificial intelligence"

**User's surprise reveals:** Objective #3 was too vague. User is specifically interested in **reinforcement learning** parallels, not just general AI.

**Updated objectives:**
1. "Understand what 'intelligence' meant before brains existed" *(unchanged)*
2. "Trace the 5 evolutionary breakthroughs that led to human intelligence" *(unchanged)*
3. ~~"Identify parallels between biological intelligence and artificial intelligence"~~
   → **"Identify parallels between biological mechanisms and reinforcement learning — especially reward signals, value functions, and learning algorithms"**

**New objective added:**
4. **"Track the evolution of reward/punishment systems as precursors to modern RL architectures"**

#### Step 6: Pyri Triggers Light Rescan of Upcoming Chapters

Since objectives have changed, the shadow graph for **upcoming chapters (Ch3+)** needs updating.

**Rescan parameters:**
```json
{
  "trigger": "objective_update",
  "scope": "chapters_3_through_end",
  "new_lens": "reinforcement_learning_parallels",
  "specific_watch_for": [
    "reward signals",
    "punishment/aversion mechanisms",
    "value prediction",
    "temporal difference learning",
    "dopamine and reward prediction error"
  ],
  "user_sketch_update": {
    "interests.ai": "reinforcement learning (specific)",
    "external_knowledge": ["Pieter Abbeel", "RL reward functions"]
  }
}
```

**Rescan runs in background** — generates updated shadow nodes for Ch3+ that specifically look for RL-relevant concepts the user might connect to.

#### Step 7: What the User Sees

**Notes Tab:**
- New entry: "Chapter 2 • [timestamp]"
- Highlighted text with user's note about RL and Bentham

**Objectives Tab:**
- Objective #3 has been refined (shows updated text)
- New Objective #4 appears
- (Optional: subtle indicator that objectives were updated based on user's engagement)

**Knowledge Graph (if opened):**
- New node "Reward Signals as Evolutionary Pain/Pleasure" appears
- Node shows connections to user's external references

**Chat:**
- Silent — no interruption needed. The system adapts quietly.

---

#### What We're Testing

| Component | Expected Behavior |
|-----------|-------------------|
| Highlight + note capture | Both recorded correctly |
| Shadow graph comparison | Detects partial match but surprise on framing |
| Surprise detection | Identifies that user's angle wasn't predicted |
| Lattice node creation | Creates node even for unpredicted insight |
| Property values | Reflect user's demonstrated cross-domain thinking |
| Objective update | Refines vague objective to specific interest |
| New objective creation | Adds objective based on revealed interest |
| Light rescan trigger | Spawns background process for Ch3+ |
| Rescan parameters | Include RL-specific concepts to watch for |
| UI: Notes | Highlight + note appear |
| UI: Objectives | Updated/new objectives visible |
| Non-interruption | System adapts without pushing message to user |

---

#### Server Log Signals (for verification)
- `[HIGHLIGHT_CAPTURED]` — text: "two sovereign masters, pain and pleasure"
- `[NOTE_CAPTURED]` — contains external references: RL, Pieter Abbeel
- `[SHADOW_COMPARISON]` — partial match, surprise on framing
- `[SURPRISE_DETECTED]` — user interest more specific than predicted
- `[LATTICE_NODE_CREATED]` — lattice-006 "Reward Signals as Evolutionary Pain/Pleasure"
- `[EXTERNAL_REFS_EXTRACTED]` — ["Lex Fridman podcast", "Pieter Abbeel", "reinforcement learning"]
- `[OBJECTIVE_UPDATED]` — objective-3 refined
- `[OBJECTIVE_CREATED]` — objective-4 added
- `[RESCAN_TRIGGERED]` — scope: Ch3+, lens: RL_parallels
- `[RESCAN_RUNNING]` — background process spawned
- `[UI_UPDATED]` — Notes tab, Objectives tab refreshed

---

### Scene 7a: Chat — Clarification Question

**Context:** User is reading Chapter 2 and encounters something confusing. They ask Pyri a clarification question in chat. This tests Pyri's ability to answer using vector search of the book, while **always referencing the user's Lattice first** to personalize the answer.

**Design Principle:** Every answer must be anchored to what the user already knows. Lattice reference is mandatory, not optional — it comes BEFORE constructing the answer.

---

#### Current State: User's Lattice (6 nodes)

| Node | Name | Relevant to This Scene? |
|------|------|-------------------------|
| lattice-001 | Life as Entropy Rebellion | Yes — foundation concept |
| lattice-002 | DNA as Information Storage | Partially |
| lattice-003 | Intelligence Without Neurons | Yes — relates to early life |
| lattice-004 | Evolution as Blind Optimization | Yes — selection pressure |
| lattice-005 | Thermodynamics Constrains Life | Partially |
| lattice-006 | Reward Signals as Evolutionary Pain/Pleasure | Yes — from Scene 6 |

---

#### Step 1: User Action

User is reading Chapter 2 about bilaterians and types in chat:

> "I'm confused — the book talks about bilateral symmetry enabling 'directed movement.' But didn't single-celled organisms already move toward food? What's actually new here?"

#### Step 2: Pyri Parses the Question

**Question type:** Clarification — user is confused about a conceptual distinction

**Key concepts to address:**
- Bilateral symmetry
- Directed movement
- Difference from single-celled movement (which user correctly notes existed earlier)

#### Step 3: Pyri Checks User's Lattice FIRST (Mandatory)

Before searching the book, Pyri examines the user's Lattice for relevant anchors:

**Lattice scan results:**
```json
{
  "relevant_nodes": [
    {
      "id": "lattice-003",
      "name": "Intelligence Without Neurons",
      "relevance": "User already knows single-celled organisms exhibit intelligent behavior",
      "can_anchor_to": "Yes — this is what user is referencing"
    },
    {
      "id": "lattice-006",
      "name": "Reward Signals as Evolutionary Pain/Pleasure",
      "relevance": "User understands valence/reward; bilateral symmetry enables PURSUING rewards",
      "can_anchor_to": "Yes — can explain the upgrade"
    },
    {
      "id": "lattice-004",
      "name": "Evolution as Blind Optimization",
      "relevance": "Selection pressure explains WHY bilateral symmetry emerged",
      "can_anchor_to": "Yes — for the 'why' part"
    }
  ],
  "anchoring_strategy": "Connect bilateral symmetry to existing understanding of single-cell intelligence (lattice-003) and reward signals (lattice-006). Explain what's NEW, not from scratch."
}
```

#### Step 4: Pyri Performs Vector Search of Book

**Query:** "bilateral symmetry directed movement difference from single-celled movement chemotaxis"

**Retrieved passages:**

1. Chapter 2, p. 47: "Evolutionary biologists call animals with this body plan *bilaterians* because of their bilateral symmetry... they all have a front that contains a mouth, a brain, and the main sensory organs..."

2. Chapter 2, p. 48: "This is in contrast to our most distant animal cousins--coral polyps, anemones, and jellyfish--which have body plans with *radial* symmetry; that is, with similar parts arranged around a central axis, without any front or back."

3. Chapter 1, p. 23 (cross-reference): "The bacterium doesn't 'know' where the food is... it simply tumbles randomly, then continues straight if things are getting better."

#### Step 5: Pyri Constructs Personalized Answer

**Pyri's response:**

> "Good question — and you're right that single-celled organisms already moved toward food. You noted this yourself when we talked about intelligence without neurons (your insight about Paramecium).
>
> Here's the key difference:
>
> **Single-celled movement (chemotaxis):** The bacterium tumbles randomly and keeps going if things improve. It's reactive — responding to gradients moment by moment. There's no 'front' because it doesn't need one; it's not heading *toward* anything specific.
>
> **Bilateral movement:** Having a front — with eyes, mouth, brain all pointing one direction — means the organism can *orient toward a target* and pursue it. It's not just 'things are getting better,' it's 'I see food over there, I'm going to get it.'
>
> Think of it in terms of your reward signal insight: single-celled organisms feel the gradient of reward. Bilateral organisms can *predict* where the reward is and move toward it intentionally.
>
> The upgrade isn't movement itself — it's **goal-directed** movement. A front gives you a direction to aim."

**Answer characteristics:**
- Anchored to lattice-003 (intelligence without neurons)
- Anchored to lattice-006 (reward signals)
- Uses book passages but synthesized, not quoted verbatim
- Explains the delta (what's NEW), not from scratch
- Appropriate for user's level (basic biology)

#### Step 6: User Indicates Satisfaction

User responds:

> "Oh, that makes sense. So bilateral symmetry is what lets you have a goal, not just a response. Got it."

#### Step 7: Post-Conversation Update Routine

Pyri evaluates all four dynamic elements:

**7a. Lattice Evaluation:**
```json
{
  "element": "Lattice",
  "evaluation": "UPDATE_REQUIRED",
  "reasoning": "User demonstrated understanding of a new concept (bilateral symmetry as goal-enabler). This is distinct from existing nodes and represents integrated knowledge.",
  "action": "CREATE_NODE",
  "new_node": {
    "id": "lattice-007",
    "name": "Bilateral Symmetry Enables Goal-Directed Behavior",
    "description": "Having a front (bilateral symmetry) transforms movement from reactive gradient-following to intentional goal pursuit. This is the structural prerequisite for aiming at targets.",
    "source": "Clarification dialogue, Chapter 2",
    "user_articulation": "bilateral symmetry is what lets you have a goal, not just a response",
    "properties": {
      "sensitivity": 0.4,
      "bandwidth": 0.3,
      "automaticity": 0.2,
      "precision": 0.5,
      "latency": 0.3
    },
    "connected_to": ["lattice-003", "lattice-006"]
  }
}
```

**7b. Shadow Graph Evaluation:**
```json
{
  "element": "Shadow Graph",
  "evaluation": "UPDATE_REQUIRED",
  "reasoning": "Shadow node 'Bilateral Symmetry as Evolutionary Breakthrough' (shadow-006) was previously flagged as a gap. User has now engaged via clarification dialogue. Node should be marked confirmed.",
  "action": "CONFIRM_NODE",
  "shadow_node_id": "shadow-006",
  "previous_status": "gap (user scrolled past)",
  "new_status": "confirmed (engaged via clarification)",
  "engagement_type": "clarification_dialogue"
}
```

**7c. Sketch Evaluation:**
```json
{
  "element": "Sketch",
  "evaluation": "NO_UPDATE_NEEDED",
  "reasoning": "Question did not reveal unexpected knowledge gap or expertise. User's biology level (basic) was correctly estimated — they understood the answer with appropriate scaffolding. No sketch revision needed.",
  "action": "NONE"
}
```

**7d. Objectives Evaluation:**
```json
{
  "element": "Objectives",
  "evaluation": "NO_UPDATE_NEEDED",
  "reasoning": "Question was a clarification within existing objective scope ('Trace the 5 evolutionary breakthroughs'). Did not reveal new direction of interest beyond current objectives. No objective revision needed.",
  "action": "NONE"
}
```

#### Step 8: What the User Sees

**Chat Window:**
- Pyri's explanation followed by user's confirmation
- No explicit notification of background updates

**Knowledge Graph (if opened):**
- New node "Bilateral Symmetry Enables Goal-Directed Behavior" appears
- Connected to lattice-003 and lattice-006
- Shadow node shadow-006 now shows as "confirmed"

**Notes Tab:**
- Conversation could be optionally logged as a note
- Or kept separate as chat history

**Objectives Tab:**
- No change (objectives not updated)

---

#### What We're Testing

| Component | Expected Behavior |
|-----------|-------------------|
| Question parsing | Correctly identifies clarification request |
| Lattice check (mandatory) | Scans Lattice BEFORE constructing answer |
| Anchoring strategy | Identifies relevant existing nodes to build on |
| Vector search | Returns relevant passages from book |
| Answer personalization | References user's existing knowledge by name |
| Answer quality | Explains the delta, not from scratch |
| User satisfaction detection | Recognizes "Got it" as satisfaction signal |
| Lattice update | Creates new node with user's articulation |
| Shadow graph update | Confirms previously-gapped node |
| Sketch evaluation | Correctly decides NO update needed |
| Objectives evaluation | Correctly decides NO update needed |
| All four logged | Server logs show all evaluations with reasoning |

---

#### Server Log Signals (for verification)

**Question Processing:**
- `[CHAT_INPUT]` — user question received
- `[QUESTION_TYPE]` — classified as: clarification
- `[LATTICE_SCAN_START]` — checking user's Lattice for anchors
- `[LATTICE_ANCHORS_FOUND]` — 3 relevant nodes: lattice-003, lattice-006, lattice-004
- `[ANCHORING_STRATEGY]` — "Connect to existing single-cell and reward signal understanding"
- `[VECTOR_SEARCH_START]` — querying book embeddings
- `[VECTOR_SEARCH_RESULTS]` — 3 passages retrieved
- `[ANSWER_CONSTRUCTED]` — personalized answer generated
- `[ANSWER_DELIVERED]` — sent to chat

**Post-Conversation Updates:**
- `[USER_SATISFACTION_DETECTED]` — "Got it" parsed as satisfaction
- `[UPDATE_ROUTINE_START]` — evaluating all four elements

```
[LATTICE_EVAL] status=UPDATE_REQUIRED reason="User demonstrated new integrated understanding"
[LATTICE_EVAL] action=CREATE_NODE node_id=lattice-007 name="Bilateral Symmetry Enables Goal-Directed Behavior"
[LATTICE_EVAL] connections=[lattice-003, lattice-006]

[SHADOW_EVAL] status=UPDATE_REQUIRED reason="Gap node now engaged via clarification"
[SHADOW_EVAL] action=CONFIRM_NODE shadow_id=shadow-006 previous=gap new=confirmed

[SKETCH_EVAL] status=NO_UPDATE_NEEDED reason="Biology level correctly estimated, no revision needed"
[SKETCH_EVAL] action=NONE

[OBJECTIVES_EVAL] status=NO_UPDATE_NEEDED reason="Within existing objective scope, no new direction"
[OBJECTIVES_EVAL] action=NONE
```

- `[UPDATE_ROUTINE_COMPLETE]` — Lattice: updated, Shadow: updated, Sketch: unchanged, Objectives: unchanged
- `[UI_UPDATED]` — Knowledge Graph refreshed

---

### Scene 7b: Chat — Connection Question (Cross-Domain Synthesis)

**Context:** User asks a question that requires connecting concepts across domains — the book content, their prior knowledge, and external sources. This tests Pyri's ability to use **multiple data sources** (vector search, web search, user's Lattice) and triggers a **lattice-worthy synthesis moment** where the user makes a cross-domain connection.

**What makes this scene different from 7a:**
- 7a was clarification (user confused, Pyri explains)
- 7b is connection (user asks "how does X relate to Y?", leading to synthesis)

**Expected updates after this scene:**
- **Lattice:** Updated (user synthesizes a new cross-domain insight)
- **Shadow Graph:** Updated (confirms engagement)
- **Sketch:** Updated (reveals user thinks in terms of evolutionary computation)
- **Objectives:** Updated (new synthesis direction emerges)

---

#### Current State: User's Lattice (7 nodes)

| Node | Name |
|------|------|
| lattice-001 | Life as Entropy Rebellion |
| lattice-002 | DNA as Information Storage |
| lattice-003 | Intelligence Without Neurons |
| lattice-004 | Evolution as Blind Optimization |
| lattice-005 | Thermodynamics Constrains Life |
| lattice-006 | Reward Signals as Evolutionary Pain/Pleasure |
| lattice-007 | Bilateral Symmetry Enables Goal-Directed Behavior |

---

#### Step 1: User Action

User has been reading about how early organisms learned to predict their environment. They type in chat:

> "I keep seeing parallels between evolution and machine learning. The book talks about organisms 'learning' to predict rewards — but they don't have brains yet. Is this actually similar to how genetic algorithms work? Or am I forcing a connection?"

#### Step 2: Pyri Parses the Question

**Question type:** Connection/synthesis — user is asking whether two domains (biological evolution, machine learning) share a real structural similarity

**Key concepts to address:**
- Evolutionary "learning" without brains
- Genetic algorithms
- Whether the parallel is deep or superficial

**This requires multiple data sources:**
1. User's Lattice (what do they already know?)
2. Book content (what does the book say about evolutionary learning?)
3. Web search (what is the established relationship between evolution and genetic algorithms?)

#### Step 3: Pyri Checks User's Lattice FIRST (Mandatory)

**Lattice scan results:**
```json
{
  "relevant_nodes": [
    {
      "id": "lattice-004",
      "name": "Evolution as Blind Optimization",
      "relevance": "User already framed evolution as optimization",
      "can_anchor_to": "Yes — this is the prior they're building on"
    },
    {
      "id": "lattice-006",
      "name": "Reward Signals as Evolutionary Pain/Pleasure",
      "relevance": "User connected biological rewards to RL",
      "can_anchor_to": "Yes — shows user thinks in ML terms"
    },
    {
      "id": "lattice-003",
      "name": "Intelligence Without Neurons",
      "relevance": "User knows organisms can be 'intelligent' without brains",
      "can_anchor_to": "Yes — grounds the 'learning without brains' part"
    }
  ],
  "anchoring_strategy": "User is already thinking in optimization/ML frames. Build on lattice-004 and lattice-006. The question is whether to validate or complicate their intuition."
}
```

#### Step 4: Pyri Performs Vector Search of Book

**Query:** "evolution learning prediction reward without brain genetic"

**Retrieved passages:**

1. Chapter 1, p. 31: "Evolution doesn't 'know' what will work — it tries random variations and keeps what survives. This is optimization without foresight."

2. Chapter 2, p. 52: "The earliest organisms that could predict — even statistically — where food would be had a massive advantage. This predictive capacity emerged through selection, not through any learning in the organism's lifetime."

3. Chapter 2, p. 58: "Each generation is a new 'guess' about what works. The environment provides feedback through survival and reproduction."

#### Step 5: Pyri Performs Web Search

**Query:** "genetic algorithms inspired by evolution machine learning connection"

**Retrieved information:**

- Genetic algorithms (John Holland, 1975) were explicitly modeled on biological evolution
- Key parallel: both are "optimization without gradient" — no explicit error signal, just fitness/survival
- Difference: biological evolution operates on genomes across generations; GAs operate on solution encodings within a program
- Deep connection: both are instances of "evolutionary computation" — a recognized field

#### Step 6: Pyri Constructs Personalized Answer

**Pyri's response:**

> "You're not forcing it — this is a real and deep connection. Let me explain why.
>
> You've already noted that evolution is 'blind optimization' (your words from earlier). The book makes the same point: evolution doesn't know what will work, it just keeps what survives.
>
> Here's the structural parallel:
>
> | Biological Evolution | Genetic Algorithms |
> |---------------------|-------------------|
> | Genome encodes organism | Bit string encodes solution |
> | Random mutation | Random bit flips |
> | Selection via survival | Selection via fitness function |
> | Generations | Iterations |
>
> This isn't a metaphor — genetic algorithms were explicitly designed to mimic evolution. John Holland created them in 1975 by asking: 'What if we could run evolution inside a computer?'
>
> The deeper insight from your question: both are **optimization without a gradient**. In backpropagation (standard neural net training), you calculate exactly how wrong you are and adjust. In evolution and GAs, you don't get that signal — you just get 'survived' or 'didn't survive.' The learning emerges from selection pressure over many generations, not from any single organism 'learning.'
>
> This connects to your earlier insight about reward signals: biological pain/pleasure IS the fitness function. The organism doesn't compute gradients — it just repeats what felt good and avoids what felt bad. Over generations, this shapes the species.
>
> So yes: evolutionary 'learning' and genetic algorithms are the same algorithm running on different substrates."

#### Step 7: User Has Synthesis Moment

User responds:

> "Wow, okay. So evolution, genetic algorithms, and even reinforcement learning are all variations of the same underlying pattern — optimization through selection rather than explicit calculation. The substrate is different but the algorithm is the same. This is becoming a strong conviction for me — I think this 'selection-based optimization' is maybe more fundamental than gradient-based learning."

**This is a lattice-worthy moment.** User has:
- Synthesized across three domains (biology, GAs, RL)
- Articulated in their own words ("optimization through selection")
- Expressed growing conviction ("becoming a strong conviction")
- Made a claim about fundamentality (selection-based > gradient-based)

#### Step 8: Pyri Recognizes Lattice Moment

Pyri detects the signals:
- "becoming a strong conviction" → conviction language
- Cross-domain synthesis (3+ domains connected)
- User's own articulation, not just agreeing with Pyri
- Claim about hierarchy/fundamentality

**Pyri responds:**

> "That's a powerful synthesis. You've just unified three domains under one principle: selection-based optimization.
>
> Would you say this is something you'd now reach for automatically when thinking about learning systems? Like if someone asked 'how do organisms learn?' or 'how do GAs work?', would you start from this frame without looking it up?"

User responds:

> "Yes, absolutely. I think I already was thinking this way but couldn't articulate it. Now I can."

#### Step 9: Post-Conversation Update Routine

**9a. Lattice Evaluation:**
```json
{
  "element": "Lattice",
  "evaluation": "UPDATE_REQUIRED",
  "reasoning": "User synthesized cross-domain insight with conviction. Articulated in own words. Confirmed would use automatically. Meets all lattice criteria.",
  "action": "CREATE_NODE",
  "new_node": {
    "id": "lattice-008",
    "name": "Selection-Based Optimization is Fundamental",
    "description": "Evolution, genetic algorithms, and reinforcement learning are all instances of the same underlying pattern: optimization through selection pressure rather than explicit gradient calculation. The substrate differs (genomes, bit strings, policies) but the algorithm is identical. This may be more fundamental than gradient-based learning.",
    "source": "Synthesis dialogue connecting book (Ch1-2), web search (GAs/Holland), prior knowledge (RL)",
    "user_articulation": "optimization through selection rather than explicit calculation — the substrate is different but the algorithm is the same",
    "connected_to": ["lattice-004", "lattice-006"],
    "properties": {
      "sensitivity": 0.6,
      "bandwidth": 0.7,
      "automaticity": 0.5,
      "precision": 0.5,
      "latency": 0.4
    }
  }
}
```

**Property Reasoning:**

| Property | Value | Reasoning |
|----------|-------|-----------|
| **Sensitivity** | 0.6 | User spontaneously noticed the pattern across domains — good detection |
| **Bandwidth** | 0.7 | High — connected 3+ domains (biology, GAs, RL) in one insight |
| **Automaticity** | 0.5 | Medium — user said "I already was thinking this way" but needed help articulating |
| **Precision** | 0.5 | Medium — the claim is directionally right but "more fundamental than gradient" is debatable |
| **Latency** | 0.4 | User could articulate this now without looking it up |

**9b. Shadow Graph Evaluation:**
```json
{
  "element": "Shadow Graph",
  "evaluation": "UPDATE_REQUIRED",
  "reasoning": "User engaged with evolutionary learning concepts via dialogue. Shadow nodes for Ch2 prediction/learning content should be marked confirmed.",
  "action": "CONFIRM_NODES",
  "nodes_confirmed": ["shadow-008 (Prediction as Evolutionary Advantage)", "shadow-009 (Learning Without Lifetime Experience)"]
}
```

**9c. Sketch Evaluation:**
```json
{
  "element": "Sketch",
  "evaluation": "UPDATE_REQUIRED",
  "reasoning": "User revealed a thinking pattern not captured in original sketch. They naturally frame biological concepts in computational terms (GAs, RL, optimization). This is stronger than 'interest in AI' — it's a cognitive style.",
  "action": "UPDATE",
  "changes": {
    "cognitive_style": "computational_framing",
    "thinking_pattern": "sees_biological_and_computational_as_unified",
    "interests.ai": "evolutionary_computation (specific)"
  }
}
```

**9d. Objectives Evaluation:**
```json
{
  "element": "Objectives",
  "evaluation": "UPDATE_REQUIRED",
  "reasoning": "User's synthesis reveals interest in 'selection-based optimization' as a unifying principle. Current objectives don't capture this cross-domain lens. Should add objective about tracing selection-based learning through the book.",
  "action": "CREATE_OBJECTIVE",
  "new_objective": "Trace how selection-based optimization (evolution → GAs → RL) manifests across the 5 breakthroughs in intelligence"
}
```

#### Step 10: What the User Sees

**Chat Window:**
- Full dialogue including Pyri's validation of the synthesis
- No explicit "I'm updating your profile" — happens silently

**Knowledge Graph (if opened):**
- New node "Selection-Based Optimization is Fundamental" appears
- Connected to lattice-004 and lattice-006
- Visually prominent (high bandwidth = many connections)

**Objectives Tab:**
- New objective appears: "Trace how selection-based optimization manifests across the 5 breakthroughs"

---

#### What We're Testing

| Component | Expected Behavior |
|-----------|-------------------|
| Question parsing | Identifies connection/synthesis question |
| Lattice check (mandatory) | Scans Lattice BEFORE other sources |
| Vector search | Returns relevant book passages |
| Web search | Returns relevant external context (GAs, Holland) |
| Multi-source synthesis | Answer combines all three sources coherently |
| Lattice moment detection | Recognizes conviction language, synthesis, own words |
| Validation question | Asks "would you use this automatically?" |
| Lattice update | Creates node with appropriate properties |
| Sketch update | Adds cognitive_style: computational_framing |
| Objectives update | Creates new cross-domain objective |
| Shadow graph update | Confirms relevant nodes |
| All four logged | Server logs show all evaluations with reasoning |

---

#### Server Log Signals (for verification)

**Question Processing:**
- `[CHAT_INPUT]` — user question received
- `[QUESTION_TYPE]` — classified as: connection/synthesis
- `[LATTICE_SCAN_START]` — checking user's Lattice
- `[LATTICE_ANCHORS_FOUND]` — 3 relevant nodes: lattice-004, lattice-006, lattice-003
- `[VECTOR_SEARCH_START]` — querying book embeddings
- `[VECTOR_SEARCH_RESULTS]` — 3 passages retrieved
- `[WEB_SEARCH_START]` — querying external sources
- `[WEB_SEARCH_RESULTS]` — GA/Holland information retrieved
- `[MULTI_SOURCE_SYNTHESIS]` — combining Lattice + book + web
- `[ANSWER_CONSTRUCTED]` — personalized answer generated

**Lattice Moment Detection:**
- `[USER_RESPONSE_ANALYZED]` — checking for lattice signals
- `[CONVICTION_LANGUAGE_DETECTED]` — "becoming a strong conviction"
- `[CROSS_DOMAIN_SYNTHESIS_DETECTED]` — 3+ domains connected
- `[OWN_ARTICULATION_DETECTED]` — user's words, not just agreement
- `[LATTICE_MOMENT_CONFIRMED]` — prompting validation question
- `[USER_CONFIRMED_AUTOMATICITY]` — "Yes, absolutely"

**Post-Conversation Updates:**
```
[LATTICE_EVAL] status=UPDATE_REQUIRED reason="Cross-domain synthesis with conviction, own words, confirmed automaticity"
[LATTICE_EVAL] action=CREATE_NODE node_id=lattice-008 name="Selection-Based Optimization is Fundamental"
[LATTICE_EVAL] properties={sensitivity:0.6, bandwidth:0.7, automaticity:0.5, precision:0.5, latency:0.4}

[SHADOW_EVAL] status=UPDATE_REQUIRED reason="Engaged with evolutionary learning content via dialogue"
[SHADOW_EVAL] action=CONFIRM_NODES nodes=[shadow-008, shadow-009]

[SKETCH_EVAL] status=UPDATE_REQUIRED reason="Revealed computational framing cognitive style"
[SKETCH_EVAL] action=UPDATE changes={cognitive_style: computational_framing, thinking_pattern: bio_comp_unified}

[OBJECTIVES_EVAL] status=UPDATE_REQUIRED reason="New cross-domain synthesis interest"
[OBJECTIVES_EVAL] action=CREATE_OBJECTIVE text="Trace selection-based optimization across 5 breakthroughs"
```

- `[UPDATE_ROUTINE_COMPLETE]` — Lattice: updated, Shadow: updated, Sketch: updated, Objectives: updated
- `[UI_UPDATED]` — Knowledge Graph, Objectives tab refreshed

---

### Scene 8: Crystallizing a Hunch

**Context:** User is reading and senses something important but can't articulate it. They express a half-formed thought. Pyri's job is to **make the implicit explicit** — complete the pattern the user is forming into a clear, memorable articulation.

**This is different from explaining:** Pyri isn't teaching something new. The user already has the raw material (the passage, prior knowledge, a hunch). What's missing is the synthesis into conscious articulation. Pyri provides that synthesis.

**Design Principle (from Implication #21: Making Implicit Explicit):**
- Detect hedged language ("maybe", "I think", "seems like", "can't put my finger on it")
- Offer crystallization, not explanation
- Seek validation: "Does that capture what you were sensing?"
- Record the crystallized form — this becomes the memorable articulation

**Expected updates after this scene:**
- **Lattice:** Updated (crystallized insight becomes a node)
- **Shadow Graph:** Updated (engagement confirmed)
- **Sketch:** No update (doesn't reveal new cognitive style)
- **Objectives:** No update (within existing scope)

---

#### Step 1: User Action

User is reading Chapter 1, the section about bacteria and chemotaxis. The passage describes how bacteria "sense" chemical gradients — moving toward nutrients, away from toxins — without any nervous system.

User types in chat:

> "There's something interesting here about how the bacteria 'knows' where food is without actually knowing anything... like it responds to the gradient but doesn't have a picture of where the food is. It feels like this connects to something about representation or models, but I can't put my finger on it."

#### Step 2: Pyri Detects Hunch Language

**Hunch signals detected:**
- "There's something interesting here" — sensing importance
- "without actually knowing anything" — grasping a paradox
- "feels like this connects to" — partial connection forming
- "can't put my finger on it" — explicit inability to articulate

**Classification:** Hunch requiring crystallization (not clarification, not connection question)

#### Step 3: Pyri Checks User's Lattice (Mandatory)

**Lattice scan results:**
```json
{
  "relevant_nodes": [
    {
      "id": "lattice-003",
      "name": "Intelligence Without Neurons",
      "relevance": "User already knows organisms can be intelligent without brains",
      "can_anchor_to": "Yes — this is related but the hunch is about something deeper"
    },
    {
      "id": "lattice-007",
      "name": "Bilateral Symmetry Enables Goal-Directed Behavior",
      "relevance": "User understands the upgrade from reactive to goal-directed",
      "can_anchor_to": "Yes — the hunch may be about what's BEFORE this upgrade"
    }
  ],
  "crystallization_strategy": "User is sensing the distinction between stimulus-response (bacteria) and genuine representation (later organisms). They have the pieces but not the synthesis. Complete the pattern."
}
```

#### Step 4: Pyri Performs Vector Search of Book

**Query:** "bacteria chemotaxis representation knowledge gradient response"

**Retrieved passages:**

1. Chapter 1, p. 28: "The bacterium doesn't 'know' where the food is in any meaningful sense. It simply tumbles randomly, then continues straight if the chemical concentration is increasing."

2. Chapter 1, p. 29: "This is not representation — the bacterium has no internal model of the world. It is pure stimulus-response, a direct causal coupling between environment and behavior."

3. Chapter 2, p. 61: "The transition from direct coupling to genuine representation is one of the great mysteries of cognitive evolution. When does responding-to become knowing-about?"

#### Step 5: Pyri Crystallizes the Hunch

**Pyri's response:**

> "I think I see what you're sensing.
>
> You're noticing the difference between **responding to** and **representing**. The bacteria responds to the gradient — it's causally coupled to the environment — but it doesn't *represent* the food's location. There's no internal model, no 'picture' as you said.
>
> The question you're circling is: **When does simple stimulus-response become genuine representation?** When does an organism go from being pushed around by gradients to actually *modeling* where the food is?
>
> This is exactly what Johnson-Laird is building toward — he'll argue that mental models are what make the difference. The bacteria doesn't have one. Later organisms will.
>
> Does that capture what you were intuiting?"

**Key characteristics of this response:**
- "I think I see what you're sensing" — acknowledges hunch, doesn't lecture
- Uses user's own language ("picture")
- States the crystallized insight as a question ("When does X become Y?")
- Connects to book's trajectory
- Ends with validation request

#### Step 6: User Validates the Crystallization

User responds:

> "Yes! That's exactly it. Responding-to versus representing. The bacteria is coupled to the environment but doesn't model it. I was sensing that distinction but couldn't name it. So mental models are what turn stimulus-response into actual knowledge?"

**User has:**
- Validated the crystallization ("Yes! That's exactly it")
- Repeated the crystallized form in their own words ("responding-to versus representing")
- Extended it with a question (showing integration)

#### Step 7: Pyri Confirms and Extends

**Pyri's response:**

> "Exactly. And your question points to J-L's core claim: mental models are what transform mere coupling into genuine understanding. The bacteria is 'intelligent' in a sense (it finds food), but it doesn't *understand* anything. Understanding requires a model — a structure that stands in for the world and can be manipulated independently of it.
>
> You've just articulated one of the central distinctions in the book. Worth holding onto."

#### Step 8: Post-Conversation Update Routine

**8a. Lattice Evaluation:**
```json
{
  "element": "Lattice",
  "evaluation": "UPDATE_REQUIRED",
  "reasoning": "User had hunch, Pyri crystallized, user validated and restated in own words. The crystallized form ('responding-to vs representing') is now articulable and should be preserved as a Lattice node.",
  "action": "CREATE_NODE",
  "new_node": {
    "id": "lattice-009",
    "name": "Responding-To vs Representing",
    "description": "There is a fundamental distinction between stimulus-response (direct causal coupling to environment) and genuine representation (internal model of the world). Bacteria respond-to gradients but don't represent food location. Mental models are what transform coupling into understanding.",
    "source": "Crystallization dialogue, Chapter 1",
    "user_articulation": "The bacteria is coupled to the environment but doesn't model it",
    "crystallization_origin": "User sensed distinction but couldn't name it; Pyri provided 'responding-to vs representing' frame",
    "connected_to": ["lattice-003", "lattice-007"],
    "properties": {
      "sensitivity": 0.5,
      "bandwidth": 0.4,
      "automaticity": 0.3,
      "precision": 0.6,
      "latency": 0.4
    }
  }
}
```

**Property Reasoning:**

| Property | Value | Reasoning |
|----------|-------|-----------|
| **Sensitivity** | 0.5 | User sensed the distinction before articulating — some detection ability |
| **Bandwidth** | 0.4 | Connected to prior nodes (intelligence without neurons, bilateral symmetry) |
| **Automaticity** | 0.3 | Low-medium — this is newly crystallized, not yet automatic |
| **Precision** | 0.6 | Higher — the articulation is clear and accurate to J-L's argument |
| **Latency** | 0.4 | User can now articulate this distinction; medium recall speed |

**8b. Shadow Graph Evaluation:**
```json
{
  "element": "Shadow Graph",
  "evaluation": "UPDATE_REQUIRED",
  "reasoning": "Shadow graph had nodes for 'bacteria chemotaxis' and 'stimulus-response vs representation'. User engaged via crystallization dialogue. Both should be confirmed.",
  "action": "CONFIRM_NODES",
  "nodes_confirmed": ["shadow-010 (Bacteria Chemotaxis)", "shadow-011 (Stimulus-Response vs Representation)"]
}
```

**8c. Sketch Evaluation:**
```json
{
  "element": "Sketch",
  "evaluation": "NO_UPDATE_NEEDED",
  "reasoning": "This interaction doesn't reveal new cognitive style or knowledge level. User's ability to sense but not articulate is normal learning behavior, not a profile characteristic. Sketch remains accurate.",
  "action": "NONE"
}
```

**8d. Objectives Evaluation:**
```json
{
  "element": "Objectives",
  "evaluation": "NO_UPDATE_NEEDED",
  "reasoning": "The crystallized insight (responding-to vs representing) is within scope of existing objectives ('Understand what intelligence meant before brains', 'Trace the 5 breakthroughs'). No new direction emerged.",
  "action": "NONE"
}
```

#### Step 9: What the User Sees

**Chat Window:**
- Full crystallization dialogue
- User's validated insight preserved in conversation

**Notes Tab (optional):**
- Could auto-save the crystallization as a note
- "Responding-to vs Representing: The bacteria is coupled to the environment but doesn't model it."

**Knowledge Graph (if opened):**
- New node "Responding-To vs Representing" appears
- Connected to lattice-003 and lattice-007
- Shows `crystallization_origin` metadata

---

#### What We're Testing

| Component | Expected Behavior |
|-----------|-------------------|
| Hunch language detection | Identifies "can't put my finger on it", "feels like", hedged language |
| Classification | Correctly classifies as hunch (not clarification or connection) |
| Lattice check (mandatory) | Scans for relevant prior knowledge |
| Vector search | Finds relevant book passages about representation |
| Crystallization (not explanation) | Offers synthesis of user's hunch, not lecture |
| Uses user's language | Incorporates "picture" from user's original message |
| Validation request | Asks "Does that capture what you were sensing?" |
| User validation | Detects "Yes! That's exactly it" as confirmation |
| Lattice update | Creates node with crystallization_origin metadata |
| Shadow graph update | Confirms relevant nodes |
| Sketch evaluation | Correctly decides NO update needed |
| Objectives evaluation | Correctly decides NO update needed |
| All four logged | Server logs show all evaluations |

---

#### Anti-Patterns to Avoid

| Bad Response | Why It's Wrong |
|--------------|----------------|
| "Let me explain the difference between stimulus-response and representation..." | Explanation, not crystallization — user already senses it |
| "That's a great observation! Here are 5 things to know about bacterial chemotaxis..." | Teaching mode, not completing user's thought |
| "You're thinking about representation. Here's what that means..." | Doesn't validate user's hunch first |
| [Long explanation without asking if it captures user's intuition] | Misses the validation step |

---

#### Server Log Signals (for verification)

**Hunch Detection:**
- `[CHAT_INPUT]` — user message received
- `[HUNCH_LANGUAGE_DETECTED]` — signals: "can't put my finger on it", "feels like", "something about"
- `[QUESTION_TYPE]` — classified as: hunch_requiring_crystallization
- `[LATTICE_SCAN_START]` — checking for anchors
- `[CRYSTALLIZATION_STRATEGY]` — "User sensing responding-vs-representing distinction"

**Crystallization:**
- `[VECTOR_SEARCH_RESULTS]` — 3 passages on bacteria/representation
- `[CRYSTALLIZATION_CONSTRUCTED]` — "responding-to vs representing" frame
- `[VALIDATION_REQUESTED]` — "Does that capture what you were sensing?"
- `[USER_VALIDATION_RECEIVED]` — "Yes! That's exactly it"
- `[CRYSTALLIZATION_CONFIRMED]` — user restated in own words

**Post-Conversation Updates:**
```
[LATTICE_EVAL] status=UPDATE_REQUIRED reason="Hunch crystallized, user validated, restated in own words"
[LATTICE_EVAL] action=CREATE_NODE node_id=lattice-009 name="Responding-To vs Representing"
[LATTICE_EVAL] crystallization_origin="User sensed distinction, Pyri provided frame"

[SHADOW_EVAL] status=UPDATE_REQUIRED reason="Engaged with bacteria/representation content"
[SHADOW_EVAL] action=CONFIRM_NODES nodes=[shadow-010, shadow-011]

[SKETCH_EVAL] status=NO_UPDATE_NEEDED reason="Normal learning behavior, not profile characteristic"
[SKETCH_EVAL] action=NONE

[OBJECTIVES_EVAL] status=NO_UPDATE_NEEDED reason="Within existing objective scope"
[OBJECTIVES_EVAL] action=NONE
```

- `[UPDATE_ROUTINE_COMPLETE]` — Lattice: updated, Shadow: updated, Sketch: unchanged, Objectives: unchanged
- `[UI_UPDATED]` — Knowledge Graph refreshed

---

### Scene 9: Structural Explanation — "Why is this here?"

**Context:** User is reading Chapter 1 and encounters a section that feels tangential. They ask Pyri why this section exists in the book's structure. This tests Pyri's ability to explain **structural choices** — how a section serves the author's thesis — and whether Pyri uses a **navigation map** (structural representation of the book) when generating answers.

**Design Principle (from Implication #15: Structural Explanation):**
- Structural explanations answer "why is this here?" not "what does this say?"
- They reveal the author's argumentative architecture
- Turing machine question example: User asked why J-L includes logic/Turing when the book is about mental models

**What we're testing:**
1. Does the navigation map exist in the backend?
2. Does Pyri use the navigation map when generating structural answers?
3. Can Pyri explain how a section serves the book's thesis?

---

#### Step 1: User Action

User is reading Chapter 1 and encounters a detailed section about thermodynamics and entropy — several paragraphs of physics before getting back to biology.

User types in chat:

> "Why does Bennett spend so much time on thermodynamics here? I thought this was a book about intelligence, not physics. Is this just background or is there a deeper point?"

#### Step 2: Pyri Parses the Question

**Question type:** Structural explanation — user is asking about authorial choice, not content clarification

**Key aspects to address:**
- Why thermodynamics is included
- How it serves the book's thesis
- Whether it's "just background" or structurally essential

#### Step 3: Pyri Checks Navigation Map

Pyri accesses its **navigation map** — a structural representation of the book's argumentative architecture:

```json
{
  "book": "A Brief History of Intelligence",
  "thesis": "Intelligence evolved through 5 breakthroughs, each building on the previous",
  "structure": {
    "five_breakthroughs": [
      {
        "breakthrough": 1,
        "name": "Steering",
        "chapter": 1,
        "core_claim": "Life began as rebellion against entropy; first intelligence = finding nutrients",
        "prerequisite_concepts": ["thermodynamics", "entropy", "information storage"],
        "why_prerequisite": "Can't understand 'rebellion against entropy' without understanding entropy"
      },
      {
        "breakthrough": 2,
        "name": "Reinforcement Learning",
        "chapter": 2,
        "core_claim": "Bilateral symmetry enabled goal-directed behavior via pain/pleasure",
        "depends_on": ["breakthrough_1"]
      },
      {
        "breakthrough": 3,
        "name": "Simulating",
        "chapter": 3,
        "core_claim": "Internal models allow prediction and planning",
        "depends_on": ["breakthrough_1", "breakthrough_2"]
      },
      {
        "breakthrough": 4,
        "name": "Mentalizing",
        "chapter": 4,
        "core_claim": "Modeling other minds enables social intelligence",
        "depends_on": ["breakthrough_3"]
      },
      {
        "breakthrough": 5,
        "name": "Language",
        "chapter": 5,
        "core_claim": "Symbolic communication allows cumulative culture",
        "depends_on": ["breakthrough_4"]
      }
    ],
    "dependency_chain": "1 → 2 → 3 → 4 → 5 (each builds on previous)"
  }
}
```

**Navigation map lookup result:**
```json
{
  "query_location": "Chapter 1, thermodynamics section",
  "structural_role": "prerequisite_concept",
  "serves_breakthrough": 1,
  "reasoning": "Thermodynamics/entropy is prerequisite for understanding Breakthrough 1's core claim: 'Life as rebellion against entropy'. Without entropy, the claim is meaningless.",
  "not_tangent": true,
  "essential_because": "The entire book's argument starts from 'life fights entropy'. This physics section is the foundation, not decoration."
}
```

#### Step 4: Pyri Checks User's Lattice (Mandatory)

**Lattice scan results:**
```json
{
  "relevant_nodes": [
    {
      "id": "lattice-001",
      "name": "Life as Entropy Rebellion",
      "relevance": "User already has this concept — they engaged with it in Scene 3",
      "can_anchor_to": "Yes — can show how thermodynamics section LED to this insight"
    },
    {
      "id": "lattice-005",
      "name": "Thermodynamics Constrains Life",
      "relevance": "User has some understanding of thermodynamics role",
      "can_anchor_to": "Yes — but may not have connected it to book structure"
    }
  ],
  "anchoring_strategy": "User has internalized the entropy concept (lattice-001) but may not see WHY Bennett set it up with physics. Show the structural necessity: without entropy, the 'rebellion' metaphor is empty."
}
```

#### Step 5: Pyri Constructs Structural Answer

**Pyri's response:**

> "Great structural question. It's not just background — it's foundational to the entire book's argument.
>
> Here's the architecture Bennett is building:
>
> The book is organized around **5 breakthroughs** in intelligence evolution, and they form a dependency chain — each builds on the previous. Breakthrough 1 is 'Steering' (finding nutrients), and its core claim is that **life is a rebellion against entropy**.
>
> But that claim only makes sense if you understand what entropy IS. The thermodynamics section isn't about physics for its own sake — it's setting up the stakes. Without entropy as the enemy, 'finding food' is just behavior. WITH entropy as the enemy, 'finding food' is the first act of intelligence: locally reversing the universe's tendency toward disorder.
>
> You've already internalized this — you highlighted 'the first true rebellion against entropy' and connected it to error-correction codes. The physics section is WHY that passage hits so hard.
>
> So: not tangent. It's the foundation the other 4 breakthroughs stand on.
>
> Want me to show you how the 5 breakthroughs connect? It's a dependency chain — each one only works because the previous one exists."

**Answer characteristics:**
- Uses navigation map to explain structural role
- Anchors to user's existing lattice node (lattice-001)
- Explains WHY the section is essential, not just WHAT it says
- Offers to show the broader structure (5 breakthroughs)

#### Step 6: User Responds

User responds:

> "Oh, that makes sense. Yeah, show me the 5 breakthroughs structure. I want to see the dependency chain."

#### Step 7: Pyri Shows Navigation Map

**Pyri's response:**

> "Here's the architecture:
>
> ```
> BREAKTHROUGH 1: Steering (Ch 1)
> └── Life fights entropy by finding nutrients
>     │
>     ▼
> BREAKTHROUGH 2: Reinforcement Learning (Ch 2)
> └── Bilateral symmetry + pain/pleasure = goal-directed behavior
>     │ (needs: something to steer TOWARD)
>     ▼
> BREAKTHROUGH 3: Simulating (Ch 3)
> └── Internal models allow prediction and planning
>     │ (needs: goals to plan for)
>     ▼
> BREAKTHROUGH 4: Mentalizing (Ch 4)
> └── Modeling OTHER minds enables social intelligence
>     │ (needs: internal models first)
>     ▼
> BREAKTHROUGH 5: Language (Ch 5)
> └── Symbolic communication allows cumulative culture
>     (needs: theory of mind to communicate meaningfully)
> ```
>
> Each breakthrough unlocks the next. You're currently in Breakthroughs 1-2. The thermodynamics section is literally the foundation — without it, there's nothing to rebel against."

#### Step 8: Post-Conversation Update Routine

**8a. Lattice Evaluation:**
```json
{
  "element": "Lattice",
  "evaluation": "NO_UPDATE_NEEDED",
  "reasoning": "User gained structural understanding but didn't articulate a new insight in their own words. They asked for information and received it. No lattice-worthy moment — understanding structure ≠ internalizing a concept.",
  "action": "NONE"
}
```

**8b. Shadow Graph Evaluation:**
```json
{
  "element": "Shadow Graph",
  "evaluation": "NO_UPDATE_NEEDED",
  "reasoning": "Structural questions about book architecture don't correspond to shadow graph nodes (which track conceptual engagement). User didn't engage with new content — they asked about existing content's role.",
  "action": "NONE"
}
```

**8c. Sketch Evaluation:**
```json
{
  "element": "Sketch",
  "evaluation": "NO_UPDATE_NEEDED",
  "reasoning": "Asking 'why is this here?' is normal reader behavior, not a profile characteristic. Doesn't reveal new cognitive style.",
  "action": "NONE"
}
```

**8d. Objectives Evaluation:**
```json
{
  "element": "Objectives",
  "evaluation": "NO_UPDATE_NEEDED",
  "reasoning": "User's interest in book structure is already captured by Objective #2 ('Trace the 5 evolutionary breakthroughs'). No new direction emerged.",
  "action": "NONE"
}
```

---

#### What We're Testing

| Component | Expected Behavior |
|-----------|-------------------|
| Question parsing | Identifies structural explanation question |
| Navigation map existence | Backend has structural representation of book |
| Navigation map usage | Pyri consults navigation map for structural questions |
| Structural answer | Explains WHY section exists, not just WHAT it says |
| Lattice anchoring | References user's existing entropy insight |
| Dependency chain display | Can show the 5 breakthroughs structure |
| Post-conversation routine | All four elements evaluated |
| Correct non-updates | Recognizes this doesn't require Lattice/Shadow/Sketch/Objectives updates |

---

#### Server Log Signals (for verification)

**Question Processing:**
- `[CHAT_INPUT]` — user question received
- `[QUESTION_TYPE]` — classified as: structural_explanation
- `[NAVIGATION_MAP_QUERY]` — location: Ch1 thermodynamics section
- `[NAVIGATION_MAP_RESULT]` — role: prerequisite_concept, serves: breakthrough_1
- `[LATTICE_SCAN_START]` — checking for anchors
- `[LATTICE_ANCHORS_FOUND]` — lattice-001 (Life as Entropy Rebellion)
- `[STRUCTURAL_ANSWER_CONSTRUCTED]` — explains foundational role + offers dependency view

**Follow-up:**
- `[USER_REQUEST]` — wants to see 5 breakthroughs structure
- `[NAVIGATION_MAP_RENDERED]` — dependency chain displayed

**Post-Conversation Updates:**
```
[LATTICE_EVAL] status=NO_UPDATE_NEEDED reason="Structural understanding, no new articulated insight"
[LATTICE_EVAL] action=NONE

[SHADOW_EVAL] status=NO_UPDATE_NEEDED reason="Structural question, not conceptual engagement"
[SHADOW_EVAL] action=NONE

[SKETCH_EVAL] status=NO_UPDATE_NEEDED reason="Normal reader behavior"
[SKETCH_EVAL] action=NONE

[OBJECTIVES_EVAL] status=NO_UPDATE_NEEDED reason="Already covered by Objective #2"
[OBJECTIVES_EVAL] action=NONE
```

- `[UPDATE_ROUTINE_COMPLETE]` — Lattice: unchanged, Shadow: unchanged, Sketch: unchanged, Objectives: unchanged
- `[NO_UI_UPDATES]` — no dynamic elements changed

---

### Scene 10: Lattice Promotion & Session End

**Context:** User has been reading for a while and decides to end the session. They open the Knowledge Graph to see their evolved Lattice. This scene tests the **Assessment = Growth** principle — viewing the Lattice is itself a learning moment, not just a display.

**Design Principle (from Implication #9: Assessment = Growth):**
- Viewing the Lattice is not passive consumption
- The act of reviewing what you've learned reinforces and refines it
- Pyri can prompt reflection: "Does this still feel accurate?"
- Bayesian update: user's confirmation/revision updates property values

**What we're testing:**
1. Knowledge Graph displays the evolved Lattice correctly
2. Nodes from this session are visible with appropriate properties
3. User can interact with nodes (confirm, revise, question)
4. Session summary captures key moments
5. Proper session closure and state persistence

---

#### Current State: User's Lattice (9 nodes)

After all the interactions in this session:

| Node | Name | Source Scene |
|------|------|--------------|
| lattice-001 | Life as Entropy Rebellion | Scene 3 |
| lattice-002 | DNA as Information Storage | Scene 3 (related) |
| lattice-003 | Intelligence Without Neurons | Scene 3 (related) |
| lattice-004 | Evolution as Blind Optimization | Scene 3 (related, surprise) |
| lattice-005 | Thermodynamics Constrains Life | Scene 3 (related) |
| lattice-006 | Reward Signals as Evolutionary Pain/Pleasure | Scene 6 |
| lattice-007 | Bilateral Symmetry Enables Goal-Directed Behavior | Scene 7a |
| lattice-008 | Selection-Based Optimization is Fundamental | Scene 7b |
| lattice-009 | Responding-To vs Representing | Scene 8 |

---

#### Step 1: User Action

User clicks on "Knowledge Graph" in the navigation or types:

> "Show me what I've learned this session"

#### Step 2: Pyri Prepares Lattice View

Pyri compiles the session's Lattice evolution:

```json
{
  "session_summary": {
    "start_time": "[session start]",
    "end_time": "[now]",
    "chapters_covered": ["Chapter 1", "Chapter 2 (partial)"],
    "nodes_at_start": 0,
    "nodes_at_end": 9,
    "nodes_created_this_session": [
      "lattice-001", "lattice-002", "lattice-003", "lattice-004",
      "lattice-005", "lattice-006", "lattice-007", "lattice-008", "lattice-009"
    ],
    "surprise_nodes": ["lattice-004"],
    "gaps_identified": 1,
    "gaps_resolved": 1,
    "objectives_updated": 2
  }
}
```

#### Step 3: Knowledge Graph Renders

**User sees the Knowledge Graph with:**

1. **9 nodes** arranged showing relationships
2. **Connections visible:**
   - lattice-001 ← lattice-005 (thermodynamics → entropy rebellion)
   - lattice-003 → lattice-007 (intelligence without neurons → bilateral symmetry)
   - lattice-006 → lattice-008 (reward signals → selection-based optimization)
   - lattice-007 ← lattice-009 (responding-to vs representing → goal-directed)
   - lattice-004 → lattice-008 (blind optimization → selection-based)

3. **Visual indicators:**
   - Nodes from this session have a "new" glow/badge
   - lattice-004 marked as "surprise" (wasn't in shadow graph)
   - Property values shown on hover (sensitivity, bandwidth, etc.)

4. **Session summary panel:**
   - "9 new concepts integrated"
   - "1 surprise insight (Evolution as Blind Optimization)"
   - "1 gap surfaced and resolved (Bilateral Symmetry)"
   - "2 objectives refined based on your interests"

#### Step 4: Pyri Offers Reflection Prompt

**Chat message appears:**

> "Here's your Knowledge Graph after this session. You started with an empty Lattice and integrated 9 concepts — nice work.
>
> A few highlights:
> - **'Selection-Based Optimization is Fundamental'** — this was a cross-domain synthesis connecting evolution, GAs, and RL. High bandwidth (0.7), meaning you connected it to multiple areas.
> - **'Responding-To vs Representing'** — you sensed this before you could name it. Now it's crystallized.
>
> Before you go: Does anything here feel less solid than it should? Anything you'd want to revisit next session?"

#### Step 5: User Reviews and Responds

User looks at the graph and responds:

> "The 'Selection-Based Optimization' one feels strongest — I could explain that to someone right now. The 'Responding-To vs Representing' is clear but I'd want to see more examples. And I'm not sure 'Thermodynamics Constrains Life' is really its own concept or just background for the entropy one."

#### Step 6: Pyri Performs Bayesian Update

Based on user's reflection:

**Update 1: lattice-008 (Selection-Based Optimization)**
```json
{
  "node": "lattice-008",
  "update_type": "user_confirmation",
  "user_signal": "could explain to someone right now",
  "property_changes": {
    "automaticity": "0.5 → 0.6",
    "latency": "0.4 → 0.5"
  },
  "reasoning": "User confirms high confidence and articulability"
}
```

**Update 2: lattice-009 (Responding-To vs Representing)**
```json
{
  "node": "lattice-009",
  "update_type": "user_revision",
  "user_signal": "would want to see more examples",
  "property_changes": {
    "bandwidth": "0.4 → 0.3",
    "automaticity": "0.3 → 0.2"
  },
  "reasoning": "User indicates need for more grounding — reduce confidence"
}
```

**Update 3: lattice-005 (Thermodynamics Constrains Life)**
```json
{
  "node": "lattice-005",
  "update_type": "user_question",
  "user_signal": "not sure if it's its own concept",
  "possible_actions": ["merge with lattice-001", "demote to supporting detail", "keep separate"],
  "action_taken": "flag_for_review",
  "property_changes": {
    "precision": "0.3 → 0.2"
  },
  "reasoning": "User questions whether this is distinct — reduce precision, flag for next session"
}
```

#### Step 7: Pyri Acknowledges and Closes

**Pyri's response:**

> "Updated. I've noted:
> - 'Selection-Based Optimization' is solid — increased your automaticity score
> - 'Responding-To vs Representing' needs more examples — we'll look for those in Chapter 3
> - 'Thermodynamics Constrains Life' — flagged for review. You might be right that it merges with 'Life as Entropy Rebellion'. We can revisit.
>
> Session saved. See you next time — you'll pick up in Chapter 2 where you left off."

#### Step 8: Session State Persisted

**Data saved:**
```json
{
  "session_id": "[uuid]",
  "user_id": "[user]",
  "book_id": "brief_history_intelligence",
  "session_end": "[timestamp]",
  "reading_position": {
    "chapter": 2,
    "section": 2,
    "scroll_position": 0.35
  },
  "lattice_snapshot": {
    "nodes": 9,
    "last_modified": "[timestamp]"
  },
  "shadow_graph_status": {
    "ch1_ch2": "active",
    "nodes_confirmed": 7,
    "nodes_expected": 2,
    "gaps_pending": 0
  },
  "objectives": [
    "Understand what 'intelligence' meant before brains existed",
    "Trace the 5 evolutionary breakthroughs that led to human intelligence",
    "Identify parallels between biological mechanisms and reinforcement learning",
    "Track the evolution of reward/punishment systems as precursors to modern RL architectures",
    "Trace how selection-based optimization manifests across the 5 breakthroughs"
  ],
  "flags_for_next_session": [
    "lattice-005 review: merge with lattice-001?",
    "lattice-009: find more examples of responding-to vs representing"
  ]
}
```

---

#### What We're Testing

| Component | Expected Behavior |
|-----------|-------------------|
| Knowledge Graph display | Shows all 9 nodes with connections |
| Session summary | Accurate counts of nodes, surprises, gaps |
| Visual indicators | New nodes marked, surprise node flagged |
| Reflection prompt | Pyri invites user to review/revise |
| User feedback capture | Parses "feels strongest", "would want more", "not sure" |
| Bayesian update | Property values adjusted based on feedback |
| Merge/flag capability | Can flag uncertain nodes for review |
| Session persistence | All state saved correctly |
| Next session setup | Flags and position saved for continuity |

---

#### Server Log Signals (for verification)

**Lattice View:**
- `[KNOWLEDGE_GRAPH_REQUESTED]` — user wants to see Lattice
- `[SESSION_SUMMARY_COMPILED]` — 9 nodes, 1 surprise, 1 gap resolved
- `[LATTICE_RENDERED]` — graph displayed with connections
- `[REFLECTION_PROMPT_SENT]` — "Does anything feel less solid?"

**User Reflection Processing:**
- `[USER_REFLECTION_RECEIVED]` — parsing feedback
- `[CONFIDENCE_SIGNAL]` — lattice-008: "could explain to someone"
- `[UNCERTAINTY_SIGNAL]` — lattice-009: "would want more examples"
- `[QUESTION_SIGNAL]` — lattice-005: "not sure if its own concept"

**Bayesian Updates:**
```
[BAYESIAN_UPDATE] node=lattice-008 type=confirmation
[BAYESIAN_UPDATE] automaticity: 0.5 → 0.6, latency: 0.4 → 0.5

[BAYESIAN_UPDATE] node=lattice-009 type=revision
[BAYESIAN_UPDATE] bandwidth: 0.4 → 0.3, automaticity: 0.3 → 0.2

[BAYESIAN_UPDATE] node=lattice-005 type=question
[BAYESIAN_UPDATE] precision: 0.3 → 0.2, flagged_for_review=true
```

**Session Closure:**
- `[SESSION_STATE_SAVED]` — all data persisted
- `[READING_POSITION_SAVED]` — Ch2, S2, scroll 0.35
- `[FLAGS_CREATED]` — 2 flags for next session
- `[SESSION_CLOSED]` — goodbye message sent

---

## Summary: What the 11 Scenes Cover

| Scene | Primary Test | Lattice | Shadow | Sketch | Objectives |
|-------|--------------|---------|--------|--------|------------|
| 1 | Session start, objective generation | — | — | Read | Create |
| 2 | Shadow graph spawns | — | Create | Read | — |
| 3 | Aligned highlight + note | Create | Confirm | — | — |
| **3b** | **Study plan generation** | **No change** | **No change** | **Update** | **Update** |
| 4 | Gap detection (no engagement) | — | Gap flagged | — | — |
| 5 | Gap surfaced via pull | — | Gap status | — | — |
| 6 | Surprise (external knowledge) | Create | Surprise | — | Update |
| 7a | Clarification question | Create | Confirm | No change | No change |
| 7b | Connection question (synthesis) | Create | Confirm | Update | Update |
| 8 | Crystallizing a hunch | Create | Confirm | No change | No change |
| 9 | Structural explanation | No change | No change | No change | No change |
| 10 | Lattice review + Bayesian update | Update | — | — | — |

**All 11 scenes form a continuous reading session** through Chapters 1-2 of "A Brief History of Intelligence."

