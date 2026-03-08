"""
Query Router for Chat Agent.

Three-layer routing architecture:
1. Pattern matching (<1ms) - High confidence keyword patterns
2. Semantic Router (5-50ms) - Embedding similarity to route templates
3. Claude Haiku fallback (100-150ms) - LLM routing for ambiguous queries

@see pyri-chat-requirements-v2.md (routing rationale)
@see compass_artifact_wf-f89f0e1b (deep research findings)
"""

import os
import re
import logging
import time
from dataclasses import dataclass
from typing import List, Optional, Literal

from anthropic import AsyncAnthropic

from app.config import config
from app.tools.registry import get_tool_names

logger = logging.getLogger(__name__)


@dataclass
class RoutingDecision:
    """Result of query routing."""
    tools: List[str]
    confidence: float  # 0.0 to 1.0
    reasoning: str
    layer_used: Literal["pattern", "embedding", "llm"]
    latency_ms: float


# =============================================================================
# Layer 1: Pattern Matching
# =============================================================================

# High-confidence patterns that map directly to tools
TOOL_PATTERNS = {
    "vector_search": [
        r"\b(in the book|from the book|book says|chapter|passage|quote)\b",
        r"\b(what does|where does|find in|search for).*(book|text|reading)\b",
        r"\b(author (says|writes|mentions|argues))\b",
    ],
    "web_search": [
        r"\b(search online|look up|google|latest|current|recent|news)\b",
        r"\b(what is the|who is|when did).*(today|now|currently)\b",
        r"\b(wikipedia|article about)\b",
    ],
    "lattice_search": [
        r"\b(my notes|my highlights|what i (learned|wrote|noted))\b",
        r"\b(my knowledge|my understanding|what do i know)\b",
        r"\b(connect.*(to what i|to my)|relates to my)\b",
        r"\b(my mental model|my lattice)\b",
    ],
}

# Patterns that indicate multi-tool queries (should go to LLM for routing)
MULTI_INTENT_PATTERNS = [
    # Comparison queries that need both book and external sources
    r"\b(compare|contrast|versus|vs\.?|differ).*(book|author|bennett).*(research|online|external|current|latest)\b",
    r"\b(compare|contrast|versus|vs\.?|differ).*(research|online|external|current|latest).*(book|author|bennett)\b",
    # Explicit multi-source requests
    r"\b(book|author).*(and|with|also).*(online|web|research|current)\b",
    r"\b(online|web|research|current).*(and|with|also).*(book|author)\b",
    # Verification/fact-checking queries
    r"\b(verify|check|fact.check|validate).*(book|author|claims?).*(online|research|current)\b",
]


def _is_multi_intent_query(query: str) -> bool:
    """
    Check if query requires multiple tools (comparison, verification, etc.).

    These queries should skip pattern matching and go to LLM for proper routing.
    """
    query_lower = query.lower()
    for pattern in MULTI_INTENT_PATTERNS:
        if re.search(pattern, query_lower):
            return True
    return False


def pattern_route(query: str) -> Optional[RoutingDecision]:
    """
    Layer 1: Pattern matching for high-confidence routing.

    Returns RoutingDecision if a high-confidence pattern matches,
    None otherwise to fall through to next layer.

    Multi-intent queries (comparisons, verifications) skip pattern matching
    to allow LLM to determine the appropriate tool combination.
    """
    query_lower = query.lower()

    # Check for multi-intent queries first - these should go to LLM
    if _is_multi_intent_query(query):
        logger.info("Multi-intent query detected, skipping pattern matching")
        return None

    for tool, patterns in TOOL_PATTERNS.items():
        for pattern in patterns:
            if re.search(pattern, query_lower):
                return RoutingDecision(
                    tools=[tool],
                    confidence=0.95,
                    reasoning=f"Pattern match: {pattern}",
                    layer_used="pattern",
                    latency_ms=0.0  # Will be set by caller
                )

    return None


# =============================================================================
# Layer 2: Semantic Router (Embedding-based)
# =============================================================================

# Route templates for semantic similarity
# These are example queries that strongly indicate each tool
ROUTE_TEMPLATES = {
    "vector_search": [
        "What does the book say about entropy?",
        "Find the passage about natural selection",
        "What does the author argue about consciousness?",
        "Quote from chapter 3 about evolution",
        "Search the text for mentions of DNA",
    ],
    "web_search": [
        "What is the latest research on CRISPR?",
        "Who won the Nobel Prize this year?",
        "Current statistics on climate change",
        "Recent news about AI development",
        "Look up the definition of epistemology",
    ],
    "lattice_search": [
        "What have I learned about thermodynamics?",
        "Show my notes on natural selection",
        "How does this connect to what I read before?",
        "What's my understanding of entropy?",
        "My mental model of evolution",
    ],
    "no_tool": [
        "Hello, how are you?",
        "Tell me a joke",
        "What do you think about this?",
        "Can you explain this concept?",
        "I'm confused about something",
    ],
}


