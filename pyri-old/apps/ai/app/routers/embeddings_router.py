"""
Embeddings Router: FastAPI endpoints for embedding operations.

Provides endpoints for:
- Book chunk embedding generation and storage
- Highlight embedding generation
- Embedding deletion
- Chunk retrieval

Uses OpenAI text-embedding-3-small for generating embeddings.
Stores in PostgreSQL with pgvector for similarity search.
"""

import logging
import time
from typing import List, Dict, Any, Optional

from fastapi import APIRouter, HTTPException
from pydantic import BaseModel, Field
from openai import OpenAI

from app.config import config
from app.services.postgres_service import get_postgres_service

logger = logging.getLogger(__name__)

router = APIRouter()


# =============================================================================
# Request/Response Models
# =============================================================================

class Chapter(BaseModel):
    """A chapter to be chunked and embedded."""
    chapter_number: int = Field(..., description="Chapter number")
    title: str = Field(..., description="Chapter title")
    content: str = Field(..., description="Chapter text content")


class BookChunksRequest(BaseModel):
    """Request to create embeddings for book chunks."""
    book_id: int = Field(..., description="Book ID")
    chapters: List[Chapter] = Field(..., description="Chapters to chunk and embed")
    chunk_size: int = Field(default=1000, description="Characters per chunk")
    overlap: int = Field(default=200, description="Character overlap between chunks")


class BookChunksResponse(BaseModel):
    """Response after creating book chunk embeddings."""
    book_id: int = Field(..., description="Book ID")
    total_chunks: int = Field(..., description="Total chunks created")
    chapters_processed: int = Field(..., description="Number of chapters processed")


class HighlightRequest(BaseModel):
    """Request to embed a highlight."""
    highlight_id: int = Field(..., description="Highlight ID")
    book_id: int = Field(..., description="Book ID")
    text: str = Field(..., description="Highlighted text")
    context: str = Field(..., description="Surrounding context")


class HighlightResponse(BaseModel):
    """Response after embedding a highlight."""
    highlight_id: int = Field(..., description="Highlight ID")
    embedded: bool = Field(..., description="Whether embedding was successful")


class DeleteBookResponse(BaseModel):
    """Response after deleting book embeddings."""
    book_id: int = Field(..., description="Book ID")
    deleted_count: int = Field(..., description="Number of chunks deleted")


class DeleteHighlightResponse(BaseModel):
    """Response after deleting highlight embedding."""
    highlight_id: int = Field(..., description="Highlight ID")
    deleted: bool = Field(..., description="Whether deletion was successful")


class BookChunkResponse(BaseModel):
    """A single book chunk."""
    book_id: int = Field(..., description="Book ID")
    chunk_index: int = Field(..., description="Chunk index")
    content: str = Field(..., description="Chunk text")
    chapter_number: Optional[int] = Field(None, description="Chapter number")
    metadata: Optional[Dict[str, Any]] = Field(None, description="Additional metadata")


# =============================================================================
# Helper Functions
# =============================================================================

def chunk_text(text: str, chunk_size: int, overlap: int) -> List[str]:
    """
    Split text into overlapping chunks.

    Args:
        text: Text to chunk
        chunk_size: Maximum characters per chunk
        overlap: Characters to overlap between chunks

    Returns:
        List of text chunks
    """
    if len(text) <= chunk_size:
        return [text]

    chunks = []
    start = 0

    while start < len(text):
        end = start + chunk_size
        chunk = text[start:end]
        chunks.append(chunk)

        # Move start forward by (chunk_size - overlap)
        start += chunk_size - overlap

        # Stop if we're at the end
        if end >= len(text):
            break

    return chunks


def generate_embedding(text: str) -> List[float]:
    """
    Generate embedding using OpenAI text-embedding-3-small.

    Args:
        text: Text to embed

    Returns:
        Embedding vector (1536 dimensions)
    """
    if not config.openai_api_key:
        raise RuntimeError("OPENAI_API_KEY not configured")

    client = OpenAI(api_key=config.openai_api_key)

    try:
        response = client.embeddings.create(
            model=config.embedding_model,
            input=text,
            encoding_format="float"
        )
        return response.data[0].embedding
    except Exception as e:
        logger.error(f"OpenAI embedding generation failed: {e}")
        raise


