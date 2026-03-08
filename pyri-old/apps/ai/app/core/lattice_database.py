"""
Lattice Database Operations for Neo4j.

This module provides Neo4j operations for the Lattice (user's mental model)
and Shadow Graph (Pyri's predicted targets) system.

UUID Ownership:
- Lattice Service is the sole system of record for UUID generation
- UUIDs are deterministically generated from (user_id + canonical_name)
- DSPy sends canonical_name only, never UUIDs
"""

from typing import List, Dict, Any, Optional, Tuple
from datetime import datetime
import asyncio
from neo4j import AsyncDriver
from app.core.openai_client import get_openai_client

from app.models.lattice_schema import (
    LatticeNode,
    LatticeEdge,
    GraphDelta,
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
    generate_edge_uuid,
)
from app.core.logging_config import get_logger

logger = get_logger(__name__)


# Delta scoring weights (sum to 1.0)
DELTA_WEIGHTS = {
    'confidence': 0.30,       # alpha/(alpha+beta) — most informative single measure
    'evidence_weight': 0.25,  # diversity of evidence
    'generativity': 0.25,     # can produce novel instances
    'prior_strength': 0.20,   # resistance to updating
}

# Thresholds for relationship_status
GAP_THRESHOLD = 0.15       # Weighted delta > 0.15 = gap
EXCEEDED_THRESHOLD = -0.10  # Weighted delta < -0.10 = exceeded


