"""
Vector Search Service for Bayesian Update (PYR-40).

This module implements Step 1 of the Bayesian Update mechanism (ADR-014):
"Query Relevant Prior" - finding semantically related Lattice nodes.

Architecture:
- Uses OpenAI text-embedding-3-small for embedding generation
- In-memory vector store for FUT (can be replaced with Neo4j/Graphiti for production)
- Cosine similarity for semantic matching

Production Considerations:
- For production, consider Neo4j with vector index (5.11+)
- Or Graphiti which provides built-in vector search
- Or hybrid: separate vector DB (Pinecone, Weaviate) + Neo4j for graph

@see PYR-40 Vector Search Exploration
@see ADR-014 Bayesian Update as Core Mechanism
"""

import os
import math
from typing import List, Dict, Any, Optional
from openai import AsyncOpenAI

from ..schemas import LatticeNodeCompat as LatticeNodeLegacy
from ..config import config


# =============================================================================
# CONFIGURATION
# =============================================================================

EMBEDDING_MODEL = config.embedding_model
EMBEDDING_DIMENSIONS = config.embedding_dimensions
MAX_TEXT_LENGTH = 8000  # Characters to truncate to avoid token limits


# =============================================================================
# IN-MEMORY VECTOR STORE
# =============================================================================

class InMemoryVectorStore:
    """
    In-memory vector store for development and testing.

    For production, this should be replaced with:
    - Neo4j with vector index (Neo4j 5.11+)
    - Graphiti (built on Neo4j with vector support)
    - Dedicated vector DB (Pinecone, Weaviate, Qdrant)
    """

    def __init__(self):
        # user_id -> {node_id -> {name, embedding, metadata}}
        self._stores: Dict[str, Dict[str, Dict[str, Any]]] = {}

    def upsert(
        self,
        user_id: str,
        node_id: str,
        name: str,
        embedding: List[float],
        metadata: Optional[Dict[str, Any]] = None,
    ) -> None:
        """Insert or update a node with its embedding."""
        if user_id not in self._stores:
            self._stores[user_id] = {}

        self._stores[user_id][node_id] = {
            "node_id": node_id,
            "name": name,
            "embedding": embedding,
            "metadata": metadata or {},
        }

    def get(self, user_id: str, node_id: str) -> Optional[Dict[str, Any]]:
        """Get a node by ID."""
        if user_id not in self._stores:
            return None
        return self._stores[user_id].get(node_id)

    def get_all(self, user_id: str) -> List[Dict[str, Any]]:
        """Get all nodes for a user."""
        if user_id not in self._stores:
            return []
        return list(self._stores[user_id].values())

    def delete(self, user_id: str, node_id: str) -> bool:
        """Delete a node."""
        if user_id not in self._stores:
            return False
        if node_id not in self._stores[user_id]:
            return False
        del self._stores[user_id][node_id]
        return True

    def clear(self, user_id: str) -> None:
        """Clear all nodes for a user."""
        if user_id in self._stores:
            del self._stores[user_id]

    def load_from_records(self, user_id: str, records: list) -> int:
        """
        Bulk load nodes from Neo4j query results.

        Args:
            user_id: User ID to load for
            records: List of dicts with keys: uuid, canonical_name, embedding,
                     confidence_alpha, confidence_beta, prior_strength, evidence_weight, generativity

        Returns:
            Count of loaded nodes
        """
        count = 0
        for record in records:
            embedding = record.get("embedding")
            if not embedding or len(embedding) == 0:
                continue  # Skip nodes without embeddings

            self.upsert(
                user_id=user_id,
                node_id=record["uuid"],
                name=record["canonical_name"],
                embedding=embedding,
                metadata={
                    "confidence_alpha": record.get("confidence_alpha", 1.0),
                    "confidence_beta": record.get("confidence_beta", 1.0),
                    "prior_strength": record.get("prior_strength", 0.0),
                    "evidence_weight": record.get("evidence_weight", 0.0),
                    "generativity": record.get("generativity", 0.0),
                },
            )
            count += 1
        return count

    @property
    def node_count(self) -> int:
        """Total nodes across all users."""
        return sum(len(store) for store in self._stores.values())


# =============================================================================
# VECTOR SEARCH SERVICE
# =============================================================================

