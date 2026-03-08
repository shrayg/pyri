"""Tests for Layer 1 pattern-based routing."""

import pytest
from app.agents.router import pattern_route


class TestPatternRouter:
    """Test regex pattern matching for tool routing."""

    def test_vector_search_book_queries(self):
        """Book content queries should route to vector_search."""
        queries = [
            "What does the book say about consciousness?",
            "Find the passage about neural networks",
            "Quote from the book where it discusses memory",
            "In the book, what is said about learning?",
            "The author argues that perception is key",
            "The author writes about consciousness",
            "Search for this in the reading",
        ]
        for q in queries:
            result = pattern_route(q)
            assert result is not None, f"Expected routing for: {q}"
            assert "vector_search" in result.tools, f"Expected vector_search for: {q}"
            assert result.confidence >= 0.9, f"Expected high confidence for: {q}"
            assert result.layer_used == "pattern"

    def test_web_search_queries(self):
        """External knowledge queries should route to web_search."""
        queries = [
            "What is the latest research on neuroplasticity?",
            "Search online for reviews of this book",
            "Look up current events about AI",
            "Google information about quantum physics",
            "What is the recent news about AI?",
            "Who is the president currently?",
            "When did the election happen now?",
        ]
        for q in queries:
            result = pattern_route(q)
            assert result is not None, f"Expected routing for: {q}"
            assert "web_search" in result.tools, f"Expected web_search for: {q}"
            assert result.confidence >= 0.9

    def test_lattice_search_queries(self):
        """Personal knowledge queries should route to lattice_search."""
        queries = [
            "What do I know about quantum physics?",
            "How does this connect to my understanding?",
            "What are my notes on this topic?",
            "In my knowledge graph, what relates to AI?",
            "My highlights about neural networks",
            "What I learned about consciousness",
            "Connect this to what I know",
            "In my mental model, how does this fit?",
        ]
        for q in queries:
            result = pattern_route(q)
            assert result is not None, f"Expected routing for: {q}"
            assert "lattice_search" in result.tools, f"Expected lattice_search for: {q}"
            assert result.confidence >= 0.9

    def test_no_match_returns_none(self):
        """Ambiguous queries should return None (fall through to next layer)."""
        queries = [
            "Tell me more",
            "Interesting",
            "Why?",
            "I disagree",
            "Continue",
            "Yes",
        ]
        for q in queries:
            result = pattern_route(q)
            assert result is None, f"Expected None for ambiguous: {q}"

    def test_multi_intent_returns_none(self):
        """Multi-intent queries should return None to allow LLM routing."""
        queries = [
            "Compare the book's view with current research",
            "How does the author's claim contrast with online sources?",
            "Verify the author's claims with current research",
            "Check if the book's arguments match current research",
        ]
        for q in queries:
            result = pattern_route(q)
            assert result is None, f"Expected None for multi-intent: {q}"

    def test_confidence_is_high(self):
        """Pattern matches should have high confidence (0.95)."""
        result = pattern_route("What does the book say about love?")
        assert result is not None
        assert result.confidence == 0.95
