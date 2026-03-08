"""
Tests for LatticeService.

@see PYR-23 LatticeService
"""

import pytest
from datetime import datetime
from fastapi.testclient import TestClient

from app.main import app
from app.schemas import (
    LatticeUpdateRequest,
    LatticeNode,
)
from app.modules.lattice_service import (
    LatticeService,
    InMemoryLatticeStore,
    get_lattice_service,
)


@pytest.fixture
def client():
    """Create test client."""
    return TestClient(app)


@pytest.fixture
def lattice_service():
    """Create LatticeService instance."""
    return get_lattice_service()


@pytest.fixture
def sample_lattice():
    """Sample user Lattice for testing."""
    return [
        LatticeNode(
            id="node-1",
            name="Intelligence",
            confidence_alpha=1.5,
            confidence_beta=1.0,
            prior_strength=0.0,
            evidence_weight=0.15,
            generativity=0.05,
            last_updated=datetime.fromisoformat("2024-01-15T09:00:00"),
        ),
        LatticeNode(
            id="node-2",
            name="Evolution",
            confidence_alpha=1.4,
            confidence_beta=1.0,
            prior_strength=0.0,
            evidence_weight=0.12,
            generativity=0.03,
            last_updated=datetime.fromisoformat("2024-01-15T09:00:00"),
        ),
    ]


class TestInMemoryLatticeStore:
    """Tests for InMemoryLatticeStore."""

    def test_empty_store_returns_empty_list(self):
        """Empty store should return empty list."""
        store = InMemoryLatticeStore()
        result = store.get_user_lattice("user-1")
        assert result == []

    def test_upsert_node_creates_node(self):
        """Upsert should create new node."""
        store = InMemoryLatticeStore()
        node = store.upsert_node("user-1", {
            "name": "TestConcept",
            "properties": {
                "confidence_alpha": 1.5,
                "confidence_beta": 1.0,
                "prior_strength": 0.0,
                "evidence_weight": 0.1,
                "generativity": 0.0
            }
        })

        assert node["name"] == "TestConcept"
        assert "id" in node
        assert "last_updated" in node

    def test_upsert_node_updates_existing(self):
        """Upsert with same ID should update node."""
        store = InMemoryLatticeStore()

        # Create
        node1 = store.upsert_node("user-1", {
            "id": "test-id",
            "name": "OriginalName",
        })

        # Update
        node2 = store.upsert_node("user-1", {
            "id": "test-id",
            "name": "UpdatedName",
        })

        assert node2["name"] == "UpdatedName"
        assert len(store.get_user_lattice("user-1")) == 1

    def test_get_node_returns_node(self):
        """Should retrieve node by ID."""
        store = InMemoryLatticeStore()
        store.upsert_node("user-1", {"id": "node-1", "name": "Test"})

        result = store.get_node("user-1", "node-1")
        assert result is not None
        assert result["name"] == "Test"

    def test_get_node_returns_none_for_missing(self):
        """Should return None for missing node."""
        store = InMemoryLatticeStore()
        result = store.get_node("user-1", "nonexistent")
        assert result is None

    def test_find_by_name_case_insensitive(self):
        """Should find node by name (case-insensitive)."""
        store = InMemoryLatticeStore()
        store.upsert_node("user-1", {"id": "node-1", "name": "TestConcept"})

        result = store.find_by_name("user-1", "testconcept")
        assert result is not None
        assert result["id"] == "node-1"

    def test_update_node_properties_merges_properties(self):
        """Should merge property updates."""
        store = InMemoryLatticeStore()
        store.upsert_node("user-1", {
            "id": "node-1",
            "name": "Test",
            "properties": {
                "confidence_alpha": 1.5,
                "confidence_beta": 1.0,
                "evidence_weight": 0.5,
                "generativity": 0.5
            }
        })

        result = store.update_node_properties("user-1", "node-1", {
            "properties": {"evidence_weight": 0.1}  # Delta
        })

        assert result["properties"]["evidence_weight"] == 0.6  # 0.5 + 0.1
        assert result["properties"]["generativity"] == 0.5  # Unchanged

    def test_update_node_properties_clamps_values(self):
        """Should clamp property values between 0 and 1."""
        store = InMemoryLatticeStore()
        store.upsert_node("user-1", {
            "id": "node-1",
            "name": "Test",
            "properties": {"evidence_weight": 0.9, "generativity": 0.1}
        })

        result = store.update_node_properties("user-1", "node-1", {
            "properties": {"evidence_weight": 0.5, "generativity": -0.5}  # Would exceed bounds
        })

        assert result["properties"]["evidence_weight"] == 1.0  # Clamped to max
        assert result["properties"]["generativity"] == 0.0  # Clamped to min

    def test_delete_node_removes_node(self):
        """Should delete node."""
        store = InMemoryLatticeStore()
        store.upsert_node("user-1", {"id": "node-1", "name": "Test"})

        deleted = store.delete_node("user-1", "node-1")
        assert deleted is True
        assert store.get_node("user-1", "node-1") is None

    def test_delete_nonexistent_returns_false(self):
        """Should return False when deleting nonexistent node."""
        store = InMemoryLatticeStore()
        deleted = store.delete_node("user-1", "nonexistent")
        assert deleted is False


