"""
Lattice Graph API Endpoints.

Provides REST endpoints for the Lattice (user's mental model) and
Shadow Graph (Pyri's predicted targets) system.

Endpoints:
- GET  /users/{user_id}/lattice              - Get user's current lattice
- GET  /users/{user_id}/lattice/{name}       - Get specific lattice node
- POST /users/{user_id}/lattice/update       - Update lattice nodes
- GET  /users/{user_id}/shadow-graph         - Get shadow graph for session
- POST /users/{user_id}/shadow-graph         - Create shadow graph targets
- POST /users/{user_id}/shadow-graph/achieve - Mark target as achieved
- GET  /users/{user_id}/delta-report         - Get delta analysis
- GET  /users/{user_id}/gaps                 - Get concepts with gaps
- DELETE /users/{user_id}/lattice            - Delete user's lattice (admin)
"""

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


# =============================================================================
# Health Check
# =============================================================================

@router.get("/health", response_model=LatticeServiceHealth)
async def lattice_health_check(
    lattice_db: LatticeDbDep
):
    """
    Health check for the Lattice service.
    """
    try:
        # Test Neo4j connection
        async with lattice_db.driver.session() as session:
            await session.run("RETURN 1")

        return LatticeServiceHealth(
            status="healthy",
            neo4j_connected=True,
            graphiti_initialized=False,  # Will be true when Graphiti is integrated
            message="Lattice service is operational"
        )
    except Exception as e:
        logger.error(f"Lattice health check failed: {e}")
        return LatticeServiceHealth(
            status="unhealthy",
            neo4j_connected=False,
            graphiti_initialized=False,
            message=str(e)
        )


# =============================================================================
# Lattice Endpoints
# =============================================================================

@router.get("/users/{user_id}/lattice", response_model=LatticeResponse)
async def get_user_lattice(
    user_id: UserIdDep,
    lattice_db: LatticeDbDep
):
    """
    Get all current lattice nodes for a user.

    Returns the user's complete mental model graph.
    """
    try:
        nodes = await lattice_db.get_user_lattice(user_id)

        return LatticeResponse(
            user_id=user_id,
            nodes=nodes,
            total_count=len(nodes),
            as_of=datetime.utcnow()
        )
    except Exception as e:
        logger.error(f"Failed to get lattice for user {user_id}: {e}")
        raise HTTPException(status_code=500, detail=str(e))


@router.get("/users/{user_id}/lattice/graph")
async def get_user_lattice_graph(
    user_id: UserIdDep,
    lattice_db: LatticeDbDep
):
    """
    Get user's lattice graph with both nodes and edges.
    Used by the Knowledge Graph UI.
    """
    try:
        nodes = await lattice_db.get_user_lattice(user_id)
        edges = await lattice_db.get_user_edges(user_id, include_shadow=True)

        # Derive topics from node_type (lattice nodes only for topic counts)
        type_counts = {}
        for node in nodes:
            nt = getattr(node, 'node_type', 'fact') or 'fact'
            type_counts[nt] = type_counts.get(nt, 0) + 1

        topics = [
            {"id": f"type_{nt}", "name": nt.title(), "type": nt, "count": count}
            for nt, count in sorted(type_counts.items(), key=lambda x: -x[1])
        ]

        return {
            "user_id": user_id,
            "nodes": [n.dict() for n in nodes],
            "edges": edges,
            "topics": topics,
            "total_count": len(nodes),
            "as_of": datetime.utcnow().isoformat()
        }
    except Exception as e:
        logger.error(f"Failed to get lattice graph for user {user_id}: {e}")
        raise HTTPException(status_code=500, detail=str(e))


@router.get("/users/{user_id}/lattice/query", response_model=LatticeResponse)
async def query_lattice(
    user_id: UserIdDep,
    lattice_db: LatticeDbDep,
    query: Optional[str] = Query(None, description="Semantic search query"),
    min_confidence: Optional[float] = Query(None, ge=0.0, le=1.0),
    session_id: Optional[str] = Query(None),
    limit: int = Query(50, ge=1, le=500)
):
    """
    Query lattice nodes with filters.

    Note: Semantic search requires Graphiti integration.
    Currently supports filtering by session and confidence.
    """
    try:
        # For now, get all nodes and filter in Python
        # Full semantic search requires Graphiti
        nodes = await lattice_db.get_user_lattice(user_id)

        # Apply filters
        if min_confidence is not None:
            nodes = [n for n in nodes if n.confidence >= min_confidence]

        if session_id is not None:
            nodes = [n for n in nodes if n.source_session_id == session_id]

        # Apply limit
        nodes = nodes[:limit]

        return LatticeResponse(
            user_id=user_id,
            nodes=nodes,
            total_count=len(nodes),
            as_of=datetime.utcnow()
        )
    except Exception as e:
        logger.error(f"Failed to query lattice for user {user_id}: {e}")
        raise HTTPException(status_code=500, detail=str(e))


