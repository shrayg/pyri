"""
Tests for BayesianUpdateService (PYR-39).

This module tests the three-step Bayesian update mechanism per ADR-014:
1. Query Relevant Prior (deterministic vector search)
2. LLM Judges Bayesian Update (5 possible outcomes)
3. Apply to Graph (deterministic operations)

The BayesianUpdateService is the core mechanism governing ALL Lattice operations.

@see PYR-39 BayesianUpdateService (ADR-014 Core)
@see ADR-014 Bayesian Update as Core Mechanism
"""

import pytest
import uuid
from datetime import datetime
from typing import List, Dict, Any
from unittest.mock import AsyncMock, MagicMock, patch

from app.schemas import LatticeNodeCompat as LatticeNodeLegacy


# =============================================================================
# TEST FIXTURES
# =============================================================================

@pytest.fixture
def user_id():
    """Test user ID - unique per test to avoid cross-contamination."""
    return f"test-user-{uuid.uuid4().hex[:8]}"


@pytest.fixture
def session_id():
    """Test session ID."""
    return "test-session-001"


@pytest.fixture
def sample_lattice() -> List[LatticeNodeLegacy]:
    """Sample user Lattice for testing."""
    return [
        LatticeNodeLegacy(
            id="node-1",
            name="Evolution as Optimizer",
            confidence_alpha=1.5,
            confidence_beta=1.0,
            prior_strength=0.0,
            evidence_weight=0.15,
            generativity=0.05,
            last_updated=datetime.utcnow(),
        ),
        LatticeNodeLegacy(
            id="node-2",
            name="Brain as Information Processor",
            confidence_alpha=1.4,
            confidence_beta=1.0,
            prior_strength=0.0,
            evidence_weight=0.12,
            generativity=0.03,
            last_updated=datetime.utcnow(),
        ),
        LatticeNodeLegacy(
            id="node-3",
            name="Valence as Navigation Signal",
            confidence_alpha=1.3,
            confidence_beta=1.0,
            prior_strength=0.0,
            evidence_weight=0.1,
            generativity=0.02,
            last_updated=datetime.utcnow(),
        ),
    ]


@pytest.fixture
def highlight_trigger():
    """Sample highlight trigger for testing."""
    return {
        "type": "highlight",
        "content": "Valence determines the direction of behavior by signaling whether stimuli are beneficial or harmful",
        "location": {
            "chapter_id": "ch-2",
            "page": 45,
            "paragraph": 3,
        },
        "chapter_context": "This chapter explores how emotions function as navigation signals, guiding organisms toward beneficial outcomes and away from harmful ones.",
    }


@pytest.fixture
def question_trigger():
    """Sample question trigger for testing."""
    return {
        "type": "question",
        "content": "How does valence relate to decision making?",
        "location": {
            "chapter_id": "ch-2",
            "page": 45,
        },
        "chapter_context": "The chapter discusses how emotional valence influences choices and behaviors.",
    }


@pytest.fixture
def comment_trigger():
    """Sample comment trigger for testing."""
    return {
        "type": "comment",
        "content": "This reminds me of how evolution shaped our emotional responses",
        "location": {
            "chapter_id": "ch-2",
            "page": 46,
        },
        "chapter_context": "The chapter connects emotional valence to evolutionary fitness.",
    }


# =============================================================================
# STEP 1 TESTS: QUERY RELEVANT PRIOR
# =============================================================================

