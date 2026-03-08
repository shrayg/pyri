# Linear Tickets for Repository Consolidation

Copy these into Linear. Suggested project: "Infrastructure" or "Tech Debt"

---

## Epic: Repository Consolidation

**Title:** Consolidate 4 repos into 1 monorepo with 2 services
**Description:**
Reduce complexity by consolidating pyri_2025, pyri_2025_chat, persona, and gutendex-docker into a single monorepo with 2 services (web + ai).

**Labels:** infrastructure, tech-debt, high-priority
**Estimate:** 2 days (extended from 1 day to include Lattice migration)

---

## Completed Tickets (Steps 1-5)

### Ticket 1: Create Monorepo Structure ✅ DONE

**Title:** [Consolidation] Step 1: Create monorepo directory structure

**Description:**
Create the new `pyri_2026/` monorepo and copy the dspy AI service into `apps/ai/`.

**Acceptance Criteria:**
- [x] `/Volumes/D_D/dev/Pyri_Claude/pyri_2026/` directory exists
- [x] `/Volumes/D_D/dev/Pyri_Claude/pyri_2026/apps/ai/` contains dspy service (copied, not moved)
- [x] `/Volumes/D_D/dev/Pyri_Claude/pyri_2026/.env` has all API keys (Anthropic, OpenAI, Google)
- [x] `/Volumes/D_D/dev/Pyri_Claude/pyri_2026/docker-compose.yml` defines AI service
- [x] `/Volumes/D_D/dev/Pyri_Claude/pyri_2026/README.md` documents structure
- [x] Original `pyri_2025/services/dspy/` still intact

**Status:** ✅ DONE
**Completed:** 2026-01-27

---

### Ticket 2: Verify AI Service Runs ✅ DONE

**Title:** [Consolidation] Step 2: Verify AI service runs in new location

**Description:**
Start the AI service from the new monorepo location and verify all endpoints work.

**Acceptance Criteria:**
- [x] `docker compose up ai` starts without errors
- [x] `curl http://localhost:8003/health` returns 200 (Note: port changed to 8003)
- [x] `/dspy/chapter-preread` endpoint responds

**Status:** ✅ DONE
**Completed:** 2026-01-27

---

### Ticket 3: Move Web App to Monorepo ✅ DONE

**Title:** [Consolidation] Step 3: Move web app to apps/web/

**Description:**
Move the entire pyri_2025 codebase into `pyri_2026/apps/web/` using git mv to preserve history.

**Acceptance Criteria:**
- [x] `pyri_2026/apps/web/` contains all pyri_2025 content
- [x] `.htaccess` and Apache config updated for new paths
- [x] Web app starts and homepage loads at http://localhost:8090

**Status:** ✅ DONE
**Completed:** 2026-01-27

---

### Ticket 4: Update Docker Networking ✅ DONE

**Title:** [Consolidation] Step 4: Configure Docker networking between services

**Description:**
Update docker-compose.yml to run both web and AI services, with proper networking so web can call AI.

**Acceptance Criteria:**
- [x] Single `docker-compose.yml` runs both services
- [x] Web service can reach AI service at `http://pyri_ai_2026_claude:8003`
- [x] Both services share the same `.env` file
- [x] Health checks pass for both services

**Port Configuration (pyri_2026 / Claude Code):**
| Service | Port |
|---------|------|
| Web | 8090 |
| MySQL | 3309 |
| AI/DSPy | 8003 |
| Redis | 6381 |

**Status:** ✅ DONE
**Completed:** 2026-01-27

---

### Ticket 5: Add Objective Inference Endpoint ✅ DONE

**Title:** [Consolidation] Step 5: Implement objective inference in AI service

**Description:**
Add `/dspy/objective-inference` endpoint that generates reading objectives using user sketch, lattice, and chapter content.

**Acceptance Criteria:**
- [x] New endpoint `POST /dspy/objective-inference` exists
- [x] Accepts: user_id, book_id, chapter_id, user_sketch, user_lattice, chapter_context
- [x] Returns: generated objective text
- [x] Uses Claude Haiku 4.5 (per journey2.config.ts)
- [x] Objective is personalized based on sketch interests
- [x] PHP `reading-interface---.php` updated to call new endpoint
- [x] Browser test verified (not just curl)

