"""
OCR Job State Manager — Redis-backed persistent state for OCR conversion jobs.

All state survives container restarts. Keys auto-expire after 7 days.

Redis key schema:
    ocr:job:{book_id}:status     -> hash { status, total_pages, pages_done, started_at, updated_at, error, total_input_tokens, total_output_tokens, total_cost_usd }
    ocr:job:{book_id}:completed  -> set of completed page numbers
    ocr:job:{book_id}:failed     -> hash { page_num -> error_message }
"""

import time
from typing import Optional

from app.core.logging_config import get_logger

logger = get_logger(__name__)

TTL_SECONDS = 7 * 24 * 3600  # 7 days


class OcrJobManager:
    """Thin wrapper over Redis for OCR job lifecycle management."""

    def __init__(self, redis_client):
        if redis_client is None:
            raise RuntimeError("Redis client is not available — cannot manage OCR jobs")
        self.r = redis_client

    # ── Key helpers ──────────────────────────────────────────────────

    def _status_key(self, book_id: int) -> str:
        return f"ocr:job:{book_id}:status"

    def _completed_key(self, book_id: int) -> str:
        return f"ocr:job:{book_id}:completed"

    def _failed_key(self, book_id: int) -> str:
        return f"ocr:job:{book_id}:failed"

    # ── Job lifecycle ────────────────────────────────────────────────

    def create_job(self, book_id: int, total_pages: int) -> None:
        """Initialise (or reset) a job. Preserves any existing completed pages for resume."""
        now = str(int(time.time()))
        key = self._status_key(book_id)

        # Preserve pages_done count from completed set (for resume)
        existing_done = self.r.scard(self._completed_key(book_id)) or 0

        self.r.hset(key, mapping={
            "status": "processing",
            "total_pages": str(total_pages),
            "pages_done": str(existing_done),
            "started_at": now,
            "updated_at": now,
            "error": "",
            "total_input_tokens": "0",
            "total_output_tokens": "0",
            "total_cost_usd": "0",
        })
        self._refresh_ttl(book_id)
        logger.info(f"OCR job created for book {book_id}: {total_pages} pages, {existing_done} already done")

    def get_status(self, book_id: int) -> Optional[dict]:
        """Return the full status hash, or None if no job exists."""
        key = self._status_key(book_id)
        data = self.r.hgetall(key)
        if not data:
            return None
        # Coerce numeric fields
        for field in ("total_pages", "pages_done", "total_input_tokens", "total_output_tokens"):
            if field in data:
                data[field] = int(data[field])
        if "total_cost_usd" in data:
            data["total_cost_usd"] = float(data["total_cost_usd"])
        return data

    def mark_page_done(self, book_id: int, page_num: int,
                       input_tokens: int = 0, output_tokens: int = 0,
                       cost_usd: float = 0.0) -> int:
        """
        Record a successfully completed page. Returns new pages_done count.

        Uses a Redis pipeline for atomicity: SADD completed set + HINCRBY counters.
        """
        pipe = self.r.pipeline()
        pipe.sadd(self._completed_key(book_id), str(page_num))
        pipe.hincrby(self._status_key(book_id), "pages_done", 1)
        pipe.hincrby(self._status_key(book_id), "total_input_tokens", input_tokens)
        pipe.hincrby(self._status_key(book_id), "total_output_tokens", output_tokens)
        pipe.hincrbyfloat(self._status_key(book_id), "total_cost_usd", cost_usd)
        pipe.hset(self._status_key(book_id), "updated_at", str(int(time.time())))
        results = pipe.execute()
        self._refresh_ttl(book_id)
        # results[1] is the new pages_done value from HINCRBY
        return results[1]

    def mark_page_failed(self, book_id: int, page_num: int, error: str) -> None:
        """Record a page that failed OCR."""
        self.r.hset(self._failed_key(book_id), str(page_num), error)
        self.r.hset(self._status_key(book_id), "updated_at", str(int(time.time())))
        self._refresh_ttl(book_id)

    def get_completed_pages(self, book_id: int) -> set[int]:
        """Return the set of completed page numbers."""
        raw = self.r.smembers(self._completed_key(book_id))
        return {int(p) for p in raw} if raw else set()

    def get_pending_pages(self, book_id: int, total_pages: int) -> list[int]:
        """Return sorted list of page numbers not yet completed — this IS the resume mechanism."""
        completed = self.get_completed_pages(book_id)
        all_pages = set(range(1, total_pages + 1))
        return sorted(all_pages - completed)

    def set_status(self, book_id: int, status: str, error: str = None) -> None:
        """Update the job status field (e.g. 'complete', 'failed', 'cancelled')."""
        mapping = {
            "status": status,
            "updated_at": str(int(time.time())),
        }
        if error is not None:
            mapping["error"] = error
        self.r.hset(self._status_key(book_id), mapping=mapping)
        self._refresh_ttl(book_id)
        logger.info(f"OCR job status for book {book_id}: {status}")

    def cleanup(self, book_id: int) -> None:
        """Delete all Redis keys for a job."""
        self.r.delete(
            self._status_key(book_id),
            self._completed_key(book_id),
            self._failed_key(book_id),
        )
        logger.info(f"OCR job cleaned up for book {book_id}")

    # ── Internal ─────────────────────────────────────────────────────

    def _refresh_ttl(self, book_id: int) -> None:
        """Refresh 7-day TTL on all keys for a job."""
        for key in (self._status_key(book_id),
                    self._completed_key(book_id),
                    self._failed_key(book_id)):
            self.r.expire(key, TTL_SECONDS)
