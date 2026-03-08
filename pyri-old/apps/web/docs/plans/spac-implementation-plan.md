# SPAC Implementation Plan: Synthetic Persona Evaluation Harness + Behavioral Extractor

**Date:** 2026-02-09
**Source:** `spac-flywheel-design-v2.md` + `spac-synthetic-persona-eval-harness.md`
**Scope:** Define contracts → Build harness + Extractor → Iterate

---

## Context

This plan implements the SPAC Flywheel's Phase 1: the Minimum Viable Extraction Loop. It follows the "Define → Build → Iterate" approach:

- **Step 1 (Define):** Concrete types that both the persona and Extractor share
- **Step 2 (Build):** Harness + Extractor + Evaluation engine as a unit
- **Step 3 (Iterate):** Run synthetic personas, measure, diagnose, improve

### Critical Codebase Facts (from exploration)

1. **Chat messages do NOT trigger graph updates today.** They only log behavioral signals to `journey2_behavioral_signals`. The Behavioral Extractor is a NEW code path.
2. **Graph updates happen in two places:** During analytical read (shadow mode, `pyri_target` labels) and during highlight triggers (lattice mode via `BayesianUpdateService`, `user_lattice` labels). The reader's lattice uses Neo4j label `user_lattice` — NOT `pyri_reader` as the design doc suggests.
3. **The existing `unified_graph_update()` signature** takes `section_text` as primary input and has `mode: "shadow" | "lattice"`. It does NOT accept behavioral labels. A new entry point or mode is needed.
4. **Test users are created via SQL** (`db-test-data.sql`). The existing test auth bypass (`environment-constants.php`) only supports a SINGLE test user (`TEST_USER_ID = 1`). Persona accounts need both SQL inserts AND auth bypass changes.
5. **The chat API** is `POST /api/journey2/chat` with `{query, session_id}`. The AI service endpoint is `POST http://localhost:8003/chat` with a richer `ChatRequest` model.
6. **Highlights go through** `POST /api/journey2/highlight-trigger` → `BayesianUpdateService::process_trigger()`.
7. **The PHP `BehavioralSignalService`** already logs triggers to MySQL `journey2_behavioral_signals` table. There is no Python equivalent — the AI service will need its own MySQL write path for logging behavioral extractions (see Task 2.7).
8. **The existing pipeline uses 5 properties** (sensitivity, bandwidth, automaticity, precision, latency) everywhere — `CalibratedNode`, `PROPERTY_DEFAULTS`, `batch_upsert_nodes_and_edges`, Neo4j storage. The design v2's 3-property model (Precision, Richness, Sensitivity) is aspirational but not yet compatible with the existing schema.
9. **The chat router does NOT currently access `lattice_db`** or have any concept of reading the current lattice state. Adding extraction requires new imports and data-fetching logic.
10. **DSPy version check needed.** The CLAUDE.md warns: "Check installed versions before writing code." Verify `BootstrapFewShot` availability before Task 3.5.

---

## Step 1: Define the Contracts

**Goal:** Define the shared type system that both the Persona Generator and the Behavioral Extractor use. This is the foundation — everything else depends on these types being concrete.

**Estimated scope:** ~3 files, ~300 lines of Python dataclasses/Pydantic models

### Task 1.1: Define PersonaMentalModel types

**File:** `apps/ai/app/models/persona_schema.py` (NEW)

Define the types from the harness spec:
- `PersonaMentalModel` — the full persona specification
- `ConceptKnowledge` — what the persona knows (concept, understanding_level, can_explain, can_apply, can_connect, source)
- `KnownConnection` — connections the persona has made (from, to, strength, is_correct, nature)
- `Misconception` — what the persona gets wrong (concept, belief, reality, confidence, observable_in)
- `BlindSpot` — what the persona doesn't know (concept, why_missing, adjacent_to)
- `ReaderArchetype` — behavioral style (name, verbosity, highlight_frequency, question_frequency, connection_tendency, correction_willingness)

**Validation:** Each type should have a `to_prompt_context()` method that serializes it for LLM consumption (the Behavior Engine needs to feed these to an LLM prompt).

