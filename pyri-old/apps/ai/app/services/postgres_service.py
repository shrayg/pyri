"""
PostgreSQL Service for Chat Embeddings.

Provides connection pooling and utilities for pgvector operations.
Used by chat transcript storage and vector search.

@see pyri-chat-requirements-v2.md
"""

import logging
from contextlib import contextmanager
from typing import Optional, List, Any

import psycopg
from psycopg.rows import dict_row
from psycopg.types.json import Jsonb
from pgvector.psycopg import register_vector

from app.config import config

logger = logging.getLogger(__name__)


class PostgresService:
    """PostgreSQL service with pgvector support."""

    def __init__(self):
        self._connection_string = (
            f"host={config.postgres_host} "
            f"port={config.postgres_port} "
            f"dbname={config.postgres_db} "
            f"user={config.postgres_user} "
            f"password={config.postgres_password}"
        )
        self._pool = None

    def _get_connection(self) -> psycopg.Connection:
        """Get a database connection with pgvector registered."""
        conn = psycopg.connect(self._connection_string, row_factory=dict_row)
        register_vector(conn)
        return conn

    @contextmanager
    def connection(self):
        """Context manager for database connections."""
        conn = self._get_connection()
        try:
            yield conn
            conn.commit()
        except Exception:
            conn.rollback()
            raise
        finally:
            conn.close()

    def health_check(self) -> bool:
        """Check if PostgreSQL is reachable."""
        try:
            with self.connection() as conn:
                with conn.cursor() as cur:
                    cur.execute("SELECT 1")
                    return True
        except Exception as e:
            logger.error(f"PostgreSQL health check failed: {e}")
            return False

    def vector_search(
        self,
        table: str,
        embedding: List[float],
        limit: int = 5,
        where_clause: Optional[str] = None,
        where_params: Optional[tuple] = None
    ) -> List[dict]:
        """
        Perform cosine similarity search on a table with embeddings.

        Args:
            table: Table name (book_chunks, chat_transcripts, etc.)
            embedding: Query embedding vector
            limit: Maximum results to return
            where_clause: Optional WHERE clause (e.g., "book_id = %s")
            where_params: Parameters for WHERE clause

        Returns:
            List of dicts with row data and similarity score
        """
        # Build query
        base_query = f"""
            SELECT *, 1 - (embedding <=> %s::vector) as similarity
            FROM {table}
            WHERE embedding IS NOT NULL
        """

        if where_clause:
            base_query += f" AND {where_clause}"

        base_query += " ORDER BY embedding <=> %s::vector LIMIT %s"

        # Build params
        params = [embedding]
        if where_params:
            params.extend(where_params)
        params.extend([embedding, limit])

        with self.connection() as conn:
            with conn.cursor() as cur:
                cur.execute(base_query, params)
                results = cur.fetchall()
                return [dict(row) for row in results]

    def insert_with_embedding(
        self,
        table: str,
        data: dict,
        embedding: Optional[List[float]] = None
    ) -> int:
        """
        Insert a row with optional embedding.

        Args:
            table: Table name
            data: Dict of column names to values (excluding embedding)
            embedding: Optional embedding vector

        Returns:
            Inserted row ID
        """
        columns = list(data.keys())
        values = [Jsonb(v) if isinstance(v, dict) else v for v in data.values()]

        if embedding:
            columns.append("embedding")
            values.append(embedding)

        placeholders = ", ".join(["%s"] * len(columns))
        column_str = ", ".join(columns)

        query = f"""
            INSERT INTO {table} ({column_str})
            VALUES ({placeholders})
            RETURNING id
        """

        with self.connection() as conn:
            with conn.cursor() as cur:
                cur.execute(query, values)
                result = cur.fetchone()
                return result["id"]


# Global instance
_postgres_service: Optional[PostgresService] = None


def get_postgres_service() -> PostgresService:
    """Get or create the global PostgreSQL service instance."""
    global _postgres_service
    if _postgres_service is None:
        _postgres_service = PostgresService()
    return _postgres_service


def reset_postgres_service():
    """Reset the global PostgreSQL service (for testing)."""
    global _postgres_service
    _postgres_service = None
