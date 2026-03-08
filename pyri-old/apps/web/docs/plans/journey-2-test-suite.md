# Journey 2 Test Suite

**Version:** 2.2 (Execution-ready for Phase 2C)
**Date:** 2026-01-21
**Status:** Phase 2C Integration Tests

---

## Environment Configuration

### Mock vs Real Mode

The frontend (`Journey2SessionManager.js`) supports two modes controlled by `useMockEndpoints`:

| Mode | Config | Session ID Format | Backend |
|------|--------|-------------------|---------|
| **Mock** | `useMockEndpoints: true` (default) | `j2-mock-{timestamp}` | TypeScript mock handlers |
| **Real** | `useMockEndpoints: false` | `j2-{YYYYMMDD}-{16-char-hex}` | PHP API → DSPy service |

**Phase 2C Testing:** Run Track 1 tests in **Real mode** (set `useMockEndpoints: false` or test via curl directly).

### Authentication

| Method | Token | User ID | Use Case |
|--------|-------|---------|----------|
| Test bypass | `test-jwt-token-for-puppeteer` | 1 | Automated tests, curl |
| Real JWT | Cognito-issued | varies | Production, E2E manual |

All Track 1-4 tests use the test bypass token.

---

## System Under Test

### PHP API Endpoints (api/journey2/)

| Endpoint | Method | Action | Purpose |
|----------|--------|--------|---------|
| `/api/journey2/session` | POST | `?action=start` | Start new session |
| `/api/journey2/session` | POST | `?action=prepare` | Run ChapterPreRead + TargetDelta |
| `/api/journey2/session` | GET | `?action=status&session_id=xxx` | Get session status |
| `/api/journey2/session` | POST | `?action=activate` | Mark session active |
| `/api/journey2/session` | POST | `?action=end` | End session (AFTER flow) |
| `/api/journey2/response` | POST | - | Generate Pyri response |
| `/api/journey2/summary` | POST | - | Generate session summary (standalone) |
| `/api/journey2/transcript` | POST | - | Persist transcript |
| `/api/journey2/sketch` | GET/POST | - | Get/update user sketch |

**Request body uses `snake_case`:** `book_id`, `chapter_id`, `session_id`, `trigger_type`, `trigger_content`

### DSPy Microservice Endpoints (services/dspy/app/main.py)

| Endpoint | Method | Purpose |
|----------|--------|---------|
| `/health` | GET | Health check |
| `/dspy/response` | POST | Generate response |
| `/dspy/chapter-preread` | POST | Chapter pre-read |
| `/dspy/target-delta` | POST | Target delta |
| `/dspy/summary` | POST | Summary generation |
| `/dspy/lattice-update` | POST | Lattice update |
| `/dspy/vector/index` | POST | Index node for search |
| `/dspy/vector/search` | POST | Vector similarity search |
| `/dspy/vector/query-prior` | POST | Query relevant prior (Bayesian step 1) |
| `/dspy/bayesian-update` | POST | Full Bayesian update pipeline |

### Database Tables

| Table | Purpose |
|-------|---------|
| `journey2_sessions` | Session state, snapshots, lifecycle |
| `journey2_behavioral_signals` | User engagement signals |
| `session_transcripts` | Normalized transcript storage |
| `transcript_turns` | Individual conversation turns |
| `user_sketches` | User reading patterns and objectives |
| `users` | User accounts (FK reference) |
| `books` | Book metadata (FK reference) |

### Schema Source of Truth

- **PHP API:** `api/journey2/*.php` (source of truth for HTTP interface)
- **Python schemas:** `services/dspy/app/schemas.py` (source of truth for DSPy)
- **TypeScript contracts:** `contracts/journey2/schemas.ts`

**Field naming convention:** `snake_case` everywhere (PHP, Python, DB). TypeScript contracts use `camelCase` but are transformed at API boundary.

---

## Test Execution Matrix

