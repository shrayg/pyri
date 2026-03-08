# Sequential Thinking Prompt: Designing the SPAC Flywheel

**Purpose:** Paste this entire prompt into a new Claude Code session (with Sequential Thinking MCP enabled) to conduct a deep, iterative reasoning session about how to design and implement Pyri's self-improving flywheel system.

---

## The Prompt

I need your help designing the core self-improving loop for **Pyri**, an AI reading companion. This is the most important architectural decision in the product. I want to use **Sequential Thinking** to reason through this carefully — revising, branching, and backtracking as needed. Don't rush to a solution. The goal is to arrive at the right design through deep reasoning, not to produce code.

### What is Pyri?

Pyri is an AI reading companion that helps readers build better mental models from books. The theoretical foundation comes from Johnson-Laird's "Mental Models" (1983): cognition isn't logic — it's structural manipulation of mental models. The brain builds the simplest model that fits the evidence, fills gaps with defaults, and revises only when forced by counterexamples.

Pyri maintains a **lattice** — a knowledge graph that mirrors the reader's mental model structure. Nodes are concepts the reader has encountered. Edges represent connections the reader has demonstrated understanding of. Properties on nodes (Sensitivity, Bandwidth, Automaticity, Precision, Latency — "SBAPL") describe how well the reader has integrated each concept.

The key insight: **edges are the deeper product, not nodes.** A novice and an expert might know the same concepts, but the expert has dense cross-connections between them. Charlie Munger's "latticework of mental models" is high algebraic connectivity (λ₂) — his edge is the topology, not the node count.

### What is the Flywheel?

We need a self-improving loop where:

```
Better observation of the reader → more accurate lattice mirror →
better analysis of what intervention helps → more valuable suggestions →
richer reader responses → more informative observations → ...
```

This loop either converges (the system gets measurably better) or it doesn't — and we need to know which, and why.

### Why This Is Existential (The Core Thesis)

**No one has ever done this before.** To our knowledge, no one has attempted to map a person's mental models as a graph, let alone use graph theory to analyze and improve them. Johnson-Laird theorized that cognition is structural manipulation of mental models in 1983, but the theory was never operationalized — you couldn't infer someone's mental model structure without structured clinical tests (Pathfinder networks, concept maps).

**Our belief: LLMs are the golden unlock.** For the first time, an AI system can observe natural conversation and infer the underlying mental model structure — which concepts the reader grasps, which connections they've made, where the gaps are. This was impossible before LLMs because it requires deep semantic understanding of natural language in context.

**But the risk and uncertainty are enormous.** We don't know if LLM-based extraction can achieve sufficient accuracy. We don't know if the graph representation captures what matters. We don't know if the interventions will actually help readers build better mental models.

**This is why the flywheel's convergence property is everything.** The system doesn't need to start right — it needs to start and *get right fast*. Even if the initial mapping is rough and largely wrong, the flywheel must ensure that each cycle of observation → extraction → evaluation → optimization produces a measurably better extractor. If the system converges, Pyri works. If it doesn't converge — if it oscillates, stagnates, or diverges — Pyri is just a chatbot with a knowledge graph nobody trusts.

**This literally makes or breaks Pyri.** The flywheel isn't a feature. It's the entire product thesis. The question Sequential Thinking must answer is: *Can we design a system where convergence is structurally guaranteed (or at least strongly favored), even starting from a very rough and mostly wrong initial estimate?*

### Current Architecture (Four Components)

We've identified four components:

1. **Extractor** (Chat → Lattice): After each conversation turn, infer how the reader's mental model changed. Input: conversation turn + current lattice. Output: lattice diff (nodes activated, edges revealed, properties updated, edges weakened).

2. **Analyzer** (Lattice → Action): Before generating a response, determine the most valuable intervention. Input: lattice state + reading context. Output: intervention type and target. Intervention types include: suggest_edge, probe_node, surface_gap, maintain_edge, strengthen_prerequisite, no_intervention.

3. **Extractor Evaluator**: Measures whether the lattice accurately mirrors reality. Mechanism: predict what the reader knows/doesn't know, then test the prediction. Metric: rolling prediction accuracy.

4. **Analyzer Evaluator**: Measures whether interventions help. Mechanism: track whether the reader engaged with and integrated the suggested connection. Metric: rolling intervention uptake rate.

### Expert Review Feedback (Dr. Omar Khattab, DSPy creator)

Dr. Omar reviewed our spec and gave it 7.5/10. His key critiques:

1. **Signatures are too vague.** "conversation_turn + lattice_state → lattice_diff" is a description, not a spec. What are the actual typed fields? What does the LLM see? What structured output must it produce?

2. **Factor the Analyzer.** The current Analyzer conflates two decisions: (a) SHOULD we intervene? and (b) IF so, what intervention? These should be separate modules — `ShouldIntervene` (binary gate with confidence) and `SelectIntervention` (picks type + target, only called if gate opens). This prevents the system from always intervening when silence would be better.

