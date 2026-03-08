"""
DSPy ResponseGenerator Module for Phase 6.1 of PYR-135.

Provides async wrapper for ResponseGenerator signature from dspy_router.py.
Uses lazy import pattern to avoid requiring dspy for all imports.

Environment Variables:
    RESPONSE_GENERATOR_ENABLED: Set to "true" to enable DSPy response generation (default: "false")
"""

import os
import asyncio
from typing import Optional

# Lazy import - only load dspy when actually needed
_dspy = None
_ResponseGenerator = None
_ChainOfThought = None


def _ensure_dspy():
    """Lazy load dspy modules."""
    global _dspy, _ResponseGenerator, _ChainOfThought
    if _dspy is None:
        import dspy
        from app.agents.dspy_router import ResponseGenerator
        _dspy = dspy
        _ResponseGenerator = ResponseGenerator
        _ChainOfThought = dspy.ChainOfThought


class DSPyResponseGenerator:
    """Async wrapper for DSPy ResponseGenerator module.

    Handles:
    - Loading optimized weights from data/optimized_response.json
    - Fallback to standard ChainOfThought if no weights available
    - Async compatibility via asyncio.to_thread
    """

    def __init__(self, optimized_weights_path: Optional[str] = None):
        """Initialize ResponseGenerator module.

        Args:
            optimized_weights_path: Path to optimized weights JSON.
                                   Defaults to data/optimized_response.json if exists.
        """
        _ensure_dspy()

        # Default path if not provided
        if optimized_weights_path is None:
            optimized_weights_path = os.path.join(
                os.path.dirname(os.path.dirname(__file__)),
                "data",
                "optimized_response.json"
            )

        # Create base module
        self.module = _ChainOfThought(_ResponseGenerator)

        # Try to load optimized weights
        if optimized_weights_path and os.path.exists(optimized_weights_path):
            try:
                self.module.load(optimized_weights_path)
                self.optimized = True
            except Exception:
                self.optimized = False
        else:
            self.optimized = False

    async def generate(
        self,
        query: str,
        tool_results_str: str,
        user_background_str: str
    ) -> str:
        """Generate a Socratic reading companion response.

        Args:
            query: User's question or comment
            tool_results_str: Results from tools (book passages, web results, knowledge graph)
            user_background_str: User sketch and lattice context

        Returns:
            Warm, Socratic response that connects ideas
        """
        # Run sync DSPy call in thread pool for async compatibility
        def _sync_generate():
            prediction = self.module(
                query=query,
                tool_results=tool_results_str,
                user_background=user_background_str
            )
            return prediction.response

        return await asyncio.to_thread(_sync_generate)


# Singleton instance
_response_generator: Optional[DSPyResponseGenerator] = None


def get_dspy_response_generator(
    optimized_weights_path: Optional[str] = None
) -> Optional[DSPyResponseGenerator]:
    """Get singleton DSPyResponseGenerator instance.

    Only creates instance if RESPONSE_GENERATOR_ENABLED=true.

    Args:
        optimized_weights_path: Path to optimized weights JSON

    Returns:
        DSPyResponseGenerator instance if enabled, None otherwise
    """
    global _response_generator

    # Check environment variable
    enabled = os.getenv("RESPONSE_GENERATOR_ENABLED", "false").lower() == "true"
    if not enabled:
        return None

    # Create singleton on first call
    if _response_generator is None:
        _response_generator = DSPyResponseGenerator(optimized_weights_path)

    return _response_generator