| Test ID | Track | Type | Automated | Runtime |
|---------|-------|------|-----------|---------|
| INT-001 | Orchestration API | Integration | Yes | <5s |
| INT-002 | Orchestration API | Integration | Yes | <5s |
| INT-003 | Orchestration API | Integration | Yes | <5s |
| INT-004 | Orchestration API | Integration | Yes | <5s |
| INT-005 | Orchestration API | Integration | Yes | <5s |
| INT-006 | Orchestration API | Integration | Yes | <5s |
| DSPY-001 | DSPy Service | Unit | Yes | <2s |
| DSPY-002 | DSPy Service | Unit | Yes | <2s |
| DSPY-003 | DSPy Service | Unit | Yes | <2s |
| DSPY-004 | DSPy Service | Unit | Yes | <2s |
| DSPY-005 | DSPy Service | Unit | Yes | <2s |
| DB-001 | DB Persistence | Integration | Yes | <3s |
| DB-002 | DB Persistence | Integration | Yes | <3s |
| DB-003 | DB Persistence | Integration | Yes | <3s |
| ERR-001 | Error Handling | Integration | Yes | <5s |
| ERR-002 | Error Handling | Integration | Yes | <5s |
| ERR-003 | Error Handling | Integration | Yes | <5s |
| ERR-004 | Error Handling | Integration | Yes | <5s |
| E2E-001 | End-to-End | E2E | Manual | ~2min |
| E2E-002 | End-to-End | E2E | Manual | ~5min |

---

## Track 1: Orchestration API Tests

### INT-001: Session Creation and ID Propagation

**Objective:** Verify session can be created and session ID propagates correctly.

**Preconditions:**
- User authenticated (user_id: 1, token: `test-jwt-token-for-puppeteer`)
- Book exists (book_id: 1)
- Chapter exists (chapter_id: 1)

**Test Steps:**
```bash
# Create session (note: action=start, snake_case fields)
curl -X POST "http://localhost/api/journey2/session?action=start" \
  -H "Authorization: Bearer test-jwt-token-for-puppeteer" \
  -H "Content-Type: application/json" \
  -d '{"book_id": 1, "chapter_id": 1}'
```

**Expected Response:**
```json
{
  "success": true,
  "data": {
    "session_id": "j2-20260121-<16-char-hex>",
    "status": "initializing",
    "resumed": false
  }
}
```

**Pass Criteria:**
- HTTP 200
- `data.session_id` matches pattern `j2-\d{8}-[a-f0-9]{16}` (Real mode)
- OR `data.session_id` matches pattern `j2-mock-\d+` (Mock mode, frontend only)
- `data.status` is "initializing"

---

### INT-002: Session State Retrieval

**Objective:** Verify session state can be retrieved by ID.

**Preconditions:**
- Session created (from INT-001)

**Test Steps:**
```bash
# Note: action=status, session_id param (snake_case)
curl -X GET "http://localhost/api/journey2/session?action=status&session_id={session_id}" \
  -H "Authorization: Bearer test-jwt-token-for-puppeteer"
```

**Expected Response:**
```json
{
  "success": true,
  "data": {
    "session_id": "{session_id}",
    "status": "initializing|preparing|ready|active",
    "book_id": 1,
    "chapter_id": 1,
    "created_at": "2026-01-21T..."
  }
}
```

**Pass Criteria:**
- HTTP 200
- `data.session_id` matches request
- `data.status` is valid enum value
- All required fields present

---

### INT-003: Response Generation Endpoint Wiring

**Objective:** Verify response endpoint calls DSPy service and returns structured response.

**Preconditions:**
- Active session exists (status: ready, active, or initializing for Phase 2C testing)
- DSPy service running

**Test Steps:**
```bash
curl -X POST "http://localhost/api/journey2/response" \
  -H "Authorization: Bearer test-jwt-token-for-puppeteer" \
  -H "Content-Type: application/json" \
  -d '{
    "session_id": "{session_id}",
    "trigger_type": "highlight",
    "trigger_content": "The neocortex evolved most recently",
    "chapter_context": "Chapter 1 discusses brain evolution..."
  }'
```

