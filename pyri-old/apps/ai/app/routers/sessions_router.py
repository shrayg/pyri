"""
Sessions Router: FastAPI endpoint for reading session operations.

Provides the `/sessions/complete` endpoint that PHP calls to generate
reading session summaries using Anthropic Claude directly (no DSPy).

This complements the DSPy-based `/dspy/summary` endpoint with a simpler
alternative for basic session completion summaries.
"""

import time
import logging
from typing import List, Optional

from fastapi import APIRouter, HTTPException
from pydantic import BaseModel, Field
from anthropic import Anthropic

from app.config import config

logger = logging.getLogger(__name__)

router = APIRouter()


# =============================================================================
# Request/Response Models
# =============================================================================

class SessionCompleteRequest(BaseModel):
    """Request to generate a reading session summary."""
    user_id: str = Field(..., description="User ID")
    session_id: str = Field(..., description="Journey 2 session ID")
    book_id: int = Field(..., description="Book ID")
    book_title: str = Field(..., description="Book title")
    book_author: str = Field(..., description="Book author")
    chapter_title: str = Field(..., description="Chapter title")
    highlights_count: int = Field(..., description="Number of highlights made")
    messages_count: int = Field(..., description="Number of chat messages exchanged")
    reading_duration_minutes: int = Field(..., description="Session duration in minutes")
    objectives: Optional[List[str]] = Field(None, description="User's reading objectives")


class SessionCompleteResponse(BaseModel):
    """Response containing the session summary."""
    session_id: str = Field(..., description="Session ID")
    summary: str = Field(..., description="Generated session summary")
    model_used: str = Field(..., description="LLM model used")
    processing_time_ms: float = Field(..., description="Processing time in milliseconds")


# =============================================================================
# Endpoint
# =============================================================================

@router.post("/complete", response_model=SessionCompleteResponse)
async def complete_session(request: SessionCompleteRequest):
    """
    Generate a brief reading session summary.

    This endpoint uses Anthropic Claude to generate a 2-3 paragraph summary
    covering:
    - What the reader engaged with during the session
    - Key insights from the session
    - Suggestions for the next session

    This is a simpler alternative to the DSPy-based /dspy/summary endpoint,
    suitable for basic session completion without the full four-section
    summary structure.
    """
    start_time = time.perf_counter()

    try:
        # Verify API key is configured
        if not config.anthropic_api_key:
            raise HTTPException(
                status_code=503,
                detail="Anthropic API key not configured"
            )

        # Build the prompt
        objectives_text = ""
        if request.objectives and len(request.objectives) > 0:
            objectives_list = "\n".join(f"- {obj}" for obj in request.objectives)
            objectives_text = f"\n\nReading objectives:\n{objectives_list}"

        prompt = f"""Generate a brief reading session summary for the following session:

Book: "{request.book_title}" by {request.book_author}
Chapter: {request.chapter_title}
Session duration: {request.reading_duration_minutes} minutes
Highlights made: {request.highlights_count}
Chat messages: {request.messages_count}{objectives_text}

Please provide a 2-3 paragraph summary that covers:
1. What the reader engaged with during this session
2. Key insights or patterns from the session activity
3. Suggestions for the next reading session

Keep the tone encouraging and personalized."""

        # Call Anthropic Claude
        client = Anthropic(api_key=config.anthropic_api_key)

        response = client.messages.create(
            model=config.summary_generation.model,
            max_tokens=config.summary_generation.max_tokens,
            temperature=config.summary_generation.temperature,
            messages=[
                {
                    "role": "user",
                    "content": prompt
                }
            ]
        )

        # Extract the summary text
        summary = response.content[0].text

        processing_time_ms = (time.perf_counter() - start_time) * 1000

        logger.info(f"Session summary generated for session_id={request.session_id}, "
                   f"model={config.summary_generation.model}, "
                   f"time={processing_time_ms:.0f}ms")

        return SessionCompleteResponse(
            session_id=request.session_id,
            summary=summary,
            model_used=config.summary_generation.model,
            processing_time_ms=processing_time_ms,
        )

    except Exception as e:
        logger.error(f"Session summary generation failed: {e}", exc_info=True)
        raise HTTPException(
            status_code=500,
            detail=f"Session summary generation failed: {str(e)}",
        )


@router.get("/health")
async def sessions_health():
    """Health check for sessions service."""
    try:
        if not config.anthropic_api_key:
            raise HTTPException(
                status_code=503,
                detail="Anthropic API key not configured"
            )

        return {
            "status": "healthy",
            "service": "sessions",
            "model": config.summary_generation.model,
        }
    except Exception as e:
        logger.error(f"Sessions health check failed: {e}")
        raise HTTPException(
            status_code=503,
            detail=f"Sessions service unhealthy: {str(e)}",
        )
