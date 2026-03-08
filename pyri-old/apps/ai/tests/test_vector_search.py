"""
Tests for Vector Search Service (PYR-40).

This module tests the vector search capabilities required for Step 1 of the
Bayesian Update mechanism (ADR-014: "Query Relevant Prior").

The vector search service must:
1. Generate embeddings for Lattice node text
2. Store embeddings alongside node data
3. Retrieve semantically similar nodes given a query
4. Support efficient retrieval at scale (100-1000 nodes per user)

@see PYR-40 Vector Search Exploration
@see ADR-014 Bayesian Update as Core Mechanism
"""

import pytest
import numpy as np
from datetime import datetime
from typing import List, Optional
from unittest.mock import AsyncMock, MagicMock, patch

from app.schemas import LatticeNodeCompat as LatticeNodeLegacy


# =============================================================================
# TEST FIXTURES
# =============================================================================

@pytest.fixture
def sample_nodes() -> List[LatticeNodeLegacy]:
    """Sample nodes for testing semantic search."""
    return [
        LatticeNodeLegacy(
            id="node-1",
            name="Intelligence",
            confidence_alpha=1.2,
            confidence_beta=1.0,
            prior_strength=0.5,
            evidence_weight=0.4,
            generativity=0.3,
            last_updated=datetime.utcnow(),
        ),
        LatticeNodeLegacy(
            id="node-2",
            name="Evolution",
            confidence_alpha=1.0,
            confidence_beta=1.0,
            prior_strength=0.4,
            evidence_weight=0.5,
            generativity=0.2,
            last_updated=datetime.utcnow(),
        ),
        LatticeNodeLegacy(
            id="node-3",
            name="Natural Selection",
            confidence_alpha=1.0,
            confidence_beta=1.2,
            prior_strength=0.5,
            evidence_weight=0.6,
            generativity=0.1,
            last_updated=datetime.utcnow(),
        ),
        LatticeNodeLegacy(
            id="node-4",
            name="Cognitive Bias",
            confidence_alpha=1.4,
            confidence_beta=1.0,
            prior_strength=0.3,
            evidence_weight=0.4,
            generativity=0.4,
            last_updated=datetime.utcnow(),
        ),
        LatticeNodeLegacy(
            id="node-5",
            name="Artificial Intelligence",
            confidence_alpha=1.0,
            confidence_beta=1.4,
            prior_strength=0.6,
            evidence_weight=0.5,
            generativity=0.5,
            last_updated=datetime.utcnow(),
        ),
    ]


@pytest.fixture
def extended_nodes() -> List[LatticeNodeLegacy]:
    """Extended node set for performance testing (100 nodes)."""
    concepts = [
        "Consciousness", "Perception", "Memory", "Learning", "Emotion",
        "Motivation", "Attention", "Language", "Reasoning", "Decision Making",
        "Problem Solving", "Creativity", "Social Cognition", "Theory of Mind",
        "Metacognition", "Executive Function", "Working Memory", "Long-term Memory",
        "Semantic Memory", "Episodic Memory", "Procedural Memory", "Implicit Learning",
        "Explicit Learning", "Classical Conditioning", "Operant Conditioning",
        "Neural Plasticity", "Synaptic Pruning", "Myelination", "Neurogenesis",
        "Brain Development", "Cognitive Development", "Moral Development",
        "Emotional Intelligence", "Social Intelligence", "Multiple Intelligences",
        "General Intelligence", "Fluid Intelligence", "Crystallized Intelligence",
        "Processing Speed", "Pattern Recognition", "Analogical Reasoning",
        "Deductive Reasoning", "Inductive Reasoning", "Abductive Reasoning",
        "Heuristics", "Bounded Rationality", "Prospect Theory", "Utility Theory",
        "Game Theory", "Nash Equilibrium", "Prisoner's Dilemma", "Public Goods",
        "Common Knowledge", "Mutual Belief", "Shared Intentionality",
        "Joint Attention", "Imitation", "Mirror Neurons", "Empathy", "Sympathy",
        "Compassion", "Altruism", "Cooperation", "Competition", "Conflict Resolution",
        "Negotiation", "Persuasion", "Social Influence", "Conformity", "Obedience",
        "Group Dynamics", "Social Identity", "Self-concept", "Self-esteem",
        "Self-efficacy", "Locus of Control", "Attribution Theory", "Fundamental Attribution Error",
        "Confirmation Bias", "Availability Heuristic", "Representativeness Heuristic",
        "Anchoring Bias", "Framing Effect", "Sunk Cost Fallacy", "Endowment Effect",
        "Status Quo Bias", "Loss Aversion", "Risk Perception", "Uncertainty",
        "Ambiguity Tolerance", "Cognitive Load", "Information Processing",
        "Mental Models", "Schema Theory", "Prototype Theory", "Exemplar Theory",
        "Categorization", "Conceptual Metaphor", "Embodied Cognition", "Distributed Cognition",
    ]

    nodes = []
    for i, concept in enumerate(concepts):
        nodes.append(LatticeNodeLegacy(
            id=f"node-{i+1}",
            name=concept,
            confidence_alpha=1.0 + (i % 5) * 0.2,
            confidence_beta=1.0 + (i % 4) * 0.2,
            prior_strength=0.3 + (i % 5) * 0.1,
            evidence_weight=0.4 + (i % 4) * 0.1,
            generativity=0.2 + (i % 6) * 0.1,
            last_updated=datetime.utcnow(),
        ))
    return nodes


