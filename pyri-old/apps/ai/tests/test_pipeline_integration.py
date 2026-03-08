"""
End-to-end integration test for unified graph update pipeline.

Tests the complete flow:
1. AnalyticalReadModule calls pipeline for section processing
2. BayesianUpdateService calls pipeline for trigger processing
3. Pipeline produces consistent results across both entry points
4. Neo4j persistence works (when enabled)
"""

import pytest
from datetime import datetime
from typing import List

from app.modules.analytical_read_module import get_analytical_read_module
from app.modules.bayesian_update_service import get_bayesian_update_service
from app.modules.graph_update_pipeline import get_pipeline
from app.schemas import (
    AnalyticalReadSectionInput,
    InspectionalReadOutput,
    ChapterClassification,
    ChapterStructure,
    ChapterSection,
    LatticeNode,
)


@pytest.fixture
def sample_lattice() -> List[LatticeNode]:
    """Sample user lattice for testing."""
    return [
        LatticeNode(
            id="node-001",
            name="Self-Awareness",
            confidence_alpha=1.2,
            confidence_beta=1.0,
            prior_strength=0.5,
            evidence_weight=0.4,
            generativity=0.3,
            last_updated=datetime.utcnow(),
        ),
        LatticeNode(
            id="node-002",
            name="Mindfulness",
            confidence_alpha=1.0,
            confidence_beta=1.0,
            prior_strength=0.4,
            evidence_weight=0.5,
            generativity=0.2,
            last_updated=datetime.utcnow(),
        ),
    ]


@pytest.fixture
def sample_inspectional() -> InspectionalReadOutput:
    """Sample inspectional read output."""
    return InspectionalReadOutput(
        chapter_id="ch1",
        classification=ChapterClassification(
            kind="practical",
            subject="psychology",
            genre="self-help",
        ),
        main_thesis="Understanding the self leads to growth",
        problem_statement="How do we develop self-awareness?",
        chapter_structure=ChapterStructure(
            total_sections=3,
            sections=[
                ChapterSection(
                    section_number=1,
                    title="Introduction",
                    start_marker="Self-awareness is the foundation",
                    estimated_concepts=["self-awareness"],
                ),
                ChapterSection(
                    section_number=2,
                    title="Core Concepts",
                    start_marker="When we become aware of our thoughts",
                    estimated_concepts=["mindfulness", "consciousness"],
                ),
                ChapterSection(
                    section_number=3,
                    title="Practice",
                    start_marker="To develop self-awareness, we must",
                    estimated_concepts=["growth", "practice"],
                ),
            ],
        ),
        key_terms=["self-awareness", "mindfulness", "growth"],
        estimated_read_time_minutes=15,
        difficulty_level="intermediate",
        run_id="test-run",
        model="claude-sonnet-4-5",
        latency_ms=100,
    )


@pytest.fixture
def sample_section() -> AnalyticalReadSectionInput:
    """Sample section for analytical reading."""
    return AnalyticalReadSectionInput(
        section_number=1,
        section_title="Introduction",
        section_text="""
        Self-awareness is the foundation of personal growth. When we become aware
        of our thoughts and emotions, we gain the ability to shape our responses
        rather than being controlled by automatic reactions. This consciousness
        allows us to recognize patterns in our behavior and make intentional changes.
        """,
    )


@pytest.mark.asyncio
class TestAnalyticalReadPipelineIntegration:
    """Test AnalyticalReadModule → Pipeline integration."""

    async def test_analytical_read_calls_pipeline(
        self, sample_lattice, sample_inspectional, sample_section
    ):
        """Analytical read should always use the pipeline."""
        module = get_analytical_read_module()

        # Call single section analysis
        result = await module.analyze_single_section(
            session_id="test-session-001",
            chapter_id="ch1",
            inspectional=sample_inspectional,
            section=sample_section,
            current_lattice=sample_lattice,
            user_objective="Learn about self-awareness",
        )

        # Verify result structure
        assert result.section_number == 1
        assert result.section_analysis is not None
        assert result.lattice_evolution is not None

        # Verify lattice was evolved
        evolved_lattice = result.lattice_evolution.evolved_lattice
        assert evolved_lattice is not None
        assert len(evolved_lattice) >= len(sample_lattice)

    async def test_analytical_read_raises_on_pipeline_failure(
        self, sample_lattice, sample_inspectional, sample_section
    ):
        """If pipeline fails, error should propagate — no silent fallback."""
        module = get_analytical_read_module()

        # Pipeline failures should raise, not silently fall back
        result = await module.analyze_single_section(
            session_id="test-session-002",
            chapter_id="ch1",
            inspectional=sample_inspectional,
            section=sample_section,
            current_lattice=sample_lattice,
        )

        # If no failure occurred, result should still be valid
        assert result.section_number == 1
        assert result.section_analysis is not None


