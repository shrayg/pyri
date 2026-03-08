# Codex Prompt: Step 10 - Migrate Lattice Service

Copy and paste this entire prompt into Codex.

---

## Task

Migrate the Lattice service layer (business logic) from `persona/` repository to the consolidated monorepo `pyri/apps/ai/`.

**Linear Ticket:** PYR-127

---

## Context

We are consolidating multiple repositories into one monorepo with 2 services:
- `apps/web/` - PHP web application (port 8091 for Codex)
- `apps/ai/` - Python AI service (port 8004 for Codex)

The Lattice service provides the high-level business logic for:
- Managing user's mental model (Lattice nodes)
- Creating and managing Shadow Graph (Pyri's predictions)
- Delta analysis between predictions and actuals
- Evolution tracking

Steps 8-9 (schema and database migration) are complete. This step migrates the service layer.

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

## Prerequisites

Ensure persona repo is on the correct branch:

```bash
cd persona
git fetch origin
git checkout feature/journey-2-phase-0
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

### 4. Fix class name references

In the file, rename all occurrences of `ShadowGraphCreateRequest` to `ShadowGraphRequest`:

```bash
# Use sed or manual edit
sed -i '' 's/ShadowGraphCreateRequest/ShadowGraphRequest/g' pyri/apps/ai/app/services/lattice_service.py
```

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

## Acceptance Criteria

- [ ] `apps/ai/app/services/` directory exists
- [ ] `apps/ai/app/services/__init__.py` exists with exports
- [ ] `apps/ai/app/services/lattice_service.py` exists (~436 lines)
- [ ] Import paths updated from `persona.*` to `app.*`
- [ ] Import paths updated from `server.*` to `app.core.*`
- [ ] `ShadowGraphCreateRequest` renamed to `ShadowGraphRequest`
- [ ] `LatticeService` class is importable
- [ ] Import test passes

---

## Self-Test Commands

After completing the task, run these commands and report the output:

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

## Do NOT

- Do NOT modify `main.py` to wire up the service yet (that's Step 11)
- Do NOT create API endpoints yet (that's Step 11)
- Do NOT modify the old stub at `modules/lattice_service.py` (will handle in Step 11)
- Do NOT delete the original files in `persona/`
- Do NOT use Claude's containers (ports 8090, 8003, 3309)

---

## Completion Report

When done, respond with:

1. **Files created:** List each file with its line count
2. **Self-test output:** Paste the output of all 6 self-test commands
3. **Errors:** Any errors encountered and how you resolved them
4. **Status:** "Step 10 complete, ready for architect verification"

The Master Architect (Claude Code) will verify your work before approving.
