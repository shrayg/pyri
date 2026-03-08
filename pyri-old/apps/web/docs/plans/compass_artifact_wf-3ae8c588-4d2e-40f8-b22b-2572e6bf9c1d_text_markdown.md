# Grounding Pyri's mental model properties in cognitive science research

Your current five-property framework captures important intuitions but needs restructuring based on **40+ years of learner modeling research**. The evidence strongly supports a **two-tier architecture**: universal memory properties (retrieval/storage strength, decay) that apply across all domains, layered with domain-specific competency dimensions that vary by content type. The most significant finding is that your Automaticity and Latency properties are indeed redundant—both trace to the same underlying construct (retrieval strength)—while your framework critically lacks the **storage strength** dimension that predicts long-term retention and the **transfer capability** dimension that distinguishes shallow from deep understanding.

## What the research literature actually tracks

The major learner modeling frameworks converge on surprisingly few core parameters. **Bayesian Knowledge Tracing (BKT)**, the foundation of systems like Carnegie Learning's MATHia, uses just four parameters per skill: P(L₀) for initial knowledge probability, P(T) for learning rate, P(G) for guessing, and P(S) for slipping. This binary mastered/not-mastered model achieves **0.68-0.76 AUC** on predictive tasks. **Item Response Theory (IRT)**, the basis for standardized testing (SAT, GRE), models a single latent ability parameter θ per person, with item difficulty (b), discrimination (a), and guessing (c) parameters per question. The critical insight: both frameworks deliberately avoid modeling "understanding" as multiple dimensions because **psychometric separation of subskills has proven empirically elusive**.

**ACT-R cognitive architecture**, developed by John Anderson at Carnegie Mellon, provides the most neurally-grounded model. It tracks **base-level activation** B(t) = ln(Σₖ tₖ^(-d)) representing accumulated practice history with power-law decay, plus **spreading activation** from context. Retrieval probability follows P = 1/(1+e^(-(A-τ)/s)) where A is total activation and τ is retrieval threshold. This architecture directly maps to your Automaticity/Latency properties—both are manifestations of **retrieval strength**, which ACT-R models as a single continuous variable.

**Knowledge Space Theory**, implemented in ALEKS (used by millions of students), takes a radically different approach: instead of tracking continuous properties, it identifies the precise **combinatorial set of concepts** a student knows, with prerequisite relationships encoded as "surmise relations." A student's knowledge state is a specific subset of the domain, and adaptive assessment identifies this state in ~25-30 questions. This suggests Pyri's property values matter less than the **structure of relationships** between concepts in the Lattice.

## Five dimensions with genuine empirical support

Reviewing validated psychometric instruments, commercial systems, and cognitive science research reveals that "understanding" decomposes along these empirically-supported dimensions:

**Retrieval strength vs. storage strength** (Bjork's New Theory of Disuse) provides the most important distinction your current framework misses. Retrieval strength measures how easily information can be accessed *now*—high values mean fast, automatic recall. Storage strength measures how deeply embedded knowledge is—high values mean resistance to forgetting. Crucially, these can diverge: recently-crammed information has high retrieval but low storage strength. Your Automaticity and Latency both track retrieval strength; you have no proxy for storage strength. Research shows **storage strength increases most when retrieval strength is low** (the "desirable difficulties" principle)—harder retrieval during practice creates more durable learning.

**Surface vs. situation model depth** (Kintsch's Construction-Integration Model) distinguishes shallow from deep comprehension. Surface code represents verbatim memory for wording. Textbase captures propositional meaning. **Situation model** integrates text with prior knowledge into a mental model that enables inference and transfer. This three-level hierarchy is extensively validated in reading comprehension research. Your Precision property partially captures this but conflates accuracy (correctness relative to experts) with depth (situation model vs. surface). A reader can have high precision but shallow depth—perfectly accurate recall of definitions without integrated understanding.

**Structural complexity** (SOLO Taxonomy) tracks the organization of understanding across five levels: pre-structural (irrelevant response), uni-structural (one relevant aspect), multi-structural (several independent aspects), relational (integrated whole), and extended abstract (generalized beyond context). Only **3% of students** in physics studies reached higher levels, with 71% showing pre/uni-structural understanding. This maps loosely to your Bandwidth property but SOLO emphasizes qualitative organization rather than quantity of connections.

**Procedural vs. conceptual knowledge** (Hiebert & Lefevre, extensively validated in mathematics education) represents distinct knowledge types with bidirectional relationships. Procedural knowledge follows predetermined linear sequences; conceptual knowledge forms richly connected networks. Research resolves the "math wars" debate: **both develop iteratively**, with conceptual foundations enabling reasoning strategies that deepen conceptual understanding. This dimension is domain-critical for mathematics and science but less relevant for fiction reading.

**Near vs. far transfer capability** measures ability to apply knowledge to new contexts. Meta-analytic evidence (Sala & Gobet, 2019) is sobering: near transfer consistently occurs, but **far transfer is rare to nonexistent**. This has major implications: Pyri should track demonstrated transfer separately from in-context mastery, and expect transfer to be limited.

## Your current five properties need restructuring

| Current Property | Verdict | Research-Based Action |
|------------------|---------|----------------------|
| **Sensitivity** (awareness/noticing) | Keep but rename | Maps to attention/salience in ACT-R spreading activation; rename to **Salience** |
| **Bandwidth** (connections to other concepts) | Keep but specify | Maps to SOLO's relational level; specify as **Integration Level** (structural complexity) |
| **Automaticity** (effortless application) | Merge | Redundant with Latency; both are retrieval strength |
| **Precision** (accuracy vs. experts) | Split | Conflates accuracy and depth; split into **Accuracy** and **Depth** |
| **Latency** (retrieval speed) | Rename and add complement | Rename to **Retrieval Strength**; add **Storage Strength** |

**Properties to add:**

- **Storage Strength**: Predicts long-term retention and resistance to forgetting; update based on spaced repetition patterns, not current performance
- **Depth**: Situation model level (surface/textbase/situation); distinct from accuracy
- **Transfer**: Has this knowledge been applied outside original learning context?
- **Confidence Calibration**: Does user's self-assessment match actual performance? Metacognitive dimension missing from your framework

## Domain-specific properties must supplement universal ones

The cognitive science evidence supports a **hybrid architecture**. Universal cognitive constraints—working memory limits (~4 items), retrieval/storage dynamics, power-law forgetting—apply across all domains. But the **specific properties that matter** for assessing understanding vary significantly by domain type.

For **language learning**, the declarative-procedural distinction is paramount. Declarative knowledge (knowing grammar rules) can become procedural (automatic use) through practice, but these represent different memory systems with different learning trajectories. Add properties for: Declarative vs. Procedural knowledge type, Receptive vs. Productive capability (recognition vs. generation), Fluency vs. Accuracy balance. Duolingo's implicit grammar approach and Babbel's explicit instruction target these differently.

For **mathematics and formal sciences**, procedural fluency and conceptual understanding form a bidirectional relationship that must be tracked separately. A student can execute algorithms without understanding why they work (high procedural, low conceptual) or explain principles without computational fluency (high conceptual, low procedural). Research shows **Star's matrix**: both procedural and conceptual knowledge can be either superficial or deep. Add properties for: Procedural Level, Conceptual Level, Proof Comprehension (for formal systems).

For **scientific literacy**, epistemic cognition—understanding how scientific knowledge is constructed and evaluated—represents a distinct dimension. Model-based reasoning capability and experimental design intuition matter beyond content knowledge. Add properties for: Epistemic Understanding (how science works), Model-Based Reasoning.

For **narrative/fiction**, readers construct situation models tracking five dimensions simultaneously: time, space, characters, causality, and intentionality (character goals). Character model construction—building trait-based mental models that generate expectations—is fiction-specific. Add properties for: Character Model Quality, Thematic Tracking, Narrative Coherence.

For **philosophy/humanities**, argumentation quality, perspective-taking breadth, and interpretation depth represent the core competencies. Unlike STEM domains with canonical answers, humanities often require tracking multiple valid interpretations.

## Bayesian update formulas for Pyri's behavioral signals

Standard BKT provides the mathematical foundation. For a binary observation (correct/incorrect response), the posterior knowledge probability updates as:

**After correct response:**
```
P(L|correct) = P(L)(1-P(S)) / [P(L)(1-P(S)) + (1-P(L))P(G)]
```

**After incorrect response:**
```
P(L|incorrect) = P(L)P(S) / [P(L)P(S) + (1-P(L))(1-P(G))]
```

**Learning transition:**
```
P(L_new) = P(L|obs) + (1 - P(L|obs))P(T)
```

For Pyri's **noisy behavioral signals** (highlights, questions, reading time), you need signal-specific likelihood models. The fundamental challenge: **reading time is ambiguous**—fast reading could mean easy content OR superficial skimming; slow reading could mean difficulty OR deep engagement. Question-asking is similarly ambiguous: confusion OR deep curiosity.

**Recommended approach**: Model each signal with context-dependent likelihoods:

```python
def update_from_highlight(P_L, highlight_density, passage_difficulty):
    # High highlighting of difficult passages suggests engagement
    # High highlighting of easy passages may indicate uncertainty
    if passage_difficulty > 0.7:  # Hard passage
        engagement_signal = highlight_density  # More = engaged
    else:  # Easy passage  
        engagement_signal = 1 - highlight_density  # Less = confident
    
    # Modest update toward engagement signal
    P_L_new = P_L + 0.1 * (engagement_signal - P_L)
    return clip(P_L_new, 0.05, 0.95)
```

**For temporal decay**, ACT-R's power-law formula provides the gold standard:
```
B(t) = ln(Σₖ tₖ^(-d)) + constant
```
where tₖ is time since the k-th practice event and d ≈ 0.5 is the decay rate. Retrieval probability then follows the logistic function on activation.

**Recommended priors** (from pyBKT research):
- P(L₀): Beta(1, 4) — students usually start not knowing
- P(T): Beta(2, 8) — learning is gradual
- P(G): Beta(1, 3) — low guessing rate
- P(S): Beta(1, 9) — very low slip rate

**Update granularity**: Per-interaction updates work for exercises with clear outcomes; per-session batch updates work better for passive reading where signals aggregate over time. For highlights and notes, batch at chapter or session level; for quiz responses, update immediately.

## The cold-start problem has practical solutions

For new users with no interaction history, research identifies several approaches. **Prior-per-student** uses the first response to select between two priors (higher if correct, lower if incorrect). **Hierarchical Bayesian models** let new students inherit population parameters with individual deviation terms: θⱼ ~ N(μθ, σ²θ) where population mean μθ is learned from all users. **Knowledge graph propagation** uses Pyri's Lattice structure: if a user demonstrates mastery of prerequisite concepts, propagate higher priors to dependent concepts.

The DKVMN architecture (Dynamic Key-Value Memory Networks) specifically addresses cold-start by maintaining separate key memory (static concept representations) and value memory (dynamic student states). New students start with zero value memory but benefit from pre-trained concept embeddings.

## Validation requires multiple evidence streams

Ground truth for internal mental states is fundamentally inaccessible—you can only validate through proxies. Research recommends a **multi-level validation framework**:

**Technical validation**: AUC-ROC ≥ 0.75 for binary predictions (does this user know concept X?), RMSE < 0.45 for probability calibration. Compare against pyBKT baseline as minimum acceptable model. Standard BKT achieves 0.68-0.76 AUC; deep learning models (DKT, SAKT) reach 0.82-0.88.

**Predictive validation**: Model should predict performance **3+ interactions ahead**, not just next response. This tests whether properties capture stable knowledge rather than momentary performance. Longitudinal prediction (end-of-book quiz performance) provides stronger evidence than item-level prediction.

**Criterion validation**: Correlate Pyri's property estimates with external assessments—reading comprehension tests, domain-specific concept inventories, transfer tasks. Correlation r ≥ 0.3 indicates meaningful relationship.

**Consequential validation**: A/B test whether Pyri's model-driven recommendations improve learning outcomes. The ASSISTments platform has run 22+ randomized controlled trials validating their learner models through downstream effects. This is the gold standard but requires significant user base and time.

**Qualitative validation**: Think-aloud studies with users can reveal whether property assignments "feel right" and surface edge cases where the model systematically fails.

## Three critical open questions for empirical resolution

**First: How should signals be weighted when they conflict?** When a user highlights extensively (suggesting engagement) but reads quickly (suggesting superficiality), which signal dominates? The research literature provides no clear answer because most learner modeling focuses on exercise-based systems with clear correct/incorrect signals. Pyri's reading-focused design requires empirical study of how highlighting patterns, reading time, question frequency, and note quality actually predict comprehension outcomes.

**Second: Does situation model depth generalize across domains?** Kintsch's surface/textbase/situation model hierarchy is validated for expository text comprehension, but does it apply equally to fiction (where "situation" might mean narrative world model), mathematics (where "situation" might mean problem representation), and philosophical arguments (where "situation" might mean argumentative structure)? Your design assumes universal applicability, but this requires validation.

**Third: What update granularity optimizes the accuracy-responsiveness tradeoff?** Frequent updates make the model responsive but susceptible to noise; infrequent updates provide stability but miss important changes. The optimal granularity likely varies by signal type (immediate for quiz responses, batched for reading patterns) and user engagement level (more responsive for new users, more stable for long-term users).

## Open-source implementations to build on

**pyBKT** (github.com/CAHLR/pyBKT, ~180 stars, MIT license, active through 2023) provides the Bayesian baseline. It offers scikit-learn-style API, multiple BKT variants (forgetting, item difficulty, individualization), and is **30,000× faster** than standard implementations through optimized C++ backend. Start here for interpretable, theoretically-grounded models.

**pyKT** (github.com/pykt-team/pykt-toolkit, 328 stars, active through April 2025) implements **26+ deep learning knowledge tracing models** including DKT, DKVMN, SAKT, SAINT, AKT, and recent architectures like simpleKT and sparseKT. It includes preprocessed versions of major datasets and provides the strongest predictive performance. Use for benchmarking and if interpretability is less critical than accuracy.

**EdNet** (github.com/riiid/ednet) provides the largest public educational dataset: **131M+ interactions** from 784K+ students with timestamps, response times, lecture consumption, and skill tags. Essential for validating models at scale.

**PyMC** (pymc.io) enables custom Bayesian models beyond standard BKT. Use for hierarchical models with per-user parameters, incorporating Pyri-specific signals like highlight patterns into likelihood models, and quantifying uncertainty in property estimates.

**Neo4j** provides graph database infrastructure for the Lattice, with native Python driver and graph algorithms for prerequisite relationship analysis and learning path optimization.

## Recommended property architecture for Pyri

**Universal layer** (apply to all concepts across all domains):

1. **Retrieval Strength** [0-1]: Current accessibility; measured by response speed and accuracy on recall
2. **Storage Strength** [0-1]: Long-term durability; inferred from retention across spaced intervals  
3. **Salience** [0-1]: Attention/noticing when relevant; measured by highlighting and question patterns
4. **Integration Level** [1-5]: Structural complexity (SOLO levels); measured by explanation quality
5. **Depth** [1-3]: Representation level (surface/textbase/situation); measured by inference vs. recall
6. **Accuracy** [0-1]: Correctness relative to canonical understanding; measured by assessment
7. **Transfer** [binary]: Has knowledge been applied outside original context?
8. **Calibration** [0-1]: Self-assessment accuracy; measured by confidence vs. performance

**Domain-specific extensions**:

- Language: Declarative/Procedural type, Receptive/Productive, Fluency/Accuracy
- Mathematics: Procedural Level, Conceptual Level, Proof Comprehension  
- Science: Epistemic Understanding, Model-Based Reasoning
- Fiction: Character Model Quality, Thematic Tracking, Narrative Coherence
- Humanities: Argumentation Quality, Perspective Breadth, Interpretation Depth

This architecture respects cognitive science evidence for universal memory mechanisms while accommodating domain-specific competency dimensions. It eliminates the Automaticity/Latency redundancy, adds the critical Storage Strength dimension, and separates Accuracy from Depth. The 8 universal properties plus domain extensions provide comprehensive coverage without inappropriate universality.