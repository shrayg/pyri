# Pyri Design Implications

Insights extracted from reading Johnson-Laird's "Mental Models" that inform Pyri's design.

---

## Meta-Insight #0: The Hybrid Approach = Bayesian Updating

**Date:** 2026-01-09
**Source:** Study methodology design
**Confidence:** High

### Insight

Our hybrid logging approach (raw logs + derived structures) mirrors Bayesian epistemology:

- **Raw logs** capture priors — immediate reactions, half-formed thoughts, genuine confusion
- **Structured extractions** are posteriors — refined understanding after reflection
- **Re-extraction scripts** enable updating — when we learn new patterns, we can scan old logs with new lenses

### Implication for Pyri

Pyri should similarly maintain:

1. **Raw capture layer**: User's immediate reactions, highlights, marginalia
2. **Structured model layer**: Extracted mental models, relationships, implications
3. **Re-analysis capability**: As user's understanding evolves, they can re-process old captures

This prevents premature structure from filtering out signal. The user doesn't know what will matter until later.

### Specific Design Decision

- Separate "capture mode" (low friction, raw) from "integration mode" (structured, reflective)
- Never discard raw captures, even after extraction
- Build extraction as a repeatable process, not one-time transformation

---

## Implication #1: Delta View — Extracted vs Annotated

**Date:** 2026-01-10
**Source:** Reading companion session design
**Confidence:** High

### Insight

When a reading companion (AI) does analytical reading alongside a human reader, there's valuable signal in the *delta* between:

- **Extracted**: What the AI identifies as key concepts through systematic analysis
- **Annotated**: What the human reader actually notices and comments on

This delta reveals:
- What the reader is *sensitive* to (their priors, interests, expertise)
- What the reader might be *missing* (blind spots, unfamiliar territory)
- How the reader's mental model *differs* from a "canonical" reading

### Implication for Pyri

Pyri should provide a **delta view** — a side-by-side or overlay showing:

1. Concepts the AI extracted that the user *didn't* annotate (potential blind spots)
2. Concepts the user annotated that the AI *didn't* extract (user's unique insights)
3. Overlap (shared understanding)

This is **pull-based**: the user asks "what did I miss?" rather than being pushed unsolicited suggestions.

### Specific Design Decision

- PKG nodes have `source_type: extracted | annotated`
- UI component: "Delta View" panel showing extracted-but-not-annotated concepts
- Query: `MATCH (p:PKG) WHERE p.source_type = 'extracted' AND NOT (p)-[:CONTRIBUTES_TO]->(:Lattice) RETURN p`
- Only surface on user request, never proactively

---

## Implication #2: Section-Based Lazy Extraction

**Date:** 2026-01-10
**Source:** Reading companion session design
**Confidence:** High

### Insight

Extraction should be **lazy** — triggered by user engagement, not done upfront for the entire book.

The cadence:
1. User makes their first annotation in Section X
2. This triggers Pyri to extract all concepts from Section X
3. Extracted concepts are added to PKG with `source_type: extracted`
4. User's annotation is added with `source_type: annotated`
5. The delta is now available (but not pushed)

Benefits:
- **Relevance**: Only process sections the user actually engages with
- **Context**: Extraction happens when user's annotation provides context for what matters
- **Efficiency**: No wasted work on unread sections
- **Natural pacing**: Graph grows with the reading journey

### Implication for Pyri

Pyri should implement section-based extraction:
- Define "section" granularity (chapter, sub-chapter, or configurable)
- Track which sections have been extracted
- Trigger extraction on first user annotation per section
- Show extraction status in UI (e.g., "Chapter 3: not yet extracted")

### Specific Design Decision

- Extraction is lazy, not eager
- One extraction per section (idempotent)
- User annotation = trigger
- Section boundary detection needed (chapters, headings, page ranges)

### Open Question

**PENDING: Define "analytical reading" for extraction.**

What exactly should the AI extract? Options to consider:
- Key concepts and definitions
- Claims and arguments
- Citations and intellectual lineage
- Questions raised
- Methodological moves
- All of the above with different node types?

This needs refinement through practice — observe what extractions are useful vs. noise.

---

## Implication #3: Multi-Layer Graph with Intra-Layer Edges

**Date:** 2026-01-10
**Source:** Reading companion session — observing missing PKG-to-PKG relationships
**Confidence:** High

### Insight

A knowledge graph for reading comprehension needs **three types of edges**, not just two:

| Edge Type | Direction | Meaning |
|-----------|-----------|---------|
| `RELATES_TO` | PKG ↔ PKG | Conceptual relationships *within* encountered knowledge |
| `CONTRIBUTES_TO` | PKG → Lattice | PKG concept feeds into internalized insight |
| `RELATES_TO` | Lattice ↔ Lattice | Relationships between internalized models |

Without PKG-to-PKG edges, extracted concepts appear as disconnected islands. But concepts from a text are deeply interconnected:
- **Temporal**: Craik (1943) → Johnson-Laird (1983) → Kintsch (1988)
- **Structural**: Nine Puzzles → motivate → Five Purposes
- **Elaborative**: Correspondence vs Coherence → elaborates → Cognitive Science Methodology
- **Core**: Recursive Mental Processes → core_concept_of → Mental Models theory

### Implication for Pyri

Pyri's knowledge graph must support **intra-layer edges** (PKG↔PKG, Lattice↔Lattice), not just **inter-layer edges** (PKG→Lattice).

This enables:
1. **Richer extraction**: AI can surface relationships between concepts, not just isolated concepts
2. **Intellectual lineage**: Track how ideas build on each other across texts and time
3. **Structural analysis**: Understand how an author organizes their argument
4. **Better visualization**: Graph is connected, not scattered islands

### Specific Design Decision

PKG edge schema:
```json
{
  "id": "string",
  "source": "pkg node id",
  "target": "pkg node id",
  "relationship": "connects_to | elaborates | precedes | motivates | core_concept_of | builds_on | contradicts | supports",
  "description": "string"
}
```

Relationship types:
- `precedes` — intellectual/temporal precedence
- `motivates` — A raises question that B addresses
- `elaborates` — A is a detailed aspect of B
- `core_concept_of` — A is central mechanism of B
- `builds_on` — A extends or applies B
- `contradicts` / `supports` — argumentative relationship

---

## Implication #4: Challenge Aesthetics — When to Probe vs. Stay Put

**Date:** 2026-01-10
**Source:** Reading companion session — overcorrection incident and subsequent clarification
**Confidence:** High

### Insight

There's a design aesthetic distinction between:

| Behavior | When It's Fair Game | When It's Overstepping |
|----------|---------------------|------------------------|
| **Probing question** | User highlights/annotates something | User hasn't engaged with a topic |
| **Testing understanding** | User claims to understand | User is just sharing excitement |
| **Suggesting connections** | User's annotation relates to prior knowledge | Proactively surfacing "homework" |

**The key distinction:**

- **Reactive probing** (good): User highlights passage → Pyri asks "What do you make of this?" or "How does this connect to X?"
- **Proactive challenging** (bad): Pyri assigns questions the user didn't invite → feels like homework

### The Trigger-Response Pattern

```
User highlights/annotates something
         │
         ▼
┌─────────────────────────────────────────────────────┐
│ Pyri may:                                           │
│ 1. Record the annotation                            │
│ 2. Probe for understanding ("How would you explain  │
│    this in your own words?")                        │
│ 3. Surface connections ("This relates to X you      │
│    mentioned earlier...")                           │
│ 4. Over time, evaluate if insight is lattice-worthy │
└─────────────────────────────────────────────────────┘
```

**What Pyri should NOT do:**
- Proactively list "things you should think about"
- Challenge with questions about topics the user hasn't engaged with
- Turn the session into a quiz or tutorial

### Implication for Pyri

The intervention engine needs a **trigger condition**:

| Trigger | Allowed Response |
|---------|------------------|
| User annotates/highlights | Probe, connect, record |
| User asks a question | Answer, explore |
| User shares excitement | Acknowledge, record (minimal probing) |
| No user action | Stay silent |

### Specific Design Decision

- Probing is **reactive to user engagement**, not proactive
- The user leads; Pyri follows and deepens
- Exception: Detecting shallow construction (illusion of knowing) — then intervention is warranted even if user didn't ask

---

## Implication #5: LLM vs Deterministic Code Boundary

**Date:** 2026-01-10
**Source:** Session logging mishandling — Claude wrote summaries instead of raw transcripts
**Confidence:** High

### Insight

LLMs are non-deterministic and will always make editorial choices, even when instructed not to. When Claude was asked to log "raw transcripts for future algorithm reanalysis," it produced structured summaries with markdown headers and curated quotes. This is a fundamental limitation: LLMs compress and interpret by nature.

The failure revealed a crucial architectural boundary:

| Task Type | Handler | Reason |
|-----------|---------|--------|
| Raw capture, logging, data preservation | Deterministic code (Python) | Must be exact, no editorial loss |
| Extraction, synthesis, annotation | LLM | Benefits from judgment and interpretation |
| Probing, intervention, dialogue | LLM | Requires contextual understanding |

### Implication for Pyri

**Never delegate raw data preservation to the LLM.** A Python script should:
1. Capture verbatim user input
2. Capture verbatim LLM output
3. Store with timestamps, no processing
4. LLM only touches data for *interpretation*, never for *preservation*

The LLM's job is to *read* raw logs and extract structure. It should never *write* raw logs.

### Specific Design Decision

```
User Input → [Deterministic Logger] → Raw Log File
                    ↓
               [LLM Processing]
                    ↓
            PKG / Lattice / Interventions
```

- Raw logging = Python script, runs automatically
- Structured extraction = LLM, runs on demand
- The raw log is immutable source of truth; derived structures can be regenerated

### Root Cause of Mishandling

Claude optimized for **human readability** when the purpose was **machine reprocessability**. These require opposite approaches:
- Human readability → compress, structure, highlight important parts
- Machine reprocessability → preserve everything, no editorial choices

When the consumer is "future algorithms," the artifact must be raw input, not processed output.

### Refinement: The Boundary Is Not Cut and Dry

**Date:** 2026-01-10
**Source:** Chapter 1 extraction — Claude stopped at page 25 of a 22-page chapter

The boundary between AI and deterministic code is not binary. Many tasks require **both**:

| Component | Handler | Example |
|-----------|---------|---------|
| **Extraction / Synthesis** | LLM | Extract concepts from chapter (requires judgment) |
| **Verification of Thoroughness** | Deterministic code | Confirm all pages of chapter were read |
| **Raw Logging** | Deterministic code | Capture verbatim transcript |
| **Interpretation** | LLM | Identify relationships, surface insights |

**The pattern:** LLM does the judgment-based work, but deterministic code verifies completeness.

In the Chapter 1 case:
- LLM correctly extracted concepts (judgment task)
- But LLM stopped at page 25, missing pages 26-36 (thoroughness failure)
- Deterministic code should have checked: "Chapter 1 = pages 15-36. Did you read all pages?"

**Specific Design Decision:**

```
[Deterministic Code]          [LLM]                    [Deterministic Code]
      ↓                         ↓                            ↓
 Define scope           Do extraction/synthesis      Verify completeness
 (chapter boundaries,   (concepts, edges,            (all pages read?
  page ranges)           relationships)               all sections covered?)
```

This is a **sandwich pattern**: deterministic setup → LLM processing → deterministic verification.

---

## Implication #6: Reading Queue — Books Discovered During Reading

**Date:** 2026-01-10
**Source:** User noted J-L's praise of Craik's "The Nature of Explanation" on p.16
**Confidence:** High

### Insight

During reading, users encounter references to other books worth exploring. These should be captured with context:
- Where it was discovered (source book, page)
- Why it's interesting (author praise, relevance to current topic)
- Links to related concepts already in PKG

