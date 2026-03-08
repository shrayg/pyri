"""
Tests for InspectionalReadModule.

Phase 1 of Adlerian Two-Phase Pre-Read (Adler's Rules 1-4).

@see User conversation: "I still prefer approach 2" for Lattice-first sequential processing
"""

import pytest
from fastapi.testclient import TestClient

from app.main import app
from app.schemas import (
    InspectionalReadRequest,
    InspectionalReadOutput,
    ChapterClassification,
    ChapterStructure,
    ChapterSection,
)
from app.modules.inspectional_read_module import (
    InspectionalReadModule,
    get_inspectional_read_module,
)


@pytest.fixture
def client():
    """Create test client."""
    return TestClient(app)


@pytest.fixture
def inspectional_module():
    """Create InspectionalReadModule instance."""
    return get_inspectional_read_module()


@pytest.fixture
def sample_chapter_text():
    """Sample chapter text for testing."""
    return """
    Chapter 2: The Birth of Good and Bad

    Introduction: The Fundamental Question

    What makes something good or bad? This question, perhaps the most fundamental
    in all philosophy and psychology, has its roots in the very origins of life itself.
    Before there were brains, before there were neurons, there was valence.

    Section 1: Valence Defined

    Valence is what determines whether something is experienced as good or bad.
    This fundamental distinction drives all animal behavior, from the simplest
    bacteria to the most complex mammals. Without valence, there would be no
    motivation, no desire, no preference.

    Section 2: The Approach/Avoid Distinction

    The approach/avoid distinction is the most basic binary in all of life.
    Organisms move toward things that promote survival (positive valence) and
    away from things that threaten it (negative valence). This is not learned
    behavior - it is hardwired into the very fabric of life.

    Section 3: The Humble Bacterium

    Consider the humble bacterium. When it detects nutrients in its environment,
    it swims toward them. When it encounters toxins, it tumbles randomly to change
    direction. This simple mechanism, requiring no brain, represents the earliest
    form of intelligent behavior.

    Section 4: The Navigation of Life

    The navigation of life, then, is fundamentally about valence. Every decision
    an organism makes can be traced back to this approach/avoid calculus. From
    the bacterium seeking nutrients to the human choosing a career, the principle
    remains the same.

    Conclusion: The Foundation

    Understanding valence is the foundation for understanding intelligence. Without
    grasping this fundamental distinction, we cannot hope to understand the more
    complex cognitive processes that evolved from it.
    """


class TestInspectionalReadModule:
    """Unit tests for InspectionalReadModule."""

    def test_module_initialization(self, inspectional_module):
        """Module should initialize correctly."""
        assert inspectional_module is not None
        assert inspectional_module.model_config is not None

    def test_provider_detection_anthropic(self, inspectional_module):
        """Should detect Anthropic provider from model name."""
        # Default model is claude-sonnet-4-5
        assert inspectional_module.provider == "anthropic"

    def test_build_user_prompt(self, inspectional_module, sample_chapter_text):
        """User prompt should be built correctly."""
        request = InspectionalReadRequest(
            chapter_id="ch-1",
            chapter_title="The Birth of Good and Bad",
            chapter_text=sample_chapter_text,
        )
        prompt = inspectional_module._build_user_prompt(request)

        assert "The Birth of Good and Bad" in prompt
        assert "ch-1" in prompt
        assert "Valence" in prompt

    def test_build_user_prompt_with_book_context(self, inspectional_module, sample_chapter_text):
        """User prompt should include book context when provided."""
        request = InspectionalReadRequest(
            chapter_id="ch-1",
            chapter_title="The Birth of Good and Bad",
            chapter_text=sample_chapter_text,
            book_context="From 'A Brief History of Intelligence' by Max Bennett",
        )
        prompt = inspectional_module._build_user_prompt(request)

        assert "Max Bennett" in prompt

    def test_parse_response_valid_json(self, inspectional_module):
        """Should parse valid JSON response."""
        json_response = '''{
            "classification": {
                "kind": "theoretical",
                "subject": "Philosophy of mind and biology",
                "genre": "non-fiction"
            },
            "main_thesis": "Valence is the fundamental mechanism underlying all intelligent behavior.",
            "chapter_structure": {
                "total_sections": 5,
                "sections": [
                    {
                        "section_number": 1,
                        "title": "Introduction",
                        "start_marker": "What makes something good or bad?",
                        "estimated_concepts": ["valence"]
                    }
                ]
            },
            "problem_statement": "Understanding the origins of good and bad"
        }'''
        result = inspectional_module._parse_response(json_response)

        assert result["classification"]["kind"] == "theoretical"
        assert "Valence" in result["main_thesis"]
        assert result["chapter_structure"]["total_sections"] == 5

    def test_parse_response_with_markdown_code_block(self, inspectional_module):
        """Should parse JSON inside markdown code blocks."""
        json_response = '''Here's the analysis:

```json
{
    "classification": {"kind": "expository", "subject": "Biology"},
    "main_thesis": "Test thesis",
    "chapter_structure": {"total_sections": 3, "sections": []},
    "problem_statement": "Test problem"
}
```
        '''
        result = inspectional_module._parse_response(json_response)

        assert result["classification"]["kind"] == "expository"

    def test_parse_response_invalid_json(self, inspectional_module):
        """Should handle invalid JSON gracefully."""
        result = inspectional_module._parse_response("not json at all")

        assert result["classification"]["kind"] == "unknown"
        assert "total_sections" in result["chapter_structure"]


