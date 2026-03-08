"""
End-to-End Integration Test: Unified Graph Update Pipeline.

Tests the full pipeline against real BHI chapter data with Neo4j persistence.
Run inside Docker container:
  docker exec pyri_ai_2026_claude \
    python -m pytest tests/test_pipeline_e2e.py -v -s --timeout=300
"""

import asyncio
import os
import sys
import time
import pytest
import mysql.connector
from datetime import datetime

# Add project root to path
sys.path.insert(0, os.path.join(os.path.dirname(__file__), '..'))

from app.modules.graph_update_pipeline import (
    get_pipeline,
    UnifiedGraphUpdatePipeline,
    PipelineResult,
    CalibratedNode,
    VALID_EDGE_TYPES,
    normalize_name,
)
from app.modules.inspectional_read_module import get_inspectional_read_module
from app.core.lattice_database import LatticeDatabase
from app.models.lattice_schema import (
    LatticeNode,
    LatticeEdge,
    GraphDelta,
    generate_lattice_node_uuid,
)
from app.schemas import InspectionalReadRequest


# =============================================================================
# CONSTANTS
# =============================================================================

# User sketch (from SketchService.php defaults for user_id=1)
USER_SKETCH = {
    "areas": [
        "Building Pyri — a reading companion",
        "Cognitive science and how learning works",
        "AI/ML and its connection to human cognition",
        "Being a good father",
        "Strengthening the bond with my wife",
    ],
    "patterns": {
        "respondsWellTo": [
            "Socratic questioning",
            "Analogies to lived experience",
            "Structural explanations",
        ],
        "strugglesWith": [
            "Dense lists without chunking",
            "Abstract claims without grounding",
        ],
        "readingPace": "medium",
        "engagementStyle": "questions_often",
    },
}

BOOK_ID = 25
CHAPTER_1_NUMBER = 9   # "1: The World Before Brains"
CHAPTER_2_NUMBER = 11  # "2: The Birth of Good and Bad"
USER_ID = "1"


# =============================================================================
# HELPERS
# =============================================================================

def get_mysql_connection():
    """Connect to MySQL inside the Docker network."""
    return mysql.connector.connect(
        host=os.getenv("MYSQL_HOST", "pyri_mysql_2026_claude"),
        port=int(os.getenv("MYSQL_PORT", "3306")),
        user=os.getenv("MYSQL_USER", "root"),
        password=os.getenv("MYSQL_PASSWORD", "pyri_root_pw"),
        database=os.getenv("MYSQL_DATABASE", "pyri"),
    )


def fetch_chapter_text(chapter_number: int) -> tuple:
    """Fetch chapter title and text from MySQL.

    Returns:
        (chapter_title, content_text)
    """
    conn = get_mysql_connection()
    cursor = conn.cursor()
    cursor.execute(
        "SELECT chapter_title, content_text FROM book_content "
        "WHERE book_id=%s AND chapter_number=%s AND content_type='chapter'",
        (BOOK_ID, chapter_number),
    )
    row = cursor.fetchone()
    cursor.close()
    conn.close()
    if not row:
        pytest.skip(f"Chapter {chapter_number} not found in DB")
    return row[0], row[1]


async def get_lattice_db() -> LatticeDatabase:
    """Get a connected LatticeDatabase instance using direct Neo4j driver."""
    from neo4j import AsyncGraphDatabase
    from app.config import config

    driver = AsyncGraphDatabase.driver(
        config.neo4j_uri,
        auth=(config.neo4j_user, config.neo4j_password),
    )
    # Verify connectivity
    async with driver.session() as session:
        await session.run("RETURN 1")
    return LatticeDatabase(driver)


async def clean_neo4j_for_user(
    lattice_db: LatticeDatabase,
    user_id: str,
    session_id: str = None,
):
    """Clean all graph data for a user."""
    try:
        await lattice_db.delete_concept_edges(user_id)
    except Exception as e:
        print(f"[CLEAN] delete_concept_edges: {e}")

    try:
        await lattice_db.delete_user_lattice(user_id)
    except Exception as e:
        print(f"[CLEAN] delete_user_lattice: {e}")

    if session_id:
        try:
            await lattice_db.delete_session_shadow_graph(user_id, session_id)
        except Exception as e:
            print(f"[CLEAN] delete_session_shadow_graph: {e}")

    print(f"[CLEAN] Cleared Neo4j for user {user_id}")


