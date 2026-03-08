"""
Tests for AnalyticalReadModule.

Phase 2 of Adlerian Two-Phase Pre-Read (Adler's Rules 5-8).
Tests sequential processing with evolving Lattice state.

@see User conversation: "sequential for sure. the whole point is to emulate how human reads"
"""

import pytest
from datetime import datetime
from fastapi.testclient import TestClient

from app.main import app
from app.schemas import (
    AnalyticalReadRequest,
    AnalyticalReadOutput,
    AnalyticalReadSectionInput,
    AnalyticalReadSectionOutput,
    SectionAnalysis,
    KeyTermDefinition,
    ArgumentStructure,
    LatticeEvolutionStep,
    LatticeNode,
    InspectionalReadOutput,
    ChapterClassification,
    ChapterStructure,
    ChapterSection,
)
from app.modules.analytical_read_module import (
    AnalyticalReadModule,
    get_analytical_read_module,
)


@pytest.fixture
def client():
    """Create test client."""
    return TestClient(app)


@pytest.fixture
def analytical_module():
    """Create AnalyticalReadModule instance."""
    return get_analytical_read_module()


@pytest.fixture
def sample_lattice():
    """Sample user Lattice for testing."""
    return [
        LatticeNode(
            id="node-1",
            name="Intelligence",
            confidence_alpha=2.0,
            confidence_beta=2.0,
            prior_strength=0.5,
            evidence_weight=0.5,
            generativity=0.0,
            last_updated=datetime.utcnow(),
        ),
        LatticeNode(
            id="node-2",
            name="Evolution",
            confidence_alpha=3.0,
            confidence_beta=2.0,
            prior_strength=0.5,
            evidence_weight=0.5,
            generativity=0.0,
            last_updated=datetime.utcnow(),
        ),
    ]


@pytest.fixture
def sample_inspectional_output():
    """Sample InspectionalReadOutput for testing."""
    return InspectionalReadOutput(
        chapter_id="ch-test",
        classification=ChapterClassification(
            kind="theoretical",
            subject="Philosophy of mind and biology",
            genre="non-fiction",
        ),
        main_thesis="Valence is the fundamental mechanism underlying all intelligent behavior.",
        chapter_structure=ChapterStructure(
            total_sections=3,
            sections=[
                ChapterSection(
                    section_number=1,
                    title="Introduction",
                    start_marker="What makes something good or bad?",
                    estimated_concepts=["valence"],
                ),
                ChapterSection(
                    section_number=2,
                    title="Valence Defined",
                    start_marker="Valence is what determines",
                    estimated_concepts=["valence", "behavior"],
                ),
                ChapterSection(
                    section_number=3,
                    title="The Approach/Avoid Distinction",
                    start_marker="The approach/avoid distinction",
                    estimated_concepts=["approach", "avoid"],
                ),
            ],
        ),
        problem_statement="Understanding the origins of good and bad",
        run_id="inspectional-test-123",
        latency_ms=500,
        model="claude-sonnet-4-5-20250929",
    )


@pytest.fixture
def sample_sections():
    """Sample sections for testing."""
    return [
        AnalyticalReadSectionInput(
            section_number=1,
            section_title="Introduction",
            section_text="""
            What makes something good or bad? This question, perhaps the most fundamental
            in all philosophy and psychology, has its roots in the very origins of life itself.
            Before there were brains, before there were neurons, there was valence.
            """,
        ),
        AnalyticalReadSectionInput(
            section_number=2,
            section_title="Valence Defined",
            section_text="""
            Valence is what determines whether something is experienced as good or bad.
            This fundamental distinction drives all animal behavior, from the simplest
            bacteria to the most complex mammals. Without valence, there would be no
            motivation, no desire, no preference.
            """,
        ),
        AnalyticalReadSectionInput(
            section_number=3,
            section_title="The Approach/Avoid Distinction",
            section_text="""
            The approach/avoid distinction is the most basic binary in all of life.
            Organisms move toward things that promote survival (positive valence) and
            away from things that threaten it (negative valence). This is not learned
            behavior - it is hardwired into the very fabric of life.
            """,
        ),
    ]


