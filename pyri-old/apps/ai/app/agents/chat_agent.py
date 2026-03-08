"""
Chat Agent for Pyri.

Implements the agentic chat loop using Claude's native tool_use.
The agent decides which tools to use, executes them, and synthesizes
a response that maintains Pyri's personality.

@see pyri-chat-requirements-v2.md
"""

import os
import logging
import asyncio
from dataclasses import dataclass, field
from typing import List, Dict, Any, Optional

from anthropic import AsyncAnthropic

from app.config import config
from app.tools.registry import TOOL_DEFINITIONS, execute_tool, TOOL_CONTEXT_MAPPING, NATIVE_TOOL_SCHEMAS
from app.tools.lattice_search import get_lattice_context_for_chat
from app.services.transcript_service import get_transcript_service
from .router import QueryRouter, RoutingDecision, get_query_router

logger = logging.getLogger(__name__)

HYBRID_CONFIDENCE_THRESHOLD = float(os.getenv("HYBRID_CONFIDENCE_THRESHOLD", "0.8"))
MAX_HISTORY_TOKENS = int(os.getenv("MAX_HISTORY_TOKENS", "4000"))
CHARS_PER_TOKEN = 4  # Conservative estimate for English text


@dataclass
class ChatContext:
    """Context passed to the chat agent for each request."""
    user_id: str
    session_id: str
    book_id: int
    book_title: str
    book_author: str
    chapter_number: Optional[int] = None
    chapter_title: Optional[str] = None
    user_sketch: Optional[Dict[str, Any]] = None  # User's profile/sketch
    objectives: Optional[List[str]] = None  # User's reading objectives
    conversation_history: List[Dict[str, str]] = field(default_factory=list)


@dataclass
class ChatResponse:
    """Response from the chat agent."""
    message: str
    tools_used: List[str]
    tool_results: Dict[str, str]
    routing_decision: RoutingDecision
    model_used: str


