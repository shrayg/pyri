"""
DSPy Modules for Chat Agent Optimization.

Defines DSPy Signatures for:
1. QueryClassifier - Routes queries to appropriate tools
2. ResponseGenerator - Generates Socratic reading companion responses

These modules are optimized via MIPROv2 and BootstrapFewShot respectively.

@see pyr-135-chat-agent-optimization-plan.md (Phase 4)
"""

import dspy
from typing import List, Optional


class QueryClassifier(dspy.Signature):
    """Classify a user query into the appropriate tool(s) for a reading companion.

    Available tools:
    - vector_search: Search book content for passages, quotes, author arguments
    - web_search: Search internet for current information, facts, research
    - lattice_search: Search user's personal knowledge graph, notes, mental models
    - [] (empty): No tools needed for conversational/greeting queries

    For comparison or verification queries, multiple tools may be needed.
    """
    query: str = dspy.InputField(desc="User's question about a book or reading")
    reasoning: str = dspy.OutputField(desc="Brief explanation of why these tools are needed")
    tools: str = dspy.OutputField(desc="Comma-separated list of tools needed (vector_search, web_search, lattice_search), or 'none' for direct response")
    confidence: float = dspy.OutputField(desc="Confidence in routing decision, 0.0-1.0")


class ResponseGenerator(dspy.Signature):
    """Generate a Socratic reading companion response using retrieved context.

    Pyri is warm, intellectually curious, and helps users deeply engage with books.
    Responses should:
    - Reference specific content from tools when available
    - Connect ideas to the user's learning journey
    - Promote deeper thinking (Socratic method)
    - Be concise (2-4 paragraphs unless more depth needed)
    """
    query: str = dspy.InputField(desc="User's question")
    tool_results: str = dspy.InputField(desc="Retrieved context from tools (book passages, web results, knowledge graph)")
    user_background: str = dspy.InputField(desc="User sketch and lattice context (expertise, interests, objectives)")
    response: str = dspy.OutputField(desc="Pyri's response — Socratic, insightful, grounded in evidence")


def create_query_classifier(optimized_path: Optional[str] = None) -> dspy.Module:
    """Create a QueryClassifier module, optionally loading optimized weights.

    Args:
        optimized_path: Path to optimized program JSON from MIPROv2.
                       If None, returns unoptimized ChainOfThought module.

    Returns:
        DSPy Module ready for inference
    """
    module = dspy.ChainOfThought(QueryClassifier)

    if optimized_path:
        try:
            module.load(optimized_path)
        except Exception:
            pass  # Fall back to unoptimized

    return module


def create_response_generator(optimized_path: Optional[str] = None) -> dspy.Module:
    """Create a ResponseGenerator module, optionally loading optimized weights.

    Args:
        optimized_path: Path to optimized program JSON from BootstrapFewShot.
                       If None, returns unoptimized ChainOfThought module.

    Returns:
        DSPy Module ready for inference
    """
    module = dspy.ChainOfThought(ResponseGenerator)

    if optimized_path:
        try:
            module.load(optimized_path)
        except Exception:
            pass  # Fall back to unoptimized

    return module


def parse_tools_output(tools_str: str) -> List[str]:
    """Parse the tools output from QueryClassifier into a list.

    Handles formats like:
    - "vector_search, web_search" -> ["vector_search", "web_search"]
    - "none" -> []
    - "vector_search" -> ["vector_search"]
    - "" -> []
    """
    if not tools_str or tools_str.strip().lower() == "none":
        return []

    valid_tools = {"vector_search", "web_search", "lattice_search"}
    tools = [t.strip() for t in tools_str.split(",")]
    return [t for t in tools if t in valid_tools]
