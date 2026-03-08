"""
Unit tests for SPAC V3 data models.
"""

import pytest
from app.models.spac_schema import (
    BloomLevel,
    ConceptualMaturity,
    ComputationalProperties,
    BloomQuestion,
    BloomAssessment,
    BloomProfile,
    DiagnosticResult,
    compute_maturity,
)


class TestBloomLevel:
    """Test BloomLevel enum."""

    def test_all_levels_exist(self):
        """Should have all 6 Bloom taxonomy levels."""
        levels = [e.value for e in BloomLevel]
        assert levels == ["REMEMBER", "UNDERSTAND", "APPLY", "ANALYZE", "EVALUATE", "CREATE"]

    def test_string_values(self):
        """Enum values should be uppercase strings."""
        assert BloomLevel.REMEMBER == "REMEMBER"
        assert BloomLevel.CREATE == "CREATE"


class TestComputationalProperties:
    """Test ComputationalProperties model."""

    def test_defaults(self):
        """Default properties should be Beta(1,1) uniform prior."""
        props = ComputationalProperties()
        assert props.confidence_alpha == 1.0
        assert props.confidence_beta == 1.0
        assert props.prior_strength == 0.0
        assert props.evidence_weight == 0.0
        assert props.generativity == 0.0

    def test_confidence_mean_uniform(self):
        """Beta(1,1) should have mean 0.5."""
        props = ComputationalProperties()
        assert props.confidence_mean == 0.5

    def test_confidence_mean_skewed(self):
        """Beta(8,2) should have mean 0.8."""
        props = ComputationalProperties(confidence_alpha=8.0, confidence_beta=2.0)
        assert abs(props.confidence_mean - 0.8) < 0.001

    def test_confidence_variance_decreases_with_evidence(self):
        """More observations should decrease variance."""
        few = ComputationalProperties(confidence_alpha=2.0, confidence_beta=2.0)
        many = ComputationalProperties(confidence_alpha=20.0, confidence_beta=20.0)
        assert many.confidence_variance < few.confidence_variance

    def test_validation_alpha_minimum(self):
        """Alpha must be >= 1.0."""
        with pytest.raises(Exception):
            ComputationalProperties(confidence_alpha=0.5)

    def test_validation_beta_minimum(self):
        """Beta must be >= 1.0."""
        with pytest.raises(Exception):
            ComputationalProperties(confidence_beta=0.5)

    def test_validation_ranges(self):
        """Properties must be in [0, 1] range."""
        with pytest.raises(Exception):
            ComputationalProperties(prior_strength=1.5)
        with pytest.raises(Exception):
            ComputationalProperties(evidence_weight=-0.1)
        with pytest.raises(Exception):
            ComputationalProperties(generativity=2.0)


class TestBloomQuestion:
    """Test BloomQuestion model."""

    def test_construction(self):
        """Basic construction."""
        q = BloomQuestion(
            concept_name="entropy",
            bloom_level=BloomLevel.UNDERSTAND,
            question_text="Explain what entropy means in thermodynamics."
        )
        assert q.concept_name == "entropy"
        assert q.bloom_level == BloomLevel.UNDERSTAND
        assert q.ground_truth_answer is None

    def test_with_ground_truth(self):
        """Construction with ground truth."""
        q = BloomQuestion(
            concept_name="entropy",
            bloom_level=BloomLevel.REMEMBER,
            question_text="What is entropy?",
            ground_truth_answer="A measure of disorder",
            rubric="Must mention disorder or randomness"
        )
        assert q.ground_truth_answer == "A measure of disorder"
        assert q.rubric is not None


class TestBloomAssessment:
    """Test BloomAssessment model."""

    def test_construction(self):
        """Basic construction."""
        a = BloomAssessment(
            concept_name="entropy",
            bloom_level=BloomLevel.APPLY,
            question_text="Apply entropy to information theory",
            reader_response="Entropy measures uncertainty in a message",
            score=0.75,
        )
        assert a.score == 0.75
        assert a.failure_type is None

    def test_score_range(self):
        """Score must be between 0 and 1."""
        with pytest.raises(Exception):
            BloomAssessment(
                concept_name="test",
                bloom_level=BloomLevel.REMEMBER,
                question_text="q",
                reader_response="r",
                score=1.5,
            )


class TestBloomProfile:
    """Test BloomProfile model."""

    def test_empty_profile(self):
        """Empty profile for unassessed concept."""
        profile = BloomProfile(concept_name="new_concept")
        assert profile.bloom_scores == {}
        assert not profile.cold_start
        assert profile.error is None

    def test_cold_start(self):
        """Cold start flag for sparse graph."""
        profile = BloomProfile(
            concept_name="sparse_concept",
            cold_start=True,
            bloom_scores={BloomLevel.REMEMBER: 0.8, BloomLevel.UNDERSTAND: 0.6}
        )
        assert profile.cold_start
        assert len(profile.bloom_scores) == 2


class TestDiagnosticResult:
    """Test DiagnosticResult model."""

    def test_extraction_failure(self):
        """Extraction failure classification."""
        d = DiagnosticResult(
            concept_name="test",
            failure_type="extraction",
            evidence="Graph data missing concept description"
        )
        assert d.failure_type == "extraction"
        assert d.recommendation is None

    def test_schema_failure(self):
        """Schema failure classification."""
        d = DiagnosticResult(
            concept_name="test",
            failure_type="schema",
            evidence="Properties accurate but don't predict Bloom level",
            recommendation="Consider adding contextual_sensitivity property"
        )
        assert d.failure_type == "schema"
        assert d.recommendation is not None