**Expected Response:**
```json
{
  "success": true,
  "data": {
    "response": "...",
    "intervention_type": "acknowledge|probe|crystallize_hunch|...",
    "lattice_updates": [],
    "follow_up_question": null,
    "run_id": "...",
    "latency_ms": 123,
    "model": "..."
  }
}
```

**Pass Criteria:**
- HTTP 200
- `data.response` is non-empty string
- `data.intervention_type` is valid enum value
- `data.run_id` present (proves DSPy was called)
- `data.latency_ms` is positive integer

---

### INT-004: Session End Flow (Summary via action=end)

**Objective:** Verify session end flow generates summary.

**Preconditions:**
- Active session with at least one interaction

**Test Steps:**
```bash
curl -X POST "http://localhost/api/journey2/session?action=end" \
  -H "Authorization: Bearer test-jwt-token-for-puppeteer" \
  -H "Content-Type: application/json" \
  -d '{
    "session_id": "{session_id}",
    "transcript": [{"role": "user", "content": "test"}],
    "lattice_after": [],
    "duration_minutes": 10
  }'
```

**Expected Response:**
```json
{
  "success": true,
  "data": {
    "summary": {
      "mirror": {...},
      "target_delta": {...},
      "lattice_growth": {...},
      "sketch_updates": {...},
      "overall_assessment": "..."
    },
    "status": "completed"
  }
}
```

**Pass Criteria:**
- HTTP 200
- All four summary sections present
- `data.status` is "completed"

---

### INT-005: Standalone Summary Endpoint

**Objective:** Verify `/api/journey2/summary` endpoint works independently.

**Preconditions:**
- Active session exists

**Test Steps:**
```bash
curl -X POST "http://localhost/api/journey2/summary" \
  -H "Authorization: Bearer test-jwt-token-for-puppeteer" \
  -H "Content-Type: application/json" \
  -d '{
    "session_id": "{session_id}",
    "transcript": [
      {"role": "user", "content": "highlighted text"},
      {"role": "pyri", "content": "response"}
    ],
    "lattice_after": [],
    "duration_minutes": 5
  }'
```

**Expected Response:**
```json
{
  "success": true,
  "data": {
    "summary": {...},
    "status": "completed"
  }
}
```

**Pass Criteria:**
- HTTP 200
- `data.summary` contains four sections (mirror, target_delta, lattice_growth, sketch_updates)
- Session status updated to "completed"

---

### INT-006: Transcript Persistence

**Objective:** Verify transcript is persisted via session end flow.

**Test Steps:**
```bash
# 1. End session with transcript
curl -X POST "http://localhost/api/journey2/session?action=end" \
  -H "Authorization: Bearer test-jwt-token-for-puppeteer" \
  -H "Content-Type: application/json" \
  -d '{
    "session_id": "{session_id}",
    "transcript": [
      {"role": "user", "content": "highlighted text", "trigger_type": "highlight"},
      {"role": "pyri", "content": "response", "intervention_type": "acknowledge"}
    ],
    "lattice_after": [],
    "duration_minutes": 5
  }'

# 2. Verify storage (check which mechanism is active)
```

**Verification Options:**

Option A: Check `journey2_sessions.transcript` (JSON storage):
```sql
SELECT transcript FROM journey2_sessions WHERE id = '{session_id}';
```

Option B: Check normalized tables (if configured):
```sql
SELECT * FROM session_transcripts WHERE id = '{session_id}';
SELECT * FROM transcript_turns WHERE session_id = '{session_id}';
```

**Pass Criteria:**
- HTTP 200 on POST
- Transcript data persisted in at least one storage mechanism

---

## Track 2: DSPy Service Unit Tests

### DSPY-001: Health Check

**Objective:** Verify DSPy service is running and dependencies connected.

