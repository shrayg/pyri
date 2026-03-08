"""Tests for ChatAgent."""

import pytest
from unittest.mock import AsyncMock, MagicMock, patch
from app.agents.chat_agent import ChatAgent, ChatContext, ChatResponse


@pytest.fixture
def mock_context():
    return ChatContext(
        user_id="1",
        session_id="test-session",
        book_id=1,
        book_title="Test Book",
        book_author="Test Author",
        chapter_number=1,
        chapter_title="Chapter 1",
        conversation_history=[],
    )


@pytest.fixture
def mock_anthropic_response():
    """Mock Anthropic API response."""
    mock_content = MagicMock()
    mock_content.text = "This is a test response from Pyri."
    mock_response = MagicMock()
    mock_response.content = [mock_content]
    return mock_response


class TestChatAgent:
    """Test ChatAgent."""

    @pytest.mark.asyncio
    @patch("app.agents.chat_agent.AsyncAnthropic")
    @patch("app.agents.chat_agent.get_query_router")
    @patch("app.agents.chat_agent.get_lattice_context_for_chat", new_callable=AsyncMock)
    @patch("app.agents.chat_agent.get_transcript_service")
    async def test_chat_basic_query(
        self,
        mock_transcript_service,
        mock_lattice_ctx,
        mock_get_router,
        mock_anthropic_cls,
        mock_context,
        mock_anthropic_response,
    ):
        """Test basic chat flow with no tools."""
        # Setup mocks
        mock_router = MagicMock()
        mock_routing = MagicMock()
        mock_routing.tools = []
        mock_routing.confidence = 0.5
        mock_router.route = AsyncMock(return_value=mock_routing)
        mock_get_router.return_value = mock_router

        mock_client = MagicMock()
        mock_client.messages.create = AsyncMock(return_value=mock_anthropic_response)
        mock_anthropic_cls.return_value = mock_client

        mock_lattice_ctx.return_value = []

        # Mock transcript service
        mock_service = MagicMock()
        mock_service.save_turn = AsyncMock()
        mock_transcript_service.return_value = mock_service

        agent = ChatAgent()
        response = await agent.chat("Hello Pyri", mock_context)

        assert isinstance(response, ChatResponse)
        assert response.message == "This is a test response from Pyri."
        assert response.tools_used == []
        assert response.tool_results == {}

    @pytest.mark.asyncio
    @patch("app.agents.chat_agent.AsyncAnthropic")
    @patch("app.agents.chat_agent.get_query_router")
    @patch("app.agents.chat_agent.execute_tool", new_callable=AsyncMock)
    @patch("app.agents.chat_agent.get_lattice_context_for_chat", new_callable=AsyncMock)
    @patch("app.agents.chat_agent.get_transcript_service")
    async def test_chat_with_vector_search(
        self,
        mock_transcript_service,
        mock_lattice_ctx,
        mock_exec_tool,
        mock_get_router,
        mock_anthropic_cls,
        mock_context,
        mock_anthropic_response,
    ):
        """Test chat flow with vector_search tool."""
        mock_router = MagicMock()
        mock_routing = MagicMock()
        mock_routing.tools = ["vector_search"]
        mock_routing.confidence = 0.95
        mock_router.route = AsyncMock(return_value=mock_routing)
        mock_get_router.return_value = mock_router

        mock_client = MagicMock()
        mock_client.messages.create = AsyncMock(return_value=mock_anthropic_response)
        mock_anthropic_cls.return_value = mock_client

        mock_exec_tool.return_value = "Found passage: 'The brain is remarkable...'"
        mock_lattice_ctx.return_value = []

        # Mock transcript service
        mock_service = MagicMock()
        mock_service.save_turn = AsyncMock()
        mock_transcript_service.return_value = mock_service

        agent = ChatAgent()
        response = await agent.chat("What does the book say about the brain?", mock_context)

        assert "vector_search" in response.tools_used
        assert mock_exec_tool.called
        assert "vector_search" in response.tool_results

    @pytest.mark.asyncio
    @patch("app.agents.chat_agent.get_lattice_context_for_chat", new_callable=AsyncMock)
    async def test_system_prompt_includes_book_context(self, mock_lattice_ctx, mock_context):
        """System prompt should include book title and author."""
        mock_lattice_ctx.return_value = []

        agent = ChatAgent()
        prompt = await agent._build_system_prompt(mock_context)

        assert "Test Book" in prompt
        assert "Test Author" in prompt
        assert "Pyri" in prompt
        assert "Book ID: 1" in prompt

    @pytest.mark.asyncio
    @patch("app.agents.chat_agent.get_lattice_context_for_chat", new_callable=AsyncMock)
    async def test_system_prompt_includes_lattice_context(self, mock_lattice_ctx, mock_context):
        """System prompt should include lattice concepts when available."""
        mock_lattice_ctx.return_value = [
            {"name": "Neural Networks", "description": "Computing systems inspired by biological neurons"},
            {"name": "Machine Learning", "description": "Algorithms that learn from data"},
        ]

        agent = ChatAgent()
        prompt = await agent._build_system_prompt(mock_context)

        assert "Neural Networks" in prompt
        assert "Machine Learning" in prompt
        assert "Recent Learning" in prompt

    @pytest.mark.asyncio
    @patch("app.agents.chat_agent.get_lattice_context_for_chat", new_callable=AsyncMock)
    async def test_system_prompt_with_user_sketch(self, mock_lattice_ctx, mock_context):
        """System prompt should adapt to user sketch when provided."""
        mock_lattice_ctx.return_value = []
        mock_context.user_sketch = {
            "expertise_level": "intermediate",
            "reading_style": "analytical",
            "interests": ["neuroscience", "philosophy", "AI"],
        }

        agent = ChatAgent()
        prompt = await agent._build_system_prompt(mock_context)

        assert "intermediate" in prompt
        assert "analytical" in prompt
        assert "neuroscience" in prompt

    @pytest.mark.asyncio
    @patch("app.agents.chat_agent.AsyncAnthropic")
    @patch("app.agents.chat_agent.get_query_router")
    @patch("app.agents.chat_agent.execute_tool", new_callable=AsyncMock)
    @patch("app.agents.chat_agent.get_lattice_context_for_chat", new_callable=AsyncMock)
    @patch("app.agents.chat_agent.get_transcript_service")
    async def test_tool_results_formatted_in_message(
        self,
        mock_transcript_service,
        mock_lattice_ctx,
        mock_exec_tool,
        mock_get_router,
        mock_anthropic_cls,
        mock_context,
    ):
        """Tool results should be formatted and included in user message."""
        mock_router = MagicMock()
        mock_routing = MagicMock()
        mock_routing.tools = ["vector_search"]
        mock_routing.confidence = 0.95
        mock_router.route = AsyncMock(return_value=mock_routing)
        mock_get_router.return_value = mock_router

        mock_exec_tool.return_value = "Sample search result"
        mock_lattice_ctx.return_value = []

        # Mock transcript service
        mock_service = MagicMock()
        mock_service.save_turn = AsyncMock()
        mock_transcript_service.return_value = mock_service

        # Capture the messages sent to Claude
        captured_messages = None

        async def capture_create(**kwargs):
            nonlocal captured_messages
            captured_messages = kwargs.get("messages")
            mock_content = MagicMock()
            mock_content.text = "Response"
            mock_response = MagicMock()
            mock_response.content = [mock_content]
            return mock_response

        mock_client = MagicMock()
        mock_client.messages.create = capture_create
        mock_anthropic_cls.return_value = mock_client

        agent = ChatAgent()
        await agent.chat("Test query", mock_context)

        assert captured_messages is not None
        user_message = captured_messages[-1]["content"]
        assert "Book Search" in user_message
        assert "Sample search result" in user_message

    @pytest.mark.asyncio
    @patch("app.agents.chat_agent.AsyncAnthropic")
    @patch("app.agents.chat_agent.get_query_router")
    @patch("app.agents.chat_agent.get_lattice_context_for_chat", new_callable=AsyncMock)
    async def test_conversation_history_included(
        self,
        mock_lattice_ctx,
        mock_get_router,
        mock_anthropic_cls,
        mock_context,
        mock_anthropic_response,
    ):
        """Conversation history should be included in messages."""
        mock_context.conversation_history = [
            {"role": "user", "content": "Previous question"},
            {"role": "assistant", "content": "Previous answer"},
        ]

        mock_router = MagicMock()
        mock_routing = MagicMock()
        mock_routing.tools = []
        mock_routing.confidence = 0.5
        mock_router.route = AsyncMock(return_value=mock_routing)
        mock_get_router.return_value = mock_router

        mock_lattice_ctx.return_value = []

        # Capture messages
        captured_messages = None

        async def capture_create(**kwargs):
            nonlocal captured_messages
            captured_messages = kwargs.get("messages")
            return mock_anthropic_response

        mock_client = MagicMock()
        mock_client.messages.create = capture_create
        mock_anthropic_cls.return_value = mock_client

        agent = ChatAgent()

        # Mock transcript service to avoid errors
        with patch("app.agents.chat_agent.get_transcript_service") as mock_ts:
            mock_service = MagicMock()
            mock_service.save_turn = AsyncMock()
            mock_ts.return_value = mock_service

            await agent.chat("Current question", mock_context)

        assert captured_messages is not None
        assert len(captured_messages) >= 3  # 2 from history + 1 current
        assert captured_messages[0]["content"] == "Previous question"
        assert captured_messages[1]["content"] == "Previous answer"
