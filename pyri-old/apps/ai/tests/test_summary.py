"""
Tests for SummaryModule.

@see PYR-22 SummaryModule
"""

import pytest
from datetime import datetime
from fastapi.testclient import TestClient

from app.main import app
from app.schemas import (
    SummaryRequest,
    TargetDeltaOutput,
    TargetConcept,
    ConversationTurn,
)
from app.modules.summary_module import (
    SummaryModule,
    get_summary_module,
)


@pytest.fixture
def client():
    """Create test client."""
    return TestClient(app)


@pytest.fixture
def summary_module():
    """Create SummaryModule instance."""
    return get_summary_module()


@pytest.fixture
def sample_transcript():
    """Sample conversation transcript for testing."""
    return [
        {
            "role": "user",
            "content": "What does valence mean?",
            "trigger_type": "question",
            "timestamp": "2024-01-15T10:00:00",
        },
        {
            "role": "pyri",
            "content": "Valence refers to the positive or negative quality of an experience.",
            "trigger_type": None,
            "timestamp": "2024-01-15T10:00:05",
        },
        {
            "role": "user",
            "content": "I highlighted this passage about approach behavior.",
            "trigger_type": "highlight",
            "timestamp": "2024-01-15T10:01:00",
        },
        {
            "role": "pyri",
            "content": "What do you find significant about approach behavior?",
            "trigger_type": None,
            "timestamp": "2024-01-15T10:01:05",
        },
    ]


@pytest.fixture
def sample_target_delta():
    """Sample target delta for testing."""
    return TargetDeltaOutput(
        chapter_id="ch-1",
        target_concepts=[
            TargetConcept(
                name="Valence",
                importance="critical",
                current_lattice_node_id=None,
                expected_property_deltas={"sensitivity": 0.15, "precision": 0.2},
                reason="Core concept",
            ),
            TargetConcept(
                name="Approach/Avoid",
                importance="important",
                current_lattice_node_id=None,
                expected_property_deltas={"sensitivity": 0.1, "precision": 0.15},
                reason="Builds on valence",
            ),
        ],
        target_connections=[],
        engagement_signals=[],
        intervention_priority=["Valence", "Approach/Avoid"],
        run_id="delta-test",
        latency_ms=100,
        model="test-model",
    )


@pytest.fixture
def sample_lattice_before():
    """Sample Lattice before session."""
    return [
        {
            "id": "node-1",
            "name": "Intelligence",
            "precision": 0.5,
            "sensitivity": 0.4,
            "bandwidth": 0.5,
            "last_updated": "2024-01-15T09:00:00",
        },
    ]


@pytest.fixture
def sample_lattice_after():
    """Sample Lattice after session."""
    return [
        {
            "id": "node-1",
            "name": "Intelligence",
            "precision": 0.55,
            "sensitivity": 0.45,
            "bandwidth": 0.52,
            "last_updated": "2024-01-15T10:30:00",
        },
        {
            "id": "node-2",
            "name": "Valence",
            "precision": 0.6,
            "sensitivity": 0.5,
            "bandwidth": 0.55,
            "last_updated": "2024-01-15T10:30:00",
        },
    ]


