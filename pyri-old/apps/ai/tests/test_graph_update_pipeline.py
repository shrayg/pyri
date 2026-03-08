"""
Unit tests for unified graph update pipeline (WS-4).

Tests pure functions, data classes, and constants from the pipeline module.
No LLM calls or async tests needed for these components.
"""

import pytest
import math
from app.modules.graph_update_pipeline import (
    # Bounded update functions
    bounded_increase,
    bounded_decrease,
    normalize_name,
    # Constants
    PROPERTY_DEFAULTS,
    VALID_EDGE_TYPES,
    # Data classes
    SemanticBlock,
    CandidateNode,
    CandidateEdge,
    ResolvedNode,
    CalibratedNode,
    PipelineResult,
    # Pipeline class
    UnifiedGraphUpdatePipeline,
    get_pipeline,
)


class TestBoundedIncrease:
    """Test bounded_increase function with asymptotic ceiling at 1.0."""

    def test_basic_increase(self):
        """Increase from 0.5 by 0.1 should be between 0.5 and 0.6."""
        result = bounded_increase(0.5, 0.1)
        assert 0.5 < result < 0.6, f"Expected result in (0.5, 0.6), got {result}"
        # Asymptotic formula: value + (room * delta * 0.5)
        # Expected: 0.5 + (0.5 * 0.1 * 0.5) = 0.525
        assert abs(result - 0.525) < 0.001

    def test_near_ceiling(self):
        """Increase from 0.9 by 0.5 should be less than 1.0 (ceiling enforced)."""
        result = bounded_increase(0.9, 0.5)
        assert result < 1.0, f"Expected result < 1.0, got {result}"
        # Expected: 0.9 + (0.1 * 0.5 * 0.5) = 0.925
        assert abs(result - 0.925) < 0.001

    def test_from_zero(self):
        """Increase from 0.0 by 0.5 should increase significantly."""
        result = bounded_increase(0.0, 0.5)
        assert result > 0.2, f"Expected significant increase from 0, got {result}"
        # Expected: 0.0 + (1.0 * 0.5 * 0.5) = 0.25
        assert abs(result - 0.25) < 0.001

    def test_decay_factor(self):
        """Increase with decay_factor=4 should increase less than without decay."""
        without_decay = bounded_increase(0.5, 0.1, decay_factor=1)
        with_decay = bounded_increase(0.5, 0.1, decay_factor=4)
        assert with_decay < without_decay, (
            f"Expected decay to reduce increase: {with_decay} should be < {without_decay}"
        )
        # With decay: adjusted_delta = 0.1 / sqrt(4) = 0.05
        # Expected: 0.5 + (0.5 * 0.05 * 0.5) = 0.5125
        assert abs(with_decay - 0.5125) < 0.001

    def test_ceiling_enforcement(self):
        """Result should never exceed 1.0."""
        result = bounded_increase(0.95, 1.0)
        assert result <= 1.0, f"Expected ceiling at 1.0, got {result}"

    def test_large_delta(self):
        """Large delta should still respect asymptotic behavior and ceiling."""
        result = bounded_increase(0.5, 2.0)
        # Expected: 0.5 + (0.5 * 2.0 * 0.5) = 1.0 (clamped to ceiling)
        assert result == 1.0, f"Expected result to hit ceiling at 1.0, got {result}"


class TestBoundedDecrease:
    """Test bounded_decrease function with floor at 0.05."""

    def test_basic_decrease(self):
        """Decrease from 0.5 by 0.1 should be 0.4."""
        result = bounded_decrease(0.5, 0.1)
        assert abs(result - 0.4) < 0.001, f"Expected 0.4, got {result}"

    def test_below_floor(self):
        """Decrease from 0.1 by 0.2 should hit floor at 0.05."""
        result = bounded_decrease(0.1, 0.2)
        assert result == 0.05, f"Expected floor at 0.05, got {result}"

    def test_at_floor(self):
        """Decrease from 0.05 by any amount should stay at 0.05."""
        result = bounded_decrease(0.05, 0.01)
        assert result == 0.05, f"Expected floor at 0.05, got {result}"

    def test_floor_enforcement(self):
        """Result should never go below 0.05."""
        result = bounded_decrease(0.1, 1.0)
        assert result == 0.05, f"Expected floor at 0.05, got {result}"

    def test_normal_decrease(self):
        """Normal decrease without hitting floor."""
        result = bounded_decrease(0.8, 0.2)
        assert abs(result - 0.6) < 0.001, f"Expected 0.6, got {result}"