class TestQueryRelevantPrior:
    """Tests for Step 1: Query Relevant Prior (deterministic)."""

    @pytest.mark.asyncio
    async def test_returns_relevant_nodes(self, user_id, sample_lattice, highlight_trigger):
        """Should return nodes semantically similar to the evidence."""
        from app.modules.bayesian_update_service import BayesianUpdateService

        service = BayesianUpdateService()

        # Index sample lattice nodes
        await service._index_user_lattice(user_id, sample_lattice)

        # Query relevant prior
        relevant = await service.query_relevant_prior(
            user_id=user_id,
            evidence=highlight_trigger["content"],
        )

        # Should find Valence node as most relevant
        assert len(relevant) > 0
        # Results should include the Valence node (highest similarity)
        node_names = [r["name"] for r in relevant]
        assert "Valence as Navigation Signal" in node_names

    @pytest.mark.asyncio
    async def test_respects_top_k(self, user_id, sample_lattice, highlight_trigger):
        """Should limit results to top_k."""
        from app.modules.bayesian_update_service import BayesianUpdateService

        service = BayesianUpdateService()
        await service._index_user_lattice(user_id, sample_lattice)

        relevant = await service.query_relevant_prior(
            user_id=user_id,
            evidence=highlight_trigger["content"],
            top_k=2,
        )

        assert len(relevant) <= 2

    @pytest.mark.asyncio
    async def test_filters_by_min_score(self, user_id, sample_lattice, highlight_trigger):
        """Should filter out nodes below minimum score."""
        from app.modules.bayesian_update_service import BayesianUpdateService

        service = BayesianUpdateService()
        await service._index_user_lattice(user_id, sample_lattice)

        # With high min_score, may return fewer results
        relevant = await service.query_relevant_prior(
            user_id=user_id,
            evidence="completely unrelated topic about cooking recipes",
            min_score=0.7,
        )

        for r in relevant:
            assert r["score"] >= 0.7

    @pytest.mark.asyncio
    async def test_includes_node_properties(self, user_id, sample_lattice, highlight_trigger):
        """Relevant prior should include full node properties for LLM context."""
        from app.modules.bayesian_update_service import BayesianUpdateService

        service = BayesianUpdateService()
        await service._index_user_lattice(user_id, sample_lattice)

        relevant = await service.query_relevant_prior(
            user_id=user_id,
            evidence=highlight_trigger["content"],
        )

        if len(relevant) > 0:
            node = relevant[0]
            # Should have all properties needed for LLM judgment
            assert "node_id" in node
            assert "name" in node
            assert "score" in node
            assert "confidence_alpha" in node
            assert "confidence_beta" in node
            assert "evidence_weight" in node
            assert "generativity" in node

    @pytest.mark.asyncio
    async def test_empty_lattice_returns_empty(self, highlight_trigger):
        """Empty lattice should return empty prior for a user with no indexed nodes."""
        from app.modules.vector_search import VectorSearchService

        # Create a completely fresh service instance (not singleton)
        fresh_service = VectorSearchService()

        # Use a fresh user ID that's never had nodes indexed
        fresh_user_id = f"empty-lattice-user-{uuid.uuid4().hex}"

        # Query directly using the fresh service
        relevant = await fresh_service.query_relevant_prior(
            user_id=fresh_user_id,
            query=highlight_trigger["content"],
        )

        assert relevant == []


# =============================================================================
# STEP 2 TESTS: LLM JUDGES BAYESIAN UPDATE
# =============================================================================

