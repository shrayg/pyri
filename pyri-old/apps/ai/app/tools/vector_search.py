"""
Vector Search Tool for Chat Agent.

Searches book content using semantic similarity via pgvector.
Uses OpenAI text-embedding-3-small for query embeddings.

@see pyri-chat-requirements-v2.md
"""

import logging
from typing import Optional, List

from app.config import config
from app.core.openai_client import get_openai_client
from app.services import get_postgres_service

logger = logging.getLogger(__name__)

# Claude tool definition for vector_search
VECTOR_SEARCH_TOOL = {
    "name": "vector_search",
    "description": (
        "Search the book content for passages relevant to the user's question. "
        "Use this when the user asks about concepts, quotes, or ideas from the book "
        "they are currently reading. Returns the most semantically similar passages."
    ),
    "input_schema": {
        "type": "object",
        "properties": {
            "query": {
                "type": "string",
                "description": "The search query - what to look for in the book"
            },
            "book_id": {
                "type": "integer",
                "description": "ID of the book to search (from context)"
            },
            "chapter_number": {
                "type": "integer",
                "description": "Optional: limit search to specific chapter"
            },
            "top_k": {
                "type": "integer",
                "description": "Number of passages to return (default: 5)",
                "default": 5
            }
        },
        "required": ["query", "book_id"]
    }
}


async def _get_embedding(text: str) -> List[float]:
    """Get embedding for text using OpenAI text-embedding-3-small."""
    client = get_openai_client()

    response = await client.embeddings.create(
        model=config.embedding_model,
        input=text
    )

    return response.data[0].embedding


async def vector_search(
    query: str,
    book_id: int,
    chapter_number: Optional[int] = None,
    top_k: int = 5
) -> str:
    """
    Search book content using vector similarity.

    Args:
        query: Search query
        book_id: Book ID to search
        chapter_number: Optional chapter filter
        top_k: Number of results

    Returns:
        Formatted string with search results for the LLM
    """
    logger.info(f"Vector search: query='{query[:50]}...', book_id={book_id}")

    # Get query embedding
    try:
        query_embedding = await _get_embedding(query)
    except Exception as e:
        logger.error(f"Failed to generate embedding: {e}")
        raise RuntimeError(f"Embedding generation failed: {e}")

    # Build WHERE clause
    where_clause = "book_id = %s"
    where_params = [book_id]

    if chapter_number is not None:
        where_clause += " AND chapter_number = %s"
        where_params.append(chapter_number)

    # Search PostgreSQL
    postgres = get_postgres_service()
    results = postgres.vector_search(
        table="book_chunks",
        embedding=query_embedding,
        limit=top_k,
        where_clause=where_clause,
        where_params=tuple(where_params)
    )

    if not results:
        return "No relevant passages found in the book for this query."

    # Format results for the LLM
    formatted = []
    for i, result in enumerate(results, 1):
        metadata = result.get("metadata", {})
        chapter = metadata.get("chapter_title", f"Chapter {result.get('chapter_number', '?')}")
        similarity = result.get("similarity", 0)

        formatted.append(
            f"**Passage {i}** (from {chapter}, relevance: {similarity:.2f}):\n"
            f"{result['content']}\n"
        )

    return "\n---\n".join(formatted)
