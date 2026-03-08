"""
Lattice Service - Business logic for Lattice and Shadow Graph operations.

This service provides the high-level interface for managing the user's
mental model (Lattice) and Pyri's predictions (Shadow Graph).

Architecture Note:
The implementation plan referenced Graphiti for bi-temporal versioning,
but ADR-010 doesn't exist and Graphiti is not installed. This service
uses direct Neo4j operations with the same interface, allowing Graphiti
to be added later without API changes.

UUID Ownership:
- This service is the sole system of record for UUID generation
- UUIDs are deterministically generated from (user_id + canonical_name)
- DSPy sends canonical_name only, never UUIDs
"""

from typing import List, Dict, Any, Optional, Tuple
from datetime import datetime
import asyncio
from neo4j import AsyncDriver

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
    ShadowGraphRequest,
    DeltaReportResponse,
    LatticeEvolutionStep,
    LatticeEvolutionHistory,
    generate_lattice_node_uuid,
    generate_shadow_target_uuid,
)
from app.core.logging_config import get_logger

logger = get_logger(__name__)


class LatticeService:
    """
    Business logic for Lattice and Shadow Graph operations.

    This class orchestrates operations across the database layer and
    provides the interface that DSPy and PHP clients use.
    """

    def __init__(self, driver: AsyncDriver):
        """
        Initialize with a Neo4j driver.

        Args:
            driver: AsyncDriver from Neo4jConnectionManager
        """
        self.db = LatticeDatabase(driver)
        self.max_retries = 3
        self.retry_delay = 1.0

    # ==========================================================================
    # Initialization
    # ==========================================================================

    async def initialize(self) -> None:
        """
        Initialize the service (create indexes, etc.).

        Call this once on startup.
        """
        await self.db.ensure_lattice_indexes()
        logger.info("LatticeService initialized")

    # ==========================================================================
    # Lattice Operations
    # ==========================================================================

    async def get_user_lattice(self, user_id: str) -> LatticeResponse:
        """
        Get the complete lattice for a user.
        """
        nodes = await self.db.get_user_lattice(user_id)
        return LatticeResponse(
            user_id=user_id,
            nodes=nodes,
            total_count=len(nodes),
            as_of=datetime.utcnow()
        )

    async def get_lattice_node(
        self,
        user_id: str,
        canonical_name: str
    ) -> Optional[LatticeNode]:
        """
        Get a specific lattice node by canonical name.
        """
        return await self.db.get_lattice_node(user_id, canonical_name)

    async def update_lattice_from_section(
        self,
        user_id: str,
        session_id: str,
        section_number: int,
        section_title: str,
        updates: List[LatticeUpdate]
    ) -> LatticeUpdateResponse:
        """
        Update lattice nodes from a section analysis.

        This is the primary method called by DSPy after processing each section.
        It:
        1. Creates/updates lattice nodes
        2. Creates audit trail (episode) - future Graphiti integration
        3. Updates TARGETS relationships if shadow targets exist

        Args:
            user_id: User who owns the lattice
            session_id: Reading session ID
            section_number: Section number in analytical read
            section_title: Title of the section
            updates: List of LatticeUpdate objects from DSPy

        Returns:
            LatticeUpdateResponse with succeeded/failed node UUIDs
        """
        # Retry wrapper for resilience
        succeeded = []
        failed = []

        for update in updates:
            success = await self._upsert_node_with_retry(
                user_id=user_id,
                update=update,
                session_id=session_id,
                section_number=section_number
            )

            uuid = generate_lattice_node_uuid(user_id, update.canonical_name)
            if success:
                succeeded.append(uuid)
            else:
                failed.append({
                    "uuid": uuid,
                    "canonical_name": update.canonical_name,
                    "error": "max_retries_exceeded"
                })

        # Update TARGETS relationships
        try:
            await self.db.update_targets_relationships_for_session(
                user_id, session_id
            )
        except Exception as e:
            logger.warning(f"Failed to update TARGETS relationships: {e}")

        # Record failures for reconciliation (deadletter queue)
        if failed:
            await self._record_failed_writes(session_id, failed)

        return LatticeUpdateResponse(
            succeeded=succeeded,
            failed=failed,
            episode_id=None  # Will be set when Graphiti is integrated
        )

    async def _upsert_node_with_retry(
        self,
        user_id: str,
        update: LatticeUpdate,
        session_id: str,
        section_number: int
    ) -> bool:
        """
        Upsert a single lattice node with retry logic.
        """
        for attempt in range(self.max_retries):
            try:
                await self.db.upsert_lattice_node(
                    user_id=user_id,
                    update=update,
                    session_id=session_id,
                    section_number=section_number
                )
                return True
            except Exception as e:
                logger.warning(
                    f"Lattice node upsert attempt {attempt + 1} failed for "
                    f"{update.canonical_name}: {e}"
                )
                if attempt < self.max_retries - 1:
                    await asyncio.sleep(self.retry_delay * (attempt + 1))

        return False

    async def _record_failed_writes(
        self,
        session_id: str,
        failures: List[Dict[str, Any]]
    ) -> None:
        """
        Record failed writes for later reconciliation.

        This is a placeholder for the deadletter queue implementation.
        The actual MySQL table will be created by the Phinx migration.
        """
        logger.error(
            f"Lattice write failures for session {session_id}: "
            f"{len(failures)} nodes failed"
        )
        # TODO: Insert into journey2_lattice_write_failures table
        # This requires MySQL access from the Persona service

    async def delete_user_lattice(self, user_id: str) -> int:
        """
        Delete all lattice nodes for a user.

        Returns count of deleted nodes.
        """
        return await self.db.delete_user_lattice(user_id)

    # ==========================================================================
    # Shadow Graph Operations
    # ==========================================================================

    async def create_shadow_graph(
        self,
        user_id: str,
        request: ShadowGraphRequest
    ) -> ShadowGraphResponse:
        """
        Create shadow graph targets from analytical read output.

        This method:
        1. Supersedes any existing active targets for the same concepts
        2. Creates new shadow target nodes
        3. Creates TARGETS relationships to existing lattice nodes

        Args:
            user_id: User ID
            request: ShadowGraphRequest with session_id, chapter_id, targets

        Returns:
            ShadowGraphResponse with created targets
        """
        # Supersede old active targets for the same concepts
        for target in request.targets:
            await self.db.supersede_shadow_targets(
                user_id, request.session_id, target.canonical_name
            )

        # Create new targets
        await self.db.create_shadow_targets_batch(
            user_id=user_id,
            session_id=request.session_id,
            targets=request.targets
        )

        # Update TARGETS relationships
        await self.db.update_targets_relationships_for_session(
            user_id, request.session_id
        )

        # Fetch and return created targets
        targets = await self.db.get_shadow_graph(user_id, request.session_id)

        return ShadowGraphResponse(
            user_id=user_id,
            session_id=request.session_id,
            targets=targets,
            total_count=len(targets)
        )

    async def get_shadow_graph(
        self,
        user_id: str,
        session_id: str,
        status: Optional[str] = None
    ) -> ShadowGraphResponse:
        """
        Get shadow graph targets for a session.
        """
        targets = await self.db.get_shadow_graph(user_id, session_id, status)

        return ShadowGraphResponse(
            user_id=user_id,
            session_id=session_id,
            targets=targets,
            total_count=len(targets)
        )

    async def achieve_target(self, target_uuid: str) -> Optional[PyriTarget]:
        """
        Mark a shadow target as achieved.
        """
        return await self.db.achieve_shadow_target(target_uuid)

    async def delete_session_shadow_graph(
        self,
        user_id: str,
        session_id: str
    ) -> int:
        """
        Delete all shadow graph nodes for a session.

        Returns count of deleted nodes.
        """
        return await self.db.delete_session_shadow_graph(user_id, session_id)

    # ==========================================================================
    # Delta Analysis
    # ==========================================================================

    async def get_delta_report(
        self,
        user_id: str,
        session_id: str
    ) -> DeltaReportResponse:
        """
        Get a complete delta report for a session.

        Returns:
        - All TARGETS relationships with deltas
        - Summary counts by status (gap, achieved, exceeded)
        - New concepts (targets with no corresponding lattice node)
        """
        return await self.db.get_delta_report(user_id, session_id)

    async def get_gaps(
        self,
        user_id: str,
        session_id: str
    ) -> List[Dict[str, Any]]:
        """
        Get concepts where user has significant gaps.

        Returns targets with link_status='gap' and detailed delta information.
        """
        return await self.db.get_gaps(user_id, session_id)

    # ==========================================================================
    # Evolution Tracking
    # ==========================================================================

    async def get_lattice_evolution(
        self,
        user_id: str,
        canonical_name: str
    ) -> List[Dict[str, Any]]:
        """
        Get the evolution history of a concept.

        Note: Full bi-temporal tracking requires Graphiti integration.
        Currently returns the current state only.
        """
        return await self.db.get_lattice_evolution(user_id, canonical_name)

    async def track_section_evolution(
        self,
        user_id: str,
        session_id: str,
        section_number: int,
        updates: List[LatticeUpdate],
        nodes_before: int,
        nodes_after: int,
        bayesian_reasoning: str
    ) -> LatticeEvolutionStep:
        """
        Track how the lattice evolved during one section.

        This creates an evolution step record for debugging and explanation.

        Args:
            user_id: User ID
            session_id: Reading session ID
            section_number: Section number
            updates: The updates that were applied
            nodes_before: Node count before this section
            nodes_after: Node count after this section
            bayesian_reasoning: Explanation of why updates were made

        Returns:
            LatticeEvolutionStep
        """
        # Determine which nodes were created vs updated
        nodes_created = []
        nodes_updated = []

        for update in updates:
            uuid = generate_lattice_node_uuid(user_id, update.canonical_name)
            # Check if node existed before
            existing = await self.db.get_lattice_node_by_uuid(uuid)
            if existing and existing.created_at != existing.updated_at:
                nodes_updated.append(update.canonical_name)
            else:
                nodes_created.append(update.canonical_name)

        return LatticeEvolutionStep(
            section_number=section_number,
            nodes_before=nodes_before,
            nodes_after=nodes_after,
            nodes_created=nodes_created,
            nodes_updated=nodes_updated,
            bayesian_reasoning=bayesian_reasoning
        )


# =============================================================================
# Singleton Pattern (following existing persona services)
# =============================================================================

_lattice_service: Optional[LatticeService] = None


async def get_lattice_service(driver: AsyncDriver) -> LatticeService:
    """
    Get or create the LatticeService singleton.
    """
    global _lattice_service
    if _lattice_service is None:
        _lattice_service = LatticeService(driver)
        await _lattice_service.initialize()
    return _lattice_service


def reset_lattice_service() -> None:
    """
    Reset the singleton (for testing).
    """
    global _lattice_service
    _lattice_service = None