class TestSummaryModule:
    """Unit tests for SummaryModule."""

    def test_module_initialization(self, summary_module):
        """Module should initialize correctly."""
        assert summary_module is not None
        assert summary_module.model_config is not None

    def test_format_transcript_empty(self, summary_module):
        """Should handle empty transcript."""
        result = summary_module._format_transcript([])
        assert "no conversation" in result.lower()

    def test_format_transcript_with_turns(self, summary_module, sample_transcript):
        """Should format transcript turns."""
        result = summary_module._format_transcript(sample_transcript)

        assert "USER" in result
        assert "PYRI" in result
        assert "valence" in result.lower()

    def test_format_targets_empty(self, summary_module):
        """Should handle missing targets."""
        result = summary_module._format_targets(None)
        assert "no learning targets" in result.lower()

    def test_format_targets_with_concepts(self, summary_module, sample_target_delta):
        """Should format target concepts."""
        result = summary_module._format_targets(sample_target_delta)

        assert "Valence" in result
        assert "critical" in result.lower()

    def test_format_lattice_empty(self, summary_module):
        """Should handle empty Lattice."""
        result = summary_module._format_lattice([])
        assert "empty" in result.lower()

    def test_format_lattice_with_nodes(self, summary_module, sample_lattice_after):
        """Should format Lattice nodes."""
        result = summary_module._format_lattice(sample_lattice_after)

        assert "Intelligence" in result
        assert "Valence" in result
        assert "confidence" in result.lower()

    def test_parse_response_valid_json(self, summary_module):
        """Should parse valid JSON response."""
        json_response = '''{
            "mirror": {
                "highlights_count": 3,
                "questions_count": 2,
                "comments_count": 1,
                "total_engagement_time_minutes": 20,
                "key_moments": ["Test moment"]
            },
            "target_delta": {
                "concepts_targeted": 2,
                "concepts_engaged": 1,
                "concepts_missed": ["Test"],
                "engagement_rate": 0.5
            },
            "lattice_growth": {
                "nodes_created": 1,
                "nodes_updated": 1,
                "connections_formed": 2,
                "notable_updates": ["Created Valence node"]
            },
            "sketch_updates": {
                "patterns_identified": ["User prefers highlighting"],
                "objective_progress": "Good progress",
                "recommendations": ["Ask more questions"]
            },
            "overall_assessment": "Productive session."
        }'''
        result = summary_module._parse_response(json_response)

        assert result["mirror"]["highlights_count"] == 3
        assert result["overall_assessment"] == "Productive session."

    def test_parse_response_invalid_json(self, summary_module):
        """Should handle invalid JSON gracefully."""
        result = summary_module._parse_response("not json at all")

        assert result["mirror"]["highlights_count"] == 0
        assert "unable to generate" in result["overall_assessment"].lower()


class TestSummaryEndpoint:
    """Integration tests for /dspy/summary endpoint."""

    def test_endpoint_returns_200(
        self, client, sample_transcript, sample_target_delta,
        sample_lattice_before, sample_lattice_after
    ):
        """Endpoint should return 200 for valid request."""
        response = client.post("/dspy/summary", json={
            "session_id": "sess-1",
            "transcript": sample_transcript,
            "target_delta": sample_target_delta.model_dump(),
            "lattice_before": sample_lattice_before,
            "lattice_after": sample_lattice_after,
            "session_duration_minutes": 30,
        })
        assert response.status_code == 200

    def test_endpoint_returns_valid_schema(
        self, client, sample_transcript, sample_target_delta,
        sample_lattice_before, sample_lattice_after
    ):
        """Response should match SummaryOutput schema."""
        response = client.post("/dspy/summary", json={
            "session_id": "sess-2",
            "transcript": sample_transcript,
            "target_delta": sample_target_delta.model_dump(),
            "lattice_before": sample_lattice_before,
            "lattice_after": sample_lattice_after,
            "session_duration_minutes": 25,
        })
        data = response.json()

        assert "session_id" in data
        assert "mirror" in data
        assert "target_delta" in data
        assert "lattice_growth" in data
        assert "sketch_updates" in data
        assert "overall_assessment" in data
        assert "run_id" in data
        assert "latency_ms" in data
        assert "model" in data

    def test_endpoint_mirror_section(
        self, client, sample_transcript, sample_target_delta,
        sample_lattice_before, sample_lattice_after
    ):
        """Mirror section should have required fields."""
        response = client.post("/dspy/summary", json={
            "session_id": "sess-3",
            "transcript": sample_transcript,
            "target_delta": sample_target_delta.model_dump(),
            "lattice_before": sample_lattice_before,
            "lattice_after": sample_lattice_after,
            "session_duration_minutes": 20,
        })
        data = response.json()
        mirror = data["mirror"]

        assert "highlights_count" in mirror
        assert "questions_count" in mirror
        assert "comments_count" in mirror
        assert "total_engagement_time_minutes" in mirror
        assert "key_moments" in mirror

    def test_endpoint_with_empty_transcript(
        self, client, sample_target_delta,
        sample_lattice_before, sample_lattice_after
    ):
        """Should handle empty transcript."""
        response = client.post("/dspy/summary", json={
            "session_id": "sess-4",
            "transcript": [],
            "target_delta": sample_target_delta.model_dump(),
            "lattice_before": sample_lattice_before,
            "lattice_after": sample_lattice_after,
            "session_duration_minutes": 5,
        })
        assert response.status_code == 200

    def test_endpoint_with_empty_lattice(
        self, client, sample_transcript, sample_target_delta
    ):
        """Should handle empty Lattice (cold start)."""
        response = client.post("/dspy/summary", json={
            "session_id": "sess-5",
            "transcript": sample_transcript,
            "target_delta": sample_target_delta.model_dump(),
            "lattice_before": [],
            "lattice_after": [],
            "session_duration_minutes": 15,
        })
        assert response.status_code == 200