# =============================================================================
# UNIT TESTS - EMBEDDING GENERATION
# =============================================================================

class TestEmbeddingGeneration:
    """Tests for embedding generation functionality."""

    @pytest.mark.asyncio
    async def test_generate_embedding_for_text(self):
        """Should generate embedding vector for text."""
        from app.modules.vector_search import VectorSearchService

        service = VectorSearchService()
        text = "Intelligence is the ability to acquire and apply knowledge"

        embedding = await service.generate_embedding(text)

        assert embedding is not None
        assert isinstance(embedding, list)
        assert len(embedding) > 0
        # OpenAI text-embedding-3-small produces 1536 dimensions
        assert len(embedding) == 1536

    @pytest.mark.asyncio
    async def test_generate_embeddings_batch(self):
        """Should generate embeddings for multiple texts efficiently."""
        from app.modules.vector_search import VectorSearchService

        service = VectorSearchService()
        texts = [
            "Evolution is the process of biological change",
            "Natural Selection drives adaptation",
            "Cognitive Bias affects decision making",
        ]

        embeddings = await service.generate_embeddings_batch(texts)

        assert len(embeddings) == 3
        for emb in embeddings:
            assert len(emb) == 1536

    @pytest.mark.asyncio
    async def test_embedding_consistency(self):
        """Same text should produce consistent embeddings."""
        from app.modules.vector_search import VectorSearchService

        service = VectorSearchService()
        text = "Intelligence and learning are related concepts"

        emb1 = await service.generate_embedding(text)
        emb2 = await service.generate_embedding(text)

        # Embeddings should be identical or nearly identical
        similarity = service.cosine_similarity(emb1, emb2)
        assert similarity > 0.99


# =============================================================================
# UNIT TESTS - SIMILARITY CALCULATION
# =============================================================================

class TestSimilarityCalculation:
    """Tests for similarity calculation."""

    def test_cosine_similarity_identical_vectors(self):
        """Identical vectors should have similarity of 1.0."""
        from app.modules.vector_search import VectorSearchService

        service = VectorSearchService()
        vec = [0.1, 0.2, 0.3, 0.4, 0.5]

        similarity = service.cosine_similarity(vec, vec)

        assert abs(similarity - 1.0) < 0.0001

    def test_cosine_similarity_orthogonal_vectors(self):
        """Orthogonal vectors should have similarity of 0.0."""
        from app.modules.vector_search import VectorSearchService

        service = VectorSearchService()
        vec1 = [1, 0, 0]
        vec2 = [0, 1, 0]

        similarity = service.cosine_similarity(vec1, vec2)

        assert abs(similarity - 0.0) < 0.0001

    def test_cosine_similarity_opposite_vectors(self):
        """Opposite vectors should have similarity of -1.0."""
        from app.modules.vector_search import VectorSearchService

        service = VectorSearchService()
        vec1 = [1, 0, 0]
        vec2 = [-1, 0, 0]

        similarity = service.cosine_similarity(vec1, vec2)

        assert abs(similarity - (-1.0)) < 0.0001


# =============================================================================
# UNIT TESTS - IN-MEMORY VECTOR STORE
# =============================================================================

