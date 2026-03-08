"""
SummaryModule: DSPy Module for Session Summary Generation

Generates a four-section summary at the end of a reading session:
1. Mirror: What the user did
2. TargetDelta: Learning goals vs actuals
3. LatticeGrowth: Knowledge graph changes
4. SketchUpdates: Patterns and recommendations

@see PYR-22 SummaryModule
"""

import json
import time
import uuid
from typing import Optional, List, Dict, Any

from ..config import config
from ..schemas import (
    SummaryRequest,
    SummaryOutput,
    MirrorSection,
    TargetDeltaSection,
    LatticeGrowthSection,
    SketchUpdateSection,
)
from ..logging_middleware import mlflow_logger
from ..llm_client import get_llm_client, LLMResponse


# =============================================================================
# SUMMARY PROMPT
# =============================================================================

SYSTEM_PROMPT = """You are a reading session analyst generating comprehensive summaries.

## Your Task
Analyze a completed reading session and generate a four-section summary:

### 1. Mirror Section
Reflect what the user actually did during the session:
- Count of highlights, questions, and comments
- Total engagement time
- Key moments (most significant interactions)

### 2. Target Delta Section
Compare learning goals to actual engagement:
- How many targeted concepts did the user engage with?
- Which concepts were missed?
- Overall engagement rate

### 3. Lattice Growth Section
Summarize changes to the user's knowledge graph:
- New nodes created
- Existing nodes updated
- New connections formed
- Notable updates (most significant changes)

### 4. Sketch Updates Section
Identify patterns and provide recommendations:
- Reading patterns observed
- Progress toward objectives
- Recommendations for future sessions

## Output Format
{
  "mirror": {
    "highlights_count": 5,
    "questions_count": 2,
    "comments_count": 1,
    "total_engagement_time_minutes": 25,
    "key_moments": ["Highlighted the definition of valence", "Asked about approach/avoid"]
  },
  "target_delta": {
    "concepts_targeted": 3,
    "concepts_engaged": 2,
    "concepts_missed": ["Navigation of Life"],
    "engagement_rate": 0.67
  },
  "lattice_growth": {
    "nodes_created": 2,
    "nodes_updated": 1,
    "connections_formed": 3,
    "notable_updates": ["Created node for Valence with high confidence"]
  },
  "sketch_updates": {
    "patterns_identified": ["User prefers highlighting over commenting"],
    "objective_progress": "Making good progress on understanding intelligence evolution",
    "recommendations": ["Consider asking more questions to deepen understanding"]
  },
  "overall_assessment": "Productive session with strong engagement on core concepts."
}"""


USER_PROMPT_TEMPLATE = """## Session Information
Session ID: {session_id}
Duration: {duration_minutes} minutes

## Conversation Transcript
{transcript_summary}

## Learning Targets (from session start)
{targets_summary}

## Lattice Changes
### Before Session
{lattice_before_summary}

### After Session
{lattice_after_summary}

---

Generate a comprehensive four-section summary of this reading session."""


# =============================================================================
# SUMMARY MODULE
# =============================================================================

