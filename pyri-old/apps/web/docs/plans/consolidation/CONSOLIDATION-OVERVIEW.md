# Pyri Repository Consolidation Plan

## Executive Summary

Consolidating 4 repositories into 1 monorepo with 2 services to reduce complexity and accelerate development.

**Current State:** 4 repos, 6+ Docker containers, duplicate configs
**Target State:** 1 repo, 2 services (web + ai), single config

---

## Repositories

| Repo | Current Status | Target |
|------|----------------|--------|
| `pyri_2025/` | Main PHP app | → `pyri_2026/apps/web/` |
| `pyri_2025/services/dspy/` | AI service | → `pyri_2026/apps/ai/` |
| `pyri_2025_chat/` | Node.js chat | → DEPRECATE (extract 50 lines) |
| `persona/` | Knowledge graph (Lattice) | → `pyri_2026/apps/ai/` (NEW: migrate Lattice code) |
| `gutendex-docker/` | Book import | → DEPRECATE |

---

## Step Overview

| Step | Title | Duration | Dependency | Status |
|------|-------|----------|------------|--------|
| 1 | Create Monorepo Structure | 1 hour | None | ✅ DONE |
| 2 | Verify AI Service Runs | 30 min | Step 1 | ✅ DONE |
| 3 | Move Web App | 2 hours | Step 2 | ✅ DONE |
| 4 | Update Docker Networking | 1 hour | Step 3 | ✅ DONE |
| 5 | Add Objective Inference | 2 hours | Step 4 | ✅ DONE |
| 6 | Verify Scene 1 Passes | 1 hour | Step 5 | 🔄 IN PROGRESS |
| 7 | Archive Old Repos | 30 min | Step 6 | ⏳ PENDING |
| **8** | **Migrate Lattice Schema** | 30 min | Step 5 | ⏳ PENDING |
| **9** | **Migrate Lattice Database** | 1 hour | Step 8 | ⏳ PENDING |
| **10** | **Migrate Lattice Service** | 1 hour | Step 9 | ⏳ PENDING |
| **11** | **Migrate Lattice API** | 1 hour | Step 10 | ⏳ PENDING |
| **12** | **Wire Web App to Lattice** | 1 hour | Step 11 | ⏳ PENDING |
| **13** | **Verify Full Scene 1** | 1 hour | Step 12 | ⏳ PENDING |

**Original Estimated Time:** 1 day (Steps 1-7)
**Extended Estimated Time:** +5 hours (Steps 8-13)

---

## Process

```
┌─────────────────────────────────────────────────────────┐
│  MASTER ARCHITECT (Claude Code)                         │
│  - Creates step specification                           │
│  - Defines success criteria                             │
│  - Verifies completed steps using BROWSER TESTS         │
└─────────────────────┬───────────────────────────────────┘
                      │
                      ▼
┌─────────────────────────────────────────────────────────┐
│  HUMAN                                                  │
│  - Reviews spec                                         │
│  - Prompts Codex                                        │
│  - Coordinates handoff                                  │
└─────────────────────┬───────────────────────────────────┘
                      │
                      ▼
┌─────────────────────────────────────────────────────────┐
│  EXECUTOR (Codex)                                       │
│  - Executes step                                        │
│  - Runs self-tests                                      │
│  - Reports completion                                   │
└─────────────────────┬───────────────────────────────────┘
                      │
                      ▼
┌─────────────────────────────────────────────────────────┐
│  MASTER ARCHITECT (Claude Code)                         │
│  - Verifies changes using BROWSER TESTS                 │
│  - Checks network requests to verify correct service    │
│  - Approves or requests fixes                           │
└─────────────────────────────────────────────────────────┘
```

### Critical Verification Principle

**ALWAYS USE BROWSER TESTS TO VERIFY, NOT JUST API/CURL TESTS.**

Browser tests catch issues that API tests miss:
- Wrong service being called (e.g., legacy vs new endpoint)
- Frontend rendering issues
- Authentication/session problems
- Network request routing

---

## Step Specifications

### Completed Steps (1-5)
- [Step 1: Create Monorepo Structure](STEP-01-create-monorepo-structure.md) ✅ DONE
- Step 2: Verify AI Service Runs ✅ DONE
- Step 3: Move Web App ✅ DONE
- Step 4: Update Docker Networking ✅ DONE
- Step 5: Add Objective Inference ✅ DONE

### Current Step (6)
- Step 6: Verify Scene 1 Passes 🔄 IN PROGRESS
  - Objective generation verified via browser test
  - Need to verify full Scene 1 flow with Lattice

### Pending Steps (7-13)
- Step 7: Archive Old Repos ⏳ PENDING (blocked by Step 13)
- [Step 8: Migrate Lattice Schema](STEP-08-migrate-lattice-schema.md) ⏳ PENDING
- [Step 9: Migrate Lattice Database](STEP-09-migrate-lattice-database.md) ⏳ PENDING
- [Step 10: Migrate Lattice Service](STEP-10-migrate-lattice-service.md) ⏳ PENDING
- [Step 11: Migrate Lattice API](STEP-11-migrate-lattice-api.md) ⏳ PENDING
- [Step 12: Wire Web App to Lattice](STEP-12-wire-web-to-lattice.md) ⏳ PENDING
- [Step 13: Verify Full Scene 1](STEP-13-verify-full-scene1.md) ⏳ PENDING

