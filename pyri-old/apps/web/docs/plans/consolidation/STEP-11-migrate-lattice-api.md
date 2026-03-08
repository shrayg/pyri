# Step 11: Migrate Lattice API Router from persona/

## Objective

Copy the Lattice API router (REST endpoints) from `persona/` to `apps/ai/`, adapt dependencies for the new service architecture, and register the router in `main.py`.

---

## Context (For Codex)

We are migrating the Lattice code from the `persona/` repository into the consolidated monorepo `pyri_2026/apps/ai/`. The Lattice API router provides REST endpoints that PHP and other clients use to interact with the Lattice system.

**The Consolidation Rule:**
> "If it calls an LLM or touches the graph, it goes in `apps/ai/`."

This step builds on:
- Step 8: Schema migration (complete)
- Step 9: Database layer migration (complete)
- Step 10: Service layer migration (complete)

---

## Source & Target

| Source | Target |
|--------|--------|
| `persona/server/routers/lattice_api.py` (453 lines) | `pyri_2026/apps/ai/app/routers/lattice_router.py` |
| (new file) | `pyri_2026/apps/ai/app/routers/lattice_dependencies.py` |

---

## Key Changes Required

The persona router uses `GraphOps` and complex dependencies. We need to simplify:

1. **Remove GraphOps dependency** - Use direct Neo4j driver instead
2. **Simplify ensure_user_exists** - Just validate user_id format for now
3. **Add Neo4j driver to app.state** - Initialize on startup
4. **Register router in main.py**

---

## Files to Create/Modify

### 1. Create lattice_dependencies.py

Create file at `pyri/apps/ai/app/routers/lattice_dependencies.py`:

```python
"""
Dependencies for Lattice API endpoints.

Simplified dependencies for the consolidated AI service.
"""

from fastapi import Depends, Request, Path, HTTPException
from neo4j import AsyncDriver
from typing import Annotated

from app.core.lattice_database import LatticeDatabase
from app.core.logging_config import get_logger

logger = get_logger(__name__)


def get_neo4j_driver(request: Request) -> AsyncDriver:
    """Get the Neo4j driver from app.state."""
    driver = getattr(request.app.state, 'neo4j_driver', None)
    if driver is None:
        raise HTTPException(
            status_code=503,
            detail="Neo4j driver not initialized"
        )
    return driver


async def get_lattice_db(
    driver: AsyncDriver = Depends(get_neo4j_driver)
) -> LatticeDatabase:
    """Get LatticeDatabase instance."""
    return LatticeDatabase(driver)


async def validate_user_id(
    user_id: str = Path(..., description="The unique identifier for the user")
) -> str:
    """
    Validate user_id format.

    For now, just ensure it's not empty. The full user validation
    will be handled by the PHP layer which authenticates requests.
    """
    if not user_id or not user_id.strip():
        raise HTTPException(
            status_code=400,
            detail="user_id cannot be empty"
        )
    return user_id.strip()


# Type aliases for cleaner endpoint signatures
Neo4jDriverDep = Annotated[AsyncDriver, Depends(get_neo4j_driver)]
LatticeDbDep = Annotated[LatticeDatabase, Depends(get_lattice_db)]
UserIdDep = Annotated[str, Depends(validate_user_id)]
```

### 2. Copy and adapt lattice_api.py to lattice_router.py

```bash
cp persona/server/routers/lattice_api.py \
   pyri/apps/ai/app/routers/lattice_router.py
```

Then edit `pyri/apps/ai/app/routers/lattice_router.py`:

**Change imports (lines 19-43) from:**
```python
from persona.core.graph_ops import GraphOps
from persona.core.lattice_database import LatticeDatabase
from persona.models.lattice_schema import (
    ...
)
from server.dependencies import get_graph_ops, ensure_user_exists
from server.logging_config import get_logger
```

**To:**
```python
from app.core.lattice_database import LatticeDatabase
from app.models.lattice_schema import (
    LatticeNode,
    LatticeUpdate,
    LatticeResponse,
    LatticeQueryRequest,
    LatticeUpdateRequest,
    LatticeUpdateResponse,
    PyriTarget,
    ShadowGraphRequest,
    ShadowGraphResponse,
    DeltaReportResponse,
    GapsResponse,
    AchieveTargetRequest,
    AchieveTargetResponse,
    LatticeServiceHealth,
)
from app.routers.lattice_dependencies import (
    get_lattice_db,
    validate_user_id,
    LatticeDbDep,
    UserIdDep,
)
from app.core.logging_config import get_logger
```

**Remove the old dependency function** (lines 53-55):
```python
# DELETE THIS:
async def get_lattice_db(graph_ops: GraphOps = Depends(get_graph_ops)) -> LatticeDatabase:
    """Get LatticeDatabase instance from GraphOps's Neo4j connection."""
    return LatticeDatabase(graph_ops.neo4j_manager._ensure_driver())
```

**Update all endpoint signatures** to use the new dependencies:

Replace:
```python
user_id: str = Depends(ensure_user_exists),
lattice_db: LatticeDatabase = Depends(get_lattice_db)
```

With:
```python
user_id: UserIdDep,
lattice_db: LatticeDbDep
```

### 3. Update routers/__init__.py

Edit `pyri/apps/ai/app/routers/__init__.py` to add:

```python
from .lattice_router import router as lattice_router

__all__ = [
    # ... existing exports ...
    'lattice_router',
]
```

### 4. Update main.py

Add Neo4j initialization to the lifespan handler and register the router.

