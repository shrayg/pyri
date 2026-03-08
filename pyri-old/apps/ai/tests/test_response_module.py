"""
Tests for ResponseModule.

@see PYR-19 ResponseModule
"""

import pytest
from datetime import datetime
from fastapi.testclient import TestClient

from app.main import app
from app.schemas import (
    ResponseRequest,
    LatticeNode,
    ConversationTurn,
)
from app.modules.response_module import ResponseModule, get_response_module


@pytest.fixture
def client():
    """Create test client."""
    return TestClient(app)


@pytest.fixture
def response_module():
    """Create ResponseModule instance."""
    return get_response_module()


@pytest.fixture
def sample_lattice():
    """Sample user Lattice for testing."""
    return [
        LatticeNode(
            id="node-1",
            name="Evolution as Optimizer",
            sensitivity=0.5,
            bandwidth=0.4,
            precision=0.5,
            last_updated=datetime.utcnow(),
        ),
        LatticeNode(
            id="node-2",
            name="Valence as Navigation",
            sensitivity=0.6,
            bandwidth=0.5,
            precision=0.4,
            last_updated=datetime.utcnow(),
        ),
    ]


@pytest.fixture
def sample_conversation():
    """Sample conversation history for testing."""
    return [
        ConversationTurn(
            role="user",
            content="What does valence mean in this context?",
            timestamp=datetime.utcnow(),
            trigger_type="question",
        ),
        ConversationTurn(
            role="pyri",
            content="Valence refers to the positive or negative quality of an experience.",
            timestamp=datetime.utcnow(),
            trigger_type=None,
        ),
    ]


class TestResponseModuleUnit:
    """Unit tests for ResponseModule."""

    def test_module_initialization(self, response_module):
        """ResponseModule should initialize correctly."""
        assert response_module is not None
        assert response_module.model_config is not None

    def test_format_lattice_empty(self, response_module):
        """Empty Lattice should return appropriate message."""
        result = response_module._format_lattice([])
        assert "No prior knowledge" in result

    def test_format_lattice_with_nodes(self, response_module, sample_lattice):
        """Lattice with nodes should format correctly."""
        result = response_module._format_lattice(sample_lattice)
        assert "Evolution as Optimizer" in result
        assert "Valence as Navigation" in result

    def test_format_conversation_empty(self, response_module):
        """Empty conversation should return appropriate message."""
        result = response_module._format_conversation([])
        assert "No prior conversation" in result

    def test_format_conversation_with_turns(self, response_module, sample_conversation):
        """Conversation with turns should format correctly."""
        result = response_module._format_conversation(sample_conversation)
        assert "User:" in result
        assert "Pyri:" in result

    def test_parse_response_valid_json(self, response_module):
        """Should parse valid JSON response."""
        json_response = '{"response_text": "Test response", "intervention_type": "probe"}'
        result = response_module._parse_response(json_response)
        assert result["response_text"] == "Test response"
        assert result["intervention_type"] == "probe"

    def test_parse_response_markdown_wrapped(self, response_module):
        """Should parse JSON wrapped in markdown code block."""
        json_response = '```json\n{"response_text": "Test", "intervention_type": "acknowledge"}\n```'
        result = response_module._parse_response(json_response)
        assert result["response_text"] == "Test"

    def test_parse_response_invalid_json(self, response_module):
        """Should handle invalid JSON gracefully."""
        invalid_response = "This is not JSON"
        result = response_module._parse_response(invalid_response)
        assert result["response_text"] == "This is not JSON"
        assert result["intervention_type"] == "probe"


