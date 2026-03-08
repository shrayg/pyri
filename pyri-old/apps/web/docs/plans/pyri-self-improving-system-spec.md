# Pyri Self-Improving System — Implementation Spec

**Date:** 2026-02-04
**Status:** Ready for implementation
**Raw transcript:** [`logs/2026-02-04-graph-theory-full-transcript.md`](../logs/2026-02-04-graph-theory-full-transcript.md)
**Architecture doc:** [`plan/pyri-two-services.md`](./pyri-two-services.md)
**Implications:** [`background/pyri-implications.md`](../background/pyri-implications.md) — #27 through #30

---

## How We Got Here

### The reading sessions (Jan 9 – Feb 4)

Reading Johnson-Laird's "Mental Models" (1983) with Claude as reading companion. J-L's core claim: cognition isn't logic — it's structural manipulation of mental models. His Principle of Economy: the brain builds the simplest model that fits the evidence, fills gaps with defaults, and revises only when forced by counterexamples.

### The graph theory breakthrough (Feb 4)

Three questions converged in one session:

1. **Can Pyri assess a reader's entire lattice from a few probes?** — Yes. Knowledge Space Theory (ALEKS), Graph Signal Processing (bandlimited reconstruction), and Gaussian Belief Propagation all exploit graph structure to propagate local observations globally. Five questions can estimate a thousand nodes.

2. **Is graph topology a measure of learning quality?** — Yes. Algebraic connectivity (λ₂) measures how integrated vs. fragmented a knowledge structure is. Experts have high λ₂ (dense cross-links). Novices have low λ₂ (isolated clusters, same nodes). Charlie Munger's "latticework of mental models" is high λ₂ in action — his edge is the topology, not the node count.

3. **Are edges the deeper product?** — Yes. A good mentor's interventions reduce to graph operations: "Have you noticed X connects to Y?" (edge suggestion), "Explain this in your own words" (node probe), "You're assuming X without checking" (gap detection). Pyri's value is helping readers build connections, not just acquire concepts.

### The unified theory

Five claims emerged:

1. Node properties are symptoms of energy-efficiency optimization (Friston's Free Energy Principle)
2. Edge structure is the deeper representation of understanding quality
3. Learning is edge formation that transforms topology from fragmented to integrated
4. Assessment is sampling the graph to estimate topological properties
5. Intervention is suggesting edges that maximally improve topology

This was validated by five deep research reports (three v1, two v2). Key finding: persistent homology (Sizemore et al. 2018) empirically demonstrated that topological holes in semantic networks represent knowledge gaps. Nobody has formalized Johnson-Laird + graph theory. Pyri occupies novel territory.

### From theory to action (Feb 4, evening)

The theory needed to become implementation. Key debate:

- **Don't assume convergence — measure it.** The flywheel (better mirroring → better interventions → richer responses → better mirroring) is a hypothesis, not a guarantee. Chaos theory applies: a bad extraction algorithm could oscillate instead of converge. Solution: build evaluators that measure whether the system is actually improving.

- **Don't wait for theoretical perfection — build a messy self-improving system.** The logic needs to be sound, but the implementation can be crude at first. DSPy enables exactly this: define intent as signatures, let optimizers improve implementations based on measured metrics.

- **The system has four components, not two.** The two services (Extractor and Analyzer) need two evaluators. Without evaluators, you can't tell if the flywheel is working.

---

## System Architecture

### Four Components

```
┌──────────────────────────────────────────────────────────────┐
│                    THE LATTICE                                │
│         (shared state: nodes, edges, properties)              │
└──────────┬───────────────────────────────┬───────────────────┘
           │                               │
           │ reads                         │ writes
           ▼                               │
┌─────────────────────┐          ┌─────────┴───────────┐
│  Component 2:       │          │  Component 1:       │
│  ANALYZER           │          │  EXTRACTOR          │
│  (Lattice → Action) │          │  (Chat → Lattice)   │
│                     │          │                     │
│  DSPy Signature:    │          │  DSPy Signature:    │
│  lattice_state →    │          │  conversation_turn  │
│  intervention       │          │  + lattice_state →  │
│                     │          │  lattice_diff       │
└────────┬────────────┘          └────────┬────────────┘
         │                                │
         │ measured by                    │ measured by
         ▼                                ▼
┌─────────────────────┐          ┌─────────────────────┐
│  Component 4:       │          │  Component 3:       │
│  ANALYZER EVALUATOR │          │  EXTRACTOR EVALUATOR│
│                     │          │                     │
│  Metric:            │          │  Metric:            │
│  intervention       │          │  prediction         │
│  uptake rate        │          │  accuracy           │
│                     │          │                     │
│  "Did the reader    │          │  "Did the lattice   │
│   use the suggested │          │   correctly predict  │
│   connection?"      │          │   what the reader   │
│                     │          │   knows?"           │
└─────────────────────┘          └─────────────────────┘
```

### The Reinforcing Loop

```
Better extractor → more accurate lattice → better analyzer →
more valuable interventions → richer reader responses →
more informative observations → better extractor → ...
```

Both evaluators feed back into DSPy optimizers that improve their respective components. The loop either converges (prediction accuracy rises, uptake rate rises) or it doesn't — and the evaluators tell you which component is failing and why.

---

## Component Specifications

### Component 1: Extractor

**Purpose:** After each chat turn, infer how the reader's mental model graph changed.

**DSPy Signature:**
```
conversation_turn, current_lattice → lattice_diff
```

Where `lattice_diff` is:
- `nodes_activated`: list of lattice node IDs that were engaged
- `edges_revealed`: new connections the reader demonstrated or articulated
- `property_updates`: changes to node property values (with confidence)
- `edges_weakened`: connections the reader demonstrated confusion about

**Implementation (Phase 1):** Single LLM call with chain-of-thought reasoning. The lattice is injected as context. The LLM outputs structured JSON.

**Implementation (Phase 2+):** DSPy optimizer bootstraps better few-shot examples from successful extractions (validated by Component 3). May evolve to multi-step module: first classify interaction type, then extract relevant signals.

**What exists today:** Lattice-to-chat direction already uses DSPy. Chat-to-lattice direction needs to be built.

### Component 2: Analyzer

**Purpose:** Before generating a chat response, determine the single most valuable intervention based on lattice topology.

**DSPy Signature:**
```
lattice_state, reading_context → intervention_type, intervention_target
```

Where `intervention_type` is one of:
- `suggest_edge`: "Have you noticed X connects to Y?"
- `probe_node`: "Can you explain X in your own words?"
- `surface_gap`: "You seem to be assuming X — is that from the text?"
- `maintain_edge`: "Three weeks ago you connected X to Y. That's relevant here."
- `strengthen_prerequisite`: "Before chapter 5, review concept Z."
- `no_intervention`: let the reader lead (sometimes the best mentoring is silence)

**Implementation (Phase 1):** LLM reads lattice and reading context, chooses intervention. No graph math.

**Implementation (Phase 2+):** Swappable graph algorithm modules, each producing the same output:

| Module variant | Algorithm | What it finds |
|---|---|---|
| `analyzer_baseline` | LLM intuition | General-purpose, no math |
| `analyzer_fiedler` | Fiedler vector: max \|uᵢ - uⱼ\| | Nodes on opposite sides of structural split |
| `analyzer_homology` | Persistent homology: largest cavity | Group of concepts missing unifying connection |
| `analyzer_gsp` | Graph Fourier Transform: high-frequency spike | Anomalous node (advanced skill, missing prerequisite) |
| `analyzer_dpp` | DPP sampling | Diverse probe set for maximum information |

DSPy optimizer A/B tests these variants against the uptake metric. Over time, data reveals which algorithm works best for which situations.

**What exists today:** Lattice is already injected into chat context. Intervention selection is implicit (LLM decides without explicit lattice analysis). Needs to become explicit and measurable.

### Component 3: Extractor Evaluator

**Purpose:** Measure whether the lattice accurately mirrors the reader's actual mental models.

**Mechanism: Prediction and Surprise**

Every N interactions (start with N=5):
1. Extractor generates a prediction: "Based on current lattice, the reader CAN explain concept X but CANNOT explain concept Y"
2. Pyri probes: asks a question that tests this prediction (naturally, within conversation flow)
3. Compare prediction to observation
4. Log result: correct/incorrect, with details

**Metric:** Rolling prediction accuracy (window of last 20 predictions).

**What this tells you:**
- Accuracy rising → extractor is improving, flywheel works
- Accuracy flat → extractor isn't learning from new data, need to adjust extraction approach
- Accuracy oscillating → chaos problem, extraction algorithm is unstable
- Accuracy declining → systematic bias, extractor is drifting from reality

**DSPy integration:** Prediction accuracy is the metric function for the Extractor's optimizer. DSPy uses it to bootstrap better extraction prompts and examples.

### Component 4: Analyzer Evaluator

**Purpose:** Measure whether interventions are actually helping the reader.

**Mechanism: Intervention Tracking**

For each intervention:
1. Log what was suggested (edge, probe, gap, etc.)
2. Track reader response: did they engage? dismiss? build on it?
3. In subsequent interactions, check: did the suggested connection appear in the reader's discourse?
4. Score: 0 (ignored), 0.5 (engaged but didn't integrate), 1.0 (integrated into lattice)

**Metric:** Rolling intervention uptake rate (window of last 20 interventions).

**What this tells you:**
- High uptake → analyzer is suggesting relevant, valuable connections
- Low uptake → analyzer is suggesting irrelevant or obvious connections
- Uptake varies by type → some intervention types work better than others (informs algorithm selection)

**DSPy integration:** Uptake rate is the metric function for the Analyzer's optimizer. Enables A/B testing of graph algorithm variants.

---

## Implementation Phases

### Phase 0: Prerequisites
**Goal:** Fix infrastructure that blocks the feedback loop.

- [ ] **Chat persistence** — Wolf's #1 critical bug. Without persistent conversation, the Extractor loses all observations between page navigations. Implement server-side session storage keyed by user_id + book_id.
- [ ] **Chapter context awareness** — Wolf's #2 critical bug. Pass `current_chapter_id` from reading interface to chat API. The Extractor can't infer active nodes without knowing what's being read.

### Phase 1: Extractor MVP
**Goal:** Start generating lattice diffs from conversation. Don't apply yet — log and validate manually.

- [ ] Define DSPy signature for extraction
- [ ] Implement extraction module (ChainOfThought)
- [ ] After each chat turn, run extraction, log the diff to a `lattice_diffs` table
- [ ] Manually review 20+ diffs: are they sensible? Do they capture real signals?
- [ ] Iterate on the signature/module until manual review passes

**Success criterion:** A human reviewing the diffs agrees with >70% of the extractions.

### Phase 2: Extractor + Evaluator
**Goal:** Apply diffs to the lattice. Measure whether the mirror is accurate.

- [ ] Start applying diffs to the lattice after each interaction
- [ ] Implement Component 3 (Extractor Evaluator): prediction-and-surprise loop
- [ ] Every 5th interaction, generate a prediction and test it
- [ ] Log predictions and results to `evaluation_log` table
- [ ] After 50 interactions (across all test users), analyze the prediction accuracy curve
- [ ] Run DSPy optimizer on the extraction module using prediction accuracy as metric

**Success criterion:** Prediction accuracy reaches >60% and shows upward trend over time.

### Phase 3: Analyzer + Evaluator
**Goal:** Make interventions explicit and measurable.

- [ ] Define DSPy signature for analysis
- [ ] Implement baseline analyzer module (LLM reads lattice, suggests intervention)
- [ ] Implement Component 4 (Analyzer Evaluator): intervention tracking
- [ ] Log all interventions and track uptake
- [ ] After 100 interventions, analyze uptake rate by intervention type
- [ ] Run DSPy optimizer on the analyzer module using uptake rate as metric

**Success criterion:** Intervention uptake rate >30% and shows upward trend.

### Phase 4: Graph Algorithm Integration
**Goal:** Replace LLM intuition with graph mathematics where data supports it.

- [ ] Compute spectral properties of real, interaction-refined lattices (λ₂, Fiedler vector)
- [ ] Implement `analyzer_fiedler` variant
- [ ] Implement `analyzer_homology` variant (persistent homology)
- [ ] Implement `analyzer_gsp` variant (anomaly detection)
- [ ] A/B test all variants via DSPy optimizer against uptake metric
- [ ] Promote winning variant(s) to production

**Success criterion:** At least one graph algorithm variant outperforms LLM baseline on uptake rate.

---

## The Three Moats

This architecture produces three compounding moats:

**Moat 1: User lattice data.** Every hour a reader spends enriches their personal lattice. A competitor requires the reader to rebuild from scratch. This is switching cost.

**Moat 2: Extractor algorithm.** DSPy-optimized on real interaction data from all users. Gets better at inferring mental model structure from natural conversation. Proprietary — trained on Pyri's unique interaction corpus.

**Moat 3: Analyzer algorithm.** DSPy-optimized on real intervention-uptake data. Accumulates empirical knowledge about what makes an effective mentor intervention — codified as optimized modules, not tacit expertise. Gets closer to how great mentors actually work.

Moats 2 and 3 compound with Moat 1: **more users → more data → better algorithms → better experience → more users.**

---

## Decision Filter

Every feature proposal gets one question: **Which component does this serve?**

| Proposal | Component | Verdict |
|---|---|---|
| Spaced repetition | Analyzer (edge maintenance intervention) | Build — driven by topology, not time intervals |
| Study plan | Analyzer (intervention sequencing) | Build — sequence of graph ops maximizing λ₂ |
| Chat persistence | Extractor prerequisite | Build — critical, Wolf #1 bug |
| Chapter context | Extractor prerequisite | Build — critical, Wolf #2 bug |
| KG visualization | Extractor Evaluator (user corrects mirror) | Build — reader is ground truth |
| Quizzes | Extractor Evaluator (probe for prediction testing) | Build — serves prediction-and-surprise |
| Social features | None | Don't build |
| Gamification | None | Don't build |

---

## The Story Arc (for investors and advisors)

1. **The world is richer than you can perceive** — your cognitive umwelt is limited by the mental models you carry, like antennas tuning into signals that would otherwise be noise.
2. **Mental models have structure** — Johnson-Laird proved that cognition isn't a bag of facts but a graph of connected representations, and reasoning is structural manipulation of that graph.
3. **Structure is measurable** — fifty years of graph theory gives us precise tools to quantify how integrated, how fragmented, and how improvable any knowledge structure is.
4. **For the first time, AI can mirror your graph** — large language models can infer your mental model structure from natural conversation, something previously only master mentors could do through years of intuition.
5. **Pyri reads your graph and strengthens it** — it identifies weak connections, missing links, and structural gaps, then suggests the precise intervention that would most expand your umwelt.
6. **The more you use it, the better it gets** — every interaction improves the mirror, sharpens the analysis, and compounds into an ever-more-accurate model of how you think.

---

## Key References

- Johnson-Laird, P.N. (1983). *Mental Models*. Cambridge University Press.
- Sizemore, A.E. et al. (2018). Knowledge gaps in the early growth of semantic feature networks. *Nature Human Behaviour*.
- Blevins, A.S. & Bassett, D.S. (2020). Topology of knowledge networks. *Royal Society*.
- Fiedler, M. (1973). Algebraic connectivity of graphs. *Czechoslovak Mathematical Journal*.
- Khattab, O. et al. (2023). DSPy: Compiling Declarative Language Model Calls into Self-Improving Pipelines. *ICLR 2024*.
- Friston, K. (2010). The free-energy principle: a unified brain theory? *Nature Reviews Neuroscience*.
- Chi, M.T.H., Feltovich, P.J., & Glaser, R. (1981). Categorization and representation of physics problems by experts and novices. *Cognitive Science*.

---

## Related Documents

- **Raw discussion transcript:** [`logs/2026-02-04-graph-theory-full-transcript.md`](../logs/2026-02-04-graph-theory-full-transcript.md)
- **Two-service architecture:** [`plan/pyri-two-services.md`](./pyri-two-services.md)
- **Design implications #27-30:** [`background/pyri-implications.md`](../background/pyri-implications.md)
- **Deep research prompt v2:** [`background/deep-research-prompt-v2.md`](../background/deep-research-prompt-v2.md)
- **Deep research report (Compass v2):** [`background/compass_artifact_wf-43814606...md`](../background/compass_artifact_wf-43814606-a202-4c1b-803a-d1c6b0757450_text_markdown.md)
- **Deep research report (Claude v2):** [`background/deep-research-report (1).md`](../background/deep-research-report%20(1).md)
- **Wolf test report:** [`background/wolf-test-final-report.md`](../background/wolf-test-final-report.md)
- **Session log (curated):** [`logs/2026-02-04-session-1-extracted.md`](../logs/2026-02-04-session-1-extracted.md)