class SemanticRouter:
    """
    Embedding-based router using semantic similarity.

    Uses OpenAI embeddings to compare query against route templates.
    """

    def __init__(self):
        self._embeddings_cache = {}
        self._initialized = False

    async def _get_embedding(self, text: str) -> List[float]:
        """Get embedding for text, with caching."""
        if text in self._embeddings_cache:
            return self._embeddings_cache[text]

        from app.core.openai_client import get_openai_client
        client = get_openai_client()

        response = await client.embeddings.create(
            model=config.embedding_model,
            input=text
        )

        embedding = response.data[0].embedding
        self._embeddings_cache[text] = embedding
        return embedding

    def _cosine_similarity(self, a: List[float], b: List[float]) -> float:
        """Calculate cosine similarity between two vectors."""
        import math
        dot_product = sum(x * y for x, y in zip(a, b))
        norm_a = math.sqrt(sum(x * x for x in a))
        norm_b = math.sqrt(sum(x * x for x in b))
        if norm_a == 0 or norm_b == 0:
            return 0.0
        return dot_product / (norm_a * norm_b)

    async def initialize(self):
        """Pre-compute embeddings for route templates."""
        if self._initialized:
            return

        logger.info("Initializing semantic router (pre-computing embeddings)...")

        for tool, templates in ROUTE_TEMPLATES.items():
            for template in templates:
                await self._get_embedding(template)

        self._initialized = True
        logger.info(f"Semantic router initialized with {len(self._embeddings_cache)} embeddings")

    async def route(self, query: str) -> Optional[RoutingDecision]:
        """
        Route query using semantic similarity.

        Returns RoutingDecision if confidence > 0.5, None otherwise.
        """
        if not self._initialized:
            await self.initialize()

        query_embedding = await self._get_embedding(query)

        # Find best matching route
        best_tool = None
        best_score = 0.0
        best_template = None

        for tool, templates in ROUTE_TEMPLATES.items():
            for template in templates:
                template_embedding = self._embeddings_cache[template]
                score = self._cosine_similarity(query_embedding, template_embedding)

                if score > best_score:
                    best_score = score
                    best_tool = tool
                    best_template = template

        # Only return if confidence is meaningful
        if best_score >= 0.5 and best_tool and best_tool != "no_tool":
            # Map confidence: 0.5-0.9 raw → 0.5-0.9 displayed
            return RoutingDecision(
                tools=[best_tool] if best_tool != "no_tool" else [],
                confidence=best_score,
                reasoning=f"Similar to: '{best_template[:50]}...'",
                layer_used="embedding",
                latency_ms=0.0  # Will be set by caller
            )

        # Low confidence or no_tool match
        if best_tool == "no_tool" and best_score >= 0.7:
            return RoutingDecision(
                tools=[],
                confidence=best_score,
                reasoning="Conversational query - no tools needed",
                layer_used="embedding",
                latency_ms=0.0
            )

        return None


# Global semantic router instance
_semantic_router: Optional[SemanticRouter] = None


def get_semantic_router() -> SemanticRouter:
    """Get or create the semantic router singleton."""
    global _semantic_router
    if _semantic_router is None:
        _semantic_router = SemanticRouter()
    return _semantic_router


# =============================================================================
# Layer 3: Claude Haiku (LLM fallback)
# =============================================================================

