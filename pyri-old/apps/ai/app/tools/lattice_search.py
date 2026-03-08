"""
Lattice Search Tool for Chat Agent.

Searches the user's knowledge graph (Lattice) in Neo4j.
The Lattice contains mental models, concepts, and connections
the user has built through their reading journey.

@see pyri-chat-requirements-v2.md
"""

import logging
from typing import Optional, List, Dict, Any

from neo4j import AsyncDriver

from app.core.logging_config import get_logger

logger = get_logger(__name__)

# Neo4j driver injection (set at startup via set_neo4j_driver)
_neo4j_driver: Optional[AsyncDriver] = None


def set_neo4j_driver(driver: AsyncDriver) -> None:
    """
    Set the Neo4j driver for lattice search.

    Called during app startup to inject the driver.
    """
    global _neo4j_driver
    _neo4j_driver = driver
    logger.info("Neo4j driver set for lattice search tool")


def get_neo4j_driver() -> Optional[AsyncDriver]:
    """Get the Neo4j driver, or None if not set."""
    return _neo4j_driver


def is_neo4j_available() -> bool:
    """Check if Neo4j driver is available."""
    return _neo4j_driver is not None


# Claude tool definition for lattice_search
LATTICE_SEARCH_TOOL = {
    "name": "lattice_search",
    "description": (
        "Search the user's knowledge graph (Lattice) for their personal mental models, "
        "concepts they've learned, and connections they've made. Use this when the user "
        "asks about what they've learned, their notes, their understanding of concepts, "
        "or connections between ideas from their reading journey."
    ),
    "input_schema": {
        "type": "object",
        "properties": {
            "query": {
                "type": "string",
                "description": "The search query - what concept or connection to find"
            },
            "user_id": {
                "type": "string",
                "description": "The user's ID (from context)"
            },
            "limit": {
                "type": "integer",
                "description": "Maximum number of nodes to return (default: 10)",
                "default": 10
            }
        },
        "required": ["query", "user_id"]
    }
}


async def lattice_search(
    query: str,
    user_id: str,
    limit: int = 10
) -> str:
    """
    Search the user's Lattice for relevant concepts.

    Uses a combination of:
    1. Full-text search on concept names and descriptions
    2. Vector semantic search
    3. Relationship traversal for connected concepts

    Results from both searches are merged by node UUID (keeping max score),
    then top-K results are returned.

    Args:
        query: Search query
        user_id: User ID
        limit: Maximum results

    Returns:
        Formatted string with search results for the LLM
    """
    import asyncio

    logger.info(f"Lattice search: query='{query[:50]}...', user_id={user_id}")

    driver = get_neo4j_driver()

    # Gracefully handle missing Neo4j connection
    if driver is None:
        logger.warning("Neo4j driver not available for lattice search")
        return (
            "Your knowledge graph is not currently available. "
            "This feature stores concepts and connections you've built through your reading journey. "
            "The service may not be configured in this environment."
        )

    # Run both full-text and vector searches in parallel
    async def run_fulltext_search():
        """Run full-text search (with CONTAINS fallback)."""
        # Primary: Full-text search (better fuzzy matching and tokenization)
        fulltext_cypher = """
            CALL db.index.fulltext.queryNodes('lattice_fulltext', $query)
            YIELD node as n, score
            WHERE n.user_id = $user_id
            WITH n, score
            ORDER BY score DESC
            LIMIT $limit
            RETURN n {
                .uuid,
                .canonical_name,
                .description,
                .confidence_alpha,
                .confidence_beta,
                .prior_strength,
                .evidence_weight,
                .generativity,
                .updated_at
            } as node, score
        """

        # Fallback: CONTAINS search (if full-text index not available)
        contains_cypher = """
            MATCH (n:user_lattice {user_id: $user_id})
            WHERE toLower(n.canonical_name) CONTAINS toLower($query)
               OR toLower(COALESCE(n.description, '')) CONTAINS toLower($query)
            WITH n,
                 CASE WHEN toLower(n.canonical_name) CONTAINS toLower($query) THEN 2 ELSE 1 END as relevance
            ORDER BY relevance DESC, n.updated_at DESC
            LIMIT $limit
            RETURN n {
                .uuid,
                .canonical_name,
                .description,
                .confidence_alpha,
                .confidence_beta,
                .prior_strength,
                .evidence_weight,
                .generativity,
                .updated_at
            } as node, null as score
        """

        async with driver.session() as session:
            try:
                result = await session.run(
                    fulltext_cypher,
                    parameters={
                        "user_id": user_id,
                        "query": query,
                        "limit": limit * 2  # Get more for merging
                    }
                )
                return await result.data()
            except Exception as e:
                logger.warning(f"Full-text search failed (index may not exist yet): {e}")
                result = await session.run(
                    contains_cypher,
                    parameters={
                        "user_id": user_id,
                        "query": query,
                        "limit": limit * 2  # Get more for merging
                    }
                )
                return await result.data()

    # Run both searches in parallel
    fulltext_results, vector_results = await asyncio.gather(
        run_fulltext_search(),
        lattice_vector_search(query, user_id, limit * 2),  # Get more for merging
        return_exceptions=True
    )

    # Handle exceptions from parallel execution
    if isinstance(fulltext_results, Exception):
        logger.error(f"Full-text search failed: {fulltext_results}")
        fulltext_results = []
    if isinstance(vector_results, Exception):
        logger.error(f"Vector search failed: {vector_results}")
        vector_results = []

    # Merge results by node UUID, keeping max score
    merged: Dict[str, Dict[str, Any]] = {}

    # Add full-text results (assign default score of 0.5 if missing)
    for record in fulltext_results:
        node = record["node"]
        uuid = node["uuid"]
        score = record.get("score") or 0.5  # Default score for CONTAINS results
        merged[uuid] = {
            "node": node,
            "score": score
        }

    # Add vector results (merge by UUID, keep max score)
    for record in vector_results:
        node = record["node"]
        uuid = node["uuid"]
        score = record.get("score", 0.0)

        if uuid in merged:
            # Keep max score
            merged[uuid]["score"] = max(merged[uuid]["score"], score)
        else:
            merged[uuid] = {
                "node": node,
                "score": score
            }

    # Sort by score and take top-K
    sorted_results = sorted(
        merged.values(),
        key=lambda x: x["score"],
        reverse=True
    )[:limit]

    if not sorted_results:
        return f"No concepts found in your knowledge graph matching '{query}'."

    # Now fetch connections for the final results
    uuids = [r["node"]["uuid"] for r in sorted_results]

    connections_cypher = """
        MATCH (n:user_lattice)
        WHERE n.uuid IN $uuids
        OPTIONAL MATCH (n)-[:CONCEPT_EDGE]-(connected:user_lattice)
        RETURN n.uuid as uuid, collect(DISTINCT connected.canonical_name)[0..3] as connections
    """

    async with driver.session() as session:
        result = await session.run(
            connections_cypher,
            parameters={"uuids": uuids}
        )
        connection_records = await result.data()

    # Build connections map
    connections_map = {rec["uuid"]: rec["connections"] for rec in connection_records}

    # Format results for the LLM
    formatted = []
    for i, result_item in enumerate(sorted_results, 1):
        node = result_item["node"]
        connections = connections_map.get(node["uuid"], [])

        # Format the KWAPPL properties if present
        properties = []
        for prop in ["confidence_alpha", "confidence_beta", "prior_strength", "evidence_weight", "generativity"]:
            val = node.get(prop)
            if val is not None:
                properties.append(f"{prop[0].upper()}: {val:.2f}")

        props_str = ", ".join(properties) if properties else "No properties yet"

        # Format connections
        conn_str = ""
        if connections:
            conn_str = f"\nConnected to: {', '.join(connections)}"

        formatted.append(
            f"**{i}. {node['canonical_name']}**\n"
            f"{node.get('description', 'No description')}\n"
            f"Properties: {props_str}{conn_str}\n"
        )

    return "\n---\n".join(formatted)


