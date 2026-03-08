"""
Chat Router: FastAPI endpoint for Pyri's chat agent.

Provides the `/chat` endpoint that PHP calls to process chat messages.

@see pyri-chat-requirements-v2.md
"""

import time
import logging
from typing import List, Optional, Dict, Any

from fastapi import APIRouter, HTTPException
from pydantic import BaseModel, Field

from app.agents import ChatAgent, get_chat_agent, ChatContext

logger = logging.getLogger(__name__)

router = APIRouter()


# =============================================================================
# Request/Response Models
# =============================================================================

class ChatRequest(BaseModel):
    """Request to chat with Pyri."""
    query: str = Field(..., description="User's message")
    user_id: str = Field(..., description="User ID")
    session_id: str = Field(..., description="Journey 2 session ID")
    book_id: int = Field(..., description="Current book ID")
    book_title: str = Field(..., description="Book title")
    book_author: str = Field(..., description="Book author")
    chapter_number: Optional[int] = Field(None, description="Current chapter number")
    chapter_title: Optional[str] = Field(None, description="Current chapter title")
    user_sketch: Optional[Dict[str, Any]] = Field(None, description="User's profile/sketch")
    objectives: Optional[List[str]] = Field(None, description="User's reading objectives")
    conversation_history: Optional[List[Dict[str, str]]] = Field(
        default_factory=list,
        description="Previous conversation turns [{'role': 'user'|'assistant', 'content': '...'}]"
    )


class RoutingInfo(BaseModel):
    """Information about how the query was routed."""
    tools: List[str]
    confidence: float
    reasoning: str
    layer_used: str
    latency_ms: float


class ChatResponse(BaseModel):
    """Response from the chat agent."""
    message: str = Field(..., description="Pyri's response")
    tools_used: List[str] = Field(..., description="Tools that were used")
    tool_results: Dict[str, str] = Field(..., description="Results from each tool")
    routing: RoutingInfo = Field(..., description="Routing decision details")
    model_used: str = Field(..., description="LLM model used for response")
    processing_time_ms: float = Field(..., description="Total processing time")


# =============================================================================
# Endpoint
# =============================================================================

@router.post("/chat", response_model=ChatResponse)
async def chat(request: ChatRequest):
    """
    Send a message to Pyri and get a response.

    This endpoint:
    1. Routes the query to determine which tools are needed
    2. Executes tools in parallel
    3. Synthesizes a response using the tool results

    The response includes debugging information about routing
    and tool usage for transparency.
    """
    start_time = time.perf_counter()

    try:
        # Build context from request
        context = ChatContext(
            user_id=request.user_id,
            session_id=request.session_id,
            book_id=request.book_id,
            book_title=request.book_title,
            book_author=request.book_author,
            chapter_number=request.chapter_number,
            chapter_title=request.chapter_title,
            user_sketch=request.user_sketch,
            objectives=request.objectives,
            conversation_history=request.conversation_history or [],
        )

        # Get chat agent and process
        agent = get_chat_agent()
        result = await agent.chat(request.query, context)

        processing_time_ms = (time.perf_counter() - start_time) * 1000

        return ChatResponse(
            message=result.message,
            tools_used=result.tools_used,
            tool_results=result.tool_results,
            routing=RoutingInfo(
                tools=result.routing_decision.tools,
                confidence=result.routing_decision.confidence,
                reasoning=result.routing_decision.reasoning,
                layer_used=result.routing_decision.layer_used,
                latency_ms=result.routing_decision.latency_ms,
            ),
            model_used=result.model_used,
            processing_time_ms=processing_time_ms,
        )

    except RuntimeError as e:
        logger.error(f"Chat agent runtime error: {e}")
        raise HTTPException(
            status_code=503,
            detail=f"Chat service unavailable: {str(e)}",
        )
    except Exception as e:
        logger.error(f"Chat agent failed: {e}", exc_info=True)
        raise HTTPException(
            status_code=500,
            detail=f"Chat processing failed: {str(e)}",
        )