**Verification:** Browser test confirmed objective generation calls new AI service at port 8003, not legacy service.

**Status:** ✅ DONE
**Completed:** 2026-01-27

---

## In Progress Tickets (Step 6)

### Ticket 6: Verify Scene 1 Passes 🔄 IN PROGRESS

**Title:** [Consolidation] Step 6: End-to-end test - Scene 1 passes

**Description:**
Run the full Journey 2 Scene 1 test to verify objectives auto-generate and the system works end-to-end.

**Acceptance Criteria:**
- [x] Navigate to library, select book
- [x] Session initializes (status: active)
- [x] Objectives generate via Generate button (calls new AI service)
- [ ] Welcome message is personalized (shows user interests) — BLOCKED by Lattice
- [ ] Objectives are AUTO-GENERATED (not requiring manual click) — BLOCKED by session flow
- [ ] Objectives tab shows 2-4 personalized objectives
- [ ] No console errors related to objectives
- [ ] All Scene 1 deterministic tests pass

**Test Spec:** See `docs/tests/journey2-scenes/scene-01-session-start.md`

**Blocking Issues:**
- BUG-001: Objectives not auto-generated on session start (need session orchestration)
- BUG-003: Welcome message not personalized (needs Sketch + Lattice integration)

**Prior Test Results:** See `docs/tests/journey2-scenes/results/scene-01-master-report.md`

**Status:** 🔄 IN PROGRESS
**Assignee:** Claude Code (Master Architect)
**Reviewer:** Human

---

## Pending Tickets (Steps 7-13)

### Ticket 7: Archive Old Repos ⏳ BLOCKED

**Title:** [Consolidation] Step 7: Archive deprecated repositories

**Description:**
Rename old repos with `-archived` suffix. Do NOT delete - keep for reference.

**Acceptance Criteria:**
- [ ] `pyri_2025/` renamed to `pyri_2025-archived/`
- [ ] `pyri_2025_chat/` renamed to `pyri_2025_chat-archived/`
- [ ] `gutendex-docker/` renamed to `gutendex-docker-archived/`
- [ ] `persona/` kept as-is until Lattice migration complete
- [ ] All Docker containers for old services stopped
- [ ] New `pyri_2026/` is the only active repo

**Status:** ⏳ BLOCKED (waiting for Step 13 - full verification)
**Depends On:** Ticket 13

---

## NEW: Lattice Migration Tickets (Steps 8-13)

### Ticket 8: Migrate Lattice Schema ⏳ PENDING

**Title:** [Consolidation] Step 8: Migrate Lattice schema from persona/

**Description:**
Copy the Lattice schema (Pydantic models) from persona/ to apps/ai/. This includes the 5-property model, PyriTarget for shadow graphs, and delta calculations.

**Source:** `persona/persona/models/lattice_schema.py` (493 lines)
**Target:** `pyri_2026/apps/ai/app/models/lattice_schema.py`

**Acceptance Criteria:**
- [ ] Create `apps/ai/app/models/` directory
- [ ] Copy `lattice_schema.py` with import path updates
- [ ] `LatticeNode` model has 5 properties (sensitivity, bandwidth, automaticity, precision, latency)
- [ ] `PyriTarget` model exists for shadow graph
- [ ] `TargetsRelationship` model exists for delta calculations
- [ ] Unit test passes: `python -c "from app.models.lattice_schema import LatticeNode, PyriTarget"`

**Assignee:** Codex
**Reviewer:** Claude Code (Master Architect) — BROWSER TEST REQUIRED
**Estimate:** 30 minutes
**Priority:** High
**Labels:** consolidation, step-8, lattice

---

### Ticket 9: Migrate Lattice Database ⏳ PENDING

**Title:** [Consolidation] Step 9: Migrate Lattice database layer from persona/

