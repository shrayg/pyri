"""
DSPy Microservice Main Application

FastAPI application for Journey 2 LLM modules.

@see PYR-18 DSPy Microservice Setup
"""

import os
import time
from datetime import datetime
from contextlib import asynccontextmanager
from typing import Optional

import redis
try:
    import sentry_sdk
    _sentry_available = True
except ImportError:
    _sentry_available = False

from fastapi import FastAPI, HTTPException, Request
from fastapi.middleware.cors import CORSMiddleware
from fastapi.responses import JSONResponse
from neo4j import AsyncGraphDatabase

from . import __version__
from .config import config

# Initialize Sentry error monitoring (before FastAPI app creation)
if _sentry_available and config.sentry_dsn:
    sentry_sdk.init(
        dsn=config.sentry_dsn,
        environment=config.sentry_environment,
        send_default_pii=True,
        traces_sample_rate=config.sentry_traces_sample_rate,
        profile_session_sample_rate=config.sentry_profiles_sample_rate,
        profile_lifecycle="trace",
        enable_logs=True,
    )
    print(f"[DSPy Service] Sentry initialized (env={config.sentry_environment})")
else:
    reason = "no sentry-sdk" if not _sentry_available else "no SENTRY_DSN configured"
    print(f"[DSPy Service] Sentry disabled ({reason})")
from .schemas import (
    HealthResponse,
    StatsResponse,
    ResponseRequest,
    ResponseOutput,
    ChapterPreReadRequest,
    ChapterPreReadOutput,
    TargetDeltaRequest,
    TargetDeltaOutput,
    SummaryRequest,
    SummaryOutput,
    LatticeUpdateRequest,
    LatticeUpdateOutput,
    LatticeNode,
    VectorIndexRequest,
    VectorIndexResponse,
    VectorSearchRequest,
    VectorSearchResponse,
    VectorSearchResult,
    QueryPriorRequest,
    QueryPriorResponse,
    BayesianUpdateRequest,
    BayesianUpdateResponse,
    # Adlerian Two-Phase Pre-Read
    InspectionalReadRequest,
    InspectionalReadOutput,
    AnalyticalReadRequest,
    AnalyticalReadOutput,
    AnalyticalReadSectionInput,
    AnalyticalReadSingleSectionRequest,
    AnalyticalReadSectionOutput,
    AdlerianPreReadRequest,
    AdlerianPreReadOutput,
)
from .logging_middleware import mlflow_logger
from .posthog_analytics import posthog_analytics
from .modules.response_module import get_response_module
from .modules.chapter_preread_module import get_chapter_preread_module
from .modules.target_delta_module import get_target_delta_module
from .modules.summary_module import get_summary_module
from .modules.lattice_service import get_lattice_service
from .modules.vector_search import get_vector_search_service
from .modules.bayesian_update_service import get_bayesian_update_service
from .modules.inspectional_read_module import get_inspectional_read_module
from .modules.analytical_read_module import get_analytical_read_module
from .routers.dspy_router import router as dspy_router
from .routers.lattice_router import router as lattice_router
from .routers.chat_router import router as chat_router
from .routers.sessions_router import router as sessions_router
from .routers.embeddings_router import router as embeddings_router
from .routers.pdf_router import router as pdf_router
from .tools.lattice_search import set_neo4j_driver


# =============================================================================
# STARTUP / SHUTDOWN
# =============================================================================

redis_client: Optional[redis.Redis] = None


async def create_neo4j_driver():
    """Create a Neo4j driver with connection pool and keepalive settings."""
    driver = AsyncGraphDatabase.driver(
        config.neo4j_uri,
        auth=(config.neo4j_user, config.neo4j_password),
        max_connection_lifetime=300,       # Recycle connections every 5 min
        max_connection_pool_size=10,
        connection_acquisition_timeout=30,
        keep_alive=True,
    )
    # Verify connectivity
    async with driver.session() as session:
        await session.run("RETURN 1")
    return driver


async def reconnect_neo4j(app: FastAPI) -> bool:
    """Attempt to reconnect Neo4j. Returns True on success."""
    try:
        # Close stale driver if it exists
        old_driver = getattr(app.state, 'neo4j_driver', None)
        if old_driver:
            try:
                await old_driver.close()
            except Exception:
                pass

        new_driver = await create_neo4j_driver()
        app.state.neo4j_driver = new_driver
        set_neo4j_driver(new_driver)
        print("[DSPy Service] Neo4j reconnected successfully")
        return True
    except Exception as e:
        print(f"[DSPy Service] Neo4j reconnection failed: {e}")
        app.state.neo4j_driver = None
        return False