async def run_inspectional_read(chapter_title: str, chapter_text: str):
    """Run inspectional read to get chapter structure.

    Returns:
        InspectionalReadOutput
    """
    module = get_inspectional_read_module()
    request = InspectionalReadRequest(
        chapter_id=str(CHAPTER_1_NUMBER),
        chapter_title=chapter_title,
        chapter_text=chapter_text,
        book_context=(
            "A Brief History of Intelligence by Max Bennett - "
            "explores the evolution of brains and intelligence"
        ),
    )
    result = await module.analyze(request)
    return result


def split_chapter_by_sections(chapter_text: str, inspectional_output) -> list:
    """Split chapter text into sections using inspectional read markers.

    Returns:
        List of dicts with keys: section_number, section_title, text
    """
    sections = inspectional_output.chapter_structure.sections
    section_texts = []

    for i, section in enumerate(sections):
        # Find the start marker in the text
        start_pos = 0
        if section.start_marker:
            marker_snippet = section.start_marker[:50]
            marker_pos = chapter_text.find(marker_snippet)
            if marker_pos >= 0:
                start_pos = marker_pos

        # Find end (next section's start or end of text)
        end_pos = len(chapter_text)
        if i + 1 < len(sections) and sections[i + 1].start_marker:
            next_snippet = sections[i + 1].start_marker[:50]
            next_marker_pos = chapter_text.find(next_snippet)
            if next_marker_pos > start_pos:
                end_pos = next_marker_pos

        text = chapter_text[start_pos:end_pos].strip()
        if text:
            section_texts.append({
                "section_number": section.section_number,
                "section_title": section.title,
                "text": text,
            })

    # Fallback: if marker splitting produced nothing usable, chunk evenly
    if not section_texts:
        chunk_size = len(chapter_text) // 4
        for i in range(4):
            start = i * chunk_size
            end = (i + 1) * chunk_size if i < 3 else len(chapter_text)
            section_texts.append({
                "section_number": i + 1,
                "section_title": f"Section {i + 1}",
                "text": chapter_text[start:end].strip(),
            })

    return section_texts


def build_existing_graph_from_result(
    result: PipelineResult,
    user_id: str,
    session_id: str,
    existing: list = None,
) -> list:
    """Accumulate LatticeNode objects from a PipelineResult into the existing graph.

    Returns:
        Updated list of LatticeNode objects (mutates and returns `existing`).
    """
    if existing is None:
        existing = []

    for cn in result.nodes:
        uuid = cn.existing_uuid or generate_lattice_node_uuid(user_id, cn.canonical_name)
        existing.append(LatticeNode(
            uuid=uuid,
            user_id=user_id,
            canonical_name=cn.canonical_name,
            display_name=cn.display_name,
            sensitivity=cn.sensitivity,
            bandwidth=cn.bandwidth,
            automaticity=cn.automaticity,
            precision=cn.precision,
            latency=cn.latency,
            confidence=cn.confidence,
            node_type=cn.node_type,
            description=cn.description,
            exposure_count=cn.exposure_count,
            source_session_id=session_id,
        ))

    return existing


# =============================================================================
# TESTS
# =============================================================================