@router.get("/users/{user_id}/lattice/{canonical_name}", response_model=LatticeNode)
async def get_lattice_node(
    user_id: UserIdDep,
    lattice_db: LatticeDbDep,
    canonical_name: str = Path(..., description="Canonical concept name")
):
    """
    Get a specific lattice node by canonical name.
    """
    try:
        node = await lattice_db.get_lattice_node(user_id, canonical_name)

        if not node:
            raise HTTPException(
                status_code=404,
                detail=f"Lattice node '{canonical_name}' not found for user {user_id}"
            )

        return node
    except HTTPException:
        raise
    except Exception as e:
        logger.error(f"Failed to get lattice node {canonical_name} for user {user_id}: {e}")
        raise HTTPException(status_code=500, detail=str(e))


@router.post("/users/{user_id}/lattice/update", response_model=LatticeUpdateResponse)
async def update_lattice(
    request: LatticeUpdateRequest,
    user_id: UserIdDep,
    lattice_db: LatticeDbDep
):
    """
    Update lattice nodes from a section analysis.

    This is the primary endpoint called by DSPy after processing each section.
    UUIDs are generated by the Lattice Service from (user_id + canonical_name).
    """
    try:
        succeeded, failed = await lattice_db.upsert_lattice_nodes_batch(
            user_id=user_id,
            updates=request.updates,
            session_id=request.session_id,
            section_number=request.section_number
        )

        # Update TARGETS relationships for concepts that have shadow targets
        for update in request.updates:
            if update.target_canonical_name:
                # This will be fully implemented with Graphiti
                pass

        response = LatticeUpdateResponse(
            succeeded=succeeded,
            failed=failed,
            episode_id=None  # Will be set when Graphiti is integrated
        )

        if failed:
            logger.warning(
                f"Lattice update for user {user_id} session {request.session_id}: "
                f"{len(succeeded)} succeeded, {len(failed)} failed"
            )
        else:
            logger.info(
                f"Lattice update for user {user_id} session {request.session_id}: "
                f"{len(succeeded)} nodes updated"
            )

        return response
    except Exception as e:
        logger.error(f"Failed to update lattice for user {user_id}: {e}")
        raise HTTPException(status_code=500, detail=str(e))


@router.delete("/users/{user_id}/lattice", status_code=200)
async def delete_user_lattice(
    user_id: UserIdDep,
    lattice_db: LatticeDbDep
):
    """
    Delete all lattice nodes for a user.

    Admin endpoint for cleanup/testing.
    """
    try:
        count = await lattice_db.delete_user_lattice(user_id)
        return {"message": f"Deleted {count} lattice nodes for user {user_id}"}
    except Exception as e:
        logger.error(f"Failed to delete lattice for user {user_id}: {e}")
        raise HTTPException(status_code=500, detail=str(e))


# =============================================================================
# Shadow Graph Endpoints
# =============================================================================

@router.get("/users/{user_id}/shadow-graph", response_model=ShadowGraphResponse)
async def get_shadow_graph(
    user_id: UserIdDep,
    lattice_db: LatticeDbDep,
    session_id: str = Query(..., description="Reading session ID"),
    status: Optional[str] = Query(None, description="Filter by status: active, achieved, superseded")
):
    """
    Get shadow graph targets for a reading session.
    """
    try:
        targets = await lattice_db.get_shadow_graph(user_id, session_id, status)

        return ShadowGraphResponse(
            user_id=user_id,
            session_id=session_id,
            targets=targets,
            total_count=len(targets)
        )
    except Exception as e:
        logger.error(f"Failed to get shadow graph for user {user_id} session {session_id}: {e}")
        raise HTTPException(status_code=500, detail=str(e))


