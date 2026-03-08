# Step 10: Migrate Lattice Service from persona/

## Objective

Copy the Lattice service layer (business logic) from `persona/` to `apps/ai/`. This provides the high-level interface for managing the user's mental model (Lattice) and Pyri's predictions (Shadow Graph).

---

## Context (For Codex)

We are migrating the Lattice code from the `persona/` repository into the consolidated monorepo `pyri_2026/apps/ai/`. The Lattice service orchestrates operations across the database layer and provides the interface that DSPy and PHP clients use.

**The Consolidation Rule:**
> "If it calls an LLM or touches the graph, it goes in `apps/ai/`."

This step builds on:
- Step 8: Schema migration (complete)
- Step 9: Database layer migration (complete)

---

## Source & Target

| Source | Target |
|--------|--------|
| `persona/persona/services/lattice_service.py` (436 lines) | `pyri_2026/apps/ai/app/services/lattice_service.py` |

---

## Current State

```
pyri/apps/ai/app/
├── core/
│   ├── __init__.py
│   ├── lattice_database.py    # Step 9 - DONE
│   └── logging_config.py      # Step 9 - DONE
├── models/
│   ├── __init__.py
│   └── lattice_schema.py      # Step 8 - DONE
├── services/                   # CREATE THIS DIRECTORY
│   ├── __init__.py            # CREATE
│   └── lattice_service.py     # COPY HERE
└── modules/
    └── lattice_service.py     # OLD STUB - will be replaced later
```

---

## Files to Create

### 1. Create services directory

```bash
mkdir -p pyri/apps/ai/app/services
```

### 2. Copy lattice_service.py from persona/

```bash
cp persona/persona/services/lattice_service.py \
   pyri/apps/ai/app/services/lattice_service.py
```

### 3. Update imports in lattice_service.py

Edit `pyri/apps/ai/app/services/lattice_service.py`:

**Change lines 24-41 from:**
```python
from persona.core.lattice_database import LatticeDatabase
from persona.models.lattice_schema import (
    LatticeNode,
    LatticeUpdate,
    LatticeResponse,
    LatticeUpdateRequest,
    LatticeUpdateResponse,
    PyriTarget,
    PyriTargetCreate,
    ShadowGraphResponse,
    ShadowGraphCreateRequest,
    DeltaReportResponse,
    LatticeEvolutionStep,
    LatticeEvolutionHistory,
    generate_lattice_node_uuid,
    generate_shadow_target_uuid,
)
from server.logging_config import get_logger
```

**To:**
```python
from app.core.lattice_database import LatticeDatabase
from app.models.lattice_schema import (
    LatticeNode,
    LatticeUpdate,
    LatticeResponse,
    LatticeUpdateRequest,
    LatticeUpdateResponse,
    PyriTarget,
    PyriTargetCreate,
    ShadowGraphResponse,
    ShadowGraphRequest,  # Note: renamed from ShadowGraphCreateRequest
    DeltaReportResponse,
    LatticeEvolutionStep,
    LatticeEvolutionHistory,
    generate_lattice_node_uuid,
    generate_shadow_target_uuid,
)
from app.core.logging_config import get_logger
```

### 4. Fix class name reference

In the `create_shadow_graph` method (around line 233), change:
```python
request: ShadowGraphCreateRequest
```
To:
```python
request: ShadowGraphRequest
```

Also update the docstring that mentions `ShadowGraphCreateRequest`.

### 5. Create services/__init__.py

Create file at `pyri/apps/ai/app/services/__init__.py`:

```python
"""
Service layer for Lattice and Shadow Graph operations.

This module provides the high-level business logic interface
for managing the user's mental model (Lattice) and Pyri's
predictions (Shadow Graph).
"""

from .lattice_service import (
    LatticeService,
    get_lattice_service,
    reset_lattice_service,
)

__all__ = [
    'LatticeService',
    'get_lattice_service',
    'reset_lattice_service',
]
```

---

## Import Path Mapping

| Old Import (persona/) | New Import (pyri_2026/) |
|----------------------|-------------------------|
| `from persona.core.lattice_database import ...` | `from app.core.lattice_database import ...` |
| `from persona.models.lattice_schema import ...` | `from app.models.lattice_schema import ...` |
| `from server.logging_config import get_logger` | `from app.core.logging_config import get_logger` |
| `ShadowGraphCreateRequest` | `ShadowGraphRequest` |

---

## Verification Commands

After completing the above, verify the service layer is importable:

