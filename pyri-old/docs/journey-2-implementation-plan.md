# Journey 2 Implementation Plan

**Version:** 3.0
**Date:** 2026-01-20
**Author:** Claude Code (Master Architect)
**Status:** Draft

---

## 1. Executive Summary

Journey 2 is a reading session experience where Pyri (an AI reading companion) helps users build mental models through Socratic dialogue. This plan defines **what to build, when, and how we know it's done**.

### Success Criteria

| Metric | Target | How Measured |
|--------|--------|--------------|
| Response latency (p95) | < 5 seconds | API instrumentation |
| Session completion rate | > 60% | Analytics |
| User returns to Pyri | > 40% within 7 days | Analytics |
| Internal dogfood approval | Haihao says "this is useful" | Qualitative |

### Key Dates

| Milestone | Target | Gate |
|-----------|--------|------|
| Baseline Complete | End of Week 1 | Can generate responses, can measure quality |
| Alpha (internal) | End of Week 3 | Full flow works end-to-end |
| Beta (FUT) | End of Week 5 | Stable enough for real reading sessions |
| DSPy Optimization | Post-Beta | 200+ labeled examples collected |

---

## 2. Non-Functional Requirements

### 2.1 Performance

| Metric | Requirement | Rationale |
|--------|-------------|-----------|
| Response generation latency | p50 < 3s, p95 < 5s | User waits after highlight |
| ChapterPreRead latency | < 30s (background) | Runs before user starts reading |
| Session summary latency | < 10s | User waits at end of session |
| Frontend load time | < 2s | Standard web performance |

### 2.2 Cost

| Resource | Budget | Notes |
|----------|--------|-------|
| LLM cost per session | < $0.50 | Claude 3.5 Sonnet pricing |
| LLM cost per response | < $0.05 | Target for optimization |
| Infrastructure | Existing Docker setup | No new infra for FUT |

### 2.3 Observability

| What | How | Why |
|------|-----|-----|
| All LLM inputs/outputs | DSPy tracing + MLflow | Optimization dataset |
| Response latency | API instrumentation | Performance monitoring |
| User actions | Frontend events | Behavioral signals |
| Errors | Structured logging | Debugging |
| Session state | Database + logs | Recovery, debugging |

### 2.4 Failure Handling

**Philosophy:** No silent failures. No fallbacks. Fail visibly and recoverably.

| Failure | Detection | Response |
|---------|-----------|----------|
| LLM timeout (>10s) | API timeout | Show error, allow retry |
| LLM error (rate limit, etc.) | API error response | Show error, allow retry |
| Graphiti unavailable | Health check | Disable Lattice features, show warning |
| Session state lost | Missing session ID | Prompt to restart session |
| Invalid response format | Zod validation | Log error, show generic error |

---

## 3. API Contract: PHP ↔ DSPy Microservice

### 3.1 Runtime Guarantees

| Parameter | Value | Rationale |
|-----------|-------|-----------|
| Request timeout | 30 seconds | Max LLM response time + buffer |
| Retry policy | 1 retry with exponential backoff | Handle transient failures |
| Rate limit | 10 requests/second per user | Prevent abuse |
| Max payload size | 100KB | Reasonable context size |

### 3.2 Error Taxonomy

```
┌─────────────────────────────────────────────────────────────────┐
│  ERROR CODES                                                    │
├─────────────────────────────────────────────────────────────────┤
│                                                                 │
│  4xx - Client Errors (don't retry)                              │
│  ────────────────────────────────                               │
│  400 - Invalid request (validation failed)                      │
│  401 - Unauthorized (invalid/missing auth)                      │
│  422 - Unprocessable (valid format, bad data)                   │
│                                                                 │
│  5xx - Server Errors (may retry)                                │
│  ────────────────────────────────                               │
│  500 - Internal error (unexpected)                              │
│  502 - LLM provider error (upstream failure)                    │
│  503 - Service overloaded (rate limited)                        │
│  504 - Timeout (LLM took too long)                              │
│                                                                 │
└─────────────────────────────────────────────────────────────────┘
```