**Description:**
Copy the Neo4j database operations from persona/ to apps/ai/. This includes async CRUD operations, batch updates, and delta calculations.

**Source:** `persona/persona/core/lattice_database.py` (1000 lines)
**Target:** `pyri_2026/apps/ai/app/core/lattice_database.py`

**Acceptance Criteria:**
- [ ] Create `apps/ai/app/core/` directory
- [ ] Copy `lattice_database.py` with import path updates
- [ ] Update Neo4j connection config to use environment variables:
  - `NEO4J_URI=bolt://persona-neo4j:7687`
  - `NEO4J_USER=neo4j`
  - `NEO4J_PASSWORD=${NEO4J_PASSWORD}`
- [ ] Async driver initialization works with FastAPI startup
- [ ] Health check includes Neo4j status: `curl http://localhost:8003/health | jq .neo4j`

**Depends On:** Ticket 8

**Assignee:** Codex
**Reviewer:** Claude Code (Master Architect) — BROWSER TEST REQUIRED
**Estimate:** 1 hour
**Priority:** High
**Labels:** consolidation, step-9, lattice, neo4j

---

### Ticket 10: Migrate Lattice Service ⏳ PENDING

**Title:** [Consolidation] Step 10: Migrate Lattice service layer from persona/

**Description:**
Copy the Lattice business logic from persona/ to apps/ai/. This includes session-scoped updates, shadow graph creation, and evolution tracking.

**Source:** `persona/persona/services/lattice_service.py` (435 lines)
**Target:** `pyri_2026/apps/ai/app/services/lattice_service.py`

**Acceptance Criteria:**
- [ ] Create `apps/ai/app/services/` directory
- [ ] Copy `lattice_service.py` with import path updates
- [ ] Service uses new database layer from Step 9
- [ ] Remove or redirect old stub `modules/lattice_service.py`
- [ ] Unit tests pass: `pytest tests/test_lattice_service.py -v`

**Depends On:** Ticket 9

**Assignee:** Codex
**Reviewer:** Claude Code (Master Architect) — BROWSER TEST REQUIRED
**Estimate:** 1 hour
**Priority:** High
**Labels:** consolidation, step-10, lattice

---

### Ticket 11: Migrate Lattice API ⏳ PENDING

**Title:** [Consolidation] Step 11: Migrate Lattice API router from persona/

**Description:**
Copy the Lattice REST endpoints from persona/ to apps/ai/. Register router in main.py.

**Source:** `persona/server/routers/lattice_api.py` (452 lines)
**Target:** `pyri_2026/apps/ai/app/routers/lattice_router.py`

**Acceptance Criteria:**
- [ ] Copy `lattice_api.py` as `lattice_router.py`
- [ ] Update imports to use new service/database layers
- [ ] Register router in `main.py`
- [ ] Endpoints work:
  - `GET /users/{user_id}/lattice` - Get all nodes
  - `GET /users/{user_id}/lattice/{canonical_name}` - Get specific node
  - `POST /users/{user_id}/lattice/update` - Update from section analysis
  - `GET /users/{user_id}/shadow-graph` - Get predictions
  - `POST /users/{user_id}/shadow-graph` - Create shadow targets
  - `GET /users/{user_id}/delta-report` - Gap analysis
- [ ] API test: `curl http://localhost:8003/users/1/lattice | jq .`

**Depends On:** Ticket 10

**Assignee:** Codex
**Reviewer:** Claude Code (Master Architect) — BROWSER TEST REQUIRED
**Estimate:** 1 hour
**Priority:** High
**Labels:** consolidation, step-11, lattice, api

---

### Ticket 12: Wire Web App to Lattice ⏳ PENDING

**Title:** [Consolidation] Step 12: Update web app to call new Lattice API

**Description:**
Update PHP LatticeClient to call the new AI service Lattice endpoints instead of the old persona service.

**Files to Update:**
- `apps/web/components/journey2/LatticeClient.php`
- `apps/web/api/journey2/session.php`