@pytest.mark.asyncio
@pytest.mark.timeout(900)
class TestFullPipelineE2E:
    """End-to-end tests running the pipeline against real BHI chapter data."""

    @pytest.fixture(autouse=True)
    def setup(self):
        """Set up test session ID."""
        self.session_id = f"e2e-test-{int(time.time())}"
        self.user_id = USER_ID

    # --------------------------------------------------------------------- #
    # TEST 1: The Big Test
    # --------------------------------------------------------------------- #

    async def test_inspectional_then_analytical_pipeline(self):
        """
        THE BIG TEST: Full inspectional -> analytical -> pipeline -> Neo4j flow.

        1. Fetch BHI Chapter 1 from MySQL
        2. Run inspectional read to segment the chapter
        3. Run unified pipeline per segment (shadow mode)
        4. Verify Neo4j state against gold standard thresholds
        """
        # ----------------------------------------------------------
        # Fetch chapter text
        # ----------------------------------------------------------
        chapter_title, chapter_text = fetch_chapter_text(CHAPTER_1_NUMBER)
        assert chapter_text, "Chapter text is empty"
        print(f"\n[E2E] Chapter: {chapter_title} ({len(chapter_text)} chars)")

        # ----------------------------------------------------------
        # Get lattice DB and clean state
        # ----------------------------------------------------------
        lattice_db = await get_lattice_db()
        await clean_neo4j_for_user(lattice_db, self.user_id, self.session_id)

        # ----------------------------------------------------------
        # Phase 1: Inspectional Read
        # ----------------------------------------------------------
        print("[E2E] Phase 1: Running inspectional read...")
        inspectional = await run_inspectional_read(chapter_title, chapter_text)
        sections = split_chapter_by_sections(chapter_text, inspectional)
        print(f"[E2E] Inspectional produced {len(sections)} sections")
        assert 2 <= len(sections) <= 8, f"Expected 2-8 sections, got {len(sections)}"

        # ----------------------------------------------------------
        # Phase 2: Analytical Read (segment by segment)
        # ----------------------------------------------------------
        print("[E2E] Phase 2: Running unified pipeline per section...")
        pipeline = get_pipeline()
        existing_graph: list = []
        all_results: list = []

        chapter_context = {
            "thesis": inspectional.main_thesis,
            "classification": (
                f"{inspectional.classification.kind} - "
                f"{inspectional.classification.subject}"
            ),
        }

        for section in sections:
            print(
                f"\n[E2E]   Section {section['section_number']}: "
                f"{section['section_title']}"
            )
            print(f"[E2E]   Text length: {len(section['text'])} chars")

            result = await pipeline.unified_graph_update(
                section_text=section["text"],
                user_id=self.user_id,
                session_id=self.session_id,
                section_number=section["section_number"],
                mode="shadow",
                existing_graph=existing_graph,
                chapter_context=chapter_context,
                lattice_db=lattice_db,
            )

            all_results.append(result)
            print(
                f"[E2E]   -> {len(result.nodes)} nodes, "
                f"{len(result.edges)} edges"
            )
            print(f"[E2E]   -> Timings: {result.stage_timings}")

            if result.graph_delta:
                print(
                    f"[E2E]   -> Persisted: "
                    f"{len(result.graph_delta.created_nodes)} new, "
                    f"{len(result.graph_delta.updated_nodes)} updated, "
                    f"{len(result.graph_delta.created_edges)} edges"
                )

            # Update existing graph for next section (entity resolution)
            existing_graph = build_existing_graph_from_result(
                result, self.user_id, self.session_id, existing_graph
            )

        # ==============================================================
        # VERIFICATION: Query Neo4j and validate against gold standard
        # ==============================================================
        print("\n[E2E] === VERIFICATION ===")

        # Get all nodes from Neo4j
        lattice_nodes = await lattice_db.get_user_lattice(self.user_id)
        print(f"[E2E] Neo4j lattice nodes: {len(lattice_nodes)}")

        # Get all edges from Neo4j
        all_edges = await lattice_db.get_user_concept_edges(self.user_id)
        print(f"[E2E] Neo4j concept edges: {len(all_edges)}")

        # Node type distribution
        type_counts = {"insight": 0, "framework": 0, "fact": 0}
        for node in lattice_nodes:
            nt = getattr(node, "node_type", "fact")
            if nt in type_counts:
                type_counts[nt] += 1
        print(f"[E2E] Node types: {type_counts}")

        # Edge type distribution
        edge_type_counts: dict = {}
        for edge in all_edges:
            et = getattr(edge, "type", "unknown")
            edge_type_counts[et] = edge_type_counts.get(et, 0) + 1
        print(f"[E2E] Edge types: {edge_type_counts}")

        # Property validation
        all_props_valid = True
        for node in lattice_nodes:
            for prop in [
                "sensitivity", "bandwidth", "automaticity",
                "precision", "latency",
            ]:
                val = getattr(node, prop, None)
                if val is None or val < 0.0 or val > 1.0:
                    print(
                        f"[E2E] INVALID: {node.canonical_name}.{prop} = {val}"
                    )
                    all_props_valid = False

        # Check for orphan edges
        node_uuids = {n.uuid for n in lattice_nodes}
        orphan_edges = 0
        for edge in all_edges:
            if edge.source_id not in node_uuids or edge.target_id not in node_uuids:
                orphan_edges += 1
                print(
                    f"[E2E] ORPHAN EDGE: {edge.source_id} -> {edge.target_id}"
                )

        # ==============================================================
        # ASSERTIONS (Gold Standard)
        # ==============================================================
        print("\n[E2E] === ASSERTIONS ===")

        # Nodes: Ch1 alone should produce ~12-15 nodes
        assert len(lattice_nodes) >= 8, (
            f"Expected >= 8 nodes for Ch1, got {len(lattice_nodes)}"
        )
        print(f"[E2E] OK Node count: {len(lattice_nodes)} >= 8")

        # Edges
        assert len(all_edges) >= 5, (
            f"Expected >= 5 edges for Ch1, got {len(all_edges)}"
        )
        print(f"[E2E] OK Edge count: {len(all_edges)} >= 5")

        # Node types: at least 2 of 3 types present
        types_present = sum(1 for v in type_counts.values() if v > 0)
        assert types_present >= 2, (
            f"Expected >= 2 node types, got {types_present}: {type_counts}"
        )
        print(f"[E2E] OK Node type diversity: {types_present} types present")

        # Edge types: at least 3 of 9 ADR-013 types
        valid_edge_types_used = sum(
            1 for et in edge_type_counts if et in VALID_EDGE_TYPES
        )
        assert valid_edge_types_used >= 3, (
            f"Expected >= 3 ADR-013 edge types, got {valid_edge_types_used}: "
            f"{edge_type_counts}"
        )
        print(
            f"[E2E] OK Edge type diversity: {valid_edge_types_used} ADR-013 types"
        )

        # All properties valid
        assert all_props_valid, "Some nodes have invalid property values"
        print("[E2E] OK All properties in [0.0, 1.0]")

        # No orphan edges
        assert orphan_edges == 0, f"Found {orphan_edges} orphan edges"
        print("[E2E] OK No orphan edges")

        # Stage 6 was called (graph_delta exists)
        deltas_with_persistence = [
            r for r in all_results if r.graph_delta is not None
        ]
        assert len(deltas_with_persistence) > 0, (
            "No sections persisted to Neo4j (Stage 6 not called)"
        )
        print(
            f"[E2E] OK Stage 6 persisted "
            f"{len(deltas_with_persistence)}/{len(all_results)} sections"
        )

        # ==============================================================
        # SUMMARY
        # ==============================================================
        total_created = sum(
            len(r.graph_delta.created_nodes)
            for r in all_results
            if r.graph_delta
        )
        total_updated = sum(
            len(r.graph_delta.updated_nodes)
            for r in all_results
            if r.graph_delta
        )
        total_edges_created = sum(
            len(r.graph_delta.created_edges)
            for r in all_results
            if r.graph_delta
        )
        print(f"\n[E2E] === SUMMARY ===")
        print(f"[E2E] Total nodes created: {total_created}")
        print(f"[E2E] Total nodes updated: {total_updated}")
        print(f"[E2E] Total edges created: {total_edges_created}")
        print(
            f"[E2E] Final lattice size: "
            f"{len(lattice_nodes)} nodes, {len(all_edges)} edges"
        )

        # Top nodes by average property
        if lattice_nodes:
            print(f"\n[E2E] Top 5 nodes by avg property:")
            node_avgs = []
            for node in lattice_nodes:
                avg = (
                    node.sensitivity + node.bandwidth + node.automaticity
                    + node.precision + node.latency
                ) / 5
                node_avgs.append((node.canonical_name, node.node_type, avg))
            node_avgs.sort(key=lambda x: -x[2])
            for name, ntype, avg in node_avgs[:5]:
                print(f"[E2E]   {name} ({ntype}): avg={avg:.3f}")

    # --------------------------------------------------------------------- #
    # TEST 2: Entity Resolution
    # --------------------------------------------------------------------- #

    async def test_entity_resolution_across_segments(self):
        """Verify entity resolution merges duplicate concepts across segments."""
        chapter_title, chapter_text = fetch_chapter_text(CHAPTER_1_NUMBER)
        lattice_db = await get_lattice_db()
        session_id = f"e2e-resolve-{int(time.time())}"
        await clean_neo4j_for_user(lattice_db, self.user_id, session_id)

        pipeline = get_pipeline()

        # Use first ~2000 chars as a segment (concept-rich opening)
        segment_text = chapter_text[:2000]

        # First pass
        result1 = await pipeline.unified_graph_update(
            section_text=segment_text,
            user_id=self.user_id,
            session_id=session_id,
            section_number=1,
            mode="shadow",
            existing_graph=[],
            lattice_db=lattice_db,
        )

        # Build existing graph from first pass
        existing = build_existing_graph_from_result(
            result1, self.user_id, session_id
        )
        nodes_after_pass1 = len(result1.nodes)

        # Second pass with same text -- should UPDATE not CREATE duplicates
        result2 = await pipeline.unified_graph_update(
            section_text=segment_text,
            user_id=self.user_id,
            session_id=session_id,
            section_number=2,
            mode="shadow",
            existing_graph=existing,
            lattice_db=lattice_db,
        )

        updates = [n for n in result2.nodes if n.action == "UPDATE"]
        creates = [n for n in result2.nodes if n.action == "CREATE"]

        print(f"\n[RESOLVE] Pass 1: {nodes_after_pass1} nodes")
        print(f"[RESOLVE] Pass 2: {len(updates)} updates, {len(creates)} new")

        # Entity resolution should recognize most concepts from pass 1
        assert len(updates) > 0, (
            "Entity resolution failed: no concepts recognized from first pass"
        )
        print(
            f"[RESOLVE] OK Entity resolution working: "
            f"{len(updates)} nodes updated"
        )

    # --------------------------------------------------------------------- #
    # TEST 3: Stage 6 Persistence Verification
    # --------------------------------------------------------------------- #

    async def test_stage6_persistence_verified(self):
        """Verify Stage 6 GraphDelta matches actual Neo4j state."""
        chapter_title, chapter_text = fetch_chapter_text(CHAPTER_1_NUMBER)
        lattice_db = await get_lattice_db()
        session_id = f"e2e-persist-{int(time.time())}"
        await clean_neo4j_for_user(lattice_db, self.user_id, session_id)

        pipeline = get_pipeline()

        # Run one section
        result = await pipeline.unified_graph_update(
            section_text=chapter_text[:2000],
            user_id=self.user_id,
            session_id=session_id,
            section_number=1,
            mode="shadow",
            existing_graph=[],
            lattice_db=lattice_db,
        )

        assert result.graph_delta is not None, (
            "Stage 6 did not return GraphDelta"
        )

        # Verify what the delta claims matches Neo4j
        neo4j_nodes = await lattice_db.get_user_lattice(self.user_id)
        neo4j_edges = await lattice_db.get_user_concept_edges(self.user_id)

        print(
            f"\n[PERSIST] GraphDelta: "
            f"{len(result.graph_delta.created_nodes)} created, "
            f"{len(result.graph_delta.updated_nodes)} updated, "
            f"{len(result.graph_delta.created_edges)} edges"
        )
        print(
            f"[PERSIST] Neo4j: "
            f"{len(neo4j_nodes)} nodes, {len(neo4j_edges)} edges"
        )

        # Neo4j should have at least as many nodes as the delta claims created
        assert len(neo4j_nodes) >= len(result.graph_delta.created_nodes), (
            f"Neo4j has {len(neo4j_nodes)} nodes but delta claims "
            f"{len(result.graph_delta.created_nodes)} created"
        )
        print(
            "[PERSIST] OK Neo4j node count matches or exceeds "
            "GraphDelta claims"
        )

        # Edges too
        assert len(neo4j_edges) >= len(result.graph_delta.created_edges), (
            f"Neo4j has {len(neo4j_edges)} edges but delta claims "
            f"{len(result.graph_delta.created_edges)} created"
        )
        print(
            "[PERSIST] OK Neo4j edge count matches or exceeds "
            "GraphDelta claims"
        )
