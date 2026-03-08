"""
InspectionalReadModule: DSPy Module for Adlerian Phase 1 - Structural Analysis

Implements Mortimer Adler's "How to Read a Book" Rules 1-4 (Inspectional Reading):
- Rule 1: Classify the book/chapter according to kind and subject matter
- Rule 2: State what the whole is about with the utmost brevity
- Rule 3: Enumerate the major parts and their order/relation
- Rule 4: Define the problem(s) the author is trying to solve

This is Phase 1 of the two-phase Adlerian pre-read system.
Uses Claude Sonnet 4.5 for fast structural analysis.

@see User conversation: "I still prefer approach 2" for Lattice-first sequential processing
@see Adler's "How to Read a Book" Chapter 7: X-raying a Book
"""

import json
import time
import uuid
from typing import Optional, Dict, Any

from ..config import config
from ..schemas import (
    InspectionalReadRequest,
    InspectionalReadOutput,
    ChapterClassification,
    ChapterStructure,
    ChapterSection,
)
from ..logging_middleware import mlflow_logger
from ..llm_client import get_llm_client, LLMResponse


# =============================================================================
# INSPECTIONAL READ PROMPT (Adler's Rules 1-4)
# =============================================================================

SYSTEM_PROMPT = """You are a master reader implementing Mortimer Adler's Inspectional Reading method.

## Your Task: Structural Analysis (Adler's Rules 1-4)

You must perform a rapid but thorough structural analysis of this chapter, following the four rules of inspectional reading:

### Rule 1: CLASSIFY the text
Determine:
- What KIND of text is this? (theoretical, practical, narrative, expository, argumentative, etc.)
- What is the SUBJECT matter? (the domain or field this addresses)
- What GENRE does it fit? (if applicable - essay, textbook chapter, philosophical treatise, etc.)

### Rule 2: STATE the UNITY
Express in ONE or TWO sentences what the whole chapter is about.
- What is the MAIN THESIS or central argument?
- This should be the briefest possible summary that captures the essence.

### Rule 3: ENUMERATE the MAJOR PARTS
Divide the chapter into 5-10 logical SECTIONS:
- Identify natural divisions in the author's argument or exposition
- Give each section a descriptive title
- Provide a "start_marker" - a distinctive phrase (10-30 words) that marks where this section begins
- List the key concepts you expect to find in each section

This division should reflect the author's own structure, not arbitrary breaks.
The goal is 5-10 sections that a reader can process sequentially.

### Rule 4: DEFINE the PROBLEM(S)
What problem or question is the author trying to solve?
- What led the author to write this?
- What question does the author pose (explicitly or implicitly)?
- What difficulty or puzzle is being addressed?

## Output Format
Respond with JSON:
{
  "classification": {
    "kind": "theoretical|practical|narrative|expository|argumentative|mixed",
    "subject": "Brief description of subject matter",
    "genre": "Optional: essay, textbook chapter, etc."
  },
  "main_thesis": "One to two sentences capturing the essential argument or point",
  "chapter_structure": {
    "total_sections": 5,
    "sections": [
      {
        "section_number": 1,
        "title": "Descriptive title for this section",
        "start_marker": "The distinctive phrase (10-30 words) that begins this section",
        "estimated_concepts": ["Concept A", "Concept B"]
      }
    ]
  },
  "problem_statement": "The problem or question the author addresses"
}

## Important Guidelines
- The section divisions MUST enable sequential, independent processing
- Start markers must be EXACT quotes from the text (we use them to split the chapter)
- Aim for 5-10 sections - more for longer/complex chapters, fewer for shorter ones
- Each section should be substantive enough to warrant deep analysis"""


USER_PROMPT_TEMPLATE = """## Chapter Information
Title: {chapter_title}
Chapter ID: {chapter_id}

## Book Context
{book_context}

## Chapter Text
{chapter_text}

---

Perform Adlerian inspectional reading (Rules 1-4) on this chapter.
Focus on creating a clear structural map with 5-10 sections that can be analyzed sequentially."""


# =============================================================================
# INSPECTIONAL READ MODULE
# =============================================================================