class TestInMemoryVectorStore:
    """Tests for in-memory vector store."""

    @pytest.mark.asyncio
    async def test_store_node_embedding(self, sample_nodes):
        """Should store node with its embedding."""
        from app.modules.vector_search import InMemoryVectorStore, VectorSearchService

        store = InMemoryVectorStore()
        service = VectorSearchService()

        node = sample_nodes[0]
        embedding = await service.generate_embedding(node.name)

        store.upsert("user-1", node.id, node.name, embedding)

        result = store.get("user-1", node.id)
        assert result is not None
        assert result["name"] == node.name
        assert len(result["embedding"]) == 1536

    @pytest.mark.asyncio
    async def test_store_multiple_nodes(self, sample_nodes):
        """Should store multiple nodes for a user."""
        from app.modules.vector_search import InMemoryVectorStore, VectorSearchService

        store = InMemoryVectorStore()
        service = VectorSearchService()

        for node in sample_nodes:
            embedding = await service.generate_embedding(node.name)
            store.upsert("user-1", node.id, node.name, embedding)

        all_nodes = store.get_all("user-1")
        assert len(all_nodes) == len(sample_nodes)

    def test_delete_node(self):
        """Should delete node from store."""
        from app.modules.vector_search import InMemoryVectorStore

        store = InMemoryVectorStore()
        store.upsert("user-1", "node-1", "Test Concept", [0.1] * 1536)

        deleted = store.delete("user-1", "node-1")

        assert deleted is True
        assert store.get("user-1", "node-1") is None

    def test_user_isolation(self):
        """Different users should have isolated stores."""
        from app.modules.vector_search import InMemoryVectorStore

        store = InMemoryVectorStore()
        store.upsert("user-1", "node-1", "User1 Concept", [0.1] * 1536)
        store.upsert("user-2", "node-1", "User2 Concept", [0.2] * 1536)

        user1_node = store.get("user-1", "node-1")
        user2_node = store.get("user-2", "node-1")

        assert user1_node["name"] == "User1 Concept"
        assert user2_node["name"] == "User2 Concept"


# =============================================================================
# INTEGRATION TESTS - SEMANTIC SEARCH
# =============================================================================

class TestSemanticSearch:
    """Integration tests for semantic search functionality."""

    @pytest.mark.asyncio
    async def test_search_returns_semantically_similar_nodes(self, sample_nodes):
        """Search should return semantically similar nodes."""
        from app.modules.vector_search import VectorSearchService

        service = VectorSearchService()

        # Index all sample nodes
        for node in sample_nodes:
            await service.index_node("user-1", node)

        # Search for something related to AI
        results = await service.search("user-1", "machine learning and AI", top_k=3)

        assert len(results) > 0
        # "Artificial Intelligence" should be most similar
        assert results[0]["node_id"] == "node-5"  # AI node
        # Intelligence should also be in top results
        node_ids = [r["node_id"] for r in results]
        assert "node-1" in node_ids  # Intelligence

    @pytest.mark.asyncio
    async def test_search_returns_relevance_scores(self, sample_nodes):
        """Search results should include relevance scores."""
        from app.modules.vector_search import VectorSearchService

        service = VectorSearchService()

        for node in sample_nodes:
            await service.index_node("user-1", node)

        results = await service.search("user-1", "biological evolution", top_k=3)

        assert len(results) > 0
        for result in results:
            assert "score" in result
            assert 0 <= result["score"] <= 1

    @pytest.mark.asyncio
    async def test_search_respects_top_k(self, sample_nodes):
        """Search should respect top_k limit."""
        from app.modules.vector_search import VectorSearchService

        service = VectorSearchService()

        for node in sample_nodes:
            await service.index_node("user-1", node)

        results = await service.search("user-1", "cognition", top_k=2)

        assert len(results) <= 2

    @pytest.mark.asyncio
    async def test_search_empty_store_returns_empty(self):
        """Search on empty store should return empty list."""
        from app.modules.vector_search import VectorSearchService

        service = VectorSearchService()

        results = await service.search("user-1", "any query", top_k=5)

        assert results == []

    @pytest.mark.asyncio
    async def test_search_finds_related_concepts(self, sample_nodes):
        """Search should find conceptually related nodes."""
        from app.modules.vector_search import VectorSearchService

        service = VectorSearchService()

        for node in sample_nodes:
            await service.index_node("user-1", node)

        # "Natural Selection" and "Evolution" should be related
        results = await service.search("user-1", "Darwin's theory of evolution", top_k=3)

        node_ids = [r["node_id"] for r in results]
        # Both Evolution and Natural Selection should be in results
        assert "node-2" in node_ids or "node-3" in node_ids


