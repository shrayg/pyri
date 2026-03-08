"""
ChapterPreReadModule: DSPy Module for Chapter Concept Extraction

Extracts key concepts, arguments, and examples from chapter text.
Used in the BEFORE phase to prepare learning targets.

@see PYR-20 ChapterPreReadModule
"""

import hashlib
import json
import time
import uuid
from typing import Optional, List, Dict, Any

from ..config import config
from ..schemas import (
    ChapterPreReadRequest,
    ChapterPreReadOutput,
    KeyConcept,
    ChapterArgument,
    ReadingExample,
)
from ..logging_middleware import mlflow_logger
from ..llm_client import get_llm_client, LLMResponse


# =============================================================================
# CHAPTER PRE-READ PROMPT
# =============================================================================

SYSTEM_PROMPT = """You are an expert reading analyst helping extract key learning content from book chapters.

## Your Task
Analyze the chapter text and extract:
1. KEY CONCEPTS: The main ideas, terms, and mental models in this chapter
2. MAIN ARGUMENTS: The claims the author makes and their supporting evidence
3. EXAMPLES: Concrete illustrations or case studies the author uses

## CRITICAL: Personalization
If user context is provided (their interests, objectives, or existing knowledge), you MUST:
- Weight concept importance based on relevance to the user's stated interests and objectives
- Prioritize concepts that connect to what the user already knows (their Lattice)
- Mark concepts that fill gaps in the user's existing knowledge as "critical"
- Consider how the user prefers to learn when describing concepts

This is NOT generic extraction - it's extraction THROUGH THE LENS of this specific user.

## Extraction Guidelines

### For Key Concepts:
- Focus on ideas that are new or central to the chapter's argument
- Assign importance: "critical" (must understand), "important" (should understand), "supplementary" (nice to know)
- **If user context provided**: Weight importance by relevance to user's interests/objectives
- Provide a clear, concise description (1-2 sentences)
- Note page references where possible

### For Main Arguments:
- Identify claims the author is making (not just facts)
- Include the evidence or reasoning the author provides
- Focus on arguments that drive the chapter forward
- **If user context provided**: Highlight arguments most relevant to user's objectives

### For Examples:
- Look for case studies, illustrations, thought experiments
- Note what concept each example is meant to illuminate
- Include page references
- **If user context provided**: Prioritize examples that connect to user's areas of interest

## Output Format
Respond with JSON:
{
  "key_concepts": [
    {"name": "Concept Name", "description": "Brief description", "importance": "critical|important|supplementary", "page_references": [1, 5, 12]}
  ],
  "main_arguments": [
    {"claim": "The author's claim", "supporting_evidence": ["Evidence 1", "Evidence 2"], "page_reference": 5}
  ],
  "examples": [
    {"description": "Example description", "illustrates_concept": "Concept Name", "page_reference": 8}
  ],
  "estimated_read_time_minutes": 15,
  "difficulty_level": "beginner|intermediate|advanced",
  "prerequisite_concepts": ["Concept A", "Concept B"]
}"""


USER_PROMPT_TEMPLATE = """## Chapter Information
Title: {chapter_title}
Chapter ID: {chapter_id}

## Book Context
{book_context}

{personalization_section}

## Chapter Text
{chapter_text}

---

Please analyze this chapter and extract the key concepts, main arguments, and examples.
{personalization_instruction}"""


# Template for personalization section when user context is provided
PERSONALIZATION_SECTION_TEMPLATE = """## Reader Context (IMPORTANT - personalize extraction to this user)

### User's Areas of Interest
{user_areas}

### User's Learning Patterns
{user_patterns}

### Current Session Objective
{user_objective}

### User's Existing Knowledge (Lattice)
{user_lattice}
"""


# =============================================================================
# CACHING
# =============================================================================

class ChapterPreReadCache:
    """
    Simple in-memory cache for chapter pre-read results.

    Uses content hash as key, so if chapter text changes, cache is invalidated.
    """

    def __init__(self):
        self._cache: Dict[str, tuple[ChapterPreReadOutput, float]] = {}
        self._ttl_seconds = 3600  # 1 hour

    def _hash_content(self, chapter_text: str) -> str:
        """Generate hash key from chapter content."""
        return hashlib.sha256(chapter_text.encode()).hexdigest()[:16]

    def get(self, chapter_text: str) -> Optional[ChapterPreReadOutput]:
        """Get cached result if exists and not expired."""
        key = self._hash_content(chapter_text)
        if key in self._cache:
            result, cached_at = self._cache[key]
            if time.time() - cached_at < self._ttl_seconds:
                return result
            else:
                del self._cache[key]
        return None

    def set(self, chapter_text: str, result: ChapterPreReadOutput) -> None:
        """Cache a result."""
        key = self._hash_content(chapter_text)
        self._cache[key] = (result, time.time())

    def clear(self) -> None:
        """Clear all cached results."""
        self._cache.clear()


# Global cache instance
_preread_cache = ChapterPreReadCache()


# =============================================================================
# CHAPTER PRE-READ MODULE
# =============================================================================

