"""Tests for Tool Registry."""

import pytest
from unittest.mock import AsyncMock, patch
from app.tools.registry import (
    TOOL_DEFINITIONS,
    get_tool_handler,
    execute_tool,
    get_tool_names,
    TOOL_CONTEXT_MAPPING,
)


class TestToolRegistry:
    """Test tool registry functions."""

    def test_tool_definitions_not_empty(self):
        """Should have at least 3 tool definitions."""
        assert len(TOOL_DEFINITIONS) >= 3

    def test_tool_definitions_have_required_fields(self):
        """Each tool definition should have name, description, input_schema."""
        for tool in TOOL_DEFINITIONS:
            assert "name" in tool
            assert "description" in tool
            assert "input_schema" in tool
            assert tool["input_schema"]["type"] == "object"
            assert "properties" in tool["input_schema"]

    def test_get_tool_names(self):
        """Should return all registered tool names."""
        names = get_tool_names()
        assert "vector_search" in names
        assert "web_search" in names
        assert "lattice_search" in names

    def test_get_tool_handler_valid(self):
        """Should return handler for valid tool name."""
        handler = get_tool_handler("vector_search")
        assert callable(handler)

        handler = get_tool_handler("web_search")
        assert callable(handler)

        handler = get_tool_handler("lattice_search")
        assert callable(handler)

    def test_get_tool_handler_invalid(self):
        """Should raise ValueError for unknown tool."""
        with pytest.raises(ValueError, match="Unknown tool"):
            get_tool_handler("nonexistent_tool")

    @pytest.mark.asyncio
    @patch("app.tools.registry.vector_search", new_callable=AsyncMock)
    async def test_execute_tool_success(self, mock_vs):
        """Should execute tool and return result."""
        mock_vs.return_value = "search results"
        result = await execute_tool("vector_search", {"query": "test", "book_id": 1})
        assert result == "search results"
        mock_vs.assert_called_once_with(query="test", book_id=1)

    @pytest.mark.asyncio
    async def test_execute_tool_unknown(self):
        """Should raise ValueError for unknown tool."""
        with pytest.raises(ValueError):
            await execute_tool("fake_tool", {})

    @pytest.mark.asyncio
    @patch("app.tools.registry.vector_search", new_callable=AsyncMock)
    async def test_execute_tool_handler_error(self, mock_vs):
        """Should raise RuntimeError when handler fails."""
        mock_vs.side_effect = Exception("Database connection failed")

        with pytest.raises(RuntimeError, match="Tool execution failed"):
            await execute_tool("vector_search", {"query": "test", "book_id": 1})

    def test_tool_context_mapping_exists(self):
        """TOOL_CONTEXT_MAPPING should define context fields for each tool."""
        assert "vector_search" in TOOL_CONTEXT_MAPPING
        assert "web_search" in TOOL_CONTEXT_MAPPING
        assert "lattice_search" in TOOL_CONTEXT_MAPPING

    def test_vector_search_context_mapping(self):
        """vector_search should map book_id and chapter_number from context."""
        mapping = TOOL_CONTEXT_MAPPING["vector_search"]
        assert mapping["book_id"] == "book_id"
        assert mapping["chapter_number"] == "chapter_number"

    def test_lattice_search_context_mapping(self):
        """lattice_search should map user_id from context."""
        mapping = TOOL_CONTEXT_MAPPING["lattice_search"]
        assert mapping["user_id"] == "user_id"

    def test_web_search_context_mapping(self):
        """web_search should have empty context mapping (only uses query)."""
        mapping = TOOL_CONTEXT_MAPPING["web_search"]
        assert mapping == {}

    def test_all_tools_have_query_parameter(self):
        """All tool definitions should accept a 'query' parameter."""
        for tool in TOOL_DEFINITIONS:
            assert "query" in tool["input_schema"]["properties"]
            assert tool["input_schema"]["properties"]["query"]["type"] == "string"

    def test_tool_descriptions_are_meaningful(self):
        """Tool descriptions should be non-empty and helpful."""
        for tool in TOOL_DEFINITIONS:
            description = tool["description"]
            assert len(description) > 20, f"Tool {tool['name']} has too short description"
            assert not description.startswith("TODO"), f"Tool {tool['name']} has placeholder description"
