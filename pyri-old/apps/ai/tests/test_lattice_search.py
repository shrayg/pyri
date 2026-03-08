"""Tests for lattice_search tool."""

import pytest
from unittest.mock import AsyncMock, MagicMock, patch
from app.tools.lattice_search import (
    lattice_search,
    get_lattice_context_for_chat,
    set_neo4j_driver,
    get_neo4j_driver,
    is_neo4j_available,
)


class TestLatticeSearch:
    """Test lattice_search tool."""

    @pytest.mark.asyncio
    async def test_lattice_search_without_driver(self):
        """lattice_search should return graceful error when Neo4j not available."""
        # Temporarily clear driver
        original_driver = get_neo4j_driver()
        set_neo4j_driver(None)

        try:
            result = await lattice_search(query="neural networks", user_id="1")
            assert isinstance(result, str)
            assert "knowledge graph is not currently available" in result
        finally:
            # Restore original driver if it existed
            if original_driver:
                set_neo4j_driver(original_driver)

    @pytest.mark.asyncio
    @patch("app.tools.lattice_search.lattice_vector_search")
    @patch("app.tools.lattice_search.get_neo4j_driver")
    async def test_lattice_search_returns_string(self, mock_get_driver, mock_vector_search):
        """lattice_search should return a string result."""
        # Mock vector search to return empty (we'll test fulltext path)
        mock_vector_search.return_value = []

        mock_session = MagicMock()

        # First call: fulltext/contains search returns nodes
        fulltext_result = MagicMock()
        fulltext_result.data = AsyncMock(return_value=[
            {
                "node": {
                    "uuid": "123",
                    "canonical_name": "neural networks",
                    "description": "Computing systems inspired by biological neurons",
                    "confidence_alpha": 0.8,
                    "confidence_beta": 0.6,
                    "prior_strength": 0.5,
                    "evidence_weight": 0.7,
                    "generativity": 0.4,
                    "updated_at": "2025-01-01",
                },
                "score": 0.95,
            },
        ])

        # Second call: connections query
        connections_result = MagicMock()
        connections_result.data = AsyncMock(return_value=[
            {
                "uuid": "123",
                "connections": ["machine learning", "deep learning"],
            },
        ])

        # Mock session.run to return different results based on call count
        run_calls = [fulltext_result, connections_result]
        call_count = [0]

        async def mock_run(*args, **kwargs):
            result = run_calls[min(call_count[0], len(run_calls) - 1)]
            call_count[0] += 1
            return result

        mock_session.run = mock_run
        mock_session.__aenter__ = AsyncMock(return_value=mock_session)
        mock_session.__aexit__ = AsyncMock(return_value=False)

        mock_driver = MagicMock()
        mock_driver.session = MagicMock(return_value=mock_session)
        mock_get_driver.return_value = mock_driver

        result = await lattice_search(query="neural networks", user_id="1")

        assert isinstance(result, str)
        assert "neural networks" in result
        assert "Computing systems" in result
        assert "Connected to" in result
        assert "machine learning" in result

    @pytest.mark.asyncio
    @patch("app.tools.lattice_search.get_neo4j_driver")
    async def test_lattice_search_no_results(self, mock_get_driver):
        """lattice_search should return helpful message when no results found."""
        mock_session = MagicMock()
        mock_result = MagicMock()
        mock_result.data = AsyncMock(return_value=[])
        mock_session.run = AsyncMock(return_value=mock_result)
        mock_session.__aenter__ = AsyncMock(return_value=mock_session)
        mock_session.__aexit__ = AsyncMock(return_value=False)

        mock_driver = MagicMock()
        mock_driver.session = MagicMock(return_value=mock_session)
        mock_get_driver.return_value = mock_driver

        result = await lattice_search(query="nonexistent", user_id="1")

        assert isinstance(result, str)
        assert "No concepts found" in result
        assert "nonexistent" in result

    @pytest.mark.asyncio
    @patch("app.tools.lattice_search.lattice_vector_search")
    @patch("app.tools.lattice_search.get_neo4j_driver")
    async def test_lattice_search_with_limit(self, mock_get_driver, mock_vector_search):
        """lattice_search should respect limit parameter."""
        mock_vector_search.return_value = []

        mock_session = MagicMock()
        mock_result = MagicMock()
        mock_result.data = AsyncMock(return_value=[])

        captured_params = []

        async def capture_run(query, parameters=None):
            captured_params.append(parameters)
            return mock_result

        mock_session.run = capture_run
        mock_session.__aenter__ = AsyncMock(return_value=mock_session)
        mock_session.__aexit__ = AsyncMock(return_value=False)

        mock_driver = MagicMock()
        mock_driver.session = MagicMock(return_value=mock_session)
        mock_get_driver.return_value = mock_driver

        await lattice_search(query="test", user_id="1", limit=5)

        # The first call should have limit=10 (limit * 2 for merging)
        assert len(captured_params) > 0
        assert captured_params[0] is not None
        assert captured_params[0]["limit"] == 10  # 5 * 2 for merging

    @pytest.mark.asyncio
    @patch("app.tools.lattice_search.lattice_vector_search")
    @patch("app.tools.lattice_search.get_neo4j_driver")
    async def test_lattice_search_formats_kwappl_properties(self, mock_get_driver, mock_vector_search):
        """lattice_search should format KWAPPL properties when present."""
        mock_vector_search.return_value = []

        mock_session = MagicMock()

        # First call: fulltext/contains search returns nodes with V3 properties
        fulltext_result = MagicMock()
        fulltext_result.data = AsyncMock(return_value=[
            {
                "node": {
                    "uuid": "456",
                    "canonical_name": "test concept",
                    "description": "A test",
                    "confidence_alpha": 0.85,
                    "confidence_beta": 0.72,
                    "prior_strength": 0.65,
                    "evidence_weight": 0.90,
                    "generativity": 0.45,
                    "updated_at": "2025-01-01",
                },
                "score": 0.8,
            },
        ])

        # Second call: connections query
        connections_result = MagicMock()
        connections_result.data = AsyncMock(return_value=[
            {
                "uuid": "456",
                "connections": [],
            },
        ])

        run_calls = [fulltext_result, connections_result]
        call_count = [0]

        async def mock_run(*args, **kwargs):
            result = run_calls[min(call_count[0], len(run_calls) - 1)]
            call_count[0] += 1
            return result

        mock_session.run = mock_run
        mock_session.__aenter__ = AsyncMock(return_value=mock_session)
        mock_session.__aexit__ = AsyncMock(return_value=False)

        mock_driver = MagicMock()
        mock_driver.session = MagicMock(return_value=mock_session)
        mock_get_driver.return_value = mock_driver

        result = await lattice_search(query="test", user_id="1")

        # Check that V3 properties are formatted (confidence_alpha->CA, confidence_beta->CB, etc.)
        assert "C: 0.85" in result  # confidence_alpha -> C
        assert "C: 0.72" in result  # confidence_beta -> C
        assert "P: 0.65" in result  # prior_strength -> P
        assert "E: 0.90" in result  # evidence_weight -> E
        assert "G: 0.45" in result  # generativity -> G

    @pytest.mark.asyncio
    async def test_get_lattice_context_for_chat_without_driver(self):
        """get_lattice_context_for_chat should return empty list when Neo4j not available."""
        # Temporarily clear driver
        original_driver = get_neo4j_driver()
        set_neo4j_driver(None)

        try:
            result = await get_lattice_context_for_chat(user_id="1", limit=5)
            assert isinstance(result, list)
            assert len(result) == 0
        finally:
            if original_driver:
                set_neo4j_driver(original_driver)

    @pytest.mark.asyncio
    @patch("app.tools.lattice_search.get_neo4j_driver")
    async def test_get_lattice_context_for_chat(self, mock_get_driver):
        """get_lattice_context_for_chat should return list of concepts."""
        mock_session = MagicMock()
        mock_result = MagicMock()
        mock_result.data = AsyncMock(return_value=[
            {"name": "AI", "description": "Artificial Intelligence"},
            {"name": "ML", "description": "Machine Learning"},
        ])
        mock_session.run = AsyncMock(return_value=mock_result)
        mock_session.__aenter__ = AsyncMock(return_value=mock_session)
        mock_session.__aexit__ = AsyncMock(return_value=False)

        mock_driver = MagicMock()
        mock_driver.session = MagicMock(return_value=mock_session)
        mock_get_driver.return_value = mock_driver

        result = await get_lattice_context_for_chat("1", limit=5)

        assert isinstance(result, list)
        assert len(result) == 2
        assert result[0]["name"] == "AI"
        assert result[0]["description"] == "Artificial Intelligence"

    def test_set_and_get_neo4j_driver(self):
        """Should be able to set and get Neo4j driver."""
        original_driver = get_neo4j_driver()

        try:
            mock_driver = MagicMock()
            set_neo4j_driver(mock_driver)

            assert get_neo4j_driver() == mock_driver
            assert is_neo4j_available() is True
        finally:
            # Restore original state
            set_neo4j_driver(original_driver)

    def test_is_neo4j_available(self):
        """is_neo4j_available should return correct status."""
        original_driver = get_neo4j_driver()

        try:
            set_neo4j_driver(None)
            assert is_neo4j_available() is False

            mock_driver = MagicMock()
            set_neo4j_driver(mock_driver)
            assert is_neo4j_available() is True
        finally:
            set_neo4j_driver(original_driver)
