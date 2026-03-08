"""
TargetDeltaModule: DSPy Module for Personalized Learning Target Construction

Combines chapter pre-read with user's existing knowledge (Lattice) to generate
personalized learning targets for a reading session.

@see PYR-21 TargetDeltaModule
"""

import json
import time
import uuid
from typing import Optional, List, Dict, Any

from ..config import config
from ..schemas import (
    TargetDeltaRequest,
    TargetDeltaOutput,
    TargetConcept,
    TargetConnection,
    EngagementSignal,
    TriggerType,
)
from ..logging_middleware import mlflow_logger
from ..llm_client import get_llm_client, LLMResponse


# =============================================================================
# TARGET DELTA PROMPT
# =============================================================================

SYSTEM_PROMPT = """You are a learning optimization expert helping personalize reading sessions.

## Your Task
Given a chapter's content and a user's existing knowledge (their Lattice), construct personalized learning targets that:
1. Identify which concepts the user should focus on
2. Predict how their understanding should grow
3. Define what engagement signals to expect

## Input You'll Receive
- Chapter Pre-Read: Key concepts, arguments, and examples extracted from the chapter
- User Lattice: The user's existing knowledge nodes with confidence levels
- User Objective: What the user is trying to learn (if specified)
- Reading History: Previous chapters the user has read (if available)

## What to Generate

### Target Concepts
For each important chapter concept, determine:
- Whether it's NEW (not in user's Lattice) or EXISTING (deepen understanding)
- Importance: "critical" (must understand), "important" (should understand), "supplementary" (nice to know)
- Expected property deltas: How much should confidence_alpha/confidence_beta/prior_strength/evidence_weight/generativity change?
- Reason: Why this concept matters for this user

### Target Connections
Identify connections the user should form between concepts:
- builds_on: New concept relies on understanding another
- contrasts_with: Concepts that differ in important ways
- example_of: One concept illustrates another
- applies_to: One concept is applied in another context

### Engagement Signals
Define what engagement we expect from the user:
- Which concepts should trigger highlights or questions?
- How severe is it if the user misses engaging with a concept?

## Output Format
{
  "target_concepts": [
    {
      "name": "Concept Name",
      "importance": "critical|important|supplementary",
      "current_lattice_node_id": "node-id or null if new",
      "expected_property_deltas": {"confidence_alpha": 1.0, "confidence_beta": 0.0, "prior_strength": 0.05, "evidence_weight": 0.1, "generativity": 0.05},
      "reason": "Why this matters for this user"
    }
  ],
  "target_connections": [
    {
      "from_concept": "Concept A",
      "to_concept": "Concept B",
      "connection_type": "builds_on|contrasts_with|example_of|applies_to",
      "importance": "must_grasp|should_grasp|nice_to_have"
    }
  ],
  "engagement_signals": [
    {
      "concept": "Concept Name",
      "expected_signals": ["highlight", "question"],
      "severity_if_missed": "critical|notable|minor"
    }
  ],
  "intervention_priority": ["Concept A", "Concept B", "Concept C"]
}"""


USER_PROMPT_TEMPLATE = """## Chapter Pre-Read Analysis
Chapter ID: {chapter_id}

### Key Concepts
{concepts_list}

### Main Arguments
{arguments_list}

## User's Current Knowledge (Lattice)
{lattice_summary}

## User's Reading Objective
{user_objective}

## Reading History
{reading_history}

---

Based on this analysis, generate personalized learning targets for this user's reading session.
Focus on:
1. Which concepts are most important for THIS user (based on their Lattice)
2. What connections they should form
3. What engagement we should expect"""


# =============================================================================
# TARGET DELTA MODULE
# =============================================================================