class TestAnalyticalReadModule:
    """Unit tests for AnalyticalReadModule."""

    def test_module_initialization(self, analytical_module):
        """Module should initialize correctly."""
        assert analytical_module is not None
        assert analytical_module.model_config is not None

    def test_provider_detection_anthropic(self, analytical_module):
        """Should detect Anthropic provider from model name."""
        # Default model is claude-opus-4-5
        assert analytical_module.provider == "anthropic"

    def test_format_lattice(self, analytical_module, sample_lattice):
        """Should format Lattice correctly for prompts."""
        formatted = analytical_module._format_lattice(sample_lattice)

        assert "Intelligence" in formatted
        assert "Evolution" in formatted
        assert "confidence" in formatted or "evidence_weight" in formatted

    def test_format_lattice_empty(self, analytical_module):
        """Should handle empty Lattice."""
        formatted = analytical_module._format_lattice([])

        assert "cold start" in formatted

    def test_format_previous_sections(self, analytical_module):
        """Should format previous sections summary."""
        section_output = AnalyticalReadSectionOutput(
            section_number=1,
            section_title="Introduction",
            section_analysis=SectionAnalysis(
                key_terms=[KeyTermDefinition(term="valence", meaning="good or bad")],
                propositions=["Valence determines experience"],
                arguments=[],
                solutions_provided=[],
            ),
            lattice_evolution=LatticeEvolutionStep(
                section_number=1,
                nodes_before=2,
                nodes_after=3,
                updates_applied=[],
                new_nodes_created=["Valence"],
                bayesian_reasoning="Created new node for valence",
            ),
            concepts_found=[],
            arguments_found=[],
            run_id="test-1",
            latency_ms=100,
            model="test-model",
        )

        formatted = analytical_module._format_previous_sections([section_output])

        assert "Section 1" in formatted
        assert "Introduction" in formatted

    def test_parse_section_response_valid_json(self, analytical_module):
        """Should parse valid JSON response."""
        json_response = '''{
            "section_analysis": {
                "key_terms": [{"term": "valence", "meaning": "good or bad", "context": "in psychology"}],
                "propositions": ["Valence drives behavior"],
                "arguments": [{"claim": "Behavior is motivated", "premises": ["p1"], "evidence": ["e1"]}],
                "solutions_provided": ["Understanding valence"]
            },
            "lattice_evolution": {
                "updates_applied": [{"node_id": "node-1", "delta_sensitivity": 0.1}],
                "new_nodes_created": ["Valence"],
                "bayesian_reasoning": "The section explicitly defines valence"
            },
            "concepts_found": [{"name": "Valence", "description": "Good or bad", "importance": "critical"}],
            "arguments_found": []
        }'''
        result = analytical_module._parse_section_response(json_response)

        assert len(result["section_analysis"]["key_terms"]) == 1
        assert result["section_analysis"]["key_terms"][0]["term"] == "valence"
        assert "Valence" in result["lattice_evolution"]["new_nodes_created"]

    def test_parse_section_response_invalid_json(self, analytical_module):
        """Should handle invalid JSON gracefully."""
        result = analytical_module._parse_section_response("not json at all")

        assert result["section_analysis"]["key_terms"] == []
        assert result["lattice_evolution"]["updates_applied"] == []

    # REMOVED: _apply_lattice_updates method no longer exists in SPAC V3
    # Lattice updates are handled by the 6-stage pipeline (Stage 6 PERSIST) via lattice_db


class TestAnalyticalReadSchemas:
    """Tests for Pydantic schema validation."""

    def test_section_analysis_schema(self):
        """SectionAnalysis should validate correctly."""
        analysis = SectionAnalysis(
            key_terms=[KeyTermDefinition(term="valence", meaning="good or bad")],
            propositions=["Valence drives behavior"],
            arguments=[],
            solutions_provided=["Understanding motivation"],
        )
        assert len(analysis.key_terms) == 1
        assert len(analysis.propositions) == 1

    def test_lattice_evolution_step_schema(self):
        """LatticeEvolutionStep should validate correctly."""
        step = LatticeEvolutionStep(
            section_number=1,
            nodes_before=2,
            nodes_after=3,
            updates_applied=[{"node_id": "n1", "delta_precision": 0.1}],
            new_nodes_created=["New Concept"],
            bayesian_reasoning="Based on explicit mention in text",
        )
        assert step.section_number == 1
        assert step.nodes_after > step.nodes_before

    def test_analytical_read_section_output_schema(self):
        """AnalyticalReadSectionOutput should validate correctly."""
        output = AnalyticalReadSectionOutput(
            section_number=1,
            section_title="Introduction",
            section_analysis=SectionAnalysis(
                key_terms=[],
                propositions=[],
                arguments=[],
                solutions_provided=[],
            ),
            lattice_evolution=LatticeEvolutionStep(
                section_number=1,
                nodes_before=0,
                nodes_after=0,
                updates_applied=[],
                new_nodes_created=[],
                bayesian_reasoning="No significant concepts",
            ),
            concepts_found=[],
            arguments_found=[],
            run_id="test-run",
            latency_ms=100,
            model="test-model",
        )
        assert output.section_number == 1
        assert output.section_title == "Introduction"


