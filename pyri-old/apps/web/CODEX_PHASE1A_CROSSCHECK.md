# Codex Cross-Check: Journey 2 Phase 1A DSPy Backend

## Important: Dual Docker Environment

This machine has **two separate Docker environments** to allow Claude Code and Codex to run in parallel without conflicts:

| Environment | Main App Container | MySQL Container | ChromeDriver Port |
|-------------|-------------------|-----------------|-------------------|
| Claude Code | `pyri_app_claude` | `pyri_mysql_claude` | 9516 |
| Codex | (your environment) | (your environment) | 9515 |

**Before running any Docker commands**, ensure you're using YOUR environment's docker-compose file, not Claude's (`docker-compose.yml` is configured for Claude).

## Branch Information

- **Branch**: `feature/journey-2-phase-1a`
- **Parent**: Initial commit
- **Commits**: 3 commits (PYR-21/22, PYR-23, PYR-24)

## What Was Implemented

### PYR-18: DSPy Microservice Setup
- FastAPI application in `services/dspy/app/main.py`
- Health endpoint at `/health`
- Stats endpoint at `/stats`
- MLflow logging middleware
- Redis caching infrastructure

### PYR-19: ResponseModule
- File: `services/dspy/app/modules/response_module.py`
- Endpoint: `POST /dspy/response`
- Generates Socratic Pyri dialogue responses
- Mock implementation for Phase 1A

### PYR-20: ChapterPreReadModule
- File: `services/dspy/app/modules/chapter_preread_module.py`
- Endpoint: `POST /dspy/chapter-preread`
- Extracts concepts, arguments, examples from chapter text
- Mock implementation for Phase 1A

### PYR-21: TargetDeltaModule
- File: `services/dspy/app/modules/target_delta_module.py`
- Endpoint: `POST /dspy/target-delta`
- Constructs personalized learning targets
- Mock implementation for Phase 1A

### PYR-22: SummaryModule
- File: `services/dspy/app/modules/summary_module.py`
- Endpoint: `POST /dspy/summary`
- Generates four-section session summaries (Mirror, Target Delta, Lattice Growth, Sketch Updates)
- Mock implementation for Phase 1A

### PYR-23: LatticeService
- File: `services/dspy/app/modules/lattice_service.py`
- Endpoint: `POST /dspy/lattice-update`
- InMemoryLatticeStore (mock for Graphiti)
- Computes property deltas based on interaction type
- Creates/updates Lattice nodes

### PYR-24: LLM Client Infrastructure
- File: `services/dspy/app/llm_client.py`
- BaseLLMClient abstract class
- MockLLMClient for testing
- AnthropicClient, OpenAIClient, GoogleClient stubs (Phase 2)
- Factory function `get_llm_client()`

## Cross-Check Tasks

### 1. Verify Test Suite (105 tests should pass)

```bash
cd /Volumes/D_D/dev/Pyri2025/pyri_2025/services/dspy
python -m pytest tests/ -v
```

Expected: **105 tests passing**

### 2. Verify Schema Alignment

Check that Pydantic schemas in `app/schemas.py` align with TypeScript contracts:
- File: `pyri_2025/contracts/journey2/services.ts`

Key types to verify:
- `TriggerType`: "highlight" | "question" | "comment" | "pyri_initiated"
- `InterventionType`: 8 types (acknowledge, probe, crystallize_hunch, etc.)
- `LatticeNode`: id, name, sensitivity, bandwidth, precision, last_updated
- `ConversationTurn`: role is "user" | "pyri" (NOT "assistant")

### 3. Verify Endpoint Wiring

All endpoints should be wired in `app/main.py`:

| Endpoint | Module |
|----------|--------|
| `POST /dspy/response` | ResponseModule |
| `POST /dspy/chapter-preread` | ChapterPreReadModule |
| `POST /dspy/target-delta` | TargetDeltaModule |
| `POST /dspy/summary` | SummaryModule |
| `POST /dspy/lattice-update` | LatticeService |
| `GET /health` | inline |
| `GET /stats` | MLflowLogger |

### 4. Verify Module Exports

File: `app/modules/__init__.py`

Should export:
- ResponseModule
- ChapterPreReadModule
- TargetDeltaModule
- SummaryModule
- LatticeService

### 5. Verify LatticeService Behavior

Key behaviors to verify:
- New concepts create nodes with initial properties based on trigger type
- Existing concepts get property deltas applied
- Properties are clamped between 0 and 1
- Changes are tracked with previous/new values

### 6. Verify LLM Client Structure

File: `app/llm_client.py`

- BaseLLMClient has `complete()` abstract method
- MockLLMClient returns predefined responses
- Real clients raise NotImplementedError (Phase 2)
- `get_llm_client()` returns MockLLMClient when `use_mock=True`

## Docker Setup for Journey 2 Services

**Note**: These services are shared between Claude and Codex environments.

```bash
# Start Journey 2 services (DSPy, MLflow, Redis)
cd /Volumes/D_D/dev/Pyri2025/pyri_2025
docker-compose -f docker-compose.journey2.yml up -d

# Verify services
curl http://localhost:8001/health
curl http://localhost:5001/health
redis-cli ping
```

Container names:
- `pyri_dspy` (port 8001)
- `pyri_mlflow` (port 5001)
- `pyri_redis` (port 6379)

## File Structure

```
pyri_2025/services/dspy/
├── app/
│   ├── __init__.py          # Version info
│   ├── main.py              # FastAPI app + endpoints
│   ├── config.py            # Environment configuration
│   ├── schemas.py           # Pydantic models
│   ├── llm_client.py        # LLM provider clients
│   ├── logging_middleware.py # MLflow logging
│   └── modules/
│       ├── __init__.py      # Module exports
│       ├── response_module.py
│       ├── chapter_preread_module.py
│       ├── target_delta_module.py
│       ├── summary_module.py
│       └── lattice_service.py
├── tests/
│   ├── test_health.py       # Health endpoint tests
│   ├── test_response.py     # ResponseModule tests
│   ├── test_chapter_preread.py
│   ├── test_target_delta.py
│   ├── test_summary.py
│   └── test_lattice_service.py
├── Dockerfile
├── requirements.txt
└── pytest.ini
```

## Known Issues Fixed

1. `MainArgument` → `ChapterArgument` (correct class name)
2. `page_references` → `page_reference` (singular for ChapterArgument)
3. ConversationTurn role must be `"user"` or `"pyri"` (not `"assistant"`)
4. LatticeNode requires all fields: id, name, sensitivity, bandwidth, precision, last_updated
5. `model_dump()` needs `mode='json'` for datetime serialization in tests

## Next Phase: 1B Frontend

After cross-check approval, Phase 1B will implement:
- Reader UI enhancement with Pyri sidebar
- Real-time dialogue flow
- Lattice visualization placeholder
- Session controls

Create a new branch `feature/journey-2-phase-1b` from this branch for frontend work.