**Acceptance Criteria:**
- [ ] LatticeClient points to `http://pyri_ai_2026_claude:8003` (not persona service)
- [ ] Session start loads user Lattice from new endpoint
- [ ] Session start loads user Sketch
- [ ] No calls to old persona service (verify via network inspection)
- [ ] Browser test: Navigate to reading interface, verify Lattice loads

**Depends On:** Ticket 11

**Assignee:** Codex
**Reviewer:** Claude Code (Master Architect) — BROWSER TEST REQUIRED
**Estimate:** 1 hour
**Priority:** High
**Labels:** consolidation, step-12, lattice, php

---

### Ticket 13: Verify Full Scene 1 ⏳ PENDING

**Title:** [Consolidation] Step 13: Full Scene 1 verification with Lattice

**Description:**
Re-run the complete Scene 1 test with Lattice integration to verify the consolidation is complete.

**Acceptance Criteria:**
- [ ] Navigate to library, select book (ID: 25)
- [ ] Session initializes (status: active)
- [ ] User Lattice loads (verify in network tab: `/users/1/lattice`)
- [ ] User Sketch loads
- [ ] Objectives auto-generate on session start
- [ ] Objectives are personalized (reference user background)
- [ ] Welcome message is personalized
- [ ] No console errors
- [ ] All calls go to new AI service (8003), not legacy services

**Test Method:** Browser test with Playwright skill, network request capture

**Depends On:** Ticket 12

**Assignee:** Claude Code (Master Architect)
**Reviewer:** Human
**Estimate:** 1 hour
**Priority:** Critical
**Labels:** consolidation, step-13, testing, journey-2

---

## Summary View

| # | Title | Assignee | Est | Depends On | Status |
|---|-------|----------|-----|------------|--------|
| 1 | Create monorepo structure | Codex | 1h | - | ✅ DONE |
| 2 | Verify AI service runs | Codex | 30m | 1 | ✅ DONE |
| 3 | Move web app | Codex | 2h | 2 | ✅ DONE |
| 4 | Update Docker networking | Codex | 1h | 3 | ✅ DONE |
| 5 | Add objective inference | Codex | 2h | 4 | ✅ DONE |
| 6 | Verify Scene 1 passes | Claude | 1h | 5 | 🔄 IN PROGRESS |
| 7 | Archive old repos | Codex | 30m | 13 | ⏳ BLOCKED |
| **8** | **Migrate Lattice schema** | Codex | 30m | 5 | ⏳ PENDING |
| **9** | **Migrate Lattice database** | Codex | 1h | 8 | ⏳ PENDING |
| **10** | **Migrate Lattice service** | Codex | 1h | 9 | ⏳ PENDING |
| **11** | **Migrate Lattice API** | Codex | 1h | 10 | ⏳ PENDING |
| **12** | **Wire web app to Lattice** | Codex | 1h | 11 | ⏳ PENDING |
| **13** | **Verify full Scene 1** | Claude | 1h | 12 | ⏳ PENDING |

**Original Total:** ~8.5 hours (Steps 1-7)
**Extended Total:** ~14 hours (Steps 1-13, ~2 days with buffer)

---

## Port Reference (pyri_2026 / Claude Code)

| Service | Container Name | Port |
|---------|----------------|------|
| Web | `pyri_web_2026_claude` | 8090 |
| MySQL | `pyri_mysql_2026_claude` | 3309 |
| AI/DSPy | `pyri_ai_2026_claude` | 8003 |
| Redis | `pyri_redis_2026_claude` | 6381 |
| Neo4j | `persona-neo4j` | 7475/7688 |

---

## Test Artifacts

- **Phase 1 Smoke Tests:** `docs/tests/journey2-scenes/phase1-smoke-tests.md`
- **Scene 1 Test Spec:** `docs/tests/journey2-scenes/scene-01-session-start.md`
- **Scene 1 Results:** `docs/tests/journey2-scenes/results/scene-01-master-report.md`
- **Scene 1 Claude Code Results:** `docs/tests/journey2-scenes/results/scene-01-claude-code/`
- **Scene 1 Codex Results:** `docs/tests/journey2-scenes/results/scene-01-codex/`