**Test Steps:**
```bash
curl -X GET "http://localhost:8001/health"
```

**Expected Response:**
```json
{
  "status": "healthy|degraded",
  "version": "0.1.0",
  "timestamp": "...",
  "mlflow_connected": true|false,
  "redis_connected": true|false
}
```

**Pass Criteria:**
- HTTP 200
- `status` is "healthy" or "degraded" (degraded acceptable if dependencies down)

---

### DSPY-002: Response Generation (via /dspy/response)

**Objective:** Verify response endpoint schema compliance.

**Test Steps:**
```bash
curl -X POST "http://localhost:8001/dspy/response" \
  -H "Content-Type: application/json" \
  -d '{
    "session_id": "test-session-1",
    "trigger_type": "highlight",
    "trigger_content": "The neocortex evolved most recently",
    "chapter_context": "Chapter about brain evolution",
    "user_lattice": [],
    "conversation_history": []
  }'
```

**Expected Response (matches `ResponseOutput` schema):**
```json
{
  "response_text": "...",
  "intervention_type": "acknowledge|probe|crystallize_hunch|...",
  "lattice_updates": [],
  "follow_up_question": null,
  "run_id": "...",
  "latency_ms": 50,
  "model": "..."
}
```

**Pass Criteria:**
- HTTP 200
- Response matches `ResponseOutput` schema from `schemas.py`
- `intervention_type` is one of: acknowledge, probe, crystallize_hunch, structural_explanation, analogy_extension, list_compression, preview_question, context_recall

---

### DSPY-003: Bayesian Update - No Change

**Objective:** Verify "no_change" outcome when evidence doesn't warrant update.

**Test Steps (matches `BayesianUpdateRequest` schema):**
```bash
curl -X POST "http://localhost:8001/dspy/bayesian-update" \
  -H "Content-Type: application/json" \
  -d '{
    "user_id": "test-user-1",
    "session_id": "test-session-1",
    "trigger": {
      "type": "highlight",
      "content": "The sky is blue.",
      "chapter_context": "Describing weather..."
    },
    "current_lattice": [
      {
        "id": "node-1",
        "name": "Weather patterns",
        "sensitivity": 0.8,
        "bandwidth": 0.7,
        "precision": 0.6,
        "last_updated": "2026-01-01T00:00:00Z"
      }
    ],
    "shadow_nodes": null
  }'
```

**Expected Response (matches `BayesianUpdateResponse` schema):**
```json
{
  "success": true,
  "bayesian_update": {
    "reasoning": "...",
    "outcome": "no_change",
    "node_updates": [],
    "new_nodes": [],
    "new_edges": []
  },
  "applied_changes": [],
  "shadow_updates": [],
  "event_id": "...",
  "updated_lattice": [...],
  "latency_ms": 100
}
```

**Pass Criteria:**
- `bayesian_update.outcome` is "no_change"
- `bayesian_update.node_updates`, `new_nodes`, `new_edges` are empty arrays

---

### DSPY-004: Bayesian Update - Property Update

**Objective:** Verify "property_update" when evidence strengthens existing node.

**Test Steps:**
```bash
curl -X POST "http://localhost:8001/dspy/bayesian-update" \
  -H "Content-Type: application/json" \
  -d '{
    "user_id": "test-user-1",
    "session_id": "test-session-1",
    "trigger": {
      "type": "question",
      "content": "How exactly does neuroplasticity work at the synaptic level?",
      "chapter_context": "The book explains that synapses strengthen with repeated activation..."
    },
    "current_lattice": [
      {
        "id": "node-1",
        "name": "Neuroplasticity",
        "sensitivity": 0.3,
        "bandwidth": 0.3,
        "precision": 0.3,
        "last_updated": "2026-01-01T00:00:00Z"
      }
    ],
    "shadow_nodes": null
  }'
```

**Pass Criteria:**
- `bayesian_update.outcome` is "property_update"
- `bayesian_update.node_updates` contains at least one entry with `node_id: "node-1"`
- At least one of `delta_sensitivity`, `delta_bandwidth`, `delta_precision` is non-zero