@router.get("/chat/health")
async def chat_health():
    """Health check for chat service."""
    try:
        # Verify agent can be instantiated
        agent = get_chat_agent()
        return {
            "status": "healthy",
            "agent": "ChatAgent",
            "tools_available": ["vector_search", "web_search", "lattice_search"],
        }
    except Exception as e:
        logger.error(f"Chat health check failed: {e}")
        raise HTTPException(
            status_code=503,
            detail=f"Chat service unhealthy: {str(e)}",
        )


@router.get("/chat/history/{user_id}")
async def get_chat_history(
    user_id: int,
    book_id: Optional[int] = None,
    session_id: Optional[str] = None,
    limit: int = 50
):
    """
    Get chat history for a user.

    Optionally filter by session_id or book_id and limit results.
    Priority: session_id > book_id > all user history.
    """
    try:
        from app.services.transcript_service import get_transcript_service
        from app.services import get_postgres_service

        transcript_service = get_transcript_service()
        postgres = get_postgres_service()

        turns = []

        # Strategy: try session_id first, fall back to book_id metadata query
        with postgres.connection() as conn:
            with conn.cursor() as cur:
                # Try 1: Query by session_id if provided
                if session_id:
                    query = """
                        SELECT session_id, user_id, turn_number, role, content,
                               tool_calls, metadata, created_at
                        FROM chat_transcripts
                        WHERE user_id = %s AND session_id = %s
                        ORDER BY created_at DESC
                        LIMIT %s
                    """
                    cur.execute(query, [user_id, session_id, limit])
                    turns = [dict(row) for row in cur.fetchall()]

                # Try 2: If no results from session_id, query by book_id in metadata
                if not turns and book_id is not None:
                    query = """
                        SELECT session_id, user_id, turn_number, role, content,
                               tool_calls, metadata, created_at
                        FROM chat_transcripts
                        WHERE user_id = %s
                          AND (metadata->>'book_id' = %s OR metadata->>'book_id' = %s)
                        ORDER BY created_at DESC
                        LIMIT %s
                    """
                    cur.execute(query, [user_id, str(book_id), str(book_id), limit])
                    turns = [dict(row) for row in cur.fetchall()]

                # Try 3: No filter - all user history
                if not turns and session_id is None and book_id is None:
                    query = """
                        SELECT session_id, user_id, turn_number, role, content,
                               tool_calls, metadata, created_at
                        FROM chat_transcripts
                        WHERE user_id = %s
                        ORDER BY created_at DESC
                        LIMIT %s
                    """
                    cur.execute(query, [user_id, limit])
                    turns = [dict(row) for row in cur.fetchall()]

        # Get total count
        total_count = await transcript_service.get_user_conversation_count(user_id)

        return {
            "user_id": user_id,
            "turns": turns,
            "total_count": total_count
        }

    except Exception as e:
        logger.error(f"Failed to retrieve chat history: {e}", exc_info=True)
        raise HTTPException(
            status_code=500,
            detail=f"Failed to retrieve chat history: {str(e)}"
        )


@router.delete("/chat/history/{user_id}/{session_id}")
async def delete_chat_history(user_id: int, session_id: str):
    """
    Delete all chat transcript rows for a user's session.
    """
    try:
        from app.services import get_postgres_service

        postgres = get_postgres_service()

        query = """
            DELETE FROM chat_transcripts
            WHERE user_id = %s AND session_id = %s
        """

        with postgres.connection() as conn:
            with conn.cursor() as cur:
                cur.execute(query, [user_id, session_id])
                deleted_count = cur.rowcount
            conn.commit()

        return {
            "user_id": user_id,
            "session_id": session_id,
            "deleted": True,
            "deleted_count": deleted_count
        }

    except Exception as e:
        logger.error(f"Failed to delete chat history: {e}", exc_info=True)
        raise HTTPException(
            status_code=500,
            detail=f"Failed to delete chat history: {str(e)}"
        )