async def get_lattice_context_for_chat(user_id: str, limit: int = 5) -> List[Dict[str, Any]]:
    """
    Get high-level lattice context for the chat agent's system prompt.

    Returns the most recently updated concepts to give the agent
    awareness of what the user has been learning.

    Args:
        user_id: User ID
        limit: Number of recent concepts

    Returns:
        List of concept dictionaries
    """
    driver = get_neo4j_driver()

    # Gracefully handle missing Neo4j connection
    if driver is None:
        logger.warning("Neo4j driver not available for lattice context")
        return []

    context_cypher = """
        MATCH (n:user_lattice {user_id: $user_id})
        RETURN n.canonical_name as name, n.description as description
        ORDER BY n.updated_at DESC
        LIMIT $limit
    """

    async with driver.session() as session:
        result = await session.run(
            context_cypher,
            parameters={"user_id": user_id, "limit": limit}
        )
        records = await result.data()

    return records


async def lattice_vector_search(
    query: str,
    user_id: str,
    limit: int = 10
) -> List[Dict[str, Any]]:
    """
    Semantic search on lattice nodes using vector similarity.

    Args:
        query: Search query
        user_id: User ID
        limit: Max results

    Returns:
        List of matching node records with scores
    """
    driver = get_neo4j_driver()
    if driver is None:
        return []

    # Generate query embedding
    from app.core.openai_client import get_openai_client
    from app.config import config
    try:
        client = get_openai_client()
        response = await client.embeddings.create(
            model=config.embedding_model,
            input=query
        )
        query_embedding = response.data[0].embedding
    except Exception as e:
        logger.warning(f"Failed to generate query embedding: {e}")
        return []

    vector_cypher = """
        CALL db.index.vector.queryNodes('lattice_vector', $k, $embedding)
        YIELD node as n, score
        WHERE n.user_id = $user_id
        RETURN n {
            .uuid,
            .canonical_name,
            .description,
            .confidence_alpha,
            .confidence_beta,
            .prior_strength,
            .evidence_weight,
            .generativity,
            .updated_at
        } as node, score
        ORDER BY score DESC
    """

    async with driver.session() as session:
        try:
            result = await session.run(
                vector_cypher,
                parameters={
                    "user_id": user_id,
                    "k": limit,
                    "embedding": query_embedding
                }
            )
            return await result.data()
        except Exception as e:
            logger.warning(f"Vector search failed (index may not exist): {e}")
            return []
