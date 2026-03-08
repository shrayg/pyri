# Step 8: Migrate Lattice Schema from persona/

## Objective

Copy the Lattice schema (Pydantic models) from `persona/` to `apps/ai/`. This includes the 5-property model, PyriTarget for shadow graphs, and delta calculations.

---

## Context (For Codex)

We are migrating the Lattice code from the `persona/` repository into the consolidated monorepo `pyri_2026/apps/ai/`. The Lattice is the user's mental model graph — it's critical for Journey 2.

**The Consolidation Rule:**
> "If it calls an LLM or touches the graph, it goes in `apps/ai/`."

The Lattice schema defines Pydantic models used throughout the system. This is the foundation that Steps 9-11 build upon.

---

## Source & Target

| Source | Target |
|--------|--------|
| `persona/persona/models/lattice_schema.py` (494 lines) | `pyri_2026/apps/ai/app/models/lattice_schema.py` |

---

## Current State

```
/Volumes/D_D/dev/Pyri_Claude/
├── persona/                          # Source - contains working Lattice code
│   └── persona/
│       └── models/
│           └── lattice_schema.py     # 494 lines - COPY THIS
└── pyri_2026/                        # Target - consolidated monorepo
    └── apps/
        └── ai/
            └── app/
                ├── schemas.py        # Existing schemas (keep)
                └── models/           # CREATE THIS DIRECTORY
                    └── lattice_schema.py  # COPY HERE
```

---

## Target State (After This Step)

```
pyri_2026/apps/ai/app/
├── models/                           # NEW directory
│   ├── __init__.py                   # NEW - exports models
│   └── lattice_schema.py             # COPIED from persona/
├── schemas.py                        # UNCHANGED (existing DSPy schemas)
└── ... (other existing files)
```

---

## Files to Create

### 1. Create models directory

```bash
mkdir -p /Volumes/D_D/dev/Pyri_Claude/pyri_2026/apps/ai/app/models
```

### 2. Copy lattice_schema.py

```bash
cp /Volumes/D_D/dev/Pyri_Claude/persona/persona/models/lattice_schema.py \
   /Volumes/D_D/dev/Pyri_Claude/pyri_2026/apps/ai/app/models/lattice_schema.py
```

### 3. Create models/__init__.py

Create `/Volumes/D_D/dev/Pyri_Claude/pyri_2026/apps/ai/app/models/__init__.py`:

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
    # Enums
    'TargetStatus',

    # UUID Generation
    'generate_lattice_node_uuid',
    'generate_target_uuid',
    'generate_shadow_target_uuid',

    # Core Lattice Models
    'LatticeNode',
    'LatticeNodeCreate',
    'LatticeUpdate',

    # Shadow Graph Models
    'PyriTarget',
    'PyriTargetCreate',

    # Relationship Models
    'TargetsRelationship',

    # API Request/Response Models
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

    # Evolution Tracking
    'LatticeEvolutionStep',
    'LatticeEvolutionHistory',

    # Health
    'LatticeServiceHealth',
]
```

---

## Verification Commands

After completing the above, verify the schema is importable:

```bash
# From host machine
docker exec pyri_ai_2026_claude python -c "
from app.models.lattice_schema import LatticeNode, PyriTarget, TargetsRelationship
print('LatticeNode fields:', list(LatticeNode.model_fields.keys()))
print('PyriTarget fields:', list(PyriTarget.model_fields.keys()))
print('TargetsRelationship fields:', list(TargetsRelationship.model_fields.keys()))
print('OK - All models imported successfully')
"
```

Expected output:
```
LatticeNode fields: ['uuid', 'user_id', 'canonical_name', 'display_name', 'sensitivity', 'bandwidth', 'automaticity', 'precision', 'latency', 'confidence', 'source_session_id', 'source_section', 'update_reason', 'created_at', 'updated_at']
PyriTarget fields: ['uuid', 'user_id', 'session_id', 'chapter_id', 'canonical_name', 'display_name', 'target_sensitivity', 'target_bandwidth', 'target_automaticity', 'target_precision', 'target_latency', 'status', 'created_at', 'achieved_at', 'superseded_at']
TargetsRelationship fields: ['target_uuid', 'node_uuid', 'weighted_delta', 'sensitivity_delta', 'bandwidth_delta', 'automaticity_delta', 'precision_delta', 'latency_delta', 'relationship_status', 'created_at', 'updated_at']
OK - All models imported successfully
```

---

## Success Criteria

- [ ] `/Volumes/D_D/dev/Pyri_Claude/pyri_2026/apps/ai/app/models/` directory exists
- [ ] `/Volumes/D_D/dev/Pyri_Claude/pyri_2026/apps/ai/app/models/__init__.py` exists
- [ ] `/Volumes/D_D/dev/Pyri_Claude/pyri_2026/apps/ai/app/models/lattice_schema.py` exists (494 lines)
- [ ] `LatticeNode` model has 5 property fields (sensitivity, bandwidth, automaticity, precision, latency)
- [ ] `PyriTarget` model exists for shadow graph
- [ ] `TargetsRelationship` model exists for delta calculations
- [ ] Import test passes in Docker container

---

## Self-Test Commands (For Codex)

Run these commands and report the output:

```bash
echo "=== Verify models directory exists ==="
ls -la /Volumes/D_D/dev/Pyri_Claude/pyri_2026/apps/ai/app/models/

echo "=== Verify lattice_schema.py line count ==="
wc -l /Volumes/D_D/dev/Pyri_Claude/pyri_2026/apps/ai/app/models/lattice_schema.py

echo "=== Verify key classes exist ==="
grep -E "^class (LatticeNode|PyriTarget|TargetsRelationship)" \
  /Volumes/D_D/dev/Pyri_Claude/pyri_2026/apps/ai/app/models/lattice_schema.py

echo "=== Verify 5 properties in LatticeNode ==="
grep -E "^\s+(sensitivity|bandwidth|automaticity|precision|latency):" \
  /Volumes/D_D/dev/Pyri_Claude/pyri_2026/apps/ai/app/models/lattice_schema.py | head -5

echo "=== Test import in Docker container ==="
docker exec pyri_ai_2026_claude python -c "
from app.models.lattice_schema import LatticeNode, PyriTarget, TargetsRelationship
from app.models.lattice_schema import generate_lattice_node_uuid
uuid = generate_lattice_node_uuid('user1', 'evolution')
print(f'Test UUID: {uuid}')
print('All imports successful')
"
```

---

## Do NOT (In This Step)

- Do NOT modify the existing `schemas.py` file
- Do NOT modify `main.py` or any routers yet (that's Step 11)
- Do NOT create the database layer yet (that's Step 9)
- Do NOT create the service layer yet (that's Step 10)
- Do NOT delete the original file in `persona/`

---

## Port Reference (pyri_2026 / Claude Code)

| Service | Container Name | Port |
|---------|----------------|------|
| Web | `pyri_web_2026_claude` | 8090 |
| AI/DSPy | `pyri_ai_2026_claude` | 8003 |
| MySQL | `pyri_mysql_2026_claude` | 3309 |
| Neo4j | `persona-neo4j` | 7475/7688 |

---

## After Completion

Report back with:
1. Output of all self-test commands
2. Any errors encountered
3. Confirmation: "Step 8 complete, ready for architect verification"

The Master Architect (Claude Code) will then:
1. Verify the files exist
2. Run import tests
3. Approve or request fixes