# =============================================================================
# Endpoints
# =============================================================================

@router.post("/book-chunks", response_model=BookChunksResponse)
async def create_book_chunks(request: BookChunksRequest):
    """
    Chunk chapters and generate embeddings for each chunk.

    This endpoint:
    1. Splits each chapter into overlapping chunks
    2. Generates embeddings for each chunk
    3. Stores chunks in PostgreSQL with pgvector

    Returns the total number of chunks created.
    """
    start_time = time.perf_counter()

    try:
        postgres = get_postgres_service()
        total_chunks = 0

        for chapter in request.chapters:
            logger.info(f"Processing chapter {chapter.chapter_number} of book {request.book_id}")

            # Chunk the chapter content
            chunks = chunk_text(chapter.content, request.chunk_size, request.overlap)

            # Generate embeddings and insert each chunk
            for chunk_index, chunk_content in enumerate(chunks):
                # Generate embedding
                embedding = generate_embedding(chunk_content)

                # Prepare data
                data = {
                    "book_id": request.book_id,
                    "chapter_number": chapter.chapter_number,
                    "chunk_index": chunk_index,
                    "content": chunk_content,
                    "metadata": {
                        "chapter_title": chapter.title,
                        "chunk_size": request.chunk_size,
                        "overlap": request.overlap,
                    }
                }

                # Insert with embedding
                postgres.insert_with_embedding("book_chunks", data, embedding)
                total_chunks += 1

        processing_time = (time.perf_counter() - start_time) * 1000
        logger.info(
            f"Created {total_chunks} chunks for {len(request.chapters)} chapters "
            f"of book {request.book_id} in {processing_time:.2f}ms"
        )

        return BookChunksResponse(
            book_id=request.book_id,
            total_chunks=total_chunks,
            chapters_processed=len(request.chapters),
        )

    except RuntimeError as e:
        logger.error(f"Embedding service unavailable: {e}")
        raise HTTPException(
            status_code=503,
            detail=f"Embedding service unavailable: {str(e)}",
        )
    except Exception as e:
        logger.error(f"Book chunk creation failed: {e}", exc_info=True)
        raise HTTPException(
            status_code=500,
            detail=f"Book chunk creation failed: {str(e)}",
        )


@router.post("/highlight", response_model=HighlightResponse)
async def create_highlight_embedding(request: HighlightRequest):
    """
    Generate and store embedding for a highlight.

    Combines highlight text with surrounding context for better
    semantic search. Stores in book_chunks table with special metadata
    to distinguish from regular chunks.
    """
    try:
        # Combine text and context for richer embedding
        combined_text = f"{request.context}\n\n[HIGHLIGHT]\n{request.text}"

        # Generate embedding
        embedding = generate_embedding(combined_text)

        # Store in book_chunks with special metadata
        postgres = get_postgres_service()
        data = {
            "book_id": request.book_id,
            "chapter_number": None,  # Highlights don't have chapter numbers
            "chunk_index": -1 * request.highlight_id,  # Negative to distinguish
            "content": request.text,
            "metadata": {
                "type": "highlight",
                "highlight_id": request.highlight_id,
                "context": request.context,
            }
        }

        postgres.insert_with_embedding("book_chunks", data, embedding)

        logger.info(f"Created embedding for highlight {request.highlight_id}")

        return HighlightResponse(
            highlight_id=request.highlight_id,
            embedded=True,
        )

    except RuntimeError as e:
        logger.error(f"Embedding service unavailable: {e}")
        raise HTTPException(
            status_code=503,
            detail=f"Embedding service unavailable: {str(e)}",
        )
    except Exception as e:
        logger.error(f"Highlight embedding failed: {e}", exc_info=True)
        raise HTTPException(
            status_code=500,
            detail=f"Highlight embedding failed: {str(e)}",
        )