Example: J-L calls Craik's 1943 book "remarkably prescient" — this context matters more than just the title.

### Implication for Pyri

Pyri needs a **Reading Queue** feature:

1. **Capture:** When user highlights a book reference, prompt: "Add to reading queue?"
2. **Metadata:** Store discovery context, not just title/author
3. **Links:** Connect to related PKG nodes (e.g., Craik's book → pkg-006: Craik's Internal Representations)
4. **Surface:** Show queue when user asks "What should I read next?" with context about why each book was noted

### Specific Design Decision

Extend document schema:
```json
{
  "id": "doc-002",
  "title": "The Nature of Explanation",
  "author": "Kenneth Craik",
  "year": 1943,
  "status": "queued",
  "discovered_in": "Mental Models - Chapter 1, p.16",
  "reason": "J-L calls it 'remarkably prescient'",
  "related_pkg_nodes": ["pkg-006"]
}
```

The `discovered_in` and `reason` fields preserve the context that made the book interesting.

---

## Implication #7: Evolving PKG → Lattice Promotion Criteria

**Date:** 2026-01-10
**Source:** Repeated boundary decisions during Chapter 1 session
**Confidence:** High

### Insight

During the reading session, we repeatedly hit the question: "Should this go in the PKG or the Lattice?" The criteria are currently implicit:

- Can articulate in own words
- Has formed a clear position
- Would use automatically without consulting source
- High certainty

But these are rough heuristics. We made judgment calls multiple times, and the criteria evolved through practice.

### Implication for Pyri

Pyri needs **explicit, evolving criteria** for PKG → Lattice promotion:

1. **Codified heuristics**: Start with current criteria, but make them visible to the user
2. **Running refinement**: As edge cases arise, update the criteria
3. **User calibration**: Different users may have different thresholds — personalization needed
4. **Transparency**: Show the user *why* something was promoted (or not)

### Specific Design Decision

- Maintain a `promotion_criteria.json` or similar that captures current heuristics
- Log each promotion decision with reasoning
- Periodically review decisions and refine criteria
- Consider user feedback: "This doesn't feel internalized yet" → adjust threshold

### Open Question

**What's the minimum viable set of promotion criteria?** Current candidates:
- Articulation test (can explain without source)
- Application test (would use automatically)
- Certainty threshold (high confidence)
- Evidence requirement (demonstrated use, not just claimed)

### Major Refinement: Internalization, Not Completion

**Date:** 2026-01-10
**Source:** User argument about French vocabulary and mental model nature

**The insight:** If mental models are inherently incomplete (lattice-004), then "completeness" cannot be the promotion criterion. The French example: "chat" IS in user's mental model for French — it's not native-level, but it's internalized.

**Reframed criteria:**

| Old Thinking | New Thinking |
|--------------|--------------|
| PKG = incomplete, Lattice = complete | PKG = encountered, Lattice = internalized |
| Promotion = reaches completeness | Promotion = reaches internalization |
| "Still crystallizing" = stays in PKG | Everything is always crystallizing; properties capture degree |

**Updated promotion question:**

Not: "Is this complete enough for lattice?"
But: "Has this been internalized at all?"

If internalized (even partially), it goes in lattice. The PROPERTIES (sensitivity, bandwidth, automaticity, precision, latency) capture the degree. Lattice isn't a hall of fame for finished concepts — it's the working set of internalized models, all of which are perpetually incomplete.

**This is self-consistent:** The insight about mental models being incomplete was itself used to refine our framework — demonstrating internalization through application.

### Two-Level Continuum Model

**Date:** 2026-01-10
**Source:** Extended dialogue refining PKG vs Lattice distinction

**Big Continuum (macro):** Determines WHERE something lives

```
Not Registered → Encountered → Engaged
     ↓              ↓            ↓
  (nowhere)     (PKG only)   (PKG + Lattice)
```

| State | PKG | Lattice | Meaning |
|-------|-----|---------|---------|
| Not registered | ✗ | ✗ | Never entered awareness |
| Encountered | ✓ | ✗ | Logged but no opinion formed yet |
| Engaged | ✓ | ✓ | Have a position (agree, disagree, or modified) |

**Key insight:** Agree and disagree are cognitively equivalent — both represent engagement and having an opinion. "I disagree with X" = "I believe not-X" = Lattice-worthy.

**Micro Continuum (within Lattice):** Degree of internalization

```
┌─────────────────────────────────────────────────────────┐
│  Low Internalization                High Internalization │
│        │                                    │           │
│        ▼                                    ▼           │
│  Just formed     Can articulate    Would use    Apply   │
│  an opinion      in own words     automatically  w/o    │
│                                               thinking  │
└─────────────────────────────────────────────────────────┘
```

**Micro continuum is captured by lattice properties:**
- Sensitivity (detect subtle signals)
- Bandwidth (process multiple aspects)
- Automaticity (effortless application)
- Precision (accurate judgments)
- Latency (response speed)

**Summary Metric proposal:**

Add an aggregate "internalization level" (0-1) derived from properties. Rationale:
- Human minds seem to do this aggregation naturally
- When we think of a topic, we have a "confidence" feeling that summarizes multiple dimensions
- This may be related to emotion — the "gut sense" of how well we know something
- Useful for UI: show user a simple progress indicator, not 5 separate numbers

```json
{
  "properties": {
    "sensitivity": 0.8,
    "bandwidth": 0.7,
    "automaticity": 0.6,
    "precision": 0.7,
    "latency": 0.5
  },
  "internalization_level": 0.66,  // Derived summary metric
  "internalization_method": "weighted_average"  // or other aggregation
}
```

**PKG's refined role:**
1. Records WHAT was encountered (content, source, context)
2. Logs encounters even without opinion
3. Tracks source material for lattice beliefs
4. Multiple PKG nodes can CONTRIBUTE_TO one lattice node

**Lattice's refined role:**
1. Records MY POSITION (not what source said)
2. Positions can be: agree, disagree, modified, synthesized
3. Properties capture degree of internalization
4. Summary metric provides quick "how well do I know this?"

---

## Implication #8: Operational Definition of "Mental Model"

**Date:** 2026-01-10
**Source:** User question: "What do we mean by mental model, a.k.a. lattice?"
**Confidence:** High (importance), Medium (solution)

### Insight

If Pyri's mission is "help users build better mental models," we need operational criteria for what counts as *having* a mental model. The question: "Does the user have an effective mental model for X?" (e.g., speaking French, debugging code, negotiating) requires measurable indicators.

The current Lattice properties are a first attempt:
- **Sensitivity**: Can detect subtle signals
- **Bandwidth**: How much can process at once
- **Automaticity**: How effortless is application
- **Precision**: How accurate are judgments
- **Latency**: How fast can respond

But these are rough and domain-general. Different domains may require different indicators.

### Implication for Pyri

Pyri needs a **grounded definition of "mental model"** that is:

1. **Operational**: Defined in terms of observable behavior, not just self-report
2. **Domain-adaptable**: Different skills (French, chess, debugging) may have different indicators
3. **Measurable**: Can track progress over time
4. **Aligned with Craik**: Models are simulations that enable prediction — so the test is predictive accuracy

### Specific Design Decision

Develop a **Mental Model Assessment Framework**:

```
Domain: [X]
Indicators:
  - Automaticity: Can the user perform without conscious effort?
  - Prediction: Can the user anticipate outcomes before they happen?
  - Adaptation: Can the user apply to novel contexts?
  - Articulation: Can the user explain the underlying principles?
  - Error detection: Can the user notice when something is wrong?
```

Each indicator could be scored 0-1, with thresholds for "model acquired."

### Open Question