---

## Critical Files to Preserve

These files contain recent Journey 2 work and MUST NOT be lost:

### PHP Components (in pyri_2025/ → apps/web/)
- `components/journey2/SessionService.php` - Session management
- `components/journey2/LatticeClient.php` - Lattice integration
- `components/journey2/DSPyClient.php` - DSPy API client
- `components/journey2/SketchService.php` - User sketch
- `api/journey2/*.php` - Journey 2 endpoints

### Python Modules (in services/dspy/ → apps/ai/)
- `app/modules/analytical_read_module.py` - Adlerian analysis
- `app/modules/inspectional_read_module.py` - Inspectional read
- `app/modules/response_module.py` - Response generation
- `app/modules/target_delta_module.py` - Target delta
- `app/modules/summary_module.py` - Session summary
- `app/modules/chapter_preread_module.py` - Chapter pre-read
- `app/modules/objective_inference_module.py` - Objective generation ✅ MIGRATED

### Lattice Code (in persona/ → apps/ai/) **NEW**
- `persona/models/lattice_schema.py` - 5-property Lattice model (493 lines)
- `persona/core/lattice_database.py` - Neo4j operations (1000 lines)
- `persona/services/lattice_service.py` - Business logic (435 lines)
- `server/routers/lattice_api.py` - REST endpoints (452 lines)

### Frontend (in pyri_2025/ → apps/web/)
- `s3/assets/js/journey2/` - Journey 2 UI components
- `s3/assets/js/reading-interface-modules/` - Reading interface

---

## New Steps: Lattice Migration (Steps 8-13)

### Why These Steps Were Added

The original plan said `persona/` would be "repurposed later." However, last week's work created a complete Lattice implementation in `persona/` that:
- Implements the 5-property model from `journey-2-requirements.md`
- Includes Shadow Graph (PyriTarget) for gap detection
- Has delta calculation for Bayesian updates
- Is required for Scene 1 to work fully

This code must be migrated to achieve the 2-service architecture goal.

### File Mapping

| Source (persona/) | Target (pyri_2026/apps/ai/) |
|-------------------|----------------------------|
| `persona/models/lattice_schema.py` | `app/models/lattice_schema.py` |
| `persona/core/lattice_database.py` | `app/core/lattice_database.py` |
| `persona/services/lattice_service.py` | `app/services/lattice_service.py` |
| `server/routers/lattice_api.py` | `app/routers/lattice_router.py` |

---

## Rollback Plan

If any step fails critically:

1. The original repos remain untouched (we copy, then verify, then delete)
2. Docker containers for original services are still available
3. Git history preserved via `git mv` in later steps

---

## Success Metrics

After full consolidation:

- [x] `pyri_2026/` monorepo contains web app code
- [x] `pyri_2026/` monorepo contains AI service code
- [x] `docker compose up` starts both services
- [x] Objective inference endpoint works
- [ ] Lattice API endpoints work in AI service
- [ ] Scene 1 test passes with full Lattice integration
- [ ] Single `.env` file with all configuration
- [ ] Old repos archived (not deleted, just renamed with `-archived` suffix)

---

## Gap Document: Features NOT in Migration Scope

These features are documented in `journey-2-requirements.md` but will be implemented AFTER consolidation:

| Feature | Priority | Notes |
|---------|----------|-------|
| ChapterPreReadModule | HIGH | Async chapter extraction |
| TargetDeltaModule | HIGH | Personalized shadow graph |
| ResponseModule (7 intervention types) | HIGH | Full Socratic dialogue |
| Bayesian Update wiring | HIGH | Connect to Lattice |
| Session Transcript storage | MEDIUM | Raw interaction logging |
| SummaryModule | MEDIUM | End-of-session summary |
| Preview Questions | LOW | Proactive intervention |

See `docs/FEATURE-GAPS.md` for detailed gap analysis (to be created).

---

## Docker Environment Reference

### Claude Code Ports (pyri_2026)

| Service | Port |
|---------|------|
| Web | 8090 |
| MySQL | 3309 |
| AI/DSPy | 8003 |
| Redis | 6381 |
| Neo4j | 7475/7688 (shared) |

### Container Names

| Service | Container Name |
|---------|----------------|
| Web | `pyri_web_2026_claude` |
| MySQL | `pyri_mysql_2026_claude` |
| AI | `pyri_ai_2026_claude` |
| Redis | `pyri_redis_2026_claude` |
| Neo4j | `persona-neo4j` (shared) |

### Commands

```bash
# Start services
docker compose -f docker-compose.yml -f docker-compose.claude.yml up -d

# Check health
curl -s http://localhost:8003/health | jq .
curl -s http://localhost:8090/api/health | jq .

# Browser test
cd ~/.claude/skills/playwright-skill && node run.js /tmp/playwright-test-scene1.js
```