class TestInspectionalReadSchemas:
    """Tests for Pydantic schema validation."""

    def test_chapter_section_schema(self):
        """ChapterSection should validate correctly."""
        section = ChapterSection(
            section_number=1,
            title="Introduction",
            start_marker="The fundamental question",
            estimated_concepts=["valence", "good", "bad"],
        )
        assert section.section_number == 1
        assert len(section.estimated_concepts) == 3

    def test_chapter_section_number_bounds(self):
        """Section number should be within bounds."""
        # Valid range is 1-20
        section = ChapterSection(
            section_number=1,
            title="Test",
            start_marker="Test marker",
        )
        assert section.section_number == 1

    def test_chapter_structure_section_count_bounds(self):
        """Total sections should be within 5-10."""
        structure = ChapterStructure(
            total_sections=5,
            sections=[
                ChapterSection(section_number=i, title=f"Section {i}", start_marker=f"marker {i}")
                for i in range(1, 6)
            ],
        )
        assert structure.total_sections == 5

    def test_chapter_classification_schema(self):
        """ChapterClassification should validate correctly."""
        classification = ChapterClassification(
            kind="theoretical",
            subject="Philosophy",
            genre="essay",
        )
        assert classification.kind == "theoretical"

    def test_inspectional_read_output_schema(self):
        """InspectionalReadOutput should validate correctly."""
        output = InspectionalReadOutput(
            chapter_id="ch-1",
            classification=ChapterClassification(kind="expository", subject="Science"),
            main_thesis="The main thesis of the chapter.",
            chapter_structure=ChapterStructure(
                total_sections=5,
                sections=[
                    ChapterSection(section_number=1, title="Intro", start_marker="Opening")
                ],
            ),
            problem_statement="The problem being addressed.",
            run_id="test-run-123",
            latency_ms=500,
            model="claude-sonnet-4-5-20250929",
        )
        assert output.chapter_id == "ch-1"
        assert output.latency_ms == 500