### 3.3 Request/Response Schema

Defined in `contracts/journey2/services.ts`. Key endpoints:

| Endpoint | Input | Output | Timeout |
|----------|-------|--------|---------|
| `POST /dspy/response` | `ResponseInput` | `ResponseOutput` | 10s |
| `POST /dspy/chapter-preread` | `ChapterPreReadInput` | `ChapterPreReadOutput` | 30s |
| `POST /dspy/summary` | `SummaryInput` | `SummaryOutput` | 15s |
| `POST /dspy/target-delta` | `TargetDeltaInput` | `TargetDeltaOutput` | 20s |

---

## 4. Implementation Phases

### Phase 0: Baseline (Week 1)

**Goal:** Establish working behavior before DSPy structure. Answer: "What does a good Pyri response look like?"

#### 4.0.1 Deliverables

| Deliverable | Owner | Definition of Done |
|-------------|-------|-------------------|
| **Behavior spec** | Claude Code | 10+ example interactions documented (trigger → expected response) |
| **Baseline prompts** | Claude Code | Hand-crafted prompts that produce acceptable responses |
| **Eval harness** | Claude Code | Can run prompts against examples, get pass/fail |
| **Seed dataset** | Haihao | 20+ manually annotated examples (good/bad responses) |
| **Logging infrastructure** | Claude Code | All LLM I/O logged to MLflow |
| **Mock API** | Claude Code | Stub endpoints for Codex to build against |

#### 4.0.2 Behavior Spec Format

```markdown
## Example: User highlights a key concept

**Trigger:**
- Type: highlight
- Text: "The efficient market hypothesis suggests that stock prices reflect all available information"
- Chapter: Introduction to Finance
- User Lattice: Has nodes for "stocks", "investing"

**Expected Response:**
- Intervention type: probe
- Content: Connects to user's existing knowledge, asks clarifying question
- Length: 2-3 sentences
- Does NOT: Lecture, overwhelm, repeat the highlight verbatim

**Good Response Example:**
"You've highlighted a foundational concept in finance. Given your interest in investing, I'm curious - does this match your experience with how quickly stock prices react to news?"

**Bad Response Example:**
"The efficient market hypothesis (EMH) is a theory that states that share prices reflect all information. There are three forms: weak, semi-strong, and strong..."
```

#### 4.0.3 Eval Harness

```python
# eval/run_eval.py
def evaluate_response(example: Example, response: str) -> EvalResult:
    """
    Returns pass/fail + reasoning.

    Checks:
    1. Length appropriate (2-4 sentences)
    2. Doesn't lecture (no >5 sentence responses)
    3. Connects to user context (references Lattice or prior conversation)
    4. Matches expected intervention type
    """
    pass
```

#### 4.0.4 Exit Criteria

- [ ] 10+ behavior examples documented
- [ ] Baseline prompts achieve >70% pass rate on examples
- [ ] Eval harness runs automatically
- [ ] 20+ seed examples with manual annotations
- [ ] All LLM calls logged to MLflow
- [ ] Mock API endpoints available for Codex

---

### Phase 1: Core Implementation (Weeks 2-3)

**Goal:** Build working system with DSPy structure. Codex builds frontend in parallel.

#### 4.1.1 Phase 1A: Claude Code — Core Intelligence

| Deliverable | Definition of Done |
|-------------|-------------------|
| **DSPy microservice** | FastAPI running, health check passes |
| **ResponseModule** | Generates responses that pass eval harness |
| **ChapterPreReadModule** | Extracts concepts from test chapter |
| **TargetDeltaModule** | Generates personalized targets |
| **LatticeService** | CRUD operations on Graphiti work |
| **Real API endpoints** | Replace mock with real DSPy calls |

