# Codex Prompt: Step 9 - Migrate Lattice Database

Copy and paste this entire prompt into Codex.

---

## Task

Migrate the Lattice database layer (Neo4j operations) from `persona/` repository to the consolidated monorepo `pyri/apps/ai/`.

**Linear Ticket:** PYR-126

---

## Context

We are consolidating multiple repositories into one monorepo with 2 services:
- `apps/web/` - PHP web application (port 8091 for Codex)
- `apps/ai/` - Python AI service (port 8004 for Codex)

The Lattice database layer provides Neo4j CRUD operations for:
- **LatticeNode** - User's mental model nodes with 5 properties
- **PyriTarget** - Shadow graph predictions
- **TARGETS relationships** - Delta calculations between predictions and actuals

Step 8 (schema migration) is complete. This step migrates the database operations.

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

### 1. Create core directory

```bash
mkdir -p pyri/apps/ai/app/core
```

### 2. Copy lattice_database.py from persona/

```bash
cp persona/persona/core/lattice_database.py \
   pyri/apps/ai/app/core/lattice_database.py
```

### 3. Copy logging_config.py from persona/

```bash
cp persona/server/logging_config.py \
   pyri/apps/ai/app/core/logging_config.py
```

### 4. Update imports in lattice_database.py

Edit `pyri/apps/ai/app/core/lattice_database.py`:

**Change lines 18-32 from:**
```python
from persona.models.lattice_schema import (
    LatticeNode,
    LatticeUpdate,
    PyriTarget,
    PyriTargetCreate,
    TargetsRelationship,
    LatticeResponse,
    LatticeUpdateResponse,
    ShadowGraphResponse,
    DeltaReportResponse,
    GapsResponse,
    TargetStatus,
    generate_lattice_node_uuid,
    generate_target_uuid,
)
from server.logging_config import get_logger
```

**To:**
```python
from app.models.lattice_schema import (
    LatticeNode,
    LatticeUpdate,
    PyriTarget,
    PyriTargetCreate,
    TargetsRelationship,
    LatticeResponse,
    LatticeUpdateResponse,
    ShadowGraphResponse,
    DeltaReportResponse,
    GapsResponse,
    TargetStatus,
    generate_lattice_node_uuid,
    generate_target_uuid,
)
from app.core.logging_config import get_logger
```

### 5. Create core/__init__.py

Create file at `pyri/apps/ai/app/core/__init__.py`:

```python
"""
Core database and infrastructure components.

This module provides Neo4j database operations for the Lattice system.
"""

from .logging_config import get_logger, setup_logging
from .lattice_database import LatticeDatabase

__all__ = [
    'get_logger',
    'setup_logging',
    'LatticeDatabase',
]
```

---

## Acceptance Criteria

- [ ] `apps/ai/app/core/` directory exists
- [ ] `apps/ai/app/core/__init__.py` exists with exports
- [ ] `apps/ai/app/core/lattice_database.py` exists (~1001 lines)
- [ ] `apps/ai/app/core/logging_config.py` exists (~55 lines)
- [ ] Import paths updated from `persona.*` to `app.*`
- [ ] Import paths updated from `server.*` to `app.core.*`
- [ ] `LatticeDatabase` class is importable
- [ ] `get_logger` function is importable
- [ ] Import test passes

---

## Self-Test Commands

After completing the task, run these commands and report the output:

```bash
echo "=== 1. Verify core directory exists ==="
ls -la pyri/apps/ai/app/core/

echo "=== 2. Verify lattice_database.py line count ==="
wc -l pyri/apps/ai/app/core/lattice_database.py

echo "=== 3. Verify logging_config.py line count ==="
wc -l pyri/apps/ai/app/core/logging_config.py

echo "=== 4. Verify import paths updated ==="
grep -n "from app.models.lattice_schema import" pyri/apps/ai/app/core/lattice_database.py | head -1
grep -n "from app.core.logging_config import" pyri/apps/ai/app/core/lattice_database.py

echo "=== 5. Verify NO old persona imports remain ==="
grep -c "from persona" pyri/apps/ai/app/core/lattice_database.py || echo "0 (good - no persona imports)"
grep -c "from server" pyri/apps/ai/app/core/lattice_database.py || echo "0 (good - no server imports)"

echo "=== 6. Test import (use YOUR container: pyri_ai_2026_codex) ==="
docker exec pyri_ai_2026_codex python -c "
from app.core.lattice_database import LatticeDatabase
from app.core.logging_config import get_logger

logger = get_logger(__name__)
print('Logger created:', logger.name)

methods = ['get_user_lattice', 'get_lattice_node', 'upsert_lattice_node',
           'get_shadow_graph', 'create_shadow_target', 'get_delta_report', 'get_gaps']
for method in methods:
    assert hasattr(LatticeDatabase, method), f'Missing: {method}'
    print(f'✅ {method}')
print()
print('All imports successful')
"
```

---

## Do NOT

- Do NOT modify `main.py` to register any startup hooks yet (that's Step 11)
- Do NOT create Neo4j connection manager yet (that's handled in Step 10)
- Do NOT create the service layer yet (that's Step 10)
- Do NOT modify any routers yet (that's Step 11)
- Do NOT delete the original files in `persona/`
- Do NOT use Claude's containers (ports 8090, 8003, 3309)

---

## Completion Report

When done, respond with:

1. **Files created:** List each file with its line count
2. **Self-test output:** Paste the output of all 6 self-test commands
3. **Errors:** Any errors encountered and how you resolved them
4. **Status:** "Step 9 complete, ready for architect verification"

The Master Architect (Claude Code) will verify your work before approving.
