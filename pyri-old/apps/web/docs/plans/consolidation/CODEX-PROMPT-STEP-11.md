# Codex Prompt: Step 11 - Migrate Lattice API Router

Copy and paste this entire prompt into Codex.

---

## Task

Migrate the Lattice API router (REST endpoints) from `persona/` repository to the consolidated monorepo `pyri/apps/ai/`, create simplified dependencies, and wire up the router in `main.py`.

**Linear Ticket:** PYR-128

---

## Context

We are consolidating multiple repositories into one monorepo with 2 services:
- `apps/web/` - PHP web application (port 8091 for Codex)
- `apps/ai/` - Python AI service (port 8004 for Codex)

The Lattice API provides REST endpoints for:
- Getting/updating user's Lattice (mental model)
- Creating/managing Shadow Graph (predictions)
- Delta analysis between predictions and actuals

Steps 8-10 (schema, database, service) are complete. This step adds the REST endpoints.

---

## Your Environment (Codex)

**IMPORTANT:** Use Codex-specific containers:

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

### 2. Copy lattice_api.py and adapt it

```bash
cp persona/server/routers/lattice_api.py \
   pyri/apps/ai/app/routers/lattice_router.py
```

Then **edit** `pyri/apps/ai/app/routers/lattice_router.py`:

**Replace the imports section (lines ~19-44) with:**

```python
from typing import Optional, List
from fastapi import APIRouter, HTTPException, Query, Path
from datetime import datetime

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

logger = get_logger(__name__)

router = APIRouter(tags=["Lattice"])
```

**Delete the old `get_lattice_db` function** (around lines 53-55 in original).

**Update ALL endpoint signatures** - Replace this pattern:

```python
user_id: str = Depends(ensure_user_exists),
lattice_db: LatticeDatabase = Depends(get_lattice_db)
```

With this pattern:

```python
user_id: UserIdDep,
lattice_db: LatticeDbDep
```

There are about 12 endpoints that need this change.

### 3. Add Neo4j config to config.py

Add these lines to `pyri/apps/ai/app/config.py`:

```python
    # Neo4j Configuration
    neo4j_uri: str = os.getenv("NEO4J_URI", "bolt://persona-neo4j:7687")
    neo4j_user: str = os.getenv("NEO4J_USER", "neo4j")
    neo4j_password: str = os.getenv("NEO4J_PASSWORD", "password")
```

### 4. Update main.py

**Add imports near the top:**

```python
from neo4j import AsyncGraphDatabase
from .routers.lattice_router import router as lattice_router
```

**Add Neo4j initialization in the `lifespan` function** (after Redis connection):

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

**Add Neo4j cleanup in the shutdown section of `lifespan`:**

```python
    # Shutdown
    if hasattr(app.state, 'neo4j_driver') and app.state.neo4j_driver:
        await app.state.neo4j_driver.close()
        print("[DSPy Service] Neo4j disconnected")
```

**Register the router** (after other router registrations):

```python
app.include_router(lattice_router, prefix="/lattice")
```

**Update the HealthResponse schema** in schemas.py to include `neo4j_connected`:

```python
class HealthResponse(BaseModel):
    status: str
    version: str
    timestamp: datetime
    mlflow_connected: bool
    redis_connected: bool
    posthog_enabled: bool
    neo4j_connected: bool = False  # Add this
```

**Update the health endpoint** to check Neo4j:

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
        neo4j_connected=neo4j_connected,
    )
```

---

## Acceptance Criteria

- [ ] `apps/ai/app/routers/lattice_router.py` exists
- [ ] `apps/ai/app/routers/lattice_dependencies.py` exists
- [ ] No `persona.*` or `server.*` imports remain
- [ ] Neo4j config added to `config.py`
- [ ] Neo4j driver initialized on startup in `main.py`
- [ ] Router registered at `/lattice` prefix
- [ ] `GET /health` returns `neo4j_connected: true`
- [ ] `GET /lattice/users/1/lattice` returns lattice data

---

## Self-Test Commands

After completing the task, run these commands and report the output:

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

echo "=== 6. Restart AI container to pick up changes ==="
docker compose -f docker-compose.yml -f docker-compose.codex.yml up -d ai-2026-codex
sleep 5

echo "=== 7. Test health endpoint (use YOUR container) ==="
curl -s http://localhost:8004/health | python3 -m json.tool

echo "=== 8. Test lattice endpoint ==="
curl -s "http://localhost:8004/lattice/users/1/lattice" | python3 -m json.tool
```

---

## Do NOT

- Do NOT keep any `persona.*` or `server.*` imports
- Do NOT keep the `GraphOps` dependency
- Do NOT keep `ensure_user_exists` - use `validate_user_id` instead
- Do NOT delete the original files in `persona/`
- Do NOT use Claude's containers (ports 8090, 8003, 3309)

---

## Completion Report

When done, respond with:

1. **Files created/modified:** List each file with its line count
2. **Self-test output:** Paste the output of all 8 self-test commands
3. **Errors:** Any errors encountered and how you resolved them
4. **Status:** "Step 11 complete, ready for architect verification"

The Master Architect (Claude Code) will verify your work using browser tests before approving.