**Exit Criteria:**
- [ ] All modules pass unit tests
- [ ] Response latency p95 < 5s
- [ ] Eval harness pass rate >70% maintained
- [ ] Can run full BEFORE → DURING → AFTER flow manually

#### 4.1.2 Phase 1B: Codex — Frontend

| Deliverable | Definition of Done |
|-------------|-------------------|
| **SelectionPopup** | Three options appear on text selection per ADR-004 |
| **AskPyri tab** | Renders conversation, sends messages |
| **Notes tab** | CRUD for notes works |
| **SessionSummary modal** | Displays four-section summary |

**Exit Criteria:**
- [ ] All components render correctly
- [ ] Components work against mock API
- [ ] No console errors
- [ ] Basic responsive design (desktop)

---

### Phase 2: Integration (Weeks 3-4)

**Goal:** Connect frontend to real backend. Full flow works.

#### 4.2.1 Phase 2A: Claude Code — Orchestration

| Deliverable | Definition of Done |
|-------------|-------------------|
| **BEFORE flow** | Session init → PreRead → TargetDelta automatic |
| **DURING flow** | Highlight → Response → Lattice update works |
| **AFTER flow** | End session → Summary → Sketch update works |
| **Data collection** | Behavioral signals logged (engaged, dismissed) |

**Exit Criteria:**
- [ ] Can complete full reading session end-to-end
- [ ] All data logged to MLflow
- [ ] Response latency p95 < 5s in real flow

#### 4.2.2 Phase 2B: Codex — Persistence

| Deliverable | Definition of Done |
|-------------|-------------------|
| **TranscriptService** | Sessions persist across page refresh |
| **SketchService** | User preferences persist |
| **Integration** | Frontend uses real API, not mock |

**Exit Criteria:**
- [ ] Session survives page refresh
- [ ] User can resume abandoned session
- [ ] All CRUD operations work

---

### Phase 3: Polish & Validation (Weeks 5-6)

**Goal:** Stable enough for real use. Collect optimization data.

#### 4.3.1 Deliverables

| Deliverable | Owner | Definition of Done |
|-------------|-------|-------------------|
| **Bug fixes** | Both | No P0 bugs open |
| **Performance tuning** | Claude Code | Latency targets met |
| **E2E tests** | Codex | Happy path automated |
| **User validation** | Haihao | Complete 3 real reading sessions |
| **200+ examples** | Haihao | Labeled dataset for optimization |

#### 4.3.2 User Validation Plan

| Session | Book | Focus |
|---------|------|-------|
| 1 | Test book (familiar content) | Basic flow, obvious bugs |
| 2 | Real book (unfamiliar content) | Response quality, relevance |
| 3 | Real book (different genre) | Generalization |

**Validation Criteria:**
- [ ] Haihao completes session without getting stuck
- [ ] Responses feel helpful (not annoying)
- [ ] Would use this for real reading

#### 4.3.3 Exit Criteria (Beta Ready)

- [ ] No P0 bugs
- [ ] Latency targets met
- [ ] 3 validation sessions completed
- [ ] 200+ labeled examples collected
- [ ] Haihao approval: "This is useful"

---

### Phase 4: DSPy Optimization (Post-Beta)

**Goal:** Improve response quality using collected data.

**Prerequisites:**
- 200+ labeled examples
- Baseline metrics established
- Eval harness validated against human judgment

| Deliverable | Definition of Done |
|-------------|-------------------|
| **MIPROv2 optimization** | Run optimizer on ResponseModule |
| **A/B test** | Compare optimized vs baseline |
| **Metrics improvement** | >10% improvement on eval harness |

**Note:** This phase only happens if Beta is successful and data is collected.

---

## 5. Task Division

### 5.1 Domain Ownership