async def llm_route(query: str) -> RoutingDecision:
    """
    Layer 3: Claude Haiku for ambiguous queries.

    Uses structured output to determine which tools to use.
    This is the fallback for queries that don't match patterns
    or have low embedding similarity.
    """
    client = AsyncAnthropic(api_key=config.anthropic_api_key)

    tool_names = get_tool_names()
    tools_desc = ", ".join(tool_names)

    prompt = f"""You are a query router for a reading companion AI. Analyze this query and determine which tools are needed.

Available tools:
- vector_search: Search book content for passages, quotes, what the author says
- web_search: Search the internet for current information, facts, recent events
- lattice_search: Search user's personal knowledge graph, their notes, what they've learned

Query: "{query}"

Respond with JSON only:
{{"tools": ["tool1", "tool2"], "confidence": 0.8, "reasoning": "brief explanation"}}

Rules:
- tools: List of tool names to use (can be empty for conversational queries, or MULTIPLE for comparison/verification queries)
- confidence: How confident you are (0.0-1.0)
- reasoning: One sentence explanation

IMPORTANT for multi-source queries:
- If user wants to COMPARE book content with external research → use BOTH vector_search AND web_search
- If user wants to VERIFY book claims against current knowledge → use BOTH vector_search AND web_search
- If user wants to connect book content with their notes → use BOTH vector_search AND lattice_search

If the query is conversational/greeting, use empty tools list.
If unsure, default to including vector_search (the book content).
"""

    response = await client.messages.create(
        model=config.chat_routing.model,
        max_tokens=config.chat_routing.max_tokens,
        temperature=config.chat_routing.temperature,
        messages=[{"role": "user", "content": prompt}]
    )

    # Parse JSON response
    import json
    try:
        content = response.content[0].text.strip()
        # Handle potential markdown code blocks
        if content.startswith("```"):
            content = content.split("```")[1]
            if content.startswith("json"):
                content = content[4:]
        data = json.loads(content)
    except (json.JSONDecodeError, IndexError) as e:
        logger.warning(f"Failed to parse LLM routing response: {e}")
        # Default to vector_search on parse failure
        data = {"tools": ["vector_search"], "confidence": 0.5, "reasoning": "Parse error - defaulting to book search"}

    return RoutingDecision(
        tools=data.get("tools", []),
        confidence=data.get("confidence", 0.5),
        reasoning=data.get("reasoning", "LLM routing"),
        layer_used="llm",
        latency_ms=0.0  # Will be set by caller
    )


# =============================================================================
# Layer 3 Alternative: DSPy Classifier
# =============================================================================

_dspy_classifier = None


def _get_dspy_classifier():
    """Get or create the DSPy classifier singleton (lazy-initialized)."""
    from app.agents.dspy_router import create_query_classifier
    global _dspy_classifier
    if _dspy_classifier is None:
        optimized_path = os.path.join(
            os.path.dirname(__file__), '..', '..', 'data', 'optimized_router.json'
        )
        if not os.path.exists(optimized_path):
            optimized_path = None
        _dspy_classifier = create_query_classifier(optimized_path)
    return _dspy_classifier


async def dspy_route(query: str) -> RoutingDecision:
    """Layer 3: DSPy-optimized classifier for ambiguous queries."""
    from app.agents.dspy_router import parse_tools_output
    try:
        classifier = _get_dspy_classifier()
        result = classifier(query=query)

        tools = parse_tools_output(result.tools)
        confidence = float(result.confidence) if hasattr(result, 'confidence') else 0.7
        confidence = max(0.0, min(1.0, confidence))
        reasoning = result.reasoning if hasattr(result, 'reasoning') else "DSPy classification"

        return RoutingDecision(
            tools=tools,
            confidence=confidence,
            reasoning=reasoning,
            layer_used="llm",
            latency_ms=0.0
        )
    except Exception as e:
        logger.warning(f"DSPy routing failed, falling back to LLM: {e}")
        return await llm_route(query)


# =============================================================================
# Main Router
# =============================================================================

class QueryRouter:
    """
    Three-layer query router.

    Routes queries through pattern matching → semantic similarity → LLM
    to determine which tools are needed with minimal latency.
    """

    def __init__(self):
        self.semantic_router = get_semantic_router()

    async def route(self, query: str) -> RoutingDecision:
        """
        Route a query to determine which tools to use.

        Args:
            query: User's question

        Returns:
            RoutingDecision with tools, confidence, and reasoning
        """
        start_time = time.perf_counter()

        # Layer 1: Pattern matching (<1ms)
        decision = pattern_route(query)
        if decision and decision.confidence >= 0.9:
            decision.latency_ms = (time.perf_counter() - start_time) * 1000
            logger.info(f"Routed via pattern: {decision.tools} ({decision.latency_ms:.1f}ms)")
            return decision

        # Layer 2: Semantic similarity (5-50ms)
        decision = await self.semantic_router.route(query)
        if decision and decision.confidence >= 0.7:
            decision.latency_ms = (time.perf_counter() - start_time) * 1000
            logger.info(f"Routed via embedding: {decision.tools} ({decision.latency_ms:.1f}ms)")
            return decision

        # Layer 3: DSPy or Claude Haiku (100-150ms)
        router_version = os.getenv("ROUTER_VERSION", "legacy")
        if router_version == "dspy":
            decision = await dspy_route(query)
        else:
            decision = await llm_route(query)
        decision.latency_ms = (time.perf_counter() - start_time) * 1000
        logger.info(f"Routed via {'DSPy' if router_version == 'dspy' else 'LLM'}: {decision.tools} ({decision.latency_ms:.1f}ms)")
        return decision


# Global router instance
_query_router: Optional[QueryRouter] = None


def get_query_router() -> QueryRouter:
    """Get or create the query router singleton."""
    global _query_router
    if _query_router is None:
        _query_router = QueryRouter()
    return _query_router
