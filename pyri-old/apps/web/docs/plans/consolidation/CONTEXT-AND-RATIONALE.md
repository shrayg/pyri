# Repository Consolidation: Full Context and Rationale

**Created:** 2026-01-27
**Author:** Claude Code (Master Architect) + Human (CFO/Product Owner)

This document preserves the full context of the consolidation decision so any future agent or session can understand WHY we're doing this, not just WHAT.

---

## The Problem We're Solving

### Current Architecture (4 Repos)
```
/Volumes/D_D/dev/Pyri_Claude/
├── pyri_2025/           # PHP web app + dspy service
├── pyri_2025_chat/      # Node.js chat service
├── persona/             # Python knowledge graph
└── gutendex-docker/     # Book import service
```

### Why This Architecture Failed

The previous developer designed this as microservices, arguing:
- "Separate teams can work independently"
- "Use the best tool for each job"
- "Scale each piece independently"

**Reality:** With 1-2 developers, not 100, this created:

| Problem | Impact |
|---------|--------|
| Context switching | Every feature touches 3-4 repos |
| API key duplication | Same keys in 4 `.env` files |
| Deployment complexity | 6+ Docker containers |
| Debugging difficulty | Errors cross service boundaries |
| Code duplication | Same models in PHP, TypeScript, AND Python |
| Feature velocity | Simple features take 3x longer |

### The Triggering Incident

While testing Journey 2 Scene 1, we discovered:
1. Objectives weren't auto-generating
2. The `generate_objective` endpoint returned 500
3. Root cause: `pyri_2025_chat/.env` had placeholder API key, while `pyri_2025/services/dspy/.env` had the real key
4. This is a symptom of the fragmented architecture

---

## The Decision

### What We Decided
**Consolidate into 1 monorepo with 2 services (not 1, not 4)**

Codex suggested a hybrid approach (2-3 services) which we adopted:
- Full monolith = over-consolidation (AI workloads are different)
- 4 services = current pain
- 2 services = right balance

### Final Architecture
```
pyri/                          # ONE REPO
├── apps/
│   ├── web/                   # PHP - UI + REST API
│   └── ai/                    # Python - LLM orchestration + graph
├── docker-compose.yml         # Runs both services
└── .env                       # ONE env file
```

### The Rule That Prevents Creep
> "If it calls an LLM or touches the graph, it goes in `apps/ai/`.
> Everything else goes in `apps/web/`.
> No exceptions, no new services without CFO approval."

---

## What to Keep vs. Deprecate

| Repo/Location | Decision | Rationale |
|---------------|----------|-----------|
| `pyri_2025/` | KEEP (becomes `apps/web/`) | Main app, all frontend, PHP API |
| `pyri_2025/services/dspy/` | KEEP (becomes `apps/ai/`) | Journey 2 AI modules (recent work) |
| `pyri_2025/components/journey2/` | KEEP | SessionService, LatticeClient, etc. |
| `pyri_2025/api/journey2/` | KEEP | Journey 2 endpoints |
| `pyri_2025_chat/` | DEPRECATE | Only 50 lines of useful code (objective generation prompt) |
| `persona/` | REPURPOSE LATER | Keep Neo4j integration for Knowledge Graph |
| `gutendex-docker/` | DEPRECATE | No longer needed |

---

## Critical Files to Preserve

### Journey 2 PHP Components (MUST KEEP)
- `components/journey2/SessionService.php` - 47KB, core session management
- `components/journey2/LatticeClient.php` - Lattice integration
- `components/journey2/DSPyClient.php` - DSPy API client
- `components/journey2/SketchService.php` - User sketch/profile

### Journey 2 Python Modules (MUST KEEP)
- `services/dspy/app/modules/analytical_read_module.py` - 31KB
- `services/dspy/app/modules/inspectional_read_module.py` - 13KB
- `services/dspy/app/modules/response_module.py` - 12KB
- `services/dspy/app/modules/chapter_preread_module.py` - 17KB
- `services/dspy/app/modules/target_delta_module.py` - 13KB
- `services/dspy/app/modules/summary_module.py` - 15KB

### Journey 2 Frontend (MUST KEEP)
- `s3/assets/js/journey2/components/AskPyriTab.js` - Personalized welcome
- `s3/assets/js/reading-interface-modules/ObjectivesManager.js`
- `s3/assets/js/reading-interface-modules/NotesManager.js`

---

## The Execution Process

### Roles
- **Master Architect (Claude Code):** Creates specs, verifies, integration tests
- **Executor (Codex):** Executes steps, self-tests, reports
- **Human:** Reviews, coordinates, approves

### Process Flow
```
Architect creates spec → Human reviews → Codex executes →
Codex self-tests → Codex commits → Architect verifies → Next step
```

### Steps
1. Create monorepo structure (copy dspy to `pyri/apps/ai/`)
2. Verify AI service runs in new location
3. Move web app to `pyri/apps/web/`
4. Update Docker networking
5. Add objective inference endpoint
6. Verify Scene 1 passes
7. Archive old repos

---

## Key Technical Details

### API Keys (Consolidated)
All three LLM providers needed:
- `ANTHROPIC_API_KEY` - Claude models
- `OPENAI_API_KEY` - GPT models
- `GOOGLE_API_KEY` - Gemini models

### Docker Network
Services communicate via `pyri_network` Docker network.
Web app calls AI service at `http://pyri-ai:8001`

### Ports
- Web: 8080 (Apache/PHP)
- AI: 8001 (FastAPI/Python)
- MySQL: 3306
- Redis: 6379

---

## Links to Detailed Specs

- [Consolidation Overview](CONSOLIDATION-OVERVIEW.md)
- [Step 1: Create Monorepo Structure](STEP-01-create-monorepo-structure.md)
- Step 2-7: To be created as we progress

---

## If You're a Future Agent Reading This

1. **The goal:** One repo, two services, simpler development
2. **The constraint:** Don't lose Journey 2 work (the AI modules and PHP components)
3. **The rule:** AI stuff in `apps/ai/`, everything else in `apps/web/`
4. **The test:** Scene 1 must pass (objectives auto-generate)

If you need to continue this work, read the step specs in this folder and pick up where we left off.