async def get_neo4j_driver_with_reconnect(app: FastAPI):
    """Get Neo4j driver from app.state with auto-reconnect on failure.

    Used by endpoints outside the lattice router (analytical-read, bayesian-update)
    that need Neo4j but don't use FastAPI Depends().
    """
    driver = getattr(app.state, 'neo4j_driver', None)

    if driver is None:
        print("[WARNING] Neo4j driver is None, attempting reconnect...")
        if await reconnect_neo4j(app):
            return app.state.neo4j_driver
        return None

    # Verify liveness
    try:
        async with driver.session() as session:
            await session.run("RETURN 1")
    except Exception as e:
        print(f"[WARNING] Neo4j connection stale ({e}), attempting reconnect...")
        if await reconnect_neo4j(app):
            return app.state.neo4j_driver
        return None

    return driver


@asynccontextmanager
async def lifespan(app: FastAPI):
    """Application lifespan handler for startup/shutdown."""
    global redis_client

    # Startup
    print(f"[DSPy Service] Starting up version {__version__}")
    print(f"[DSPy Service] MLflow: {config.mlflow_tracking_uri} (enabled={config.mlflow_enabled})")
    print(f"[DSPy Service] Redis: {config.redis_host}:{config.redis_port}")
    print(f"[DSPy Service] PostHog: enabled={posthog_analytics.enabled}")

    # Connect to Redis
    try:
        redis_client = redis.Redis(
            host=config.redis_host,
            port=config.redis_port,
            db=config.redis_db,
            decode_responses=True,
            socket_connect_timeout=5,
        )
        redis_client.ping()
        app.state.redis_client = redis_client
        print("[DSPy Service] Redis connected")
    except redis.RedisError as e:
        print(f"[DSPy Service] Redis connection failed: {e}")
        redis_client = None
        app.state.redis_client = None

    # Connect to Neo4j
    try:
        neo4j_driver = await create_neo4j_driver()
        app.state.neo4j_driver = neo4j_driver
        # Inject driver into lattice search tool
        set_neo4j_driver(neo4j_driver)
        print("[DSPy Service] Neo4j connected")
    except Exception as e:
        print(f"[DSPy Service] Neo4j connection failed: {e}")
        app.state.neo4j_driver = None

    yield

    # Shutdown
    print("[DSPy Service] Shutting down")
    posthog_analytics.shutdown()
    if hasattr(app.state, 'neo4j_driver') and app.state.neo4j_driver:
        await app.state.neo4j_driver.close()
        print("[DSPy Service] Neo4j disconnected")
    if redis_client:
        redis_client.close()


# =============================================================================
# APPLICATION
# =============================================================================

app = FastAPI(
    title="Pyri DSPy Microservice",
    description="LLM modules for Journey 2 reading sessions",
    version=__version__,
    lifespan=lifespan,
)

# CORS middleware
app.add_middleware(
    CORSMiddleware,
    allow_origins=["*"],  # Configure appropriately for production
    allow_credentials=True,
    allow_methods=["*"],
    allow_headers=["*"],
)

# Additional DSPy routes
app.include_router(dspy_router)
app.include_router(lattice_router, prefix="/lattice")
app.include_router(chat_router, tags=["Chat"])
app.include_router(sessions_router, prefix="/sessions", tags=["Sessions"])
app.include_router(embeddings_router, prefix="/embeddings", tags=["Embeddings"])
app.include_router(pdf_router)

# =============================================================================
# TEST AUTH BYPASS (DEV ONLY)
# =============================================================================

@app.middleware("http")
async def test_auth_bypass(request: Request, call_next):
    """
    Development-only auth bypass matching the PHP pattern.

    Enabled only when APP_ENV != production and TEST_USER_ENABLED=true.
    If Authorization: Bearer test-jwt-token-for-puppeteer is present,
    set request.state.user_id = 1 for downstream handlers.
    """
    import os

    app_env = os.getenv("APP_ENV", "development")
    test_enabled = os.getenv("TEST_USER_ENABLED", "false").lower() == "true"
    test_token = os.getenv("TEST_USER_SESSION_TOKEN", "test-jwt-token-for-puppeteer")

    if app_env != "production" and test_enabled:
        auth_header = request.headers.get("Authorization", "")
        if auth_header == f"Bearer {test_token}":
            request.state.user_id = int(os.getenv("TEST_USER_ID", "1"))

    response = await call_next(request)
    return response