class TestLLMJudgesBayesianUpdate:
    """Tests for Step 2: LLM Judges Bayesian Update."""

    @pytest.mark.asyncio
    async def test_returns_valid_bayesian_update_structure(
        self, user_id, sample_lattice, highlight_trigger
    ):
        """LLM should return a valid BayesianUpdate structure."""
        from app.modules.bayesian_update_service import BayesianUpdateService

        service = BayesianUpdateService()
        await service._index_user_lattice(user_id, sample_lattice)

        prior = await service.query_relevant_prior(user_id, highlight_trigger["content"])

        update = await service.llm_judge_bayesian_update(
            prior=prior,
            evidence={
                "type": highlight_trigger["type"],
                "content": highlight_trigger["content"],
                "chapter_context": highlight_trigger["chapter_context"],
            },
        )

        # Should have required fields
        assert "reasoning" in update
        assert "outcome" in update
        assert update["outcome"] in [
            "no_change",
            "property_update",
            "confidence_update",
            "new_node",
            "new_edge",
        ]

    @pytest.mark.asyncio
    async def test_property_update_outcome(self, user_id, sample_lattice, highlight_trigger):
        """Should produce property_update when evidence strengthens understanding."""
        from app.modules.bayesian_update_service import BayesianUpdateService

        service = BayesianUpdateService()
        await service._index_user_lattice(user_id, sample_lattice)

        prior = await service.query_relevant_prior(user_id, highlight_trigger["content"])

        update = await service.llm_judge_bayesian_update(
            prior=prior,
            evidence={
                "type": "highlight",
                "content": highlight_trigger["content"],
                "chapter_context": highlight_trigger["chapter_context"],
            },
        )

        # A highlight of relevant content should typically result in property update
        # (strengthening the user's engagement with that concept)
        if update["outcome"] == "property_update":
            assert "node_updates" in update
            assert len(update["node_updates"]) > 0
            for node_update in update["node_updates"]:
                assert "node_id" in node_update
                # Should have at least one property delta
                has_delta = any(
                    key in node_update
                    for key in ["delta_confidence_alpha", "delta_evidence_weight", "delta_generativity"]
                )
                assert has_delta

    @pytest.mark.asyncio
    async def test_new_node_outcome(self, user_id, sample_lattice):
        """Should produce new_node when evidence introduces unknown concept."""
        from app.modules.bayesian_update_service import BayesianUpdateService

        service = BayesianUpdateService()
        await service._index_user_lattice(user_id, sample_lattice)

        # Evidence about a concept not in the prior
        new_concept_evidence = {
            "type": "highlight",
            "content": "Cognitive load theory explains how working memory limitations affect learning",
            "chapter_context": "The chapter introduces cognitive load as a key constraint on information processing.",
        }

        prior = await service.query_relevant_prior(user_id, new_concept_evidence["content"])

        update = await service.llm_judge_bayesian_update(
            prior=prior,
            evidence=new_concept_evidence,
        )

        # When concept is not in prior, should create new node
        if update["outcome"] == "new_node":
            assert "new_nodes" in update
            assert len(update["new_nodes"]) > 0
            for new_node in update["new_nodes"]:
                assert "name" in new_node
                # Initial properties should be moderate (newly encountered)
                assert "confidence_alpha" in new_node
                assert 1.0 <= new_node["confidence_alpha"] <= 2.0

    @pytest.mark.asyncio
    async def test_new_edge_outcome(self, user_id, sample_lattice, comment_trigger):
        """Should produce new_edge when user makes connection between concepts."""
        from app.modules.bayesian_update_service import BayesianUpdateService

        service = BayesianUpdateService()
        await service._index_user_lattice(user_id, sample_lattice)

        prior = await service.query_relevant_prior(user_id, comment_trigger["content"])

        update = await service.llm_judge_bayesian_update(
            prior=prior,
            evidence={
                "type": "comment",
                "content": comment_trigger["content"],  # Links evolution to emotions
                "chapter_context": comment_trigger["chapter_context"],
            },
        )

        # Comment making a connection might create an edge
        if update["outcome"] == "new_edge":
            assert "new_edges" in update
            assert len(update["new_edges"]) > 0
            for new_edge in update["new_edges"]:
                assert "source" in new_edge
                assert "target" in new_edge
                assert "relationship" in new_edge

    @pytest.mark.asyncio
    async def test_no_change_outcome(self, user_id, sample_lattice):
        """Should produce no_change when evidence doesn't shift the prior."""
        from app.modules.bayesian_update_service import BayesianUpdateService

        service = BayesianUpdateService()
        await service._index_user_lattice(user_id, sample_lattice)

        # Very generic evidence that doesn't add information
        trivial_evidence = {
            "type": "highlight",
            "content": "Chapter 2",  # Just chapter number, no content
            "chapter_context": "Reading chapter 2.",
        }

        prior = await service.query_relevant_prior(user_id, trivial_evidence["content"])

        update = await service.llm_judge_bayesian_update(
            prior=prior,
            evidence=trivial_evidence,
        )

        # Trivial evidence should result in no change
        # (though LLM might still find something to update)
        assert update["outcome"] in [
            "no_change",
            "property_update",
            "confidence_update",
        ]


# =============================================================================
# STEP 3 TESTS: APPLY TO GRAPH
# =============================================================================