class TestConceptualMaturity:
    """Test ConceptualMaturity enum."""

    def test_all_levels_exist(self):
        """Should have all 5 Carey lifecycle stages."""
        from app.models.spac_schema import ConceptualMaturity
        levels = [e.value for e in ConceptualMaturity]
        assert levels == ["placeholder", "fast_mapped", "partial", "integrated", "generative"]

    def test_string_values(self):
        """Enum values should be lowercase strings."""
        from app.models.spac_schema import ConceptualMaturity
        assert ConceptualMaturity.PLACEHOLDER == "placeholder"
        assert ConceptualMaturity.GENERATIVE == "generative"


class TestComputeMaturity:
    """Test compute_maturity function with boundary values."""

    def test_placeholder_defaults(self):
        """Default V3 properties → placeholder."""
        from app.models.spac_schema import compute_maturity, ConceptualMaturity
        result = compute_maturity(1.0, 1.0, 0.0, 0.0)
        assert result == ConceptualMaturity.PLACEHOLDER

    def test_fast_mapped_first_observation(self):
        """One confirming observation → fast_mapped."""
        from app.models.spac_schema import compute_maturity, ConceptualMaturity
        result = compute_maturity(1.5, 1.0, 0.0, 0.1)
        assert result == ConceptualMaturity.FAST_MAPPED

    def test_fast_mapped_evidence_only(self):
        """evidence_weight > 0 even with alpha=1 → fast_mapped."""
        from app.models.spac_schema import compute_maturity, ConceptualMaturity
        result = compute_maturity(1.0, 1.0, 0.0, 0.1)
        assert result == ConceptualMaturity.FAST_MAPPED

    def test_partial_multiple_observations(self):
        """alpha > 2 → partial."""
        from app.models.spac_schema import compute_maturity, ConceptualMaturity
        result = compute_maturity(3.0, 1.0, 0.0, 0.1)
        assert result == ConceptualMaturity.PARTIAL

    def test_integrated_high_confidence_with_generativity(self):
        """alpha > 5, gen >= 0.2, ew >= 0.3 → integrated."""
        from app.models.spac_schema import compute_maturity, ConceptualMaturity
        result = compute_maturity(6.0, 2.0, 0.3, 0.4)
        assert result == ConceptualMaturity.INTEGRATED

    def test_generative_high_gen_high_evidence(self):
        """gen >= 0.5, ew >= 0.5 → generative."""
        from app.models.spac_schema import compute_maturity, ConceptualMaturity
        result = compute_maturity(10.0, 2.0, 0.6, 0.7)
        assert result == ConceptualMaturity.GENERATIVE

    def test_generative_threshold_boundary(self):
        """Exactly at generative threshold."""
        from app.models.spac_schema import compute_maturity, ConceptualMaturity
        result = compute_maturity(1.0, 1.0, 0.5, 0.5)
        assert result == ConceptualMaturity.GENERATIVE

    def test_integrated_not_generative(self):
        """High alpha but gen < 0.5 → integrated, not generative."""
        from app.models.spac_schema import compute_maturity, ConceptualMaturity
        result = compute_maturity(8.0, 2.0, 0.3, 0.5)
        assert result == ConceptualMaturity.INTEGRATED

    def test_partial_not_integrated(self):
        """alpha > 2 but gen < 0.2 → partial, not integrated."""
        from app.models.spac_schema import compute_maturity, ConceptualMaturity
        result = compute_maturity(6.0, 2.0, 0.1, 0.5)
        assert result == ConceptualMaturity.PARTIAL

    def test_progression(self):
        """As properties increase, maturity should advance."""
        from app.models.spac_schema import compute_maturity, ConceptualMaturity
        # Placeholder → Fast Mapped → Partial → Integrated → Generative
        assert compute_maturity(1.0, 1.0, 0.0, 0.0) == ConceptualMaturity.PLACEHOLDER
        assert compute_maturity(1.5, 1.0, 0.0, 0.1) == ConceptualMaturity.FAST_MAPPED
        assert compute_maturity(3.0, 1.0, 0.1, 0.2) == ConceptualMaturity.PARTIAL
        assert compute_maturity(6.0, 2.0, 0.3, 0.4) == ConceptualMaturity.INTEGRATED
        assert compute_maturity(10.0, 2.0, 0.6, 0.7) == ConceptualMaturity.GENERATIVE

    def test_computational_properties_property(self):
        """ComputationalProperties.conceptual_maturity property works."""
        props = ComputationalProperties()
        from app.models.spac_schema import ConceptualMaturity
        assert props.conceptual_maturity == ConceptualMaturity.PLACEHOLDER

    def test_computational_properties_high_values(self):
        """ComputationalProperties with high values → generative."""
        from app.models.spac_schema import ConceptualMaturity
        props = ComputationalProperties(
            confidence_alpha=10.0, confidence_beta=2.0,
            generativity=0.6, evidence_weight=0.7,
        )
        assert props.conceptual_maturity == ConceptualMaturity.GENERATIVE