@router.post("/users/{user_id}/shadow-graph", response_model=ShadowGraphResponse)
async def create_shadow_graph(
    request: ShadowGraphRequest,
    user_id: UserIdDep,
    lattice_db: LatticeDbDep
):
    """
    Create shadow graph targets from analytical read output.

    This endpoint creates predictions of what the user should learn.
    """
    try:
        # Supersede old active targets for the same concepts
        for target in request.targets:
            await lattice_db.supersede_shadow_targets(
                user_id, request.session_id, target.canonical_name
            )

        # Create new targets
        uuids = await lattice_db.create_shadow_targets_batch(
            user_id=user_id,
            session_id=request.session_id,
            chapter_id=request.chapter_id,
            targets=request.targets
        )

        # Update TARGETS relationships
        await lattice_db.update_targets_relationships_for_session(
            user_id, request.session_id
        )

        # Fetch created targets
        targets = await lattice_db.get_shadow_graph(user_id, request.session_id)

        return ShadowGraphResponse(
            user_id=user_id,
            session_id=request.session_id,
            targets=targets,
            total_count=len(targets)
        )
    except Exception as e:
        logger.error(f"Failed to create shadow graph for user {user_id}: {e}")
        raise HTTPException(status_code=500, detail=str(e))


@router.post("/users/{user_id}/shadow-graph/achieve", response_model=AchieveTargetResponse)
async def achieve_shadow_target(
    request: AchieveTargetRequest,
    user_id: UserIdDep,
    lattice_db: LatticeDbDep
):
    """
    Mark a shadow target as achieved.

    Called when user demonstrates understanding that meets or exceeds the target.
    """
    try:
        target = await lattice_db.achieve_shadow_target(request.target_uuid)

        if not target:
            raise HTTPException(
                status_code=404,
                detail=f"Active target {request.target_uuid} not found"
            )

        return AchieveTargetResponse(
            target=target,
            updated_relationship=None  # Will include when relationship exists
        )
    except HTTPException:
        raise
    except Exception as e:
        logger.error(f"Failed to achieve target {request.target_uuid}: {e}")
        raise HTTPException(status_code=500, detail=str(e))


@router.delete("/users/{user_id}/shadow-graph", status_code=200)
async def delete_session_shadow_graph(
    user_id: UserIdDep,
    lattice_db: LatticeDbDep,
    session_id: str = Query(..., description="Reading session ID")
):
    """
    Delete all shadow graph nodes for a session.

    Admin endpoint for cleanup/testing.
    """
    try:
        count = await lattice_db.delete_session_shadow_graph(user_id, session_id)
        return {"message": f"Deleted {count} shadow targets for session {session_id}"}
    except Exception as e:
        logger.error(f"Failed to delete shadow graph for session {session_id}: {e}")
        raise HTTPException(status_code=500, detail=str(e))


# =============================================================================
# Delta Analysis Endpoints
# =============================================================================

@router.get("/users/{user_id}/delta-report", response_model=DeltaReportResponse)
async def get_delta_report(
    user_id: UserIdDep,
    lattice_db: LatticeDbDep,
    session_id: str = Query(..., description="Reading session ID")
):
    """
    Get a complete delta report for a session.

    Shows the gap between predicted understanding (shadow graph)
    and actual understanding (lattice).
    """
    try:
        report = await lattice_db.get_delta_report(user_id, session_id)
        return report
    except Exception as e:
        logger.error(f"Failed to get delta report for user {user_id} session {session_id}: {e}")
        raise HTTPException(status_code=500, detail=str(e))


@router.get("/users/{user_id}/gaps", response_model=GapsResponse)
async def get_gaps(
    user_id: UserIdDep,
    lattice_db: LatticeDbDep,
    session_id: str = Query(..., description="Reading session ID")
):
    """
    Get concepts where user has significant gaps.

    Returns targets with relationship_status='gap' and detailed delta information.
    Useful for generating "what should I focus on?" recommendations.
    """
    try:
        return await lattice_db.get_gaps(user_id, session_id)
    except Exception as e:
        logger.error(f"Failed to get gaps for user {user_id} session {session_id}: {e}")
        raise HTTPException(status_code=500, detail=str(e))


# =============================================================================
# Evolution Tracking (Debug)
# =============================================================================

@router.get("/users/{user_id}/lattice/{canonical_name}/evolution")
async def get_lattice_evolution(
    user_id: UserIdDep,
    lattice_db: LatticeDbDep,
    canonical_name: str = Path(..., description="Canonical concept name")
):
    """
    Get the evolution history of a concept.

    Shows how the user's understanding changed over time.
    Note: Full bi-temporal tracking requires Graphiti integration.
    """
    try:
        evolution = await lattice_db.get_lattice_evolution(user_id, canonical_name)

        if not evolution:
            raise HTTPException(
                status_code=404,
                detail=f"No evolution history for '{canonical_name}'"
            )

        return {
            "user_id": user_id,
            "canonical_name": canonical_name,
            "states": evolution
        }
    except HTTPException:
        raise
    except Exception as e:
        logger.error(f"Failed to get evolution for {canonical_name}: {e}")
        raise HTTPException(status_code=500, detail=str(e))