class LatticeDatabase:
    """
    Neo4j operations for Lattice and Shadow Graph.

    This class provides CRUD operations for Lattice nodes, Shadow Graph nodes,
    and TARGETS relationships.
    """

    def __init__(self, driver: AsyncDriver):
        """
        Initialize with an existing Neo4j driver.

        Args:
            driver: AsyncDriver from Neo4jConnectionManager
        """
        self.driver = driver
        self.max_retries = 3
        self.retry_delay = 1.0

    # ==========================================================================
    # Initialization / Indexes
    # ==========================================================================

    async def ensure_lattice_indexes(self) -> None:
        """
        Create domain-specific indexes for Lattice queries.

        Should be called once on startup.
        """
        indexes = [
            # User scoping
            "CREATE INDEX IF NOT EXISTS FOR (n:user_lattice) ON (n.user_id)",
            "CREATE INDEX IF NOT EXISTS FOR (n:user_lattice) ON (n.user_id, n.canonical_name)",
            "CREATE INDEX IF NOT EXISTS FOR (n:user_lattice) ON (n.uuid)",

            # Session-scoped queries
            "CREATE INDEX IF NOT EXISTS FOR (n:user_lattice) ON (n.source_session_id)",

            # Shadow graph: active targets for delta queries
            "CREATE INDEX IF NOT EXISTS FOR (n:pyri_target) ON (n.user_id)",
            "CREATE INDEX IF NOT EXISTS FOR (n:pyri_target) ON (n.user_id, n.status)",
            "CREATE INDEX IF NOT EXISTS FOR (n:pyri_target) ON (n.user_id, n.session_id)",
            "CREATE INDEX IF NOT EXISTS FOR (n:pyri_target) ON (n.uuid)",

            # Concept edges
            "CREATE INDEX IF NOT EXISTS FOR ()-[r:CONCEPT_EDGE]-() ON (r.uuid)",
            "CREATE INDEX IF NOT EXISTS FOR ()-[r:CONCEPT_EDGE]-() ON (r.type)",
            "CREATE INDEX IF NOT EXISTS FOR ()-[r:CONCEPT_EDGE]-() ON (r.source_session_id)",

            # Full-text search for lattice_search tool
            "CREATE FULLTEXT INDEX lattice_fulltext IF NOT EXISTS FOR (n:user_lattice) ON EACH [n.canonical_name, n.display_name, n.description]",

            # Vector search for semantic lattice search
            "CREATE VECTOR INDEX lattice_vector IF NOT EXISTS FOR (n:user_lattice) ON (n.embedding) OPTIONS {indexConfig: {`vector.dimensions`: 1536, `vector.similarity_function`: 'cosine'}}",
        ]

        async with self.driver.session() as session:
            for index_query in indexes:
                try:
                    await session.run(index_query)
                except Exception as e:
                    # Index might already exist or syntax varies by Neo4j version
                    logger.debug(f"Index creation result: {e}")

        logger.info("Lattice indexes ensured")

    # ==========================================================================
    # Lattice Node CRUD
    # ==========================================================================

    async def get_user_lattice(self, user_id: str) -> List[LatticeNode]:
        """
        Get all current lattice nodes for a user.
        Only matches user_lattice nodes (not pyri_target).
        """
        query = """
        MATCH (n:user_lattice)
        WHERE n.user_id = $user_id
        RETURN n {
            .uuid,
            .user_id,
            .canonical_name,
            .display_name,
            .source_session_id,
            .source_section,
            .update_reason,
            .created_at,
            .updated_at,
            .node_type,
            .description,
            .exposure_count,
            .confidence_alpha,
            .confidence_beta,
            .prior_strength,
            .evidence_weight,
            .generativity
        } as node
        ORDER BY n.canonical_name
        """

        nodes = []
        async with self.driver.session() as session:
            result = await session.run(query, user_id=user_id)
            async for record in result:
                node_data = record["node"]
                nodes.append(LatticeNode(**node_data))

        return nodes

    async def get_user_edges(self, user_id: str, include_shadow: bool = False) -> list:
        """
        Get all edges between nodes for a user.
        If include_shadow=True, also returns edges between pyri_target nodes.
        Returns list of dicts with source, target, type, strength, confidence, layer.
        """
        query = """
        MATCH (a:user_lattice)-[r:CONCEPT_EDGE]->(b:user_lattice)
        WHERE a.user_id = $user_id AND b.user_id = $user_id
        RETURN {
            source: a.canonical_name,
            target: b.canonical_name,
            type: r.type,
            strength: r.strength,
            confidence: r.confidence,
            layer: 'lattice'
        } as edge
        """

        edges = []
        async with self.driver.session() as session:
            result = await session.run(query, user_id=user_id)
            async for record in result:
                edges.append(record["edge"])

        if include_shadow:
            shadow_query = """
            MATCH (a:pyri_target)-[r:CONCEPT_EDGE]->(b:pyri_target)
            WHERE a.user_id = $user_id AND b.user_id = $user_id
            RETURN {
                source: a.canonical_name,
                target: b.canonical_name,
                type: r.type,
                strength: r.strength,
                confidence: r.confidence,
                layer: 'shadow'
            } as edge
            """
            async with self.driver.session() as session:
                result = await session.run(shadow_query, user_id=user_id)
                async for record in result:
                    edges.append(record["edge"])

        return edges

    async def get_lattice_node(self, user_id: str, canonical_name: str) -> Optional[LatticeNode]:
        """
        Get a specific lattice node by canonical name.
        """
        uuid = generate_lattice_node_uuid(user_id, canonical_name)

        query = """
        MATCH (n:user_lattice {uuid: $uuid, user_id: $user_id})
        RETURN n {
            .uuid,
            .user_id,
            .canonical_name,
            .display_name,
            .source_session_id,
            .source_section,
            .update_reason,
            .created_at,
            .updated_at,
            .node_type,
            .description,
            .exposure_count,
            .confidence_alpha,
            .confidence_beta,
            .prior_strength,
            .evidence_weight,
            .generativity
        } as node
        """

        async with self.driver.session() as session:
            result = await session.run(query, uuid=uuid, user_id=user_id)
            record = await result.single()
            if record:
                return LatticeNode(**record["node"])
            return None

    async def get_lattice_node_by_uuid(self, uuid: str) -> Optional[LatticeNode]:
        """
        Get a specific lattice node by UUID.
        """
        query = """
        MATCH (n:user_lattice {uuid: $uuid})
        RETURN n {
            .uuid,
            .user_id,
            .canonical_name,
            .display_name,
            .source_session_id,
            .source_section,
            .update_reason,
            .created_at,
            .updated_at,
            .node_type,
            .description,
            .exposure_count,
            .confidence_alpha,
            .confidence_beta,
            .prior_strength,
            .evidence_weight,
            .generativity
        } as node
        """

        async with self.driver.session() as session:
            result = await session.run(query, uuid=uuid)
            record = await result.single()
            if record:
                return LatticeNode(**record["node"])
            return None

    async def _generate_embedding(self, text: str) -> Optional[list]:
        """Generate embedding for lattice node text."""
        try:
            from app.config import config
            client = get_openai_client()
            response = await client.embeddings.create(
                model=config.embedding_model,
                input=text
            )
            return response.data[0].embedding
        except Exception as e:
            logger.warning(f"Failed to generate lattice node embedding: {e}")
            return None

    async def upsert_lattice_node(
        self,
        user_id: str,
        update: LatticeUpdate,
        session_id: str,
        section_number: int
    ) -> str:
        """
        Create or update a lattice node.

        UUID is generated deterministically from (user_id + canonical_name).

        Returns:
            UUID of the created/updated node
        """
        uuid = generate_lattice_node_uuid(user_id, update.canonical_name)

        # Generate embedding for semantic search
        embed_text = f"{update.display_name} {getattr(update, 'description', '')}"
        embedding = await self._generate_embedding(embed_text)

        query = """
        MERGE (n:user_lattice {uuid: $uuid})
        ON CREATE SET
            n.user_id = $user_id,
            n.canonical_name = $canonical_name,
            n.display_name = $display_name,
            n.node_type = $node_type,
            n.description = $description,
            n.exposure_count = $exposure_count,
            n.confidence_alpha = $confidence_alpha,
            n.confidence_beta = $confidence_beta,
            n.prior_strength = $prior_strength,
            n.evidence_weight = $evidence_weight,
            n.generativity = $generativity,
            n.source_session_id = $session_id,
            n.source_section = $section_number,
            n.update_reason = $reason,
            n.embedding = $embedding,
            n.created_at = datetime(),
            n.updated_at = datetime()
        ON MATCH SET
            n.display_name = $display_name,
            n.node_type = $node_type,
            n.description = $description,
            n.exposure_count = $exposure_count,
            n.confidence_alpha = $confidence_alpha,
            n.confidence_beta = $confidence_beta,
            n.prior_strength = $prior_strength,
            n.evidence_weight = $evidence_weight,
            n.generativity = $generativity,
            n.source_session_id = $session_id,
            n.source_section = $section_number,
            n.update_reason = $reason,
            n.embedding = $embedding,
            n.updated_at = datetime()
        RETURN n.uuid as uuid
        """

        params = {
            "uuid": uuid,
            "user_id": user_id,
            "canonical_name": update.canonical_name,
            "display_name": update.display_name,
            "node_type": getattr(update, 'node_type', 'fact'),
            "description": getattr(update, 'description', ''),
            "exposure_count": getattr(update, 'exposure_count', 1),
            "confidence_alpha": update.confidence_alpha,
            "confidence_beta": update.confidence_beta,
            "prior_strength": update.prior_strength,
            "evidence_weight": update.evidence_weight,
            "generativity": update.generativity,
            "session_id": session_id,
            "section_number": section_number,
            "reason": update.reason,
            "embedding": embedding,
        }

        async with self.driver.session() as session:
            result = await session.run(query, **params)
            record = await result.single()
            return record["uuid"]

    async def upsert_lattice_nodes_batch(
        self,
        user_id: str,
        updates: List[LatticeUpdate],
        session_id: str,
        section_number: int
    ) -> Tuple[List[str], List[Dict[str, Any]]]:
        """
        Batch upsert multiple lattice nodes in a single transaction.

        Returns:
            Tuple of (succeeded_uuids, failed_updates)
        """
        succeeded = []
        failed = []

        async with self.driver.session() as session:
            tx = await session.begin_transaction()
            try:
                for update in updates:
                    try:
                        uuid = generate_lattice_node_uuid(user_id, update.canonical_name)

                        query = """
                        MERGE (n:user_lattice {uuid: $uuid})
                        ON CREATE SET
                            n.user_id = $user_id,
                            n.canonical_name = $canonical_name,
                            n.display_name = $display_name,
                            n.node_type = $node_type,
                            n.description = $description,
                            n.exposure_count = $exposure_count,
                            n.confidence_alpha = $confidence_alpha,
                            n.confidence_beta = $confidence_beta,
                            n.prior_strength = $prior_strength,
                            n.evidence_weight = $evidence_weight,
                            n.generativity = $generativity,
                            n.source_session_id = $session_id,
                            n.source_section = $section_number,
                            n.update_reason = $reason,
                            n.created_at = datetime(),
                            n.updated_at = datetime()
                        ON MATCH SET
                            n.display_name = $display_name,
                            n.node_type = $node_type,
                            n.description = $description,
                            n.exposure_count = $exposure_count,
                            n.confidence_alpha = $confidence_alpha,
                            n.confidence_beta = $confidence_beta,
                            n.prior_strength = $prior_strength,
                            n.evidence_weight = $evidence_weight,
                            n.generativity = $generativity,
                            n.source_session_id = $session_id,
                            n.source_section = $section_number,
                            n.update_reason = $reason,
                            n.updated_at = datetime()
                        RETURN n.uuid as uuid
                        """

                        params = {
                            "uuid": uuid,
                            "user_id": user_id,
                            "canonical_name": update.canonical_name,
                            "display_name": update.display_name,
                            "node_type": getattr(update, 'node_type', 'fact'),
                            "description": getattr(update, 'description', ''),
                            "exposure_count": getattr(update, 'exposure_count', 1),
                            "confidence_alpha": update.confidence_alpha,
                            "confidence_beta": update.confidence_beta,
                            "prior_strength": update.prior_strength,
                            "evidence_weight": update.evidence_weight,
                            "generativity": update.generativity,
                            "session_id": session_id,
                            "section_number": section_number,
                            "reason": update.reason,
                        }

                        await tx.run(query, **params)
                        succeeded.append(uuid)

                    except Exception as e:
                        logger.error(f"Failed to upsert node {update.canonical_name}: {e}")
                        failed.append({
                            "canonical_name": update.canonical_name,
                            "error": str(e)
                        })

                await tx.commit()
                logger.info(f"Batch upserted {len(succeeded)} lattice nodes, {len(failed)} failed")

            except Exception as e:
                await tx.rollback()
                logger.error(f"Batch upsert transaction failed: {e}")
                for update in updates:
                    failed.append({
                        "canonical_name": update.canonical_name,
                        "error": str(e)
                    })
                succeeded = []

        return succeeded, failed

    async def delete_lattice_node(self, user_id: str, canonical_name: str) -> bool:
        """
        Delete a lattice node by canonical name.

        Returns True if deleted, False if not found.
        """
        uuid = generate_lattice_node_uuid(user_id, canonical_name)

        query = """
        MATCH (n:user_lattice {uuid: $uuid, user_id: $user_id})
        DETACH DELETE n
        RETURN count(n) as deleted
        """

        async with self.driver.session() as session:
            result = await session.run(query, uuid=uuid, user_id=user_id)
            record = await result.single()
            return record["deleted"] > 0

    # ==========================================================================
    # Shadow Graph CRUD
    # ==========================================================================

    async def get_shadow_graph(
        self,
        user_id: str,
        session_id: str,
        status: Optional[str] = None
    ) -> List[PyriTarget]:
        """
        Get shadow graph targets for a session.
        """
        if status:
            query = """
            MATCH (t:pyri_target {user_id: $user_id, session_id: $session_id})
            WHERE t.status = $status
            RETURN t {
                .uuid,
                .user_id,
                .session_id,
                .chapter_id,
                .canonical_name,
                .display_name,
                .confidence_alpha,
                .confidence_beta,
                .prior_strength,
                .evidence_weight,
                .generativity,
                .node_type,
                .status,
                .created_at,
                .achieved_at,
                .superseded_at
            } as target
            ORDER BY t.canonical_name
            """
            params = {"user_id": user_id, "session_id": session_id, "status": status}
        else:
            query = """
            MATCH (t:pyri_target {user_id: $user_id, session_id: $session_id})
            RETURN t {
                .uuid,
                .user_id,
                .session_id,
                .chapter_id,
                .canonical_name,
                .display_name,
                .confidence_alpha,
                .confidence_beta,
                .prior_strength,
                .evidence_weight,
                .generativity,
                .node_type,
                .status,
                .created_at,
                .achieved_at,
                .superseded_at
            } as target
            ORDER BY t.canonical_name
            """
            params = {"user_id": user_id, "session_id": session_id}

        targets = []
        async with self.driver.session() as session:
            result = await session.run(query, **params)
            async for record in result:
                target_data = record["target"]
                targets.append(PyriTarget(**target_data))

        return targets

    async def create_shadow_target(
        self,
        user_id: str,
        session_id: str,
        chapter_id: str,
        target: PyriTargetCreate
    ) -> str:
        """
        Create a shadow target node.

        Returns UUID of created target.
        """
        uuid = generate_target_uuid(user_id, session_id, target.canonical_name)

        query = """
        CREATE (t:pyri_target {
            uuid: $uuid,
            user_id: $user_id,
            session_id: $session_id,
            chapter_id: $chapter_id,
            canonical_name: $canonical_name,
            display_name: $display_name,
            confidence_alpha: $confidence_alpha,
            confidence_beta: $confidence_beta,
            prior_strength: $prior_strength,
            evidence_weight: $evidence_weight,
            generativity: $generativity,
            node_type: $node_type,
            status: 'active',
            created_at: datetime()
        })
        RETURN t.uuid as uuid
        """

        params = {
            "uuid": uuid,
            "user_id": user_id,
            "session_id": session_id,
            "chapter_id": chapter_id,
            "canonical_name": target.canonical_name,
            "display_name": target.display_name,
            "confidence_alpha": target.confidence_alpha,
            "confidence_beta": target.confidence_beta,
            "prior_strength": target.prior_strength,
            "evidence_weight": target.evidence_weight,
            "generativity": target.generativity,
            "node_type": target.node_type,
        }

        async with self.driver.session() as session:
            result = await session.run(query, **params)
            record = await result.single()
            return record["uuid"]

    async def create_shadow_targets_batch(
        self,
        user_id: str,
        session_id: str,
        chapter_id: str,
        targets: List[PyriTargetCreate]
    ) -> List[str]:
        """
        Batch create shadow targets.

        Returns list of created UUIDs.
        """
        uuids = []

        async with self.driver.session() as session:
            tx = await session.begin_transaction()
            try:
                for target in targets:
                    uuid = generate_target_uuid(user_id, session_id, target.canonical_name)

                    query = """
                    CREATE (t:pyri_target {
                        uuid: $uuid,
                        user_id: $user_id,
                        session_id: $session_id,
                        chapter_id: $chapter_id,
                        canonical_name: $canonical_name,
                        display_name: $display_name,
                        confidence_alpha: $confidence_alpha,
                        confidence_beta: $confidence_beta,
                        prior_strength: $prior_strength,
                        evidence_weight: $evidence_weight,
                        generativity: $generativity,
                        node_type: $node_type,
                        status: 'active',
                        created_at: datetime()
                    })
                    RETURN t.uuid as uuid
                    """

                    params = {
                        "uuid": uuid,
                        "user_id": user_id,
                        "session_id": session_id,
                        "chapter_id": chapter_id,
                        "canonical_name": target.canonical_name,
                        "display_name": target.display_name,
                        "confidence_alpha": target.confidence_alpha,
                        "confidence_beta": target.confidence_beta,
                        "prior_strength": target.prior_strength,
                        "evidence_weight": target.evidence_weight,
                        "generativity": target.generativity,
                        "node_type": target.node_type,
                    }

                    await tx.run(query, **params)
                    uuids.append(uuid)

                await tx.commit()
                logger.info(f"Created {len(uuids)} shadow targets")

            except Exception as e:
                await tx.rollback()
                logger.error(f"Batch shadow target creation failed: {e}")
                raise

        return uuids

    async def achieve_shadow_target(self, target_uuid: str) -> Optional[PyriTarget]:
        """
        Mark a shadow target as achieved.

        Returns the updated target.
        """
        query = """
        MATCH (t:pyri_target {uuid: $uuid})
        WHERE t.status = 'active'
        SET t.status = 'achieved', t.achieved_at = datetime()
        RETURN t {
            .uuid,
            .user_id,
            .session_id,
            .chapter_id,
            .canonical_name,
            .display_name,
            .confidence_alpha,
            .confidence_beta,
            .prior_strength,
            .evidence_weight,
            .generativity,
            .node_type,
            .status,
            .created_at,
            .achieved_at,
            .superseded_at
        } as target
        """

        async with self.driver.session() as session:
            result = await session.run(query, uuid=target_uuid)
            record = await result.single()
            if record:
                return PyriTarget(**record["target"])
            return None

    async def supersede_shadow_targets(
        self,
        user_id: str,
        session_id: str,
        canonical_name: str
    ) -> int:
        """
        Mark all active targets for a concept as superseded.

        Returns count of superseded targets.
        """
        query = """
        MATCH (t:pyri_target {user_id: $user_id, canonical_name: $canonical_name, status: 'active'})
        WHERE t.session_id <> $session_id
        SET t.status = 'superseded', t.superseded_at = datetime()
        RETURN count(t) as count
        """

        async with self.driver.session() as session:
            result = await session.run(
                query,
                user_id=user_id,
                canonical_name=canonical_name,
                session_id=session_id
            )
            record = await result.single()
            return record["count"]

    # ==========================================================================
    # TARGETS Relationships and Delta Calculations
    # ==========================================================================

    async def create_targets_relationship(
        self,
        target_uuid: str,
        node_uuid: str
    ) -> Optional[TargetsRelationship]:
        """
        Create or update a TARGETS relationship with delta calculations.

        The delta is calculated as (target - actual).
        Positive delta = gap (user needs improvement)
        Negative delta = exceeded (user surpassed prediction)
        """
        query = """
        MATCH (t:pyri_target {uuid: $target_uuid})
        MATCH (l:user_lattice {uuid: $node_uuid})
        WITH t, l,
             // Compute individual V3 deltas
             (t.confidence_alpha / (t.confidence_alpha + t.confidence_beta)) -
             (l.confidence_alpha / (l.confidence_alpha + l.confidence_beta)) AS d_conf,
             (t.evidence_weight - l.evidence_weight) AS d_ew,
             (t.generativity - l.generativity) AS d_gen,
             (t.prior_strength - l.prior_strength) AS d_ps,
             // Compute weighted delta
             ((t.confidence_alpha / (t.confidence_alpha + t.confidence_beta)) -
              (l.confidence_alpha / (l.confidence_alpha + l.confidence_beta))) * $w_conf +
             (t.evidence_weight - l.evidence_weight) * $w_ew +
             (t.generativity - l.generativity) * $w_gen +
             (t.prior_strength - l.prior_strength) * $w_ps AS weighted_delta
        MERGE (t)-[r:TARGETS]->(l)
        SET r.confidence_delta = d_conf,
            r.evidence_weight_delta = d_ew,
            r.generativity_delta = d_gen,
            r.prior_strength_delta = d_ps,
            r.weighted_delta = weighted_delta,
            r.relationship_status = CASE
                WHEN weighted_delta > $gap_threshold THEN 'gap'
                WHEN weighted_delta < $exceeded_threshold THEN 'exceeded'
                ELSE 'met'
            END,
            r.updated_at = datetime(),
            r.created_at = COALESCE(r.created_at, datetime())
        RETURN r {
            target_uuid: t.uuid,
            node_uuid: l.uuid,
            .confidence_delta,
            .prior_strength_delta,
            .evidence_weight_delta,
            .generativity_delta,
            .weighted_delta,
            .relationship_status,
            .created_at,
            .updated_at
        } as relationship
        """

        params = {
            "target_uuid": target_uuid,
            "node_uuid": node_uuid,
            "w_conf": DELTA_WEIGHTS['confidence'],
            "w_ew": DELTA_WEIGHTS['evidence_weight'],
            "w_gen": DELTA_WEIGHTS['generativity'],
            "w_ps": DELTA_WEIGHTS['prior_strength'],
            "gap_threshold": GAP_THRESHOLD,
            "exceeded_threshold": EXCEEDED_THRESHOLD,
        }

        async with self.driver.session() as session:
            result = await session.run(query, **params)
            record = await result.single()
            if record:
                return TargetsRelationship(**record["relationship"])
            return None

    async def update_targets_relationships_for_session(
        self,
        user_id: str,
        session_id: str
    ) -> List[TargetsRelationship]:
        """
        Update all TARGETS relationships for a session.

        Links shadow targets to lattice nodes by matching canonical names.
        """
        query = """
        MATCH (t:pyri_target {user_id: $user_id, session_id: $session_id, status: 'active'})
        MATCH (l:user_lattice {user_id: $user_id, canonical_name: t.canonical_name})
        WITH t, l,
             (t.confidence_alpha / (t.confidence_alpha + t.confidence_beta)) -
             (l.confidence_alpha / (l.confidence_alpha + l.confidence_beta)) AS d_conf,
             (t.evidence_weight - l.evidence_weight) AS d_ew,
             (t.generativity - l.generativity) AS d_gen,
             (t.prior_strength - l.prior_strength) AS d_ps,
             ((t.confidence_alpha / (t.confidence_alpha + t.confidence_beta)) -
              (l.confidence_alpha / (l.confidence_alpha + l.confidence_beta))) * $w_conf +
             (t.evidence_weight - l.evidence_weight) * $w_ew +
             (t.generativity - l.generativity) * $w_gen +
             (t.prior_strength - l.prior_strength) * $w_ps AS weighted_delta
        MERGE (t)-[r:TARGETS]->(l)
        SET r.confidence_delta = d_conf,
            r.evidence_weight_delta = d_ew,
            r.generativity_delta = d_gen,
            r.prior_strength_delta = d_ps,
            r.weighted_delta = weighted_delta,
            r.relationship_status = CASE
                WHEN weighted_delta > $gap_threshold THEN 'gap'
                WHEN weighted_delta < $exceeded_threshold THEN 'exceeded'
                ELSE 'met'
            END,
            r.updated_at = datetime(),
            r.created_at = COALESCE(r.created_at, datetime())
        RETURN r {
            target_uuid: t.uuid,
            node_uuid: l.uuid,
            .confidence_delta,
            .prior_strength_delta,
            .evidence_weight_delta,
            .generativity_delta,
            .weighted_delta,
            .relationship_status,
            .created_at,
            .updated_at
        } as relationship
        """

        params = {
            "user_id": user_id,
            "session_id": session_id,
            "w_conf": DELTA_WEIGHTS['confidence'],
            "w_ew": DELTA_WEIGHTS['evidence_weight'],
            "w_gen": DELTA_WEIGHTS['generativity'],
            "w_ps": DELTA_WEIGHTS['prior_strength'],
            "gap_threshold": GAP_THRESHOLD,
            "exceeded_threshold": EXCEEDED_THRESHOLD,
        }

        relationships = []
        async with self.driver.session() as session:
            result = await session.run(query, **params)
            async for record in result:
                relationships.append(TargetsRelationship(**record["relationship"]))

        return relationships

    async def get_delta_report(
        self,
        user_id: str,
        session_id: str
    ) -> DeltaReportResponse:
        """
        Get a complete delta report for a session.
        """
        relationships_query = """
        MATCH (t:pyri_target {user_id: $user_id, session_id: $session_id})-[r:TARGETS]->(l:user_lattice)
        RETURN r {
            target_uuid: t.uuid,
            node_uuid: l.uuid,
            .confidence_delta,
            .prior_strength_delta,
            .evidence_weight_delta,
            .generativity_delta,
            .weighted_delta,
            .relationship_status,
            .created_at,
            .updated_at
        } as relationship
        """

        new_concepts_query = """
        MATCH (t:pyri_target {user_id: $user_id, session_id: $session_id, status: 'active'})
        WHERE NOT EXISTS((t)-[:TARGETS]->(:user_lattice))
        RETURN t {
            .uuid,
            .user_id,
            .session_id,
            .chapter_id,
            .canonical_name,
            .display_name,
            .confidence_alpha,
            .confidence_beta,
            .prior_strength,
            .evidence_weight,
            .generativity,
            .node_type,
            .status,
            .created_at,
            .achieved_at,
            .superseded_at
        } as target
        """

        relationships = []
        new_concepts = []
        summary = {"total_targets": 0, "gaps": 0, "exceeded": 0, "met": 0}

        async with self.driver.session() as session:
            result = await session.run(
                relationships_query,
                user_id=user_id,
                session_id=session_id
            )
            async for record in result:
                rel = TargetsRelationship(**record["relationship"])
                relationships.append(rel)
                summary["total_targets"] += 1
                if rel.relationship_status == "gap":
                    summary["gaps"] += 1
                elif rel.relationship_status == "exceeded":
                    summary["exceeded"] += 1
                else:
                    summary["met"] += 1

            result = await session.run(
                new_concepts_query,
                user_id=user_id,
                session_id=session_id
            )
            async for record in result:
                new_concepts.append(PyriTarget(**record["target"]))
                summary["total_targets"] += 1

        return DeltaReportResponse(
            user_id=user_id,
            session_id=session_id,
            relationships=relationships,
            summary=summary,
            new_concepts=new_concepts
        )

    async def get_gaps(self, user_id: str, session_id: str) -> GapsResponse:
        """
        Get concepts where user has significant gaps.
        """
        query = """
        MATCH (t:pyri_target {user_id: $user_id, session_id: $session_id})-[r:TARGETS {relationship_status: 'gap'}]->(l:user_lattice)
        RETURN r {
            target_uuid: t.uuid,
            node_uuid: l.uuid,
            .confidence_delta,
            .prior_strength_delta,
            .evidence_weight_delta,
            .generativity_delta,
            .weighted_delta,
            .relationship_status,
            .created_at,
            .updated_at
        } as relationship
        ORDER BY r.weighted_delta DESC
        """

        gaps = []
        async with self.driver.session() as session:
            result = await session.run(query, user_id=user_id, session_id=session_id)
            async for record in result:
                gaps.append(TargetsRelationship(**record["relationship"]))

        return GapsResponse(
            user_id=user_id,
            session_id=session_id,
            gaps=gaps,
            total_gaps=len(gaps)
        )

    # ==========================================================================
    # Evolution Tracking
    # ==========================================================================

    async def get_lattice_evolution(
        self,
        user_id: str,
        canonical_name: str
    ) -> List[Dict[str, Any]]:
        """
        Get the evolution history of a concept across sessions.
        """
        uuid = generate_lattice_node_uuid(user_id, canonical_name)

        query = """
        MATCH (n:user_lattice {uuid: $uuid})
        RETURN {
            uuid: n.uuid,
            canonical_name: n.canonical_name,
            confidence_alpha: n.confidence_alpha,
            confidence_beta: n.confidence_beta,
            prior_strength: n.prior_strength,
            evidence_weight: n.evidence_weight,
            generativity: n.generativity,
            session_id: n.source_session_id,
            section: n.source_section,
            reason: n.update_reason,
            updated_at: n.updated_at
        } as state
        """

        states = []
        async with self.driver.session() as session:
            result = await session.run(query, uuid=uuid)
            async for record in result:
                states.append(record["state"])

        return states

    # ==========================================================================
    # Cleanup / Admin
    # ==========================================================================

    async def delete_user_lattice(self, user_id: str) -> int:
        """
        Delete all lattice nodes for a user.

        Returns count of deleted nodes.
        """
        query = """
        MATCH (n:user_lattice {user_id: $user_id})
        DETACH DELETE n
        RETURN count(n) as count
        """

        async with self.driver.session() as session:
            result = await session.run(query, user_id=user_id)
            record = await result.single()
            count = record["count"]
            logger.info(f"Deleted {count} lattice nodes for user {user_id}")
            return count

    async def delete_session_shadow_graph(self, user_id: str, session_id: str) -> int:
        """
        Delete all shadow graph nodes for a session.

        Returns count of deleted nodes.
        """
        query = """
        MATCH (t:pyri_target {user_id: $user_id, session_id: $session_id})
        DETACH DELETE t
        RETURN count(t) as count
        """

        async with self.driver.session() as session:
            result = await session.run(query, user_id=user_id, session_id=session_id)
            record = await result.single()
            count = record["count"]
            logger.info(f"Deleted {count} shadow targets for session {session_id}")
            return count

    # ==========================================================================
    # Concept Edge CRUD (WS-3: Edge Storage)
    # ==========================================================================

    async def create_concept_edge(self, edge: "LatticeEdge") -> str:
        """
        Create or update a concept-to-concept edge.

        Uses MERGE to ensure idempotent upserts. Dynamic relationship types
        are handled via Cypher FOREACH pattern (no APOC dependency).

        Returns UUID of created/updated edge.
        """
        # Use a generic CONCEPT_EDGE relationship with type as a property
        # This avoids APOC dependency for dynamic relationship types
        query = """
        MATCH (source:user_lattice {uuid: $source_id})
        MATCH (target:user_lattice {uuid: $target_id})
        MERGE (source)-[r:CONCEPT_EDGE {uuid: $uuid}]->(target)
        ON CREATE SET
            r.type = $type,
            r.strength = $strength,
            r.confidence = $confidence,
            r.source_section = $source_section,
            r.source_session_id = $source_session_id,
            r.evidence = $evidence,
            r.created_at = datetime(),
            r.updated_at = datetime()
        ON MATCH SET
            r.strength = $strength,
            r.confidence = $confidence,
            r.source_section = $source_section,
            r.source_session_id = $source_session_id,
            r.evidence = $evidence,
            r.updated_at = datetime()
        RETURN r.uuid as uuid
        """

        params = {
            "uuid": edge.uuid,
            "source_id": edge.source_id,
            "target_id": edge.target_id,
            "type": edge.type,
            "strength": edge.strength,
            "confidence": edge.confidence,
            "source_section": edge.source_section,
            "source_session_id": edge.source_session_id,
            "evidence": edge.evidence,
        }

        async with self.driver.session() as session:
            result = await session.run(query, **params)
            record = await result.single()
            if record:
                return record["uuid"]
            raise ValueError(f"Failed to create edge: source={edge.source_id}, target={edge.target_id}")

    async def get_concept_edges(
        self, node_id: str, direction: str = "both"
    ) -> list:
        """
        Get all concept edges for a node.

        Args:
            node_id: UUID of the node
            direction: "outgoing", "incoming", or "both"

        Returns:
            List of LatticeEdge objects
        """
        if direction == "outgoing":
            query = """
            MATCH (source:user_lattice {uuid: $node_id})-[r:CONCEPT_EDGE]->(target:user_lattice)
            RETURN r {
                .uuid, .type, .strength, .confidence,
                .source_section, .source_session_id, .evidence,
                .created_at, .updated_at,
                source_id: source.uuid,
                target_id: target.uuid
            } as edge
            """
        elif direction == "incoming":
            query = """
            MATCH (source:user_lattice)-[r:CONCEPT_EDGE]->(target:user_lattice {uuid: $node_id})
            RETURN r {
                .uuid, .type, .strength, .confidence,
                .source_section, .source_session_id, .evidence,
                .created_at, .updated_at,
                source_id: source.uuid,
                target_id: target.uuid
            } as edge
            """
        else:
            query = """
            MATCH (source:user_lattice)-[r:CONCEPT_EDGE]->(target:user_lattice)
            WHERE source.uuid = $node_id OR target.uuid = $node_id
            RETURN r {
                .uuid, .type, .strength, .confidence,
                .source_section, .source_session_id, .evidence,
                .created_at, .updated_at,
                source_id: source.uuid,
                target_id: target.uuid
            } as edge
            """

        edges = []
        async with self.driver.session() as session:
            result = await session.run(query, node_id=node_id)
            async for record in result:
                edges.append(LatticeEdge(**record["edge"]))
        return edges

    async def get_edges_between(
        self, source_id: str, target_id: str
    ) -> list:
        """
        Get all edges between two specific nodes (in either direction).
        """
        query = """
        MATCH (a:user_lattice {uuid: $source_id})-[r:CONCEPT_EDGE]-(b:user_lattice {uuid: $target_id})
        RETURN r {
            .uuid, .type, .strength, .confidence,
            .source_section, .source_session_id, .evidence,
            .created_at, .updated_at,
            source_id: startNode(r).uuid,
            target_id: endNode(r).uuid
        } as edge
        """

        edges = []
        async with self.driver.session() as session:
            result = await session.run(query, source_id=source_id, target_id=target_id)
            async for record in result:
                edges.append(LatticeEdge(**record["edge"]))
        return edges

    async def update_edge_strength(
        self, edge_id: str, new_strength: float
    ) -> bool:
        """
        Update the strength of an existing edge.

        Returns True if updated, False if not found.
        """
        query = """
        MATCH ()-[r:CONCEPT_EDGE {uuid: $edge_id}]->()
        SET r.strength = $strength, r.updated_at = datetime()
        RETURN count(r) as updated
        """

        async with self.driver.session() as session:
            result = await session.run(query, edge_id=edge_id, strength=new_strength)
            record = await result.single()
            return record["updated"] > 0

    async def batch_upsert_edges(self, edges: list) -> int:
        """
        Batch upsert multiple concept edges in a single transaction.

        Returns count of successfully upserted edges.
        """
        query = """
        UNWIND $edges AS edge
        MATCH (source:user_lattice {uuid: edge.source_id})
        MATCH (target:user_lattice {uuid: edge.target_id})
        MERGE (source)-[r:CONCEPT_EDGE {uuid: edge.uuid}]->(target)
        ON CREATE SET
            r.type = edge.type,
            r.strength = edge.strength,
            r.confidence = edge.confidence,
            r.source_section = edge.source_section,
            r.source_session_id = edge.source_session_id,
            r.evidence = edge.evidence,
            r.created_at = datetime(),
            r.updated_at = datetime()
        ON MATCH SET
            r.strength = edge.strength,
            r.confidence = edge.confidence,
            r.evidence = edge.evidence,
            r.updated_at = datetime()
        RETURN count(r) as upserted
        """

        edge_dicts = []
        for e in edges:
            edge_dicts.append({
                "uuid": e.uuid,
                "source_id": e.source_id,
                "target_id": e.target_id,
                "type": e.type,
                "strength": e.strength,
                "confidence": e.confidence,
                "source_section": e.source_section,
                "source_session_id": e.source_session_id,
                "evidence": e.evidence,
            })

        async with self.driver.session() as session:
            result = await session.run(query, edges=edge_dicts)
            record = await result.single()
            count = record["upserted"]
            logger.info(f"Batch upserted {count} concept edges")
            return count

    async def batch_upsert_nodes_and_edges(
        self,
        user_id: str,
        nodes: list,
        edges: list,
        session_id: str,
        section_number: int,
        label: str = "user_lattice",
    ) -> "GraphDelta":
        """
        Atomic batch upsert of nodes and edges in a single transaction.

        This is the primary persistence method for the unified graph update pipeline (Stage 6).

        Returns GraphDelta with created/updated counts.
        """
        delta = GraphDelta()

        async with self.driver.session() as db_session:
            tx = await db_session.begin_transaction()
            try:
                # Phase 1: Upsert all nodes
                for node in nodes:
                    uuid = generate_lattice_node_uuid(user_id, node.canonical_name)

                    # label is a trusted internal parameter (not user input).
                    # Neo4j parameterized queries don't support label parameters,
                    # so f-string interpolation is the standard approach here.
                    # Shadow targets (pyri_target) need session_id + status for
                    # get_shadow_graph() queries. Lattice nodes use source_session_id.
                    shadow_props_create = ""
                    shadow_props_match = ""
                    if label == "pyri_target":
                        shadow_props_create = """
                        n.session_id = $session_id,
                        n.status = 'active',"""
                        shadow_props_match = """
                        n.session_id = $session_id,"""

                    node_query = f"""
                    MERGE (n:{label} {{uuid: $uuid}})
                    ON CREATE SET
                        n.user_id = $user_id,
                        n.canonical_name = $canonical_name,
                        n.display_name = $display_name,
                        n.node_type = $node_type,
                        n.description = $description,
                        n.exposure_count = $exposure_count,
                        n.confidence_alpha = $confidence_alpha,
                        n.confidence_beta = $confidence_beta,
                        n.prior_strength = $prior_strength,
                        n.evidence_weight = $evidence_weight,
                        n.generativity = $generativity,
                        n.source_session_id = $session_id,
                        n.source_section = $section_number,
                        n.update_reason = $update_reason,{shadow_props_create}
                        n.created_at = datetime(),
                        n.updated_at = datetime()
                    ON MATCH SET
                        n.display_name = $display_name,
                        n.node_type = $node_type,
                        n.description = $description,
                        n.exposure_count = $exposure_count,
                        n.confidence_alpha = $confidence_alpha,
                        n.confidence_beta = $confidence_beta,
                        n.prior_strength = $prior_strength,
                        n.evidence_weight = $evidence_weight,
                        n.generativity = $generativity,
                        n.source_session_id = $session_id,
                        n.source_section = $section_number,
                        n.update_reason = $update_reason,{shadow_props_match}
                        n.updated_at = datetime()
                    RETURN n.uuid as uuid,
                           CASE WHEN n.created_at = n.updated_at THEN 'created' ELSE 'updated' END as action
                    """

                    params = {
                        "uuid": uuid,
                        "user_id": user_id,
                        "canonical_name": node.canonical_name,
                        "display_name": node.display_name,
                        "node_type": getattr(node, 'node_type', 'fact'),
                        "description": getattr(node, 'description', ''),
                        "exposure_count": getattr(node, 'exposure_count', 1),
                        "confidence_alpha": node.confidence_alpha,
                        "confidence_beta": node.confidence_beta,
                        "prior_strength": node.prior_strength,
                        "evidence_weight": node.evidence_weight,
                        "generativity": node.generativity,
                        "session_id": session_id,
                        "section_number": section_number,
                        "update_reason": getattr(node, 'reason', getattr(node, 'update_reason', None)),
                    }

                    result = await tx.run(node_query, **params)
                    record = await result.single()
                    if record:
                        if record["action"] == "created":
                            delta.created_nodes.append(record["uuid"])
                        else:
                            delta.updated_nodes.append(record["uuid"])

                # Phase 2: Upsert all edges
                if edges:
                    edge_query = f"""
                    UNWIND $edges AS edge
                    MATCH (source:{label} {{uuid: edge.source_id}})
                    MATCH (target:{label} {{uuid: edge.target_id}})
                    MERGE (source)-[r:CONCEPT_EDGE {{uuid: edge.uuid}}]->(target)
                    ON CREATE SET
                        r.type = edge.type,
                        r.strength = edge.strength,
                        r.confidence = edge.confidence,
                        r.source_section = edge.source_section,
                        r.source_session_id = edge.source_session_id,
                        r.evidence = edge.evidence,
                        r.created_at = datetime(),
                        r.updated_at = datetime()
                    ON MATCH SET
                        r.strength = edge.strength,
                        r.confidence = edge.confidence,
                        r.evidence = edge.evidence,
                        r.updated_at = datetime()
                    RETURN edge.uuid as uuid,
                           CASE WHEN r.created_at = r.updated_at THEN 'created' ELSE 'updated' END as action
                    """

                    edge_dicts = []
                    for e in edges:
                        edge_dicts.append({
                            "uuid": e.uuid,
                            "source_id": e.source_id,
                            "target_id": e.target_id,
                            "type": e.type,
                            "strength": e.strength,
                            "confidence": e.confidence,
                            "source_section": e.source_section,
                            "source_session_id": e.source_session_id,
                            "evidence": e.evidence,
                        })

                    result = await tx.run(edge_query, edges=edge_dicts)
                    async for record in result:
                        if record["action"] == "created":
                            delta.created_edges.append(record["uuid"])
                        else:
                            delta.updated_edges.append(record["uuid"])

                await tx.commit()
                logger.info(
                    f"Atomic batch ({label}): {len(delta.created_nodes)} nodes created, "
                    f"{len(delta.updated_nodes)} updated, "
                    f"{len(delta.created_edges)} edges created, "
                    f"{len(delta.updated_edges)} updated"
                )

            except Exception as e:
                await tx.rollback()
                logger.error(f"Atomic batch upsert failed: {e}")
                raise

        return delta

    async def get_user_concept_edges(self, user_id: str) -> list:
        """
        Get all concept edges for a user's graph.
        """
        query = """
        MATCH (source:user_lattice {user_id: $user_id})-[r:CONCEPT_EDGE]->(target:user_lattice)
        RETURN r {
            .uuid, .type, .strength, .confidence,
            .source_section, .source_session_id, .evidence,
            .created_at, .updated_at,
            source_id: source.uuid,
            target_id: target.uuid
        } as edge
        ORDER BY r.type, r.strength DESC
        """

        edges = []
        async with self.driver.session() as session:
            result = await session.run(query, user_id=user_id)
            async for record in result:
                edges.append(LatticeEdge(**record["edge"]))
        return edges

    async def delete_concept_edges(self, user_id: str) -> int:
        """
        Delete all concept edges for a user.

        Returns count of deleted edges.
        """
        query = """
        MATCH (source:user_lattice {user_id: $user_id})-[r:CONCEPT_EDGE]->()
        DELETE r
        RETURN count(r) as count
        """

        async with self.driver.session() as session:
            result = await session.run(query, user_id=user_id)
            record = await result.single()
            count = record["count"]
            logger.info(f"Deleted {count} concept edges for user {user_id}")
            return count

    # ==========================================================================
    # SPAC V3 Computational-Level Properties
    # ==========================================================================

    async def compute_connectedness(self, user_id: str) -> Dict[str, float]:
        """
        Compute degree centrality for all user lattice nodes.

        Returns dict mapping canonical_name -> degree count.
        Used by Stage 7 DERIVE to compute the 'latency' property
        (latency = cached connectedness).
        """
        query = """
        MATCH (n:user_lattice {user_id: $user_id})
        OPTIONAL MATCH (n)-[r:CONCEPT_EDGE]-(m)
        RETURN n.canonical_name as name, count(r) as degree
        """

        result_map = {}
        async with self.driver.session() as session:
            result = await session.run(query, user_id=user_id)
            async for record in result:
                result_map[record["name"]] = record["degree"]

        return result_map


    async def migrate_to_spac_v3(self, user_id: str) -> int:
        """
        Backfill V3 computational-level properties on existing nodes.

        Safe defaults:
        - confidence_alpha = max(1.0, exposure_count)
        - confidence_beta = 1.0
        - prior_strength = min(1.0, 1 - 1/log2(exposure_count + 2))
        - evidence_weight = 0.1
        - generativity = 0.0

        Returns count of migrated nodes.
        """
        query = """
        MATCH (n:user_lattice {user_id: $user_id})
        WHERE n.confidence_alpha IS NULL
        SET n.confidence_alpha = CASE WHEN n.exposure_count > 1 THEN toFloat(n.exposure_count) ELSE 1.0 END,
            n.confidence_beta = 1.0,
            n.prior_strength = CASE WHEN n.exposure_count > 1
                THEN toFloat(1.0 - 1.0 / log(toFloat(n.exposure_count) + 2.0) * log(2.0))
                ELSE 0.0 END,
            n.evidence_weight = 0.1,
            n.generativity = 0.0
        RETURN count(n) as migrated
        """

        async with self.driver.session() as session:
            result = await session.run(query, user_id=user_id)
            record = await result.single()
            count = record["migrated"]
            logger.info(f"SPAC V3 migration: backfilled {count} nodes for user {user_id}")
            return count

    # ==========================================================================
    # Schema Migration (WS-2)
    # ==========================================================================

    async def migrate_schema_ws2(self) -> int:
        """
        Backfill existing nodes with WS-2 default values.

        Sets node_type='fact', description='', exposure_count=1
        for all nodes missing these fields.

        Returns count of migrated nodes.
        """
        query = """
        MATCH (n:user_lattice)
        WHERE n.node_type IS NULL
        SET n.node_type = 'fact',
            n.description = '',
            n.exposure_count = 1
        RETURN count(n) as migrated
        """

        async with self.driver.session() as session:
            result = await session.run(query)
            record = await result.single()
            count = record["migrated"]
            logger.info(f"WS-2 migration: backfilled {count} nodes with default values")
            return count

    async def migrate_shadow_node_types(self) -> int:
        """
        Backfill existing shadow targets with node_type='fact' default.

        Returns count of migrated shadow targets.
        """
        query = """
        MATCH (t:pyri_target)
        WHERE t.node_type IS NULL
        SET t.node_type = 'fact'
        RETURN count(t) as migrated
        """

        async with self.driver.session() as session:
            result = await session.run(query)
            record = await result.single()
            count = record["migrated"]
            logger.info(f"Shadow target migration: backfilled {count} targets with node_type='fact'")
            return count
