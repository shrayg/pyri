# Sequential Thinking Prompt v2: Designing the SPAC Flywheel

**Purpose:** Use this prompt with Sequential Thinking MCP to conduct a deep, iterative reasoning session about how to design Pyri's self-improving flywheel system.

**Context:** This is v2 of the prompt. v1 was run prematurely before the founder's intent was clarified. This version incorporates a detailed conversation about what matters, what's settled, and what remains open.

---

## The Prompt

I need your help designing the core self-improving loop for **Pyri**, an AI reading companion. This is the most important architectural decision in the product — it IS 90% of the intelligence. I want to use **Sequential Thinking** to reason through this carefully — revising, branching, and backtracking as needed. Don't rush to a solution. The goal is to arrive at the right design through deep reasoning, not to produce code.

### What is Pyri?

Pyri is a reading companion designed to rekindle deep reading. Deep reading is where inference, empathy, critical thinking, and contemplation converge — where the reader leaves themselves behind and returns to their own thinking transformed. Pyri uses AI to make the struggle of deep reading productive: not to summarize, not to replace effort, but to handle friction (searching for connections, organizing, reviewing) so the reader can do the real cognitive work of constructing meaning.

The core mechanism: as the reader reads, Pyri quietly builds a graph of the reader's evolving understanding. This graph — the "lattice" — mirrors the reader's mental model structure. The rich mathematics of graph theory then helps us see what integration looks like, measure it, and know where it is missing.

Reading is the beachhead. The long-term vision is a mindful mentor for every subject — a learning companion that maps how you understand things and helps you understand them better.

### The Core Thesis: LLMs as the Golden Unlock

**No one has successfully mapped a person's mental models as a graph before.** Johnson-Laird theorized in 1983 that cognition is structural manipulation of mental models, but the theory was never operationalized — you couldn't infer someone's mental model structure without structured clinical tests.

**Our belief: LLMs are the unlock.** For the first time, an AI system can observe natural conversation and infer the underlying mental model structure. We know this is possible because human mentors already do it — a great French tutor, after five minutes of conversation, has a working model of your French ability. That model is tacit. What we're trying to do is make it explicit.

**The difficulty:** We will get it wrong at first. The initial representation will be a rough guess. This is expected and acceptable — **IF the system is designed to converge toward accuracy over time.** The flywheel doesn't need to start right. It needs to start, measure itself honestly, and get right fast.

### What is Settled (Design Constraints)

Through discussion, the following are established:

1. **Behavioral observation is a reasonable starting direction** for extraction — labeling what the reader DOES (uses a concept correctly, makes a connection, shows uncertainty) rather than trying to directly infer abstract properties. But this is a hypothesis, not proven. The architecture must accommodate revising this approach if it doesn't work.

2. **There are two separate self-improving loops**, and they can be built sequentially:
   - **Loop 1 — Extraction (Mapping):** Observe reader → extract to graph → test if graph is accurate → improve extraction → repeat. This loop makes the lattice more accurate over time.
   - **Loop 2 — Analysis (Mentoring):** Analyze graph → suggest intervention → did it help? → improve analysis → repeat. This loop makes the mentoring more helpful over time.
   Loop 1 does NOT depend on Loop 2. Loop 2 depends on Loop 1 producing a reasonably accurate graph. Build Loop 1 first.

3. **Hierarchical granularity.** Mental models are inherently hierarchical. Pyri should operate at the level of abstraction that matters for the reader's learning goals — NOT at the atomic level. For example, if someone is reading "Thinking, Fast and Slow," the relevant concepts are "anchoring," "System 1/2," "loss aversion" — not the sub-components of each. If a reader knows a high-level concept, Pyri doesn't need to map every child node. The graph stays at the level where the reader is building understanding.

4. **Convergence matters more than initial accuracy.** The first guess WILL be wrong. The system must be designed so that every interaction makes it less wrong. A rough extractor with a working feedback loop is more valuable than a perfect extractor with no feedback loop.

5. **The system should never be worse than "just the LLM."** The lattice is an augmentation, not a requirement. Pyri must be a good reading companion even if the flywheel stalls.

### What is Open (Questions for Sequential Thinking)

These are the questions this session must reason through. Don't resolve them prematurely — sit with the tensions, branch when you see multiple valid paths, and revise when later thinking contradicts earlier conclusions.

#### Question 1: What properties should a good starting representation have?