class TestNormalizeName:
    """Test normalize_name function for canonical name conversion."""

    def test_title_case(self):
        """Convert title case with spaces to snake_case."""
        result = normalize_name("Natural Selection")
        assert result == "natural_selection", f"Expected 'natural_selection', got '{result}'"

    def test_with_hyphens(self):
        """Convert hyphens to underscores."""
        result = normalize_name("  Hello-World  ")
        assert result == "hello_world", f"Expected 'hello_world', got '{result}'"

    def test_already_normalized(self):
        """Already normalized name should remain unchanged."""
        result = normalize_name("entropy")
        assert result == "entropy", f"Expected 'entropy', got '{result}'"

    def test_whitespace_stripping(self):
        """Leading/trailing whitespace should be stripped."""
        result = normalize_name("  test  ")
        assert result == "test", f"Expected 'test', got '{result}'"

    def test_multiple_spaces(self):
        """Multiple spaces should be converted to single underscore."""
        result = normalize_name("the  great  filter")
        assert result == "the__great__filter", f"Expected 'the__great__filter', got '{result}'"

    def test_mixed_case(self):
        """Mixed case should be lowercased."""
        result = normalize_name("FermiParadox")
        assert result == "fermiparadox", f"Expected 'fermiparadox', got '{result}'"


class TestPropertyDefaults:
    """Test PROPERTY_DEFAULTS constant structure and values."""

    def test_has_all_node_types(self):
        """Should have defaults for all three node types."""
        assert "insight" in PROPERTY_DEFAULTS
        assert "framework" in PROPERTY_DEFAULTS
        assert "fact" in PROPERTY_DEFAULTS

    def test_insight_defaults(self):
        """Verify insight property defaults (V3 computational properties)."""
        insight = PROPERTY_DEFAULTS["insight"]
        # V3 computational properties
        assert insight["confidence_alpha"] == 1.0
        assert insight["confidence_beta"] == 1.0
        assert insight["prior_strength"] == 0.0
        assert insight["evidence_weight"] == 0.1
        assert insight["generativity"] == 0.0

    def test_framework_defaults(self):
        """Verify framework property defaults (V3 computational properties)."""
        framework = PROPERTY_DEFAULTS["framework"]
        # V3 computational properties
        assert framework["confidence_alpha"] == 1.0
        assert framework["confidence_beta"] == 1.0
        assert framework["prior_strength"] == 0.0
        assert framework["evidence_weight"] == 0.1
        assert framework["generativity"] == 0.0

    def test_fact_defaults(self):
        """Verify fact property defaults (V3 computational properties)."""
        fact = PROPERTY_DEFAULTS["fact"]
        # V3 computational properties
        assert fact["confidence_alpha"] == 1.0
        assert fact["confidence_beta"] == 1.0
        assert fact["prior_strength"] == 0.0
        assert fact["evidence_weight"] == 0.1
        assert fact["generativity"] == 0.0

    def test_all_values_in_range(self):
        """All property default values should be between 0 and 1."""
        for node_type, properties in PROPERTY_DEFAULTS.items():
            for prop_name, value in properties.items():
                assert 0.0 <= value <= 1.0, (
                    f"{node_type}.{prop_name} = {value} is out of range [0, 1]"
                )


class TestValidEdgeTypes:
    """Test VALID_EDGE_TYPES constant."""

    def test_count(self):
        """Should contain exactly 9 edge types."""
        assert len(VALID_EDGE_TYPES) == 9, f"Expected 9 edge types, got {len(VALID_EDGE_TYPES)}"

    def test_contains_required_types(self):
        """Should contain all required ADR-013 edge types."""
        required = {
            'enables', 'precedes', 'supports', 'contradicts',
            'elaborates', 'extends', 'depends_on', 'exemplifies', 'subsumes'
        }
        assert VALID_EDGE_TYPES == required, (
            f"Edge types mismatch. Missing: {required - VALID_EDGE_TYPES}, "
            f"Extra: {VALID_EDGE_TYPES - required}"
        )


class TestSemanticBlock:
    """Test SemanticBlock data class."""

    def test_default_construction(self):
        """Default construction should have empty lists."""
        block = SemanticBlock()
        assert block.terms == []
        assert block.propositions == []
        assert block.arguments == []

    def test_with_data(self):
        """Construction with data should populate fields."""
        block = SemanticBlock(
            terms=[{"term": "entropy", "meaning": "disorder", "context": "thermodynamics"}],
            propositions=["Energy disperses over time"],
            arguments=[{"claim": "test", "premises": [], "evidence": [], "conclusion": "test"}],
        )
        assert len(block.terms) == 1
        assert block.terms[0]["term"] == "entropy"
        assert len(block.propositions) == 1
        assert len(block.arguments) == 1