class InspectionalReadModule:
    """
    DSPy Module for Phase 1: Inspectional Reading (Adler's Rules 1-4).

    Performs rapid structural analysis to:
    1. Classify the chapter type and subject
    2. Identify the main thesis
    3. Divide into 5-10 sections for sequential analysis
    4. Define the problem being addressed

    The section divisions enable Phase 2 (Analytical Read) to process
    sequentially with evolving Lattice state.
    """

    def __init__(self):
        """Initialize the InspectionalReadModule."""
        self.model_config = config.inspectional_read
        self.provider = self._get_provider()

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

    def _build_user_prompt(self, request: InspectionalReadRequest) -> str:
        """Build the user prompt from request."""
        # Truncate chapter text if needed (Sonnet has 200K context)
        max_chars = 150000  # ~37.5k tokens
        chapter_text = request.chapter_text
        if len(chapter_text) > max_chars:
            chapter_text = chapter_text[:max_chars] + "\n\n[Text truncated for processing...]"

        return USER_PROMPT_TEMPLATE.format(
            chapter_title=request.chapter_title,
            chapter_id=request.chapter_id,
            book_context=request.book_context or "No additional book context provided.",
            chapter_text=chapter_text,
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
                "classification": {
                    "kind": "unknown",
                    "subject": "Unable to classify",
                    "genre": None
                },
                "main_thesis": "Unable to determine main thesis.",
                "chapter_structure": {
                    "total_sections": 1,
                    "sections": [{
                        "section_number": 1,
                        "title": "Full Chapter",
                        "start_marker": "",
                        "estimated_concepts": []
                    }]
                },
                "problem_statement": "Unable to determine problem statement."
            }

    async def _call_llm(self, system_prompt: str, user_prompt: str) -> tuple[str, int, int]:
        """
        Call the LLM and return (response, input_tokens, output_tokens).

        Uses Claude Sonnet 4.5 for fast structural analysis.
        Per user request: "Opus for phase 2 only" - so Sonnet for phase 1.
        """
        client = get_llm_client(self.provider, use_mock=False)

        response: LLMResponse = await client.complete(
            system_prompt=system_prompt,
            user_prompt=user_prompt,
            config=self.model_config,
        )

        return response.content, response.input_tokens, response.output_tokens

    async def analyze(self, request: InspectionalReadRequest) -> InspectionalReadOutput:
        """
        Perform inspectional reading analysis on a chapter.

        Args:
            request: The inspectional read request with chapter text

        Returns:
            InspectionalReadOutput with structural analysis
        """
        start_time = time.time()
        run_id = f"inspectional-{uuid.uuid4().hex[:12]}"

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
            task_name="inspectionalRead",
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
            # Return minimal fallback response on error
            return InspectionalReadOutput(
                chapter_id=request.chapter_id,
                classification=ChapterClassification(
                    kind="unknown",
                    subject="Analysis failed",
                    genre=None
                ),
                main_thesis="Unable to analyze chapter due to error.",
                chapter_structure=ChapterStructure(
                    total_sections=1,
                    sections=[ChapterSection(
                        section_number=1,
                        title="Full Chapter (fallback)",
                        start_marker="",
                        estimated_concepts=[]
                    )]
                ),
                problem_statement="Unable to determine.",
                run_id=run_id,
                latency_ms=latency_ms,
                model=self.model_config.model,
            )

        # Parse response
        parsed = self._parse_response(llm_response)

        # Build classification
        classification_data = parsed.get("classification", {})
        classification = ChapterClassification(
            kind=classification_data.get("kind", "unknown"),
            subject=classification_data.get("subject", "Unknown"),
            genre=classification_data.get("genre"),
        )

        # Build chapter structure
        structure_data = parsed.get("chapter_structure", {})
        sections = []
        for s in structure_data.get("sections", []):
            sections.append(ChapterSection(
                section_number=s.get("section_number", len(sections) + 1),
                title=s.get("title", f"Section {len(sections) + 1}"),
                start_marker=s.get("start_marker", ""),
                estimated_concepts=s.get("estimated_concepts", []),
            ))

        # Ensure at least one section
        if not sections:
            sections = [ChapterSection(
                section_number=1,
                title="Full Chapter",
                start_marker="",
                estimated_concepts=[]
            )]

        chapter_structure = ChapterStructure(
            total_sections=len(sections),
            sections=sections,
        )

        return InspectionalReadOutput(
            chapter_id=request.chapter_id,
            classification=classification,
            main_thesis=parsed.get("main_thesis", ""),
            chapter_structure=chapter_structure,
            problem_statement=parsed.get("problem_statement", ""),
            run_id=run_id,
            latency_ms=latency_ms,
            model=self.model_config.model,
        )


# =============================================================================
# SINGLETON INSTANCE
# =============================================================================

_inspectional_module: Optional[InspectionalReadModule] = None


def get_inspectional_read_module() -> InspectionalReadModule:
    """Get the InspectionalReadModule singleton."""
    global _inspectional_module
    if _inspectional_module is None:
        _inspectional_module = InspectionalReadModule()
    return _inspectional_module