### Task 1.2: Define BehavioralExtraction types

**File:** `apps/ai/app/models/behavioral_schema.py` (NEW)

Define ALL types from the design v2's `BehavioralExtraction` dataclass (Section 3.1). Every field listed below is required for Phase 1:

**`BehavioralExtraction`** — full extraction output:
- `concepts_used_correctly: List[ConceptUse]` — reader applied concept accurately
- `concepts_used_incorrectly: List[ConceptUse]` — reader misapplied concept
- `concepts_mentioned_with_hesitation: List[str]` — uncertainty markers detected
- `connections_demonstrated: List[ConnectionEvidence]` — reader linked X to Y
- `connections_confused: List[ConnectionEvidence]` — reader conflated or mislinked
- `assumptions_surfaced: List[str]` — reader made an assumption explicit
- `corrections_made: List[Correction]` — reader revised a prior belief
- `questions_asked: List[ReaderQuestion]` — what the reader wanted to know
- `engagement_level: EngagementLevel` — "deep" | "surface" | "disengaged"
- `is_organic: bool` — True = reader-initiated, False = prompted by Pyri
- `evidence_quotes: List[str]` — direct quotes supporting each label
- `confidence: float` — overall extraction confidence [0, 1]

**Sub-types:**
- `ConceptUse` — (concept_name: str, usage_context: str, is_correct: bool, evidence_quote: str, confidence: float)
- `ConnectionEvidence` — (from_concept: str, to_concept: str, connection_nature: str ["causal"|"analogical"|"hierarchical"|"contrastive"], is_explicit: bool, evidence_quote: str, confidence: float)
- `Correction` — (concept: str, old_belief: str, new_belief: str, trigger: str)
- `ReaderQuestion` — (question_text: str, target_concept: str, question_type: str ["clarification"|"extension"|"challenge"])
- `EngagementLevel` — enum: "deep" | "surface" | "disengaged"

**Critical comparability rules:**
- `ConceptUse.concept_name` must use the same canonical naming as `ConceptKnowledge.concept_name`
- `ConnectionEvidence(from_concept, to_concept)` must be comparable to `KnownConnection(from_concept, to_concept)`
- `ConnectionEvidence.connection_nature` must use the same vocabulary as `KnownConnection.nature`
- Need a shared `normalize_concept_name()` function (already exists as `normalize_name()` in `graph_update_pipeline.py`)

### Task 1.3: Define Evaluation comparison types

**File:** `apps/ai/app/models/evaluation_schema.py` (NEW)

Define the types for comparing persona ground truth against extraction:
- `PersonaEvalResult` — per-persona session metrics (concept_detection_f1, connection_detection_f1, misconception_recall, absence_accuracy, accuracy_by_understanding_level, missed_signals, false_positives)
- `BatchEvalResult` — aggregate across personas (accuracy_by_archetype, mean_f1s, accuracy_variance, representation_failures)
- `MissedSignal` — what the Extractor missed (expected_concept, expected_connection, failure_type)
- `FalsePositive` — what the Extractor hallucinated (claimed_concept, claimed_connection, why_wrong)
- `DiagnosticReport` — the failure pattern analysis (algorithm_failures, representation_failures, persona_failures, recommendation)

### Task 1.4: Define pipeline integration interface

**File:** `apps/ai/app/modules/graph_update_pipeline.py` (MODIFY)

Add a new entry point for conversation-mode processing:

```python
async def conversation_graph_update(
    self,
    behavioral_extraction: BehavioralExtraction,
    user_id: str,
    session_id: str,
    existing_graph: Optional[List[LatticeNode]] = None,
    lattice_db: Optional[Any] = None,
) -> PipelineResult:
    """Process behavioral extraction from a conversation turn.

    Unlike unified_graph_update() which processes book text through all 6 stages,
    this entry point:
    - SKIPS Stage 1 (DISTILL) — behavioral labels replace semantic extraction
    - ADAPTS Stage 2 (EXTRACT) — converts behavioral labels to CandidateNodes/Edges
    - USES Stage 3 (RESOLVE) unchanged — entity resolution still needed
    - ADAPTS Stage 4 (EVALUATE+CONNECT) — uses behavioral evidence for edge detection
    - ADAPTS Stage 5 (CALIBRATE) — computes properties from behavioral accumulation
    - USES Stage 6 (PERSIST) unchanged — atomic Neo4j write
    """
```