We know the initial representation will be revised. So what makes a GOOD starting point? Reason about:
- What should nodes represent? What should edges represent?
- How do we handle the fact that mental models are hierarchical (some concepts contain others)?
- What's the right level of granularity for different domains? (Math = deep/narrow prerequisite chains. Language = wide/flat associative networks. Interdisciplinary = sparse between domains, dense within.)
- What properties, if any, should live on nodes and edges?
- How should we represent uncertainty? (We're always guessing — the representation should reflect that.)

Don't prescribe THE answer. Reason about what properties a good starting representation would have, propose one, and explain WHY it's a reasonable starting point while acknowledging it will be revised.

#### Question 2: How do the feedback loops work mechanically?

This is the most important question. The feedback loops are what make Pyri a self-improving system rather than a static one. Be creative and thorough. Consider:

- **For Loop 1 (Extraction):** How do we know if the extraction is accurate? What can we predict from the graph and test? How do we generate training signal without ground-truth labeled data? How does the system detect its own errors?

- **Creative feedback mechanisms:** Beyond "predict and test," what other feedback mechanisms could work?
  - The reader has **thousands of existing annotations** (highlights, margin notes) from books they've read before. These are pre-labeled behavioral signals — ground truth about what the reader found meaningful. Can we bootstrap the extraction loop from these?
  - Can the reader's own reactions ("that's not what I meant" / "yes, exactly") serve as lightweight feedback?
  - Does human review play a role? If so, how often? (Every few days? Only when the system is uncertain? Never?)
  - Can we re-extract from historical conversations as the extractor improves? (Reinterpret old data with better tools?)

- **Convergence:** What structural conditions make the loop converge rather than oscillate or stagnate? What are early warning signs that it's NOT converging? What's the minimum instrumentation needed from Day 1?

- **For Loop 2 (Analysis):** How do we know if interventions are helping? What's the right metric? How do we balance exploration (trying new intervention types) with exploitation (using what works)?

#### Question 3: What elements from the reference research should inform the design?

Two deep research reports exist (see Reference Documents below). Sequential Thinking should READ these reports and reason through:
- Which theoretical frameworks (Free Energy Principle, persistent homology, algebraic connectivity λ₂, Kintsch's CI model, Bayesian belief propagation) are **actionable** for Pyri's current stage?
- Which are intellectually interesting but **premature or impractical**?
- Which provide the right mathematical grounding for the feedback loops?
- Which help us define what "a good graph" looks like (so we know what we're converging toward)?

Don't adopt frameworks because they're elegant. Adopt them because they solve a problem Pyri actually has.

#### Question 4: What's the right implementation approach for each component?

For whatever architecture emerges from the reasoning above:
- Which components need LLMs? Which are better served by rules, statistics, or classical algorithms?
- What should the DSPy signatures look like? (Be specific — typed fields, not vague descriptions.)
- Where does DSPy optimization (BootstrapFewShot, MIPROv2) fit?
- What's the right technology for each component?

Don't assume DSPy for everything. Reason from the problem requirements to the tool.

### Expert Review Feedback (Dr. Omar Khattab, DSPy creator)

Dr. Omar reviewed an earlier version of the SPAC spec and gave it 7.5/10. His key critiques:

1. **Signatures are too vague.** "conversation_turn + lattice_state → lattice_diff" is a description, not a spec. What are the actual typed fields? What does the LLM see? What structured output must it produce?

2. **Factor the Analyzer.** The current Analyzer conflates two decisions: (a) SHOULD we intervene? and (b) IF so, what intervention? These should be separate modules.

3. **Signal density is sparse.** A reader might have one meaningful interaction per chapter. How do we get enough signal to optimize?

4. **Graph algorithms are premature.** Fiedler vectors on a 30-node graph are overkill. The unsolved problem is whether you can build an accurate graph from natural interaction. Focus on extraction first.

5. **Label observable behaviors, not properties.** Instead of trying to set abstract property values, have the Extractor label concrete behaviors: "reader connected X to Y unprompted," "reader paused at concept Z." Properties emerge from behavior patterns, not the other way around.

### Cognitive Science Context (Tom Griffiths / David Marr)

Tom Griffiths (Princeton, intersection of computer science and cognitive science) works on exactly this problem — using computational frameworks to model human cognition. His framework, from David Marr, distinguishes three levels:

- **Computational level:** What problem is being solved? What's the input/output? (For Pyri: "What does understanding a book look like structurally?")
- **Algorithmic level:** What procedure/representation solves it? (For Pyri: "How does the reader build and revise mental models?" This is where Johnson-Laird lives.)
- **Implementation level:** What physical substrate runs it? (Neurons — irrelevant for Pyri.)

Pyri operates at the computational and algorithmic levels. We're trying to mirror the WHAT (what does understanding look like structurally) and the HOW (how does it get built through reading and conversation).

Key insight from Griffiths: **"Resource rationality"** — humans are good at solving problems with the resources they have. The reader doesn't need a perfect mental model; they need one that's good enough given cognitive resources. Similarly, Pyri's graph doesn't need to be complete — it needs to be accurate at the level of abstraction that matters.

Another key insight: **Inductive bias.** Children learn language in 5 years; LLMs need the equivalent of 5,000-50,000 years of speech. The difference is prior structure that constrains learning. Pyri's domain graph (the expert concept map of the book) serves as an inductive bias — it tells the system what concepts matter and how they relate, so extraction doesn't start from zero.

Podcast reference: https://readwise.io/reader/shared/01kh2fk0bvps4vmh8b0bska2qx

### The Circular Labeling Problem (Hardest Problem Identified)

No one has ever mapped what a person's mental models "look like." There's no labeled dataset of "conversation → mental model graph." The Extractor needs training data that doesn't exist.

A proposed solution: **don't label whole mental models. Label small, verifiable behavioral claims.** "The reader used concept X correctly in this sentence." "The reader connected X to Y unprompted." These are observable, verifiable, and scorable.

The reader's existing book annotations (highlights, margin notes) ARE pre-labeled behavioral signals — ground truth about what the reader found meaningful at the time of reading.

Sequential Thinking should reason through: Does this break the circularity? Is it sufficient? What's missing?

### Key Tensions to Explore

1. **What level of abstraction should the graph operate at?** Too fine-grained and it's unmaintainable noise. Too coarse and it misses important structure. How does this vary by domain?

2. **Behavioral signals vs. properties.** If we label behaviors, how do higher-level properties (like "how well does this reader understand anchoring?") emerge? Is there a computation that bridges individual observations to an overall assessment?

3. **The cold start problem.** Both loops start with zero data. How do you bootstrap? Can existing reader annotations help? Can synthetic data help? What's the minimum viable starting state?

4. **Signal sparsity.** A reader might have 5-10 meaningful interactions per reading session. Is that enough? What amplifies sparse signal? What implicit signals exist (what readers DON'T do)?

5. **Graph math vs. LLM intuition.** On a small graph, the LLM can probably "see" the topology. At what scale does explicit graph math add value? Is there a crossover point?

6. **The two graphs.** There's the DOMAIN graph (how concepts actually relate in the subject) and the READER graph (how the reader has demonstrated they relate). These should converge over time for a successful learner. How should they interact?

7. **What makes a good mentor?** Great mentors know when NOT to speak. Over-intervening is worse than under-intervening. How do we encode restraint?

### What I Want from This Session

1. **Reason about what makes a good starting representation** — propose one, explain why, but design for revision.
2. **Design the feedback loops in detail** — this is the most important deliverable. Be creative about feedback mechanisms, especially leveraging existing annotations.
3. **Draw actionable elements from the research reports** — don't just summarize them; reason about which pieces solve problems Pyri actually has.
4. **Be concrete when it matters** — when you propose a component interface, specify what goes in, what comes out, what's lost, what's assumed.
5. **Acknowledge uncertainty explicitly** — rate your confidence on each major decision. Flag where the reasoning is speculative vs. well-grounded.
6. **End with a design recommendation** that addresses all 7 tensions above, with explicit trade-offs and confidence levels.

### Reference Documents

Read these during the reasoning process. Extract what's actionable; discard what's premature.

| Document | Path | Content |
|----------|------|---------|
| One-Pager (Founder's Vision) | `apps/web/docs/plans/Pyri - A Reading Companion for Deep Understanding.md` | The product vision in the founder's own words |
| SPAC Spec | `apps/web/docs/plans/pyri-self-improving-system-spec.md` | Full 4-component spec with phases, DSPy signatures, three moats |
| Deep Research Report 1 | `apps/web/docs/plans/deep-research-report (1).md` | Graph-Theoretic Foundations: FEP, belief propagation, λ₂, edge suggestion, Kintsch's CI model |
| Deep Research Report 2 | `apps/web/docs/plans/compass_artifact_wf-43814606-a202-4c1b-803a-d1c6b0757450_text_markdown.md` | Rigorous assessment: node properties from first principles, persistent homology, concept mapping |
| Design Implications | `apps/web/docs/plans/pyri-implications.md` (lines 2143-2281) | Topology as product, computer-human asymmetry, mirroring accuracy |
| Griffiths Podcast | https://readwise.io/reader/shared/01kh2fk0bvps4vmh8b0bska2qx | Tom Griffiths on laws of thought, Marr's levels, resource rationality, inductive bias |

### Begin

Start your Sequential Thinking now. Begin with thought 1: **"What does 'understanding' actually look like as a structure, and what would a good starting representation capture?"** Build from there. Remember: the feedback loops are the most important part. The representation is a starting point that will be revised.
