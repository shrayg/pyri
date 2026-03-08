"""
Transcript Service for Chat History Persistence.

Stores chat transcripts with embeddings in PostgreSQL for:
1. Session history retrieval
2. Semantic search across past conversations
3. Context for future conversations

@see pyri-chat-requirements-v2.md
"""

import logging
from datetime import datetime
from typing import List, Dict, Any, Optional

from app.config import config
from app.core.openai_client import get_openai_client
from app.services import get_postgres_service

logger = logging.getLogger(__name__)


class TranscriptService:
    """Service for persisting and retrieving chat transcripts."""

    def __init__(self):
        self.postgres = get_postgres_service()
        self.openai_client = get_openai_client()

    async def _get_embedding(self, text: str) -> List[float]:
        """Get embedding for text using OpenAI."""
        response = await self.openai_client.embeddings.create(
            model=config.embedding_model,
            input=text
        )
        return response.data[0].embedding

    async def save_turn(
        self,
        session_id: str,
        user_id: int,
        turn_number: int,
        role: str,
        content: str,
        tool_calls: Optional[List[Dict[str, Any]]] = None,
        metadata: Optional[Dict[str, Any]] = None,
        generate_embedding: bool = True
    ) -> int:
        """
        Save a single conversation turn.

        Args:
            session_id: Journey 2 session ID
            user_id: User ID
            turn_number: Turn number in conversation (1, 2, 3...)
            role: 'user' or 'assistant'
            content: Message content
            tool_calls: Optional list of tools used
            metadata: Optional metadata (book_id, chapter, etc.)
            generate_embedding: Whether to generate and store embedding

        Returns:
            ID of inserted row
        """
        embedding = None
        if generate_embedding and content:
            try:
                embedding = await self._get_embedding(content)
            except Exception as e:
                logger.warning(f"Failed to generate embedding: {e}")

        data = {
            "session_id": session_id,
            "user_id": user_id,
            "turn_number": turn_number,
            "role": role,
            "content": content,
        }

        if tool_calls:
            import json
            data["tool_calls"] = json.dumps(tool_calls)

        if metadata:
            import json
            data["metadata"] = json.dumps(metadata)

        return self.postgres.insert_with_embedding(
            table="chat_transcripts",
            data=data,
            embedding=embedding
        )

    async def get_session_history(
        self,
        session_id: str,
        limit: Optional[int] = None
    ) -> List[Dict[str, Any]]:
        """
        Get conversation history for a session.

        Args:
            session_id: Journey 2 session ID
            limit: Optional limit on number of turns

        Returns:
            List of conversation turns in chronological order
        """
        query = """
            SELECT session_id, user_id, turn_number, role, content,
                   tool_calls, metadata, created_at
            FROM chat_transcripts
            WHERE session_id = %s
            ORDER BY turn_number ASC
        """
        params = [session_id]

        if limit:
            query += " LIMIT %s"
            params.append(limit)

        with self.postgres.connection() as conn:
            with conn.cursor() as cur:
                cur.execute(query, params)
                results = cur.fetchall()
                return [dict(row) for row in results]

    async def search_past_conversations(
        self,
        user_id: int,
        query: str,
        limit: int = 5
    ) -> List[Dict[str, Any]]:
        """
        Search past conversations using semantic similarity.

        Args:
            user_id: User ID
            query: Search query
            limit: Number of results

        Returns:
            List of relevant past conversation turns
        """
        query_embedding = await self._get_embedding(query)

        return self.postgres.vector_search(
            table="chat_transcripts",
            embedding=query_embedding,
            limit=limit,
            where_clause="user_id = %s",
            where_params=(user_id,)
        )

    async def get_user_conversation_count(self, user_id: int) -> int:
        """Get total number of conversation turns for a user."""
        query = """
            SELECT COUNT(*) as count
            FROM chat_transcripts
            WHERE user_id = %s
        """

        with self.postgres.connection() as conn:
            with conn.cursor() as cur:
                cur.execute(query, [user_id])
                result = cur.fetchone()
                return result["count"] if result else 0

    async def get_book_message_count(self, user_id: int, book_id: int) -> int:
        """Get number of user messages for a specific book.

        Counts user turns in chat_transcripts where metadata contains the book_id.
        Used by EngagementScoreCalculator to measure chat engagement per book.

        Args:
            user_id: User ID
            book_id: Book ID to filter by

        Returns:
            Count of user messages about this book
        """
        query = """
            SELECT COUNT(*) as count
            FROM chat_transcripts
            WHERE user_id = %s
              AND role = 'user'
              AND metadata->>'book_id' = %s
        """

        with self.postgres.connection() as conn:
            with conn.cursor() as cur:
                cur.execute(query, [user_id, str(book_id)])
                result = cur.fetchone()
                return result["count"] if result else 0


# Global instance
_transcript_service: Optional[TranscriptService] = None


def get_transcript_service() -> TranscriptService:
    """Get or create the transcript service singleton."""
    global _transcript_service
    if _transcript_service is None:
        _transcript_service = TranscriptService()
    return _transcript_service


def reset_transcript_service():
    """Reset the transcript service (for testing)."""
    global _transcript_service
    _transcript_service = None