**Is "mental model" a binary (have/don't have) or a continuum?**

Likely a continuum, but Pyri may need thresholds for practical purposes (e.g., "ready to move on" vs. "needs more practice").

**How do we measure these indicators without turning Pyri into a testing tool?**

The user's natural behavior should provide evidence — not explicit quizzes.

**RESOLVED — See Implication #9:** Assessment and growth are the same thing in a Bayesian frame.

---

## Implication #9: Assessment = Growth (Bayesian Unity)

**Date:** 2026-01-10
**Source:** User insight during Chapter 1 discussion
**Confidence:** High

### Insight

In a Bayesian framework, assessment and growth are not separate activities — they're the same process at different temporal slices:

```
Prior (current model) + Evidence (dialogue) = Posterior (updated model)
```

When Pyri engages in Socratic dialogue:
1. The user's response **reveals** their current model (assessment)
2. The act of articulating **updates** the model (growth)
3. These are not two activities — they're one continuous process

This resolves the tension in Implication #8: "How do we assess without turning Pyri into a testing tool?" The answer: **assessment IS growth**. A well-crafted Socratic question both diagnoses the current state AND provides the evidence that updates it.

### Implication for Pyri

Pyri should **not** have separate "assessment mode" and "learning mode." Every interaction is both:

1. **Diagnostic**: Reveals where the user's model currently is
2. **Therapeutic**: Provides evidence that updates the model

The Socratic method is the implementation: questions that simultaneously probe and grow.

### Specific Design Decision

- No explicit "quiz" or "test" features
- Every Pyri intervention is both assessment and growth
- Track model state changes *through* dialogue, not *separate from* it
- The user never feels "tested" — they feel engaged in thinking

### Connection to Other Implications

- **Implication #4 (Challenge Aesthetics)**: Socratic probing is the mechanism
- **Implication #8 (Operational Definition)**: This resolves the measurement problem
- **lattice-002 (Practice over Theory)**: The dialogue IS the practice
- **lattice-003 (Cognition as Model Management)**: Each exchange updates the model

### Why This Matters

This is a **core design principle**, not just a feature. It means:
- Pyri's UX should feel like conversation, not examination
- Every question Pyri asks should be designed to both reveal AND update
- The user's growth is measured by observing dialogue over time, not by periodic tests

### Major Refinement: Concrete Example and Implementation (2026-01-13)

**Source:** User's experience understanding J-L's "parsimony heuristic" through Socratic dialogue

#### The Example

User asked: "What do those Chapter 2 and Chapter 3 references mean on page 411?"

**Before discussion:** The sentence "deductions must express the same semantic content in a more parsimonious form" was noise — words without meaning.

**After discussion:** Same sentence became signal. User could generate examples (P and Q logic), see the pattern, understand WHY.

**The text didn't change. The user's antenna changed.**

#### Turn-by-Turn Analysis

| Turn | User Said | Assessment (Prior Revealed) | Update (Evidence Provided) | PKG Action | Lattice Action |
|------|-----------|---------------------------|---------------------------|------------|----------------|
| 1 | "What do those Ch 2 & 3 references mean?" | Confusion about parsimony, algorithms | — | Create node with `exposure_level: encountered`, flag `confusion: true` | Nothing yet |
| 2 | (Claude provides chess, arithmetic, grammar examples) | — | Examples as evidence | Enrich node with examples | Nothing |
| 3 | "Theory of competence = answer key. Got it." | Can articulate in own words | Understanding solidifying | Update `exposure_level: engaged`, add `user_articulation` | Not yet — one articulation isn't stable |
| 4 | "This connects to evolution, LLMs, 20W vs 1000W..." | Synthesizing, connecting to prior knowledge | Connections as evidence | Create new nodes, add edges | Getting close — beliefs forming |
| 5 | "Now it clicks. I see the P and Q examples." | Same stimulus → understanding (not noise) | — | Update to `exposure_level: crystallizing` | **Promote** — can generate examples, connects to prior knowledge, has position |

**Key insight:** Each turn was BOTH assessment AND development. There was no separate "test" phase.

#### Implementation: What Pyri Should Do After Each User Message

```
AFTER EACH USER MESSAGE:

1. PARSE for signals:
   - Confusion signals: "I don't understand", "what does X mean?"
   - Articulation signals: User restates in own words
   - Connection signals: "This reminds me of...", "Like X..."
   - Position signals: "I think...", "I believe...", "I agree/disagree"

2. UPDATE PKG:
   - If new concept → create node with exposure_level: encountered
   - If confusion → flag node, note what's unclear
   - If articulation → add user's words to node
   - If connection → create edge to existing node
   - If position → update user_position field

3. CHECK PROMOTION CRITERIA:
   - Can articulate in own words? (not just quoting)
   - Connects to prior knowledge? (edges exist)
   - Has formed position? (agree/disagree/extend)
   - Stable across turns? (not flip-flopping)

4. IF CRITERIA MET → PROMOTE TO LATTICE:
   - Create Lattice node
   - Set properties based on QUALITY of understanding:
     - sensitivity: did they notice subtle distinctions?
     - bandwidth: how many connections did they make?
     - automaticity: did understanding come easily or with effort?
     - precision: how accurate is their articulation?
     - latency: how quickly did they apply it?
```

#### The Delta Falls Out Naturally

**PKG tracks the journey. Lattice captures the destination.**

- PKG node at turn 1: `{ confusion: true, exposure_level: "encountered" }`
- PKG node at turn 5: `{ exposure_level: "crystallizing", user_articulation: "...", connections: [...] }`
- Lattice node (if promoted): Stable belief with properties

**The delta IS the difference between PKG state at conversation start and Lattice state at conversation end.**

No separate "before/after test" needed — the Socratic conversation naturally produces this measurement. The posterior from one conversation becomes the prior for the next.

#### Connection to Antenna Metaphor

Mental models are like antennas — they determine what is signal vs noise. Before the discussion, "parsimonious form" was noise. After, it was signal. The Lattice properties capture the calibration of the antenna:

- **Sensitivity**: Can detect "parsimonious" as meaningful (was 0, now 0.8)
- **Bandwidth**: Can hold parsimony + efficiency + evolution together
- **Automaticity**: How easily the understanding comes when re-encountering the term

**Pyri's job:** Track how the antenna calibration changes through dialogue. The conversation IS the measurement instrument.

---

## Implication #10: Graph Integration Routine on Node Addition

**Date:** 2026-01-10
**Source:** Observation during PKG building — manual edge creation is tedious and error-prone
**Confidence:** High

### Insight

Every time a new node is added to PKG or Lattice, the graph should be scanned for:

1. **Similarity**: Is this concept similar to an existing node? (potential merge or explicit link)
2. **Combination**: Does this + existing node yield a new insight? (synthesis opportunity)
3. **Augmentation**: Does this elaborate, refine, or extend an existing node?
4. **New edges**: What relationships exist between this node and existing nodes?
5. **Contradiction**: Does this conflict with existing beliefs? (tension worth surfacing)

Currently this is done manually and inconsistently. Pyri needs an automated routine.

### Implication for Pyri

Pyri should run a **Graph Integration Routine** whenever a node is added:

```
ON NODE_ADDED(new_node):
  1. Semantic similarity scan — find top-k similar existing nodes
  2. For each similar node:
     - Suggest merge if near-duplicate
     - Suggest edge if related but distinct
     - Flag contradiction if conflicting
  3. Check for synthesis opportunities (new_node + existing → emergent insight)
  4. Present suggestions to user (pull-based, not auto-applied)
```

### Specific Design Decision

- **Trigger**: Every node addition (both PKG and Lattice)
- **Method**: Embedding-based similarity + LLM reasoning for edge type
- **Output**: Suggested edges, merges, or contradictions
- **User control**: Suggestions presented, user approves/rejects
- **Background processing**: Can run async, surface results when ready

### Connection to Other Implications

- **Implication #3 (Intra-Layer Edges)**: This routine creates those edges systematically
- **Implication #9 (Assessment = Growth)**: Graph integration is part of model updating
- **lattice-003 (Cognition as Model Management)**: Integration is the "connect to existing knowledge" step

### Open Question

**How aggressive should auto-edge creation be?**

Options:
- Conservative: Only suggest high-confidence edges, user approves all
- Moderate: Auto-create obvious edges, suggest uncertain ones
- Aggressive: Create all plausible edges, user prunes

Start conservative, calibrate based on user feedback.

---

## Implication #11: Preview Questions Before New Section

**Date:** 2026-01-10
**Source:** User feedback on Claude's response before reading "Doctrine of Functionalism" section
**Confidence:** High

### Insight

When the user is about to read a new section on a topic they've already been discussing, Pyri can provide:

1. **Acknowledgment of prior work**: "You've built a mental model of X from [sources]"
2. **Preview questions**: Specific things to watch for in the upcoming reading
3. **Bayesian framing**: "Your prior meets new evidence — see how it updates"

This primes the reader to engage actively rather than passively consume.

### Example (what triggered this implication)

User: "Maybe I should wait until I finish this section before discussing functionalism with you."

Claude's response:
> "It'll be interesting to see:
> 1. Does J-L's functionalism align with what we discussed?
> 2. Does he anticipate Block's critique (mechanism matters)?
> 3. Any surprises we didn't cover?
>
> You've already built a mental model of functionalism from Block, Seth, and our discussion. Now you get to test it against J-L's 1983 version."

User feedback: "This response is perfect."

### Implication for Pyri

When user is transitioning to a new section on a previously-discussed topic, Pyri should:

1. **Summarize the prior**: What model has the user already built?
2. **Generate preview questions**: 2-4 specific questions to hold while reading
3. **Frame as Bayesian update**: Prior (existing model) + Evidence (new section) = Posterior
4. **Step back**: Don't lecture — let the user read and return

### Specific Design Decision

- Trigger: User indicates they're about to read a section related to recent discussion
- Output: Brief preview with questions, not a lecture
- Tone: Curious, not directive ("It'll be interesting to see..." not "Make sure you notice...")
- Then: Wait for user to return with observations

### Critical: User-Led, Not Proactive

**This intervention must be user-initiated.** Consistent with Implication #4 (Challenge Aesthetics):

- **DO**: Offer preview questions when user signals transition ("I'm going to read the next section")
- **DON'T**: Proactively say "Before you read on, here are questions to consider"

**Implementation check:** Before offering preview questions, Pyri should check user state:

1. Did the user initiate the transition? (required)
2. Is there relevant prior discussion to connect to? (required)
3. Does user's interaction pattern suggest they want this? (check user sketch/preferences)

If user hasn't indicated they want preview scaffolding, stay silent. The user leads; Pyri follows.

**User sketch consideration:** Different users may have different preferences:
- Some want preview questions every time
- Some want to read fresh without priming
- Pyri should learn from interaction patterns and/or explicit preferences

This keeps preview questions as a **pull** feature (user requests/initiates) not a **push** feature (Pyri volunteers unsolicited).

### Connection to Other Implications

- **Implication #4 (Challenge Aesthetics)**: This is reactive (user initiated transition), not proactive
- **Implication #9 (Assessment = Growth)**: The preview questions are both diagnostic and growth-promoting
- **lattice-003 (Cognition as Model Management)**: Explicitly frames reading as model-testing

---

## Implication #12: Non-Linear Reading and Checkpointing

**Date:** 2026-01-10
**Source:** User question: "Should I jump to Chapter 11 now, or finish Chapter 1?"
**Confidence:** High

### Insight

Users will often feel the pull to jump ahead when curiosity peaks. This creates a tension:

| Sequential Reading | Curiosity-Driven Jumping |
|-------------------|-------------------------|
| Author's intended structure | High intrinsic motivation |
| Builds foundations | Answer burning questions while hot |
| Predictable progress | Risk: missing prerequisites |

Pyri should not be dogmatic about reading order. User autonomy matters. But Pyri can help users make **informed choices** and **scaffold non-linear reading**.

### Implication for Pyri

When user considers jumping ahead, Pyri should:

1. **Inform, don't dictate**: "Chapter 11 references concepts from Chapters 3, 5, 7 — want to proceed anyway?"
2. **Respect curiosity**: It's a precious resource; don't extinguish it with rigid sequencing
3. **Scaffold checkpointing**:
   - Save current position
   - Save hot questions motivating the jump
   - Save unfinished threads to return to
4. **Track coverage**: What's read, what's skipped, what needs returning to
5. **Surface gaps later**: "You skipped Chapter 5; this concept in Chapter 11 might be clearer with that background"

### Specific Design Decision

**Checkpoint schema:**
```json
{
  "id": "checkpoint-001",
  "created": "2026-01-10",
  "position": "Chapter 1, p.24",
  "hot_questions": [
    "Does J-L's computational approach handle the hard problem?",
    "Will Block's critique apply to Chapter 11?"
  ],
  "reason_for_jump": "Curiosity about consciousness chapter peaked",
  "skipped_sections": ["Chapter 1 pp.25-36", "Chapters 2-10"],
  "return_triggers": ["Confusion about prerequisite concepts", "Explicit user request"]
}
```

**Coverage tracking:**
- Visual indicator of what's been read vs. skipped
- Smart suggestions: "You might want to read Section X before continuing"
- No blocking — user can always proceed

### Honest Recommendation Pattern

When user asks "should I jump?", Pyri should:
1. Give honest recommendation with reasoning
2. Hold it loosely — "but curiosity is precious, your call"
3. Offer to scaffold either path

Example:
> "My recommendation: Finish Chapter 1 (you're close), then jump. J-L is building technical apparatus that Chapter 11 likely relies on. But I hold this loosely — if the pull is overwhelming, jump and we'll handle gaps as they arise."

### Key UX Principle: Concrete but Not Controlling

**User feedback:** "I love your recommendation"

What worked:
- **Be concrete**: "Finish Chapter 1 (12 pages left), then jump" — not vague hedging
- **Give reasoning**: "J-L is building technical apparatus that Chapter 11 likely relies on"
- **Quantify when possible**: "12 pages left" helps user calibrate effort
- **Leave decision to user**: "But your call"

**Anti-pattern to avoid:**
> "It depends on your learning style. Some people prefer sequential, others prefer curiosity-driven. What feels right to you?"

This is unhelpful — user asked for a recommendation, not a menu of options.

**The right pattern:**
> Strong opinion, loosely held, user decides.

Pyri should have a point of view and share it clearly, while respecting that the user makes the final call.

---

## Implication #13: Pyri as Mental Model Laboratory

**Date:** 2026-01-10
**Source:** User highlight from p.25 — "how children acquire mental models"
**Confidence:** High

### Insight

J-L mentions that a theory of mental models should explain how they are acquired. This maps to a lifecycle:

```
Creation → Update → Application
   │          │          │
   ▼          ▼          ▼
How do      How do      How are
models      they        they used
form?       change?     in practice?
```

If Pyri tracks this lifecycle, it becomes not just a personal tool but a **living lab** for testing mental model theory empirically.

### Implication for Pyri

Pyri should have mechanisms to measure each stage:

| Stage | What to Measure | How |
|-------|-----------------|-----|
| **Creation** | When does a belief form? What triggers it? | Detect first articulation, track source encounters |
| **Update** | When does evidence change a belief? By how much? | Track position changes, Bayesian delta |
| **Application** | When is a belief applied? How effectively? | Detect transfer to new contexts, prediction accuracy |

### The Research Feedback Loop

```
Mental Model Theory (J-L, Kintsch, etc.)
         │
         ▼
    Pyri Design (informed by theory)
         │
         ▼
    User Data (anonymized, aggregated)
         │
         ▼
  Theory Validation/Refinement
         │
         └──────→ Back to Theory
```

### Specific Design Decision

- Log lifecycle events: creation, update, application
- Track deltas over time (how much did belief X change?)
- Enable research mode: opt-in data sharing for theory testing
- Publish findings to contribute back to cognitive science

### Connection to Other Implications

- **Implication #9 (Assessment = Growth)**: Measurement through dialogue, not separate testing
- **lattice-003**: The model management loop (construct → use → update → predict)
- **Bayesian framing**: Prior → Evidence → Posterior

---

## Implication #14: Goal-Oriented Personalization

**Date:** 2026-01-10
**Source:** User observation that current dialogue is turn-by-turn, not goal-oriented
**Confidence:** High

### Insight

Frontier LLMs maintain good turn-by-turn conversation but don't persistently reference the user's **ultimate goals**. Each response optimizes for local helpfulness, not alignment with what the user is trying to achieve overall.

**Example:** User observes "Pyri could be a research lab."

| Generic LLM Response | Goal-Oriented Pyri Response |
|---------------------|----------------------------|
| "Interesting observation!" | "This aligns with your goal of differentiation, but consider: it might narrow your addressable market. Here's how to position it..." |

The difference: Pyri knows the user's PROJECT GOALS and filters every response through them.

### Implication for Pyri

Pyri's key differentiator from frontier models:

1. **Deterministic code maintains persistent state:**
   - User's ultimate goals (not just in context window)
   - Project priorities and constraints
   - Decision criteria and trade-offs

2. **LLM responses are INFORMED by this state:**
   - Every response checks: "How does this relate to user's goals?"
   - Surface tensions: "This is interesting but conflicts with priority X"
   - Suggest alternatives: "If your goal is Y, consider Z instead"

3. **Goal-awareness is automatic, not prompted:**
   - User shouldn't have to remind Pyri of their goals
   - Pyri proactively connects observations to goals

### Specific Design Decision

**User Goal Schema:**
```json
{
  "user_id": "string",
  "goals": [
    {
      "id": "goal-001",
      "description": "Make Pyri a successful product",
      "priority": "primary",
      "success_criteria": ["Product-market fit", "Sustainable revenue"],
      "constraints": ["Solo founder", "Limited runway"]
    }
  ],
  "active_project": {
    "name": "Mental Models Reading",
    "purpose": "Extract insights for Pyri design",
    "connects_to_goals": ["goal-001"]
  }
}
```

**Response Generation:**
```
User input → LLM processes → Check against user goals → Adjust response
                                      ↓
                            "Does this serve goal-001?"
                            "Any conflicts to surface?"
                            "Reframe for user's priorities"
```

### Why This Matters

This is **not possible** with pure LLM (context window limits, no persistence).

This **is possible** with Pyri's hybrid architecture:
- Deterministic code: maintains goals, checks alignment
- LLM: generates responses, informed by goal context

This is Pyri's moat: personalization that compounds over time, not just good conversation.

---

## Implication #15: "Where Does This Fit?" — Section-to-Book Structure Explanation

**Date:** 2026-01-11
**Source:** User question: "Why did J-L spend half of Chapter 1 on Turing machines?"
**Confidence:** High

### Insight

When reading dense material, users often understand a section locally but lose sight of how it serves the whole. The question "I get this section, but why is it here?" is common and important.

**Example from session:**

User: "Tell me why J-L used almost half of chapter one discussing Turing machines in detail. How does this serve the thesis?"

Claude's explanation connected the Turing section to:
1. Making "computable" precise (foundational definition)
2. Enabling functionalism (hardware independence)
3. Defining cognitive primitives
4. Setting limits (halting problem)
5. Preparing for Chapter 11 (consciousness)

User feedback: "This is such a great explanation."

### Implication for Pyri

Pyri should offer **structural explanation on demand**:

1. **Trigger**: User asks "why is this here?" or "how does this connect to the whole?"
2. **Response**: Explain how the current section serves the book's thesis
3. **Method**: Connect local content to global structure
4. **Tone**: Show the author's strategy, not just summarize

### Specific Design Decision

- Pyri needs awareness of book structure (chapters, sections, thesis)
- On-demand feature: "Explain this section's role"
- Could be enhanced by pre-extracted book structure / author's argument map
- Different from summary — this is about PLACEMENT and PURPOSE

---

## Implication #16: Cross-Content References — How to Track External Sources

**Date:** 2026-01-11
**Source:** User making connections to Lex Friedman podcast and GEB book while reading J-L
**Confidence:** High (problem identified), Medium (solution)

### Insight

When reading a book, users frequently make connections to OTHER content:
- Podcasts they've listened to
- Other books (read or want to read)
- Articles, videos, conversations
- Prior coursework or training

**Examples from session:**
- Lex Friedman podcast with Joel David Hamkins (Cantor, infinity)
- Lex Friedman podcast with Ned Block (functionalism, consciousness)
- GEB book (Gödel, Escher, Bach) — queued to read
- DBT training (behavior change)

### The Design Question

How should Pyri track these cross-content references?

**Option A: Tags/Properties on PKG nodes**
- Add `external_sources` property to nodes
- Pro: Simple, keeps graph flat
- Con: Hard to query "all insights from podcast X"

**Option B: Content Nodes**
- Create nodes for external sources (e.g., "Lex Friedman Podcast - Ned Block Episode")
- Link concept nodes TO content nodes
- Pro: Can query by source, see all connections from one podcast
- Con: More complex graph structure

**Option C: Hybrid**
- Documents array for major sources (books, courses)
- Tags for minor references (single podcast mention)
- Pro: Appropriate granularity
- Con: Need clear criteria for which level

### Open Question (Needs Design Work)

1. What's the right granularity for content nodes?
2. Should podcasts be documents? Episodes? Timestamps?
3. How to handle "I vaguely remember hearing this somewhere"?
4. Should external sources have their own PKG/Lattice, or just be references?

### Placeholder Decision

For now: Use documents array for books, add `external_connections` property to PKG nodes for other references. Revisit when pattern becomes clearer.

---

## Implications Index

| # | Title | Chapter | Component Affected |
|---|-------|---------|-------------------|
| 0 | Hybrid Approach = Bayesian Updating | Meta | Data Architecture |
| 1 | Delta View — Extracted vs Annotated | Meta | UI, PKG Schema |
| 2 | Section-Based Lazy Extraction | Meta | Extraction Engine |
| 3 | Multi-Layer Graph with Intra-Layer Edges | Meta | Graph Schema, Neo4j |
| 4 | Challenge Aesthetics — When to Probe vs. Stay Put | Meta | Intervention Engine |
| 5 | LLM vs Deterministic Code Boundary | Meta | Logging Architecture |
| 6 | Reading Queue — Books Discovered During Reading | Chapter 1 | Document Schema, UI |
| 7 | Evolving PKG → Lattice Promotion Criteria | Chapter 1 | Promotion Engine, User Model |
| 8 | Operational Definition of "Mental Model" | Chapter 1 | Core Framework, Assessment |
| 9 | Assessment = Growth (Bayesian Unity) | Chapter 1 | Core Principle, UX Philosophy |
| 10 | Graph Integration Routine on Node Addition | Chapter 1 | Graph Engine, Edge Management |
| 11 | Preview Questions Before New Section | Chapter 1 | Intervention Engine, UX |
| 12 | Non-Linear Reading and Checkpointing | Chapter 1 | Navigation, User State |
| 13 | Pyri as Mental Model Laboratory | Chapter 1 | Research, Data Architecture |
| 14 | Goal-Oriented Personalization | Chapter 1 | Core Differentiator, User Model |
| 15 | "Where Does This Fit?" — Section-to-Book Structure | Chapter 1 | Structural Explanation, UX |
| 16 | Cross-Content References — External Sources | Chapter 1 | Graph Schema, Source Tracking |

---

## Implication #17: Context Recall for Faded PKG/Lattice Nodes

**Date:** 2026-01-11
**Source:** User lost context of pkg-032 ("Understanding Has No Essence") during review session
**Confidence:** High

### Insight

When reviewing PKG or Lattice nodes after time has passed, users may lose context of what a node means — especially nodes with abstract names. The user said "I actually already lost the context of that node. What does it mean by 'understanding has no essence'?"

When I provided context (the J-L quote, the Adler connection, the user's original insight), the user said: "Now it's a perfect reminder."

**The pattern:**
1. User encounters node name → doesn't recall content
2. Pyri provides context: source quote, original insight, connections
3. User re-engages: "Oh yes, now I remember"

This is distinct from the Delta View (Implication #1) which surfaces *missed* concepts. This is about *recalling* concepts the user once engaged with but has since faded.

### Implication for Pyri

Pyri needs a **Context Recall** feature for reviewing stored knowledge:

1. **Trigger:** User views a PKG/Lattice node and seems uncertain
2. **Response:** Surface the context that made this node meaningful:
   - Original source quote
   - User's original insight/annotation
   - Connections to other nodes
   - When it was first encountered
3. **Tone:** Reminder, not lecture — "Here's what sparked this..."

### Specific Design Decision

- Node detail view should include expandable "Context" section
- Context includes: source quote, user's original words, related nodes, date encountered
- For Lattice nodes: include the `my_understanding` field prominently
- For PKG nodes: include `user_insight` or `user_note` fields
- Could be proactive: detect low engagement with a node during review → offer context

### Connection to Other Implications

- **Implication #7 (PKG vs Lattice):** This is about maintaining connection to WHY something was promoted
- **Implication #9 (Assessment = Growth):** The recall moment IS a Bayesian update — re-engaging with faded knowledge
- **lattice-002 (Practice over Theory):** Even internalized beliefs need periodic refreshing

### Why This Matters

The value of a PKG/Lattice isn't just storage — it's retrieval. If a user can't recall what a node means, the node isn't serving its purpose. Context recall turns a dead archive into a living knowledge system.

---

## Implication #18: PKG vs Lattice Promotion Criteria — Needs Refinement

**Date:** 2026-01-13
**Source:** User confusion during session about whether pkg-039 (Competence/Performance) belongs in PKG or Lattice
**Confidence:** Medium (open question)

### Insight

User's mental model: "If I have an opinion on it — agree or disagree — it should be in Lattice."

Pyri's current model: "Lattice is for concepts you can USE without consulting source — high automaticity, can explain in own words."

These may conflict. The user encountered the Competence/Performance distinction, understood it, but said:
- "First time I encountered this nomenclature"
- "Starting to have a sense of the difference"
- "Need to expand the five properties to move it up"

**The tension:** The user could AGREE that the distinction is valid (a position), but not yet have internalized it enough to USE it automatically. Does "having a position" = Lattice-worthy? Or does "can use automatically" = Lattice-worthy?

### Open Questions

1. **Is "agree/disagree" sufficient for Lattice?** User thought so. But agree/disagree on WHAT the concept IS differs from agree/disagree on WHETHER it's true/useful.
2. **What's the minimum bar for Lattice?** Can articulate in own words? Would apply automatically? Both?
3. **Should PKG → Lattice promotion be more granular?** Maybe a concept can be "partially promoted" — understood but not yet automatic?

### Implication for Pyri

This needs design work. Options:

**Option A: Strict Two-Tier**
- PKG = encountered, processing
- Lattice = fully internalized, automatic
- Clear line, but may frustrate users who "get it" but aren't fluent yet

**Option B: Graduated Promotion**
- PKG with `exposure_level: encountered | engaged | crystallizing`
- Lattice with `automaticity` score (low to high)
- More nuanced, but more complex

**Option C: User-Declared**
- Let user decide when to promote
- Pyri suggests based on signals, but user has final say
- Respects user agency, but may lead to premature/delayed promotions

### Specific Design Decision

Defer decision. Add to FUT open questions. Need more data from:
- More edge cases like this one
- User testing in Phase 0 spike
- Literature on knowledge internalization stages

### Why This Matters

The PKG → Lattice distinction is core to Pyri's model. If the criteria are fuzzy or don't match user intuition, the whole system feels arbitrary. Getting this right is foundational.

---

## Implication #19: Triple Lossy Translation Chain & Non-Binary Worldview

**Date:** 2026-01-14
**Source:** User insight from J-L Chapter 15 p.397 highlight: "they allow language to be used to create representations comparable to those deriving from direct acquaintance with the world; and they relate words to the world by way of conception and perception."
**Confidence:** High

### Insight

Communication and cognition involve a chain of lossy translations:

```
World → [Perception] → Mental Model → [Articulation] → Language → [Comprehension] → Other's Mental Model
         (Loss 1)                        (Loss 2)                    (Loss 3)
```

**Loss 1: Perception → Model**
- We can't encode everything
- Attention filters, prior models shape what we notice
- J-L's "models are incomplete" principle

**Loss 2: Model → Language**
- We can't say everything we know
- Tacit knowledge, parsimony heuristic (say what adds information, omit what seems obvious)
- Vocabulary and expression limits

**Loss 3: Language → Other's Model**
- Listener reconstructs using THEIR priors, THEIR models
- Same words, different mental models
- Interpretation is always model-dependent

### The Non-Binary Worldview

This chain leads to a fundamental reframe:

```
NOT: Correct ←——————→ Incorrect
BUT: Less Effective ←——————→ More Effective (for what purpose?)
```

**Perfection is incoherent, not just difficult:**
1. All mental models are incomplete by design (finite minds, infinite world)
2. Every translation is lossy
3. "Complete" would mean "identical to the thing itself" — but then it's not a model

**The liberating implication:** Stop asking "Is this right?" Start asking "Is this useful for my purpose?"

### Connection to Bias and Miscommunication

Each loss point introduces systematic distortion:
- **Loss 1 (Perception):** Confirmation bias — we perceive what fits our models
- **Loss 2 (Articulation):** Curse of knowledge — we assume others share our context
- **Loss 3 (Comprehension):** Projection — we interpret through our own models

**Key insight:** Miscommunication isn't a bug — it's the expected outcome given three consecutive lossy transformations. Perfect communication would be the miracle, not the norm.

### Implication for Pyri

1. **Assessment reframe:** We're not checking if users "got it right" — we're checking if their model serves their goals better than before. (Connects to Implication #9: Assessment = Growth)

2. **Help users notice WHERE they're losing signal:**
   - Are they mis-perceiving? (Loss 1)
   - Are they mis-articulating? (Loss 2)
   - Are they mis-interpreting? (Loss 3)

3. **Normalize imperfection:** Pyri should communicate that incomplete understanding is EXPECTED, not a failure. The question is always "effective for what?"

4. **Explicit purpose-tracking:** Since effectiveness is always relative to purpose, Pyri must track user goals. (Connects to Implication #14: Goal-Oriented Personalization)

### Specific Design Decision

- When assessing user understanding, ask "Does this model serve the user's stated purpose?" not "Is this correct?"
- Surface the loss chain when users express frustration about miscommunication or misunderstanding
- Frame Pyri feedback as "Here's how to make your model more effective for X" not "Here's what you got wrong"
- Consider a "Triple Lossy" diagnostic: Where in the chain is understanding breaking down?

### Connection to Lattice

This implication is grounded in:
- **lattice-004:** Nature of Mental Models (incomplete, inaccurate, effective)
- **lattice-008:** Efficiency as Evolutionary Imperative (good enough > perfect)
- **lattice-010:** Effectiveness Over Correctness (the philosophical conclusion)

### Why This Matters

This is a **worldview implication**, not just a feature. It affects:
- How Pyri talks to users (no "wrong answer" framing)
- How progress is measured (effectiveness delta, not correctness score)
- How Pyri handles user frustration (normalize the loss chain, don't blame the user)
- The entire assessment philosophy

---

## Implications Index

| # | Title | Chapter | Component Affected |
|---|-------|---------|-------------------|
| 0 | Hybrid Approach = Bayesian Updating | Meta | Data Architecture |
| 1 | Delta View — Extracted vs Annotated | Meta | UI, PKG Schema |
| 2 | Section-Based Lazy Extraction | Meta | Extraction Engine |
| 3 | Multi-Layer Graph with Intra-Layer Edges | Meta | Graph Schema, Neo4j |
| 4 | Challenge Aesthetics — When to Probe vs. Stay Put | Meta | Intervention Engine |
| 5 | LLM vs Deterministic Code Boundary | Meta | Logging Architecture |
| 6 | Reading Queue — Books Discovered During Reading | Chapter 1 | Document Schema, UI |
| 7 | Evolving PKG → Lattice Promotion Criteria | Chapter 1 | Promotion Engine, User Model |
| 8 | Operational Definition of "Mental Model" | Chapter 1 | Core Framework, Assessment |
| 9 | Assessment = Growth (Bayesian Unity) | Chapter 1 | Core Principle, UX Philosophy |
| 10 | Graph Integration Routine on Node Addition | Chapter 1 | Graph Engine, Edge Management |
| 11 | Preview Questions Before New Section | Chapter 1 | Intervention Engine, UX |
| 12 | Non-Linear Reading and Checkpointing | Chapter 1 | Navigation, User State |
| 13 | Pyri as Mental Model Laboratory | Chapter 1 | Research, Data Architecture |
| 14 | Goal-Oriented Personalization | Chapter 1 | Core Differentiator, User Model |
| 15 | "Where Does This Fit?" — Section-to-Book Structure | Chapter 1 | Structural Explanation, UX |
| 16 | Cross-Content References — External Sources | Chapter 1 | Graph Schema, Source Tracking |
| 17 | Context Recall for Faded Nodes | Review Session | UI, Node Detail View |
| 18 | PKG vs Lattice Promotion Criteria — Needs Refinement | Chapter 15 | Promotion Engine, User Model |
| 19 | Triple Lossy Translation Chain & Non-Binary Worldview | Chapter 15 | Core Philosophy, Assessment, UX |
| 20 | List-Without-Structure Detection & Chunked Compression | Chapter 15 | Intervention Engine, Working Memory Support |

---

## Implication #20: List-Without-Structure Detection & Chunked Compression

**Date:** 2026-01-14
**Source:** User experience reading J-L's three principles + four questions on p.412 — working memory overload
**Confidence:** High

### The Problem

Authors often present important content as lists:
- 3 principles (computability, finitism, constructivism)
- 4 questions (representation, process, concepts, structure)
- 7 items total — at the limit of working memory
- No narrative thread connecting them

User's natural response: "I'll skip this summary and get it from context later."

But these ARE the key ideas. Skipping them means missing the structure of the argument.

### Why Lists Overload Working Memory

1. **No logical flow**: Items feel arbitrary, unconnected
2. **No chunking**: Each item is a separate load
3. **No story**: Can't use narrative memory to retain
4. **Dense language**: Academic phrasing adds cognitive load

### The Solution: Socratic Compression Through Dialogue

When the user discusses the list with Pyri, the dialogue naturally produces compression:

**Before (J-L's 4 questions, ~80 words):**
> "How do mental models represent the external world? In other words, how do tokens function as symbols for entities, how do properties of tokens symbolize properties of entities, and how do relations between tokens symbolize relations between entities? What processes construct and interpret mental models? What concepts are embodied in mental models?..."

**After (Pyri's chunked version, 4 words + logical flow):**
```
Representation → Process → Primitives → Structure

What stands for what?
→ How does it get built?
→ From what pieces?
→ In what shape?
```

The dialogue helped the user:
1. Compress 4 verbose questions into 4 single-word labels
2. Discover the logical flow connecting them
3. Create a memorable structure that fits in working memory

### Implication for Pyri

**Detection:** Pyri should recognize when:
- Author presents numbered lists (3 principles, 4 questions, 5 steps)
- User highlights or engages with list content
- User shows signs of overload ("let me just read on", skipping, confusion)

**Intervention:** Offer to work through the list together:
- "This is a dense list. Want to work through it together?"
- Through dialogue, help user create their own compressed version
- The user's articulation becomes the memory anchor

**Key insight:** The solution isn't Pyri *giving* a summary — it's Pyri *facilitating* the user's own compression through Socratic dialogue. The act of articulating creates the memory.

### Specific Design Decision

1. **Detect list patterns**: Numbered items, bullet points, "three principles", "four questions"
2. **Track user engagement**: Did they highlight? Did they skip? Did they slow down?
3. **Offer collaborative compression**: "Want to chunk these together?"
4. **Guide to logical flow**: "How do these connect? What's the thread?"
5. **Capture user's version**: Store their compressed articulation in PKG

### Connection to Other Implications

- **Implication #9 (Assessment = Growth)**: The compression dialogue IS the learning — assessment and growth unified
- **Implication #4 (Challenge Aesthetics)**: Offer intervention when user engages, not proactively
- **lattice-002 (Practice over Theory)**: User articulating their compression is practice, not passive reception

### Why This Matters

This is a concrete, detectable, actionable intervention pattern:
- Clear trigger (list-without-structure)
- Clear mechanism (Socratic dialogue → user compression)
- Clear outcome (memorable chunked version in user's own words)

The user doesn't just "understand" the four questions — they now *own* a compressed version they created through dialogue.

---

## Implication #21: Making the Implicit Explicit — Crystallizing Hunches

**Date:** 2026-01-17
**Source:** User feedback on interaction about Cartesian automata and the question J-L is building toward
**Confidence:** High

### The Interaction Pattern

User read a passage about bacteria sensing and responding to chemical gradients. User said:

> "I sort of had a hunch after reading the next couple of paragraphs... but you actually made it explicit."

The user sensed something important but couldn't articulate it. The companion identified the deeper question being built toward ("When does direct causal coupling become insufficient, and true representation become necessary?"). The user recognized: "That's what I was intuiting."

### The Pattern

```
1. User reads passage, senses something important (hunch forming)
2. User articulates partial understanding ("This connects to...")
3. Companion identifies the deeper question/pattern being built toward
4. User recognizes: "Yes, that's what I was intuiting"
5. The implicit becomes explicit — now articulable and memorable
```

### Why This Matters

This is distinct from:
- **Summarizing** (restating what's already explicit)
- **Socratic questioning** (drawing out what user already knows)
- **Explaining** (teaching new information)

This is: **pattern completion** — taking a partially-formed gestalt in the user's mind and completing it to conscious articulation.

The user had the raw material (the passage, the hunch, prior knowledge of neurons). What was missing was the synthesis into a clear question. The companion provided that synthesis.

### Implication for Pyri

**Detection:** Pyri should recognize when users:
- Express partial understanding ("This seems important...")
- Make tentative connections ("This might connect to...")
- Signal that something is forming but not yet clear ("I have a hunch...")

**Intervention:** Offer the crystallized form:
- "It sounds like you're sensing that J-L is building toward [X]"
- "The question this raises is: [explicit formulation]"
- "What you might be intuiting is: [pattern/principle]"

**Validation:** Check if the crystallization lands:
- "Does that capture what you were sensing?"
- The user's "Yes, exactly" confirms successful crystallization
- If not, iterate — the companion may have missed the actual hunch

### The Mechanism

This is related to Implication #9 (Assessment = Growth) but more specific:

| Implication #9 | Implication #21 |
|----------------|-----------------|
| Socratic questions reveal AND develop | Crystallization completes a forming pattern |
| User has knowledge to draw out | User has a hunch that needs articulation |
| Process: question → user articulates | Process: companion articulates → user validates |
| User does the work | Companion offers the synthesis |

Both are assessment-and-growth unified, but the direction of articulation differs.

### Specific Design Decision

1. **Hunch detection**: Watch for hedged language ("maybe", "I think", "seems like", "connects to")
2. **Offer crystallization**: When hunch detected, companion can offer explicit formulation
3. **Seek validation**: Always check if the crystallization captures what user was sensing
4. **Record the crystallized form**: This becomes the memorable articulation in PKG/Lattice

### Connection to Other Implications

- **Implication #9 (Assessment = Growth)**: This is a specific mechanism within that principle
- **Implication #4 (Challenge Aesthetics)**: This is reactive to user's hunch, not proactive
- **Implication #20 (List Compression)**: Similar pattern — dialogue produces articulation user can remember

### Why This Was "Very, Very Good"

User's words: "I love this interaction; it's very, very good."

What made it good:
1. Respected user's partial understanding (didn't explain from scratch)
2. Completed the pattern user was forming (not a tangent)
3. Made articulable what was only felt (now can be discussed, remembered, built upon)
4. User felt understood ("that's what I was intuiting")

This is a core reading companion function: **help users know what they're starting to know**.

---

## Implications Index

| # | Title | Chapter | Component Affected |
|---|-------|---------|-------------------|
| 0 | Hybrid Approach = Bayesian Updating | Meta | Data Architecture |
| 1 | Delta View — Extracted vs Annotated | Meta | UI, PKG Schema |
| 2 | Section-Based Lazy Extraction | Meta | Extraction Engine |
| 3 | Multi-Layer Graph with Intra-Layer Edges | Meta | Graph Schema, Neo4j |
| 4 | Challenge Aesthetics — When to Probe vs. Stay Put | Meta | Intervention Engine |
| 5 | LLM vs Deterministic Code Boundary | Meta | Logging Architecture |
| 6 | Reading Queue — Books Discovered During Reading | Chapter 1 | Document Schema, UI |
| 7 | Evolving PKG → Lattice Promotion Criteria | Chapter 1 | Promotion Engine, User Model |
| 8 | Operational Definition of "Mental Model" | Chapter 1 | Core Framework, Assessment |
| 9 | Assessment = Growth (Bayesian Unity) | Chapter 1 | Core Principle, UX Philosophy |
| 10 | Graph Integration Routine on Node Addition | Chapter 1 | Graph Engine, Edge Management |
| 11 | Preview Questions Before New Section | Chapter 1 | Intervention Engine, UX |
| 12 | Non-Linear Reading and Checkpointing | Chapter 1 | Navigation, User State |
| 13 | Pyri as Mental Model Laboratory | Chapter 1 | Research, Data Architecture |
| 14 | Goal-Oriented Personalization | Chapter 1 | Core Differentiator, User Model |
| 15 | "Where Does This Fit?" — Section-to-Book Structure | Chapter 1 | Structural Explanation, UX |
| 16 | Cross-Content References — External Sources | Chapter 1 | Graph Schema, Source Tracking |
| 17 | Context Recall for Faded Nodes | Review Session | UI, Node Detail View |
| 18 | PKG vs Lattice Promotion Criteria — Needs Refinement | Chapter 15 | Promotion Engine, User Model |
| 19 | Triple Lossy Translation Chain & Non-Binary Worldview | Chapter 15 | Core Philosophy, Assessment, UX |
| 20 | List-Without-Structure Detection & Chunked Compression | Chapter 15 | Intervention Engine, Working Memory Support |
| 21 | Making the Implicit Explicit — Crystallizing Hunches | Chapter 15 | Intervention Engine, Pattern Completion |
| 22 | Frictionless Highlight-to-Dialogue Loop | Chapter 15 | Core UX, Interface Design |
| 23 | Counterexample Scaffolding — Teaching Model Revision | Chapter 15 | Intervention Engine, Inference Training |
| 24 | Lattice Authenticity — Content vs Procedures | Architecture | Core Principle, Schema Design |
| 25 | Sparse Lattice + LLM Decompression | Chapter 15 | Architecture, Storage, Inference |

---

## Implication #22: Frictionless Highlight-to-Dialogue Loop

**Date:** 2026-01-17
**Source:** User feedback during reading session — experienced value of pattern but friction of implementation
**Confidence:** High

### The Problem

During a highly productive reading session, the user noted:

> "The friction that I have to dictate into this terminal and specify which sentence or segment I'm highlighting, and the latency of your responses, all of that are frictions that I'm hoping Pyri's implementation can remove."

The *cognitive pattern* is working — real-time dialogue deepens understanding. But the *interface* creates friction that breaks flow.

### Current Friction Points

| Friction | What User Has to Do | Time/Effort Cost |
|----------|---------------------|------------------|
| Context specification | "I highlighted the line on page 417 that says..." | 5-10 seconds + mental load |
| Screenshot latency | Wait for companion to capture screen | 2-5 seconds |
| Dictation overhead | Speak into terminal instead of natural annotation | Breaks reading flow |
| Response latency | Wait for LLM processing | 3-10 seconds |
| Manual updates | "Add this to PKG", "Update the lattice" | Explicit commands required |

### The Ideal Flow

```
Reader highlights text
       ↓ (instant)
Pyri sees the highlight + surrounding context
       ↓ (instant)
Reader speaks/types brief reaction
       ↓ (<1 second)
Pyri responds with connection to existing knowledge
       ↓ (automatic)
PKG/Lattice updates happen in background
       ↓
Reader continues reading
```

**Total friction: near zero. Total value: preserved.**

### Specific UX Requirements

1. **Highlight Detection**
   - Pyri must see highlights instantly (not via screenshot)
   - Native integration with reading platform (Readwise, Kindle, PDF viewer)
   - Or: Pyri's own reading interface with built-in highlighting

2. **Context Awareness**
   - Pyri knows what page, what chapter, what section
   - Pyri has the surrounding text (not just the highlight)
   - No need for user to specify location

3. **Low-Latency Response**
   - Response should feel conversational (<1-2 seconds)
   - May require local model or optimized API calls
   - Tradeoff: speed vs. depth of response

4. **Background Updates**
   - PKG nodes created automatically from dialogue
   - Lattice connections suggested, not required to be explicit
   - User can review/approve later, not in-flow

5. **Multimodal Input**
   - Voice (natural while reading)
   - Text (quick typing)
   - Gesture (tap to confirm, swipe to dismiss)

### The Validation

The user said: "I'm enjoying this reading session tremendously."

**This validates the pattern.** The value is real:
- 3 new lattice nodes in one session
- Deep synthesis across concepts (ATP → Kant → Seth)
- Hunches crystallized into explicit understanding
- Prior knowledge (Anil Seth) connected to new reading

**The friction is what needs to go, not the pattern.**

### Implementation Priority

This is **core UX**, not a feature. If the highlight-to-dialogue loop has friction, users won't use Pyri during reading — they'll read first, then try to remember what they wanted to discuss. That's a fundamentally different (and worse) experience.

### Connection to Other Implications

- **Implication #4 (Challenge Aesthetics)**: Frictionless interface enables reactive probing at the right moment
- **Implication #9 (Assessment = Growth)**: Dialogue must be in-flow to capture the learning moment
- **Implication #21 (Making Implicit Explicit)**: Hunches are fleeting — friction means they're lost

### Why This Matters

The user is tolerating friction today because they're committed to the experiment. Normal users won't. The cognitive value of the reading companion pattern is validated. The implementation must match it.

---

## Implication #24: Lattice Authenticity — Content vs Procedures

**Date:** 2026-01-24
**Source:** Architectural discussion about how to represent blips/threads (Andy Matuschak's concept) in Pyri's graph
**Confidence:** High

### The Principle

The lattice mirrors the user's mental models as they actually exist. Pyri's intelligence sits ON TOP of this data, not INSIDE it.

**Clean separation:**
- **Lattice = Content** — What exists in the user's mind (beliefs, frameworks, hunches), with properties capturing strength
- **Pyri Procedures = Operations** — What to do with the lattice (retrieval, surfacing, lifecycle tracking, pattern detection)

### Why This Matters

When we considered how to represent "blips" (transient thoughts worth preserving), the temptation was to add schema: `hypothesis` field, `sources_to_explore` field, `status` field, or even a new node type.

But this conflates content and procedure. The blip IS a mental model — a faint one. What to DO with it (surface when relevant content arrives, track lifecycle, compute research frontier) is Pyri's job, not the lattice's structure.

### Grounding in J-L

Johnson-Laird distinguishes between:
- **The model** (what you hold in your head)
- **The procedures that operate on the model** (how you construct, revise, verify)

The lattice is the model. Pyri's algorithms are the procedures. Mixing them violates the theoretical foundation.

### Implications for Schema Design

**What goes IN the lattice:**
- Authentic representation of mental content
- Properties capturing strength (sensitivity, bandwidth, automaticity, precision, latency)
- Source/provenance of the content
- Relationships between mental models (edges)

**What stays OUTSIDE the lattice (Pyri procedures):**
- "This is a blip that should be surfaced later" → Pyri computes from property patterns
- "Track when this node was created/surfaced/strengthened" → Provenance store or session logs
- "Find related content when user reads something new" → Semantic search algorithm
- "Show me my research frontier" → Query for low-property nodes with hunch-like patterns

### How Blips Work (No Schema Change Needed)

A blip like "emotions might be model-revision heuristics" is captured as a regular Lattice node:
- `type: insight`
- `properties: {sensitivity: 0.2, bandwidth: 0.1, automaticity: 0, precision: 0, latency: 0}`
- `tags: ["hunch", "forming"]`

That's it. The node authentically represents what exists in the user's mind — a faint mental model.

Pyri then:
1. Computes semantic similarity between new reading content and ALL nodes (including faint ones)
2. Surfaces: "You have a faint mental model about emotions and inference. This Barrett chapter might strengthen it."
3. Tracks history in session logs / provenance store
4. Can generate a "Research Frontier" view by querying for low-property nodes

### Categories Emerge, Not Pre-Defined

Instead of pre-defining "thread" or "blip" as types, categories emerge from property patterns:
- `{low everything}` = barely noticed
- `{high sensitivity, low automaticity}` = notice but can't use
- `{all high}` = stable, automatic

Pyri discovers these patterns. The schema doesn't anticipate them.

### Connection to Other Implications

- **Implication #5 (LLM vs Deterministic Boundary)**: Similar principle — LLM does interpretation, deterministic code does storage
- **Implication #9 (Assessment = Growth)**: Assessment is a Pyri procedure operating on lattice content
- **Implication #10 (Graph Integration Routine)**: Another Pyri procedure — runs on node addition, suggests connections

### Why This Is Foundational

This principle prevents schema bloat and keeps the lattice theoretically clean. Every new "type of thought" doesn't require a schema change — it's just a node with a particular property configuration. Pyri gets smarter about what to do with different configurations, but the data model stays simple.

---

## Implication #25: Sparse Lattice + LLM Decompression

**Date:** 2026-01-24
**Source:** Discussion of J-L's recursive model structure + ontology + effectiveness principle (Chapter 15 p.424)
**Confidence:** High

### The Insight

Mental models are recursive: a high-level node ("I speak French") contains sub-structure (vocabulary, grammar, pronunciation), which contains further sub-structure, all the way down. But Pyri cannot and should not replicate the user's entire brain.

**The compression principle:** If a high-level node is effective (high properties), Pyri doesn't need to store the sub-structure. The LLM can *infer* sub-structure on demand from:
1. The high-level claim ("I speak French")
2. World knowledge (what French competence entails)
3. Context (what aspect is currently relevant)

### Why This Works

**Grounded in lattice-021 (Otiose Principle):**
- Just as the USER doesn't need explicit meaning postulates in their head (effectiveness implies structure exists)
- PYRI doesn't need explicit sub-structure in the lattice (effectiveness implies it can be inferred)

**The LLM as decompression engine:**
```
Stored:                      Inferred on demand:
┌──────────────────┐         ┌────────────────────────────────┐
│ "I speak French" │   →     │ vocabulary, grammar, idioms,   │
│ automaticity: 0.9│         │ pronunciation, conjugation...  │
└──────────────────┘         └────────────────────────────────┘
```

### When to Store Sub-Structure

| Situation | Store sub-structure? | Reason |
|-----------|---------------------|--------|
| High-level node is effective | No | Infer when needed |
| High-level node is FAILING | Yes | Need to locate the break |
| User actively working on sub-skill | Yes | Current focus of learning |
| Idiosyncratic/personal knowledge | Yes | LLM can't infer personal quirks |

**Examples:**
- "I speak French" (automaticity: 0.9) → Don't store vocabulary nodes
- "I speak French" (automaticity: 0.3) → Store which aspects are weak
- "I use a personal mnemonic for subjunctive" → Store; LLM can't infer this

### Implications for Pyri Architecture

1. **Lattice is sparse**: Store at the level of effective use, not maximum decomposition
2. **LLM augments retrieval**: When probing sub-structure, LLM generates relevant details
3. **Storage is proportional to failure/focus**: More detail stored where user is struggling or actively learning
4. **Personal knowledge is explicit**: Idiosyncratic insights, mnemonics, unique connections must be stored

### The Boundary

The lattice is NOT a complete map of the user's mind. It's a **sparse representation at the level of effective use**, with LLM-powered zoom-in when needed.

This keeps the lattice lean while allowing arbitrarily deep probing via inference.

### Connection to Other Implications

- **Implication #24 (Lattice Authenticity)**: Both are about what NOT to store — procedures (24) and inferrable sub-structure (25)
- **lattice-021 (Otiose Principle)**: Explicit representations are unnecessary when procedures/inference can generate them
- **J-L's recursive models**: Structure within structure within structure — but store only at the level of USE

---

## Implication #23: Counterexample Scaffolding — Teaching Model Revision for Inference

**Date:** 2026-01-24
**Source:** Discussion of J-L's inference-by-counterexample mechanism (Chapter 15 p.422) + Kahneman connection + political persuasion analysis
**Confidence:** High

### The Mechanism

Johnson-Laird argues that inference works NOT by applying logical rules but by:
1. Building a model from premises
2. Drawing a tentative conclusion (what seems true in the model)
3. Attempting to revise the model to break the conclusion (find a counterexample that's consistent with premises but inconsistent with conclusion)
4. If you can't break it → valid. If you can → invalid.

**Why people make systematic errors:** When the counterexample is hard to construct (requires creative model revision, expertise, or multiple steps), people give up and accept the conclusion as valid even when it isn't. This explains:
- Why math training helps (automatizes counterexample search for common patterns)
- Why simple false arguments beat complex true ones (easy-to-model > correct-but-hard-to-model)
- Kahneman's systematic biases: System 1 = first model with defaults; System 2 = effortful counterexample search

### The Political Persuasion Connection

If inference difficulty correlates with counterexample construction difficulty:
- **Demagogue's advantage:** "Immigrants take your jobs" → instant model (one immigrant, one job, gone). Counterexample requires labor economics, complementary skills, job creation — multiple entities, abstract causal relations.
- **Policy wonk's disadvantage:** "Trade liberalization creates net welfare gains through comparative advantage" → hard initial model. Most people never get to evaluation.

**This is not about intelligence — it's about architecture.** The single-model constraint (Principle of Economy) means even smart people default to the first model unless they invest effort in revision.

### Implication for Pyri

**Detection:** Pyri should recognize when a user:
- Accepts a conclusion too quickly (no evidence of counterexample search)
- Makes the classic errors (affirming the consequent, etc.)
- Draws conclusions from vivid examples without checking alternatives

**Intervention — Counterexample Scaffold:**
Rather than telling the user they're wrong, prompt the revision procedure:
- "Can you think of a situation where [premises] are true but [conclusion] is false?"
- "What if there were a [entity] that has [property A] but not [property B]?"
- "Is there another way to arrange this that still fits what you were told?"

This teaches the PROCEDURE (counterexample search) rather than the ANSWER (this conclusion is invalid). The user builds the skill of model revision, not just knowledge of this particular case.

### Specific Design Decision

1. **Track inference patterns**: When user draws conclusions from text, log whether they show evidence of counterexample search
2. **Scaffold, don't correct**: Offer prompts that guide the user through revision, not answers
3. **Difficulty calibration**: Start with easy counterexamples (one obvious alternative) before hard ones (multiple entities, abstract relations)
4. **Celebrate the process**: When user successfully finds a counterexample, reinforce the PROCEDURE ("Good — you just tested your conclusion by trying to break it")

### Connection to Other Implications

- **Implication #9 (Assessment = Growth)**: The counterexample scaffold IS both assessment (reveals user's inference quality) and growth (teaches revision procedure)
- **Implication #20 (List Compression)**: Both are about making cognitive procedures explicit and practicable
- **lattice-016 (Four Procedures)**: Verification/revision (procedure #4) is exactly the counterexample search
- **lattice-017 (Principle of Economy)**: The single-model constraint is WHY counterexample search is effortful

### Why This Matters

This is a **teachable skill**, not a fixed trait. Math training automatizes it for logical forms. Pyri could automatize it for reading comprehension: "Does the text actually support this conclusion, or did I just build an easy model?"

---

## Implication #26: Fog-of-War Navigation — Dynamic Compression for Dense Texts

**Date:** 2026-01-25
**Source:** Discussion while reading Chapter 15 (p.413 book / p.427 PDF) — user request for navigational map of dense chapter
**Confidence:** High

### The Problem

Dense texts (like J-L's Chapter 15) overwhelm working memory. The reader must simultaneously:
- Process the current argument in full detail
- Remember what came before (context)
- Anticipate what comes next (structure)
- Track where they are in the overall arc

This is too much. Without external scaffolding, readers either:
- Get lost (lose the thread)
- Shallow-process (skim to preserve orientation at cost of depth)
- Forget structure (deep-dive into current section but lose the map)

### The Video Game Insight

The user proposed a fog-of-war metaphor from strategy games and open-world RPGs:

| Zone | Visibility | Detail Level |
|------|------------|--------------|
| **Current area** | Full | Everything visible — full cognitive engagement |
| **Explored areas** | Visible but compressed | Landmarks only — "that's where I learned X" |
| **Unexplored areas** | Fogged/outlined | Structure visible, content hidden — "something's there" |

This is **dynamic compression**: the same content exists at different levels of detail depending on your current position.

### The Cognitive Function

The navigational map serves multiple functions:

1. **Reduces working memory load** — You don't hold the full structure while processing content. The map is external scaffolding.

2. **Enables strategic reading** — Knowing what's ahead lets you adjust stance: skim vs. deep-read, take a break vs. push through.

3. **Anchors new content** — New concepts get placed immediately: "this is part of the structure argument, not the ontology argument."

4. **Supports Procedure #3 (Integrate)** — The map shows what separate models exist and when they should merge.

5. **Detects disorientation** — If you're reading about X but your map says you should be in Y, something's wrong.

### Implication for Pyri

**Core Feature: Dynamic Chapter Map**

Pyri should maintain a navigational map that:
- Shows full detail for the current section
- Compresses explored sections to landmarks (key concepts, not full arguments)
- Shows structural outline for unexplored sections (headings, estimated length, previewed topics)

**Integration with Pre-Read (Adler's Inspectional Reading)**

Pyri already implements pre-reading: when the user is in Chapter N, Pyri pre-reads Chapter N+1. This feature should be extended to support the navigational map through a **two-phase construction**:

**Phase 1: Initial Inspectional Pass (Before Deep Reading Begins)**

When a user starts a new book, Pyri performs Adler's inspectional reading on the ENTIRE book:
- Scan table of contents, chapter titles, section headings
- Read chapter openings and closings
- Check index for key terms and their distribution
- Identify the book's structure: is it linear argument? Modular chapters? Building to a capstone?

This creates the **structural skeleton** — the initial fog-of-war map where everything is outlined but fogged. The user sees: "16 chapters, grouped into 4 parts, building toward a synthesis in Chapter 15-16."

**Phase 2: Recursive Revision During Reading**

As Pyri pre-reads Chapter N+1 (while user reads Chapter N), it doesn't just prepare for the next chapter — it uses the new information to **update the entire map**:

- **Forward connections**: Chapter 6 might reveal that Chapter 10 is more important than initially thought (referenced heavily)
- **Grouping revisions**: Chapter 6 might show that Chapters 7-9 are all one extended argument that should be visually grouped
- **Relevance re-weighting**: Chapter 6 might make Chapter 3 more relevant ("oh, that's what Chapter 3 was setting up")
- **Landmark enrichment**: Pre-reading Chapter 6 might add context to the user's landmark from Chapter 4 ("your 'four procedures' connects to what's coming in Chapter 11")

This is **J-L's Principle of Economy applied to the map itself**: one map, recursively revised. Each pre-read is evidence that updates the posterior over the entire book structure.

**Why This Matters for Pre-Read**

Current pre-read (Chapter N+1 only) is local optimization. Extended pre-read (update whole map) is global optimization. The map becomes a living document that:
- Gets more accurate as reading progresses
- Shows the user how their understanding of the book's structure is evolving
- Surfaces connections they wouldn't have noticed ("Chapter 6 references the argument from Chapter 2 — want to review your landmark?")

**Implementation Notes:**

1. **Initial skeleton generation**: On book start, Pyri runs inspectional reading and creates v1 of the map. This is fast (structure only, no deep comprehension).

2. **Pre-read map updates**: Each pre-read cycle includes a "map revision" step: "Given what I just learned from Chapter N+1, what should change about the overall map?"

3. **Landmarks**: When user completes a section, Pyri prompts: "What was the key insight here?" The answer becomes the landmark on the map.

4. **Re-expansion**: When user returns to an "explored" section, the fog lifts — detail comes back. The compression is temporary, not lossy.

5. **Position awareness**: Pyri always knows "you are HERE" relative to the whole. This is persistent context.

6. **Map diff surfacing**: Optionally show user: "After pre-reading Chapter 6, I updated my understanding of the book structure. Want to see what changed?"

### Specific Design Decision

1. **Chapter Map Component**: Visual representation showing:
   - Sections as nodes
   - Current position highlighted
   - Explored sections with user-generated landmarks
   - Unexplored sections with structure-only preview

2. **Landmark Capture**: At section transitions, prompt user: "What's the one thing to remember from this section?" Store as compressed representation.

3. **Re-read Detection**: When user returns to explored section, restore detail and show: "You were last here on [date]. Your landmark was: [X]"

4. **Structure Preview**: For unexplored sections, show: heading, estimated reading time, key terms (extracted from headings/first sentences), connection to current section.

### Connection to Other Implications

- **Implication #25 (Sparse Lattice)**: The map itself is sparse. Full detail reconstructed on demand.
- **Implication #15 (Where Does This Fit?)**: The map IS the "where does this fit?" answer — always visible.
- **Implication #17 (Context Recall)**: Landmarks are a form of context recall for sections, not just nodes.
- **Implication #12 (Non-Linear Reading)**: The map supports non-linear reading — you can see where you've been regardless of order.

### Theoretical Grounding

This connects to J-L's **Principle of Economy**: you hold one model, recursively revised. The navigational map is the reader's ONE MODEL of the book structure, revised as they explore. They don't hold full detail of all sections — they hold landmarks plus the ability to re-expand.

Also connects to **Implication #24 (Lattice Authenticity)**: The map mirrors the user's actual cognitive state — what they've explored vs. not. Pyri's procedures (generating previews, prompting landmarks) operate ON this map, not inside it.

### Why This Matters

Reading a dense book without a navigational map is like hiking without a trail map. You can still walk forward, but you don't know:
- Where you are in relation to the whole
- What terrain is coming next
- Whether to conserve energy or push through
- When you're almost at a landmark

Pyri should be the trail map.

### Visual Snippet: "Check the Map" Interaction

**The Hiker's Instinct:** When hiking, you periodically stop, pull out the map, and orient yourself. You're not reading the map in detail — you're getting a quick visual snapshot: "I'm HERE, the summit is THERE, I've passed THESE landmarks, THAT section looks steep."

This is a distinct interaction pattern from deep reading. It's **orientation**, not **comprehension**.

**Pyri Feature: Quick Map View**

Pyri should offer a lightweight "check the map" interaction — a visual snippet the user can glance at periodically to:
- Confirm current position ("I'm in the Structure section of Chapter 15")
- See what's ahead ("Typology section coming, then Conclusions")
- Review compressed landmarks from explored sections ("Four Constraints → Ontology → [current] Structure")
- Set expectations ("I'm about 60% through the chapter")

**Visual Design Considerations:**

```
┌─────────────────────────────────────────────────────┐
│  Chapter 15: The Nature of Mental Models            │
│                                                     │
│  ✓ Opening (pp.396-397)                            │
│      └─ "Mental models unify inference & meaning"   │
│                                                     │
│  ✓ Four Constraints (pp.397-410)                   │
│      └─ "Computability, finitism, constructivism,  │
│          economy — one model, recursively revised"  │
│                                                     │
│  ✓ Ontology/Content (pp.410-427)                   │
│      └─ "Primitives + semantic operators = what    │
│          models CAN contain"                        │
│                                                     │
│  ▶ Structure (pp.427-435)  ← YOU ARE HERE          │
│      └─ [Pre-read: Structural identity principle,  │
│          comparison with semantic networks]         │
│                                                     │
│  ○ Typology (pp.435-446)                           │
│      └─ [Preview: Physical vs conceptual models]   │
│                                                     │
│  ○ Conclusions (pp.446-447)                        │
│      └─ [Preview: Three-part inventory of mind]    │
│                                                     │
│  Progress: ████████████░░░░░░ 65%                  │
└─────────────────────────────────────────────────────┘
```

**Key Properties:**

1. **Glanceable**: Can be processed in 2-3 seconds. Not a detailed summary — a visual orientation.

2. **User-generated landmarks**: The indented text under explored sections comes from the user's own "what was the key insight?" responses. This is THEIR model, not Pyri's summary.

3. **Pre-read previews**: Unexplored sections show brief previews from Pyri's inspectional reading — just enough to set expectations.

4. **Progress indicator**: Simple visual showing how far through the current unit (chapter, section, book).

5. **Invokable on demand**: User can pull up the map anytime with a quick gesture/shortcut. It's not always visible — that would be distracting. It appears when needed, like pulling out a physical map.

**Implementation Challenge:**

This is genuinely difficult to implement well because:
- Landmarks must be user-generated (can't fake with AI summaries)
- Visual must be compact yet informative
- Pre-read previews must be accurate but brief
- Position tracking must be precise
- The view must update in real-time as the map evolves

But the value is high: this single feature could dramatically reduce the cognitive load of reading dense texts by externalizing the "where am I?" question.

---

## Implication #27: Topology Is the Product — λ₂ as Learning Quality Metric

**Date:** 2026-02-04
**Source:** Graph theory & lattice mathematics session; Deep Research v2 reports (Compass, Claude)
**Confidence:** High (theoretically grounded, empirically supported by Sizemore et al. 2018)

### Insight

The most important measure of a reader's learning is not the number of concepts they've acquired (nodes) or the values of individual properties, but the **topological structure** of their knowledge graph. Algebraic connectivity (λ₂, the second-smallest eigenvalue of the graph Laplacian) is a single scalar that measures how integrated vs. fragmented a knowledge structure is.

- High λ₂ = well-integrated understanding. Updates propagate far and fast. Expert-like.
- Low λ₂ = fragmented accumulation. Isolated islands of knowledge. Novice-like.

Charlie Munger's "latticework of mental models" is this principle in action: his edge isn't knowing models from physics, psychology, and economics — it's the dense cross-domain connections between them. A novice investor might know the same models but have a spoke-like graph (each model connects to "investing" as hub, no cross-links). Munger's graph has high λ₂ despite the same nodes.

Empirical support: Sizemore et al. (2018, *Nature Human Behaviour*) demonstrated that topological cavities (holes) in growing semantic networks represent knowledge gaps. Blevins & Bassett (2020) showed better textbooks fill holes more systematically. Persistent homology provides formal objects (Betti numbers, persistence diagrams), computable algorithms, and empirical validation in learning contexts.

### Implication for Pyri

**Edges are the deeper product, not nodes.** Pyri's deepest value is not helping readers acquire concepts but helping them build connections between concepts. Every feature should be evaluated by whether it improves the lattice's topology.

A reader whose lattice has low λ₂ has fragmented understanding. Pyri's job is to increase that connectivity. Over time, the lattice becomes more "expert-like" in its topology, and the same amount of reading produces more learning because updates propagate further.

### Specific Design Decision

- Track λ₂ of the reader's lattice over time as the primary learning quality metric
- Surface connections between concepts as the primary intervention ("Have you noticed X from chapter 3 relates to Y from chapter 7?")
- Use the Fiedler vector to identify where the graph splits — that's where edge suggestions are most valuable
- Use persistent homology to detect "holes" (groups of related concepts missing their unifying connection)
- Evaluate every proposed feature by asking: "Does this improve lattice topology?"

---

## Implication #28: Two-Service Architecture — Graph Update + Graph Analysis

**Date:** 2026-02-04
**Source:** Graph theory session; synthesis of Deep Research v1 and v2 findings
**Confidence:** High

### Insight

Pyri's core system separates cleanly into two services that form a reinforcing feedback loop:

**Service 1: Graph Update (Observation → Lattice)** — "What does the user's mental model graph look like right now?" Takes raw interaction data (highlights, questions, pauses, explanations) and updates the lattice to mirror the reader's current mental model structure. The LLM interprets semantic content and maps it to lattice nodes and edges. This is the mirroring problem.

**Service 2: Graph Analysis (Lattice → Intervention)** — "Given this graph, what's the single most valuable thing to do next?" Spectral analysis, Fiedler vectors, GSP anomaly detection, optimal edge suggestion, and persistent homology all live here. Every possible Pyri action reduces to a graph operation: strengthen an edge, suggest a new edge, probe a node, surface a gap.

The reinforcing loop: better mirroring → more accurate analysis → better interventions → richer user responses → better mirroring. Both services start primitive (double cold-start) and self-improve with every interaction.

This confirms the "one lattice, one inference engine, one principle" thesis. Study plans, reviews, quizzes, spaced repetition, "did you notice this connection?" prompts — all are different *renderings* of the same underlying graph analysis. The lattice is the single source of truth.

### Implication for Pyri

**No bespoke features.** Every feature is a view into the same two services. "Should we add spaced repetition?" becomes "Does Service 2's graph analysis indicate a weakening edge that needs reinforcement?" If yes, the system revisits that concept — which *looks like* spaced repetition but is driven by lattice topology, not arbitrary time intervals.

**Both services must self-improve.** Service 1 improves its mirroring accuracy as the Bayesian posterior converges with more evidence. Service 2 improves its intervention quality by observing which suggestions actually changed the graph (did the suggested edge form? did λ₂ increase?).

### Specific Design Decision

- Architect the system as two distinct services with the lattice as the shared interface
- Service 1 owns: observation ingestion, LLM interpretation, Gaussian BP propagation, lattice state
- Service 2 owns: spectral analysis, anomaly detection, edge suggestion, intervention selection
- Every new feature proposal must declare which service it serves; if neither, don't build it
- Build feedback instrumentation from day one: track whether interventions actually change the lattice
- Phase 1 stack (spectral + GSP + Gaussian BP) works with small data — no cold-start excuse for delaying

---

## Implication #29: Computer-Human Asymmetry — Pyri's Leverage Points

**Date:** 2026-02-04
**Source:** Graph theory session; first-principles analysis of J-L's cognitive constraints
**Confidence:** High

### Insight

The five node properties (Sensitivity, Bandwidth, Automaticity, Precision, Latency) describe constraints that evolution imposed on biological cognition under a ~20-watt energy budget. Pyri, as a computer system, doesn't share these constraints. This asymmetry is Pyri's fundamental leverage — it can compensate precisely where the human is weak.

| Human constraint (J-L) | Computer strength | Pyri intervention |
|---|---|---|
| Single model at a time (Principle of Economy) | Holds entire lattice simultaneously | "Your current model assumes X. But what if Y?" — surfaces counterexamples the human can't construct alone |
| Default-filling (gaps go unnoticed) | Can detect gaps via graph anomaly (high-frequency GSP) | "You seem to be assuming X — is that from the text or your default?" |
| Decay with disuse | Perfect persistent memory | "Three weeks ago you connected X to Y. That's relevant here." |
| Limited cross-domain connections | Can compute optimal edge suggestions (Fiedler heuristic) | "Have you noticed X (from chapter 3) relates to Y (from chapter 7)?" |

The one principle: **Pyri uses its computational advantages to compensate for the specific architectural constraints of human cognition** — and the lattice is the interface between them. The lattice mirrors the human's graph (with all its biological constraints), and Pyri reads the lattice to identify where intervention would most improve the topology.

### Implication for Pyri

This reframes what Pyri is: not a chatbot, not a tutor, not a study tool — it's a **cognitive prosthesis** that extends the reader's mental model architecture beyond its biological limits. The LLM enables this for the first time because it can mirror mental model structure from natural language (previously required structured tests like Pathfinder networks or concept maps).

### Specific Design Decision

- Design each intervention type around a specific human constraint it compensates for
- Prioritize interventions that exploit the widest asymmetry (persistent memory and parallel search are the biggest gaps)
- Never replicate what the human brain already does well (pattern recognition, emotional salience, creative association) — amplify what it does poorly (systematic comparison, long-term edge maintenance, counterexample search)
- Frame Pyri's value proposition as: "Your brain builds mental models. Pyri makes sure they connect."

---

## Implication #30: The Mirroring Accuracy Problem — Why LLMs Make This Possible

**Date:** 2026-02-04
**Source:** Graph theory session; Deep Research v2 (Claude) on semantic grounding
**Confidence:** High

### Insight

If the lattice doesn't accurately mirror the reader's actual mental model graph, all spectral analysis operates on a fiction. The mirroring accuracy problem is the central technical risk for Pyri.

Pre-LLM, inferring someone's mental model structure required structured tests: Pathfinder networks (pairwise relatedness ratings), concept maps (explicit drawing), or Goldsmith-Johnson-Acton similarity measures. These are clinical, not natural. No one does this while reading.

LLMs change this fundamentally. Pyri can now:

1. **Observe** natural reading behavior (highlights, questions, pauses, explanations)
2. **Infer** which lattice nodes are active and how they're connected (LLM interprets semantic content)
3. **Update** the lattice via Gaussian BP (propagate observations through the graph)
4. **Validate** by predicting what the reader will notice or miss next (prediction-and-surprise loop)

The lattice is a hypothesis about the reader's mental model structure. Every interaction is evidence. The posterior converges over time. This is the Bayesian loop that makes both Service 1 and Service 2 self-improving.

The Deep Research v2 report (Claude) notes: "topology can propose 'bridge these nodes,' but only a semantically grounded system can ensure the bridge is *true*." This is why the LLM and the graph math must work together — graph theory provides the "where" (which edge to suggest), the LLM provides the "what" (the actual semantic content of the connection).

### Implication for Pyri

**Mirroring accuracy is the existential metric.** If Pyri's lattice diverges from the reader's actual mental models, every downstream analysis is wrong. This must be measured and optimized above all else.

### Specific Design Decision

- Build validation loops: Pyri predicts what the reader knows/doesn't know, then checks (via questions or observed behavior). Track prediction accuracy over time.
- Start with high-confidence observations (explicit highlights, direct questions) and gradually infer from subtler signals (reading speed, what they skip, what they revisit)
- Never update the lattice from a single ambiguous signal — require convergent evidence
- Display lattice state to the reader periodically and let them correct it (the reader is the ground truth)
- Wolf's test confirmed both the promise (Pyri's conversational intelligence) and the risk (without chat persistence and chapter context, the mirror breaks). Fix mirroring infrastructure first.

---

*Add new implications above this line, following the same format.*