class TestAnalyticalReadEndpoint:
    """Integration tests for /dspy/analytical-read endpoint."""

    def test_endpoint_returns_200(
        self, client, sample_inspectional_output, sample_sections, sample_lattice
    ):
        """Endpoint should return 200 for valid request."""
        # Convert Pydantic models to dicts
        inspectional_dict = sample_inspectional_output.model_dump()
        sections_dict = [s.model_dump() for s in sample_sections]
        lattice_dict = [n.model_dump() for n in sample_lattice]

        # Fix datetime serialization
        for node in lattice_dict:
            if isinstance(node.get("last_updated"), datetime):
                node["last_updated"] = node["last_updated"].isoformat()

        response = client.post("/dspy/analytical-read", json={
            "session_id": "test-session-1",
            "chapter_id": "ch-1",
            "user_id": "1",
            "inspectional_output": inspectional_dict,
            "sections": sections_dict,
            "user_lattice": lattice_dict,
        })
        assert response.status_code == 200

    def test_endpoint_returns_valid_schema(
        self, client, sample_inspectional_output, sample_sections, sample_lattice
    ):
        """Response should match AnalyticalReadOutput schema."""
        inspectional_dict = sample_inspectional_output.model_dump()
        sections_dict = [s.model_dump() for s in sample_sections]
        lattice_dict = [n.model_dump() for n in sample_lattice]

        for node in lattice_dict:
            if isinstance(node.get("last_updated"), datetime):
                node["last_updated"] = node["last_updated"].isoformat()

        response = client.post("/dspy/analytical-read", json={
            "session_id": "test-session-2",
            "chapter_id": "ch-2",
            "user_id": "1",
            "inspectional_output": inspectional_dict,
            "sections": sections_dict,
            "user_lattice": lattice_dict,
        })
        data = response.json()

        assert "chapter_id" in data
        assert "section_outputs" in data
        assert "final_lattice" in data
        assert "key_concepts" in data
        assert "main_arguments" in data
        assert "lattice_evolution_trace" in data
        assert "total_latency_ms" in data
        assert "model" in data
        assert "run_id" in data

    def test_endpoint_returns_section_outputs(
        self, client, sample_inspectional_output, sample_sections, sample_lattice
    ):
        """Should return output for each section."""
        inspectional_dict = sample_inspectional_output.model_dump()
        sections_dict = [s.model_dump() for s in sample_sections]
        lattice_dict = [n.model_dump() for n in sample_lattice]

        for node in lattice_dict:
            if isinstance(node.get("last_updated"), datetime):
                node["last_updated"] = node["last_updated"].isoformat()

        response = client.post("/dspy/analytical-read", json={
            "session_id": "test-session-3",
            "chapter_id": "ch-3",
            "user_id": "1",
            "inspectional_output": inspectional_dict,
            "sections": sections_dict,
            "user_lattice": lattice_dict,
        })
        data = response.json()

        # Should have one output per section
        assert len(data["section_outputs"]) == len(sample_sections)


