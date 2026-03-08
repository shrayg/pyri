"""
Tool Registry for Chat Agent.

Central registry of all tools available to the chat agent.
Provides tool definitions for Claude and handler dispatch.

@see pyri-chat-requirements-v2.md
"""

import logging
from typing import Callable, Dict, Any, List

from .vector_search import vector_search, VECTOR_SEARCH_TOOL
from .web_search import web_search, WEB_SEARCH_TOOL
from .lattice_search import lattice_search, LATTICE_SEARCH_TOOL

logger = logging.getLogger(__name__)


# Tool definitions for Claude API
TOOL_DEFINITIONS: List[Dict[str, Any]] = [
    VECTOR_SEARCH_TOOL,
    WEB_SEARCH_TOOL,
    LATTICE_SEARCH_TOOL,
]


# Tool handlers mapped by name
_TOOL_HANDLERS: Dict[str, Callable] = {
    "vector_search": vector_search,
    "web_search": web_search,
    "lattice_search": lattice_search,
}


# Context field mapping per tool.
# Maps tool_name -> dict of {tool_param: context_field_or_literal}
# "query" is always passed from the user query, not from context.
TOOL_CONTEXT_MAPPING: Dict[str, Dict[str, str]] = {
    "vector_search": {
        "book_id": "book_id",
        "chapter_number": "chapter_number",
    },
    "web_search": {},
    "lattice_search": {
        "user_id": "user_id",
    },
}


# Claude API native tool_use schemas for hybrid routing fallback.
# Used when router confidence is low and Claude decides tools dynamically.
NATIVE_TOOL_SCHEMAS = [
    {
        "name": "vector_search",
        "description": "Search the current book's content for relevant passages, quotes, and arguments. Use when the user asks about what the book says, what the author argues, or wants to find specific content.",
        "input_schema": {
            "type": "object",
            "properties": {
                "query": {
                    "type": "string",
                    "description": "Search query for finding relevant book passages"
                },
                "book_id": {
                    "type": "integer",
                    "description": "ID of the book to search"
                },
                "chapter_number": {
                    "type": "integer",
                    "description": "Optional chapter number to filter results"
                }
            },
            "required": ["query", "book_id"]
        }
    },
    {
        "name": "web_search",
        "description": "Search the internet for current information, recent research, facts, or external context. Use when the user asks about current events, wants to verify claims, or needs information beyond the book.",
        "input_schema": {
            "type": "object",
            "properties": {
                "query": {
                    "type": "string",
                    "description": "Search query for web search"
                }
            },
            "required": ["query"]
        }
    },
    {
        "name": "lattice_search",
        "description": "Search the user's personal knowledge graph for their notes, highlights, mental models, and previously learned concepts. Use when the user asks about what they know, their notes, or wants to connect new ideas to existing knowledge.",
        "input_schema": {
            "type": "object",
            "properties": {
                "query": {
                    "type": "string",
                    "description": "Search query for the knowledge graph"
                },
                "user_id": {
                    "type": "string",
                    "description": "User ID to search knowledge graph for"
                }
            },
            "required": ["query", "user_id"]
        }
    }
]


def get_tool_handler(tool_name: str) -> Callable:
    """
    Get the handler function for a tool by name.

    Args:
        tool_name: Name of the tool

    Returns:
        Async handler function

    Raises:
        ValueError: If tool not found
    """
    if tool_name not in _TOOL_HANDLERS:
        raise ValueError(f"Unknown tool: {tool_name}")
    return _TOOL_HANDLERS[tool_name]


async def execute_tool(tool_name: str, tool_input: Dict[str, Any]) -> str:
    """
    Execute a tool by name with the given input.

    Args:
        tool_name: Name of the tool to execute
        tool_input: Input parameters for the tool

    Returns:
        Tool result as string

    Raises:
        ValueError: If tool not found
        RuntimeError: If tool execution fails
    """
    handler = get_tool_handler(tool_name)

    logger.info(f"Executing tool: {tool_name}")

    try:
        result = await handler(**tool_input)
        logger.info(f"Tool {tool_name} completed successfully")
        return result
    except Exception as e:
        logger.error(f"Tool {tool_name} failed: {e}")
        raise RuntimeError(f"Tool execution failed: {e}")


def get_tool_names() -> List[str]:
    """Get list of available tool names."""
    return list(_TOOL_HANDLERS.keys())
