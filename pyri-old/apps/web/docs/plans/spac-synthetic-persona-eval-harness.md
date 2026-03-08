# SPAC Synthetic Persona Evaluation Harness

**Date:** 2026-02-09
**Status:** Design spec, pending implementation
**Parent document:** `spac-flywheel-design-v2.md`
**Purpose:** Break the circular labeling problem by manufacturing ground truth through synthetic personas with known mental models

---

## 1. The Problem This Solves

The SPAC Flywheel's Behavioral Extractor needs training data that doesn't exist. No one has ever mapped a person's mental models as a graph, so there's no labeled dataset of "conversation → mental model graph" to train against.

**The insight:** We can manufacture the ground truth. Create an AI persona with a *known* mental model, have it interact with Pyri as a reader, then compare Pyri's extraction against the known model. The delta is the training signal.

This solves three problems simultaneously:
1. **Cold start** — generates hundreds of labeled examples before any real user touches the system
2. **Representation validation** — reveals whether the mental model representation can express what matters
3. **Algorithm evaluation** — measures extraction accuracy with known ground truth

---

## 2. Architecture Overview

```
┌─────────────────────────────────────────────────────────────┐
│                   PERSONA GENERATOR                         │
│  Creates a persona with a KNOWN mental model specification  │
│  for a specific book                                        │
└──────────────────────┬──────────────────────────────────────┘
                       │ persona + mental model
                       ▼
┌─────────────────────────────────────────────────────────────┐
│                   PERSONA BEHAVIOR ENGINE                    │
│  For each text segment: consults mental model →             │
│  generates realistic reader behavior                        │
│  (highlights, questions, chat messages, connections)         │
└──────────────────────┬──────────────────────────────────────┘
                       │ API calls (curl/requests)
                       ▼
┌─────────────────────────────────────────────────────────────┐
│                   PYRI (existing system)                     │
│  Receives interaction → Behavioral Extractor runs →         │
│  Updates reader lattice                                      │
└──────────────────────┬──────────────────────────────────────┘
                       │ extraction results
                       ▼
┌─────────────────────────────────────────────────────────────┐
│                   EVALUATION ENGINE                          │
│  Compares Pyri's extraction against known ground truth      │
│  Produces accuracy metrics + diagnostic analysis             │
└─────────────────────────────────────────────────────────────┘
```

**No browser use.** All persona interactions go through API calls (curl/Python requests). This enables:
- ~1-2s per interaction (vs. 5-10s with browser)
- Dozens of concurrent persona sessions
- Hundreds-thousands of data points per hour
- No dependency on frontend correctness

---

## 3. The Mental Model Representation (Line in the Sand)

This is the starting representation. It is deliberately simple. It will be wrong. The outer loop (Section 7) exists to revise it.

```python
@dataclass
class PersonaMentalModel:
    """A synthetic persona's known mental model for a specific book."""

    # What the persona knows
    concepts_known: List[ConceptKnowledge]

    # What connections the persona has made
    connections: List[KnownConnection]

    # What the persona gets wrong
    misconceptions: List[Misconception]

    # What the persona doesn't know (and doesn't know they don't know)
    blind_spots: List[BlindSpot]

    # Reader archetype (affects behavior style, not knowledge)
    archetype: ReaderArchetype

    # Metadata
    book_id: str
    persona_id: str
    version: str  # representation version (v1, v2, ...)


@dataclass
class ConceptKnowledge:
    """A concept the persona knows about."""
    concept_name: str                    # Must match book's concept taxonomy
    understanding_level: str             # "deep" | "surface" | "fragile"
    can_explain: bool                    # Can articulate it clearly
    can_apply: bool                      # Can use it in new contexts
    can_connect: bool                    # Can link it to other concepts
    source: str                          # "prior_knowledge" | "this_book" | "other_book"


@dataclass
class KnownConnection:
    """A connection the persona has made between concepts."""
    from_concept: str
    to_concept: str
    strength: float                      # 0.0-1.0
    is_correct: bool                     # Does this connection actually hold?
    nature: str                          # "causal" | "analogical" | "hierarchical" | "contrastive"


@dataclass
class Misconception:
    """Something the persona believes incorrectly."""
    concept: str
    belief: str                          # What the persona thinks
    reality: str                         # What's actually true
    confidence: float                    # How sure the persona is (high = harder to correct)
    observable_in: str                   # How this misconception manifests in conversation


@dataclass
class BlindSpot:
    """Something the persona doesn't know and isn't aware of missing."""
    concept: str
    why_missing: str                     # "never encountered" | "skipped" | "forgot"
    adjacent_to: List[str]              # Concepts the persona DOES know that neighbor this one


@dataclass
class ReaderArchetype:
    """How the persona behaves as a reader (independent of knowledge)."""
    name: str                            # "verbal_processor" | "quiet_annotator" | "questioner" | "connector" | "struggler"
    verbosity: float                     # 0.0-1.0 (how much text per interaction)
    highlight_frequency: float           # 0.0-1.0 (how often they highlight)
    question_frequency: float            # 0.0-1.0 (how often they ask questions)
    connection_tendency: float           # 0.0-1.0 (how often they make cross-references)
    correction_willingness: float        # 0.0-1.0 (how readily they revise beliefs)
```