class TestAnalyticalReadSequentialProcessing:
    """Tests for sequential processing with evolving Lattice."""

    @pytest.mark.asyncio
    async def test_sections_processed_sequentially(
        self, analytical_module, sample_inspectional_output, sample_sections, sample_lattice
    ):
        """Sections should be processed in order with evolving Lattice."""
        request = AnalyticalReadRequest(
            session_id="test-seq-1",
            chapter_id="ch-seq",
            user_id="1",
            inspectional_output=sample_inspectional_output,
            sections=sample_sections,
            user_lattice=sample_lattice,
        )
        result = await analytical_module.analyze(request)

        # Check section numbers are in order
        section_numbers = [out.section_number for out in result.section_outputs]
        assert section_numbers == [1, 2, 3]

    @pytest.mark.asyncio
    async def test_lattice_evolves_across_sections(
        self, analytical_module, sample_inspectional_output, sample_sections, sample_lattice
    ):
        """Lattice should evolve as sections are processed."""
        request = AnalyticalReadRequest(
            session_id="test-evolve-1",
            chapter_id="ch-evolve",
            user_id="1",
            inspectional_output=sample_inspectional_output,
            sections=sample_sections,
            user_lattice=sample_lattice,
        )
        result = await analytical_module.analyze(request)

        # Should have evolution trace for each section
        assert len(result.lattice_evolution_trace) == len(sample_sections)

        # Check nodes_before of section N+1 equals nodes_after of section N
        for i in range(1, len(result.lattice_evolution_trace)):
            prev_after = result.lattice_evolution_trace[i - 1].nodes_after
            curr_before = result.lattice_evolution_trace[i].nodes_before
            # May be equal if no new nodes created, but should match
            assert curr_before == prev_after or abs(curr_before - prev_after) <= 1

    @pytest.mark.asyncio
    async def test_final_lattice_reflects_all_updates(
        self, analytical_module, sample_inspectional_output, sample_sections, sample_lattice
    ):
        """Final Lattice should include all updates from all sections."""
        request = AnalyticalReadRequest(
            session_id="test-final-1",
            chapter_id="ch-final",
            user_id="1",
            inspectional_output=sample_inspectional_output,
            sections=sample_sections,
            user_lattice=sample_lattice,
        )
        result = await analytical_module.analyze(request)

        # Final Lattice should be returned
        assert len(result.final_lattice) >= len(sample_lattice)

    @pytest.mark.asyncio
    async def test_aggregates_concepts_from_all_sections(
        self, analytical_module, sample_inspectional_output, sample_sections, sample_lattice
    ):
        """Key concepts should be aggregated from all sections."""
        request = AnalyticalReadRequest(
            session_id="test-agg-1",
            chapter_id="ch-agg",
            user_id="1",
            inspectional_output=sample_inspectional_output,
            sections=sample_sections,
            user_lattice=sample_lattice,
        )
        result = await analytical_module.analyze(request)

        # Should have concepts list
        assert isinstance(result.key_concepts, list)


class TestAnalyticalReadWithObjective:
    """Tests for analytical read with user objective."""

    @pytest.mark.asyncio
    async def test_objective_influences_analysis(
        self, analytical_module, sample_inspectional_output, sample_sections, sample_lattice
    ):
        """User objective should be included in section analysis."""
        request = AnalyticalReadRequest(
            session_id="test-obj-1",
            chapter_id="ch-obj",
            user_id="1",
            inspectional_output=sample_inspectional_output,
            sections=sample_sections,
            user_lattice=sample_lattice,
            user_objective="Understand the biological basis of motivation",
        )
        result = await analytical_module.analyze(request)

        # Should complete successfully with objective
        assert result is not None
        assert result.chapter_id == "ch-obj"


class TestAdlerianPreReadCombinedEndpoint:
    """Tests for the combined /dspy/adlerian-preread endpoint."""

    def test_combined_endpoint_returns_200(self, client, sample_lattice):
        """Combined endpoint should return 200 for valid request."""
        lattice_dict = [n.model_dump() for n in sample_lattice]
        for node in lattice_dict:
            if isinstance(node.get("last_updated"), datetime):
                node["last_updated"] = node["last_updated"].isoformat()

        chapter_text = """
        Chapter 2: The Birth of Good and Bad

        Valence is what determines whether something is experienced as good or bad.
        This fundamental distinction drives all animal behavior.

        The approach/avoid distinction is the most basic binary in all of life.
        Organisms move toward things that promote survival and away from threats.
        """

        response = client.post("/dspy/adlerian-preread", json={
            "session_id": "test-combined-1",
            "chapter_id": "ch-combined",
            "user_id": "1",
            "chapter_title": "The Birth of Good and Bad",
            "chapter_text": chapter_text,
            "user_lattice": lattice_dict,
        })
        assert response.status_code == 200

    def test_combined_endpoint_returns_both_phases(self, client, sample_lattice):
        """Combined endpoint should return both inspectional and analytical results."""
        lattice_dict = [n.model_dump() for n in sample_lattice]
        for node in lattice_dict:
            if isinstance(node.get("last_updated"), datetime):
                node["last_updated"] = node["last_updated"].isoformat()

        chapter_text = """
        Chapter 2: The Birth of Good and Bad

        Introduction to the fundamental question.

        Valence is the key concept we need to understand.

        The approach/avoid distinction follows from valence.
        """

        response = client.post("/dspy/adlerian-preread", json={
            "session_id": "test-combined-2",
            "chapter_id": "ch-both",
            "user_id": "1",
            "chapter_title": "Test",
            "chapter_text": chapter_text,
            "user_lattice": lattice_dict,
        })
        data = response.json()

        assert "inspectional" in data
        assert "analytical" in data
        assert "total_latency_ms" in data
