# Step 9: Migrate Lattice Database from persona/

## Objective

Copy the Lattice database layer (Neo4j operations) from `persona/` to `apps/ai/`. This provides CRUD operations for Lattice nodes, Shadow Graph targets, and TARGETS relationships with delta calculations.

---

## Context (For Codex)

We are migrating the Lattice code from the `persona/` repository into the consolidated monorepo `pyri_2026/apps/ai/`. The Lattice database layer handles all Neo4j operations for the user's mental model graph.

**The Consolidation Rule:**
> "If it calls an LLM or touches the graph, it goes in `apps/ai/`."

This step builds on Step 8 (schema migration) and is required for Step 10 (service layer).

---

## Source & Target

| Source | Target |
|--------|--------|
| `persona/persona/core/lattice_database.py` (1001 lines) | `pyri_2026/apps/ai/app/core/lattice_database.py` |
| `persona/server/logging_config.py` (55 lines) | `pyri_2026/apps/ai/app/core/logging_config.py` |

---

## Current State

```
/Volumes/D_D/dev/Pyri_2025_Codex/
├── persona/                          # Source - on feature/journey-2-phase-0 branch
│   ├── persona/
│   │   └── core/
│   │       └── lattice_database.py   # 1001 lines - COPY THIS
│   └── server/
│       └── logging_config.py         # 55 lines - COPY THIS
└── pyri/                             # Target - consolidated monorepo
    └── apps/
        └── ai/
            └── app/
                ├── models/
                │   └── lattice_schema.py  # Already migrated (Step 8)
                └── core/                  # CREATE THIS DIRECTORY
                    ├── __init__.py        # CREATE
                    ├── lattice_database.py  # COPY HERE
                    └── logging_config.py    # COPY HERE
```

---

## Files to Create

### 1. Create core directory

```bash
mkdir -p apps/ai/app/core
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

**Change line 18-32 from:**
```python
from persona.models.lattice_schema import (
    LatticeNode,
    ...
)
from server.logging_config import get_logger
```

**To:**
```python
from app.models.lattice_schema import (
    LatticeNode,
    ...
)
from app.core.logging_config import get_logger
```

### 5. Create core/__init__.py

Create `pyri/apps/ai/app/core/__init__.py`:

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

## Import Path Mapping

| Old Import (persona/) | New Import (pyri_2026/) |
|----------------------|-------------------------|
| `from persona.models.lattice_schema import ...` | `from app.models.lattice_schema import ...` |
| `from server.logging_config import get_logger` | `from app.core.logging_config import get_logger` |

---

## Verification Commands

After completing the above, verify the database layer is importable:

```bash
# From host machine (use YOUR container: pyri_ai_2026_codex)
docker exec pyri_ai_2026_codex python -c "
from app.core.lattice_database import LatticeDatabase
from app.core.logging_config import get_logger

# Verify LatticeDatabase class has expected methods
methods = [m for m in dir(LatticeDatabase) if not m.startswith('_')]
expected = ['get_user_lattice', 'get_lattice_node', 'upsert_lattice_node',
            'get_shadow_graph', 'create_shadow_target', 'get_delta_report', 'get_gaps']
for method in expected:
    assert method in methods, f'Missing method: {method}'
    print(f'✅ {method}')

print()
print('All LatticeDatabase methods verified')
"
```

Expected output:
```
✅ get_user_lattice
✅ get_lattice_node
✅ upsert_lattice_node
✅ get_shadow_graph
✅ create_shadow_target
✅ get_delta_report
✅ get_gaps

All LatticeDatabase methods verified
```

---

## Success Criteria

- [ ] `apps/ai/app/core/` directory exists
- [ ] `apps/ai/app/core/__init__.py` exists with exports
- [ ] `apps/ai/app/core/lattice_database.py` exists (~1001 lines)
- [ ] `apps/ai/app/core/logging_config.py` exists (~55 lines)
- [ ] Import paths updated from `persona.*` to `app.*`
- [ ] Import paths updated from `server.*` to `app.core.*`
- [ ] `LatticeDatabase` class is importable
- [ ] `get_logger` function is importable
- [ ] All expected methods exist on `LatticeDatabase`

---

## Self-Test Commands (For Codex)

Run these commands and report the output:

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

echo "=== 6. Test import in Docker container (use YOUR container: pyri_ai_2026_codex) ==="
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

## Do NOT (In This Step)

- Do NOT modify `main.py` to register any startup hooks yet (that's Step 11)
- Do NOT create Neo4j connection manager yet (that's handled in Step 10)
- Do NOT create the service layer yet (that's Step 10)
- Do NOT modify any routers yet (that's Step 11)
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
3. Confirmation: "Step 9 complete, ready for architect verification"

The Master Architect (Claude Code) will then:
1. Verify the files exist
2. Run import tests
3. Approve or request fixes