### 3.1 Why This Representation

| Design Choice | Rationale |
|--------------|-----------|
| `understanding_level` is categorical, not numeric | Avoids false precision. "Deep" vs. "surface" vs. "fragile" is distinguishable from behavior; 0.73 vs. 0.71 is not. |
| `can_explain` / `can_apply` / `can_connect` as separate booleans | These are independently testable. A persona can explain a concept but not apply it (textbook knowledge). |
| Misconceptions are explicit | The most valuable training signal. If Pyri's Extractor catches a misconception the persona holds, that's high-value extraction. If it misses one, that's a clear failure. |
| Blind spots are explicit | Tests extraction of absences. The persona never mentions concept X — does the Extractor correctly infer the gap? |
| Archetype is separate from knowledge | Same mental model, different behavior. Tests whether the Extractor works across communication styles. |

### 3.2 What This Representation Cannot Express (Known Limitations)

- **Hierarchical structure:** No nesting — "anchoring is part of System 1" is not representable. Revisit in v2 if failures cluster here.
- **Temporal evolution:** The model is a snapshot, not a trajectory. The persona's model doesn't change mid-session (it can in v2).
- **Emotional valence:** No representation of "the persona finds this concept exciting/boring/threatening." This affects engagement but not extraction accuracy in Phase 1.
- **Metacognition:** No representation of "the persona knows they don't understand X." The persona either knows or doesn't; it doesn't know about its own knowing.

---

## 4. Persona Behavior Engine

The Behavior Engine translates a PersonaMentalModel into realistic reader interactions. For each text segment the persona "reads," it:

1. **Consults its mental model:** Which concepts in this segment does the persona know? At what level? Are any misconceptions triggered?
2. **Decides on behavior:** Based on archetype + mental model, what does the persona do?
3. **Generates the interaction:** Produces the actual text (highlight, chat message, question, annotation)

### 4.1 Behavior Decision Matrix

For each text segment containing concepts the persona encounters:

| Persona Knows Concept | Understanding Level | Archetype Tendency | Likely Behavior |
|-----------------------|--------------------|--------------------|-----------------|
| Yes | Deep | Verbal Processor | Explains it, connects to prior knowledge |
| Yes | Deep | Quiet Annotator | Highlights key phrase, moves on |
| Yes | Surface | Questioner | Asks clarifying question |
| Yes | Fragile | Connector | Attempts connection, may get it wrong |
| No (blind spot) | - | Any | No reaction (the absence IS the signal) |
| Misconception | High confidence | Verbal Processor | States the misconception confidently |
| Misconception | Low confidence | Questioner | Asks "Is it true that...?" |

### 4.2 Behavior Generation Prompt

The Behavior Engine is itself an LLM call:

```
Input:
  - persona_mental_model: PersonaMentalModel
  - text_segment: str (the book passage being "read")
  - conversation_history: List[str] (prior interactions in this session)
  - archetype_instructions: str (how this archetype behaves)

Output:
  - action: "highlight" | "chat" | "question" | "annotate" | "skip"
  - content: str (the actual text the persona produces)
  - intent: str (what the persona is trying to express — THIS IS THE LABEL)
  - concepts_activated: List[str] (which mental model concepts drove this behavior)
  - misconceptions_expressed: List[str] (which misconceptions surfaced, if any)
```