class TestCandidateNode:
    """Test CandidateNode data class."""

    def test_construction(self):
        """Basic construction with required fields."""
        node = CandidateNode(
            canonical_name="test",
            display_name="Test",
            node_type="fact",
            description="A test node"
        )
        assert node.canonical_name == "test"
        assert node.display_name == "Test"
        assert node.node_type == "fact"
        assert node.description == "A test node"
        assert node.confidence == 0.7  # Default

    def test_custom_confidence(self):
        """Construction with custom confidence."""
        node = CandidateNode(
            canonical_name="test",
            display_name="Test",
            node_type="insight",
            description="desc",
            confidence=0.85
        )
        assert node.confidence == 0.85


class TestCandidateEdge:
    """Test CandidateEdge data class."""

    def test_construction_with_defaults(self):
        """Construction should use default strength and confidence."""
        edge = CandidateEdge(
            source_name="a",
            target_name="b",
            edge_type="supports"
        )
        assert edge.source_name == "a"
        assert edge.target_name == "b"
        assert edge.edge_type == "supports"
        assert edge.strength == 0.5  # Default
        assert edge.confidence == 0.5  # Default
        assert edge.evidence == ""  # Default

    def test_construction_with_custom_values(self):
        """Construction with custom strength, confidence, evidence."""
        edge = CandidateEdge(
            source_name="source",
            target_name="target",
            edge_type="contradicts",
            strength=0.8,
            confidence=0.9,
            evidence="Supporting quote"
        )
        assert edge.strength == 0.8
        assert edge.confidence == 0.9
        assert edge.evidence == "Supporting quote"


class TestResolvedNode:
    """Test ResolvedNode data class."""

    def test_create_action(self):
        """CREATE action should have no existing_uuid."""
        node = ResolvedNode(
            canonical_name="new_node",
            display_name="New Node",
            node_type="fact",
            description="A new node",
            confidence=0.7,
            action="CREATE"
        )
        assert node.action == "CREATE"
        assert node.existing_uuid is None
        assert node.exposure_count == 1  # Default

    def test_update_action(self):
        """UPDATE action should have existing_uuid."""
        node = ResolvedNode(
            canonical_name="existing_node",
            display_name="Existing Node",
            node_type="insight",
            description="An existing node",
            confidence=0.8,
            action="UPDATE",
            existing_uuid="uuid-123",
            exposure_count=5
        )
        assert node.action == "UPDATE"
        assert node.existing_uuid == "uuid-123"
        assert node.exposure_count == 5


class TestCalibratedNode:
    """Test CalibratedNode data class."""

    def test_v3_default_properties(self):
        """V3 default properties should be set."""
        node = CalibratedNode(
            canonical_name="test",
            display_name="Test",
            node_type="fact",
            description="desc",
            action="CREATE"
        )
        # V3 computational properties
        assert node.confidence_alpha == 1.0
        assert node.confidence_beta == 1.0
        assert node.prior_strength == 0.0
        assert node.evidence_weight == 0.1
        assert node.generativity == 0.0

    def test_v3_custom_properties(self):
        """V3 custom properties should be set correctly."""
        node = CalibratedNode(
            canonical_name="test",
            display_name="Test",
            node_type="insight",
            description="desc",
            action="CREATE",
            confidence_alpha=10.0,
            confidence_beta=5.0,
            prior_strength=0.6,
            evidence_weight=0.4,
            generativity=0.3,
        )
        assert node.confidence_alpha == 10.0
        assert node.confidence_beta == 5.0
        assert node.prior_strength == 0.6
        assert node.evidence_weight == 0.4
        assert node.generativity == 0.3

    def test_update_rationale(self):
        """Should have update_rationale field."""
        node = CalibratedNode(
            canonical_name="test",
            display_name="Test",
            node_type="insight",
            description="desc",
            action="UPDATE",
            existing_uuid="uuid-123",
            exposure_count=3,
            update_rationale="Re-encountered with new examples"
        )
        assert node.update_rationale == "Re-encountered with new examples"


class TestPipelineResult:
    """Test PipelineResult data class."""

    def test_empty_result(self):
        """Empty result construction."""
        result = PipelineResult(nodes=[], edges=[])
        assert result.nodes == []
        assert result.edges == []
        assert result.graph_delta is None
        assert result.stage_timings == {}

    def test_with_data(self):
        """Construction with nodes and edges."""
        node = CalibratedNode(
            canonical_name="test",
            display_name="Test",
            node_type="fact",
            description="desc",
            action="CREATE"
        )
        edge = CandidateEdge(
            source_name="a",
            target_name="b",
            edge_type="supports"
        )
        result = PipelineResult(
            nodes=[node],
            edges=[edge],
            stage_timings={"stage1": 0.5, "stage2": 1.2}
        )
        assert len(result.nodes) == 1
        assert len(result.edges) == 1
        assert result.stage_timings["stage1"] == 0.5