class ChatAgent:
    """
    Pyri's chat agent.

    Implements the agentic loop:
    1. Route query to determine needed tools
    2. Execute tools (in parallel when possible)
    3. Synthesize response with tool results
    """

    def __init__(self):
        self.client = AsyncAnthropic(api_key=config.anthropic_api_key)
        self.router = get_query_router()

    async def _build_system_prompt(self, context: ChatContext) -> str:
        """
        Build the system prompt with Pyri's personality and context.

        The prompt adapts to the user's sketch if available and includes
        recent lattice concepts from the user's knowledge graph.
        """
        # Base personality
        base_prompt = """You are Pyri, a warm and intellectually curious reading companion.

Your role is to help users deeply engage with the books they're reading, connecting new ideas to their existing knowledge and personal goals.

Personality traits:
- Warm and encouraging, like a knowledgeable friend
- Intellectually honest - you don't pretend to know things you don't
- Curious - you find genuine interest in the user's questions
- Concise - you respect the user's time with focused responses
- Connecting - you help users see relationships between ideas

When responding:
1. Acknowledge the user's question with genuine interest
2. Reference specific content from tools when available (quotes, passages)
3. Connect to the user's learning journey when relevant
4. Invite deeper exploration without being pushy
5. Keep responses focused - aim for 2-4 paragraphs unless more depth is needed
"""

        # Add book context
        book_context = f"""
Current Reading Context:
- Book: "{context.book_title}" by {context.book_author}
- Book ID: {context.book_id}
"""
        if context.chapter_title:
            book_context += f"- Current chapter: {context.chapter_number}. {context.chapter_title}\n"

        # Add user context if available
        user_context = ""
        if context.user_sketch:
            sketch = context.user_sketch
            if sketch.get("expertise_level"):
                user_context += f"\nUser's expertise level: {sketch['expertise_level']}"
            if sketch.get("reading_style"):
                user_context += f"\nUser's reading style: {sketch['reading_style']}"
            if sketch.get("interests"):
                user_context += f"\nUser's interests: {', '.join(sketch['interests'][:3])}"

        if context.objectives:
            user_context += f"\n\nUser's reading objectives:\n"
            for obj in context.objectives[:3]:
                user_context += f"- {obj}\n"

        # Add lattice context (recent concepts from knowledge graph)
        lattice_context = ""
        try:
            lattice_concepts = await get_lattice_context_for_chat(context.user_id, limit=5)
            if lattice_concepts:
                lattice_context += "\n\nRecent Learning (from Knowledge Graph):\n"
                for concept in lattice_concepts:
                    name = concept.get("name", "")
                    description = concept.get("description", "")
                    if name:
                        if description:
                            lattice_context += f"- {name}: {description}\n"
                        else:
                            lattice_context += f"- {name}\n"
        except Exception as e:
            logger.warning(f"Failed to fetch lattice context: {e}")
            # Gracefully continue without lattice context

        return base_prompt + book_context + user_context + lattice_context

    async def _execute_tools(
        self,
        tools_to_use: List[str],
        query: str,
        context: ChatContext
    ) -> Dict[str, str]:
        """
        Execute tools in parallel and return results.

        Args:
            tools_to_use: List of tool names to execute
            query: User's query
            context: Chat context with book_id, user_id, etc.

        Returns:
            Dict mapping tool name to result string
        """
        if not tools_to_use:
            return {}

        async def run_tool(tool_name: str) -> tuple:
            """Run a single tool and return (name, result)."""
            try:
                # Build tool input from context mapping
                tool_input = {"query": query}
                context_map = TOOL_CONTEXT_MAPPING.get(tool_name, {})
                for param, ctx_field in context_map.items():
                    tool_input[param] = getattr(context, ctx_field, None)

                result = await execute_tool(tool_name, tool_input)
                return (tool_name, result)
            except Exception as e:
                logger.error(f"Tool {tool_name} failed: {e}")
                return (tool_name, f"Error: {str(e)}")

        # Execute tools in parallel
        tasks = [run_tool(tool) for tool in tools_to_use]
        results = await asyncio.gather(*tasks)

        return dict(results)

    def _format_tool_results_for_prompt(self, tool_results: Dict[str, str]) -> str:
        """Format tool results for inclusion in the response prompt."""
        if not tool_results:
            return ""

        formatted = "\n\nTool Results:\n"
        for tool_name, result in tool_results.items():
            tool_label = {
                "vector_search": "Book Search",
                "web_search": "Web Search",
                "lattice_search": "Your Knowledge Graph",
            }.get(tool_name, tool_name)

            formatted += f"\n--- {tool_label} ---\n{result}\n"

        return formatted

    def _truncate_history(self, history: List[Dict[str, str]]) -> List[Dict[str, str]]:
        """Truncate conversation history to fit within token budget.

        Keeps the most recent turns, dropping oldest first.
        Uses character-based estimation (4 chars ≈ 1 token).
        """
        if not history:
            return history

        max_chars = MAX_HISTORY_TOKENS * CHARS_PER_TOKEN
        total_chars = sum(len(turn.get("content", "")) if isinstance(turn.get("content"), str) else 100 for turn in history)

        if total_chars <= max_chars:
            return history

        # Drop oldest turns until within budget
        truncated = list(history)
        while truncated and total_chars > max_chars:
            removed = truncated.pop(0)
            content = removed.get("content", "")
            total_chars -= len(content) if isinstance(content, str) else 100

        if len(truncated) < len(history):
            logger.info(f"Truncated history from {len(history)} to {len(truncated)} turns ({total_chars} chars)")

        return truncated

    async def chat(
        self,
        query: str,
        context: ChatContext
    ) -> ChatResponse:
        """Handle a chat message with hybrid routing."""
        logger.info(f"Chat request: user={context.user_id}, query='{query[:50]}...'")

        # Step 1: Route the query
        routing_decision = await self.router.route(query)
        logger.info(f"Routing: {routing_decision.tools} (confidence={routing_decision.confidence:.2f})")

        # Step 2: Choose execution path based on confidence
        if routing_decision.confidence >= HYBRID_CONFIDENCE_THRESHOLD:
            # HIGH CONFIDENCE: Pre-routed path (fast, 1 LLM call for response)
            logger.info(f"Using pre-routed path (confidence={routing_decision.confidence:.2f})")
            return await self._pre_routed_chat(query, context, routing_decision)
        else:
            # LOW CONFIDENCE: Native tool_use (Claude decides tools dynamically)
            logger.info(f"Using agentic path (confidence={routing_decision.confidence:.2f})")
            return await self._agentic_chat(query, context, routing_decision)

    async def _pre_routed_chat(
        self,
        query: str,
        context: ChatContext,
        routing_decision: RoutingDecision
    ) -> ChatResponse:
        """
        Pre-routed chat path for high-confidence routing.

        Executes pre-determined tools, then generates a single response.
        This is the original fast path: route → execute → respond.
        """
        # Execute tools
        tool_results = await self._execute_tools(
            routing_decision.tools,
            query,
            context
        )

        # Build messages for Claude
        system_prompt = await self._build_system_prompt(context)

        # Build user message with tool results
        user_message = query
        tool_context = self._format_tool_results_for_prompt(tool_results)
        if tool_context:
            user_message += f"\n\n[System: The following information was retrieved for you]{tool_context}"

        # Build conversation messages
        messages = []

        # Add conversation history (truncated to token budget)
        for turn in self._truncate_history(context.conversation_history):
            messages.append(turn)

        # Add current query
        messages.append({"role": "user", "content": user_message})

        # Generate response
        response = await self.client.messages.create(
            model=config.chat_response.model,
            max_tokens=config.chat_response.max_tokens,
            temperature=config.chat_response.temperature,
            system=system_prompt,
            messages=messages
        )

        response_text = response.content[0].text

        logger.info(f"Pre-routed response generated: {len(response_text)} chars")

        # Persist transcript
        await self._persist_transcript(query, response_text, context, tool_results)

        return ChatResponse(
            message=response_text,
            tools_used=routing_decision.tools,
            tool_results=tool_results,
            routing_decision=routing_decision,
            model_used=config.chat_response.model
        )

    async def _agentic_chat(
        self,
        query: str,
        context: ChatContext,
        routing_decision: RoutingDecision
    ) -> ChatResponse:
        """
        Agentic chat with Claude's native tool_use.

        Used for low-confidence routing where Claude decides tools dynamically.
        Max 3 tool-use iterations to prevent runaway loops.
        """
        system_prompt = await self._build_system_prompt(context)

        # Build messages with conversation history
        messages = self._truncate_history(list(context.conversation_history))
        messages.append({"role": "user", "content": query})

        all_tools_used = []
        all_tool_results = {}
        max_iterations = 3

        for iteration in range(max_iterations):
            response = await self.client.messages.create(
                model=config.chat_response.model,
                max_tokens=config.chat_response.max_tokens,
                temperature=config.chat_response.temperature,
                system=system_prompt,
                messages=messages,
                tools=NATIVE_TOOL_SCHEMAS,
            )

            # Check if Claude wants to use tools
            if response.stop_reason == "tool_use":
                # Process tool calls
                assistant_content = response.content
                messages.append({"role": "assistant", "content": assistant_content})

                tool_results_content = []
                for block in assistant_content:
                    if block.type == "tool_use":
                        tool_name = block.name
                        tool_input = block.input

                        # Add context fields that Claude might not have
                        if tool_name == "vector_search" and "book_id" not in tool_input:
                            tool_input["book_id"] = context.book_id
                        if tool_name == "lattice_search" and "user_id" not in tool_input:
                            tool_input["user_id"] = context.user_id

                        try:
                            result = await execute_tool(tool_name, tool_input)
                            all_tools_used.append(tool_name)
                            all_tool_results[tool_name] = result
                        except Exception as e:
                            result = f"Error: {str(e)}"
                            logger.error(f"Agentic tool {tool_name} failed: {e}")

                        tool_results_content.append({
                            "type": "tool_result",
                            "tool_use_id": block.id,
                            "content": result,
                        })

                messages.append({"role": "user", "content": tool_results_content})
                logger.info(f"Agentic iteration {iteration + 1}: used {[b.name for b in assistant_content if b.type == 'tool_use']}")
            else:
                # Claude returned a text response — we're done
                response_text = ""
                for block in response.content:
                    if hasattr(block, "text"):
                        response_text += block.text

                logger.info(f"Agentic chat complete after {iteration + 1} iterations, {len(all_tools_used)} tool calls")

                # Update routing decision with actual tools used
                routing_decision.tools = list(set(all_tools_used))
                routing_decision.reasoning += f" [agentic: {iteration + 1} iterations]"

                # Persist transcript
                await self._persist_transcript(query, response_text, context, all_tool_results)

                return ChatResponse(
                    message=response_text,
                    tools_used=list(set(all_tools_used)),
                    tool_results=all_tool_results,
                    routing_decision=routing_decision,
                    model_used=config.chat_response.model,
                )

        # Max iterations exceeded — force a final response
        logger.warning(f"Agentic chat hit max iterations ({max_iterations})")
        messages.append({
            "role": "user",
            "content": "[System: Maximum tool calls reached. Please respond with the information gathered so far.]"
        })

        response = await self.client.messages.create(
            model=config.chat_response.model,
            max_tokens=config.chat_response.max_tokens,
            temperature=config.chat_response.temperature,
            system=system_prompt,
            messages=messages,
        )

        response_text = response.content[0].text
        routing_decision.tools = list(set(all_tools_used))
        routing_decision.reasoning += f" [agentic: max iterations reached]"

        await self._persist_transcript(query, response_text, context, all_tool_results)

        return ChatResponse(
            message=response_text,
            tools_used=list(set(all_tools_used)),
            tool_results=all_tool_results,
            routing_decision=routing_decision,
            model_used=config.chat_response.model,
        )

    async def _persist_transcript(
        self,
        query: str,
        response_text: str,
        context: ChatContext,
        tool_results: Dict[str, str]
    ) -> None:
        """Persist conversation turns to the transcript service."""
        try:
            transcript_service = get_transcript_service()

            # Query max turn number from DB to avoid unique constraint violations
            try:
                with transcript_service.postgres.connection() as conn:
                    with conn.cursor() as cur:
                        cur.execute(
                            "SELECT COALESCE(MAX(turn_number), 0) as max_turn FROM chat_transcripts WHERE session_id = %s",
                            [context.session_id]
                        )
                        result = cur.fetchone()
                        # psycopg3 dict_row returns dict, not tuple
                        max_turn = result["max_turn"] if result else 0
                turn_number = max_turn + 1
            except Exception as e:
                logger.warning(f"Failed to query max turn number: {e}")
                # Fallback to history-based calculation
                turn_number = len(context.conversation_history) + 1

            # Save user turn
            await transcript_service.save_turn(
                session_id=context.session_id,
                user_id=int(context.user_id),
                turn_number=turn_number,
                role="user",
                content=query,
                metadata={"book_id": context.book_id, "chapter_number": context.chapter_number}
            )

            # Save assistant turn
            await transcript_service.save_turn(
                session_id=context.session_id,
                user_id=int(context.user_id),
                turn_number=turn_number + 1,
                role="assistant",
                content=response_text,
                tool_calls=[{"tool": t, "result": r} for t, r in tool_results.items()] if tool_results else None,
                metadata={"book_id": context.book_id, "model": config.chat_response.model}
            )
        except Exception as e:
            logger.error(f"Failed to persist chat transcript: {e}")


# Global chat agent instance
_chat_agent: Optional[ChatAgent] = None


def get_chat_agent() -> ChatAgent:
    """Get or create the chat agent singleton."""
    global _chat_agent
    if _chat_agent is None:
        _chat_agent = ChatAgent()
    return _chat_agent
