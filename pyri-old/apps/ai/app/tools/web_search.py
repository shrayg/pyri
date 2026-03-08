"""
Web Search Tool for Chat Agent.

Searches the web using Brave Search API for current information.
Uses httpx directly for API calls (brave-search package has dependency issues).

@see pyri-chat-requirements-v2.md
"""

import logging
from typing import Optional

import httpx

from app.config import config

logger = logging.getLogger(__name__)

# Claude tool definition for web_search
WEB_SEARCH_TOOL = {
    "name": "web_search",
    "description": (
        "Search the web for current information, facts, or context not in the book. "
        "Use this when the user asks about recent events, wants to verify claims, "
        "or needs information beyond what's in the book they're reading."
    ),
    "input_schema": {
        "type": "object",
        "properties": {
            "query": {
                "type": "string",
                "description": "The search query"
            },
            "num_results": {
                "type": "integer",
                "description": "Number of results to return (default: 5)",
                "default": 5
            }
        },
        "required": ["query"]
    }
}

BRAVE_SEARCH_URL = "https://api.search.brave.com/res/v1/web/search"


async def web_search(
    query: str,
    num_results: Optional[int] = None
) -> str:
    """
    Search the web using Brave Search API.

    Args:
        query: Search query
        num_results: Number of results (default from config)

    Returns:
        Formatted string with search results for the LLM
    """
    if not config.brave_api_key:
        # Return a helpful message instead of failing
        logger.warning("BRAVE_API_KEY not configured, web search unavailable")
        return "Web search is not configured. Please set BRAVE_API_KEY in environment."

    num_results = num_results or config.brave_search_results

    logger.info(f"Web search: query='{query[:50]}...'")

    try:
        async with httpx.AsyncClient() as client:
            response = await client.get(
                BRAVE_SEARCH_URL,
                params={
                    "q": query,
                    "count": num_results,
                },
                headers={
                    "Accept": "application/json",
                    "X-Subscription-Token": config.brave_api_key,
                },
                timeout=10.0,
            )
            response.raise_for_status()
            data = response.json()
    except httpx.HTTPError as e:
        logger.error(f"Brave search HTTP error: {e}")
        raise RuntimeError(f"Web search failed: {e}")
    except Exception as e:
        logger.error(f"Brave search failed: {e}")
        raise RuntimeError(f"Web search failed: {e}")

    results = data.get("web", {}).get("results", [])
    if not results:
        return "No web results found for this query."

    # Format results for the LLM
    formatted = []
    for i, result in enumerate(results[:num_results], 1):
        title = result.get("title", "Untitled")
        url = result.get("url", "")
        description = result.get("description", "")

        formatted.append(
            f"**Result {i}: {title}**\n"
            f"URL: {url}\n"
            f"{description}\n"
        )

    return "\n---\n".join(formatted)