class TestResponseEndpoint:
    """Integration tests for /dspy/response endpoint."""

    def test_response_endpoint_returns_200(self, client, sample_lattice, sample_conversation):
        """Response endpoint should return 200 for valid request."""
        response = client.post("/dspy/response", json={
            "session_id": "test-session-1",
            "trigger_type": "highlight",
            "trigger_content": "Valence is what determines whether something is experienced as good or bad",
            "chapter_context": "This chapter discusses the role of valence in cognitive processing.",
            "user_lattice": [
                {
                    "id": "node-1",
                    "name": "Evolution as Optimizer",
                    "sensitivity": 0.5,
                    "bandwidth": 0.4,
                    "precision": 0.5,
                    "last_updated": datetime.utcnow().isoformat(),
                }
            ],
            "conversation_history": [],
        })
        assert response.status_code == 200

    def test_response_returns_valid_schema(self, client):
        """Response should match ResponseOutput schema."""
        response = client.post("/dspy/response", json={
            "session_id": "test-session-2",
            "trigger_type": "question",
            "trigger_content": "What is the main argument?",
            "chapter_context": "The chapter argues that...",
            "user_lattice": [],
            "conversation_history": [],
        })
        data = response.json()

        assert "response_text" in data
        assert "intervention_type" in data
        assert "lattice_updates" in data
        assert "run_id" in data
        assert "latency_ms" in data
        assert "model" in data

    def test_response_intervention_type_valid(self, client):
        """Response should have valid intervention type."""
        response = client.post("/dspy/response", json={
            "session_id": "test-session-3",
            "trigger_type": "comment",
            "trigger_content": "I think this connects to reinforcement learning",
            "chapter_context": "Chapter on learning mechanisms.",
            "user_lattice": [],
            "conversation_history": [],
        })
        data = response.json()

        valid_types = [
            "acknowledge", "probe", "crystallize_hunch", "structural_explanation",
            "analogy_extension", "list_compression", "preview_question", "context_recall"
        ]
        assert data["intervention_type"] in valid_types

    def test_response_latency_recorded(self, client):
        """Response should include latency measurement."""
        response = client.post("/dspy/response", json={
            "session_id": "test-session-4",
            "trigger_type": "highlight",
            "trigger_content": "Test highlight",
            "chapter_context": "Test context",
            "user_lattice": [],
            "conversation_history": [],
        })
        data = response.json()

        assert data["latency_ms"] >= 0
        assert data["latency_ms"] < 30000  # Should complete within 30s

    def test_response_with_empty_lattice(self, client):
        """Response should work with empty user Lattice."""
        response = client.post("/dspy/response", json={
            "session_id": "test-session-5",
            "trigger_type": "highlight",
            "trigger_content": "Test content",
            "chapter_context": "Test context",
            "user_lattice": [],
            "conversation_history": [],
        })
        assert response.status_code == 200

    def test_response_with_long_content(self, client):
        """Response should handle long trigger content."""
        long_content = "This is a very long highlight. " * 100
        response = client.post("/dspy/response", json={
            "session_id": "test-session-6",
            "trigger_type": "highlight",
            "trigger_content": long_content,
            "chapter_context": "Test context",
            "user_lattice": [],
            "conversation_history": [],
        })
        assert response.status_code == 200


class TestResponseModuleBehavior:
    """Tests for ResponseModule behavior per behavior spec."""

    @pytest.mark.asyncio
    async def test_highlight_trigger_generates_response(self, response_module, sample_lattice):
        """Highlight trigger should generate appropriate response."""
        request = ResponseRequest(
            session_id="test-1",
            trigger_type="highlight",
            trigger_content="Valence is fundamental to navigation",
            chapter_context="Chapter on valence and behavior",
            user_lattice=sample_lattice,
            conversation_history=[],
        )
        result = await response_module.generate(request)

        assert result.response_text
        assert len(result.response_text) > 0

    @pytest.mark.asyncio
    async def test_question_trigger_generates_response(self, response_module):
        """Question trigger should generate appropriate response."""
        request = ResponseRequest(
            session_id="test-2",
            trigger_type="question",
            trigger_content="What's the difference between dopamine and serotonin?",
            chapter_context="Chapter discussing neurotransmitters",
            user_lattice=[],
            conversation_history=[],
        )
        result = await response_module.generate(request)

        assert result.response_text
        assert result.intervention_type in ["structural_explanation", "probe", "acknowledge"]

    @pytest.mark.asyncio
    async def test_comment_trigger_generates_response(self, response_module):
        """Comment trigger should generate appropriate response."""
        request = ResponseRequest(
            session_id="test-3",
            trigger_type="comment",
            trigger_content="This is exactly like reinforcement learning!",
            chapter_context="Chapter on learning mechanisms",
            user_lattice=[],
            conversation_history=[],
        )
        result = await response_module.generate(request)

        assert result.response_text

    @pytest.mark.asyncio
    async def test_pyri_initiated_generates_response(self, response_module):
        """Pyri-initiated trigger should generate non-intrusive response."""
        request = ResponseRequest(
            session_id="test-4",
            trigger_type="pyri_initiated",
            trigger_content="User has been scrolling without engagement",
            chapter_context="Chapter content",
            user_lattice=[],
            conversation_history=[],
        )
        result = await response_module.generate(request)

        assert result.response_text