**Critical field: `intent`.** This is what the persona "meant" by their behavior. It is the ground truth label. When the persona highlights a passage about anchoring and the intent is "this connects to what I read about priming in the other book," the Extractor should detect that cross-domain connection. If it doesn't, that's a measurable miss.

### 4.3 API Interaction Sequence

For each persona reading session:

```python
# 1. Create/use persona's test account
user_id = PERSONA_USER_IDS[persona.persona_id]

# 2. Start a Journey 2 session
response = requests.post(
    f"{BASE_URL}/api/journey2/session?action=start",
    headers=auth_headers(user_id),
    json={"book_id": persona.book_id}
)
session_id = response.json()["session_id"]

# 3. For each text segment in the book
for segment in book_segments:
    # Persona decides what to do
    behavior = behavior_engine.generate(
        persona=persona,
        segment=segment,
        history=conversation_history
    )

    if behavior.action == "skip":
        continue

    if behavior.action == "chat" or behavior.action == "question":
        # Send chat message
        response = requests.post(
            f"{BASE_URL}/api/chat",
            headers=auth_headers(user_id),
            json={
                "message": behavior.content,
                "session_id": session_id,
                "chapter_id": segment.chapter_id
            }
        )
        conversation_history.append(behavior.content)
        conversation_history.append(response.json()["reply"])

    if behavior.action == "highlight":
        # Submit annotation
        response = requests.post(
            f"{BASE_URL}/api/annotations",
            headers=auth_headers(user_id),
            json={
                "text": behavior.content,
                "book_id": persona.book_id,
                "chapter_id": segment.chapter_id
            }
        )

    # Log the ground truth label
    evaluation_log.append({
        "persona_id": persona.persona_id,
        "segment_id": segment.id,
        "behavior": behavior,
        "ground_truth_intent": behavior.intent,
        "ground_truth_concepts": behavior.concepts_activated,
        "ground_truth_misconceptions": behavior.misconceptions_expressed,
        "timestamp": datetime.now()
    })

# 4. End session
requests.post(
    f"{BASE_URL}/api/journey2/session?action=end",
    headers=auth_headers(user_id),
    json={"session_id": session_id}
)
```

---

## 5. Evaluation Engine

After a persona session completes, the Evaluation Engine compares Pyri's extractions against the known ground truth.

### 5.1 What Gets Compared

| Ground Truth (from Persona) | Pyri's Extraction | Metric |
|----------------------------|-------------------|--------|
| `concepts_activated` | `concepts_used_correctly` + `concepts_used_incorrectly` | Concept detection F1 |
| `misconceptions_expressed` | `concepts_used_incorrectly` | Misconception detection recall |
| `connections_demonstrated` (from intent) | `connections_demonstrated` | Connection detection F1 |
| Blind spots (concept never mentioned) | Absence in extraction | Correct absence rate |
| `engagement_level` (from archetype) | `engagement_level` | Classification accuracy |
| `is_organic` (always true for persona) | `is_organic` | Should always be true |

### 5.2 Aggregate Metrics

Per persona session:
```python
@dataclass
class PersonaEvalResult:
    persona_id: str
    archetype: str
    book_id: str

    # Core accuracy
    concept_detection_f1: float        # Did we detect the right concepts?
    connection_detection_f1: float     # Did we detect the right connections?
    misconception_recall: float        # Did we catch misconceptions?
    absence_accuracy: float            # Did we correctly identify gaps?

    # Breakdowns
    accuracy_by_understanding_level: Dict[str, float]  # deep/surface/fragile
    accuracy_by_concept_source: Dict[str, float]       # prior/this_book/other
    missed_signals: List[MissedSignal]                  # What we got wrong and why
    false_positives: List[FalsePositive]                # What we hallucinated

    # Meta
    total_interactions: int
    total_concepts_in_ground_truth: int
    total_connections_in_ground_truth: int
```

Across all personas:
```python
@dataclass
class BatchEvalResult:
    # Per-archetype breakdown
    accuracy_by_archetype: Dict[str, float]

    # Overall
    mean_concept_f1: float
    mean_connection_f1: float
    mean_misconception_recall: float

    # The key question
    accuracy_variance_across_archetypes: float  # High = need personalization. Low = generic works.

    # Representation diagnostics
    representation_failures: List[str]  # Cases where the representation couldn't express what was needed
```