class TestApplyToGraph:
    """Tests for Step 3: Apply to Graph (deterministic)."""

    @pytest.mark.asyncio
    async def test_property_update_applies(self, user_id, sample_lattice):
        """Property update should modify node in store."""
        from app.modules.bayesian_update_service import BayesianUpdateService

        service = BayesianUpdateService()

        # Initial state
        await service._index_user_lattice(user_id, sample_lattice)
        original_node = sample_lattice[0]

        # Apply a property update
        update = {
            "reasoning": "User highlighted content about evolution",
            "outcome": "property_update",
            "node_updates": [{
                "node_id": original_node.id,
                "delta_confidence_alpha": 0.5,
                "delta_evidence_weight": 0.02,
            }],
            "new_nodes": [],
            "new_edges": [],
        }

        result = await service.apply_bayesian_update(user_id, update)

        # Should return success
        assert result["success"] is True
        assert len(result["applied_changes"]) > 0

    @pytest.mark.asyncio
    async def test_new_node_creates_node(self, user_id, sample_lattice):
        """New node update should create node in store."""
        from app.modules.bayesian_update_service import BayesianUpdateService

        service = BayesianUpdateService()
        await service._index_user_lattice(user_id, sample_lattice)

        # Apply new node creation
        new_node_id = str(uuid.uuid4())
        update = {
            "reasoning": "User encountered cognitive load for first time",
            "outcome": "new_node",
            "node_updates": [],
            "new_nodes": [{
                "id": new_node_id,
                "name": "Cognitive Load Theory",
                "confidence_alpha": 1.5,
                "confidence_beta": 1.0,
                "prior_strength": 0.0,
                "evidence_weight": 0.1,
                "generativity": 0.0,
            }],
            "new_edges": [],
        }

        result = await service.apply_bayesian_update(user_id, update)

        assert result["success"] is True
        # New node should be in the lattice
        assert any(c["type"] == "node_created" for c in result["applied_changes"])

    @pytest.mark.asyncio
    async def test_logs_lattice_update_event(self, user_id, sample_lattice):
        """Should log LatticeUpdateEvent for audit trail."""
        from app.modules.bayesian_update_service import BayesianUpdateService

        service = BayesianUpdateService()
        await service._index_user_lattice(user_id, sample_lattice)

        update = {
            "reasoning": "Test update",
            "outcome": "property_update",
            "node_updates": [{
                "node_id": sample_lattice[0].id,
                "delta_confidence_alpha": 0.2,
            }],
            "new_nodes": [],
            "new_edges": [],
        }

        result = await service.apply_bayesian_update(user_id, update)

        # Should have logged event
        assert "event_id" in result
        assert result["event_id"] is not None


# =============================================================================
# FULL PIPELINE TESTS (TRIGGER → UPDATE → GRAPH CHANGED)
# =============================================================================

class TestFullPipeline:
    """End-to-end tests for the complete Bayesian update pipeline."""

    @pytest.mark.asyncio
    async def test_highlight_trigger_updates_lattice(
        self, user_id, session_id, sample_lattice, highlight_trigger
    ):
        """Full pipeline: highlight → Bayesian update → Lattice changed."""
        from app.modules.bayesian_update_service import BayesianUpdateService

        service = BayesianUpdateService()

        # Set up initial lattice
        await service._index_user_lattice(user_id, sample_lattice)

        # Process trigger through full pipeline
        result = await service.process_trigger(
            user_id=user_id,
            session_id=session_id,
            trigger=highlight_trigger,
            current_lattice=sample_lattice,
        )

        # Should complete successfully
        assert result["success"] is True
        assert "bayesian_update" in result
        assert "applied_changes" in result
        assert "updated_lattice" in result

        # Lattice should have changed (or explicitly no change)
        assert result["bayesian_update"]["outcome"] in [
            "no_change",
            "property_update",
            "confidence_update",
            "new_node",
            "new_edge",
        ]

    @pytest.mark.asyncio
    async def test_question_trigger_updates_lattice(
        self, user_id, session_id, sample_lattice, question_trigger
    ):
        """Full pipeline: question → Bayesian update → Lattice changed."""
        from app.modules.bayesian_update_service import BayesianUpdateService

        service = BayesianUpdateService()
        await service._index_user_lattice(user_id, sample_lattice)

        result = await service.process_trigger(
            user_id=user_id,
            session_id=session_id,
            trigger=question_trigger,
            current_lattice=sample_lattice,
        )

        assert result["success"] is True
        # Questions typically show engagement, should update properties
        assert result["bayesian_update"]["outcome"] in [
            "property_update",
            "confidence_update",
            "no_change",
        ]

    @pytest.mark.asyncio
    async def test_comment_trigger_may_create_edge(
        self, user_id, session_id, sample_lattice, comment_trigger
    ):
        """Full pipeline: comment → Bayesian update → may create edge."""
        from app.modules.bayesian_update_service import BayesianUpdateService

        service = BayesianUpdateService()
        await service._index_user_lattice(user_id, sample_lattice)

        result = await service.process_trigger(
            user_id=user_id,
            session_id=session_id,
            trigger=comment_trigger,
            current_lattice=sample_lattice,
        )

        assert result["success"] is True
        # Comments that make connections might create edges
        # (but LLM decides, so we accept any valid outcome)
        assert result["bayesian_update"]["outcome"] in [
            "no_change",
            "property_update",
            "confidence_update",
            "new_node",
            "new_edge",
        ]