| Team | Owns | % |
|------|------|---|
| **Claude Code** | Baseline, DSPy, Lattice, Orchestration, Integration | ~70% |
| **Codex** | Frontend, Transcript, Sketch, E2E Tests | ~30% |
| **Devin** | Reserved (not assigned) | 0% |

### 5.2 Integration Contract

```
┌─────────────────────────────────────────────────────────────────┐
│                                                                 │
│   Codex (Frontend + Persistence)                                │
│   ──────────────────────────────                                │
│   • Renders UI                                                  │
│   • Sends user actions                                          │
│   • Stores transcripts/sketches                                 │
│                                                                 │
│                           │                                     │
│                           ▼                                     │
│                                                                 │
│   ┌─────────────────────────────────────────────────────────┐   │
│   │  API Contract (services.ts)                             │   │
│   │  • Timeout: 30s                                         │   │
│   │  • Retry: 1x with backoff                               │   │
│   │  • Errors: See taxonomy above                           │   │
│   └─────────────────────────────────────────────────────────┘   │
│                                                                 │
│                           │                                     │
│                           ▼                                     │
│                                                                 │
│   Claude Code (DSPy + Lattice + Orchestration)                  │
│   ────────────────────────────────────────────                  │
│   • Defines contract                                            │
│   • Handles integration bugs                                    │
│                                                                 │
└─────────────────────────────────────────────────────────────────┘
```

### 5.3 Verification

| Implementer | Verifier | Focus |
|-------------|----------|-------|
| Claude Code | Codex | "Can I integrate against this?" |
| Codex | Claude Code | "Does this match the contract?" |

---

## 6. Risk Register

| Risk | Likelihood | Impact | Mitigation | Owner |
|------|------------|--------|------------|-------|
| DSPy learning curve | High | Medium | Phase 0 establishes baseline without DSPy; DSPy is structure, not magic | Claude Code |
| Response quality poor | Medium | High | Behavior spec + eval harness catch issues early; iterate on prompts | Claude Code |
| Graphiti complexity | Medium | Medium | Can fall back to MySQL for Lattice in FUT if needed | Claude Code |
| Data collection insufficient | Medium | High | Manual annotation by Haihao; explicit feedback UI | Both |
| Latency too high | Medium | Medium | Caching, prompt optimization, model selection | Claude Code |
| Integration bugs | High | Medium | Mock API for parallel development; clear contract | Both |
| Scope creep | High | High | Feature flags; only ResponseModule required for Beta | Claude Code |

---

## 7. Feature Flags

Enable incremental rollout and graceful degradation.

| Flag | Default | What it controls |
|------|---------|------------------|
| `ENABLE_LATTICE` | true | Lattice updates (can disable if Graphiti issues) |
| `ENABLE_TARGET_DELTA` | true | Personalized targets (can disable for simpler flow) |
| `ENABLE_PROACTIVE` | false | Pyri-initiated interventions (disabled for Beta) |
| `ENABLE_SUMMARY` | true | End-of-session summary |
| `LOG_ALL_LLM` | true | MLflow logging (always on for FUT) |

**Minimum Viable Beta:** Only `ENABLE_LATTICE=false`, `ENABLE_TARGET_DELTA=false` still produces useful experience (basic highlight → response).

---

## 8. Linear Integration

### 8.1 Project Structure

```
Pyri Journey 2
├── Backlog
├── To Do
├── In Progress
├── In Review
├── Done
└── Blocked
```

### 8.2 Labels

| Label | Meaning |
|-------|---------|
| `phase-0` | Baseline work |
| `phase-1` | Core implementation |
| `phase-2` | Integration |
| `phase-3` | Polish |
| `claude-code` | Assigned to Claude Code |
| `codex` | Assigned to Codex |
| `p0-blocker` | Must fix before next phase |
| `p1-important` | Should fix before Beta |
| `p2-nice` | Can defer |

### 8.3 Tickets Per Phase