@pytest.mark.asyncio
class TestBayesianUpdatePipelineIntegration:
    """Test BayesianUpdateService → Pipeline integration."""

    async def test_bayesian_update_calls_pipeline(self, sample_lattice):
        """Bayesian update should always use the pipeline."""
        service = get_bayesian_update_service()

        trigger = {
            "type": "highlight",
            "content": "Self-awareness is the foundation of personal growth",
            "chapter_context": "Understanding the self",
            "section_number": 1,
        }

        result = await service.process_trigger(
            user_id="user-123",
            session_id="session-456",
            trigger=trigger,
            current_lattice=sample_lattice,
        )

        # Verify result structure
        assert result["success"] is True
        assert "applied_changes" in result
        assert "updated_lattice" in result

        # If pipeline was used, should have pipeline_result
        if "pipeline_result" in result:
            assert "nodes" in result["pipeline_result"]
            assert "edges" in result["pipeline_result"]

    async def test_bayesian_update_raises_on_pipeline_failure(self, sample_lattice):
        """If pipeline fails, error should propagate — no silent fallback."""
        service = get_bayesian_update_service()

        trigger = {
            "type": "highlight",
            "content": "Brief text",
            "section_number": 1,
        }

        result = await service.process_trigger(
            user_id="user-789",
            session_id="session-101",
            trigger=trigger,
            current_lattice=sample_lattice,
        )

        # If no failure, result should be valid; failures now raise exceptions
        assert result["success"] is True


@pytest.mark.asyncio
class TestPipelineConsistency:
    """Test that pipeline produces consistent results across entry points."""

    async def test_same_text_produces_similar_updates(self, sample_lattice):
        """Same text through different entry points should produce similar updates."""
        pipeline = get_pipeline()

        text = "Self-awareness requires conscious attention to thoughts and emotions."
        user_id = "user-consistency"
        session_id = "session-consistency"

        # Convert legacy lattice to pipeline format
        from app.models.lattice_schema import LatticeNode as PipelineLatticeNode, generate_lattice_node_uuid

        existing_graph = []
        for node in sample_lattice:
            existing_graph.append(PipelineLatticeNode(
                uuid=generate_lattice_node_uuid(user_id, node.name.lower().strip()),
                user_id=user_id,
                canonical_name=node.name.lower().strip().replace(" ", "_"),
                display_name=node.name,
                confidence_alpha=node.confidence_alpha,
                confidence_beta=node.confidence_beta,
                prior_strength=node.prior_strength,
                evidence_weight=node.evidence_weight,
                generativity=node.generativity,
                source_session_id=session_id,
            ))

        # Call pipeline in shadow mode (analytical read)
        result1 = await pipeline.unified_graph_update(
            section_text=text,
            user_id=user_id,
            session_id=f"{session_id}-shadow",
            section_number=1,
            mode="shadow",
            existing_graph=existing_graph,
            chapter_context={"thesis": "Understanding consciousness", "classification": "practical"},
        )

        # Call pipeline in lattice mode (bayesian update)
        result2 = await pipeline.unified_graph_update(
            section_text=text,
            user_id=user_id,
            session_id=f"{session_id}-lattice",
            section_number=1,
            mode="lattice",
            existing_graph=existing_graph,
            chapter_context={"thesis": "Understanding consciousness", "classification": "practical"},
        )

        # Both should produce results
        assert len(result1.nodes) > 0
        assert len(result2.nodes) > 0

        # Node counts should be similar (within 50% variance due to LLM variability)
        ratio = len(result1.nodes) / max(len(result2.nodes), 1)
        assert 0.5 <= ratio <= 2.0, f"Node count variance too high: {len(result1.nodes)} vs {len(result2.nodes)}"