class TargetDeltaModule:
    """
    DSPy Module for constructing personalized learning targets.

    Combines chapter pre-read analysis with user's existing knowledge to generate
    targets specific to each user's learning journey.
    """

    def __init__(self):
        """Initialize the TargetDeltaModule."""
        self.model_config = config.target_delta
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

    def _format_concepts(self, preread: Dict[str, Any]) -> str:
        """Format key concepts from pre-read."""
        concepts = preread.get("key_concepts", [])
        if not concepts:
            return "No key concepts extracted."

        lines = []
        for c in concepts:
            name = c.get("name", "Unknown") if isinstance(c, dict) else c.name
            desc = c.get("description", "") if isinstance(c, dict) else c.description
            importance = c.get("importance", "supplementary") if isinstance(c, dict) else c.importance
            lines.append(f"- **{name}** ({importance}): {desc}")
        return "\n".join(lines)

    def _format_arguments(self, preread: Dict[str, Any]) -> str:
        """Format main arguments from pre-read."""
        arguments = preread.get("main_arguments", [])
        if not arguments:
            return "No main arguments extracted."

        lines = []
        for a in arguments:
            claim = a.get("claim", "") if isinstance(a, dict) else a.claim
            lines.append(f"- {claim}")
        return "\n".join(lines)

    def _format_lattice(self, lattice: list) -> str:
        """Format user's Lattice for prompt."""
        if not lattice:
            return "User has no prior knowledge recorded (cold start)."

        lines = []
        for node in lattice[:15]:  # Limit to most relevant
            name = node.name if hasattr(node, 'name') else node.get('name', 'Unknown')
            alpha = node.confidence_alpha if hasattr(node, 'confidence_alpha') else node.get('confidence_alpha', 1)
            beta = node.confidence_beta if hasattr(node, 'confidence_beta') else node.get('confidence_beta', 1)
            confidence = alpha / (alpha + beta) if (alpha + beta) > 0 else 0.5
            evidence_weight = node.evidence_weight if hasattr(node, 'evidence_weight') else node.get('evidence_weight', 0)
            lines.append(f"- {name} (confidence: {confidence:.2f}, evidence_weight: {evidence_weight:.2f})")
        return "\n".join(lines)

    def _build_user_prompt(self, request: TargetDeltaRequest) -> str:
        """Build the user prompt from request."""
        # Handle both dict and Pydantic model for chapter_preread
        preread = request.chapter_preread
        if hasattr(preread, 'model_dump'):
            preread_dict = preread.model_dump()
        elif hasattr(preread, 'dict'):
            preread_dict = preread.dict()
        else:
            preread_dict = preread if isinstance(preread, dict) else {}

        return USER_PROMPT_TEMPLATE.format(
            chapter_id=request.chapter_id,
            concepts_list=self._format_concepts(preread_dict),
            arguments_list=self._format_arguments(preread_dict),
            lattice_summary=self._format_lattice(request.user_lattice),
            user_objective=request.user_objective or "No specific objective set.",
            reading_history=", ".join(request.reading_history or []) or "No prior reading history.",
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
                "target_concepts": [],
                "target_connections": [],
                "engagement_signals": [],
                "intervention_priority": [],
            }

    async def _call_llm(self, system_prompt: str, user_prompt: str) -> tuple[str, int, int]:
        """
        Call the LLM and return (response, input_tokens, output_tokens).

        Uses GPT-5.2 for best reasoning - needed for complex personalization logic.
        Model selection per MODEL-LOOKUP-TABLE.md: gpt-5.2-2025-12-11 (reasoning 98)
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

    async def construct(self, request: TargetDeltaRequest) -> TargetDeltaOutput:
        """
        Construct personalized learning targets.

        Args:
            request: The target delta request with pre-read and user Lattice

        Returns:
            TargetDeltaOutput with personalized targets
        """
        start_time = time.time()
        run_id = f"delta-{uuid.uuid4().hex[:12]}"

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
            task_name="targetDeltaConstruction",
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
            chapter_id=request.chapter_id,
            success=success,
            error_message=error_message,
        )

        if not success:
            return TargetDeltaOutput(
                chapter_id=request.chapter_id,
                target_concepts=[],
                target_connections=[],
                engagement_signals=[],
                intervention_priority=[],
                run_id=run_id,
                latency_ms=latency_ms,
                model=self.model_config.model,
            )

        # Parse response
        parsed = self._parse_response(llm_response)

        # Convert to schema types
        target_concepts = [
            TargetConcept(
                name=c.get("name", "Unknown"),
                importance=c.get("importance", "supplementary"),
                current_lattice_node_id=c.get("current_lattice_node_id"),
                expected_property_deltas=c.get("expected_property_deltas", {}),
                reason=c.get("reason", ""),
            )
            for c in parsed.get("target_concepts", [])
        ]

        target_connections = [
            TargetConnection(
                from_concept=c.get("from_concept", ""),
                to_concept=c.get("to_concept", ""),
                connection_type=c.get("connection_type", "builds_on"),
                importance=c.get("importance", "should_grasp"),
            )
            for c in parsed.get("target_connections", [])
        ]

        engagement_signals = [
            EngagementSignal(
                concept=s.get("concept", ""),
                expected_signals=s.get("expected_signals", []),
                severity_if_missed=s.get("severity_if_missed", "minor"),
            )
            for s in parsed.get("engagement_signals", [])
        ]

        return TargetDeltaOutput(
            chapter_id=request.chapter_id,
            target_concepts=target_concepts,
            target_connections=target_connections,
            engagement_signals=engagement_signals,
            intervention_priority=parsed.get("intervention_priority", []),
            run_id=run_id,
            latency_ms=latency_ms,
            model=self.model_config.model,
        )


# =============================================================================
# SINGLETON INSTANCE
# =============================================================================

_target_delta_module: Optional[TargetDeltaModule] = None


def get_target_delta_module() -> TargetDeltaModule:
    """Get the TargetDeltaModule singleton."""
    global _target_delta_module
    if _target_delta_module is None:
        _target_delta_module = TargetDeltaModule()
    return _target_delta_module