class ChapterPreReadModule:
    """
    DSPy Module for extracting concepts from chapters.

    Analyzes chapter text and returns structured extraction of:
    - Key concepts with importance ratings
    - Main arguments with supporting evidence
    - Examples and illustrations
    - Difficulty assessment and prerequisites
    """

    def __init__(self):
        """Initialize the ChapterPreReadModule."""
        self.model_config = config.chapter_preread
        self.provider = self._get_provider()
        self.cache = _preread_cache

    def _get_provider(self) -> str:
        """Determine provider from model name."""
        model = self.model_config.model
        if "claude" in model:
            return "anthropic"
        elif "gpt" in model:
            return "openai"
        elif "gemini" in model:
            return "google"
        return "openrouter"

    def _build_user_prompt(self, request: ChapterPreReadRequest) -> str:
        """Build the user prompt from request."""
        # Truncate chapter text if needed (most models have context limits)
        max_chars = 100000  # ~25k tokens for Gemini
        chapter_text = request.chapter_text
        if len(chapter_text) > max_chars:
            chapter_text = chapter_text[:max_chars] + "\n\n[Text truncated for processing...]"

        # Build personalization section if user context is provided
        personalization_section = ""
        personalization_instruction = "Focus on what a reader needs to understand to grasp the author's main points."

        has_personalization = (
            request.user_sketch is not None or
            request.user_objective is not None or
            request.user_lattice is not None
        )

        if has_personalization:
            # Format user areas
            user_areas = "Not provided"
            if request.user_sketch and request.user_sketch.areas:
                user_areas = "\n".join(f"- {area}" for area in request.user_sketch.areas)

            # Format user patterns
            user_patterns = "Not provided"
            if request.user_sketch and request.user_sketch.patterns:
                patterns = request.user_sketch.patterns
                pattern_lines = []
                if patterns.get("respondsWellTo"):
                    pattern_lines.append(f"Responds well to: {', '.join(patterns['respondsWellTo'])}")
                if patterns.get("strugglesWith"):
                    pattern_lines.append(f"Struggles with: {', '.join(patterns['strugglesWith'])}")
                if patterns.get("readingPace"):
                    pattern_lines.append(f"Reading pace: {patterns['readingPace']}")
                if patterns.get("engagementStyle"):
                    pattern_lines.append(f"Engagement style: {patterns['engagementStyle']}")
                if pattern_lines:
                    user_patterns = "\n".join(pattern_lines)

            # Format user objective
            user_objective = request.user_objective or "No specific objective set"

            # Format user lattice (existing knowledge)
            user_lattice = "No existing knowledge recorded (cold start)"
            if request.user_lattice and len(request.user_lattice) > 0:
                lattice_lines = []
                for node in request.user_lattice[:15]:  # Limit to top 15 nodes
                    alpha = getattr(node, 'confidence_alpha', 1.0)
                    beta = getattr(node, 'confidence_beta', 1.0)
                    confidence = alpha / (alpha + beta) if (alpha + beta) > 0 else 0.5
                    evidence_weight = getattr(node, 'evidence_weight', 0.0)
                    lattice_lines.append(
                        f"- {node.name} (confidence: {confidence:.2f}, evidence_weight: {evidence_weight:.2f})"
                    )
                user_lattice = "\n".join(lattice_lines)

            personalization_section = PERSONALIZATION_SECTION_TEMPLATE.format(
                user_areas=user_areas,
                user_patterns=user_patterns,
                user_objective=user_objective,
                user_lattice=user_lattice,
            )

            personalization_instruction = (
                "Focus on concepts most relevant to THIS USER based on their interests, objective, and existing knowledge. "
                "Weight importance by how much value this concept provides to this specific reader."
            )

        return USER_PROMPT_TEMPLATE.format(
            chapter_title=request.chapter_title,
            chapter_id=request.chapter_id,
            book_context=request.book_context or "No additional book context provided.",
            personalization_section=personalization_section,
            chapter_text=chapter_text,
            personalization_instruction=personalization_instruction,
        )

    def _parse_response(self, llm_response: str) -> Dict[str, Any]:
        """Parse LLM response JSON."""
        try:
            # Handle markdown code blocks
            if "```json" in llm_response:
                start = llm_response.find("```json") + 7
                end = llm_response.find("```", start)
                llm_response = llm_response[start:end].strip()
            elif "```" in llm_response:
                start = llm_response.find("```") + 3
                end = llm_response.find("```", start)
                llm_response = llm_response[start:end].strip()

            return json.loads(llm_response)
        except json.JSONDecodeError:
            # Fallback: return minimal valid response
            return {
                "key_concepts": [],
                "main_arguments": [],
                "examples": [],
                "estimated_read_time_minutes": 10,
                "difficulty_level": "intermediate",
                "prerequisite_concepts": [],
            }

    async def _call_llm(self, system_prompt: str, user_prompt: str) -> tuple[str, int, int]:
        """
        Call the LLM and return (response, input_tokens, output_tokens).

        Uses Gemini 2.5 Pro for its 1M context window - ideal for full chapter analysis.
        Model selection per MODEL-LOOKUP-TABLE.md: gemini-2.5-pro (context 1M, comprehension 88)
        """
        # Get the appropriate LLM client based on provider
        # use_mock=False for real API calls
        client = get_llm_client(self.provider, use_mock=False)

        # Call the LLM
        response: LLMResponse = await client.complete(
            system_prompt=system_prompt,
            user_prompt=user_prompt,
            config=self.model_config,
        )

        return response.content, response.input_tokens, response.output_tokens

    async def extract(self, request: ChapterPreReadRequest) -> ChapterPreReadOutput:
        """
        Extract concepts from chapter.

        Args:
            request: The chapter pre-read request

        Returns:
            ChapterPreReadOutput with extracted concepts
        """
        start_time = time.time()
        run_id = f"preread-{uuid.uuid4().hex[:12]}"

        # Check cache first
        cached_result = self.cache.get(request.chapter_text)
        if cached_result:
            # Update run_id and latency for cached response
            return ChapterPreReadOutput(
                chapter_id=request.chapter_id,
                key_concepts=cached_result.key_concepts,
                main_arguments=cached_result.main_arguments,
                examples=cached_result.examples,
                estimated_read_time_minutes=cached_result.estimated_read_time_minutes,
                difficulty_level=cached_result.difficulty_level,
                prerequisite_concepts=cached_result.prerequisite_concepts,
                run_id=f"{run_id}-cached",
                latency_ms=int((time.time() - start_time) * 1000),
                model=self.model_config.model,
            )

        # Build prompts
        system_prompt = SYSTEM_PROMPT
        user_prompt = self._build_user_prompt(request)

        # Call LLM
        try:
            llm_response, input_tokens, output_tokens = await self._call_llm(
                system_prompt, user_prompt
            )
            success = True
            error_message = None
        except Exception as e:
            llm_response = ""
            input_tokens = 0
            output_tokens = 0
            success = False
            error_message = str(e)

        latency_ms = int((time.time() - start_time) * 1000)

        # Log to MLflow
        await mlflow_logger.log_llm_call(
            task_name="chapterPreRead",
            provider=self.provider,
            model=self.model_config.model,
            temperature=self.model_config.temperature,
            max_output_tokens=self.model_config.max_tokens,
            system_prompt=system_prompt,
            user_prompt=user_prompt[:5000],  # Truncate for logging
            response=llm_response,
            input_tokens=input_tokens,
            output_tokens=output_tokens,
            latency_ms=latency_ms,
            chapter_id=request.chapter_id,
            success=success,
            error_message=error_message,
        )

        if not success:
            # Return minimal response on error
            return ChapterPreReadOutput(
                chapter_id=request.chapter_id,
                key_concepts=[],
                main_arguments=[],
                examples=[],
                estimated_read_time_minutes=10,
                difficulty_level="intermediate",
                prerequisite_concepts=[],
                run_id=run_id,
                latency_ms=latency_ms,
                model=self.model_config.model,
            )

        # Parse response
        parsed = self._parse_response(llm_response)

        # Convert to schema types
        key_concepts = [
            KeyConcept(
                name=c.get("name", "Unknown"),
                description=c.get("description", ""),
                importance=c.get("importance", "supplementary"),
                page_references=c.get("page_references", []),
            )
            for c in parsed.get("key_concepts", [])
        ]

        main_arguments = [
            ChapterArgument(
                claim=a.get("claim", ""),
                supporting_evidence=a.get("supporting_evidence", []),
                page_reference=a.get("page_reference", 0),
            )
            for a in parsed.get("main_arguments", [])
        ]

        examples = [
            ReadingExample(
                description=e.get("description", ""),
                illustrates_concept=e.get("illustrates_concept", ""),
                page_reference=e.get("page_reference", 0),
            )
            for e in parsed.get("examples", [])
        ]

        # Validate difficulty level
        difficulty = parsed.get("difficulty_level", "intermediate")
        if difficulty not in ["beginner", "intermediate", "advanced"]:
            difficulty = "intermediate"

        result = ChapterPreReadOutput(
            chapter_id=request.chapter_id,
            key_concepts=key_concepts,
            main_arguments=main_arguments,
            examples=examples,
            estimated_read_time_minutes=parsed.get("estimated_read_time_minutes", 10),
            difficulty_level=difficulty,
            prerequisite_concepts=parsed.get("prerequisite_concepts", []),
            run_id=run_id,
            latency_ms=latency_ms,
            model=self.model_config.model,
        )

        # Cache the result
        self.cache.set(request.chapter_text, result)

        return result


# =============================================================================
# SINGLETON INSTANCE
# =============================================================================

_preread_module: Optional[ChapterPreReadModule] = None


def get_chapter_preread_module() -> ChapterPreReadModule:
    """Get the ChapterPreReadModule singleton."""
    global _preread_module
    if _preread_module is None:
        _preread_module = ChapterPreReadModule()
    return _preread_module