```bash
# From host machine (use YOUR container: pyri_ai_2026_codex)
docker exec pyri_ai_2026_codex python -c "
from app.services.lattice_service import LatticeService, get_lattice_service
from app.core.logging_config import get_logger

# Verify LatticeService class has expected methods
methods = [m for m in dir(LatticeService) if not m.startswith('_')]
expected = ['get_user_lattice', 'get_lattice_node', 'update_lattice_from_section',
            'create_shadow_graph', 'get_shadow_graph', 'achieve_target',
            'get_delta_report', 'get_gaps', 'get_lattice_evolution']
for method in expected:
    assert method in methods, f'Missing method: {method}'
    print(f'✅ {method}')

print()
print('All LatticeService methods verified')
"
```

Expected output:
```
✅ get_user_lattice
✅ get_lattice_node
✅ update_lattice_from_section
✅ create_shadow_graph
✅ get_shadow_graph
✅ achieve_target
✅ get_delta_report
✅ get_gaps
✅ get_lattice_evolution

All LatticeService methods verified
```

---

## Success Criteria

- [ ] `apps/ai/app/services/` directory exists
- [ ] `apps/ai/app/services/__init__.py` exists with exports
- [ ] `apps/ai/app/services/lattice_service.py` exists (~436 lines)
- [ ] Import paths updated from `persona.*` to `app.*`
- [ ] Import paths updated from `server.*` to `app.core.*`
- [ ] `ShadowGraphCreateRequest` renamed to `ShadowGraphRequest`
- [ ] `LatticeService` class is importable
- [ ] `get_lattice_service` function is importable
- [ ] All expected methods exist on `LatticeService`

---

## Self-Test Commands (For Codex)

Run these commands and report the output:

```bash
echo "=== 1. Verify services directory exists ==="
ls -la pyri/apps/ai/app/services/

echo "=== 2. Verify lattice_service.py line count ==="
wc -l pyri/apps/ai/app/services/lattice_service.py

echo "=== 3. Verify import paths updated ==="
grep -n "from app.core.lattice_database import" pyri/apps/ai/app/services/lattice_service.py
grep -n "from app.models.lattice_schema import" pyri/apps/ai/app/services/lattice_service.py
grep -n "from app.core.logging_config import" pyri/apps/ai/app/services/lattice_service.py

echo "=== 4. Verify NO old persona imports remain ==="
grep -c "from persona" pyri/apps/ai/app/services/lattice_service.py || echo "0 (good - no persona imports)"
grep -c "from server" pyri/apps/ai/app/services/lattice_service.py || echo "0 (good - no server imports)"

echo "=== 5. Verify ShadowGraphCreateRequest renamed ==="
grep -c "ShadowGraphCreateRequest" pyri/apps/ai/app/services/lattice_service.py || echo "0 (good - renamed to ShadowGraphRequest)"
grep -c "ShadowGraphRequest" pyri/apps/ai/app/services/lattice_service.py

echo "=== 6. Test import (use YOUR container: pyri_ai_2026_codex) ==="
docker exec pyri_ai_2026_codex python -c "
from app.services.lattice_service import LatticeService, get_lattice_service, reset_lattice_service
from app.core.logging_config import get_logger

logger = get_logger(__name__)
print('Logger created:', logger.name)

methods = ['get_user_lattice', 'get_lattice_node', 'update_lattice_from_section',
           'create_shadow_graph', 'get_shadow_graph', 'achieve_target',
           'get_delta_report', 'get_gaps', 'get_lattice_evolution',
           'delete_user_lattice', 'delete_session_shadow_graph',
           'track_section_evolution', 'initialize']
for method in methods:
    assert hasattr(LatticeService, method), f'Missing: {method}'
    print(f'✅ {method}')
print()
print('All imports successful')
"
```

---

## Do NOT (In This Step)

- Do NOT modify `main.py` to wire up the service yet (that's Step 11)
- Do NOT create API endpoints yet (that's Step 11)
- Do NOT modify the old stub at `modules/lattice_service.py` (will handle in Step 11)
- Do NOT delete the original files in `persona/`
- Do NOT use Claude's containers (8090, 8003, 3309)

---

## Port Reference (Codex)

| Service | Container Name | Port |
|---------|----------------|------|
| Web | `pyri_web_2026_codex` | 8091 |
| AI/DSPy | `pyri_ai_2026_codex` | 8004 |
| MySQL | `pyri_mysql_2026_codex` | 3310 |

---

## After Completion

Report back with:
1. Output of all self-test commands
2. Any errors encountered
3. Confirmation: "Step 10 complete, ready for architect verification"

The Master Architect (Claude Code) will then:
1. Verify the files exist
2. Run import tests
3. Run integration test with Neo4j
4. Approve or request fixes