class TestLatticeService:
    """Unit tests for LatticeService."""

    def test_service_initialization(self, lattice_service):
        """Service should initialize correctly."""
        assert lattice_service is not None
        assert lattice_service.store is not None
        assert lattice_service.model_config is not None

    def test_get_property_deltas_by_trigger_type(self, lattice_service):
        """Should return different deltas for different trigger types."""
        highlight_deltas = lattice_service._get_property_deltas("highlight")
        question_deltas = lattice_service._get_property_deltas("question")

        # Question should improve evidence_weight more than highlight
        assert question_deltas["evidence_weight"] > highlight_deltas["evidence_weight"]

    def test_get_initial_properties_by_trigger_type(self, lattice_service):
        """Should return different initial properties for different triggers."""
        highlight_props = lattice_service._get_initial_properties("highlight")
        comment_props = lattice_service._get_initial_properties("comment")

        # Comment shows more engagement, should start higher
        assert comment_props["evidence_weight"] > highlight_props["evidence_weight"]

    def test_compute_updates_creates_new_nodes(self, lattice_service):
        """Should create new nodes for unknown concepts."""
        current_lattice = []
        interaction = {
            "type": "highlight",
            "concepts_involved": ["NewConcept"],
        }

        changes = lattice_service._compute_updates(current_lattice, interaction)

        assert len(changes) == 1
        assert changes[0].change_type == "created"
        assert changes[0].node_name == "NewConcept"

    def test_compute_updates_updates_existing_nodes(self, lattice_service, sample_lattice):
        """Should update existing nodes for known concepts."""
        interaction = {
            "type": "question",
            "concepts_involved": ["Intelligence"],
        }

        changes = lattice_service._compute_updates(sample_lattice, interaction)

        assert len(changes) == 1
        assert changes[0].change_type == "updated"
        assert changes[0].node_id == "node-1"