3. **Signal density is sparse.** A reader might have one meaningful interaction per chapter. The evaluation loops assume dense feedback. How do we get enough signal to optimize?

4. **Graph algorithms are premature (Phase 4).** Fiedler vectors and persistent homology on a 30-node graph are overkill. The math is solved — the unsolved problem is whether you can build an accurate graph from natural interaction. Focus on the Extractor first.

5. **Label observable behaviors, not properties.** Instead of trying to set abstract SBAPL values, have the Extractor label concrete behaviors: "reader connected X to Y unprompted" (demonstrates edge), "reader paused at concept Z" (possible confusion), "reader corrected a previous assumption" (model revision). Properties emerge from behavior patterns, not the other way around.

### Omar's DSPy Philosophy (from his podcast)

Key principles from Omar relevant to this design:

- **Three irreducible components for specifying AI intent:** Natural language (what you want), structured code (control flow), and data (examples + rewards). No automation eliminates any of these.
- **Signatures capture intent, not implementation.** They're typed function declarations that remain model-agnostic. They say WHAT, not HOW.
- **Modules operate at inference time** (agents, reasoning chains, tool use). **Optimizers view programs holistically** and improve them using bootstrapping, reflection, or reinforcement learning.
- **Decouple abstraction layers from specific models.** As capabilities improve, optimizers can be swapped while abstractions remain stable — like compiler evolution independent of processor architecture.

### The Circular Labeling Problem (Hardest Problem Identified)

No one has ever mapped what a person's mental models "look like." Even Charlie Munger can't describe the structure of his own mental models — he just knows they work. So how do you train an Extractor to produce something no human has labeled?

The solution we've identified: **don't label whole mental models. Label small, verifiable behavioral claims.** Instead of training on "this reader's mental model looks like [graph]", train on "the reader used concept X correctly in this sentence" or "the reader connected X to Y unprompted." These are observable, verifiable, and F1-scorable.

The reader's existing book annotations (highlights, margin notes) ARE pre-labeled behavioral signals — they are ground truth about what the reader found meaningful at the time of reading.

A concrete signature that emerged from this thinking:

```
Input: conversation_turn, chapter_concepts
Output: concepts_used_correctly, concepts_used_incorrectly,
        cross_domain_connections, concepts_mentioned_with_hesitation,
        concepts_explained_to_pyri
```

Properties (SBAPL) become OUTPUTS computed from accumulated behavioral patterns, not inputs the Extractor tries to set directly.

### Graph Propagation and Domain Topology

A key insight: one observation can update many nodes — but HOW it propagates depends on the domain's topology:

| Domain | Topology | Propagation Pattern |
|--------|----------|---------------------|
| Math | Deep and narrow (prerequisite chains) | Strong downward: knowing differential equations implies mastery of all algebra below |
| Language | Wide and flat (associative networks) | Weak lateral: knowing "cat" partially implies knowledge of "dog", pronunciation of c/a/t |
| Interdisciplinary (Munger-style) | Sparse between domains, dense within | Cross-domain edges are rare and precious — each one is high-signal |

Algorithm: **Gaussian Belief Propagation (GBP)**. One observation updates many nodes via the graph structure. Edge weights are themselves learnable (another Bayesian loop). The system is "not one flywheel — a flywheel of flywheels." Every hypothesis is testable, every test produces data, every piece of data feeds back.

### Convergence Conditions

Mathematical condition for the flywheel to converge rather than oscillate:
- Each version of the Extractor must be evaluated on the **same metric**
- Each training set must be a **superset** of the previous one (never throw away data)
- The system starts ~70% right (LLMs already understand language well enough for crude extraction)
- Approximately 20-30 interactions needed for a reasonable first map of a reader

### DSPy Maturity Assessment (Honest)

From extensive research, the honest maturity picture:

| Capability | Maturity |
|------------|----------|
| BootstrapFewShot (auto-select few-shot examples) | Mature, production-ready |
| MIPROv2 (optimize instructions + examples jointly) | Mature, published at ICLR |
| Multi-module pipelines | Usable but less battle-tested |
| Algorithm selection / multi-path routing | Experimental, mixed community feedback |
| Full end-to-end experiment framework | Least mature |

This matters because the SPAC system is a multi-module pipeline with algorithm selection — squarely in the "usable but experimental" zone, not the mature zone.

### Key Tensions to Reason Through

I want Sequential Thinking to explore these tensions explicitly. Don't resolve them prematurely — sit with the contradictions and branch when you see multiple valid paths:

1. **Behavioral signals vs. SBAPL properties.** Omar says label behaviors, not properties. But our lattice stores properties. How do we bridge this? Do properties still have a role, or should the lattice be purely behavioral? What does a "behavioral lattice" even look like?

