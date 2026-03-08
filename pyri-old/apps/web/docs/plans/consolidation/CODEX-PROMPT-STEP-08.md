# Codex Prompt: Step 8 - Migrate Lattice Schema

Copy and paste this entire prompt into Codex.

---

## Task

Migrate the Lattice schema (Pydantic models) from `persona/` repository to the consolidated monorepo `pyri_2026/apps/ai/`.

**Linear Ticket:** PYR-125

---

## Context

We are consolidating multiple repositories into one monorepo with 2 services:
- `apps/web/` - PHP web application (port 8090)
- `apps/ai/` - Python AI service (port 8003)

The Lattice is the user's mental model graph — the core data structure for Journey 2. The schema defines Pydantic models for:
- **LatticeNode** - A concept in the user's mental model (5 properties: sensitivity, bandwidth, automaticity, precision, latency)
- **PyriTarget** - Pyri's prediction of what the user should learn (shadow graph)
- **TargetsRelationship** - Delta calculations between predictions and actuals

---

## Your Environment (Codex)

**IMPORTANT:** You are working with Codex-specific containers. Use these ports:

| Service | Container Name | Port |
|---------|----------------|------|
| Web | `pyri_web_2026_codex` | 8091 |
| AI/DSPy | `pyri_ai_2026_codex` | 8004 |
| MySQL | `pyri_mysql_2026_codex` | 3310 |

**DO NOT use Claude's containers** (8090, 8003, 3309).

---

## Files to Create

### 1. Create models directory

```bash
mkdir -p /Volumes/D_D/dev/Pyri_Claude/pyri_2026/apps/ai/app/models
```

### 2. Copy lattice_schema.py from persona/

```bash
cp /Volumes/D_D/dev/Pyri_Claude/persona/persona/models/lattice_schema.py \
   /Volumes/D_D/dev/Pyri_Claude/pyri_2026/apps/ai/app/models/lattice_schema.py
```

### 3. Create models/__init__.py

Create file at `/Volumes/D_D/dev/Pyri_Claude/pyri_2026/apps/ai/app/models/__init__.py`:

```python
"""
Lattice and Shadow Graph models for Journey 2.

This module exports Pydantic models for the user's mental model graph (Lattice)
and Pyri's prediction system (Shadow Graph).
"""

from .lattice_schema import (
    # Enums
    TargetStatus,

    # UUID Generation
    generate_lattice_node_uuid,
    generate_target_uuid,
    generate_shadow_target_uuid,

    # Core Lattice Models
    LatticeNode,
    LatticeNodeCreate,
    LatticeUpdate,

    # Shadow Graph Models
    PyriTarget,
    PyriTargetCreate,

    # Relationship Models
    TargetsRelationship,

    # API Request/Response Models
    LatticeResponse,
    LatticeQueryRequest,
    LatticeUpdateRequest,
    LatticeUpdateResponse,
    ShadowGraphRequest,
    ShadowGraphResponse,
    DeltaReportResponse,
    GapsResponse,
    AchieveTargetRequest,
    AchieveTargetResponse,

    # Evolution Tracking
    LatticeEvolutionStep,
    LatticeEvolutionHistory,

    # Health
    LatticeServiceHealth,
)

__all__ = [
    'TargetStatus',
    'generate_lattice_node_uuid',
    'generate_target_uuid',
    'generate_shadow_target_uuid',
    'LatticeNode',
    'LatticeNodeCreate',
    'LatticeUpdate',
    'PyriTarget',
    'PyriTargetCreate',
    'TargetsRelationship',
    'LatticeResponse',
    'LatticeQueryRequest',
    'LatticeUpdateRequest',
    'LatticeUpdateResponse',
    'ShadowGraphRequest',
    'ShadowGraphResponse',
    'DeltaReportResponse',
    'GapsResponse',
    'AchieveTargetRequest',
    'AchieveTargetResponse',
    'LatticeEvolutionStep',
    'LatticeEvolutionHistory',
    'LatticeServiceHealth',
]
```

---

## Acceptance Criteria

- [ ] `/Volumes/D_D/dev/Pyri_Claude/pyri_2026/apps/ai/app/models/` directory exists
- [ ] `/Volumes/D_D/dev/Pyri_Claude/pyri_2026/apps/ai/app/models/__init__.py` exists with exports
- [ ] `/Volumes/D_D/dev/Pyri_Claude/pyri_2026/apps/ai/app/models/lattice_schema.py` exists (~494 lines)
- [ ] `LatticeNode` model has 5 property fields (sensitivity, bandwidth, automaticity, precision, latency)
- [ ] `PyriTarget` model exists for shadow graph
- [ ] `TargetsRelationship` model exists for delta calculations
- [ ] Import test passes

---

## Self-Test Commands

After completing the task, run these commands and report the output:

```bash
echo "=== 1. Verify models directory exists ==="
ls -la /Volumes/D_D/dev/Pyri_Claude/pyri_2026/apps/ai/app/models/

echo "=== 2. Verify lattice_schema.py line count ==="
wc -l /Volumes/D_D/dev/Pyri_Claude/pyri_2026/apps/ai/app/models/lattice_schema.py

echo "=== 3. Verify key classes exist ==="
grep -E "^class (LatticeNode|PyriTarget|TargetsRelationship)" \
  /Volumes/D_D/dev/Pyri_Claude/pyri_2026/apps/ai/app/models/lattice_schema.py

echo "=== 4. Verify 5 properties in LatticeNode ==="
grep -E "^\s+(sensitivity|bandwidth|automaticity|precision|latency):" \
  /Volumes/D_D/dev/Pyri_Claude/pyri_2026/apps/ai/app/models/lattice_schema.py | head -5

echo "=== 5. Test import (use YOUR container: pyri_ai_2026_codex) ==="
docker exec pyri_ai_2026_codex python -c "
from app.models.lattice_schema import LatticeNode, PyriTarget, TargetsRelationship
from app.models.lattice_schema import generate_lattice_node_uuid
uuid = generate_lattice_node_uuid('user1', 'evolution')
print(f'Test UUID: {uuid}')
print('LatticeNode properties:', ['sensitivity', 'bandwidth', 'automaticity', 'precision', 'latency'])
print('All imports successful')
"
```

---

## Do NOT

- Do NOT modify the existing `schemas.py` file
- Do NOT modify `main.py` or any routers yet (that's Step 11)
- Do NOT create the database layer yet (that's Step 9)
- Do NOT create the service layer yet (that's Step 10)
- Do NOT delete the original file in `persona/`
- Do NOT use Claude's containers (ports 8090, 8003, 3309)

---

## Completion Report

When done, respond with:

1. **Files created:** List each file with its line count
2. **Self-test output:** Paste the output of all 5 self-test commands
3. **Errors:** Any errors encountered and how you resolved them
4. **Status:** "Step 8 complete, ready for architect verification"

The Master Architect (Claude Code) will verify your work using browser tests before approving.