# =============================================================================
# PERFORMANCE TESTS
# =============================================================================

class TestPerformance:
    """Performance tests for vector search at scale."""

    @pytest.mark.asyncio
    @pytest.mark.slow
    async def test_index_100_nodes_performance(self, extended_nodes):
        """Should index 100 nodes within acceptable time."""
        from app.modules.vector_search import VectorSearchService
        import time

        service = VectorSearchService()

        start_time = time.time()

        for node in extended_nodes:
            await service.index_node("user-1", node)

        elapsed = time.time() - start_time

        # Should complete in under 30 seconds (accounts for API latency)
        assert elapsed < 30, f"Indexing 100 nodes took {elapsed:.2f}s"

        # Verify all nodes were indexed
        results = await service.search("user-1", "test", top_k=100)
        assert len(results) == 100

    @pytest.mark.asyncio
    @pytest.mark.slow
    async def test_search_100_nodes_latency(self, extended_nodes):
        """Search should be fast even with 100 nodes."""
        from app.modules.vector_search import VectorSearchService
        import time

        service = VectorSearchService()

        # Index all nodes first
        for node in extended_nodes:
            await service.index_node("user-1", node)

        # Measure search latency
        start_time = time.time()
        results = await service.search("user-1", "cognitive psychology", top_k=10)
        elapsed = time.time() - start_time

        # Search should complete in under 500ms
        assert elapsed < 0.5, f"Search took {elapsed*1000:.2f}ms"
        assert len(results) == 10


# =============================================================================
# BAYESIAN UPDATE INTEGRATION TESTS
# =============================================================================

class TestBayesianUpdateIntegration:
    """Tests for integration with Bayesian Update flow (ADR-014 Step 1)."""

    @pytest.mark.asyncio
    async def test_query_relevant_prior(self, sample_nodes):
        """Step 1: Query should return relevant prior nodes for Bayesian update."""
        from app.modules.vector_search import VectorSearchService

        service = VectorSearchService()

        # Index nodes (simulating existing Lattice)
        for node in sample_nodes:
            await service.index_node("user-1", node)

        # User highlights text about "thinking patterns"
        user_content = "This reminds me of how we develop thinking patterns over time"

        # Step 1: Query relevant prior
        relevant_prior = await service.query_relevant_prior(
            user_id="user-1",
            query=user_content,
            top_k=3,
            min_score=0.3,
        )

        assert len(relevant_prior) > 0
        # Results should include node details needed for LLM judgment
        for node_info in relevant_prior:
            assert "node_id" in node_info
            assert "name" in node_info
            assert "score" in node_info

    @pytest.mark.asyncio
    async def test_query_relevant_prior_filters_by_score(self, sample_nodes):
        """Should filter out nodes below minimum score threshold."""
        from app.modules.vector_search import VectorSearchService

        service = VectorSearchService()

        for node in sample_nodes:
            await service.index_node("user-1", node)

        # Query with high minimum score
        results = await service.query_relevant_prior(
            user_id="user-1",
            query="random unrelated query about cooking recipes",
            top_k=5,
            min_score=0.7,  # High threshold
        )

        # Unrelated query should return few or no results above threshold
        for result in results:
            assert result["score"] >= 0.7

    @pytest.mark.asyncio
    async def test_query_relevant_prior_returns_enriched_data(self, sample_nodes):
        """Query should return enriched node data for LLM context."""
        from app.modules.vector_search import VectorSearchService

        service = VectorSearchService()

        for node in sample_nodes:
            await service.index_node("user-1", node)

        results = await service.query_relevant_prior(
            user_id="user-1",
            query="understanding intelligence",
            top_k=3,
        )

        assert len(results) > 0
        # Each result should have all properties needed for Bayesian update
        result = results[0]
        assert "node_id" in result
        assert "name" in result
        assert "score" in result
        assert "confidence_alpha" in result
        assert "confidence_beta" in result
        assert "prior_strength" in result