class SummaryModule:
    """
    DSPy Module for generating session summaries.

    Analyzes the complete session transcript, target delta, and Lattice changes
    to produce a comprehensive four-section summary.
    """

    def __init__(self):
        """Initialize the SummaryModule."""
        self.model_config = config.summary_generation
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

    def _format_transcript(self, transcript: list) -> str:
        """Format conversation transcript for prompt."""
        if not transcript:
            return "No conversation in this session."

        lines = []
        for turn in transcript[-20:]:  # Last 20 turns
            role = turn.role if hasattr(turn, 'role') else turn.get('role', 'unknown')
            content = turn.content if hasattr(turn, 'content') else turn.get('content', '')
            trigger = turn.trigger_type if hasattr(turn, 'trigger_type') else turn.get('trigger_type')

            content_preview = content[:150] + "..." if len(content) > 150 else content
            trigger_str = f" [{trigger}]" if trigger else ""
            lines.append(f"{role.upper()}{trigger_str}: {content_preview}")

        return "\n".join(lines)

    def _format_targets(self, target_delta) -> str:
        """Format target delta for prompt."""
        if not target_delta:
            return "No learning targets set."

        # Handle both dict and Pydantic model
        if hasattr(target_delta, 'target_concepts'):
            concepts = target_delta.target_concepts
        elif isinstance(target_delta, dict):
            concepts = target_delta.get('target_concepts', [])
        else:
            return "No learning targets set."

        if not concepts:
            return "No specific concepts targeted."

        lines = []
        for c in concepts[:10]:
            name = c.name if hasattr(c, 'name') else c.get('name', 'Unknown')
            importance = c.importance if hasattr(c, 'importance') else c.get('importance', 'unknown')
            lines.append(f"- {name} ({importance})")

        return "\n".join(lines)

    def _format_lattice(self, lattice: list) -> str:
        """Format Lattice for prompt."""
        if not lattice:
            return "Empty Lattice"

        lines = []
        for node in lattice[:10]:
            name = node.name if hasattr(node, 'name') else node.get('name', 'Unknown')
            alpha = node.confidence_alpha if hasattr(node, 'confidence_alpha') else node.get('confidence_alpha', 1)
            beta = node.confidence_beta if hasattr(node, 'confidence_beta') else node.get('confidence_beta', 1)
            confidence = alpha / (alpha + beta) if (alpha + beta) > 0 else 0.5
            lines.append(f"- {name} (confidence: {confidence:.2f})")

        return "\n".join(lines)

    def _build_user_prompt(self, request: SummaryRequest) -> str:
        """Build the user prompt from request."""
        return USER_PROMPT_TEMPLATE.format(
            session_id=request.session_id,
            duration_minutes=request.session_duration_minutes,
            transcript_summary=self._format_transcript(request.transcript),
            targets_summary=self._format_targets(request.target_delta),
            lattice_before_summary=self._format_lattice(request.lattice_before),
            lattice_after_summary=self._format_lattice(request.lattice_after),
        )

    def _parse_response(self, llm_response: str) -> Dict[str, Any]:
        """Parse LLM response JSON."""
        try:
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
            return {
                "mirror": {
                    "highlights_count": 0,
                    "questions_count": 0,
                    "comments_count": 0,
                    "total_engagement_time_minutes": 0,
                    "key_moments": []
                },
                "target_delta": {
                    "concepts_targeted": 0,
                    "concepts_engaged": 0,
                    "concepts_missed": [],
                    "engagement_rate": 0.0
                },
                "lattice_growth": {
                    "nodes_created": 0,
                    "nodes_updated": 0,
                    "connections_formed": 0,
                    "notable_updates": []
                },
                "sketch_updates": {
                    "patterns_identified": [],
                    "objective_progress": None,
                    "recommendations": []
                },
                "overall_assessment": "Unable to generate summary."
            }

    async def _call_llm(self, system_prompt: str, user_prompt: str) -> tuple[str, int, int]:
        """
        Call the LLM and return (response, input_tokens, output_tokens).

        Uses Gemini 2.5 Pro for long context synthesis - needs to process entire transcript.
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

    async def generate(self, request: SummaryRequest) -> SummaryOutput:
        """
        Generate session summary.

        Args:
            request: The summary request with transcript and Lattice data

        Returns:
            SummaryOutput with four-section summary
        """
        start_time = time.time()
        run_id = f"summary-{uuid.uuid4().hex[:12]}"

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
            task_name="summaryGeneration",
            provider=self.provider,
            model=self.model_config.model,
            temperature=self.model_config.temperature,
            max_output_tokens=self.model_config.max_tokens,
            system_prompt=system_prompt,
            user_prompt=user_prompt[:3000],
            response=llm_response,
            input_tokens=input_tokens,
            output_tokens=output_tokens,
            latency_ms=latency_ms,
            session_id=request.session_id,
            success=success,
            error_message=error_message,
        )

        if not success:
            return SummaryOutput(
                session_id=request.session_id,
                mirror=MirrorSection(
                    highlights_count=0,
                    questions_count=0,
                    comments_count=0,
                    total_engagement_time_minutes=0,
                    key_moments=[],
                ),
                target_delta=TargetDeltaSection(
                    concepts_targeted=0,
                    concepts_engaged=0,
                    concepts_missed=[],
                    engagement_rate=0.0,
                ),
                lattice_growth=LatticeGrowthSection(
                    nodes_created=0,
                    nodes_updated=0,
                    connections_formed=0,
                    notable_updates=[],
                ),
                sketch_updates=SketchUpdateSection(
                    patterns_identified=[],
                    objective_progress=None,
                    recommendations=[],
                ),
                overall_assessment="Unable to generate summary due to error.",
                run_id=run_id,
                latency_ms=latency_ms,
                model=self.model_config.model,
            )

        # Parse response
        parsed = self._parse_response(llm_response)

        mirror_data = parsed.get("mirror", {})
        target_data = parsed.get("target_delta", {})
        lattice_data = parsed.get("lattice_growth", {})
        sketch_data = parsed.get("sketch_updates", {})

        return SummaryOutput(
            session_id=request.session_id,
            mirror=MirrorSection(
                highlights_count=mirror_data.get("highlights_count", 0),
                questions_count=mirror_data.get("questions_count", 0),
                comments_count=mirror_data.get("comments_count", 0),
                total_engagement_time_minutes=mirror_data.get("total_engagement_time_minutes", 0),
                key_moments=mirror_data.get("key_moments", []),
            ),
            target_delta=TargetDeltaSection(
                concepts_targeted=target_data.get("concepts_targeted", 0),
                concepts_engaged=target_data.get("concepts_engaged", 0),
                concepts_missed=target_data.get("concepts_missed", []),
                engagement_rate=target_data.get("engagement_rate", 0.0),
            ),
            lattice_growth=LatticeGrowthSection(
                nodes_created=lattice_data.get("nodes_created", 0),
                nodes_updated=lattice_data.get("nodes_updated", 0),
                connections_formed=lattice_data.get("connections_formed", 0),
                notable_updates=lattice_data.get("notable_updates", []),
            ),
            sketch_updates=SketchUpdateSection(
                patterns_identified=sketch_data.get("patterns_identified", []),
                objective_progress=sketch_data.get("objective_progress"),
                recommendations=sketch_data.get("recommendations", []),
            ),
            overall_assessment=parsed.get("overall_assessment", ""),
            run_id=run_id,
            latency_ms=latency_ms,
            model=self.model_config.model,
        )


# =============================================================================
# SINGLETON INSTANCE
# =============================================================================

_summary_module: Optional[SummaryModule] = None


def get_summary_module() -> SummaryModule:
    """Get the SummaryModule singleton."""
    global _summary_module
    if _summary_module is None:
        _summary_module = SummaryModule()
    return _summary_module