### 5.3 The Diagnostic Framework

When accuracy is low, the evaluation produces a diagnosis:

| Failure Pattern | Diagnosis | Action |
|----------------|-----------|--------|
| Extractor consistently misses a *type* of signal (e.g., never catches misconceptions) | **Algorithm problem** | Improve extraction prompt/examples |
| Extractor catches signals but maps them to wrong concepts | **Algorithm problem** (entity resolution) | Improve Stage 3 RESOLVE |
| Extractor catches signals correctly but the representation can't express what was found | **Representation problem** | Revise PersonaMentalModel (outer loop) |
| Persona behavior doesn't feel realistic (too obvious, too clean) | **Persona generation problem** | Improve Behavior Engine prompts |
| Accuracy varies wildly by archetype (>0.2 spread) | **Personalization needed** | Add archetype-aware extraction |
| Accuracy is uniformly low across all archetypes | **Fundamental problem** | Revisit the extraction approach entirely |
| High false positive rate (Extractor sees things that aren't there) | **Over-extraction bias** | Tighten extraction confidence thresholds |
| High false negative rate (Extractor misses real signals) | **Under-extraction bias** | Loosen thresholds or add gleaning pass |

---

## 6. Persona Test Accounts

Each persona gets a dedicated user account for clean data isolation.

### 6.1 Account Setup

| Persona | Email | User ID | Archetype |
|---------|-------|---------|-----------|
| Persona A | `persona_verbal@test.local` | 100 | Verbal Processor |
| Persona B | `persona_quiet@test.local` | 101 | Quiet Annotator |
| Persona C | `persona_questioner@test.local` | 102 | Questioner |
| Persona D | `persona_connector@test.local` | 103 | Connector |
| Persona E | `persona_struggler@test.local` | 104 | Struggler |

User IDs 100-199 are reserved for synthetic personas. Any analytics or real-user metrics should exclude `user_id >= 100 AND user_id < 200`.

### 6.2 Why Separate Accounts

1. **Data isolation:** Each persona's lattice, conversation history, and extraction results are naturally separated by `user_id`
2. **Personalization testing:** Compare extraction accuracy across personas to answer "is extraction user-dependent or generic?"
3. **Reproducibility:** Re-run the same persona against a new algorithm version and compare results
4. **No cleanup needed:** Each persona's data is self-contained; reset by clearing that user's data

### 6.3 Scaling

Phase 1: 3-5 personas (one per archetype), single book
Phase 2: Multiple personas per archetype (vary prior knowledge), multiple books
Phase 3: Persona variations within archetypes (different verbosity levels, different domain expertise)

---

## 7. The Outer Loop: Improving the Representation

The inner loop (DSPy optimization of the Extractor) assumes a fixed mental model representation. The outer loop improves the representation itself.

### 7.1 Protocol

```
1. Define representation vN (start with v1 from Section 3)
2. Generate 3-5 personas using representation vN
3. Run all personas through Pyri (inner loop)
4. Collect evaluation results
5. Analyze failures:
   - If failures are algorithmic → run DSPy optimization (inner loop)
   - If failures are representational → proceed to step 6
6. MANUAL REVIEW: Examine representation failures
   - What couldn't the representation express?
   - What structures are missing?
   - What fields are never used (drop them)?
7. Revise representation → vN+1
8. Re-generate personas using vN+1
9. Run same book segments to enable direct comparison
10. Did accuracy improve? If yes → continue. If no → deeper analysis.
```

### 7.2 Representation Version Log

Every representation revision gets logged:

```python
@dataclass
class RepresentationVersion:
    version: str                          # "v1", "v2", etc.
    date: str
    changes_from_previous: List[str]     # What changed and why
    motivation: str                       # What failure pattern triggered the revision
    accuracy_before: float               # Mean F1 on standard persona set
    accuracy_after: float                # Mean F1 after revision
    fields_added: List[str]
    fields_removed: List[str]
    fields_modified: List[str]
```

This log IS the empirical record of "what does a mental model look like?" — answered iteratively through testing, not theorizing.

### 7.3 When to Stop the Outer Loop

The representation is "good enough" when:
- Representation failures are <5% of all failures (most failures are algorithmic, fixable by optimization)
- Accuracy meets Phase 1 targets (concept F1 > 0.7, connection F1 > 0.6)
- Adding fields to the representation does not materially improve accuracy

---

## 8. Integration with SPAC Design v2

This harness feeds directly into the SPAC Flywheel:

| SPAC Component | How Harness Helps |
|---------------|-------------------|
| Layer 1 (Execution) | Synthetic data validates the Behavioral Extractor before real users |
| Layer 2 (Feedback) | Replaces Mechanism A (Predictive Testing) during development — synthetic personas provide denser feedback than real users |
| Layer 3 (Self-Improvement) | Generates the training examples needed for DSPy BootstrapFewShot (50-200 examples) |
| Analyst Fix #1 (Pipeline integration) | Forces us to define the actual API interface because the harness calls it |
| Analyst Fix #2 (Sub-type definitions) | The PersonaMentalModel and BehavioralExtraction types must be defined concretely for comparison |
| Analyst Fix #3 (Prediction Engine) | The harness IS the prediction engine during development — known ground truth replaces prediction-and-test |

### 8.1 Phasing

| When | What | Data Source |
|------|------|-------------|
| Before any real users | Run synthetic personas to validate Extractor | Synthetic only |
| Early real users (1-10) | Run both synthetic and real; compare patterns | Both |
| Growing user base (10-50) | Phase out synthetic; real data is richer | Mostly real |
| Ongoing | Use synthetic for regression testing after algorithm changes | Synthetic for testing, real for optimization |

---

## 9. Implementation Checklist

### Prerequisites
- [ ] Journey 2 session API working (`/api/journey2/session`)
- [ ] Chat API working with session context (`/api/chat`)
- [ ] Behavioral Extractor implemented (SPAC Design v2, Section 3.1)
- [ ] Test user accounts created (user_ids 100-104)

### Step 1: Persona Generator
- [ ] Define `PersonaMentalModel` dataclass in `apps/ai/app/models/`
- [ ] Create 1 hand-crafted persona for "Thinking, Fast and Slow" (the test book)
- [ ] Validate that the persona specification feels complete for that book

### Step 2: Behavior Engine
- [ ] Implement behavior generation LLM prompt
- [ ] Test with single persona, single chapter
- [ ] Manual review: does the generated behavior feel realistic?

### Step 3: API Integration
- [ ] Script that runs a persona through a full reading session via API calls
- [ ] Logging of ground truth labels alongside each interaction
- [ ] Verify that Pyri's Extractor runs on persona interactions identically to real users

### Step 4: Evaluation Engine
- [ ] Implement comparison logic (ground truth vs. extraction)
- [ ] Compute per-persona and aggregate metrics
- [ ] Generate diagnostic report

### Step 5: First Full Run
- [ ] Run 3-5 personas through 1 book
- [ ] Analyze results
- [ ] Identify whether failures are algorithmic or representational
- [ ] First DSPy optimization cycle using synthetic data

---

## 10. Open Questions

1. **Which book to start with?** "Thinking, Fast and Slow" is concept-rich and well-structured, making it good for testing. But it's also long. Consider using a subset (first 3 chapters).

2. **How realistic does persona behavior need to be?** If the Behavior Engine produces "too clean" behavior (obvious signals, no ambiguity), the Extractor may overfit to synthetic patterns and underperform on real users. We may need to inject noise.

3. **Can we use the same persona with different extraction algorithm versions?** Yes, if we record the exact interaction sequence. Replay the same interactions against a new Extractor to get a controlled comparison.

4. **Should the persona's mental model evolve during a session?** In v1, no — the model is a snapshot. In v2, the persona should "learn" from the book (some concepts move from blind_spot to surface understanding). This makes the evaluation much richer but also more complex.

---

## Related Documents

| Document | Path |
|----------|------|
| SPAC Flywheel Design v2 | `apps/web/docs/plans/spac-flywheel-design-v2.md` |
| v1 SPAC Spec | `apps/web/docs/plans/pyri-self-improving-system-spec.md` |
| Existing Pipeline | `apps/ai/app/modules/graph_update_pipeline.py` |
| Sequential Thinking Prompt v2 | `apps/web/docs/plans/sequential-thinking-flywheel-prompt-v2.md` |