# =============================================================================
# REQUEST LOGGING MIDDLEWARE
# =============================================================================

@app.middleware("http")
async def log_requests(request: Request, call_next):
    """Log all incoming requests."""
    start_time = time.time()
    response = await call_next(request)
    duration_ms = int((time.time() - start_time) * 1000)

    print(f"[Request] {request.method} {request.url.path} "
          f"status={response.status_code} duration={duration_ms}ms")

    return response


# =============================================================================
# HEALTH ENDPOINTS
# =============================================================================

@app.get("/health", response_model=HealthResponse)
async def health_check(request: Request):
    """
    Health check endpoint.

    Returns service status including MLflow and Redis connectivity.
    """
    # Check Redis
    redis_connected = False
    if redis_client:
        try:
            redis_client.ping()
            redis_connected = True
        except redis.RedisError:
            pass

    # Check MLflow
    mlflow_connected = False
    if config.mlflow_enabled:
        try:
            import requests
            resp = requests.get(f"{config.mlflow_tracking_uri}/health", timeout=2)
            mlflow_connected = resp.status_code == 200
        except Exception:
            pass

    # Determine overall status
    if redis_connected and mlflow_connected:
        status = "healthy"
    elif redis_connected or mlflow_connected:
        status = "degraded"
    else:
        status = "degraded"  # Service can still work without these

    neo4j_connected = False
    if hasattr(request.app.state, 'neo4j_driver') and request.app.state.neo4j_driver:
        try:
            async with request.app.state.neo4j_driver.session() as session:
                await session.run("RETURN 1")
            neo4j_connected = True
        except Exception:
            # Attempt auto-reconnect
            neo4j_connected = await reconnect_neo4j(request.app)
    elif not getattr(request.app.state, 'neo4j_driver', None):
        # Driver was never initialized or set to None — try to connect
        neo4j_connected = await reconnect_neo4j(request.app)

    return HealthResponse(
        status=status,
        version=__version__,
        timestamp=datetime.utcnow(),
        mlflow_connected=mlflow_connected,
        redis_connected=redis_connected,
        posthog_enabled=posthog_analytics.enabled,
        neo4j_connected=neo4j_connected,
    )


@app.get("/stats", response_model=StatsResponse)
async def get_stats():
    """
    Get service statistics.

    Returns LLM call counts, latency metrics, and usage by task/model.
    """
    return mlflow_logger.get_stats()


# =============================================================================
# DSPy MODULE ENDPOINTS (Placeholder for PYR-19 through PYR-22)
# =============================================================================

@app.post("/dspy/response", response_model=ResponseOutput)
async def generate_response(request: ResponseRequest):
    """
    Generate Pyri response.

    Takes trigger context and returns appropriate Socratic response.

    The ResponseModule follows the behavior spec principles:
    - Socratic, not lecturing
    - 2-4 sentences ideal
    - Context-aware (references Lattice and history)
    - Match the trigger type
    """
    try:
        module = get_response_module()
        return await module.generate(request)
    except Exception as e:
        print(f"[Error] Response generation failed: {e}")
        raise HTTPException(
            status_code=500,
            detail=f"Response generation failed: {str(e)}"
        )


@app.post("/dspy/chapter-preread", response_model=ChapterPreReadOutput)
async def chapter_preread(request: ChapterPreReadRequest):
    """
    Extract concepts from chapter.

    Analyzes chapter text and returns:
    - Key concepts with importance ratings
    - Main arguments with supporting evidence
    - Examples and illustrations
    - Difficulty assessment and prerequisites

    Results are cached based on content hash for fast retrieval.
    """
    try:
        module = get_chapter_preread_module()
        return await module.extract(request)
    except Exception as e:
        print(f"[Error] Chapter pre-read failed: {e}")
        raise HTTPException(
            status_code=500,
            detail=f"Chapter pre-read failed: {str(e)}"
        )