**Why a new function, not a new mode:** The existing `unified_graph_update()` takes `section_text` and runs DISTILL to create semantic blocks. Conversation processing starts from behavioral labels, not raw text. Trying to force this into the existing function with a mode flag would create complex branching. A dedicated entry point is cleaner.

**What it reuses:** Stages 3 (RESOLVE) and 6 (PERSIST) are called directly from the existing pipeline. Stages 2, 4, and 5 need conversation-specific adapters.

**Neo4j label:** `conversation_graph_update()` persists with label `user_lattice` to maintain compatibility with all existing lattice queries, the target delta module, and the shadow graph achievement logic. No new label is introduced.

**Property model (resolving design v2 vs. existing pipeline):** The existing pipeline stores 5 properties (sensitivity, bandwidth, automaticity, precision, latency) in Neo4j and throughout all schema types. The design v2 proposed reducing to 3 (Precision, Richness, Sensitivity). **For implementation, we maintain all 5 properties** in Neo4j storage for backward compatibility, but compute them differently:
- `precision` — computed from ratio of correct uses to total uses (behavioral evidence)
- `sensitivity` — computed from organic activation frequency in relevant contexts
- `bandwidth` — computed from edge count weighted by confidence (this is design v2's "Richness" under the existing field name)
- `automaticity` — set to a conservative default (0.1) since it's not reliably measurable from text; updated minimally
- `latency` — set to a conservative default (0.25) since it's not reliably measurable from text; updated minimally

This preserves schema compatibility while implementing the behavioral computation philosophy. Automaticity and latency are NOT dropped — they're held near-constant until we have better measurement mechanisms.

### Task 1.6: Define Stage 2 behavioral-to-candidate mapping

**File:** `apps/ai/app/modules/graph_update_pipeline.py` (MODIFY — add helper function)

Define the explicit conversion from behavioral labels to pipeline intermediates:

```python
def behavioral_to_candidates(extraction: BehavioralExtraction) -> Tuple[List[CandidateNode], List[CandidateEdge]]:
    """Convert behavioral extraction output to pipeline Stage 2 format.

    Mapping rules:
    - ConceptUse (correct) → CandidateNode(node_type="insight", confidence=use.confidence)
    - ConceptUse (incorrect) → CandidateNode(node_type="insight", confidence=use.confidence * 0.5)
      Also flags the concept for misconception tracking.
    - ConnectionEvidence → CandidateEdge with edge_type mapping:
        "causal" → "enables"
        "analogical" → "supports"
        "hierarchical" → "subsumes"
        "contrastive" → "contradicts"
      Default: "elaborates" (safest general-purpose type)
    - ConnectionEvidence.confidence flows through as CandidateEdge.confidence
    - Corrections generate BOTH an updated CandidateNode AND a weakened edge
      (the old belief's connections lose confidence)
    """
```

This function is called at the top of `conversation_graph_update()`, replacing Stages 1+2.

### Task 1.5: Create persona test accounts

**File:** `apps/web/config/db-test-data.sql` (MODIFY) or new migration

Add 5 test user accounts for synthetic personas:

```sql
INSERT INTO users (id, first_name, last_name, email, status, cognito_sub) VALUES
(100, 'Persona', 'VerbalProcessor', 'persona_verbal@test.local', 'active', 'persona-100'),
(101, 'Persona', 'QuietAnnotator', 'persona_quiet@test.local', 'active', 'persona-101'),
(102, 'Persona', 'Questioner', 'persona_questioner@test.local', 'active', 'persona-102'),
(103, 'Persona', 'Connector', 'persona_connector@test.local', 'active', 'persona-103'),
(104, 'Persona', 'Struggler', 'persona_struggler@test.local', 'active', 'persona-104')
ON DUPLICATE KEY UPDATE email = email;

-- Prevent auto-increment collisions with persona ID range
ALTER TABLE users AUTO_INCREMENT = 200;
```

**Auth bypass for persona accounts:**

**File:** `apps/web/config/environment-constants.php` (MODIFY)

The existing bypass only supports `TEST_USER_ID = 1`. Change to support a range:

```php
// Current: define('TEST_USER_ID', 1);
// New: Support persona test accounts (IDs 100-104)
define('TEST_USER_IDS', [1, 100, 101, 102, 103, 104]);
// Update auth middleware to check: in_array($user_id, TEST_USER_IDS)
```

Also add per-persona JWT tokens following the existing pattern:
```php
// Token format: 'test-jwt-token-for-persona-{id}'
// e.g., 'test-jwt-token-for-persona-100'
```

The auth middleware (`cognito-token-verifier.inc.php`) needs to accept these tokens when `User-Agent: Puppeteer` is present, matching the existing puppeteer bypass pattern.

**Deliverable for Step 1:** All type definitions committed. No runtime code yet, but the contracts are locked. An engineer can look at these files and know exactly what every component produces and consumes.

---

## Step 2: Build the Harness + Extractor

**Goal:** Build all three components as a unit: Persona Behavior Engine, Behavioral Extractor, Evaluation Engine. Then run the first batch.

**Estimated scope:** ~5 new files, ~1500 lines of Python, modifications to 2-3 existing files

### Task 2.1: Build the Persona Behavior Engine

**File:** `apps/ai/scripts/persona_behavior_engine.py` (NEW)

The Behavior Engine takes a `PersonaMentalModel` + a book segment and produces realistic reader interactions.

**Implementation:**
- LLM call (Claude Sonnet) with a structured prompt:
  - Input: persona mental model, text segment, conversation history, archetype instructions
  - Output: action (chat/highlight/question/skip), content, intent, concepts_activated, misconceptions_expressed
- The `intent` field is the ground truth label — what the persona "meant" by their behavior
- Use DSPy `ChainOfThought` signature for structured output

**Key design decision:** The Behavior Engine does NOT call Pyri's API. It generates the interaction content that will be sent to Pyri separately. This separation allows us to:
- Generate all interactions first, review for quality, THEN send to Pyri
- Replay the same interactions against different Extractor versions

### Task 2.2: Build the first persona specification

**File:** `apps/ai/data/personas/verbal_processor_tfs.json` (NEW)

Hand-craft one persona for "Thinking, Fast and Slow" (Chapters 1-3):
- 8-12 concepts known at various levels
- 4-6 connections (some correct, some wrong)
- 2-3 misconceptions
- 3-4 blind spots
- Archetype: Verbal Processor (high verbosity, high question frequency)

**Why hand-craft:** The first persona must be human-reviewed for realism. Later personas can be generated, but the first one establishes the quality bar.

### Task 2.3: Build the Behavioral Extractor

**File:** `apps/ai/app/modules/behavioral_extractor.py` (NEW)

The Extractor takes a conversation turn + lattice state and produces a `BehavioralExtraction`.

**Implementation:**
- DSPy `ChainOfThought` module with typed signature
- Input fields: `conversation_turn: str`, `conversation_history: str`, `lattice_state: str` (serialized nodes/edges), `reading_context: str` (chapter, section, thesis)
- Output fields: Structured `BehavioralExtraction` (all sub-types from Task 1.2)
- Base prompt explains behavioral labeling philosophy (label what reader DOES, not abstract properties)

**Integration point:** After the Extractor runs, its output feeds into `conversation_graph_update()` (from Task 1.4), which updates the reader lattice in Neo4j.

### Task 2.4: Build the Evaluation Engine

**File:** `apps/ai/scripts/evaluation_engine.py` (NEW)

Compares persona ground truth against Extractor output.

**Implementation:**
- Takes: list of `(PersonaBehavior, BehavioralExtraction)` pairs
- Computes: per-interaction accuracy, per-persona metrics, batch metrics
- F1 calculation for concept detection and connection detection
- Recall for misconception detection
- Generates `DiagnosticReport` with failure pattern analysis

**Key metric computations:**
```python
def concept_detection_f1(ground_truth_concepts, extracted_concepts) -> float
def connection_detection_f1(ground_truth_connections, extracted_connections) -> float
def misconception_recall(ground_truth_misconceptions, extracted_incorrect) -> float
def absence_accuracy(ground_truth_blind_spots, extraction_absence) -> float
```

### Task 2.5: Build the orchestration script

**File:** `apps/ai/scripts/run_persona_eval.py` (NEW)

End-to-end script that:
1. Loads a persona specification from JSON
2. Loads book segments (from existing chapter text in database or file)
3. Runs Persona Behavior Engine to generate interactions
4. For each interaction:
   a. Sends chat message to Pyri via API (`POST /api/journey2/chat` or direct AI service call)
   b. Runs Behavioral Extractor on the interaction
   c. Logs ground truth + extraction to evaluation store
5. Runs Evaluation Engine on accumulated results
6. Outputs `DiagnosticReport` to `apps/ai/data/eval_results/`

**API vs. Direct call decision:** For Phase 1, call the AI service directly (Python-to-Python) rather than going through the PHP gateway. This avoids:
- PHP authentication complexity for persona accounts
- Network overhead of PHP → AI service → PHP
- Frontend dependencies

The persona script imports and calls `ChatAgent.chat()` and `BehavioralExtractor.extract()` directly. This is a development tool, not a production feature.

**Note:** This means the harness tests a DIFFERENT code path than production (Task 2.6 goes through the HTTP router). Task 2.8 exists specifically to verify the production path works.

### Task 2.6: Wire the Extractor into the chat flow (production path)

**File:** `apps/ai/app/routers/chat_router.py` (MODIFY)

After the ChatAgent produces a response, run the Behavioral Extractor as a **non-blocking background task** using FastAPI's built-in `BackgroundTasks`:

**New imports needed in `chat_router.py`:**
```python
import json
from fastapi import BackgroundTasks, Request
from app.core.lattice_database import LatticeDatabase
from app.modules.behavioral_extractor import BehavioralExtractor
from app.modules.graph_update_pipeline import GraphUpdatePipeline
```

**Note on `LatticeDatabase` access:** The existing `get_lattice_db` function lives in `app.routers.lattice_dependencies` and is a FastAPI DI dependency — it CANNOT be called directly as a function. Instead, we construct `LatticeDatabase` directly using the Neo4j driver from `request.app.state`. This is the same driver the existing lattice endpoints use.

**Modified endpoint:**
```python
@router.post("/chat")
async def chat(request: ChatRequest, req: Request, background_tasks: BackgroundTasks):
    # Existing: ChatAgent produces response
    response = await chat_agent.chat(request.query, context)

    # NEW: Get LatticeDatabase via Neo4j driver from app state
    neo4j_driver = req.app.state.neo4j_driver
    lattice_db = LatticeDatabase(neo4j_driver)

    # NEW: Fetch lattice state and build reading context for extraction
    current_lattice = await lattice_db.get_user_lattice(request.user_id)
    reading_context = (
        f"Book: {request.book_title} by {request.book_author}, "
        f"Chapter {request.chapter_number}: {request.chapter_title}"
    )
    # Note: chapter thesis is NOT available in ChatRequest. Omitted for now.
    # If needed, fetch from journey2_sessions.inspectional_read JSON.

    # NEW: Serialize conversation history for Extractor (List[Dict] -> str)
    history_str = ""
    if request.conversation_history:
        history_str = "\n".join(
            f"{turn['role']}: {turn['content']}"
            for turn in request.conversation_history
        )

    # NEW: Schedule extraction as background task (non-blocking)
    background_tasks.add_task(
        _run_extraction_and_update,
        conversation_turn=request.query,
        conversation_history=history_str,
        lattice_state=current_lattice,
        reading_context=reading_context,
        user_id=request.user_id,
        session_id=request.session_id,
        neo4j_driver=neo4j_driver,
    )

    # Response returns IMMEDIATELY — extraction runs after
    return response


async def _run_extraction_and_update(
    conversation_turn, conversation_history, lattice_state,
    reading_context, user_id, session_id, neo4j_driver
):
    """Background task: extract behavioral labels and update graph.

    Errors are logged but never propagate to the user-facing response.
    We pass neo4j_driver (not lattice_db) so the background task creates
    its own LatticeDatabase instance — avoids sharing async state.
    """
    try:
        lattice_db = LatticeDatabase(neo4j_driver)
        extractor = BehavioralExtractor()
        extraction = await extractor.extract(
            conversation_turn=conversation_turn,
            conversation_history=conversation_history,
            lattice_state=lattice_state,
            reading_context=reading_context
        )

        # Only update graph on sufficient confidence
        if extraction.confidence > 0.3:
            pipeline = GraphUpdatePipeline()
            await pipeline.conversation_graph_update(
                behavioral_extraction=extraction,
                user_id=user_id,
                session_id=session_id,
                existing_graph=lattice_state,
                lattice_db=lattice_db
            )

        # Log extraction for feedback loop
        await log_behavioral_extraction(extraction, user_id, session_id)

    except Exception as e:
        logger.error(f"Behavioral extraction failed for user {user_id}: {e}")
        # Silently fail — never affect the user-facing chat response
```

**Why `BackgroundTasks` and not `asyncio.create_task()`:** FastAPI's `BackgroundTasks` is the idiomatic pattern — it runs after the response is sent, has proper lifecycle management, and is documented/supported. The extraction LLM call (2-5s) runs entirely after the user sees their chat response.

**Why pass `neo4j_driver` instead of `lattice_db`:** The background task runs after the request lifecycle ends. Passing the driver and constructing a fresh `LatticeDatabase` inside the task avoids issues with shared async connection state.

### Task 2.7: Database table for behavioral extractions

**File:** `apps/web/migrations/YYYYMMDD_create_behavioral_extractions.php` (NEW)

```sql
CREATE TABLE behavioral_extractions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    session_id VARCHAR(64) NOT NULL,
    conversation_turn TEXT NOT NULL,
    extraction_json JSON NOT NULL,        -- Full BehavioralExtraction serialized
    confidence FLOAT NOT NULL,
    concepts_count INT NOT NULL,
    connections_count INT NOT NULL,
    is_organic BOOLEAN DEFAULT TRUE,
    extractor_version VARCHAR(32) NOT NULL, -- For tracking optimization iterations
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user_session (user_id, session_id),
    INDEX idx_version (extractor_version),
    INDEX idx_created (created_at)
);
```

**Database location:** Both tables go in **MySQL** (`pyri_mysql_2026_claude:3306`), same database as the existing `journey2_behavioral_signals` table. The AI service connects to MySQL via the same connection used by `BehavioralSignalService`. The Python-side write path uses direct MySQL connection (not through PHP). Add the MySQL connection config to the AI service's environment if not already present.

Also add a table for persona evaluation results:

```sql
CREATE TABLE persona_eval_results (
    id INT AUTO_INCREMENT PRIMARY KEY,
    persona_id VARCHAR(64) NOT NULL,
    archetype VARCHAR(32) NOT NULL,
    book_id INT NOT NULL,
    extractor_version VARCHAR(32) NOT NULL,
    concept_detection_f1 FLOAT,
    connection_detection_f1 FLOAT,
    misconception_recall FLOAT,
    absence_accuracy FLOAT,
    total_interactions INT,
    diagnostic_json JSON,                  -- Full DiagnosticReport
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_version (extractor_version),
    INDEX idx_persona (persona_id)
);
```

### Task 2.8: Integration test — verify production path

**Purpose:** The harness (Task 2.5) calls Python-to-Python. Production (Task 2.6) goes through the HTTP endpoint. This task verifies they produce the same results.

**Implementation:**
1. Run ONE persona interaction through the full HTTP endpoint: `POST http://localhost:8003/chat`
2. Verify that `_run_extraction_and_update` was triggered (check `behavioral_extractions` table)
3. Verify the extraction result matches what the direct Python call produces
4. If mismatch: fix the integration before proceeding to Step 3

**Acceptance criterion:** One interaction through the HTTP path produces a `behavioral_extractions` row with non-null `extraction_json`.

### Task 2.9: Verify DSPy compatibility

**Prerequisite check before Step 3:**
```bash
docker exec pyri_ai_2026_claude pip show dspy
```
Verify that `BootstrapFewShot` is available in the installed version. If not, pin the required version in `requirements.txt` and rebuild.

**Deliverable for Step 2:** All components built, first persona hand-crafted, first batch run completed, first `DiagnosticReport` generated. Integration test passing. We now know the baseline accuracy of the Extractor.

---

## Step 3: Iterate

**Goal:** Use the diagnostic framework to systematically improve extraction accuracy. This is the feedback loop in action.

### Task 3.1: Run first batch and establish baseline

Run the Verbal Processor persona through Chapters 1-3 of "Thinking, Fast and Slow":
- Generate ~30-50 interactions
- Run Behavioral Extractor on each
- Compute baseline metrics
- Save to `apps/ai/data/eval_results/baseline_v1_YYYY-MM-DD.json`

**Expected baseline:** Concept detection F1 ~0.4-0.6 (rough first pass). Connection detection likely lower (~0.3-0.4). Misconception recall likely poor (~0.2-0.3).

**Acceptance criterion:** `apps/ai/data/eval_results/baseline_v1_YYYY-MM-DD.json` exists with at least 30 interaction results and all four F1 metrics computed.

### Task 3.2: Diagnose failures

Using the DiagnosticReport from Task 3.1:
- Categorize failures: algorithm vs. representation vs. persona
- Identify the top 3 failure patterns
- For each: determine specific fix

**Acceptance criterion:** Written diagnostic report in `apps/ai/data/eval_results/diagnosis_v1_YYYY-MM-DD.md` identifying top 3 failure patterns with specific fix recommendations for each.

### Task 3.3: First algorithm improvement

Based on diagnosis, likely improvements:
- Improve Extractor prompt with specific examples from failure cases
- Add gleaning pass (re-read the conversation turn for missed signals)
- Improve entity resolution for concept name matching

Run the same persona again with improved Extractor. Compare metrics.

**Acceptance criterion:** Re-run metrics saved as `baseline_v2_YYYY-MM-DD.json`. At least one F1 metric shows improvement over v1 baseline. If no improvement, document why and what to try next.

### Task 3.4: Generate additional personas

After the Verbal Processor is working:
- Generate Quiet Annotator persona (hardest — sparse signal)
- Generate Questioner persona
- Run all 3 through same book segments
- Compare accuracy across archetypes

If accuracy varies >0.2 across archetypes → archetype-aware extraction needed.
If accuracy is uniform → generic extraction is sufficient for now.

**Acceptance criterion:** `batch_eval_3personas_YYYY-MM-DD.json` exists with per-archetype metrics and `accuracy_variance_across_archetypes` computed. Decision documented: "generic extraction sufficient" or "archetype-aware extraction needed."

### Task 3.5: First DSPy optimization cycle

After accumulating 50+ labeled examples from synthetic personas:
- Run DSPy BootstrapFewShot on the Behavioral Extractor
- Use concept_detection_f1 as the metric
- Compare optimized vs. base prompt
- If lift >5% → promote optimized version

**Acceptance criterion:** `dspy_optimization_v1_YYYY-MM-DD.json` exists with before/after metrics. Optimized module saved to `apps/ai/data/optimized_modules/`. Decision documented: "promoted" or "manual prompt engineering preferred."

### Task 3.6: Representation revision (if needed)

If diagnostic reports show representation failures >5%:
- Analyze what the representation couldn't express
- Revise `PersonaMentalModel` types (add/remove/modify fields)
- Re-generate personas with revised representation
- Re-run and compare

Log the revision in `apps/ai/data/eval_results/representation_versions.json`.

**Acceptance criterion:** Either (a) representation failures are <5% and no revision needed (document this), or (b) revised representation produces measurable accuracy improvement on the same persona dataset.

**Deliverable for Step 3:** Extraction accuracy meets Phase 1 targets (concept F1 > 0.7, connection F1 > 0.6). DSPy-optimized Extractor ready for real users. Diagnostic framework validated.

---

## Dependency Graph

```
Task 1.1 (Persona types) ──┬── Task 1.3 (Eval types) ── Task 2.4 (Eval Engine)
Task 1.2 (Extraction types) ┘
Task 1.2 ── Task 1.6 (Stage 2 adapter mapping)
                                                          │
Task 1.1 ── Task 2.1 (Behavior Engine) ──────────────────┐
Task 1.1 ── Task 2.2 (First Persona)  [PARALLEL w/ 2.1] ─┤
                                                           ├── Task 2.5 (Orchestrator)
Task 1.2 ── Task 2.3 (Extractor) ────────────────────────┘        │
                                                                    │
Task 1.4 (Pipeline interface) ─┬── Task 2.6 (Chat integration)     │
Task 1.6 (Stage 2 adapter) ───┘        │                           │
                                   Task 2.8 (Integration test)     │
                                                                    │
Task 1.5 (Test accounts) ── Task 2.7 (DB tables) ─────────────────┘
                                                                    │
                                   Task 2.9 (DSPy version check)   │
                                                                    │
                                                                    ▼
                                                     Task 3.1 (Baseline)
                                                          │
                                                     Task 3.2 (Diagnose)
                                                          │
                                                     Task 3.3 (Improve)
                                                          │
                                                     Task 3.4 (More personas)
                                                          │
                                                     Task 3.5 (DSPy optimize)
                                                          │
                                                     Task 3.6 (Representation revision)
```

**Parallelization opportunities:**
- Tasks 2.1 (Behavior Engine) and 2.2 (First Persona) can be built in parallel — both depend only on Task 1.1
- Tasks 2.6 (Chat integration) and 2.5 (Orchestrator) can be built in parallel — they share no dependencies
- Tasks 1.4 and 1.6 can be done together (same file)

---

## Success Criteria

| Metric | Target | Measured By |
|--------|--------|-------------|
| Concept detection F1 | >0.7 | Evaluation Engine vs. persona ground truth |
| Connection detection F1 | >0.6 | Evaluation Engine vs. persona ground truth |
| Misconception recall | >0.5 | Evaluation Engine vs. persona ground truth |
| DSPy optimization lift | >5% over base prompt | BootstrapFewShot comparison |
| Accuracy variance across archetypes | <0.2 | Batch eval across 3+ personas |
| Representation failures | <5% of all failures | Diagnostic Report |

---

## Risk Mitigations

| Risk | Mitigation |
|------|------------|
| Persona behavior is unrealistically clean | Manual review of first persona's interactions before running Extractor. Add noise injection if needed. |
| Extractor is too slow for production chat flow | Run extraction async (Task 2.6). If still slow, batch extractions periodically instead of per-turn. |
| Entity resolution fails across persona/extraction vocabularies | Shared `normalize_concept_name()` + embedding similarity fallback (already in Stage 3 RESOLVE). |
| DSPy BootstrapFewShot doesn't improve accuracy | Fall back to manual prompt engineering with curated examples from failure analysis. |
| Representation is fundamentally wrong | Outer loop (Task 3.6) catches this. Budget 2-3 representation revisions. |

---

## What This Plan Does NOT Cover

- **Loop 2 (Analysis/Mentoring)** — depends on Loop 1 producing accurate graphs
- **Production deployment** — this plan validates in development only
- **Real user feedback mechanisms** (Mechanisms A-F from design v2) — harness replaces these during development
- **Graph algorithms** (Fiedler, homology) — premature until graphs are accurate
- **MIPROv2 optimization** — needs 200+ examples; BootstrapFewShot is sufficient for Phase 1
