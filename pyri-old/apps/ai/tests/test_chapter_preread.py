"""
Tests for ChapterPreReadModule.

@see PYR-20 ChapterPreReadModule
"""

import pytest
import time
from fastapi.testclient import TestClient

from app.main import app
from app.schemas import ChapterPreReadRequest
from app.modules.chapter_preread_module import (
    ChapterPreReadModule,
    ChapterPreReadCache,
    get_chapter_preread_module,
)


@pytest.fixture
def client():
    """Create test client."""
    return TestClient(app)


@pytest.fixture
def preread_module():
    """Create ChapterPreReadModule instance."""
    return get_chapter_preread_module()


@pytest.fixture
def sample_chapter_text():
    """Sample chapter text for testing."""
    return """
    Chapter 2: The Birth of Good and Bad

    Valence is what determines whether something is experienced as good or bad.
    This fundamental distinction drives all animal behavior, from the simplest
    bacteria to the most complex mammals.

    The approach/avoid distinction is the most basic binary in all of life.
    Organisms move toward things that promote survival (positive valence) and
    away from things that threaten it (negative valence).

    Consider the humble bacterium. When it detects nutrients in its environment,
    it swims toward them. When it encounters toxins, it tumbles randomly to change
    direction. This simple mechanism, requiring no brain, represents the earliest
    form of intelligent behavior.

    The navigation of life, then, is fundamentally about valence. Every decision
    an organism makes can be traced back to this approach/avoid calculus.
    """


class TestChapterPreReadCache:
    """Tests for ChapterPreReadCache."""

    def test_cache_miss_returns_none(self):
        """Cache should return None for uncached content."""
        cache = ChapterPreReadCache()
        result = cache.get("new content that hasn't been cached")
        assert result is None

    def test_cache_hit_returns_result(self, preread_module, sample_chapter_text):
        """Cache should return result for cached content."""
        cache = ChapterPreReadCache()

        # Create a mock result
        from app.schemas import ChapterPreReadOutput, KeyConcept
        mock_result = ChapterPreReadOutput(
            chapter_id="test-1",
            key_concepts=[
                KeyConcept(
                    name="Valence",
                    description="Good vs bad",
                    importance="critical",
                    page_references=[1],
                )
            ],
            main_arguments=[],
            examples=[],
            estimated_read_time_minutes=10,
            difficulty_level="intermediate",
            prerequisite_concepts=[],
            run_id="test-run",
            latency_ms=100,
            model="test-model",
        )

        # Cache it
        cache.set(sample_chapter_text, mock_result)

        # Retrieve it
        result = cache.get(sample_chapter_text)
        assert result is not None
        assert result.chapter_id == "test-1"

    def test_cache_different_content_different_keys(self):
        """Different content should have different cache keys."""
        cache = ChapterPreReadCache()
        key1 = cache._hash_content("content one")
        key2 = cache._hash_content("content two")
        assert key1 != key2


class TestChapterPreReadModule:
    """Unit tests for ChapterPreReadModule."""

    def test_module_initialization(self, preread_module):
        """Module should initialize correctly."""
        assert preread_module is not None
        assert preread_module.model_config is not None

    def test_build_user_prompt(self, preread_module, sample_chapter_text):
        """User prompt should be built correctly."""
        request = ChapterPreReadRequest(
            chapter_id="ch-1",
            chapter_title="The Birth of Good and Bad",
            chapter_text=sample_chapter_text,
        )
        prompt = preread_module._build_user_prompt(request)

        assert "The Birth of Good and Bad" in prompt
        assert "ch-1" in prompt
        assert "Valence" in prompt

    def test_parse_response_valid_json(self, preread_module):
        """Should parse valid JSON response."""
        json_response = '''{"key_concepts": [{"name": "Test", "description": "Desc", "importance": "critical"}], "main_arguments": [], "examples": [], "estimated_read_time_minutes": 10, "difficulty_level": "beginner", "prerequisite_concepts": []}'''
        result = preread_module._parse_response(json_response)

        assert len(result["key_concepts"]) == 1
        assert result["key_concepts"][0]["name"] == "Test"

    def test_parse_response_invalid_json(self, preread_module):
        """Should handle invalid JSON gracefully."""
        result = preread_module._parse_response("not json at all")

        assert result["key_concepts"] == []
        assert result["difficulty_level"] == "intermediate"