# =============================================================================
# API ENDPOINT TESTS
# =============================================================================

class TestBayesianUpdateEndpoint:
    """Tests for the Bayesian update API endpoints."""

    @pytest.fixture
    def client(self):
        from fastapi.testclient import TestClient
        from app.main import app
        return TestClient(app)

    def test_process_trigger_endpoint(self, client, sample_lattice, highlight_trigger):
        """POST /dspy/bayesian-update should process trigger."""
        response = client.post("/dspy/bayesian-update", json={
            "user_id": "api-test-user",
            "session_id": "api-test-session",
            "trigger": highlight_trigger,
            "current_lattice": [n.model_dump(mode='json') for n in sample_lattice],
        })

        assert response.status_code == 200
        data = response.json()
        assert "success" in data
        assert "bayesian_update" in data
        assert "applied_changes" in data

    def test_endpoint_validates_input(self, client, sample_lattice):
        """Endpoint should validate input schema."""
        response = client.post("/dspy/bayesian-update", json={
            "user_id": "test",
            # Missing required fields
        })

        assert response.status_code == 422  # Validation error

    def test_endpoint_handles_empty_lattice(self, client, highlight_trigger):
        """Should handle empty lattice gracefully."""
        response = client.post("/dspy/bayesian-update", json={
            "user_id": "new-user",
            "session_id": "first-session",
            "trigger": highlight_trigger,
            "current_lattice": [],
        })

        assert response.status_code == 200
        data = response.json()
        assert data["success"] is True
        # Empty lattice → likely new_node outcome
        assert data["bayesian_update"]["outcome"] in ["new_node", "no_change"]


# =============================================================================
# SHADOW NODE STATUS TESTS
# =============================================================================

class TestShadowNodeStatus:
    """Tests for shadow node status updates."""

    @pytest.mark.asyncio
    async def test_shadow_status_updated_when_target_achieved(
        self, user_id, sample_lattice
    ):
        """Shadow node status should change to 'achieved' when user meets target."""
        from app.modules.bayesian_update_service import BayesianUpdateService

        service = BayesianUpdateService()
        await service._index_user_lattice(user_id, sample_lattice)

        # Simulate a shadow node (target)
        shadow_node = {
            "id": "shadow-001",
            "name": "Valence as Navigation Signal",
            "predicted_confidence_alpha": 2.0,
            "status": "active",
            "related_user_node": "node-3",
        }

        # User's node has lower confidence_alpha than predicted
        user_node = sample_lattice[2]  # Valence node with confidence_alpha=1.3

        # After update, if user reaches predicted level, status should change
        update = {
            "reasoning": "User demonstrated understanding of valence",
            "outcome": "property_update",
            "node_updates": [{
                "node_id": user_node.id,
                "delta_confidence_alpha": 1.0,  # Now 2.3, exceeds predicted 2.0
            }],
            "new_nodes": [],
            "new_edges": [],
        }

        result = await service.apply_bayesian_update(
            user_id, update, shadow_nodes=[shadow_node]
        )

        # Shadow node status should have been updated
        if "shadow_updates" in result:
            for shadow_update in result["shadow_updates"]:
                if shadow_update["id"] == "shadow-001":
                    # Status should change to achieved
                    assert shadow_update.get("new_status") == "achieved"