@app.post("/dspy/target-delta", response_model=TargetDeltaOutput)
async def target_delta(request: TargetDeltaRequest):
    """
    Construct personalized learning targets.

    Combines chapter pre-read with user Lattice to generate:
    - Target concepts with importance ratings
    - Target connections between concepts
    - Expected engagement signals
    - Intervention priority ordering
    """
    try:
        module = get_target_delta_module()
        return await module.construct(request)
    except Exception as e:
        print(f"[Error] Target delta construction failed: {e}")
        raise HTTPException(
            status_code=500,
            detail=f"Target delta construction failed: {str(e)}"
        )


@app.post("/dspy/summary", response_model=SummaryOutput)
async def generate_summary(request: SummaryRequest):
    """
    Generate session summary.

    Analyzes session transcript and generates four-section summary:
    - Mirror: What the user did during the session
    - Target Delta: Learning goals vs actuals
    - Lattice Growth: Knowledge graph changes
    - Sketch Updates: Patterns and recommendations
    """
    try:
        module = get_summary_module()
        return await module.generate(request)
    except Exception as e:
        print(f"[Error] Summary generation failed: {e}")
        raise HTTPException(
            status_code=500,
            detail=f"Summary generation failed: {str(e)}"
        )


@app.post("/dspy/lattice-update", response_model=LatticeUpdateOutput)
async def update_lattice(request: LatticeUpdateRequest):
    """
    Update user's Lattice based on interaction.

    Takes an interaction (highlight, question, comment, etc.) and updates
    the user's knowledge Lattice accordingly:
    - Creates new nodes for newly encountered concepts
    - Updates existing node properties based on engagement
    - Returns the full updated Lattice and list of changes
    """
    try:
        service = get_lattice_service()
        return await service.update_lattice(request)
    except Exception as e:
        print(f"[Error] Lattice update failed: {e}")
        raise HTTPException(
            status_code=500,
            detail=f"Lattice update failed: {str(e)}"
        )


# =============================================================================
# VECTOR SEARCH ENDPOINTS (PYR-40)
# =============================================================================

@app.post("/dspy/vector/index", response_model=VectorIndexResponse)
async def vector_index_node(request: VectorIndexRequest):
    """
    Index a Lattice node for vector search.

    Creates an embedding for the node and stores it for similarity search.
    This enables Step 1 of Bayesian Update (ADR-014): "Query Relevant Prior".
    """
    try:
        service = get_vector_search_service()

        # Create a LatticeNode from the request
        from datetime import datetime
        node = LatticeNode(
            id=request.node_id,
            name=request.name,
            confidence_alpha=request.confidence_alpha,
            confidence_beta=request.confidence_beta,
            prior_strength=request.prior_strength,
            evidence_weight=request.evidence_weight,
            generativity=request.generativity,
            last_updated=datetime.utcnow(),
        )

        await service.index_node(request.user_id, node)

        return VectorIndexResponse(
            success=True,
            node_id=request.node_id,
            message="Node indexed successfully",
        )
    except Exception as e:
        print(f"[Error] Vector index failed: {e}")
        raise HTTPException(
            status_code=500,
            detail=f"Vector index failed: {str(e)}"
        )


@app.post("/dspy/vector/search", response_model=VectorSearchResponse)
async def vector_search(request: VectorSearchRequest):
    """
    Search for semantically similar nodes.

    Returns nodes from the user's Lattice that are semantically similar
    to the query text, ranked by similarity score.
    """
    try:
        start_time = time.time()
        service = get_vector_search_service()

        results = await service.search(
            user_id=request.user_id,
            query=request.query,
            top_k=request.top_k,
        )

        latency_ms = int((time.time() - start_time) * 1000)

        return VectorSearchResponse(
            results=[
                VectorSearchResult(
                    node_id=r["node_id"],
                    name=r["name"],
                    score=r["score"],
                    confidence_alpha=r.get("confidence_alpha"),
                    confidence_beta=r.get("confidence_beta"),
                    prior_strength=r.get("prior_strength"),
                    evidence_weight=r.get("evidence_weight"),
                    generativity=r.get("generativity"),
                    last_updated=r.get("last_updated"),
                )
                for r in results
            ],
            query=request.query,
            latency_ms=latency_ms,
        )
    except Exception as e:
        print(f"[Error] Vector search failed: {e}")
        raise HTTPException(
            status_code=500,
            detail=f"Vector search failed: {str(e)}"
        )


