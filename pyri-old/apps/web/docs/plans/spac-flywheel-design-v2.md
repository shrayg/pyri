# SPAC Flywheel Design v2: The Self-Improving Extraction Loop

**Date:** 2026-02-09
**Status:** Design complete, pending implementation planning
**Supersedes:** `pyri-self-improving-system-spec.md` (v1, 2026-02-04)
**Method:** 18-thought Sequential Thinking session with 2 founder feedback checkpoints + analyst critique
**Prompt:** `sequential-thinking-flywheel-prompt-v2.md`

---

## Executive Summary

Pyri's core thesis: LLMs can observe natural conversation and infer the reader's mental model structure as a graph. This was impossible before LLMs. The graph doesn't need to start right — it needs to start, measure itself honestly, and get right fast.

This document designs the **Extraction Loop** (Loop 1) — the self-improving system that maps a reader's understanding and converges toward accuracy over time. Loop 2 (Analysis/Mentoring) depends on Loop 1 producing a reasonably accurate graph and is deferred.

**What changed from v1:**
- Behavioral observation replaces direct property-setting (per Dr. Omar's review)
- 6 feedback mechanisms replace the single prediction-and-surprise loop
- Existing 6-stage pipeline is augmented, not replaced
- Properties are computed from accumulated behavioral evidence, not set by the Extractor
- Phase 1 = the entire extraction loop (extraction + feedback + measurement), not just the Extractor in isolation

---

## 1. Theoretical Foundations

### 1.1 Why Graph Structure?

Johnson-Laird (1983) theorized that cognition is structural manipulation of mental models — not logic, not a bag of facts, but connected representations. The brain builds the simplest model that fits the evidence (Principle of Economy), fills gaps with defaults, and revises only when forced by counterexamples.

The key insight: **edges are the deeper product, not nodes.** A novice and an expert may know the same concepts, but the expert has dense cross-connections between them. Learning is edge formation that transforms topology from fragmented to integrated.

### 1.2 Marr's Three Levels (via Tom Griffiths)

Following David Marr's framework, Pyri operates at two levels:

- **Computational level:** What does understanding a book look like structurally? What's the input/output of comprehension?
- **Algorithmic level:** How does the reader build and revise mental models through reading and conversation? This is where Johnson-Laird lives.

The implementation level (neurons) is irrelevant for Pyri. We mirror the WHAT (structure of understanding) and the HOW (how it gets built), not the substrate.

### 1.3 Resource Rationality

Griffiths' key insight: humans optimize given cognitive constraints. The reader doesn't need a perfect mental model — they need one that's good enough given their resources. Similarly, Pyri's graph doesn't need to be complete — it needs to be accurate at the level of abstraction that matters for the reader's learning goals.

This means: if a reader knows a high-level concept, Pyri doesn't need to map every sub-component. The graph stays at the level where the reader is actively building understanding.

### 1.4 Inductive Bias

Children learn language in 5 years; LLMs need the equivalent of 5,000-50,000 years of speech. The difference is prior structure that constrains learning. Pyri's **shadow graph** (the expert concept map generated during pre-reading) serves as an inductive bias — it tells the system what concepts matter and how they relate, so extraction doesn't start from zero.

### 1.5 Actionable Research Triage

From two deep research reports, here's what's actionable now vs. deferred:

| Framework | Verdict | Rationale |
|-----------|---------|-----------|
| Kintsch's Construction-Integration | **Use now** | Validates graph approach to comprehension; construction phase = node activation, integration phase = spreading activation that strengthens coherent connections and weakens incoherent ones |
| Simple Belief Propagation | **Use now** | One observation updates many nodes via graph structure; well-suited for sparse data |
| Behavioral labeling (Dr. Omar) | **Use now** | Labels what reader DOES, not abstract properties; verifiable, F1-scorable |
| Algebraic connectivity (lambda-2) | **Defer to Loop 2** | Measures integration quality, but premature on small graphs; the unsolved problem is building an accurate graph, not analyzing it |
| Persistent Homology | **Defer to Phase 3+** | Strongest formalization of "knowledge gaps as topological cavities" (Sizemore et al. 2018), but requires mature graphs |
| Free Energy Principle | **Theoretical backdrop** | Explains WHY properties exist (energy-efficiency optimization) but doesn't prescribe HOW to measure them |
| Graph Signal Processing | **Defer** | Bandlimited reconstruction needs denser graphs than Phase 1 will produce |

---

## 2. Architecture: Three Layers Around an Existing Pipeline

The design does NOT replace the existing 6-stage graph update pipeline (`graph_update_pipeline.py`). It wraps three layers around it:

```
┌─────────────────────────────────────────────────────────┐
│                LAYER 3: SELF-IMPROVEMENT                │
│  DSPy optimization of extraction based on feedback      │
│  (BootstrapFewShot → MIPROv2 as data grows)            │
└──────────────────────────┬──────────────────────────────┘
                           │ training signal
┌──────────────────────────┴──────────────────────────────┐
│                LAYER 2: FEEDBACK                        │
│  6 mechanisms generating 3 evidence types               │
│  Convergence tracking via rolling metrics               │
└──────────────────────────┬──────────────────────────────┘
                           │ evidence
┌──────────────────────────┴──────────────────────────────┐
│                LAYER 1: EXECUTION                       │
│  Behavioral Extractor + Existing 6-Stage Pipeline       │
│  conversation + lattice_state → behavioral_labels       │
│  → existing pipeline augmented with behavioral input    │
└─────────────────────────────────────────────────────────┘
```

### Why Augment, Not Replace

The existing pipeline (`graph_update_pipeline.py`) already handles:
- **DISTILL**: Semantic block extraction from text
- **EXTRACT**: Candidate node and edge identification
- **RESOLVE**: 3-tier entity resolution (exact → embedding ≥0.85 → LLM 0.70-0.85)
- **EVALUATE+CONNECT**: Critical evaluation and edge detection
- **CALIBRATE**: Property initialization/update with bounded functions
- **PERSIST**: Atomic Neo4j transaction

This pipeline currently processes **book text** (shadow graph construction). The SPAC system extends it to also process **reader conversation** — extracting behavioral signals from what the reader says and does, then feeding those signals into the existing pipeline stages where appropriate.

---

## 3. Layer 1: Execution

### 3.1 The Behavioral Extractor

**Purpose:** After each conversation turn, label observable behaviors that reveal mental model structure.

**Why behaviors, not properties:** Dr. Omar's key insight — instead of trying to set abstract property values (sensitivity = 0.7), label concrete observables: "reader connected X to Y unprompted," "reader paused at concept Z," "reader corrected a previous assumption." Properties emerge from accumulated behavior patterns.

**Input:**
```
conversation_turn: str          # The reader's message
conversation_history: str       # Recent context (last 5 turns)
lattice_state: LatticeSnapshot  # Current nodes, edges, properties
reading_context: ReadingContext  # Current chapter, section, thesis
```

**Why the Extractor sees lattice state:** This is the Bayesian argument — prior + evidence = posterior. The current lattice IS the prior. Without it, the Extractor cannot distinguish "reader demonstrated a NEW connection" from "reader referenced an EXISTING connection." The existing pipeline already operates this way (Stage 3 RESOLVE checks against existing nodes).

**Output:**
```python
@dataclass
class BehavioralExtraction:
    """What the reader demonstrably did in this turn."""

    # Concept engagement
    concepts_used_correctly: List[ConceptUse]      # Reader applied concept accurately
    concepts_used_incorrectly: List[ConceptUse]    # Reader misapplied concept
    concepts_mentioned_with_hesitation: List[str]   # Uncertainty markers detected

    # Connection evidence
    connections_demonstrated: List[ConnectionEvidence]  # Reader linked X to Y
    connections_confused: List[ConnectionEvidence]       # Reader conflated or mislinked

    # Model revision signals
    assumptions_surfaced: List[str]        # Reader made an assumption explicit
    corrections_made: List[Correction]     # Reader revised a prior belief
    questions_asked: List[ReaderQuestion]  # What the reader wanted to know

    # Meta-signals
    engagement_level: str                  # "deep" | "surface" | "disengaged"
    is_organic: bool                       # True = reader-initiated, False = prompted by Pyri

    # Provenance
    evidence_quotes: List[str]            # Direct quotes supporting each label
    confidence: float                     # Overall extraction confidence [0, 1]
```

**Why `is_organic` matters:** An organic connection (reader links concepts unprompted) is stronger evidence than a prompted one (reader responds to Pyri's suggestion). This distinction is critical for accurate property computation and prevents the system from inflating its own effectiveness.

### 3.2 Integration with Existing Pipeline

The Behavioral Extractor outputs feed into the existing pipeline at specific stages:

| Existing Stage | How Behavioral Data Augments It |
|----------------|--------------------------------|
| EXTRACT (Stage 2) | `concepts_used_correctly` → candidate nodes with higher confidence; `connections_demonstrated` → candidate edges with behavioral evidence |
| RESOLVE (Stage 3) | No change — entity resolution works the same |
| EVALUATE+CONNECT (Stage 4) | `connections_confused` → edges to weaken or flag; `corrections_made` → trigger re-evaluation |
| CALIBRATE (Stage 5) | Behavioral labels feed property computation (see Section 5) instead of direct LLM property-setting |
| PERSIST (Stage 6) | Store behavioral labels alongside graph delta for feedback loop |

### 3.3 Separating Book-Text vs. Reader-Conversation Processing

The existing pipeline processes **book text** (author's content → shadow graph). The SPAC extension processes **reader conversation** (reader's responses → reader lattice updates). These are distinct inputs requiring distinct handling:

| Dimension | Book Text Processing | Reader Conversation Processing |
|-----------|---------------------|-------------------------------|
| Source | Author's published text | Reader's natural language |
| Graph target | Shadow graph (`pyri_target` nodes) | Reader lattice (`pyri_reader` nodes) |
| Confidence | High (author is authoritative) | Variable (reader may be wrong) |
| Signal type | Propositional content | Behavioral evidence |
| Frequency | Once per section (batch) | Every conversation turn (streaming) |

---

## 4. Layer 2: Feedback

The extraction loop has **6 feedback mechanisms** that provide **3 independent evidence types**. This triangulation is critical — any single mechanism can be noisy, but convergence across three evidence types is strong signal.

### 4.1 Evidence Type 1: Empirical (predict and test)

#### Mechanism A: Predictive Testing

The core evaluation loop from v1, refined:

1. From current lattice state, generate a **falsifiable prediction**: "Reader CAN explain concept X but CANNOT connect X to Y"
2. In the next natural conversation opportunity, ask a question that tests this prediction (embedded naturally, not as a quiz)
3. Compare prediction to observation
4. Log: prediction, test, result, confidence

**Key design choice:** Predictions are generated about what the reader **cannot** do, not just what they can. Absences are harder to predict and more informative when correct.

**Metric:** Rolling prediction accuracy (window of last 20 predictions). This is the primary convergence indicator.

#### Mechanism B: Annotation Bootstrapping

The reader has **thousands of existing annotations** (Readwise highlights, margin notes) from books they've already read. These are pre-labeled behavioral signals — ground truth about what the reader found meaningful at the time of reading.

**Process:**
1. Import reader's existing annotations (Readwise integration already exists)
2. Run the Behavioral Extractor on each annotation as if it were a conversation turn
3. The extracted behaviors bootstrap the reader's lattice with historical evidence
4. Compare the bootstrapped lattice against the reader's current conversation behavior
5. Discrepancies reveal either: (a) the Extractor is wrong, or (b) the reader's understanding has changed since the annotation

**Why this is powerful:** It provides training data for the Extractor from a domain where partial ground truth exists (the reader chose to highlight THESE passages, not others). It also cold-starts the lattice with meaningful structure rather than starting from zero.

#### Mechanism C: Reader Micro-Feedback

Lightweight signals the reader gives naturally or with minimal friction:

- **Explicit:** "That's not what I meant" / "Yes, exactly" / "I already know that"
- **Behavioral:** Reader ignores a suggestion (negative signal), reader builds on a suggestion (positive signal), reader corrects Pyri's characterization
- **Graph visualization:** Reader views their knowledge graph and flags inaccuracies (Phase 2+ — the reader IS the ground truth)

**Design principle:** Never interrupt the reading experience for feedback. Micro-feedback is harvested from natural conversation, not solicited via forms or ratings.

### 4.2 Evidence Type 2: Structural (internal consistency)

#### Mechanism D: Internal Consistency Checks

The lattice must be internally coherent. Structural inconsistencies reveal extraction errors:

- **Prerequisite violations:** Reader demonstrates understanding of "differential equations" but lattice shows no mastery of "algebra" → either the extraction of algebra is wrong (underestimate) or the differential equations extraction is wrong (overestimate)
- **Temporal consistency:** Reader's demonstrated understanding shouldn't decrease without a reason (confusion, misremembering). If the lattice shows a concept weakening without behavioral evidence, the extractor may be oscillating
- **Cross-reference coherence:** If the reader correctly uses concept X in three different contexts, confidence should be high. If high confidence comes from a single observation, it's fragile

**Implementation:** Rules engine (not LLM) that flags structural anomalies. These flags become training signal — the Extractor shouldn't produce structurally incoherent outputs.

### 4.3 Evidence Type 3: Theoretical (cognitive science constraints)

#### Mechanism E: Re-Extraction

As the Extractor improves, re-process historical conversations with the improved version:

1. After each optimization cycle, re-extract the last N conversations
2. Compare new extractions to original extractions
3. Differences reveal where the old extractor was wrong (assuming the new one is better)
4. Large differences in early conversations (when the extractor was worst) are expected
5. Diminishing differences over time indicate convergence

**Caution:** This mechanism provides comparative signal (better vs. worse), not absolute ground truth. It only works if the extractor is actually improving — which Mechanisms A-D must confirm.

#### Mechanism F: Theoretical Constraint Checking

The extracted graph must conform to known cognitive science laws. Violations indicate extraction errors:

| Constraint | Source | What It Tests |
|-----------|--------|---------------|
| **Parsimony** | Johnson-Laird | The simplest model fitting the evidence. If the lattice is more complex than the reader's demonstrated behavior warrants, the extractor is over-extracting |
| **Coherence** | Kintsch CI model | Strongly activated concepts should connect to each other. Isolated high-confidence nodes suggest extraction error |
| **Small-world structure** | Cognitive networks literature | Knowledge networks empirically show small-world topology (high clustering, short path lengths). Extracted graphs that violate this are suspect |
| **Resource rationality** | Griffiths | The reader's graph should be plausible given their reading history and demonstrated effort. A lattice showing deep mastery after one chapter is implausible |
| **Hierarchical organization** | Chi et al. (1981) | Expert knowledge is hierarchically organized. A flat graph with no hierarchical structure after extended reading suggests the extractor is missing abstraction levels |

**Implementation:** Constraint checker runs after each extraction cycle. Violations don't override the extractor — they produce warning signals that accumulate into training data.

### 4.4 Convergence Tracking

**The system is converging if and only if:**
1. Prediction accuracy (Mechanism A) shows upward trend over a 20-prediction window
2. Internal consistency violations (Mechanism D) decrease over time
3. Re-extraction deltas (Mechanism E) diminish over time
4. Theoretical constraint violations (Mechanism F) decrease over time

**The system is NOT converging if:**
- Prediction accuracy oscillates (extractor is unstable)
- Prediction accuracy is flat (extractor isn't learning from feedback)
- Consistency violations increase (extraction is getting worse)
- Re-extraction deltas don't diminish (no systematic improvement)

**Minimum instrumentation from Day 1:**
- Every extraction logged with timestamp, input hash, output, confidence
- Every prediction logged with prediction, test, result
- Rolling accuracy computed after every prediction
- Dashboard showing all four convergence indicators

---

## 5. Computed Properties

### 5.1 From SBAPL to Three Phase-1 Properties

The original SPAC spec defined 5 node properties (Sensitivity, Bandwidth, Automaticity, Precision, Latency — "SBAPL"). Analysis reveals that Automaticity and Latency are not measurable from text-based interaction (they require real-time behavioral observation), so Phase 1 uses 3 properties:

| Property | What It Measures | Computed From |
|----------|-----------------|---------------|
| **Precision** | How accurately the reader understands this concept | Ratio of correct uses to total uses; quality of connections made; correction history |
| **Richness** | How many meaningful connections the reader has built to/from this concept | Edge count weighted by edge confidence; cross-domain connections weighted higher |
| **Sensitivity** | How readily the reader activates this concept in relevant contexts | Frequency of organic (unprompted) use in appropriate contexts; response to prompts about the concept |

### 5.2 Property Computation

Properties are **computed from accumulated behavioral observations**, not set directly by the Extractor. This is the fundamental shift from v1.

```
Precision(node) = f(
    correct_uses / total_uses,
    weighted_correction_history,
    confidence_of_connections_involving_node
)

Richness(node) = f(
    count(edges_with_behavioral_evidence),
    cross_domain_edge_bonus,
    edge_confidence_weights
)

Sensitivity(node) = f(
    organic_activations / relevant_opportunities,
    recency_of_last_activation,
    activation_in_novel_contexts
)
```

The existing `bounded_increase` / `bounded_decrease` functions in `graph_update_pipeline.py` remain useful for ensuring properties move asymptotically toward bounds rather than jumping.

### 5.3 Why Not Set Properties Directly?

Three reasons:

1. **Verifiability.** Behavioral labels are verifiable ("did the reader connect X to Y?" — yes/no). Property values are not ("is the reader's precision for X really 0.72?" — no way to check).

2. **Optimization target.** DSPy can optimize the Extractor against behavioral label accuracy (F1 score). It cannot meaningfully optimize against property value accuracy because there's no ground truth for property values.

3. **Auditability.** When a property value seems wrong, you can trace it back to specific behavioral observations and identify which observation was misclassified. With direct property-setting, wrong values have no audit trail.

---

## 6. The Two Graphs

### 6.1 Shadow Graph as Domain Reference

The **shadow graph** (already implemented) represents the expert understanding of the book. It's constructed during pre-reading by processing the book's content through the existing 6-stage pipeline. Shadow nodes are typed `pyri_target`.

For Phase 1, the shadow graph serves as the **domain reference** (the inductive bias). It answers: "What concepts does this book contain, and how do they relate?" This is the structure that the reader's lattice should eventually approximate (for a successful learner).

A full **Domain Graph** (a curated, authoritative concept map independent of any specific book) is deferred to Phase 2+. The shadow graph is sufficient for Phase 1 because each reading session is book-scoped.

### 6.2 Reader Lattice as Behavioral Record

The **reader lattice** represents the reader's demonstrated understanding. Reader nodes are typed `pyri_reader`. Every node and edge carries behavioral provenance — the specific observations that justify its existence and properties.

### 6.3 Convergence Between Graphs

Over time, a successful learner's reader lattice should structurally approximate the shadow graph (at the reader's appropriate level of abstraction). The gap between the two graphs is measurable:

- **Missing nodes:** Concepts in the shadow graph that don't appear in the reader lattice
- **Missing edges:** Connections the book establishes that the reader hasn't demonstrated
- **Excess edges:** Connections the reader has made that the book doesn't establish (these may be valuable cross-domain connections, not errors)

This gap informs Loop 2 (Analysis/Mentoring) — which interventions would most reduce the gap. For Phase 1, the gap is observed and logged but not acted on.

---

## 7. Layer 3: Self-Improvement (DSPy Optimization)

### 7.1 What Gets Optimized

The **Behavioral Extractor** is the primary optimization target. It's a DSPy module whose prompt and few-shot examples are optimized against behavioral label accuracy.

### 7.2 Optimization Metric

```python
def extraction_metric(example, prediction) -> float:
    """Score an extraction against ground truth behavioral labels."""
    scores = []

    # Concept use accuracy
    correct_concepts = set(prediction.concepts_used_correctly)
    actual_concepts = set(example.concepts_used_correctly)
    if actual_concepts:
        scores.append(f1_score(correct_concepts, actual_concepts))

    # Connection detection accuracy
    predicted_connections = set(prediction.connections_demonstrated)
    actual_connections = set(example.connections_demonstrated)
    if actual_connections:
        scores.append(f1_score(predicted_connections, actual_connections))

    # Engagement classification
    if prediction.engagement_level == example.engagement_level:
        scores.append(1.0)
    else:
        scores.append(0.0)

    return mean(scores) if scores else 0.0
```

### 7.3 Training Data Sources

| Source | Volume | Quality | When Available |
|--------|--------|---------|----------------|
| Annotation bootstrapping (Mechanism B) | Hundreds per reader | Medium (inferred, not verified) | Day 1 |
| Manual review of extraction logs | 20-50 curated examples | High (human-verified) | Week 1-2 |
| Prediction testing results (Mechanism A) | ~1 per 5 interactions | High (empirically tested) | Ongoing |
| Reader micro-feedback (Mechanism C) | Variable | Medium-High (reader is ground truth) | Ongoing |

### 7.4 Optimization Strategy

**Phase 1a (0-50 examples):** No optimization. Run the Extractor with a well-crafted base prompt. Collect data. Manually review all outputs.

**Phase 1b (50-200 examples):** BootstrapFewShot. Auto-select the best few-shot examples from the growing pool. This is DSPy's most mature optimization capability.

**Phase 1c (200-500 examples):** MIPROv2. Jointly optimize the instruction prompt and few-shot examples. Published at ICLR, production-ready.

**Phase 1d (500+ examples):** Consider multi-module pipelines — e.g., separate concept detection from connection detection. This is in DSPy's "usable but less battle-tested" zone, so proceed carefully.

---

## 8. Phase 1 Scope and Sequencing

### 8.1 What Phase 1 Builds

Phase 1 builds the **Minimum Viable Loop** — the entire extraction feedback cycle, end-to-end:

```
Reader converses → Behavioral Extractor labels behaviors →
Labels feed into existing pipeline → Pipeline updates reader lattice →
Prediction Engine generates testable prediction →
Prediction is tested naturally in conversation →
Result feeds back as training signal → Extractor improves → repeat
```

This is the whole loop. A rough extractor with a working feedback loop is more valuable than a perfect extractor with no feedback loop.

### 8.2 What Phase 1 Does NOT Build

- Loop 2 (Analysis/Mentoring) — depends on Loop 1 producing a reasonably accurate graph
- Domain Graph — shadow graph serves as proxy
- Graph algorithms (Fiedler, homology, GSP) — premature on small graphs
- DSPy MIPROv2 optimization — needs 200+ examples that Phase 1 accumulates
- ShouldIntervene / SelectIntervention factoring — that's Loop 2

### 8.3 Sequencing Within Phase 1

**Step 1: Behavioral Extractor**
- Define the `BehavioralExtraction` data structure (Section 3.1)
- Implement the Extractor as a DSPy ChainOfThought module
- Wire it to run after each conversation turn
- Log all outputs to a `behavioral_extractions` table
- Manual review of first 20 extractions for sanity

**Step 2: Pipeline Integration**
- Feed behavioral labels into the existing pipeline (Section 3.2)
- Ensure the pipeline handles reader-conversation input (not just book text)
- Behavioral provenance stored alongside graph deltas

**Step 3: Prediction Engine**
- Generate falsifiable predictions from lattice state
- Embed prediction tests naturally in conversation flow
- Log predictions and results
- Compute rolling prediction accuracy

**Step 4: Feedback Infrastructure**
- Implement annotation bootstrapping (Mechanism B)
- Implement internal consistency checks (Mechanism D)
- Implement theoretical constraint checking (Mechanism F)
- Build convergence dashboard (4 indicators)

**Step 5: First Optimization Cycle**
- After 50+ labeled examples, run BootstrapFewShot
- Compare optimized extractor against baseline on held-out examples
- If improved: promote. If not: analyze why and adjust.

### 8.4 Success Criteria

| Metric | Target | Rationale |
|--------|--------|-----------|
| Prediction accuracy | >60%, upward trend | The lattice meaningfully reflects reality |
| Behavioral label F1 | >0.7 on manual review | Extractions match human judgment |
| Consistency violations | Decreasing trend | Graph is becoming more coherent |
| Re-extraction delta | Diminishing over time | Systematic improvement |
| BootstrapFewShot lift | >5% over base prompt | Optimization is working |

---

## 9. Acknowledged Risks and Open Questions

### 9.1 Risks

| Risk | Severity | Mitigation |
|------|----------|------------|
| **Prediction Engine is weakest component** — generating meaningful, natural, testable predictions is hard | High | Start with simple predictions ("reader can/cannot explain X"). Sophisticate over time. |
| **Presences-only bias** — the system observes what the reader DOES, not what they DON'T do. Absences are underweighted. | Medium | Prediction Engine specifically tests absences. Theoretical constraints (Mechanism F) flag implausibly complete graphs. |
| **Property computation is hand-waved** — the formulas in Section 5.2 are sketches, not implementations | Medium | Properties are Phase 1 outputs, not inputs. Start with simple ratios. Refine as behavioral data accumulates. |
| **Signal sparsity** — 5-10 meaningful interactions per session may not be enough | Medium | Annotation bootstrapping provides hundreds of historical signals. Implicit signals (what readers DON'T do) amplify sparse data. |
| **Cold start** — both extraction and feedback start from zero | Low-Medium | Shadow graph provides inductive bias. Annotation bootstrapping provides historical data. First interactions are explicitly labeled as low-confidence. |

### 9.2 Open Questions for Implementation

1. **How does the Prediction Engine embed tests naturally in conversation?** This needs careful UX design to avoid feeling like a quiz.
2. **What's the right window size for rolling metrics?** 20 predictions is a guess. May need tuning per reader activity level.
3. **How do we handle the reader being wrong?** If the reader confidently misapplies a concept, that's high engagement but incorrect understanding. The Extractor must distinguish confidence from accuracy.
4. **At what scale does explicit graph math add value?** On a 30-node graph, the LLM can probably "see" the topology. There's likely a crossover point, but we don't know where it is yet.

---

## 10. Relationship to v1 Spec

This document supersedes the v1 SPAC spec but preserves its core insights:

| v1 Concept | v2 Status |
|------------|-----------|
| Four components (Extractor, Analyzer, Ext. Evaluator, Ana. Evaluator) | **Preserved** — but Phase 1 focuses on Extractor + Ext. Evaluator |
| Prediction-and-surprise evaluation | **Preserved** as Mechanism A, augmented with 5 additional mechanisms |
| DSPy optimization | **Preserved** — phased strategy (BootstrapFewShot → MIPROv2) |
| Three moats (user data, extractor algo, analyzer algo) | **Preserved** — unchanged |
| Decision filter ("which component does this serve?") | **Preserved** — unchanged |
| Direct SBAPL property setting | **Replaced** by computed properties from behavioral evidence |
| Single feedback mechanism | **Replaced** by 6 mechanisms providing 3 evidence types |
| Phase 1 = Extractor only | **Replaced** by Phase 1 = Minimum Viable Loop |
| Graph algorithm variants (Fiedler, homology) | **Deferred** to Phase 2+ (per Dr. Omar: "the unsolved problem is building the graph, not analyzing it") |

---

## References

- Johnson-Laird, P.N. (1983). *Mental Models*. Cambridge University Press.
- Kintsch, W. (1998). *Comprehension: A Paradigm for Cognition*. Cambridge University Press.
- Griffiths, T.L. et al. (2015). Rational use of cognitive resources. *Trends in Cognitive Sciences*.
- Chi, M.T.H., Feltovich, P.J., & Glaser, R. (1981). Categorization and representation of physics problems by experts and novices. *Cognitive Science*.
- Sizemore, A.E. et al. (2018). Knowledge gaps in the early growth of semantic feature networks. *Nature Human Behaviour*.
- Khattab, O. et al. (2023). DSPy: Compiling Declarative Language Model Calls into Self-Improving Pipelines. *ICLR 2024*.
- Marr, D. (1982). *Vision*. MIT Press.
- Friston, K. (2010). The free-energy principle: a unified brain theory? *Nature Reviews Neuroscience*.

---

## Related Documents

| Document | Path |
|----------|------|
| v1 SPAC Spec | `apps/web/docs/plans/pyri-self-improving-system-spec.md` |
| Founder's One-Pager | `apps/web/docs/plans/Pyri - A Reading Companion for Deep Understanding.md` |
| Sequential Thinking Prompt (v2) | `apps/web/docs/plans/sequential-thinking-flywheel-prompt-v2.md` |
| Deep Research Report 1 (Graph Theory) | `apps/web/docs/plans/deep-research-report (1).md` |
| Deep Research Report 2 (Assessment) | `apps/web/docs/plans/compass_artifact_wf-43814606-a202-4c1b-803a-d1c6b0757450_text_markdown.md` |
| Existing Pipeline | `apps/ai/app/modules/graph_update_pipeline.py` |
| Design Implications #27-30 | `apps/web/docs/plans/pyri-implications.md` |