**Phase 0:**
- [ ] Write behavior spec (10+ examples)
- [ ] Create baseline prompts
- [ ] Build eval harness
- [ ] Set up MLflow logging
- [ ] Create mock API endpoints
- [ ] Haihao: Annotate 20 seed examples

**Phase 1A (Claude Code):**
- [ ] DSPy microservice setup
- [ ] ResponseModule implementation
- [ ] ChapterPreReadModule implementation
- [ ] TargetDeltaModule implementation
- [ ] LatticeService implementation
- [ ] Real API endpoints

**Phase 1B (Codex):**
- [ ] SelectionPopup component
- [ ] AskPyri tab
- [ ] Notes tab
- [ ] SessionSummary modal

**Phase 2A (Claude Code):**
- [ ] BEFORE flow orchestration
- [ ] DURING flow orchestration
- [ ] AFTER flow orchestration
- [ ] Data collection (behavioral signals)

**Phase 2B (Codex):**
- [ ] TranscriptService
- [ ] SketchService
- [ ] Frontend-backend integration

**Phase 3:**
- [ ] Bug fixes
- [ ] E2E tests
- [ ] User validation sessions
- [ ] Performance tuning

---

## 9. Communication Protocol

### 9.1 Coordination

```
Haihao
  │
  ├─── Phase 0: "Claude Code, establish baseline"
  │         └─── Claude Code delivers mock API + behavior spec
  │
  ├─── Phase 1: "Both teams start parallel work"
  │         ├─── Claude Code: DSPy + Lattice
  │         └─── Codex: Frontend (against mock API)
  │
  ├─── Phase 2: "Integration point"
  │         ├─── Claude Code: "Real API ready"
  │         └─── Codex: "Integrate frontend"
  │
  └─── Phase 3: "Validation"
            └─── Haihao: Complete 3 reading sessions
```

### 9.2 Conventions

**Branches:** `feature/{linear-id}-{short-name}`
**Commits:** `[PYR-123] feat: description`
**PRs:** Link to Linear ticket

---

## 10. Next Steps

1. **Create Linear project** — Set up board and tickets
2. **Start Phase 0** — Behavior spec and baseline prompts
3. **Haihao: Begin seed annotations** — While Claude Code builds baseline
4. **End of Week 1 checkpoint** — Review baseline, decide go/no-go for Phase 1

---

## Appendix A: DSPy Strategy

*Moved from main plan — DSPy is implementation detail, not the plan itself.*

### A.1 Why DSPy

DSPy provides structure for LLM calls that enables future optimization. Benefits:
- Signatures define contracts for "fuzzy behavior"
- Tracing captures all I/O for training data
- Same code can compile to prompts → fine-tuning → RL

### A.2 Optimization Hierarchy

| Tier | Optimizer | When to Use |
|------|-----------|-------------|
| 1 (Production) | MIPROv2 | 200+ examples, prompt optimization |
| 1 (Production) | BootstrapFewShot | 10-50 examples, few-shot selection |
| 2 (Specific) | BootstrapFinetune | Need smaller/faster model |
| 3 (Experimental) | GRPO | Skip for now — unstable |

### A.3 When to Optimize

**Not now.** Optimization happens in Phase 4, after:
- Baseline behavior is acceptable
- 200+ labeled examples collected
- Eval harness validated

---

## Appendix B: AI Agent Tooling

*Moved from main plan — operational guidance, not implementation plan.*

### B.1 Agent Capabilities

| Agent | Best For |
|-------|----------|
| Claude Code | Architecture, complex/ambiguous, LLM work |
| Codex | Well-defined tasks, UI, CRUD |
| Devin | Reserved (15% success on complex tasks) |

### B.2 Sources

- Claude Code: [Product Page](https://claude.com/product/claude-code)
- Codex: [OpenAI Codex](https://openai.com/codex/)
- Devin: [Docs](https://docs.devin.ai/), [Answer.AI Study](https://www.answer.ai/posts/2024-09-24-swe-bench-devin.html)