class TestLatticeUpdateEndpoint:
    """Integration tests for /dspy/lattice-update endpoint."""

    def test_endpoint_returns_200(self, client, sample_lattice):
        """Endpoint should return 200 for valid request."""
        response = client.post("/dspy/lattice-update", json={
            "user_id": "user-1",
            "session_id": "sess-1",
            "current_lattice": [n.model_dump(mode='json') for n in sample_lattice],
            "interaction_type": "highlight",
            "interaction_content": "Valence is the positive or negative quality",
            "concepts_involved": ["Valence"],
            "pyri_response": "What aspects of valence interest you?",
            "intervention_type": "question",
        })
        assert response.status_code == 200

    def test_endpoint_returns_valid_schema(self, client, sample_lattice):
        """Response should match LatticeUpdateOutput schema."""
        response = client.post("/dspy/lattice-update", json={
            "user_id": "user-2",
            "session_id": "sess-2",
            "current_lattice": [n.model_dump(mode='json') for n in sample_lattice],
            "interaction_type": "question",
            "interaction_content": "What is valence?",
            "concepts_involved": ["Valence"],
            "pyri_response": "Valence refers to...",
            "intervention_type": "explain",
        })
        data = response.json()

        assert "updated_lattice" in data
        assert "changes" in data
        assert "run_id" in data
        assert "latency_ms" in data
        assert "model" in data

    def test_endpoint_creates_new_concept(self, client):
        """Should create new concept when not in lattice."""
        response = client.post("/dspy/lattice-update", json={
            "user_id": "user-3",
            "session_id": "sess-3",
            "current_lattice": [],
            "interaction_type": "highlight",
            "interaction_content": "A new concept",
            "concepts_involved": ["BrandNewConcept"],
            "pyri_response": "Tell me more",
            "intervention_type": "probe",
        })
        data = response.json()

        assert response.status_code == 200
        assert len(data["changes"]) == 1
        assert data["changes"][0]["change_type"] == "created"
        assert data["changes"][0]["node_name"] == "BrandNewConcept"

    def test_endpoint_updates_existing_concept(self, client, sample_lattice):
        """Should update existing concept when in lattice."""
        response = client.post("/dspy/lattice-update", json={
            "user_id": "user-4",
            "session_id": "sess-4",
            "current_lattice": [n.model_dump(mode='json') for n in sample_lattice],
            "interaction_type": "question",
            "interaction_content": "Tell me about intelligence",
            "concepts_involved": ["Intelligence"],
            "pyri_response": "Intelligence is...",
            "intervention_type": "explain",
        })
        data = response.json()

        assert response.status_code == 200
        assert len(data["changes"]) == 1
        assert data["changes"][0]["change_type"] == "updated"
        assert data["changes"][0]["node_name"] == "Intelligence"

    def test_endpoint_handles_multiple_concepts(self, client, sample_lattice):
        """Should handle multiple concepts in single interaction."""
        response = client.post("/dspy/lattice-update", json={
            "user_id": "user-5",
            "session_id": "sess-5",
            "current_lattice": [n.model_dump(mode='json') for n in sample_lattice],
            "interaction_type": "comment",
            "interaction_content": "Intelligence and Evolution are connected",
            "concepts_involved": ["Intelligence", "Evolution"],
            "pyri_response": "How do you see that connection?",
            "intervention_type": "probe",
        })
        data = response.json()

        assert response.status_code == 200
        assert len(data["changes"]) == 2


class TestLatticeServiceBehavior:
    """Tests for service behavior per spec."""

    @pytest.mark.asyncio
    async def test_update_lattice_returns_valid_output(self, lattice_service, sample_lattice):
        """Update should return valid LatticeUpdateOutput."""
        request = LatticeUpdateRequest(
            user_id="user-async-1",
            session_id="sess-async-1",
            current_lattice=sample_lattice,
            interaction_type="highlight",
            interaction_content="Test content",
            concepts_involved=["Intelligence"],
            pyri_response="Test response",
            intervention_type="question",
        )
        result = await lattice_service.update_lattice(request)

        assert result.updated_lattice is not None
        assert result.changes is not None
        assert result.run_id.startswith("lattice-")

    @pytest.mark.asyncio
    async def test_update_preserves_unchanged_nodes(self, lattice_service, sample_lattice):
        """Update should preserve nodes not involved in interaction."""
        request = LatticeUpdateRequest(
            user_id="user-async-2",
            session_id="sess-async-2",
            current_lattice=sample_lattice,
            interaction_type="highlight",
            interaction_content="Test content",
            concepts_involved=["Intelligence"],  # Only Intelligence, not Evolution
            pyri_response="Test response",
            intervention_type="question",
        )
        result = await lattice_service.update_lattice(request)

        # Evolution should still be in the lattice
        node_names = [n.name for n in result.updated_lattice]
        assert "Evolution" in node_names
        assert "Intelligence" in node_names

    @pytest.mark.asyncio
    async def test_property_deltas_are_applied(self, lattice_service, sample_lattice):
        """Property deltas should be applied to updated nodes."""
        original_evidence_weight = sample_lattice[0].evidence_weight

        request = LatticeUpdateRequest(
            user_id="user-async-3",
            session_id="sess-async-3",
            current_lattice=sample_lattice,
            interaction_type="question",  # Question should increase evidence_weight
            interaction_content="What about intelligence?",
            concepts_involved=["Intelligence"],
            pyri_response="Great question!",
            intervention_type="question",
        )
        result = await lattice_service.update_lattice(request)

        # Find the updated Intelligence node
        intelligence_node = next(
            (n for n in result.updated_lattice if n.name == "Intelligence"),
            None
        )
        assert intelligence_node is not None

        # Check that the change was recorded
        intelligence_change = next(
            (c for c in result.changes if c.node_name == "Intelligence"),
            None
        )
        assert intelligence_change is not None
        assert intelligence_change.new_values["evidence_weight"] > intelligence_change.previous_values["evidence_weight"]