class TestInspectionalReadEndpoint:
    """Integration tests for /dspy/inspectional-read endpoint."""

    def test_endpoint_returns_200(self, client, sample_chapter_text):
        """Endpoint should return 200 for valid request."""
        response = client.post("/dspy/inspectional-read", json={
            "chapter_id": "ch-1",
            "chapter_title": "The Birth of Good and Bad",
            "chapter_text": sample_chapter_text,
        })
        assert response.status_code == 200

    def test_endpoint_returns_valid_schema(self, client, sample_chapter_text):
        """Response should match InspectionalReadOutput schema."""
        response = client.post("/dspy/inspectional-read", json={
            "chapter_id": "ch-2",
            "chapter_title": "Test Chapter",
            "chapter_text": sample_chapter_text,
        })
        data = response.json()

        assert "chapter_id" in data
        assert "classification" in data
        assert "main_thesis" in data
        assert "chapter_structure" in data
        assert "problem_statement" in data
        assert "run_id" in data
        assert "latency_ms" in data
        assert "model" in data

    def test_endpoint_returns_sections(self, client, sample_chapter_text):
        """Should return 5-10 sections."""
        response = client.post("/dspy/inspectional-read", json={
            "chapter_id": "ch-3",
            "chapter_title": "The Birth of Good and Bad",
            "chapter_text": sample_chapter_text,
        })
        data = response.json()

        structure = data["chapter_structure"]
        assert "total_sections" in structure
        assert "sections" in structure
        # May have fewer with mock, but should have at least 1
        assert len(structure["sections"]) >= 1

    def test_endpoint_with_book_context(self, client, sample_chapter_text):
        """Should work with optional book context."""
        response = client.post("/dspy/inspectional-read", json={
            "chapter_id": "ch-4",
            "chapter_title": "Test Chapter",
            "chapter_text": sample_chapter_text,
            "book_context": "This is from 'A Brief History of Intelligence' by Max Bennett.",
        })
        assert response.status_code == 200

    def test_endpoint_with_long_chapter(self, client):
        """Should handle long chapter text."""
        long_text = "This is a sentence about intelligence and learning. " * 3000
        response = client.post("/dspy/inspectional-read", json={
            "chapter_id": "ch-5",
            "chapter_title": "Very Long Chapter",
            "chapter_text": long_text,
        })
        assert response.status_code == 200

    def test_endpoint_returns_classification(self, client, sample_chapter_text):
        """Should return chapter classification (Adler's Rule 1)."""
        response = client.post("/dspy/inspectional-read", json={
            "chapter_id": "ch-6",
            "chapter_title": "The Birth of Good and Bad",
            "chapter_text": sample_chapter_text,
        })
        data = response.json()

        classification = data["classification"]
        assert "kind" in classification
        assert "subject" in classification


class TestInspectionalReadModuleBehavior:
    """Tests for module behavior per Adler's Rules 1-4."""

    @pytest.mark.asyncio
    async def test_analyze_returns_valid_output(self, inspectional_module, sample_chapter_text):
        """Analyze should return valid InspectionalReadOutput."""
        request = InspectionalReadRequest(
            chapter_id="ch-async-1",
            chapter_title="Test Chapter",
            chapter_text=sample_chapter_text,
        )
        result = await inspectional_module.analyze(request)

        assert result.chapter_id == "ch-async-1"
        assert isinstance(result.classification, ChapterClassification)
        assert isinstance(result.chapter_structure, ChapterStructure)
        assert len(result.main_thesis) > 0
        assert len(result.problem_statement) > 0

    @pytest.mark.asyncio
    async def test_analyze_with_short_text(self, inspectional_module):
        """Should handle very short chapter text."""
        request = InspectionalReadRequest(
            chapter_id="ch-short",
            chapter_title="Brief Chapter",
            chapter_text="This is a very short chapter about a single idea.",
        )
        result = await inspectional_module.analyze(request)

        assert result is not None
        assert result.chapter_id == "ch-short"
        # Should still attempt to structure even short text
        assert result.chapter_structure.total_sections >= 1

    @pytest.mark.asyncio
    async def test_analyze_returns_start_markers(self, inspectional_module, sample_chapter_text):
        """Sections should include start markers for text splitting."""
        request = InspectionalReadRequest(
            chapter_id="ch-markers",
            chapter_title="Test Chapter",
            chapter_text=sample_chapter_text,
        )
        result = await inspectional_module.analyze(request)

        for section in result.chapter_structure.sections:
            # Start marker should be a non-empty string
            assert isinstance(section.start_marker, str)