class TestSummaryModuleBehavior:
    """Tests for module behavior per spec."""

    @pytest.mark.asyncio
    async def test_generate_returns_valid_output(
        self, summary_module, sample_transcript, sample_target_delta,
        sample_lattice_before, sample_lattice_after
    ):
        """Generate should return valid SummaryOutput."""
        request = SummaryRequest(
            session_id="sess-async-1",
            transcript=sample_transcript,
            target_delta=sample_target_delta,
            lattice_before=sample_lattice_before,
            lattice_after=sample_lattice_after,
            session_duration_minutes=30,
        )
        result = await summary_module.generate(request)

        assert result.session_id == "sess-async-1"
        assert result.mirror is not None
        assert result.target_delta is not None
        assert result.lattice_growth is not None
        assert result.sketch_updates is not None
        assert result.overall_assessment is not None

    @pytest.mark.asyncio
    async def test_generate_with_minimal_input(self, summary_module, sample_target_delta):
        """Should handle minimal valid input."""
        request = SummaryRequest(
            session_id="sess-min",
            transcript=[],
            target_delta=sample_target_delta,
            lattice_before=[],
            lattice_after=[],
            session_duration_minutes=1,
        )
        result = await summary_module.generate(request)

        assert result is not None
        assert result.session_id == "sess-min"

    @pytest.mark.asyncio
    async def test_four_sections_present(
        self, summary_module, sample_transcript, sample_target_delta,
        sample_lattice_before, sample_lattice_after
    ):
        """All four summary sections should be present."""
        request = SummaryRequest(
            session_id="sess-sections",
            transcript=sample_transcript,
            target_delta=sample_target_delta,
            lattice_before=sample_lattice_before,
            lattice_after=sample_lattice_after,
            session_duration_minutes=25,
        )
        result = await summary_module.generate(request)

        # Mirror section
        assert result.mirror.highlights_count is not None
        assert result.mirror.questions_count is not None
        assert result.mirror.key_moments is not None

        # Target delta section
        assert result.target_delta.concepts_targeted is not None
        assert result.target_delta.engagement_rate is not None

        # Lattice growth section
        assert result.lattice_growth.nodes_created is not None
        assert result.lattice_growth.connections_formed is not None

        # Sketch updates section
        assert result.sketch_updates.patterns_identified is not None
        assert result.sketch_updates.recommendations is not None

    @pytest.mark.asyncio
    async def test_lattice_growth_tracking(
        self, summary_module, sample_transcript, sample_target_delta,
        sample_lattice_before, sample_lattice_after
    ):
        """Should track Lattice growth between before and after."""
        request = SummaryRequest(
            session_id="sess-growth",
            transcript=sample_transcript,
            target_delta=sample_target_delta,
            lattice_before=sample_lattice_before,
            lattice_after=sample_lattice_after,
            session_duration_minutes=30,
        )
        result = await summary_module.generate(request)

        # Mock returns growth metrics
        assert result.lattice_growth.nodes_created >= 0
        assert result.lattice_growth.nodes_updated >= 0
        assert isinstance(result.lattice_growth.notable_updates, list)
