"""
Shared AsyncOpenAI client singleton.

All OpenAI API calls (embeddings, etc.) should use get_openai_client()
instead of creating per-call clients. This avoids connection overhead
and ensures consistent configuration.
"""

import logging
from typing import Optional

from openai import AsyncOpenAI

from app.config import config

logger = logging.getLogger(__name__)

_openai_client: Optional[AsyncOpenAI] = None


def get_openai_client() -> AsyncOpenAI:
    """Get or create the shared AsyncOpenAI client."""
    global _openai_client
    if _openai_client is None:
        _openai_client = AsyncOpenAI(api_key=config.openai_api_key)
        logger.info("Initialized shared AsyncOpenAI client")
    return _openai_client


def reset_openai_client():
    """Reset the client (for testing)."""
    global _openai_client
    _openai_client = None