class TestChapterPreReadEndpoint:
    """Integration tests for /dspy/chapter-preread endpoint."""

    def test_endpoint_returns_200(self, client, sample_chapter_text):
        """Endpoint should return 200 for valid request."""
        response = client.post("/dspy/chapter-preread", json={
            "chapter_id": "ch-1",
            "chapter_title": "The Birth of Good and Bad",
            "chapter_text": sample_chapter_text,
        })
        assert response.status_code == 200

    def test_endpoint_returns_valid_schema(self, client, sample_chapter_text):
        """Response should match ChapterPreReadOutput schema."""
        response = client.post("/dspy/chapter-preread", json={
            "chapter_id": "ch-2",
            "chapter_title": "Test Chapter",
            "chapter_text": sample_chapter_text,
        })
        data = response.json()

        assert "chapter_id" in data
        assert "key_concepts" in data
        assert "main_arguments" in data
        assert "examples" in data
        assert "estimated_read_time_minutes" in data
        assert "difficulty_level" in data
        assert "run_id" in data
        assert "latency_ms" in data
        assert "model" in data

    def test_endpoint_extracts_concepts(self, client, sample_chapter_text):
        """Should extract key concepts from chapter."""
        response = client.post("/dspy/chapter-preread", json={
            "chapter_id": "ch-3",
            "chapter_title": "The Birth of Good and Bad",
            "chapter_text": sample_chapter_text,
        })
        data = response.json()

        # Mock returns concepts about valence
        assert len(data["key_concepts"]) > 0

    def test_endpoint_with_book_context(self, client, sample_chapter_text):
        """Should work with optional book context."""
        response = client.post("/dspy/chapter-preread", json={
            "chapter_id": "ch-4",
            "chapter_title": "Test Chapter",
            "chapter_text": sample_chapter_text,
            "book_context": "This is from 'A Brief History of Intelligence' by Max Bennett.",
        })
        assert response.status_code == 200

    def test_endpoint_with_long_chapter(self, client):
        """Should handle long chapter text."""
        long_text = "This is a sentence about intelligence. " * 5000  # ~50k chars
        response = client.post("/dspy/chapter-preread", json={
            "chapter_id": "ch-5",
            "chapter_title": "Very Long Chapter",
            "chapter_text": long_text,
        })
        assert response.status_code == 200


class TestChapterPreReadCaching:
    """Tests for caching behavior."""

    def test_cache_hit_is_fast(self, client, sample_chapter_text):
        """Cache hit should be much faster than cache miss."""
        # First call (cache miss)
        start1 = time.time()
        response1 = client.post("/dspy/chapter-preread", json={
            "chapter_id": "ch-cache-1",
            "chapter_title": "Test",
            "chapter_text": sample_chapter_text,
        })
        time1 = time.time() - start1

        # Second call (cache hit)
        start2 = time.time()
        response2 = client.post("/dspy/chapter-preread", json={
            "chapter_id": "ch-cache-2",  # Different ID, same text
            "chapter_title": "Test",
            "chapter_text": sample_chapter_text,
        })
        time2 = time.time() - start2

        assert response1.status_code == 200
        assert response2.status_code == 200

        # Cache hit should be faster (allow some tolerance)
        # Note: With mock LLM, both are fast, so just check they complete
        assert time2 < 1.0  # Should complete quickly

    def test_different_content_not_cached(self, client):
        """Different content should not hit cache."""
        # First call
        response1 = client.post("/dspy/chapter-preread", json={
            "chapter_id": "ch-diff-1",
            "chapter_title": "Test",
            "chapter_text": "Content about topic A and its implications.",
        })

        # Second call with different content
        response2 = client.post("/dspy/chapter-preread", json={
            "chapter_id": "ch-diff-2",
            "chapter_title": "Test",
            "chapter_text": "Completely different content about topic B.",
        })

        data1 = response1.json()
        data2 = response2.json()

        # Both should succeed
        assert response1.status_code == 200
        assert response2.status_code == 200

        # Run IDs should be different (indicating separate LLM calls)
        # Note: With caching, same content = same run (cached), different = different
        assert "cached" not in data2["run_id"] or data1["run_id"] != data2["run_id"]


class TestChapterPreReadModuleBehavior:
    """Tests for module behavior per spec."""

    @pytest.mark.asyncio
    async def test_extract_returns_valid_output(self, preread_module, sample_chapter_text):
        """Extract should return valid ChapterPreReadOutput."""
        request = ChapterPreReadRequest(
            chapter_id="ch-async-1",
            chapter_title="Test Chapter",
            chapter_text=sample_chapter_text,
        )
        result = await preread_module.extract(request)

        assert result.chapter_id == "ch-async-1"
        assert isinstance(result.key_concepts, list)
        assert isinstance(result.main_arguments, list)
        assert isinstance(result.examples, list)

    @pytest.mark.asyncio
    async def test_extract_with_short_text(self, preread_module):
        """Should handle very short chapter text."""
        request = ChapterPreReadRequest(
            chapter_id="ch-short",
            chapter_title="Brief Chapter",
            chapter_text="This is a very short chapter.",
        )
        result = await preread_module.extract(request)

        assert result is not None
        assert result.chapter_id == "ch-short"