# =============================================================================
# API ENDPOINT TESTS
# =============================================================================

class TestVectorSearchEndpoint:
    """Tests for vector search API endpoints."""

    @pytest.fixture
    def client(self):
        from fastapi.testclient import TestClient
        from app.main import app
        return TestClient(app)

    def test_index_endpoint_accepts_node(self, client, sample_nodes):
        """POST /dspy/vector/index should index a node."""
        node = sample_nodes[0]
        response = client.post("/dspy/vector/index", json={
            "user_id": "user-1",
            "node_id": node.id,
            "name": node.name,
            "confidence_alpha": node.confidence_alpha,
            "confidence_beta": node.confidence_beta,
            "prior_strength": node.prior_strength,
            "evidence_weight": node.evidence_weight,
            "generativity": node.generativity,
        })

        assert response.status_code == 200
        data = response.json()
        assert data["success"] is True
        assert data["node_id"] == node.id

    def test_search_endpoint_returns_results(self, client, sample_nodes):
        """POST /dspy/vector/search should return search results."""
        # First index some nodes
        for node in sample_nodes:
            client.post("/dspy/vector/index", json={
                "user_id": "user-1",
                "node_id": node.id,
                "name": node.name,
                "confidence_alpha": node.confidence_alpha,
                "confidence_beta": node.confidence_beta,
                "prior_strength": node.prior_strength,
                "evidence_weight": node.evidence_weight,
                "generativity": node.generativity,
            })

        # Then search
        response = client.post("/dspy/vector/search", json={
            "user_id": "user-1",
            "query": "artificial intelligence",
            "top_k": 3,
        })

        assert response.status_code == 200
        data = response.json()
        assert "results" in data
        assert len(data["results"]) <= 3

    def test_query_prior_endpoint(self, client, sample_nodes):
        """POST /dspy/vector/query-prior should return enriched results."""
        # Index nodes
        for node in sample_nodes:
            client.post("/dspy/vector/index", json={
                "user_id": "user-1",
                "node_id": node.id,
                "name": node.name,
                "confidence_alpha": node.confidence_alpha,
                "confidence_beta": node.confidence_beta,
                "prior_strength": node.prior_strength,
                "evidence_weight": node.evidence_weight,
                "generativity": node.generativity,
            })

        # Query prior
        response = client.post("/dspy/vector/query-prior", json={
            "user_id": "user-1",
            "query": "evolution and adaptation",
            "top_k": 3,
            "min_score": 0.3,
        })

        assert response.status_code == 200
        data = response.json()
        assert "results" in data
        for result in data["results"]:
            assert "node_id" in result
            assert "name" in result
            assert "score" in result
            assert "confidence_alpha" in result
            assert "confidence_beta" in result
            assert "prior_strength" in result


# =============================================================================
# ERROR HANDLING TESTS
# =============================================================================

class TestErrorHandling:
    """Tests for error handling and edge cases."""

    @pytest.mark.asyncio
    async def test_handles_empty_text(self):
        """Should handle empty text gracefully."""
        from app.modules.vector_search import VectorSearchService

        service = VectorSearchService()

        # Empty text should either raise or return empty/default
        with pytest.raises(ValueError):
            await service.generate_embedding("")

    @pytest.mark.asyncio
    async def test_handles_very_long_text(self):
        """Should handle very long text (truncation if needed)."""
        from app.modules.vector_search import VectorSearchService

        service = VectorSearchService()

        # Generate a very long text
        long_text = "Intelligence " * 5000  # ~50k characters

        # Should not raise, may truncate
        embedding = await service.generate_embedding(long_text)
        assert len(embedding) == 1536

    @pytest.mark.asyncio
    async def test_handles_special_characters(self):
        """Should handle text with special characters."""
        from app.modules.vector_search import VectorSearchService

        service = VectorSearchService()

        text_with_special = "Intelligence: α → β (x² + y²) = 🧠"

        embedding = await service.generate_embedding(text_with_special)
        assert len(embedding) == 1536

    @pytest.mark.asyncio
    async def test_search_nonexistent_user(self):
        """Search for nonexistent user should return empty."""
        from app.modules.vector_search import VectorSearchService

        service = VectorSearchService()

        results = await service.search("nonexistent-user", "query", top_k=5)
        assert results == []
