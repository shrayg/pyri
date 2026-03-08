# Journey 2: Reading Session — Requirements Document

**Version:** 1.3
**Date:** 2026-01-21
**Status:** Ready for Implementation (Updated with ADRs + Gap Analysis + Implications Scrub)
**Author:** Haihao (with Claude Code assistance)

**Related ADRs:**
- ADR-011: Unified Lattice Model (No Separate PKG)
- ADR-012: Shadow Graph for Learning Targets
- ADR-013: Edge Relationship Types for Lattice Graph
- ADR-014: Bayesian Update as Core Mechanism

---

## 1. Context & Background

### 1.1 What is Pyri?

Pyri is a reading companion app that helps users build better mental models. The core belief is that **mental models are how we see the world** (inspired by Kant and Johnson-Laird's cognitive science work). Pyri's mission is to help users develop a "latticework of mental models" — a connected network of beliefs and frameworks that shape understanding.

### 1.2 What is a Mental Model?

A mental model is a lens through which you see the world. Examples:
- "Evolution optimizes for survival" — a lens for understanding biological phenomena
- "Incentives shape behavior" — a lens for understanding human actions
- "Sunk costs shouldn't affect future decisions" — a lens for making choices

#### Cognitive Science Foundation (Johnson-Laird, 1983)

Per Johnson-Laird's foundational work "Mental Models: Towards a Cognitive Science of Language, Inference, and Consciousness" (Chapter 15), mental models serve to:
- **Represent objects, states of affairs, sequences of events, the way the world is, and the social and psychological actions of daily life**
- Enable individuals to **make inferences and predictions, understand phenomena, decide what action to take**
- **Experience events by proxy** — create representations comparable to direct acquaintance with the world

**Key principle (Structural Identity):** The structures of mental models are identical to the structures of the states of affairs they represent. This distinguishes mental models from propositional representations (close to linguistic form).

#### Expanded Definition: Mental Models Include More Than Concepts

Mental models are not limited to intellectual concepts. Per Johnson-Laird's treatment of "propositional attitudes," mental models include:

| Type | Example | How It Functions as a Lens |
|------|---------|---------------------------|
| **Concept** | "Evolution optimizes for survival" | Filters what you notice in the world |
| **Objective** | "Build Pyri to help people learn" | Filters what's relevant to your goals |
| **Belief about self** | "I learn best through dialogue" | Shapes how you engage |
| **Value** | "Depth over breadth" | Guides priorities |
| **Heuristic** | "When confused, find the author's structure" | Triggers actions |
| **Identity** | "I am a builder" | Frames everything |

**The test:** Does it affect actions? Does it change behavior? If yes → it's a mental model.

Johnson-Laird explicitly supports this via **recursive embedding**: a mental model can represent a relation between an individual and another mental model (e.g., "I believe that X" is a model of my relation to my model of X).

**Implications for Pyri:** All of the above are valid Lattice nodes. Objectives, values, and self-beliefs are represented as nodes connected to concept nodes via edges (e.g., "my objective" —[motivates]→ "attention to this concept").

#### The Five Properties (0-1 scale)

| Property | What It Measures | Example |
|----------|------------------|---------|
| **Sensitivity** | Can you detect when this model applies? | Noticing when a situation involves sunk costs |
| **Bandwidth** | How much complexity can you handle with this model? | Applying it to simple vs. complex decisions |
| **Automaticity** | How effortlessly do you apply it? | Instinctively vs. consciously invoking it |
| **Precision** | How accurate are your judgments? | Correctly identifying sunk costs vs. false positives |
| **Latency** | How quickly can you apply it? | Instant recognition vs. slow deliberation |

### 1.3 The Lattice

The **Lattice** is Pyri's representation of a user's mental models. It's a graph where:
- **Nodes** are mental models (with the five properties above)
- **Edges** are relationships between models (supports, contradicts, extends, etc.)

Key insight: **Everything is a lens.** Even a concept you just encountered is a lens (albeit a weak one with low property values). There's no separate "encountered vs. internalized" — just a gradient from "barely aware" (all properties ~0.1) to "second nature" (all properties ~0.9).

### 1.4 The Pyri Hypothesis

**Core hypothesis (H1):** Mental models can be measured and improved through external scaffolding.

**Journey 2 tests:** Socratic dialogue reveals AND improves mental models. One well-timed question simultaneously:
- Reveals the user's current understanding (assessment)
- Creates an opportunity to refine that understanding (growth)

This is the "Assessment = Growth" principle.

### 1.5 Why Journey 2 Matters

Journey 2 (Reading Session) is the core experience. If this doesn't work, Pyri doesn't work. It must demonstrate that:
1. Pyri can construct an accurate Lattice from user interactions
2. Socratic dialogue genuinely helps users understand what they read
3. Users experience "eureka moments," not "leave me alone" interruptions

---

## 2. Journey 2 Overview

### 2.1 The Three Phases

```
┌─────────────────────────────────────────────────────────────────────────────┐
│                           JOURNEY 2: READING SESSION                         │
├─────────────────────────────────────────────────────────────────────────────┤
│                                                                             │
│  BEFORE                    DURING                      AFTER                │
│  ───────                   ──────                      ─────                │
│  • Infer objective         • User reads & highlights   • Generate summary   │
│  • Pre-read chapter        • Pyri responds             • Show what was      │
│  • Build Target            • Track engagement vs.        learned            │
│    (what user should         Target                    • Show what was      │
│    learn)                  • Update Lattice              missed             │
│                            • Save all transcripts      • Update Sketch      │
│                                                                             │
└─────────────────────────────────────────────────────────────────────────────┘
```

### 2.2 Key Concepts

| Concept | Definition |
|---------|------------|
| **Sketch** | User profile: areas of interest, learning patterns, objectives. Populated by onboarding (Journey 1) or stubbed for FUT. |
| **Lattice** | User's mental models — nodes with five properties + edges showing relationships. |
| **ChapterPreRead** | Pyri's extraction of key concepts, arguments, examples from a chapter. Objective-independent; reusable across users. |
| **TargetLatticeDelta** | Pyri's hypothesis of what the user should learn from this chapter, given their current Lattice and objective. Personalized per user. |
| **SessionTranscript** | Complete record of every user-Pyri interaction. Raw data for future re-analysis. |
| **Confidence** | Pyri's certainty about its assessment of a user's mental model (0-1). Pyri guesses and updates based on evidence. |

### 2.3 Core Principle: Bayesian Update (ADR-014)

**Every Pyri operation is Bayesian inference.** This is the fundamental mechanism.

```
Prior + Evidence = Posterior
(Posterior becomes the new Prior)
```

| Context | Prior | Evidence | Posterior |
|---------|-------|----------|-----------|
| **User interaction** | Current Lattice state | User's highlight, comment, question, response | Updated Lattice (properties, confidence, new nodes/edges) |
| **Chapter pre-read** | User's current Lattice | Chapter content (concepts, arguments) | Shadow Graph (predicted learning outcomes) |
| **Session summary** | Lattice at session start | All interactions during session | Final Lattice + Sketch updates |

**Pyri will guess and Pyri will be wrong.** This is by design. But every interaction provides evidence to update the model:

- User highlights something Pyri thought they knew → Evidence contradicts prior → Update confidence down
- User asks basic question about something Pyri assumed they understood → Evidence contradicts prior → Update properties down
- User makes surprising connection Pyri didn't predict → Evidence exceeds prior → Update Sketch (more insightful than expected)
- User articulates concept in own words → Evidence supports understanding → Update automaticity/precision up

The system improves its model of the user over time. Initial guesses have low confidence; repeated evidence increases confidence.

**Five Possible Posterior Outcomes (per ADR-014):**
1. **No change** — Evidence doesn't shift the prior meaningfully
2. **Property update** — Evidence changes node properties (sensitivity, bandwidth, etc.)
3. **Confidence update** — Evidence changes Pyri's certainty about its assessment
4. **New node** — Evidence introduces concept not in prior
5. **New edge** — Evidence reveals relationship not in prior

#### Implementation: Three-Step Flow (per ADR-014)

The Bayesian update is implemented as a three-step process:

| Step | What It Does | Confidence |
|------|--------------|------------|
| **Step 1: Query Relevant Prior** | Vector similarity search retrieves relevant nodes (semantically similar, recently mentioned, active shadow nodes, connected nodes) | 🔴 LOW — Needs exploration |
| **Step 2: LLM Judges Update** | Given prior + evidence, LLM determines posterior (which of the five outcomes) | ✅ HIGH — Frontier LLMs capable |
| **Step 3: Apply to Graph** | Deterministic code executes the LLM's judgment | ✅ STRAIGHTFORWARD |

**Key insight:** Graph integration (similarity scan, edge creation, contradiction detection) happens in Steps 1+2, not as a separate post-hoc routine. The LLM naturally handles "this is same as existing X" or "this contradicts Y" because relevant nodes are in the prior.

**Technical Risk (Step 1):** Requires vector search on the Lattice graph. Options to explore:
- Neo4j native vector search (5.11+)
- Graphiti's retrieval capabilities
- Hybrid: separate vector DB + Neo4j

See ADR-014 for full implementation details.

#### Objectives Are Mental Models (Dynamic Within Session)

**Key insight:** The reading objective is not separate from the Lattice — it IS a mental model.

An objective like "Build FUT features" is a lens that filters what's relevant. When evidence contradicts this lens (user engages deeply with content about "how we see the world" rather than features), the objective itself should update via Bayesian inference.

**Implementation:**
- Objective is a **Lattice node** (not a separate data structure)
- Has the same five properties and confidence score
- Updated via the same Bayesian mechanism as other nodes
- Differentiated by edges (connects to concepts via "motivates", "prioritizes")

**Example:**
```
Session starts:
  Objective node: "Build FUT features" (confidence: 0.7)

User reads, engages with deep content about perception/cognition:
  Evidence contradicts objective — user isn't engaging with "features" content

Bayesian update:
  - Objective node confidence drops (0.7 → 0.4)
  - New objective node may emerge: "Understand how mental models shape perception"
  - Pyri might surface: "Your engagement suggests a shift in focus..."
```

**Note:** Cross-session objective persistence is out of scope for Journey 2. Within-session dynamic objectives are in scope.

### 2.4 Error Handling Philosophy

**No fallbacks. No obfuscation.**

When something fails, show a clear error message and stop. Do not hide bugs behind graceful degradation. This is FUT (Friendly User Trial) — we need to see what breaks. Do not make assumptions without checking with the product owner.

### 2.5 Shadow Graph Architecture (ADR-012)

The **Shadow Graph** is Pyri's Bayesian prediction of what the user's Lattice should look like after engaging with chapter content.

**Why "Shadow"?** It's a parallel structure that shadows the user's actual Lattice — representing predictions rather than observed reality.

**Key Principle:** The shadow graph is **personalized, not generic**. It's conditioned on THIS user's current Lattice (prior), so two users reading the same chapter get different shadow graphs.

#### Graph Labels

| Label | Meaning |
|-------|---------|
| `user_lattice` | User's actual mental model nodes (observed) |
| `user_lattice_edge` | User's actual relationships (observed) |
| `pyri_target` | Pyri's predicted nodes (shadow graph) |
| `pyri_target_edge` | Pyri's predicted relationships (shadow graph) |

#### Shadow Node Status Lifecycle

Shadow nodes have a `status` field:

| Status | Meaning | Transition |
|--------|---------|------------|
| `active` | User hasn't reached this target yet — still a gap | Created at pre-read time |
| `achieved` | User met or exceeded target | When user Lattice properties ≥ predicted properties |
| `superseded` | A later, more specific target replaced this | When new pre-read covers same concept |

**Shadow nodes are append-only.** They're never deleted, only status-updated. This preserves the historical record for analysis.

#### Delta View

The Delta View ("What did I miss?") is simply: **Query shadow nodes where status = `active`**

This is enabled by the architecture — no separate feature needed. Relational analysis ("gaps that connect to things I engaged with") is a query problem.

#### Example

User's current Lattice:
```
{ label: "user_lattice", name: "Evolution as Optimizer", sensitivity: 0.5 }
```

Pyri pre-reads Chapter 2 and creates shadow nodes:
```
{ label: "pyri_target", name: "Evolution as Optimizer",
  predicted_sensitivity: 0.7, status: "active",
  related_user_node: "node-001" }  // Strengthening prediction

{ label: "pyri_target", name: "Valence as Navigation",
  predicted_sensitivity: 0.3, status: "active",
  related_user_node: null }  // New concept prediction
```

---

## 3. Stubs (Simulating Journey 1 Output)

Journey 2 depends on outputs from Journey 1 (Onboarding). For FUT, we stub these inputs to enable development without building Journey 1 first.

### 3.1 User Sketch Stub

The Sketch represents what we know about the user from onboarding.

```typescript
const STUB_USER_SKETCH: Sketch = {
  user_id: "fut-user-001",

  // From Journey 1 "What areas matter to you?"
  // These are the user's stated interests — used for objective inference
  areas: [
    "Building Pyri — a reading companion that helps users develop mental models",
    "Cognitive science and how learning works",
    "AI/ML and its connection to human cognition",
    "Being a good father",
    "Strengthening the bond with my wife"
  ],

  // Learning patterns (seeded with reasonable defaults)
  // These affect how Pyri responds — e.g., uses more analogies if user responds well to them
  patterns: {
    responds_well_to: [
      "Socratic questioning",
      "Analogies to lived experience",
      "Structural explanations (why is this here?)"
    ],
    struggles_with: [
      "Dense lists without chunking",
      "Abstract claims without grounding"
    ],
    reading_pace: "medium",
    engagement_style: "questions_often"
  },

  // Empty until first book — will be populated by objective inference
  active_objectives: [],

  updated_at: "2026-01-19T00:00:00Z"
};
```

### 3.2 Initial Lattice Stub (Cold Start)

The Lattice represents the user's existing mental models. For cold start, we provide minimal baseline beliefs that most educated readers would have.

```typescript
const STUB_INITIAL_LATTICE: LatticeNode[] = [
  {
    id: "stub-001",
    name: "Evolution as Optimizer",
    description: "Natural selection optimizes organisms for survival and reproduction over generations",
    properties: {
      sensitivity: 0.5,    // Can recognize when evolution is relevant
      bandwidth: 0.4,      // Basic understanding, not deep
      automaticity: 0.6,   // Fairly automatic to invoke
      precision: 0.3,      // Vague on mechanisms
      latency: 0.5         // Moderate speed
    },
    confidence: 0.15,      // Very low — this is a guess inferred from Sketch
    my_understanding: "Evolution selects for fitness. Traits that help survival get passed on.",
    position: "agree",
    source: {
      type: "sketch_inference"
    },
    created_at: "2026-01-19T00:00:00Z",
    updated_at: "2026-01-19T00:00:00Z"
  },
  {
    id: "stub-002",
    name: "Brain as Information Processor",
    description: "The brain processes information to produce thought and behavior",
    properties: {
      sensitivity: 0.4,
      bandwidth: 0.3,
      automaticity: 0.5,
      precision: 0.2,      // Very vague on details
      latency: 0.4
    },
    confidence: 0.10,      // Even lower — very generic assumption
    my_understanding: "The brain turns sensory input into thoughts and actions. Neurons are involved.",
    position: "agree",
    source: {
      type: "sketch_inference"
    },
    created_at: "2026-01-19T00:00:00Z",
    updated_at: "2026-01-19T00:00:00Z"
  }
];

const STUB_INITIAL_EDGES: LatticeEdge[] = [
  {
    id: "stub-edge-001",
    source: "stub-001",    // Evolution as Optimizer
    target: "stub-002",    // Brain as Information Processor
    relationship: "enables",
    description: "Evolution shaped the brain's information processing capabilities"
  }
];
```

### 3.3 What the Stubs Simulate

| Stub | Simulates | Used For |
|------|-----------|----------|
| `STUB_USER_SKETCH.areas` | Journey 1 "What areas matter to you?" | Objective inference |
| `STUB_USER_SKETCH.patterns` | Journey 1 observation of user behavior | Intervention style selection |
| `STUB_INITIAL_LATTICE` | User's pre-existing mental models | Target construction, response personalization |

---

## 4. Data Schemas

### 4.1 Sketch (User Profile)

```typescript
interface Sketch {
  user_id: string;

  // User's stated areas of interest (from onboarding)
  areas: string[];

  // Observed learning patterns (updated over time)
  patterns: {
    responds_well_to: string[];    // e.g., "Socratic questioning", "analogies"
    struggles_with: string[];       // e.g., "dense lists", "abstract claims"
    reading_pace: 'slow' | 'medium' | 'fast';
    engagement_style: 'highlights_heavily' | 'occasional_notes' | 'questions_often';
  };

  // Current reading objectives
  active_objectives: Objective[];

  // Reading queue — simple list of books/articles to read later
  // NOT a Lattice structure — just a utility to reduce cognitive load
  reading_queue: ReadingQueueItem[];

  updated_at: string;  // ISO timestamp
}

interface Objective {
  id: string;
  description: string;           // e.g., "Understand how intelligence evolved to inform Pyri's design"
  related_area: string;          // Which area this connects to
  created_at: string;
}

interface ReadingQueueItem {
  id: string;
  title: string;                 // e.g., "Thinking Fast and Slow"
  author?: string;               // e.g., "Daniel Kahneman"
  source?: string;               // Where it was mentioned (book/chapter reference)
  added_at: string;              // ISO timestamp
  notes?: string;                // Optional user note about why to read it
  related_nodes?: string[];      // Lattice node IDs this book connects to (richer context)
}
```

### 4.2 LatticeNode (Mental Model)

Per architectural decision ADR-009: Everything is a lens. No separate PKG (Personal Knowledge Graph).

```typescript
interface LatticeNode {
  id: string;
  name: string;                   // e.g., "Evolution as Optimizer"

  // Content (all optional — early-stage nodes may only have name)
  description?: string;           // What the source said about this concept
  my_understanding?: string;      // User's articulation in their own words
  hunches?: string[];             // Pre-articulated intuitions ("I think maybe...")

  // User's stance (optional for encountered-only nodes)
  position?: 'agree' | 'disagree' | 'modified' | 'synthesized' | 'exploring';

  // The five properties (0-1 scale) — THIS IS THE GRADIENT
  // Low values (0.1-0.3) = just encountered, barely a lens
  // High values (0.8-1.0) = second nature, automatic lens
  properties: {
    sensitivity: number;          // Can detect when this applies
    bandwidth: number;            // How much can process using this lens
    automaticity: number;         // How effortless is application
    precision: number;            // How accurate are judgments
    latency: number;              // How fast can respond
  };

  // Pyri's confidence in this assessment (ONE score for all properties)
  // Low confidence = Pyri is guessing; High confidence = Pyri has evidence
  confidence: number;             // 0-1

  // Source tracking — where did this node come from?
  source: {
    type: 'sketch_inference' | 'book_assumption' | 'explicit_statement' | 'engagement_observed';
    document?: string;            // Book/article ID
    location?: string;            // Page/section
    original_text?: string;       // The passage that introduced this
  };

  created_at: string;             // ISO timestamp
  updated_at: string;             // ISO timestamp
}

interface LatticeEdge {
  id: string;
  source: string;                 // LatticeNode id
  target: string;                 // LatticeNode id
  label: 'user_lattice_edge' | 'pyri_target_edge';  // ADR-012: Distinguish user vs shadow edges
  relationship: 'supports' | 'contradicts' | 'extends' | 'depends_on' | 'enables' |
                'precedes' | 'motivates' | 'elaborates' | 'builds_on';  // ADR-013
  description?: string;           // Human-readable explanation of the relationship
}
```

**Edge Creation (per ADR-012, ADR-013):**
- **Shadow edges** (`pyri_target_edge`): Created when Pyri pre-reads chapter
- **User edges** (`user_lattice_edge`): Created when Pyri judges user made a connection

**Edge Types (per ADR-013):** Current types cover taxonomic (extends, depends_on, elaborates), thematic (enables, precedes, motivates, builds_on), and argumentative (supports, contradicts) relationships. See ADR-013 for cognitive science basis and future expansion plans.

```typescript
// For reference - edge type categories:
// Taxonomic: extends, depends_on, elaborates
// Thematic: enables, precedes, motivates, builds_on
// Argumentative: supports, contradicts
```

### 4.3 ChapterPreRead (Two-Stage Extraction)

**Stage 1:** Pyri reads the chapter and extracts its content. This is objective-independent — the same extraction works for any user reading this chapter.

**Processing Model:** ChapterPreRead is designed for **asynchronous pre-processing**:
- Heavy lifting happens **offline** (e.g., evening batch jobs when user is not reading)
- When user starts a reading session, ChapterPreRead is already available
- Real-time interactions are lightweight **Bayesian delta updates** against the pre-computed shadow graph
- If objective changes during reading, delta updates adjust in real-time against the existing extraction

This architecture ensures responsive user experience — users never wait for chapter extraction.

```typescript
interface ChapterPreRead {
  id: string;
  chapter_id: string;
  document_id: string;

  // What Pyri extracted from the chapter
  chapter_content: {
    key_concepts: ConceptExtract[];       // Main ideas
    arguments: ArgumentExtract[];          // Logical structures (A therefore B)
    examples: ExampleExtract[];            // Concrete illustrations
    connections_to_prior: ConnectionExtract[];  // References to earlier chapters
  };

  // Verification metadata (sandwich pattern: LLM extracts, code verifies)
  verification: {
    sections_expected: string[];          // List of section/page ranges in chapter
    sections_processed: string[];         // Which sections were actually extracted from
    coverage_complete: boolean;           // Did extraction cover all sections?
    verification_notes?: string;          // Any issues detected
  };

  created_at: string;
}

interface ConceptExtract {
  name: string;                   // e.g., "Valence (approach/avoid)"
  description: string;            // What the chapter says about it
  location: string;               // Page/section reference
  importance: 'core' | 'supporting' | 'aside';  // How central to the chapter
  prerequisites?: string[];       // Other concepts needed to understand this
}

interface ArgumentExtract {
  claim: string;                  // The conclusion being argued
  supports: string[];             // Evidence/premises offered
  location: string;
  strength: 'central' | 'supporting' | 'implied';  // How explicitly argued
}

interface ExampleExtract {
  concept_illustrated: string;    // Which concept this exemplifies
  description: string;            // The example itself
  location: string;
}

interface ConnectionExtract {
  from_concept: string;           // Concept in this chapter
  to_prior: string;               // Concept from earlier chapters
  relationship: string;           // How they connect
}
```

### 4.4 TargetLatticeDelta (Bayesian Prediction → Shadow Graph)

**Stage 2:** Pyri performs Bayesian inference to predict what the user's Lattice should look like after engaging with the chapter.

**Bayesian Framing (per ADR-014):**
```
Prior:     User's current Lattice (nodes, properties, edges, confidence)
Evidence:  Chapter content (from ChapterPreRead) + User's objective
Posterior: Predicted Lattice state after full engagement = Shadow Graph
```

**Why personalized:** The shadow graph is conditioned on THIS user's prior. Two users reading the same chapter get different predictions because they have different current Lattices.

The `TargetLatticeDelta` is the **delta** between prior (current Lattice) and predicted posterior (shadow graph).

```typescript
interface TargetLatticeDelta {
  id: string;
  session_id: string;
  chapter_preread_id: string;     // Links to Stage 1 extraction

  // Context that shaped this Target
  user_lattice_snapshot_id: string;   // User's Lattice when Target was built
  user_objective: string;              // Why the user is reading
  user_sketch_snapshot: Sketch;        // User's profile when Target was built

  // THE PREDICTIONS
  expected_new_nodes: ExpectedNewNode[];           // Concepts user should learn
  expected_strengthening: ExpectedStrengthening[]; // Existing nodes that should grow
  expected_new_edges: ExpectedNewEdge[];           // Connections user should make

  // Priority ordering (what matters most given objective)
  priority_concepts: string[];    // Ordered list of concept names

  // Engagement signals to watch during reading
  engagement_signals: EngagementSignal[];

  created_at: string;

  // Filled DURING and AFTER the session
  actuals: {
    nodes_created: string[];          // LatticeNode IDs actually created
    nodes_strengthened: string[];     // LatticeNode IDs actually strengthened
    edges_created: string[];          // LatticeEdge IDs actually created
    user_exceeded: string[];          // Insights Pyri didn't predict
    user_missed: string[];            // Expected concepts user didn't engage with
    updated_at: string;
  };
}

interface ExpectedNewNode {
  name: string;
  description: string;
  source_location: string;            // Where in the chapter

  // Why this is expected for THIS user
  relevance_to_objective: string;     // How it connects to their reading goal
  connects_to_existing: string[];     // Which current Lattice nodes this relates to

  // Expected initial properties (low, since it's new)
  expected_initial_properties: {
    sensitivity: number;              // Probably 0.2-0.3 for new concept
    bandwidth: number;
    automaticity: number;             // Probably 0.1-0.2 for new concept
    precision: number;
    latency: number;
  };

  importance: 'must_grasp' | 'should_grasp' | 'nice_to_grasp';
}

interface ExpectedStrengthening {
  existing_node_id: string;           // User's current LatticeNode
  existing_node_name: string;         // For readability

  // What in the chapter should strengthen this
  chapter_evidence: string[];         // Which chapter concepts/examples relate

  // Expected property changes (deltas, not absolute values)
  expected_property_delta: {
    sensitivity?: number;             // e.g., +0.1 if chapter has nuanced examples
    bandwidth?: number;
    automaticity?: number;            // e.g., +0.2 if chapter has practice opportunities
    precision?: number;               // e.g., +0.1 if chapter clarifies edge cases
    latency?: number;
  };

  reason: string;                     // Human-readable explanation
}

interface ExpectedNewEdge {
  source: string;                     // Node name (could be existing or expected new)
  target: string;
  relationship: string;
  basis: string;                      // What in the chapter establishes this connection
}

interface EngagementSignal {
  concept_name: string;
  expected_engagement: 'highlight' | 'question' | 'connection' | 'any';
  location_hint: string;              // Where in chapter this likely appears

  // For detecting missed content
  if_missed: {
    severity: 'critical' | 'notable' | 'minor';
    recovery_prompt?: string;         // What Pyri might say if user skips this
  };
}
```

### 4.5 SessionTranscript (Raw Data Storage)

**Critical:** Save everything. Every user-Pyri interaction is saved verbatim. This enables future re-analysis with better algorithms.

```typescript
interface SessionTranscript {
  id: string;
  session_id: string;
  user_id: string;
  book_id: string;
  chapter_id: string;

  // The complete conversation
  turns: TranscriptTurn[];

  started_at: string;
  ended_at?: string;              // Set when session completes
}

interface TranscriptTurn {
  turn_id: string;
  timestamp: string;

  // What triggered this turn
  trigger: {
    type: 'highlight' | 'comment' | 'question' | 'pyri_initiated';
    context?: string;             // Surrounding text if highlight
    user_input?: string;          // What user said/wrote
    location?: string;            // Where in chapter (page/section)
  };

  // Pyri's response
  pyri_response: {
    content: string;              // The actual response text
    intervention_type?: string;   // 'crystallizing_hunch', 'probe', 'acknowledge', etc.
    lattice_nodes_referenced: string[];  // Which existing nodes Pyri mentioned
    target_concepts_addressed: string[]; // Which Target concepts this addresses
  };

  // User's reaction (if any follow-up in same turn)
  user_reaction?: {
    type: 'continued' | 'follow_up' | 'dismissed' | 'explicit_feedback';
    content?: string;
  };
}
```

### 4.6 LatticeUpdateEvent (Change Log)

Every Lattice change is logged with before/after state and what triggered it.

```typescript
interface LatticeUpdateEvent {
  id: string;
  session_id: string;
  timestamp: string;

  // What changed
  change_type: 'node_created' | 'node_updated' | 'edge_created' | 'edge_updated';
  node_id: string;

  // Before and after state (for updates)
  before?: Partial<LatticeNode>;  // null for node_created
  after: Partial<LatticeNode>;

  // What triggered this change
  trigger: {
    transcript_turn_id: string;   // Links to the interaction that caused this
    reason: string;               // Human-readable explanation
  };

  // Confidence change
  confidence_before?: number;     // null for node_created
  confidence_after: number;
}
```

---

## 5. Existing UI Components

The Pyri reading interface already exists. This section describes what's built and what needs to be connected.

### 5.1 Layout

```
┌────────────────────────────────────────────────────────────────────────────┐
│ ← Back                            Aa ▾                                     │
├──────────────────┬─────────────────────────────────┬───────────────────────┤
│                  │                                 │  Ask Pyri | Notes |   │
│  Table of        │                                 │  Objectives           │
│  Contents        │                                 │                       │
│                  │                                 │  [Tab content here]   │
│  ├ Cover         │      Reading Area               │                       │
│  ├ Chapter 1     │                                 │                       │
│  ├ Chapter 2     │      Book content displays      │                       │
│  │  └ Section    │      here. User can scroll,     │                       │
│  ├ Chapter 3     │      highlight text.            │                       │
│  └ ...           │                                 │                       │
│                  │                                 │                       │
│  [Search]        │                                 │  [Input / Actions]    │
│                  │                                 │                       │
└──────────────────┴─────────────────────────────────┴───────────────────────┘
```

### 5.2 Component Status

| Component | Location | Current State | Journey 2 Needs |
|-----------|----------|---------------|-----------------|
| **Table of Contents** | Left panel | ✅ Working | No changes |
| **Search** | Left panel | ✅ Working | No changes |
| **Reading Area** | Center | ✅ Working | Text selection → highlight flow |
| **Ask Pyri Tab** | Right panel, tab 1 | 🔨 Partial | Connect to response backend |
| **Notes Tab** | Right panel, tab 2 | 🔨 Partial | Display all highlights and notes |
| **Objectives Tab** | Right panel, tab 3 | 🔨 Partial | Show inferred objective |

### 5.3 Ask Pyri Tab

**Current state:** Shows welcome message and text input field.

**Needs:**
- Send user message to backend
- Display Pyri response
- Show conversation history
- Loading state during LLM call
- Error display if call fails

**UI Elements:**
```
┌─────────────────────────────┐
│ Ask Pyri | Notes | Obj...   │
├─────────────────────────────┤
│                             │
│ [Conversation history]      │
│                             │
│ Pyri: Hello! I'm Pyri...    │
│                             │
│ User: [their message]       │
│                             │
│ Pyri: [response]            │
│                             │
├─────────────────────────────┤
│ [Type a message...]    [▶]  │
└─────────────────────────────┘
```

### 5.4 Notes Tab

**Current state:** Shows "No highlights or notes yet. Select text to create highlights and add notes."

**Purpose:** Display ALL highlights and notes from the current reading session.

**Needs:**
- List all highlights with their location
- Each highlight shows: selected text, any user note, Pyri's response (if any)
- Click highlight → jumps to location in reading area

**UI Elements:**
```
┌─────────────────────────────┐
│ Ask Pyri | Notes | Obj...   │
├─────────────────────────────┤
│ Highlights & Notes          │
│                             │
│ ┌─────────────────────────┐ │
│ │ "Life began exhibiting  │ │
│ │ intelligent behavior    │ │
│ │ early in its story"     │ │
│ │ ─────────────────────── │ │
│ │ My note: Key claim      │ │
│ │ ─────────────────────── │ │
│ │ Pyri: This is Bennett's │ │
│ │ central argument...     │ │
│ │ [Jump to location]      │ │
│ └─────────────────────────┘ │
│                             │
│ ┌─────────────────────────┐ │
│ │ [Another highlight...]  │ │
│ └─────────────────────────┘ │
│                             │
└─────────────────────────────┘
```

### 5.5 Objectives Tab

**Current state:** Shows "No reading objectives yet. Generate one to start your focused reading session." with Generate/Create buttons and Complete Session button.

**Needs:**
- Auto-display inferred objective on session start
- Allow editing the objective
- [Generate] re-infers from book + Sketch
- [Create] allows manual entry
- [Complete Session] triggers AFTER phase

**UI Elements:**
```
┌─────────────────────────────┐
│ Ask Pyri | Notes | Obj...   │
├─────────────────────────────┤
│ Reading Objectives          │
│                             │
│ ┌─────────────────────────┐ │
│ │ "Understand how         │ │
│ │ intelligence evolved to │ │
│ │ inform Pyri's design"   │ │
│ │              [Edit] [✕] │ │
│ └─────────────────────────┘ │
│                             │
│ [✨ Generate]  [✎ Create]   │
│                             │
│ ─────────────────────────── │
│                             │
│ [☑ Complete Session]        │
│                             │
└─────────────────────────────┘
```

---

## 6. Journey 2 Flow — Detailed

### 6.1 BEFORE: Session Initialization

```
User opens book and navigates to chapter
                │
                ▼
┌───────────────────────────────────────────────────────────────────────────┐
│ STEP 1: Load User Data                                                    │
│ ────────────────────                                                      │
│ • Load User Sketch (from DB or STUB_USER_SKETCH)                          │
│ • Load User Lattice (from DB or STUB_INITIAL_LATTICE)                     │
│                                                                           │
│ If stub: Log "Using stub data — Journey 1 not implemented"                │
└───────────────────────────────────────────────────────────────────────────┘
                │
                ▼
┌───────────────────────────────────────────────────────────────────────────┐
│ STEP 2: Check/Create ChapterPreRead                                       │
│ ──────────────────────────────────                                        │
│ • Query: Does ChapterPreRead exist for this chapter_id?                   │
│   ├── YES: Load existing ChapterPreRead                                   │
│   └── NO:  Call LLM to extract ChapterPreRead                             │
│            Input: Full chapter text                                       │
│            Output: key_concepts, arguments, examples, connections         │
│            Save to DB for reuse                                           │
│                                                                           │
│ Note: This is objective-independent — same for all users reading chapter  │
└───────────────────────────────────────────────────────────────────────────┘
                │
                ▼
┌───────────────────────────────────────────────────────────────────────────┐
│ STEP 3: Infer Objective                                                   │
│ ─────────────────────                                                     │
│ • Call LLM to infer reading objective                                     │
│   Input: Book title, book description, Sketch.areas                       │
│   Output: Objective string                                                │
│                                                                           │
│ Example:                                                                  │
│   Book: "A Brief History of Intelligence"                                 │
│   Areas: ["Building Pyri...", "Cognitive science...", "AI/ML..."]         │
│   Output: "Understand how intelligence evolved to inform Pyri's design"   │
│                                                                           │
│ Note: Objective is mutable — user can edit in Objectives tab              │
└───────────────────────────────────────────────────────────────────────────┘
                │
                ▼
┌───────────────────────────────────────────────────────────────────────────┐
│ STEP 4: Build TargetLatticeDelta                                          │
│ ───────────────────────────────                                           │
│ • Call LLM to construct personalized Target                               │
│   Input:                                                                  │
│     - ChapterPreRead (what's in the chapter)                              │
│     - User's Lattice (what they already know)                             │
│     - Inferred Objective (why they're reading)                            │
│     - User's Sketch (how they learn)                                      │
│   Output:                                                                 │
│     - expected_new_nodes (concepts user should learn)                     │
│     - expected_strengthening (existing nodes that should grow)            │
│     - expected_new_edges (connections user should make)                   │
│     - priority_concepts (ordered by relevance to objective)               │
│     - engagement_signals (what to watch for during reading)               │
│                                                                           │
│ Note: Target is a HYPOTHESIS — gets updated as user exceeds/diverges      │
└───────────────────────────────────────────────────────────────────────────┘
                │
                ▼
┌───────────────────────────────────────────────────────────────────────────┐
│ STEP 5: Initialize Session                                                │
│ ────────────────────────                                                  │
│ • Create SessionTranscript (empty turns array)                            │
│ • Display inferred Objective in Objectives tab                            │
│ • User is ready to read                                                   │
└───────────────────────────────────────────────────────────────────────────┘
```

### 6.2 DURING: Reading + Engagement

**Primary mode:** Reactive to user engagement (user initiates, Pyri responds)

**Secondary mode:** Proactive signals (Pyri notices something, may surface it)

```
User is reading...
        │
        ├─────────────────────────────────────────────────────────────────┐
        │                                                                 │
        │  USER-INITIATED ENGAGEMENT                                      │
        │  ────────────────────────                                       │
        │                                                                 │
        ▼                                                                 │
┌───────────────────────┐     ┌───────────────────────┐                   │
│ User highlights text  │     │ User types in         │                   │
│ in Reading Area       │     │ Ask Pyri chat         │                   │
└───────────┬───────────┘     └───────────┬───────────┘                   │
            │                             │                               │
            │    ┌────────────────────────┘                               │
            │    │                                                        │
            ▼    ▼                                                        │
┌───────────────────────────────────────────────────────────────────────┐ │
│ CREATE TRANSCRIPT TURN                                                │ │
│ ────────────────────                                                  │ │
│ TranscriptTurn {                                                      │ │
│   turn_id: generate_uuid(),                                           │ │
│   timestamp: now(),                                                   │ │
│   trigger: {                                                          │ │
│     type: 'highlight' | 'question',                                   │ │
│     context: [surrounding text],                                      │ │
│     user_input: [what user said/wrote],                               │ │
│     location: [page/section]                                          │ │
│   }                                                                   │ │
│ }                                                                     │ │
└───────────────────────────────────────────────────────────────────────┘ │
            │                                                             │
            ▼                                                             │
┌───────────────────────────────────────────────────────────────────────┐ │
│ GENERATE PYRI RESPONSE (LLM Call)                                     │ │
│ ────────────────────────────────                                      │ │
│ Input:                                                                │ │
│   - trigger (what user did)                                           │ │
│   - User's current Lattice                                            │ │
│   - User's Sketch (learning patterns)                                 │ │
│   - TargetLatticeDelta (what user should learn)                       │ │
│   - Conversation history (previous turns)                             │ │
│   - Chapter context (surrounding text)                                │ │
│                                                                       │ │
│ LLM determines:                                                       │ │
│   1. What intervention type is appropriate?                           │ │
│   2. What should Pyri say?                                            │ │
│   3. Should Lattice be updated?                                       │ │
│                                                                       │ │
│ Output:                                                               │ │
│   - response_content: string                                          │ │
│   - intervention_type: string                                         │ │
│   - lattice_updates: LatticeUpdate[] (may be empty)                   │ │
└───────────────────────────────────────────────────────────────────────┘ │
            │                                                             │
            ▼                                                             │
┌───────────────────────────────────────────────────────────────────────┐ │
│ UPDATE TRANSCRIPT TURN                                                │ │
│ ────────────────────                                                  │ │
│ TranscriptTurn.pyri_response = {                                      │ │
│   content: [response text],                                           │ │
│   intervention_type: [type],                                          │ │
│   lattice_nodes_referenced: [node IDs mentioned],                     │ │
│   target_concepts_addressed: [which Target concepts touched]          │ │
│ }                                                                     │ │
└───────────────────────────────────────────────────────────────────────┘ │
            │                                                             │
            ▼                                                             │
┌───────────────────────────────────────────────────────────────────────┐ │
│ IF LATTICE UPDATE NEEDED                                              │ │
│ ────────────────────────                                              │ │
│ For each update in lattice_updates:                                   │ │
│   1. Create LatticeUpdateEvent (before/after, trigger)                │ │
│   2. Apply update to Lattice (via Graphiti for temporal tracking)     │ │
│   3. Update TargetLatticeDelta.actuals                                │ │
│      - Add to nodes_created or nodes_strengthened                     │ │
│      - If unexpected insight: add to user_exceeded                    │ │
└───────────────────────────────────────────────────────────────────────┘ │
            │                                                             │
            ▼                                                             │
┌───────────────────────────────────────────────────────────────────────┐ │
│ DISPLAY IN UI                                                         │ │
│ ─────────────                                                         │ │
│ • Show Pyri response in Ask Pyri chat                                 │ │
│ • If highlight: add to Notes tab with response                        │ │
│ • Update any visual indicators                                        │ │
└───────────────────────────────────────────────────────────────────────┘ │
            │                                                             │
            └─────────────────────────────────────────────────────────────┘
                                      │
                                      │
        ┌─────────────────────────────┴─────────────────────────────────┐
        │                                                               │
        │  PYRI-INITIATED (PROACTIVE) — ON BY DEFAULT                   │
        │  ──────────────────────────────────────────                   │
        │                                                               │
        │  Triggers:                                                    │
        │  • Zombie detection: No engagement for X seconds while        │
        │    scrolling through important content                        │
        │  • Hunch language: User types "I think maybe..." or           │
        │    "I'm not sure but..."                                      │
        │  • Section transition: User moves to new section              │
        │                                                               │
        │  Action: Create TranscriptTurn with trigger.type =            │
        │          'pyri_initiated', generate proactive prompt          │
        │                                                               │
        │  Note: Proactive intervention is ON by default but can        │
        │        be turned off in settings (tuning parameter)           │
        │                                                               │
        └───────────────────────────────────────────────────────────────┘
                                      │
                                      ▼
                        User clicks "Complete Session"
```

### 6.3 AFTER: Session Summary

```
User clicks "Complete Session"
                │
                ▼
┌───────────────────────────────────────────────────────────────────────────┐
│ STEP 1: Finalize Session                                                  │
│ ──────────────────────                                                    │
│ • Set SessionTranscript.ended_at = now()                                  │
│ • Calculate final TargetLatticeDelta.actuals.user_missed                  │
│   (concepts in Target that user never engaged with)                       │
└───────────────────────────────────────────────────────────────────────────┘
                │
                ▼
┌───────────────────────────────────────────────────────────────────────────┐
│ STEP 2: Generate Summary (LLM Call)                                       │
│ ─────────────────────────────────                                         │
│ Input:                                                                    │
│   - SessionTranscript (all turns)                                         │
│   - TargetLatticeDelta (predictions vs actuals)                           │
│   - All LatticeUpdateEvents from this session                             │
│                                                                           │
│ Output — Four Components:                                                 │
│                                                                           │
│ a. MIRROR: What user engaged with                                         │
│    "You highlighted 3 passages about valence and steering.                │
│     You asked about the relationship between dopamine and reward."        │
│                                                                           │
│ b. TARGET DELTA: What user may have missed                                │
│    "This chapter also covered serotonin's role in mood regulation         │
│     and the evolutionary origins of approach/avoid behavior.              │
│     You skimmed pages 45-52 quickly."                                     │
│                                                                           │
│ c. LATTICE GROWTH: What actually grew                                     │
│    "2 new mental models:                                                  │
│       • 'Valence as Navigation' (confidence: 0.4)                         │
│       • 'Dopamine as Reward Signal' (confidence: 0.3)                     │
│     1 strengthened:                                                       │
│       • 'Evolution as Optimizer' (+0.1 precision)"                        │
│                                                                           │
│ d. SKETCH UPDATES: What Pyri learned about user                           │
│    "You engaged deeply with mechanistic explanations.                     │
│     Added to patterns.responds_well_to: 'biological mechanisms'"          │
└───────────────────────────────────────────────────────────────────────────┘
                │
                ▼
┌───────────────────────────────────────────────────────────────────────────┐
│ STEP 3: Update Sketch                                                     │
│ ───────────────────                                                       │
│ Based on session patterns:                                                │
│   - If user asked many questions: engagement_style = 'questions_often'    │
│   - If user highlighted frequently: engagement_style = 'highlights_heavily│
│   - If user responded well to analogies: add to responds_well_to          │
│   - Update reading_pace based on time spent                               │
│                                                                           │
│ Save updated Sketch to DB                                                 │
└───────────────────────────────────────────────────────────────────────────┘
                │
                ▼
┌───────────────────────────────────────────────────────────────────────────┐
│ STEP 4: Display Summary                                                   │
│ ─────────────────────                                                     │
│ Show summary in UI (modal or panel — TBD)                                 │
│ User can review and close                                                 │
└───────────────────────────────────────────────────────────────────────────┘
```

---

## 7. Intervention Types (Presentation Choices, Not Mechanisms)

### 7.1 Key Principle: Top-Down, Not Bottom-Up

**The mechanism is Bayesian update.** There will be tens, if not hundreds, of different types of thoughts generated while reading. Trying to cover them bottom-up with separate flows is tiring and unreliable.

**Intervention types are presentation choices** — different ways Pyri can surface the same underlying Bayesian update to the user. The LLM chooses how to present based on:
- The nature of the update (confirm, exceed, gap, etc.)
- User's learning patterns (from Sketch: responds_well_to, struggles_with)
- User's stated preferences (reactive vs. proactive)
- Session context (depth in chapter, interaction count, etc.)

### 7.2 Mapping: Bayesian Outcomes → Presentation Options

| Bayesian Outcome | What Happened | Presentation Options |
|------------------|---------------|---------------------|
| **Evidence confirms predicted target** | User engaged with something in shadow graph | Acknowledge, Probe deeper, or stay silent |
| **Evidence exceeds prediction** | User made connection Pyri didn't predict | Celebrate, extend the connection, note for summary |
| **Evidence reveals gap** | User's understanding differs from shadow graph | Crystallize, probe, offer structural explanation |
| **Evidence insufficient** | Highlight alone, no signal of understanding | Acknowledge briefly, wait for more signal |
| **No engagement with priority concept** | User skipped important content | Preview question, gentle redirect, or note for AFTER |

### 7.3 Intervention Type Vocabulary

These are **not separate mechanisms** — they're a vocabulary for how Pyri communicates. The LLM selects based on context.

| Type | When Appropriate | Example Response |
|------|------------------|------------------|
| **Acknowledge** | Simple highlight, evidence insufficient for deeper update | "Good catch. This is Bennett's key claim about pre-brain intelligence." |
| **Probe** | Evidence suggests partial understanding, need more signal | "What do you make of this? How does it connect to what you know about evolution?" |
| **Crystallize Hunch** | User expresses half-formed thought, evidence shows emerging understanding | "It sounds like you're sensing that intelligence doesn't require consciousness. Is that what you're intuiting?" |
| **Structural Explanation** | User asks about organization, evidence shows confusion about flow | "Bennett puts this here because he needs to establish that intelligence predates brains before explaining the five breakthroughs." |
| **Analogy Extension** | Evidence shows user making cross-domain connection (exceeds prediction) | "That's a great connection to reinforcement learning in AI. If this analogy holds, it would predict that reward signals are fundamental to any intelligent system." |
| **List Compression** | Evidence shows user struggling with dense content | "That's a lot of neurotransmitters. Let me help chunk them: Approach signals (dopamine), Avoid signals (serotonin, stress hormones), Homeostatic signals (hunger, thirst)." |
| **Context Recall** | Evidence shows user encountering concept that builds on prior | "Remember the discussion of valence from Chapter 2? This builds on that by showing how approach/avoid became more sophisticated in vertebrates." |
| **Preview Question** | Proactive: User approaching important section, no engagement yet | "Before you read about the Cambrian explosion, consider: What would it take for organisms to need a completely new kind of intelligence?" |

### 7.4 Preview Question — Detailed Trigger Conditions

Preview Questions are the one **proactive** intervention type. They require careful trigger conditions to avoid feeling like homework (per Implication #4: Challenge Aesthetics).

**Trigger Conditions (ALL must be true):**
1. User has initiated a section transition (said "I'm going to read the next section" or similar)
2. There is relevant prior discussion to connect to (user has engaged with related concepts)
3. User's Sketch suggests they want scaffolding (`responds_well_to` includes preview-type patterns)

**Bayesian Framing:**
- Summarize the prior: "You've built a mental model of X from [sources]"
- Frame as update opportunity: "Your prior meets new evidence — see how it updates"
- Offer 2-4 specific questions to hold while reading
- Step back: Don't lecture — let the user read and return

**Example Response:**
```
"You've already built a mental model of functionalism from Block, Seth, and
our discussion. Now you get to test it against J-L's 1983 version.

It'll be interesting to see:
1. Does J-L's functionalism align with what we discussed?
2. Does he anticipate Block's critique (mechanism matters)?
3. Any surprises we didn't cover?

Take your time — I'll be here when you want to discuss."
```

**Critical:** If user hasn't indicated they want preview scaffolding, stay silent. The user leads; Pyri follows.

### 7.5 Personalization via Sketch

The same Bayesian update can be surfaced differently for different users:

| User Pattern (from Sketch) | Preferred Presentation Style |
|---------------------------|------------------------------|
| `responds_well_to: "Socratic questioning"` | More probes, crystallizing hunches |
| `responds_well_to: "Structural explanations"` | More context recall, structural explanations |
| `struggles_with: "Dense lists"` | More list compression |
| `engagement_style: "questions_often"` | Wait for user to ask, less proactive |
| `engagement_style: "highlights_heavily"` | More acknowledgments, occasional probes |

---

## 8. Behavior Tests

### 8.1 BEFORE Phase Tests

| ID | Test Name | Setup | Action | Pass Condition |
|----|-----------|-------|--------|----------------|
| **BT-BEFORE-1** | Cold start viable | New user, stub Lattice, Chapter 1 | Load session | ChapterPreRead generated, TargetLatticeDelta built, no errors |
| **BT-BEFORE-2** | ChapterPreRead extraction | Chapter 1 text | Call extractChapterPreRead() | Returns valid ChapterPreRead with key_concepts, arguments, examples |
| **BT-BEFORE-3** | Objective inference | Book: "A Brief History of Intelligence", Sketch: stub | Call inferObjective() | Returns relevant objective string mentioning intelligence/cognition/AI |
| **BT-BEFORE-4** | TargetLatticeDelta construction | ChapterPreRead + stub Lattice + inferred objective | Call buildTargetLatticeDelta() | Returns expected_new_nodes, expected_strengthening, priority_concepts |
| **BT-BEFORE-5** | Objective displayed | Session initialized | Check Objectives tab | Inferred objective visible, Edit button present |

### 8.2 DURING Phase Tests

| ID | Test Name | Setup | Action | Pass Condition |
|----|-----------|-------|--------|----------------|
| **BT-DURING-1** | Highlight response | Session active | User highlights text | Pyri responds in <5 seconds with relevant response |
| **BT-DURING-2** | Chat message response | Session active | User types "What does valence mean?" | Pyri responds in <5 seconds with explanation |
| **BT-DURING-3** | Transcript recording | Session active | User makes 3 interactions | SessionTranscript.turns has 3 entries with complete data |
| **BT-DURING-4** | Lattice node creation | Session active | User discusses new concept deeply | New LatticeNode created with confidence < 0.5 |
| **BT-DURING-5** | Lattice node update | Session active, user has existing node | User demonstrates understanding | Node properties increase, confidence increases |
| **BT-DURING-6** | LatticeUpdateEvent logged | Any Lattice change | Check DB | LatticeUpdateEvent exists with before/after/trigger |
| **BT-DURING-7** | Target tracking | Session active | User engages with expected concept | TargetLatticeDelta.actuals updated |
| **BT-DURING-8** | Highlight appears in Notes | User highlights text | Check Notes tab | Highlight visible with text, location, and any Pyri response |

### 8.3 AFTER Phase Tests

| ID | Test Name | Setup | Action | Pass Condition |
|----|-----------|-------|--------|----------------|
| **BT-AFTER-1** | Summary generation | Session with 5+ interactions | Click "Complete Session" | Summary displayed with all four components |
| **BT-AFTER-2** | Mirror accuracy | Session with 3 highlights | Generate summary | Mirror lists all 3 highlights correctly |
| **BT-AFTER-3** | Target delta accuracy | Session where user skipped 2 concepts | Generate summary | Target delta mentions the 2 missed concepts |
| **BT-AFTER-4** | Lattice growth display | Session with 2 new nodes | Generate summary | Summary shows "2 new mental models" with names |
| **BT-AFTER-5** | Sketch update | Session with many questions | Complete session | Sketch.patterns.engagement_style reflects behavior |
| **BT-AFTER-6** | Session finalized | Complete session | Check DB | SessionTranscript.ended_at is set |

### 8.4 Multi-Session Tests

| ID | Test Name | Setup | Action | Pass Condition |
|----|-----------|-------|--------|----------------|
| **BT-MULTI-1** | Lattice persistence | Complete Session 1, start Session 2 | Load Lattice | Session 2 has nodes from Session 1 |
| **BT-MULTI-2** | Sketch persistence | Session 1 updates Sketch, start Session 2 | Check Sketch | Session 2 has updated patterns |
| **BT-MULTI-3** | Target adaptation | Session 1 covered concept X, start Session 2 same chapter | Check Target | Target doesn't re-expect X as new |
| **BT-MULTI-4** | Confidence accumulation | Engage with same concept in Sessions 1, 2, 3 | Check node | Confidence increases across sessions |

---

## 9. Implementation Components

### 9.1 Backend Services

| Service | File | Responsibility |
|---------|------|----------------|
| **ChapterPreReadService** | `src/services/chapterPreReadService.ts` | Extract ChapterPreRead from chapter text (LLM call), cache results |
| **ObjectiveInferenceService** | `src/services/objectiveInferenceService.ts` | Infer reading objective from book + Sketch (LLM call) |
| **TargetDeltaService** | `src/services/targetDeltaService.ts` | Build TargetLatticeDelta from ChapterPreRead + Lattice + Objective |
| **ResponseService** | `src/services/responseService.ts` | Generate Pyri responses (LLM call), determine intervention type |
| **SummaryService** | `src/services/summaryService.ts` | Generate session summary (LLM call) |
| **LatticeService** | `src/services/latticeService.ts` | Lattice CRUD operations, Graphiti integration for temporal tracking |
| **TranscriptService** | `src/services/transcriptService.ts` | SessionTranscript management, turn recording |
| **SketchService** | `src/services/sketchService.ts` | Sketch CRUD, pattern updates |

### 9.2 Frontend Components

| Component | File | Responsibility |
|-----------|------|----------------|
| **AskPyri** | `src/components/AskPyri.tsx` | Chat interface, send/receive messages |
| **Notes** | `src/components/Notes.tsx` | Display all highlights and notes |
| **Objectives** | `src/components/Objectives.tsx` | Display/edit objective, Complete Session button |
| **SessionSummary** | `src/components/SessionSummary.tsx` | Display AFTER summary |
| **ReadingArea** | `src/components/ReadingArea.tsx` | Text selection, highlight creation |

### 9.3 State Management

| Store | File | State Managed |
|-------|------|---------------|
| **SessionStore** | `src/stores/sessionStore.ts` | Current session, transcript, Target |
| **LatticeStore** | `src/stores/latticeStore.ts` | User's Lattice (nodes, edges) |
| **SketchStore** | `src/stores/sketchStore.ts` | User's Sketch |

### 9.4 Database Collections

| Collection | Schema | Notes |
|------------|--------|-------|
| **sketches** | Sketch | One per user |
| **chapter_prereads** | ChapterPreRead | One per chapter, reusable |
| **sessions** | SessionTranscript | One per reading session |
| **lattice_update_events** | LatticeUpdateEvent | Append-only log |
| **Graphiti** | LatticeNode, LatticeEdge | Temporal graph (Neo4j) |

---

## 10. Graphiti Integration

Per ADR-010, we use Graphiti for temporal Lattice tracking.

### 10.1 Why Graphiti

- **Temporal versioning:** Tracks when facts were true, not just current state
- **History preservation:** Property changes create new edges, old edges preserved
- **Point-in-time queries:** "What did user understand on Day 5?"
- **Evolution visualization:** "How did this mental model grow over time?"

### 10.2 Setup

```bash
pip install graphiti-core
```

Requirements:
- Python 3.10+
- Neo4j 5.26+ (already configured)
- OpenAI API key (already configured)

### 10.3 Usage Pattern

```python
# When Lattice node is created or updated
async def update_lattice_node(node: LatticeNode, change_reason: str):
    # Graphiti handles temporal metadata automatically
    # Old edges get t_invalid set, new edges created with t_valid
    await graphiti.add_episode(
        name=f"lattice_update_{node.id}",
        episode_body=json.dumps({
            "node": node.dict(),
            "reason": change_reason
        }),
        reference_time=datetime.now()
    )
```

---

## 11. Demo Scenario

**Book:** A Brief History of Intelligence by Max Bennett
**Implementation chapter:** Chapter 1 (The World Before Brains) — tests cold start
**Demo chapter:** Chapter 2 (The Birth of Good and Bad) — richer content

### 11.1 Demo Script

1. **User opens book**
   - System loads stub Sketch and Lattice
   - System extracts ChapterPreRead for Chapter 1
   - System infers objective: "Understand how intelligence evolved to inform Pyri's design"
   - System builds TargetLatticeDelta

2. **User navigates to Chapter 2**
   - System extracts ChapterPreRead for Chapter 2 (if not cached)
   - System rebuilds TargetLatticeDelta for Chapter 2

3. **User highlights:** "Life began exhibiting intelligent behavior early in its story"
   - TranscriptTurn created
   - Pyri responds: "This is Bennett's key claim — intelligence predates brains. What's your reaction?"

4. **User types:** "I think he means something specific by 'intelligent behavior'"
   - Pyri (crystallizing hunch): "Exactly. He's defining intelligence as adaptive response to environment, not conscious thought. This connects to his five breakthroughs framework."
   - LatticeNode created: "Intelligence as Adaptive Response" (confidence: 0.3)

5. **User continues reading, highlights valence discussion**
   - Pyri responds with explanation of approach/avoid
   - LatticeNode created: "Valence as Navigation" (confidence: 0.35)

6. **User clicks "Complete Session"**
   - Summary shows:
     - Mirror: "You explored Bennett's definition of intelligence and the concept of valence"
     - Target delta: "Chapter also covered serotonin — you might revisit pages 38-42"
     - Lattice growth: "2 new mental models, 1 strengthened edge"
     - Sketch: "You engage well with mechanistic explanations"

---

## 12. Open Questions

These must be answered before or during implementation. Do not assume — ask.

| # | Question | Options | Impact |
|---|----------|---------|--------|
| 1 | When user highlights, should "Ask Pyri" be automatic or require click? | Auto / Click required | UX friction |
| 2 | Zombie detection: show indicator in UI, or just note for AFTER? | Visual indicator / AFTER only | Intrusiveness |
| 3 | When user edits objective, rebuild TargetLatticeDelta? | Yes / No | Compute cost |
| 4 | Summary display: modal overlay or inline panel? | Modal / Panel | UI layout |
| 5 | Latency target for LLM responses? | <3s / <5s / <10s | UX and cost |

---

## 13. Appendix: LLM Prompt Templates

### 13.1 ChapterPreRead Extraction

```
You are analyzing a book chapter to extract its key content.

Chapter text:
{chapter_text}

Extract the following in JSON format:
1. key_concepts: Main ideas introduced (name, description, location, importance)
2. arguments: Logical claims made (claim, supports, location, strength)
3. examples: Concrete illustrations (concept_illustrated, description, location)
4. connections_to_prior: References to earlier material (from_concept, to_prior, relationship)

Be thorough but concise. Focus on concepts that would help a reader build mental models.
```

### 13.2 Objective Inference

```
You are helping a reader understand why they're reading this book.

Book: {book_title}
Description: {book_description}
Reader's areas of interest: {sketch_areas}

Infer a specific, actionable reading objective that connects the book to the reader's interests.
Output a single sentence starting with "Understand..." or "Learn..." or "Explore..."
```

### 13.3 Response Generation (with Bayesian Update per ADR-014)

```
You are Pyri, a reading companion that helps users build mental models through Socratic dialogue.

Every interaction is Bayesian inference: Prior + Evidence = Posterior.

=== PRIOR (User's Current State) ===
User's current Lattice nodes (relevant to this interaction):
{lattice_summary}

User's learning patterns:
{sketch_patterns}

=== EVIDENCE (This Interaction) ===
- Trigger: {trigger_type} (highlight/question/comment)
- User highlighted: {highlighted_text}
- Surrounding text: {surrounding_context}
- User's message (if any): {user_message}
- Conversation so far: {conversation_history}

=== CONTEXT ===
- What user should learn from this chapter (shadow graph): {target_summary}

=== YOUR TASK ===

1. Generate a response that:
   - Acknowledges what the user noticed
   - Probes their understanding OR crystallizes their hunch OR connects to prior knowledge
   - Keeps response concise (2-4 sentences)

2. Determine the POSTERIOR (Bayesian update):
   - What nodes are affected by this evidence?
   - For each affected node, how do properties change?
   - Is a new node needed?
   - Is a new edge needed?
   - Or is this evidence not significant enough to update the prior?

=== OUTPUT FORMAT ===

intervention_type: one of [acknowledge, probe, crystallize_hunch, structural_explanation, analogy_extension, list_compression, context_recall]

bayesian_update:
  reasoning: "Why this evidence does/doesn't shift the prior"
  outcome: "no_change" | "property_update" | "confidence_update" | "new_node" | "new_edge"
  updates: [
    {
      node_id: "...",
      property_changes: { sensitivity: {from: 0.3, to: 0.4}, ... },
      confidence_change: {from: 0.3, to: 0.5},
      reason: "User articulated concept in own words"
    }
  ]
  new_nodes: [ { name: "...", initial_properties: {...}, reason: "..." } ]
  new_edges: [ { source: "...", target: "...", relationship: "...", reason: "..." } ]
```

---

## 14. Change Log

| Date | Version | Change |
|------|---------|--------|
| 2026-01-19 | 1.0 | Initial version |
| 2026-01-21 | 1.1 | Added ADR references (011-014); Updated Section 2.3 with Bayesian core principle; Added Section 2.5 Shadow Graph Architecture; Updated LatticeEdge schema with labels; Updated Section 4.4 with Bayesian framing; Updated Response Generation prompt with Bayesian update structure |
| 2026-01-21 | 1.2 | **Gap 5:** Three-Step Implementation Flow; **Gap 6:** Objectives as Mental Models; **Gap 7:** Async pre-processing; **Gap 8:** Intervention types as presentation choices; **Gap 9:** Reading queue added to Sketch (simple utility list); **Gap 12:** Johnson-Laird cognitive science foundation |
| 2026-01-21 | 1.3 | **Implications scrub:** Added `related_nodes` to ReadingQueueItem (#6); Added verification metadata to ChapterPreRead (#5); Added Section 7.4 Preview Question detailed trigger conditions (#11) |