@app.post("/dspy/vector/query-prior", response_model=QueryPriorResponse)
async def query_prior(request: QueryPriorRequest):
    """
    Query relevant prior for Bayesian Update (ADR-014 Step 1).

    Returns enriched node data for semantically relevant nodes,
    filtered by minimum similarity threshold. This is the first step
    of the three-step Bayesian update mechanism.
    """
    try:
        start_time = time.time()
        service = get_vector_search_service()

        results = await service.query_relevant_prior(
            user_id=request.user_id,
            query=request.query,
            top_k=request.top_k,
            min_score=request.min_score,
        )

        latency_ms = int((time.time() - start_time) * 1000)

        return QueryPriorResponse(
            results=[
                VectorSearchResult(
                    node_id=r["node_id"],
                    name=r["name"],
                    score=r["score"],
                    confidence_alpha=r.get("confidence_alpha"),
                    confidence_beta=r.get("confidence_beta"),
                    prior_strength=r.get("prior_strength"),
                    evidence_weight=r.get("evidence_weight"),
                    generativity=r.get("generativity"),
                    last_updated=r.get("last_updated"),
                )
                for r in results
            ],
            query=request.query,
            latency_ms=latency_ms,
        )
    except Exception as e:
        print(f"[Error] Query prior failed: {e}")
        raise HTTPException(
            status_code=500,
            detail=f"Query prior failed: {str(e)}"
        )


# =============================================================================
# BAYESIAN UPDATE ENDPOINT (PYR-39)
# =============================================================================

@app.post("/dspy/bayesian-update", response_model=BayesianUpdateResponse)
async def bayesian_update(request: BayesianUpdateRequest, fastapi_request: Request):
    """
    Process a trigger through the full Bayesian update pipeline (ADR-014).

    Three-step process:
    1. Query Relevant Prior (vector search)
    2. LLM Judges Bayesian Update (5 possible outcomes)
    3. Apply to Graph (deterministic operations)

    This is the CORE mechanism for updating user's mental model Lattice.
    """
    try:
        from .core.lattice_database import LatticeDatabase

        # Get Neo4j driver with auto-reconnect
        neo4j_driver = await get_neo4j_driver_with_reconnect(fastapi_request.app)
        if neo4j_driver is None:
            raise HTTPException(
                status_code=503,
                detail="Knowledge graph database unavailable — Neo4j driver failed to reconnect"
            )
        lattice_db = LatticeDatabase(neo4j_driver)

        service = get_bayesian_update_service()

        # Convert trigger to dict
        trigger_dict = {
            "type": request.trigger.type,
            "content": request.trigger.content,
            "chapter_context": request.trigger.chapter_context,
            "location": request.trigger.location,
        }

        result = await service.process_trigger(
            user_id=request.user_id,
            session_id=request.session_id,
            trigger=trigger_dict,
            current_lattice=request.current_lattice,
            shadow_nodes=request.shadow_nodes,
            lattice_db=lattice_db,
        )

        return BayesianUpdateResponse(
            success=result.get("success", False),
            bayesian_update=result.get("bayesian_update"),
            applied_changes=result.get("applied_changes", []),
            shadow_updates=result.get("shadow_updates", []),
            event_id=result.get("event_id"),
            updated_lattice=result.get("updated_lattice", []),
            latency_ms=result.get("latency_ms"),
            error=result.get("error"),
        )
    except Exception as e:
        print(f"[Error] Bayesian update failed: {e}")
        raise HTTPException(
            status_code=500,
            detail=f"Bayesian update failed: {str(e)}"
        )


# =============================================================================
# ADLERIAN TWO-PHASE PRE-READ ENDPOINTS
# Based on Mortimer Adler's "How to Read a Book" methodology
# =============================================================================

@app.post("/dspy/inspectional-read", response_model=InspectionalReadOutput)
async def inspectional_read(request: InspectionalReadRequest):
    """
    Phase 1: Inspectional Reading (Adler's Rules 1-4).

    Performs rapid structural analysis of a chapter:
    - Rule 1: Classify the chapter (kind, subject, genre)
    - Rule 2: State the main thesis with brevity
    - Rule 3: Enumerate major parts (5-10 sections)
    - Rule 4: Define the problem being solved

    The section divisions enable Phase 2 (Analytical Read) to process
    sequentially with evolving Lattice state.

    Uses Claude Sonnet 4.5 for fast structural analysis.
    """
    try:
        module = get_inspectional_read_module()
        return await module.analyze(request)
    except Exception as e:
        print(f"[Error] Inspectional read failed: {e}")
        raise HTTPException(
            status_code=500,
            detail=f"Inspectional read failed: {str(e)}"
        )


