"""
Unit tests for WS-2b Vector Search enhancements.

Tests the new Neo4j integration methods added to VectorSearchService
and InMemoryVectorStore.
"""

import pytest
from unittest.mock import AsyncMock, MagicMock, patch
from app.modules.vector_search import InMemoryVectorStore, VectorSearchService


class TestInMemoryVectorStoreLoadFromRecords:
    """Tests for InMemoryVectorStore.load_from_records()"""

    def test_loads_records_with_embeddings(self):
        store = InMemoryVectorStore()
        records = [
            {
                "uuid": "node-1",
                "canonical_name": "entropy",
                "embedding": [0.1] * 1536,
                "sensitivity": 0.5,
                "bandwidth": 0.3,
                "automaticity": 0.1,
                "precision": 0.4,
                "latency": 0.2,
            },
            {
                "uuid": "node-2",
                "canonical_name": "natural_selection",
                "embedding": [0.2] * 1536,
                "sensitivity": 0.6,
                "bandwidth": 0.4,
                "automaticity": 0.2,
                "precision": 0.5,
                "latency": 0.3,
            },
        ]

        count = store.load_from_records("user-1", records)
        assert count == 2
        assert store.node_count == 2

        node = store.get("user-1", "node-1")
        assert node is not None
        assert node["name"] == "entropy"
        assert len(node["embedding"]) == 1536

    def test_skips_records_without_embeddings(self):
        store = InMemoryVectorStore()
        records = [
            {
                "uuid": "node-1",
                "canonical_name": "entropy",
                "embedding": [0.1] * 1536,
            },
            {
                "uuid": "node-2",
                "canonical_name": "no_embedding",
                "embedding": [],  # Empty
            },
            {
                "uuid": "node-3",
                "canonical_name": "null_embedding",
                "embedding": None,  # None
            },
        ]

        count = store.load_from_records("user-1", records)
        assert count == 1  # Only node-1 loaded

    def test_node_count_property(self):
        store = InMemoryVectorStore()
        assert store.node_count == 0

        store.upsert("u1", "n1", "test", [0.1] * 10)
        assert store.node_count == 1

        store.upsert("u2", "n2", "test2", [0.2] * 10)
        assert store.node_count == 2


class TestVectorSearchServiceComputeEmbedding:
    """Tests for VectorSearchService.compute_node_embedding()"""

    @pytest.mark.asyncio
    async def test_compute_with_name_only(self):
        service = VectorSearchService()
        mock_embedding = [0.1] * 1536

        with patch.object(service, 'generate_embedding', new_callable=AsyncMock) as mock_gen:
            mock_gen.return_value = mock_embedding
            result = await service.compute_node_embedding("entropy")

            mock_gen.assert_called_once_with("entropy")
            assert result == mock_embedding

    @pytest.mark.asyncio
    async def test_compute_with_name_and_description(self):
        service = VectorSearchService()
        mock_embedding = [0.2] * 1536

        with patch.object(service, 'generate_embedding', new_callable=AsyncMock) as mock_gen:
            mock_gen.return_value = mock_embedding
            result = await service.compute_node_embedding(
                "entropy", "A measure of disorder in a system"
            )

            mock_gen.assert_called_once_with("entropy. A measure of disorder in a system")
            assert result == mock_embedding

    @pytest.mark.asyncio
    async def test_compute_batch(self):
        service = VectorSearchService()
        mock_embeddings = [[0.1] * 1536, [0.2] * 1536]

        with patch.object(service, 'generate_embeddings_batch', new_callable=AsyncMock) as mock_batch:
            mock_batch.return_value = mock_embeddings
            nodes = [
                {"name": "entropy", "description": "disorder measure"},
                {"name": "natural_selection", "description": ""},
            ]
            result = await service.compute_batch_embeddings(nodes)

            assert len(result) == 2
            mock_batch.assert_called_once_with([
                "entropy. disorder measure",
                "natural_selection",
            ])


class TestVectorSearchServiceIndexLatticeNode:
    """Tests for VectorSearchService.index_lattice_node()"""

    @pytest.mark.asyncio
    async def test_index_with_precomputed_embedding(self):
        service = VectorSearchService()
        pre_embedding = [0.5] * 1536

        # Create a mock LatticeNode
        node = MagicMock()
        node.uuid = "node-abc"
        node.canonical_name = "entropy"
        node.display_name = "Entropy"
        node.description = "Measure of disorder"
        node.sensitivity = 0.5
        node.bandwidth = 0.3
        node.automaticity = 0.1
        node.precision = 0.4
        node.latency = 0.2
        node.node_type = "fact"

        result = await service.index_lattice_node("user-1", node, embedding=pre_embedding)

        assert result == pre_embedding
        stored = service.store.get("user-1", "node-abc")
        assert stored is not None
        assert stored["name"] == "entropy"

    @pytest.mark.asyncio
    async def test_index_computes_embedding_if_not_provided(self):
        service = VectorSearchService()
        mock_embedding = [0.3] * 1536

        node = MagicMock()
        node.uuid = "node-xyz"
        node.canonical_name = "natural_selection"
        node.display_name = "Natural Selection"
        node.description = "Survival of the fittest"
        node.sensitivity = 0.6
        node.bandwidth = 0.4
        node.automaticity = 0.2
        node.precision = 0.5
        node.latency = 0.3
        node.node_type = "framework"

        with patch.object(service, 'compute_node_embedding', new_callable=AsyncMock) as mock_compute:
            mock_compute.return_value = mock_embedding
            result = await service.index_lattice_node("user-1", node)

            mock_compute.assert_called_once_with("Natural Selection", "Survival of the fittest")
            assert result == mock_embedding