@router.delete("/book/{book_id}", response_model=DeleteBookResponse)
async def delete_book_embeddings(book_id: int):
    """
    Delete all embeddings for a book.

    Removes all chunks (including highlights) associated with the book.
    """
    try:
        postgres = get_postgres_service()

        with postgres.connection() as conn:
            with conn.cursor() as cur:
                # Delete all chunks for this book
                cur.execute(
                    "DELETE FROM book_chunks WHERE book_id = %s",
                    (book_id,)
                )
                deleted_count = cur.rowcount

        logger.info(f"Deleted {deleted_count} chunks for book {book_id}")

        return DeleteBookResponse(
            book_id=book_id,
            deleted_count=deleted_count,
        )

    except Exception as e:
        logger.error(f"Book embedding deletion failed: {e}", exc_info=True)
        raise HTTPException(
            status_code=500,
            detail=f"Book embedding deletion failed: {str(e)}",
        )


@router.delete("/highlight/{highlight_id}", response_model=DeleteHighlightResponse)
async def delete_highlight_embedding(highlight_id: int):
    """
    Delete embedding for a specific highlight.

    Removes the highlight embedding from book_chunks table.
    """
    try:
        postgres = get_postgres_service()

        with postgres.connection() as conn:
            with conn.cursor() as cur:
                # Delete highlight by metadata
                cur.execute(
                    "DELETE FROM book_chunks WHERE metadata->>'highlight_id' = %s",
                    (str(highlight_id),)
                )
                deleted = cur.rowcount > 0

        logger.info(f"Deleted embedding for highlight {highlight_id}: {deleted}")

        return DeleteHighlightResponse(
            highlight_id=highlight_id,
            deleted=deleted,
        )

    except Exception as e:
        logger.error(f"Highlight embedding deletion failed: {e}", exc_info=True)
        raise HTTPException(
            status_code=500,
            detail=f"Highlight embedding deletion failed: {str(e)}",
        )


@router.get("/book-chunk/{book_id}/{chunk_index}", response_model=BookChunkResponse)
async def get_book_chunk(book_id: int, chunk_index: int):
    """
    Retrieve a specific book chunk.

    Returns the chunk content and metadata without the embedding vector.
    """
    try:
        postgres = get_postgres_service()

        with postgres.connection() as conn:
            with conn.cursor() as cur:
                cur.execute(
                    """
                    SELECT book_id, chunk_index, content, chapter_number, metadata
                    FROM book_chunks
                    WHERE book_id = %s AND chunk_index = %s
                    """,
                    (book_id, chunk_index)
                )
                result = cur.fetchone()

        if not result:
            raise HTTPException(
                status_code=404,
                detail=f"Chunk {chunk_index} not found for book {book_id}",
            )

        return BookChunkResponse(
            book_id=result["book_id"],
            chunk_index=result["chunk_index"],
            content=result["content"],
            chapter_number=result["chapter_number"],
            metadata=result["metadata"],
        )

    except HTTPException:
        raise
    except Exception as e:
        logger.error(f"Book chunk retrieval failed: {e}", exc_info=True)
        raise HTTPException(
            status_code=500,
            detail=f"Book chunk retrieval failed: {str(e)}",
        )


@router.get("/health")
async def embeddings_health():
    """Health check for embeddings service."""
    try:
        # Check OpenAI API key
        if not config.openai_api_key:
            raise RuntimeError("OPENAI_API_KEY not configured")

        # Check PostgreSQL connection
        postgres = get_postgres_service()
        if not postgres.health_check():
            raise RuntimeError("PostgreSQL connection failed")

        return {
            "status": "healthy",
            "embedding_model": config.embedding_model,
            "embedding_dimensions": config.embedding_dimensions,
            "postgres_connected": True,
        }
    except Exception as e:
        logger.error(f"Embeddings health check failed: {e}")
        raise HTTPException(
            status_code=503,
            detail=f"Embeddings service unhealthy: {str(e)}",
        )