@app.post("/dspy/analytical-read", response_model=AnalyticalReadOutput)
async def analytical_read(request: AnalyticalReadRequest, fastapi_request: Request):
    """
    Phase 2: Analytical Reading (Adler's Rules 5-8).

    Processes sections SEQUENTIALLY with evolving Lattice state:
    - Rule 5: Come to terms (identify key terms and meanings)
    - Rule 6: Grasp leading propositions
    - Rule 7: Know the arguments
    - Rule 8: Determine which problems were solved

    CRITICAL: Sections are processed in order, with the Lattice
    evolving after each section (Bayesian updates). This emulates
    how humans read - each section builds on understanding from prior.

    Uses Claude Opus 4.5 for deep reasoning per section.
    """
    try:
        from .core.lattice_database import LatticeDatabase

        module = get_analytical_read_module()

        # Get Neo4j driver with auto-reconnect
        neo4j_driver = await get_neo4j_driver_with_reconnect(fastapi_request.app)
        if neo4j_driver is None:
            raise HTTPException(
                status_code=503,
                detail="Knowledge graph database unavailable — Neo4j driver failed to reconnect"
            )
        lattice_db = LatticeDatabase(neo4j_driver)

        return await module.analyze(request, lattice_db=lattice_db)
    except Exception as e:
        print(f"[Error] Analytical read failed: {e}")
        raise HTTPException(
            status_code=500,
            detail=f"Analytical read failed: {str(e)}"
        )


@app.post("/dspy/analytical-read-section", response_model=AnalyticalReadSectionOutput)
async def analytical_read_section(request: AnalyticalReadSingleSectionRequest, fastapi_request: Request):
    """
    Process a SINGLE section in the Analytical Read phase.

    This endpoint allows PHP to orchestrate section-by-section processing,
    enabling per-section progress updates in the UI. The caller is responsible
    for maintaining the evolving Lattice state between calls.

    Flow:
    1. PHP calls /inspectional-read to get chapter structure
    2. PHP splits text into sections
    3. For each section:
       a. PHP calls this endpoint with current Lattice state
       b. PHP stores results and updates session progress
       c. Frontend can poll to see progress
       d. PHP passes evolved Lattice to next section call

    Uses Claude Opus 4.5 for deep reasoning.
    """
    try:
        from .core.lattice_database import LatticeDatabase

        module = get_analytical_read_module()

        # Get Neo4j driver with auto-reconnect
        neo4j_driver = await get_neo4j_driver_with_reconnect(fastapi_request.app)
        if neo4j_driver is None:
            raise HTTPException(
                status_code=503,
                detail="Knowledge graph database unavailable — Neo4j driver failed to reconnect"
            )
        lattice_db = LatticeDatabase(neo4j_driver)

        return await module.analyze_single_section(
            request.session_id,
            request.chapter_id,
            request.inspectional_output,
            request.section,
            request.current_lattice,
            request.user_objective,
            request.user_sketch,
            lattice_db=lattice_db,
        )
    except Exception as e:
        print(f"[Error] Analytical read section failed: {e}")
        raise HTTPException(
            status_code=500,
            detail=f"Analytical read section failed: {str(e)}"
        )