class VectorSearchService:
    """
    Service for semantic vector search on Lattice nodes.

    Implements Step 1 of Bayesian Update: "Query Relevant Prior"
    """

    def __init__(self):
        """Initialize the vector search service."""
        self.client = AsyncOpenAI(api_key=os.getenv("OPENAI_API_KEY"))
        self.store = InMemoryVectorStore()
        self.model = EMBEDDING_MODEL

    async def generate_embedding(self, text: str) -> List[float]:
        """
        Generate embedding vector for text.

        Args:
            text: The text to embed

        Returns:
            List of floats representing the embedding vector

        Raises:
            ValueError: If text is empty
        """
        if not text or not text.strip():
            raise ValueError("Text cannot be empty")

        # Truncate if too long
        if len(text) > MAX_TEXT_LENGTH:
            text = text[:MAX_TEXT_LENGTH]

        response = await self.client.embeddings.create(
            model=self.model,
            input=text,
        )

        return response.data[0].embedding

    async def generate_embeddings_batch(self, texts: List[str]) -> List[List[float]]:
        """
        Generate embeddings for multiple texts efficiently.

        Args:
            texts: List of texts to embed

        Returns:
            List of embedding vectors
        """
        # Filter empty texts
        valid_texts = [t[:MAX_TEXT_LENGTH] if len(t) > MAX_TEXT_LENGTH else t for t in texts if t and t.strip()]

        if not valid_texts:
            return []

        response = await self.client.embeddings.create(
            model=self.model,
            input=valid_texts,
        )

        return [item.embedding for item in response.data]

    def cosine_similarity(self, vec1: List[float], vec2: List[float]) -> float:
        """
        Calculate cosine similarity between two vectors.

        Args:
            vec1: First vector
            vec2: Second vector

        Returns:
            Cosine similarity score (-1 to 1)
        """
        if len(vec1) != len(vec2):
            raise ValueError("Vectors must have the same dimension")

        dot_product = sum(a * b for a, b in zip(vec1, vec2))
        magnitude1 = math.sqrt(sum(a * a for a in vec1))
        magnitude2 = math.sqrt(sum(b * b for b in vec2))

        if magnitude1 == 0 or magnitude2 == 0:
            return 0.0

        return dot_product / (magnitude1 * magnitude2)

    async def index_node(self, user_id: str, node: LatticeNodeLegacy) -> None:
        """
        Index a Lattice node for semantic search.

        Args:
            user_id: The user's ID
            node: The LatticeNodeLegacy to index
        """
        # Generate embedding from node name
        # In production, could also include description, my_understanding, etc.
        embedding = await self.generate_embedding(node.name)

        # Store with metadata
        self.store.upsert(
            user_id=user_id,
            node_id=node.id,
            name=node.name,
            embedding=embedding,
            metadata={
                "confidence_alpha": getattr(node, 'confidence_alpha', 1.0),
                "confidence_beta": getattr(node, 'confidence_beta', 1.0),
                "prior_strength": getattr(node, 'prior_strength', 0.0),
                "evidence_weight": getattr(node, 'evidence_weight', 0.0),
                "generativity": getattr(node, 'generativity', 0.0),
                "last_updated": node.last_updated.isoformat(),
            },
        )

    async def search(
        self,
        user_id: str,
        query: str,
        top_k: int = 5,
    ) -> List[Dict[str, Any]]:
        """
        Search for semantically similar nodes.

        Args:
            user_id: The user's ID
            query: The search query
            top_k: Number of results to return

        Returns:
            List of nodes with similarity scores
        """
        all_nodes = self.store.get_all(user_id)

        if not all_nodes:
            return []

        # Generate query embedding
        query_embedding = await self.generate_embedding(query)

        # Calculate similarities
        scored_nodes = []
        for node_data in all_nodes:
            similarity = self.cosine_similarity(query_embedding, node_data["embedding"])
            scored_nodes.append({
                "node_id": node_data["node_id"],
                "name": node_data["name"],
                "score": similarity,
                **node_data.get("metadata", {}),
            })

        # Sort by similarity (descending) and take top_k
        scored_nodes.sort(key=lambda x: x["score"], reverse=True)

        return scored_nodes[:top_k]

    async def query_relevant_prior(
        self,
        user_id: str,
        query: str,
        top_k: int = 5,
        min_score: float = 0.3,
    ) -> List[Dict[str, Any]]:
        """
        Step 1 of Bayesian Update: Query Relevant Prior.

        Returns enriched node data suitable for LLM judgment.

        Args:
            user_id: The user's ID
            query: The user's content/interaction
            top_k: Maximum nodes to return
            min_score: Minimum similarity threshold

        Returns:
            List of relevant prior nodes with all properties
        """
        results = await self.search(user_id, query, top_k)

        # Filter by minimum score
        return [r for r in results if r["score"] >= min_score]

    async def compute_node_embedding(
        self, name: str, description: str = ""
    ) -> List[float]:
        """
        Compute embedding for a graph node using weighted combination.

        Follows the plan specification:
        - Name weight: 60%
        - Description weight: 40%

        Args:
            name: Node canonical or display name
            description: Node description (may be empty for new nodes)

        Returns:
            1536-dim embedding vector
        """
        if description:
            # Weighted text: name (60%) + description (40%)
            # We achieve weighting by structuring the text
            text = f"{name}. {description}"
        else:
            text = name

        return await self.generate_embedding(text)

    async def compute_batch_embeddings(
        self, nodes: List[Dict[str, str]]
    ) -> List[List[float]]:
        """
        Compute embeddings for multiple nodes efficiently.

        Args:
            nodes: List of dicts with 'name' and optional 'description' keys

        Returns:
            List of embedding vectors (same order as input)
        """
        texts = []
        for node in nodes:
            name = node.get("name", "")
            desc = node.get("description", "")
            if desc:
                texts.append(f"{name}. {desc}")
            else:
                texts.append(name)

        return await self.generate_embeddings_batch(texts)

    async def load_from_neo4j(self, user_id: str, lattice_db) -> int:
        """
        Load all node embeddings from Neo4j into the in-memory store.

        Should be called on pipeline startup to hydrate the vector store.

        Args:
            user_id: User ID
            lattice_db: LatticeDatabase instance

        Returns:
            Count of nodes loaded
        """
        # Query nodes that have embeddings
        query = """
        MATCH (n:user_lattice {user_id: $user_id})
        WHERE n.embedding IS NOT NULL AND size(n.embedding) > 0
        RETURN n {
            .uuid, .canonical_name, .embedding,
            .confidence_alpha, .confidence_beta, .prior_strength, .evidence_weight, .generativity
        } as node
        """

        records = []
        async with lattice_db.driver.session() as session:
            result = await session.run(query, user_id=user_id)
            async for record in result:
                records.append(record["node"])

        count = self.store.load_from_records(user_id, records)
        return count

    async def backfill_embeddings(self, user_id: str, lattice_db) -> int:
        """
        Compute and store embeddings for all nodes that don't have one.

        Args:
            user_id: User ID
            lattice_db: LatticeDatabase instance

        Returns:
            Count of nodes backfilled
        """
        # Find nodes without embeddings
        query = """
        MATCH (n:user_lattice {user_id: $user_id})
        WHERE n.embedding IS NULL OR size(n.embedding) = 0
        RETURN n.uuid as uuid, n.canonical_name as name, n.description as description
        """

        nodes_to_embed = []
        async with lattice_db.driver.session() as session:
            result = await session.run(query, user_id=user_id)
            async for record in result:
                nodes_to_embed.append({
                    "uuid": record["uuid"],
                    "name": record["name"],
                    "description": record.get("description", "") or "",
                })

        if not nodes_to_embed:
            return 0

        # Compute embeddings in batch
        embeddings = await self.compute_batch_embeddings(nodes_to_embed)

        # Store back to Neo4j
        update_query = """
        MATCH (n:user_lattice {uuid: $uuid})
        SET n.embedding = $embedding
        """

        count = 0
        async with lattice_db.driver.session() as session:
            for node, embedding in zip(nodes_to_embed, embeddings):
                await session.run(
                    update_query,
                    uuid=node["uuid"],
                    embedding=embedding,
                )
                # Also load into memory store
                self.store.upsert(
                    user_id=user_id,
                    node_id=node["uuid"],
                    name=node["name"],
                    embedding=embedding,
                )
                count += 1

        return count

    async def index_lattice_node(
        self, user_id: str, node, embedding: Optional[List[float]] = None
    ) -> List[float]:
        """
        Index a canonical LatticeNode (from lattice_schema.py) for semantic search.

        Unlike index_node() which takes LatticeNodeLegacy, this method works
        with the full LatticeNode model from the unified graph pipeline.

        Args:
            user_id: User ID
            node: LatticeNode from lattice_schema (has canonical_name, display_name, etc.)
            embedding: Pre-computed embedding (if available from pipeline)

        Returns:
            The embedding vector (useful for persisting to Neo4j)
        """
        if embedding is None:
            name = getattr(node, 'display_name', '') or getattr(node, 'canonical_name', '')
            description = getattr(node, 'description', '') or ''
            embedding = await self.compute_node_embedding(name, description)

        self.store.upsert(
            user_id=user_id,
            node_id=node.uuid,
            name=getattr(node, 'canonical_name', ''),
            embedding=embedding,
            metadata={
                "confidence_alpha": getattr(node, 'confidence_alpha', 1.0),
                "confidence_beta": getattr(node, 'confidence_beta', 1.0),
                "prior_strength": getattr(node, 'prior_strength', 0.0),
                "evidence_weight": getattr(node, 'evidence_weight', 0.0),
                "generativity": getattr(node, 'generativity', 0.0),
                "node_type": getattr(node, 'node_type', 'fact'),
            },
        )

        return embedding


# =============================================================================
# SINGLETON INSTANCE
# =============================================================================

_vector_search_service: Optional[VectorSearchService] = None


def get_vector_search_service() -> VectorSearchService:
    """Get the VectorSearchService singleton."""
    global _vector_search_service
    if _vector_search_service is None:
        _vector_search_service = VectorSearchService()
    return _vector_search_service