---

### DSPY-005: Bayesian Update - New Node

**Objective:** Verify "new_node" when evidence introduces novel concept.

**Test Steps:**
```bash
curl -X POST "http://localhost:8001/dspy/bayesian-update" \
  -H "Content-Type: application/json" \
  -d '{
    "user_id": "test-user-1",
    "session_id": "test-session-1",
    "trigger": {
      "type": "highlight",
      "content": "Hebbian learning: neurons that fire together wire together",
      "chapter_context": "Introduction to learning mechanisms..."
    },
    "current_lattice": [],
    "shadow_nodes": null
  }'
```

**Pass Criteria:**
- `bayesian_update.outcome` is "new_node"
- `bayesian_update.new_nodes` contains at least one entry with `name` related to "Hebbian learning"

---

## Track 3: Database Persistence Tests

### DB-001: Session Insert and Retrieve

**Objective:** Verify session is correctly persisted to `journey2_sessions`.

**Test Steps:**
```sql
-- After creating session via API
SELECT id, user_id, book_id, chapter_id, status, created_at
FROM journey2_sessions
WHERE id = '{session_id}';
```

**Pass Criteria:**
- Row exists
- `user_id`, `book_id`, `chapter_id` match request
- `status` is valid enum value (initializing, preparing, ready, active, ending, completed, failed)
- `created_at` is recent timestamp

---

### DB-002: Transcript Persistence (Conditional)

**Objective:** Verify transcript is stored correctly based on active storage mechanism.

**Background:** Phase 2C supports two storage mechanisms:
1. **JSON column:** `journey2_sessions.transcript` (simpler, used by default)
2. **Normalized tables:** `session_transcripts` + `transcript_turns` (for advanced queries)

**Test Steps:**

Check which mechanism is active:
```sql
-- Option A: JSON column storage
SELECT JSON_VALID(transcript) AS is_valid, JSON_LENGTH(transcript) AS turn_count
FROM journey2_sessions
WHERE id = '{session_id}';

-- Option B: Normalized storage
SELECT COUNT(*) AS turn_count
FROM transcript_turns
WHERE session_id = '{session_id}';
```

**Pass Criteria:**
- At least one storage mechanism contains the transcript data
- Data structure matches the input from INT-006

---

### DB-003: Session Lifecycle Updates

**Objective:** Verify status transitions are persisted.

**Test Steps:**
1. Create session → status: `initializing`
2. Prepare session → status: `preparing` → `ready`
3. Activate session → status: `active`
4. End session → status: `ending` → `completed`
5. Verify each state in DB

**Pass Criteria:**
- Each status change reflected in `journey2_sessions.status`
- `updated_at` changes with each update
- `ended_at` set when status is "completed"

---

## Track 4: Error Handling Tests

### Expected Error Codes

| Scenario | HTTP Code | Error Field |
|----------|-----------|-------------|
| Missing auth token | 401 | `{"error": "Unauthorized"}` |
| Invalid session ID | 404 | `{"error": "Session not found"}` |
| Invalid action param | 400 | `{"error": "Invalid action..."}` |
| Missing required field | 400 | `{"error": "Missing required field: ..."}` |
| Invalid trigger_type | 400 | `{"error": "Invalid trigger_type..."}` |
| DSPy timeout | 500/504 | `{"error": "...", "code": ...}` |
| Internal error | 500 | `{"error": "...", "code": 500}` |

---

### ERR-001: Missing Auth Token

**Objective:** Verify proper error when auth token missing.

**Test Steps:**
```bash
curl -X POST "http://localhost/api/journey2/session?action=start" \
  -H "Content-Type: application/json" \
  -d '{"book_id": 1, "chapter_id": 1}'
```

**Expected Response:**
- HTTP 401
- `{"error": "Unauthorized"}`

**Pass Criteria:**
- HTTP 401
- Response body contains `error` field