@app.post("/dspy/adlerian-preread", response_model=AdlerianPreReadOutput)
async def adlerian_preread(request: AdlerianPreReadRequest, fastapi_request: Request):
    """
    Combined Adlerian Pre-Read (both phases).

    Runs the full two-phase Adlerian reading methodology:
    1. Phase 1 (Inspectional): Structural analysis with Sonnet
    2. Phase 2 (Analytical): Section-by-section analysis with Opus

    This is the preferred entry point for complete chapter analysis
    with Lattice evolution.

    The output includes:
    - Inspectional read results (classification, thesis, structure, problem)
    - Analytical read results (section analyses, concepts, arguments)
    - Final evolved Lattice after processing all sections
    - Lattice evolution trace for observability
    """
    try:
        from .core.lattice_database import LatticeDatabase

        # Phase 1: Inspectional Read
        inspectional_module = get_inspectional_read_module()
        inspectional_request = InspectionalReadRequest(
            chapter_id=request.chapter_id,
            chapter_title=request.chapter_title,
            chapter_text=request.chapter_text,
            book_context=request.book_context,
        )
        inspectional_output = await inspectional_module.analyze(inspectional_request)

        # Split chapter text into sections based on inspectional output
        sections = _split_chapter_into_sections(
            request.chapter_text,
            inspectional_output.chapter_structure,
        )

        # Get Neo4j driver with auto-reconnect
        neo4j_driver = await get_neo4j_driver_with_reconnect(fastapi_request.app)
        if neo4j_driver is None:
            raise HTTPException(
                status_code=503,
                detail="Knowledge graph database unavailable — Neo4j driver failed to reconnect"
            )
        lattice_db = LatticeDatabase(neo4j_driver)

        # Phase 2: Analytical Read (sequential with evolving Lattice)
        analytical_module = get_analytical_read_module()
        analytical_request = AnalyticalReadRequest(
            session_id=request.session_id,
            chapter_id=request.chapter_id,
            inspectional_output=inspectional_output,
            sections=sections,
            user_lattice=request.user_lattice,
            user_objective=request.user_objective,
            user_sketch=request.user_sketch,
        )
        analytical_output = await analytical_module.analyze(analytical_request, lattice_db=lattice_db)

        # Calculate total latency
        total_latency_ms = inspectional_output.latency_ms + analytical_output.total_latency_ms

        return AdlerianPreReadOutput(
            chapter_id=request.chapter_id,
            inspectional=inspectional_output,
            analytical=analytical_output,
            total_latency_ms=total_latency_ms,
        )
    except Exception as e:
        print(f"[Error] Adlerian pre-read failed: {e}")
        raise HTTPException(
            status_code=500,
            detail=f"Adlerian pre-read failed: {str(e)}"
        )


def _split_chapter_into_sections(
    chapter_text: str,
    chapter_structure,
) -> list:
    """
    Split chapter text into sections based on inspectional output.

    Uses the start_marker from each section to find section boundaries.
    Falls back to even division if markers are not found.
    """
    from .schemas import AnalyticalReadSectionInput

    sections = []
    text = chapter_text
    structure_sections = chapter_structure.sections

    for i, section_info in enumerate(structure_sections):
        start_marker = section_info.start_marker
        section_title = section_info.title

        # Find where this section starts
        start_idx = 0
        if start_marker and start_marker in text:
            start_idx = text.find(start_marker)

        # Find where next section starts (or end of text)
        end_idx = len(text)
        if i + 1 < len(structure_sections):
            next_marker = structure_sections[i + 1].start_marker
            if next_marker and next_marker in text[start_idx + 1:]:
                end_idx = text.find(next_marker, start_idx + 1)

        # Extract section text
        section_text = text[start_idx:end_idx].strip()

        # Fallback: if section is too short, use even division
        if len(section_text) < 100 and len(text) > 1000:
            # Even division fallback
            chunk_size = len(text) // len(structure_sections)
            start_idx = i * chunk_size
            end_idx = (i + 1) * chunk_size if i + 1 < len(structure_sections) else len(text)
            section_text = text[start_idx:end_idx].strip()

        sections.append(AnalyticalReadSectionInput(
            section_number=section_info.section_number,
            section_text=section_text,
            section_title=section_title,
        ))

    return sections


# =============================================================================
# ERROR HANDLERS
# =============================================================================

@app.exception_handler(HTTPException)
async def http_exception_handler(request: Request, exc: HTTPException):
    """Handle HTTP exceptions with proper error format."""
    return JSONResponse(
        status_code=exc.status_code,
        content={
            "error": {
                "code": f"HTTP_{exc.status_code}",
                "message": exc.detail,
            }
        },
    )


@app.exception_handler(Exception)
async def general_exception_handler(request: Request, exc: Exception):
    """Handle unexpected exceptions."""
    print(f"[Error] Unexpected exception: {exc}")
    # Capture in Sentry with request context
    if _sentry_available:
        sentry_sdk.capture_exception(exc)
    return JSONResponse(
        status_code=500,
        content={
            "error": {
                "code": "INTERNAL_ERROR",
                "message": "An unexpected error occurred",
            }
        },
    )


# =============================================================================
# MAIN
# =============================================================================

if __name__ == "__main__":
    import uvicorn

    uvicorn.run(
        "app.main:app",
        host=config.host,
        port=config.port,
        reload=config.debug,
    )