**Add import near top:**
```python
from neo4j import AsyncGraphDatabase
from .routers.lattice_router import router as lattice_router
```

**Add to config.py** (if not exists):
```python
# Neo4j Configuration
neo4j_uri: str = os.getenv("NEO4J_URI", "bolt://persona-neo4j:7687")
neo4j_user: str = os.getenv("NEO4J_USER", "neo4j")
neo4j_password: str = os.getenv("NEO4J_PASSWORD", "password")
```

**Add Neo4j initialization in lifespan function after Redis:**
```python
    # Connect to Neo4j
    try:
        neo4j_driver = AsyncGraphDatabase.driver(
            config.neo4j_uri,
            auth=(config.neo4j_user, config.neo4j_password)
        )
        # Test connection
        async with neo4j_driver.session() as session:
            await session.run("RETURN 1")
        app.state.neo4j_driver = neo4j_driver
        print("[DSPy Service] Neo4j connected")
    except Exception as e:
        print(f"[DSPy Service] Neo4j connection failed: {e}")
        app.state.neo4j_driver = None
```

**Add Neo4j cleanup in lifespan shutdown:**
```python
    # Shutdown
    if hasattr(app.state, 'neo4j_driver') and app.state.neo4j_driver:
        await app.state.neo4j_driver.close()
        print("[DSPy Service] Neo4j disconnected")
```

**Register router after app creation:**
```python
app.include_router(lattice_router, prefix="/lattice")
```

### 5. Update health endpoint

Add Neo4j status to the existing health check in main.py:

```python
@app.get("/health", response_model=HealthResponse)
async def health_check(request: Request):
    """Health check endpoint."""
    neo4j_connected = False
    if hasattr(request.app.state, 'neo4j_driver') and request.app.state.neo4j_driver:
        try:
            async with request.app.state.neo4j_driver.session() as session:
                await session.run("RETURN 1")
            neo4j_connected = True
        except:
            pass

    return HealthResponse(
        status="healthy",
        version=__version__,
        timestamp=datetime.now(),
        mlflow_connected=mlflow_logger.enabled,
        redis_connected=redis_client is not None,
        posthog_enabled=posthog_analytics.enabled,
        neo4j_connected=neo4j_connected,  # Add this
    )
```

---

## API Endpoints After Migration

| Method | Path | Description |
|--------|------|-------------|
| GET | `/lattice/health` | Lattice service health |
| GET | `/lattice/users/{user_id}/lattice` | Get user's lattice |
| GET | `/lattice/users/{user_id}/lattice/query` | Query with filters |
| GET | `/lattice/users/{user_id}/lattice/{name}` | Get specific node |
| POST | `/lattice/users/{user_id}/lattice/update` | Update nodes |
| DELETE | `/lattice/users/{user_id}/lattice` | Delete user lattice |
| GET | `/lattice/users/{user_id}/shadow-graph` | Get shadow graph |
| POST | `/lattice/users/{user_id}/shadow-graph` | Create targets |
| POST | `/lattice/users/{user_id}/shadow-graph/achieve` | Mark achieved |
| DELETE | `/lattice/users/{user_id}/shadow-graph` | Delete shadow graph |
| GET | `/lattice/users/{user_id}/delta-report` | Get delta analysis |
| GET | `/lattice/users/{user_id}/gaps` | Get gaps |
| GET | `/lattice/users/{user_id}/lattice/{name}/evolution` | Get evolution |

---

## Success Criteria

- [ ] `apps/ai/app/routers/lattice_router.py` exists (~400 lines)
- [ ] `apps/ai/app/routers/lattice_dependencies.py` exists
- [ ] Neo4j driver initialized on startup
- [ ] Router registered at `/lattice` prefix
- [ ] Health check returns `neo4j_connected: true`
- [ ] `GET /lattice/users/1/lattice` returns lattice nodes
- [ ] All imports work without persona dependencies

---

## Self-Test Commands (For Codex)

```bash
echo "=== 1. Verify router files exist ==="
ls -la pyri/apps/ai/app/routers/

echo "=== 2. Verify line counts ==="
wc -l pyri/apps/ai/app/routers/lattice_router.py
wc -l pyri/apps/ai/app/routers/lattice_dependencies.py

echo "=== 3. Verify NO old persona imports ==="
grep -c "from persona" pyri/apps/ai/app/routers/lattice_router.py || echo "0 (good)"
grep -c "from server" pyri/apps/ai/app/routers/lattice_router.py || echo "0 (good)"

echo "=== 4. Verify router registered in main.py ==="
grep -n "lattice_router" pyri/apps/ai/app/main.py

echo "=== 5. Verify Neo4j config in config.py ==="
grep -n "neo4j" pyri/apps/ai/app/config.py

echo "=== 6. Test health endpoint (use YOUR container: pyri_ai_2026_codex) ==="
curl -s http://localhost:8004/health | python3 -m json.tool

echo "=== 7. Test lattice endpoint ==="
curl -s http://localhost:8004/lattice/users/1/lattice | python3 -m json.tool
```

---

## Do NOT

- Do NOT keep any `persona.*` or `server.*` imports
- Do NOT keep the `GraphOps` dependency
- Do NOT delete the original files in `persona/`
- Do NOT use Claude's containers (ports 8090, 8003, 3309)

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
3. Confirmation: "Step 11 complete, ready for architect verification"

The Master Architect (Claude Code) will then:
1. Verify the files exist
2. Test API endpoints via curl
3. Run browser test to verify endpoints work
4. Approve or request fixes