2. **Implementation approach.** Our current spec assumes DSPy for everything. But is DSPy the right tool for all four components? Could some components be better served by different approaches? (Classical ML for pattern detection? Rule-based systems for the evaluators? Bayesian networks for belief propagation?) Don't assume DSPy — reason from the problem requirements.

3. **The cold start problem.** Both services start with zero data. The Extractor can't extract well without examples of good extraction. The Analyzer can't analyze well without an accurate lattice. The evaluators can't evaluate without enough interactions. How do you bootstrap a system where every component depends on every other component?

4. **Signal sparsity.** A reader highlights something every few pages. They ask a question every few chapters. They might have 5-10 meaningful interactions per reading session. That's sparse data for optimization. How do you make every signal count? Is there implicit signal in what readers DON'T do (skip, speed through, never revisit)?

5. **The Analyzer factoring question.** Omar says split into ShouldIntervene + SelectIntervention. But is binary the right split? Maybe it's a spectrum: confidence-weighted intervention where the system modulates intensity? Or maybe there are three decisions: Should I? What kind? How strongly?

6. **Convergence vs. oscillation.** The flywheel is a hypothesis. How do we detect if it's converging, oscillating, or diverging? What are the early warning signs? What's the minimum instrumentation needed from day one?

7. **What makes a good mentor?** The spec claims Pyri should behave like a great mentor. But what DO great mentors actually do? A French tutor doesn't give a placement test — they talk to you for five minutes and infer your level from your response. They know when to push, when to listen, when to connect ideas. Is this formalizable? Or is the mentor analogy misleading?

8. **Graph math vs. LLM intuition.** On a 30-node graph, the LLM can probably "see" the topology by reading the adjacency list. At what scale does explicit graph math (Fiedler vectors, spectral analysis) add value the LLM can't match? Is there a crossover point, or is it a false dichotomy?

9. **The circular labeling problem.** No one has ever mapped a person's mental models. There's no labeled dataset of "conversation → mental model graph." The Extractor needs training data that doesn't exist. Our proposed solution (label behaviors, not models) breaks the circularity — but does it actually? Are behavioral labels sufficient to train a system that must ultimately produce graph structure? Or is there a gap between "reader used concept X correctly" and "reader has edge between X and Y with weight 0.7"?

### What I Want from This Session

1. **Reason from first principles.** Start with: "What does the reader actually need? What information is available? What decisions must the system make?" Build up from there.

2. **Don't prescribe the implementation framework early.** Whether it's DSPy, classical ML, Bayesian networks, rule systems, or something hybrid — let the reasoning lead to the approach, not the other way around.

3. **Revise freely.** Use Sequential Thinking's revision capability. If thought #7 reveals that thought #3 was wrong, go back and revise. Branch when you see two plausible paths.

4. **Be concrete when it matters.** Abstract reasoning is fine for architecture, but when you propose a component interface, specify: What exactly goes in? What exactly comes out? What information is lost? What assumptions are embedded?

5. **End with a design recommendation** that addresses all 9 tensions above, with explicit trade-offs for each decision. Include what you're most and least confident about.

### Reference Documents

The following documents exist in the codebase for deeper reading if needed:

| Document | Path | Content |
|----------|------|---------|
| SPAC Spec | `apps/web/docs/plans/pyri-self-improving-system-spec.md` | Full 4-component spec with phases, DSPy signatures, three moats, decision filter |
| Design Implications #27-30 | `apps/web/docs/plans/pyri-implications.md` (lines 2143-2281) | Topology as product, two-service architecture, computer-human asymmetry, mirroring accuracy |
| Graph Theory Transcript | `apps/web/docs/plans/2026-02-04-graph-theory-full-transcript.md` | Raw breakthrough session where SPAC concept was born |
| Two-Service Architecture | `/Volumes/D_D/dev/mental-models-book/plan/pyri-two-services.md` | Service 1 (Graph Update) + Service 2 (Graph Analysis) boundary definitions |
| Graph-Theoretic Assessment | `apps/web/docs/plans/compass_artifact_wf-43814606-a202-4c1b-803a-d1c6b0757450_text_markdown.md` | Deep research report on graph theory for learning assessment |
| Mental Model Properties | `apps/web/docs/plans/Grounding Mental Model Properties for an Adaptive Reading Companion_ A Research Report.md` | Research on BKT, IRT, ACT-R, Knowledge Space Theory for grounding SBAPL |
| FUT Plan v2 | `/Volumes/D_D/dev/mental-models-book/plan/pyri-fut-plan-v2.md` | User journeys, Target Lattice Delta concept |

### Begin

Start your Sequential Thinking now. Begin with thought 1: "What does the reader actually need from a reading companion, and what information is naturally available during a reading session?" Build from there.
