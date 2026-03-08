"""
Tests for TargetDeltaModule.

@see PYR-21 TargetDeltaModule
"""

import pytest
from fastapi.testclient import TestClient

from app.main import app
from app.schemas import (
    TargetDeltaRequest,
    ChapterPreReadOutput,
    KeyConcept,
    ChapterArgument,
)
from app.modules.target_delta_module import (
    TargetDeltaModule,
    get_target_delta_module,
)


@pytest.fixture
def client():
    """Create test client."""
    return TestClient(app)


@pytest.fixture
def target_delta_module():
    """Create TargetDeltaModule instance."""
    return get_target_delta_module()


@pytest.fixture
def sample_preread():
    """Sample chapter pre-read for testing."""
    return ChapterPreReadOutput(
        chapter_id="ch-1",
        key_concepts=[
            KeyConcept(
                name="Valence",
                description="Good vs bad distinction",
                importance="critical",
                page_references=[42],
            ),
            KeyConcept(
                name="Approach/Avoid",
                description="Basic behavioral binary",
                importance="important",
                page_references=[43, 44],
            ),
        ],
        main_arguments=[
            ChapterArgument(
                claim="Valence drives all behavior",
                supporting_evidence=["Bacteria example"],
                page_reference=42,
            ),
        ],
        examples=[],
        estimated_read_time_minutes=15,
        difficulty_level="intermediate",
        prerequisite_concepts=[],
        run_id="preread-test",
        latency_ms=100,
        model="test-model",
    )


@pytest.fixture
def sample_lattice():
    """Sample user Lattice for testing."""
    return [
        {
            "id": "node-1",
            "name": "Intelligence",
            "precision": 0.7,
            "sensitivity": 0.5,
            "bandwidth": 0.6,
            "last_updated": "2024-01-15T09:00:00",
        },
        {
            "id": "node-2",
            "name": "Evolution",
            "precision": 0.6,
            "sensitivity": 0.4,
            "bandwidth": 0.5,
            "last_updated": "2024-01-15T09:00:00",
        },
    ]


class TestTargetDeltaModule:
    """Unit tests for TargetDeltaModule."""

    def test_module_initialization(self, target_delta_module):
        """Module should initialize correctly."""
        assert target_delta_module is not None
        assert target_delta_module.model_config is not None

    def test_format_concepts(self, target_delta_module, sample_preread):
        """Should format concepts for prompt."""
        preread_dict = sample_preread.model_dump()
        result = target_delta_module._format_concepts(preread_dict)

        assert "Valence" in result
        assert "critical" in result
        assert "Approach/Avoid" in result

    def test_format_arguments(self, target_delta_module, sample_preread):
        """Should format arguments for prompt."""
        preread_dict = sample_preread.model_dump()
        result = target_delta_module._format_arguments(preread_dict)

        assert "Valence drives all behavior" in result

    def test_format_lattice_empty(self, target_delta_module):
        """Should handle empty Lattice."""
        result = target_delta_module._format_lattice([])
        assert "cold start" in result.lower() or "no prior knowledge" in result.lower()

    def test_format_lattice_with_nodes(self, target_delta_module, sample_lattice):
        """Should format Lattice nodes."""
        result = target_delta_module._format_lattice(sample_lattice)

        assert "Intelligence" in result
        assert "Evolution" in result
        assert "confidence" in result.lower()

    def test_parse_response_valid_json(self, target_delta_module):
        """Should parse valid JSON response."""
        json_response = '''{
            "target_concepts": [{"name": "Test", "importance": "critical"}],
            "target_connections": [],
            "engagement_signals": [],
            "intervention_priority": ["Test"]
        }'''
        result = target_delta_module._parse_response(json_response)

        assert len(result["target_concepts"]) == 1
        assert result["target_concepts"][0]["name"] == "Test"

    def test_parse_response_invalid_json(self, target_delta_module):
        """Should handle invalid JSON gracefully."""
        result = target_delta_module._parse_response("not json at all")

        assert result["target_concepts"] == []
        assert result["intervention_priority"] == []