---

### ERR-002: Invalid Session ID

**Objective:** Verify proper error for non-existent session.

**Test Steps:**
```bash
curl -X GET "http://localhost/api/journey2/session?action=status&session_id=invalid-session" \
  -H "Authorization: Bearer test-jwt-token-for-puppeteer"
```

**Expected Response:**
- HTTP 404
- `{"error": "Session not found"}`

**Pass Criteria:**
- HTTP 404
- Response body contains `error` field with "Session not found"

---

### ERR-003: DSPy Service Timeout

**Objective:** Verify graceful handling when DSPy service times out.

**Preconditions:**
- DSPy service configured with artificial delay > timeout threshold

**Pass Criteria:**
- HTTP 504 or 500
- Response contains `error` field
- Session state not corrupted (can still query session status)

---

### ERR-004: Invalid Request Schema

**Objective:** Verify validation of request body.

**Test Steps:**
```bash
curl -X POST "http://localhost/api/journey2/response" \
  -H "Authorization: Bearer test-jwt-token-for-puppeteer" \
  -H "Content-Type: application/json" \
  -d '{"session_id": "valid", "trigger_type": "INVALID_TYPE"}'
```

**Expected Response:**
- HTTP 400
- `{"error": "Invalid trigger_type. Valid types: highlight, question, comment, pyri_initiated"}`

**Pass Criteria:**
- HTTP 400
- Response contains descriptive error message

---

## Track 5: End-to-End Tests (Manual/Exploratory)

> **Note:** These tests are exploratory and not blocking for Phase 2C release.

### E2E-001: Basic Reading Flow

**Objective:** Verify complete user journey through reading interface.

**Steps:**
1. Navigate to `http://localhost/reading-interface`
2. Select book and chapter
3. Highlight text
4. Verify Pyri responds
5. End session
6. Verify summary appears

**Success Criteria:**
- No JavaScript console errors
- Pyri response appears within 5 seconds
- Summary displays all four sections

---

### E2E-002: Multi-Turn Conversation

**Objective:** Verify conversation context is maintained.

**Steps:**
1. Navigate to `http://localhost/reading-interface`
2. Start reading session
3. Highlight text, note Pyri's response
4. Ask follow-up question referencing previous response
5. Verify Pyri's response shows context awareness

**Success Criteria:**
- Response references previous conversation
- No context loss between turns

---

## Future Coverage (Phase 3+)

The following tests are intentionally deferred:

| Area | Reason | Target Phase |
|------|--------|--------------|
| Graph Visualization | UI not implemented | Phase 3 |
| Multi-Session Timeline | Feature not started | Phase 3 |
| MLflow Optimization Metrics | Exploratory, not blocking | Phase 3 |
| Shadow Graph Construction | Depends on pre-read pipeline | Phase 3 |
| Sketch Auto-Update | Depends on multi-session data | Phase 3 |

---

## Test Data Fixtures

### Test User
```json
{
  "id": 1,
  "email": "puppeteer@test.local",
  "token": "test-jwt-token-for-puppeteer"
}
```

### Test Book
```json
{
  "id": 1,
  "title": "A Brief History of Intelligence",
  "author": "Max Bennett"
}
```

### Test Lattice Node (matches `LatticeNode` schema)
```json
{
  "id": "test-node-001",
  "name": "Neuroplasticity",
  "sensitivity": 0.5,
  "bandwidth": 0.5,
  "precision": 0.5,
  "last_updated": "2026-01-01T00:00:00Z"
}
```

---

## Running Tests

### Automated Tests (Codeception)
```bash
# All Journey 2 API tests
./vendor/bin/codecept run Api -g journey2

# DSPy service tests
cd services/dspy && pytest tests/ -v
```

### Manual E2E Tests
1. Start Docker environment: `./docker-up.sh`
2. Open browser to `http://localhost/reading-interface`
3. Follow E2E test steps above
4. Document results in Linear ticket comments