# =============================================================================
# EDGE CASE TESTS
# =============================================================================

class TestEdgeCases:
    """Tests for edge cases and error handling."""

    @pytest.mark.asyncio
    async def test_handles_concurrent_updates(self, user_id, sample_lattice):
        """Should handle multiple concurrent updates safely."""
        from app.modules.bayesian_update_service import BayesianUpdateService
        import asyncio

        service = BayesianUpdateService()
        await service._index_user_lattice(user_id, sample_lattice)

        # Simulate concurrent triggers
        async def process_trigger(trigger_content):
            return await service.process_trigger(
                user_id=user_id,
                session_id="concurrent-session",
                trigger={
                    "type": "highlight",
                    "content": trigger_content,
                    "chapter_context": "Testing concurrent updates",
                },
                current_lattice=sample_lattice,
            )

        # Run multiple triggers concurrently
        results = await asyncio.gather(
            process_trigger("Evolution shapes behavior"),
            process_trigger("Brain processes information"),
            process_trigger("Valence guides decisions"),
        )

        # All should complete successfully
        for result in results:
            assert result["success"] is True

    @pytest.mark.asyncio
    async def test_handles_invalid_node_id(self, user_id, sample_lattice):
        """Should handle update referencing non-existent node."""
        from app.modules.bayesian_update_service import BayesianUpdateService

        service = BayesianUpdateService()
        # Note: We don't index the lattice to avoid API calls for this test

        update = {
            "reasoning": "Update to non-existent node",
            "outcome": "property_update",
            "node_updates": [{
                "node_id": "non-existent-node-id",
                "delta_confidence_alpha": 0.5,
            }],
            "new_nodes": [],
            "new_edges": [],
        }

        result = await service.apply_bayesian_update(user_id, update)

        # Should handle gracefully (either skip or report error)
        assert "applied_changes" in result or "errors" in result

    @pytest.mark.asyncio
    async def test_handles_llm_error(self, user_id, sample_lattice, highlight_trigger):
        """Should handle LLM API errors gracefully."""
        from app.modules.bayesian_update_service import BayesianUpdateService

        service = BayesianUpdateService()
        # Note: Skip indexing to avoid network calls - mock the relevant methods

        # Mock query_relevant_prior to return sample nodes
        sample_prior = [{"node_id": "node-1", "name": "Test", "score": 0.5}]

        with patch.object(service, 'query_relevant_prior', return_value=sample_prior):
            # Mock LLM to raise error
            with patch.object(service, 'llm_judge_bayesian_update', side_effect=Exception("LLM API Error")):
                result = await service.process_trigger(
                    user_id=user_id,
                    session_id="error-session",
                    trigger=highlight_trigger,
                    current_lattice=sample_lattice,
                )

                # Should fail gracefully
                assert result["success"] is False
                assert "error" in result

    @pytest.mark.asyncio
    async def test_preserves_lattice_on_error(self, user_id, sample_lattice, highlight_trigger):
        """Lattice should remain unchanged if update fails - process_trigger returns error."""
        from app.modules.bayesian_update_service import BayesianUpdateService

        service = BayesianUpdateService()
        await service._index_user_lattice(user_id, sample_lattice)

        # Get initial node count
        initial_nodes = service.vector_service.store.get_all(user_id)
        initial_count = len(initial_nodes)

        # Force an error during apply
        with patch.object(service, 'apply_bayesian_update', side_effect=Exception("Apply Error")):
            result = await service.process_trigger(
                user_id=user_id,
                session_id="error-session",
                trigger=highlight_trigger,
                current_lattice=sample_lattice,
            )

        # Should report failure
        assert result["success"] is False

        # Node count should be unchanged
        final_nodes = service.vector_service.store.get_all(user_id)
        assert len(final_nodes) == initial_count