class TestTargetDeltaEndpoint:
    """Integration tests for /dspy/target-delta endpoint."""

    def test_endpoint_returns_200(self, client, sample_preread, sample_lattice):
        """Endpoint should return 200 for valid request."""
        response = client.post("/dspy/target-delta", json={
            "session_id": "sess-1",
            "chapter_id": "ch-1",
            "chapter_preread": sample_preread.model_dump(),
            "user_lattice": sample_lattice,
        })
        assert response.status_code == 200

    def test_endpoint_returns_valid_schema(self, client, sample_preread, sample_lattice):
        """Response should match TargetDeltaOutput schema."""
        response = client.post("/dspy/target-delta", json={
            "session_id": "sess-2",
            "chapter_id": "ch-2",
            "chapter_preread": sample_preread.model_dump(),
            "user_lattice": sample_lattice,
        })
        data = response.json()

        assert "chapter_id" in data
        assert "target_concepts" in data
        assert "target_connections" in data
        assert "engagement_signals" in data
        assert "intervention_priority" in data
        assert "run_id" in data
        assert "latency_ms" in data
        assert "model" in data

    def test_endpoint_generates_targets(self, client, sample_preread, sample_lattice):
        """Should generate personalized targets."""
        response = client.post("/dspy/target-delta", json={
            "session_id": "sess-3",
            "chapter_id": "ch-3",
            "chapter_preread": sample_preread.model_dump(),
            "user_lattice": sample_lattice,
        })
        data = response.json()

        # Mock returns targets about valence
        assert len(data["target_concepts"]) > 0

    def test_endpoint_with_user_objective(self, client, sample_preread, sample_lattice):
        """Should work with optional user objective."""
        response = client.post("/dspy/target-delta", json={
            "session_id": "sess-4",
            "chapter_id": "ch-4",
            "chapter_preread": sample_preread.model_dump(),
            "user_lattice": sample_lattice,
            "user_objective": "Understand the evolution of intelligence",
        })
        assert response.status_code == 200

    def test_endpoint_with_reading_history(self, client, sample_preread, sample_lattice):
        """Should work with optional reading history."""
        response = client.post("/dspy/target-delta", json={
            "session_id": "sess-5",
            "chapter_id": "ch-5",
            "chapter_preread": sample_preread.model_dump(),
            "user_lattice": sample_lattice,
            "reading_history": ["ch-0", "ch-1"],
        })
        assert response.status_code == 200

    def test_endpoint_with_empty_lattice(self, client, sample_preread):
        """Should handle cold start (empty Lattice)."""
        response = client.post("/dspy/target-delta", json={
            "session_id": "sess-6",
            "chapter_id": "ch-6",
            "chapter_preread": sample_preread.model_dump(),
            "user_lattice": [],
        })
        assert response.status_code == 200


class TestTargetDeltaModuleBehavior:
    """Tests for module behavior per spec."""

    @pytest.mark.asyncio
    async def test_construct_returns_valid_output(
        self, target_delta_module, sample_preread, sample_lattice
    ):
        """Construct should return valid TargetDeltaOutput."""
        request = TargetDeltaRequest(
            session_id="sess-async-1",
            chapter_id="ch-async-1",
            chapter_preread=sample_preread,
            user_lattice=sample_lattice,
        )
        result = await target_delta_module.construct(request)

        assert result.chapter_id == "ch-async-1"
        assert isinstance(result.target_concepts, list)
        assert isinstance(result.target_connections, list)
        assert isinstance(result.engagement_signals, list)
        assert isinstance(result.intervention_priority, list)

    @pytest.mark.asyncio
    async def test_construct_with_minimal_input(self, target_delta_module):
        """Should handle minimal valid input."""
        minimal_preread = ChapterPreReadOutput(
            chapter_id="ch-min",
            key_concepts=[],
            main_arguments=[],
            examples=[],
            estimated_read_time_minutes=5,
            difficulty_level="beginner",
            prerequisite_concepts=[],
            run_id="min-run",
            latency_ms=50,
            model="test",
        )
        request = TargetDeltaRequest(
            session_id="sess-min",
            chapter_id="ch-min",
            chapter_preread=minimal_preread,
            user_lattice=[],
        )
        result = await target_delta_module.construct(request)

        assert result is not None
        assert result.chapter_id == "ch-min"

    @pytest.mark.asyncio
    async def test_target_concepts_have_required_fields(
        self, target_delta_module, sample_preread, sample_lattice
    ):
        """Target concepts should have all required fields."""
        request = TargetDeltaRequest(
            session_id="sess-fields",
            chapter_id="ch-fields",
            chapter_preread=sample_preread,
            user_lattice=sample_lattice,
        )
        result = await target_delta_module.construct(request)

        for concept in result.target_concepts:
            assert hasattr(concept, "name")
            assert hasattr(concept, "importance")
            assert hasattr(concept, "expected_property_deltas")
            assert hasattr(concept, "reason")

    @pytest.mark.asyncio
    async def test_engagement_signals_have_required_fields(
        self, target_delta_module, sample_preread, sample_lattice
    ):
        """Engagement signals should have all required fields."""
        request = TargetDeltaRequest(
            session_id="sess-signals",
            chapter_id="ch-signals",
            chapter_preread=sample_preread,
            user_lattice=sample_lattice,
        )
        result = await target_delta_module.construct(request)

        for signal in result.engagement_signals:
            assert hasattr(signal, "concept")
            assert hasattr(signal, "expected_signals")
            assert hasattr(signal, "severity_if_missed")