class TestPipelineConstruction:
    """Test UnifiedGraphUpdatePipeline construction."""

    def test_default_construction(self):
        """Pipeline should construct with default settings."""
        pipeline = UnifiedGraphUpdatePipeline()
        assert pipeline.provider == "anthropic"
        assert pipeline.llm_config is not None
        assert pipeline.vector_service is None  # Lazy init

    def test_custom_provider(self):
        """Pipeline should accept custom provider."""
        pipeline = UnifiedGraphUpdatePipeline(provider="openai")
        assert pipeline.provider == "openai"


class TestGetPipeline:
    """Test get_pipeline singleton function."""

    def test_returns_pipeline(self):
        """get_pipeline should return a pipeline instance."""
        pipeline = get_pipeline()
        assert isinstance(pipeline, UnifiedGraphUpdatePipeline)

    def test_singleton_behavior(self):
        """get_pipeline should return the same instance."""
        pipeline1 = get_pipeline()
        pipeline2 = get_pipeline()
        assert pipeline1 is pipeline2


class TestStage5Compute:
    """Test _stage5_compute deterministic Bayesian method."""

    def test_new_node_defaults(self):
        """New nodes should get Beta(1,1) prior with default V3 properties."""
        pipeline = UnifiedGraphUpdatePipeline()
        resolved = [ResolvedNode(
            canonical_name="new_concept",
            display_name="New Concept",
            node_type="fact",
            description="A new concept",
            confidence=0.7,
            action="CREATE",
            exposure_count=1,
        )]
        result = pipeline._stage5_compute(resolved, existing_graph=[], session_id="test")
        assert len(result) == 1
        node = result[0]
        assert node.confidence_alpha == 1.0
        assert node.confidence_beta == 1.0
        assert node.prior_strength == 0.0
        assert node.evidence_weight == 0.1
        assert node.generativity == 0.0
        # Conceptual maturity (fast_mapped because evidence_weight=0.1 > 0)
        assert node.conceptual_maturity == "fast_mapped"

    def test_deterministic(self):
        """Same inputs should produce same outputs (no LLM randomness)."""
        pipeline = UnifiedGraphUpdatePipeline()
        resolved = [ResolvedNode(
            canonical_name="concept_a",
            display_name="Concept A",
            node_type="insight",
            description="An insight",
            confidence=0.8,
            action="CREATE",
            exposure_count=1,
        )]
        result1 = pipeline._stage5_compute(resolved, existing_graph=[], session_id="test")
        result2 = pipeline._stage5_compute(resolved, existing_graph=[], session_id="test")
        assert result1[0].confidence_alpha == result2[0].confidence_alpha
        assert result1[0].confidence_beta == result2[0].confidence_beta
        assert result1[0].prior_strength == result2[0].prior_strength
        assert result1[0].evidence_weight == result2[0].evidence_weight
        assert result1[0].generativity == result2[0].generativity

    def test_update_node_increments(self):
        """UPDATE nodes should increment alpha and update prior_strength."""
        from app.models.lattice_schema import LatticeNode
        pipeline = UnifiedGraphUpdatePipeline()

        # Create a mock existing node
        existing = LatticeNode(
            uuid="existing-uuid",
            canonical_name="existing_concept",
            display_name="Existing Concept",
            node_type="fact",
            description="desc",
            user_id="1",
            exposure_count=5,
            confidence_alpha=5.0,
            confidence_beta=2.0,
            prior_strength=0.4,
            evidence_weight=0.3,
            generativity=0.1,
        )
        resolved = [ResolvedNode(
            canonical_name="existing_concept",
            display_name="Existing Concept",
            node_type="fact",
            description="desc updated",
            confidence=0.8,
            action="UPDATE",
            existing_uuid="existing-uuid",
            exposure_count=6,
        )]
        result = pipeline._stage5_compute(resolved, existing_graph=[existing], session_id="test")
        assert len(result) == 1
        node = result[0]
        # Alpha should increase by 1
        assert node.confidence_alpha == 6.0
        # Beta unchanged
        assert node.confidence_beta == 2.0
        # Prior should update based on exposure count
        assert node.prior_strength > 0.4  # Should increase with more exposure
        # Evidence weight unchanged (same source)
        assert node.evidence_weight == 0.3
        # Generativity unchanged in text mode
        assert node.generativity == 0.1
        # Maturity should be at least partial (alpha=6.0 > 2)
        assert node.conceptual_maturity == "partial"