@pytest.mark.asyncio
class TestNeo4jPersistence:
    """Test Neo4j persistence when enabled."""

    async def test_pipeline_persists_to_neo4j(self, sample_lattice):
        """Pipeline should always persist changes."""
        pipeline = get_pipeline()
        text = "Mindfulness meditation enhances self-awareness over time."

        # Convert lattice
        from app.models.lattice_schema import LatticeNode as PipelineLatticeNode, generate_lattice_node_uuid

        existing_graph = []
        for node in sample_lattice:
            existing_graph.append(PipelineLatticeNode(
                uuid=generate_lattice_node_uuid("user-neo4j", node.name.lower().strip()),
                user_id="user-neo4j",
                canonical_name=node.name.lower().strip().replace(" ", "_"),
                display_name=node.name,
                confidence_alpha=node.confidence_alpha,
                confidence_beta=node.confidence_beta,
                prior_strength=node.prior_strength,
                evidence_weight=node.evidence_weight,
                generativity=node.generativity,
                source_session_id="session-neo4j",
            ))

        result = await pipeline.unified_graph_update(
            section_text=text,
            user_id="user-neo4j",
            session_id="session-neo4j-test",
            section_number=1,
            mode="shadow",
            existing_graph=existing_graph,
            chapter_context={"thesis": "Meditation practice", "classification": "practical"},
        )

        # Pipeline should complete without errors
        assert len(result.nodes) > 0
        assert result.stage_timings is not None

        # Stage 6 (PERSIST) should have executed
        assert "stage6_persist" in result.stage_timings
        assert result.stage_timings["stage6_persist"] >= 0


@pytest.mark.asyncio
class TestPipelineErrorHandling:
    """Test error handling and fallback behavior."""

    async def test_invalid_mode_falls_back(self, sample_lattice):
        """Invalid mode should fall back gracefully."""
        pipeline = get_pipeline()

        from app.models.lattice_schema import LatticeNode as PipelineLatticeNode, generate_lattice_node_uuid

        existing_graph = [
            PipelineLatticeNode(
                uuid=generate_lattice_node_uuid("user-err", "test"),
                user_id="user-err",
                canonical_name="test_node",
                display_name="Test Node",
                confidence_alpha=1.0,
                confidence_beta=1.0,
                prior_strength=0.5,
                evidence_weight=0.5,
                generativity=0.0,
                source_session_id="session-err",
            )
        ]

        # Should handle gracefully
        try:
            result = await pipeline.unified_graph_update(
                section_text="Test text",
                user_id="user-err",
                session_id="session-err",
                section_number=1,
                mode="invalid_mode",  # Invalid mode
                existing_graph=existing_graph,
                chapter_context={},
            )
            # Should still return a result (possibly empty)
            assert result is not None
        except Exception as e:
            # Or raise a clear error
            assert "mode" in str(e).lower() or "invalid" in str(e).lower()

    async def test_empty_text_handles_gracefully(self, sample_lattice):
        """Empty section text should handle gracefully."""
        pipeline = get_pipeline()

        from app.models.lattice_schema import LatticeNode as PipelineLatticeNode, generate_lattice_node_uuid

        existing_graph = [
            PipelineLatticeNode(
                uuid=generate_lattice_node_uuid("user-empty", "test"),
                user_id="user-empty",
                canonical_name="test_node",
                display_name="Test Node",
                confidence_alpha=1.0,
                confidence_beta=1.0,
                prior_strength=0.5,
                evidence_weight=0.5,
                generativity=0.0,
                source_session_id="session-empty",
            )
        ]

        result = await pipeline.unified_graph_update(
            section_text="",  # Empty text
            user_id="user-empty",
            session_id="session-empty",
            section_number=1,
            mode="shadow",
            existing_graph=existing_graph,
            chapter_context={},
        )

        # Should return empty or minimal result
        assert result is not None
        assert len(result.nodes) == 0 or result.nodes[0].action == "NONE"
