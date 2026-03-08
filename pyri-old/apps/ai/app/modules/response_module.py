"""
ResponseModule: DSPy Module for Pyri Response Generation

Generates Socratic, context-aware responses to user triggers during reading sessions.

Key Principles (from Behavior Spec):
1. Assessment = Growth: Every interaction reveals and improves understanding
2. Socratic, Not Lecturing: Ask questions, don't dump information
3. Context-Aware: Reference user's Lattice or conversation history
4. Concise: 2-4 sentences ideal, never exceed 5 without good reason
5. Match the Trigger: Different user actions warrant different response types

@see PYR-19 ResponseModule
@see docs/behavior-spec/journey2/behavior-spec.md
"""

import time
import uuid
from typing import Optional, List, Dict, Any

from ..config import config
from ..schemas import (
    ResponseRequest,
    ResponseOutput,
    LatticeUpdate,
    InterventionType,
    TriggerType,
)
from ..logging_middleware import mlflow_logger
from ..llm_client import get_llm_client, parse_json_response


# =============================================================================
# RESPONSE GENERATION PROMPT
# =============================================================================

SYSTEM_PROMPT = """You are Pyri, a helpful reading companion assisting users as they read books.

## Core Principles
1. DIRECT AND HELPFUL: Answer questions directly and clearly. Provide the information the user is asking for.
2. CONCISE: 2-4 sentences is ideal for simple questions. Expand when the question requires more detail.
3. CONTEXT-AWARE: Use the chapter context provided to give accurate, relevant answers.
4. MATCH THE TRIGGER: Respond appropriately based on what the user is asking or doing.

## Response Types by Trigger
- HIGHLIGHT: Help the user understand the highlighted text. Explain its meaning or significance.
- QUESTION: Answer the question directly using the book context. Be informative and clear.
- COMMENT: Engage with the user's comment, validate their thinking, or add relevant context.
- PYRI_INITIATED: Offer helpful observations about what they're reading.

## What Makes a Good Response
- Directly answers the user's question or addresses their highlight/comment
- Uses information from the book context when available
- Is clear, informative, and helpful
- Uses natural, friendly language
- Provides value to the reader

## What to Avoid
- Answering with only a question when the user asked a direct question
- Being evasive or overly philosophical when a factual answer is needed
- Ignoring the actual content of the user's question
- Generic responses that don't use the provided context

## Output Format
Respond with JSON containing:
{
  "response_text": "Your helpful response here",
  "intervention_type": "acknowledge|probe|crystallize_hunch|structural_explanation|analogy_extension|list_compression|preview_question|context_recall",
  "lattice_updates": [{"node_name": "...", "delta_confidence_alpha": 1.0, "delta_evidence_weight": 0.05, "reason": "..."}],
  "follow_up_question": "Optional follow-up question if appropriate"
}"""


USER_PROMPT_TEMPLATE = """## Current Trigger
Type: {trigger_type}
Content: "{trigger_content}"
Location: {trigger_location}

## Chapter Context
{chapter_context}

## User's Knowledge (Lattice)
{lattice_context}

## Conversation History
{conversation_history}

## User's Reading Objective
{user_objective}

## Chapter Pre-Read Summary
{preread_summary}

Based on this context, generate an appropriate Pyri response. Remember:
- Be Socratic, not lecturing
- 2-4 sentences
- Reference their Lattice or conversation history
- End with a generative question"""


# =============================================================================
# RESPONSE MODULE CLASS
# =============================================================================

class ResponseModule:
    """
    DSPy Module for generating Pyri responses.

    Takes a trigger (highlight, question, comment, or Pyri-initiated) and generates
    a Socratic, context-aware response.
    """

    def __init__(self):
        """Initialize the ResponseModule."""
        self.model_config = config.response_generation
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

    def _format_lattice(self, lattice: list) -> str:
        """Format user's Lattice for prompt."""
        if not lattice:
            return "No prior knowledge recorded yet."

        nodes = []
        for node in lattice[:10]:  # Limit to most relevant
            alpha = getattr(node, 'confidence_alpha', 1.0)
            beta = getattr(node, 'confidence_beta', 1.0)
            confidence = alpha / (alpha + beta) if (alpha + beta) > 0 else 0.5
            evidence_weight = getattr(node, 'evidence_weight', 0.0)
            nodes.append(
                f"- {node.name} (confidence: {confidence:.1f}, "
                f"evidence_weight: {evidence_weight:.1f})"
            )
        return "\n".join(nodes)

    def _format_conversation(self, history: list) -> str:
        """Format conversation history for prompt."""
        if not history:
            return "No prior conversation in this session."

        turns = []
        for turn in history[-5:]:  # Last 5 turns
            role = "User" if turn.role == "user" else "Pyri"
            content = turn.content[:200] + "..." if len(turn.content) > 200 else turn.content
            turns.append(f"{role}: {content}")
        return "\n".join(turns)

    def _format_preread(self, preread: Optional[Dict[str, Any]]) -> str:
        """Format chapter pre-read summary."""
        if not preread:
            return "No pre-read analysis available."

        concepts = preread.get("key_concepts", [])
        if not concepts:
            return "No key concepts extracted."

        concept_list = [
            f"- {c.get('name', 'Unknown')}: {c.get('description', '')[:100]}"
            for c in concepts[:5]
        ]
        return "Key concepts in this chapter:\n" + "\n".join(concept_list)

    def _build_user_prompt(self, request: ResponseRequest) -> str:
        """Build the user prompt from request."""
        return USER_PROMPT_TEMPLATE.format(
            trigger_type=request.trigger_type.upper(),
            trigger_content=request.trigger_content,
            trigger_location=str(request.trigger_location or "Not specified"),
            chapter_context=request.chapter_context[:2000],  # Limit context length
            lattice_context=self._format_lattice(request.user_lattice),
            conversation_history=self._format_conversation(request.conversation_history),
            user_objective=request.user_objective or "No specific objective set",
            preread_summary=self._format_preread(request.chapter_preread),
        )

    def _parse_response(self, llm_response: str) -> Dict[str, Any]:
        """Parse LLM response JSON."""
        # Use the shared parse_json_response utility
        parsed = parse_json_response(llm_response)

        # If parsing returned empty dict, treat as plain text response
        if not parsed:
            return {
                "response_text": llm_response.strip(),
                "intervention_type": "acknowledge",
                "lattice_updates": [],
                "follow_up_question": None,
            }

        return parsed

    async def _call_llm(self, system_prompt: str, user_prompt: str) -> tuple[str, int, int]:
        """
        Call the LLM and return (response, input_tokens, output_tokens).

        Uses the real LLM client (Anthropic Claude by default).
        """
        # Get the appropriate LLM client - use real client, not mock
        client = get_llm_client(self.provider, use_mock=False)

        # Call the LLM
        response = await client.complete(
            system_prompt=system_prompt,
            user_prompt=user_prompt,
            config=self.model_config,
        )

        return response.content, response.input_tokens, response.output_tokens

    async def generate(self, request: ResponseRequest) -> ResponseOutput:
        """
        Generate a response for the given trigger.

        Args:
            request: The response request containing trigger and context

        Returns:
            ResponseOutput with the generated response
        """
        start_time = time.time()
        run_id = f"response-{uuid.uuid4().hex[:12]}"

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
            task_name="responseGeneration",
            provider=self.provider,
            model=self.model_config.model,
            temperature=self.model_config.temperature,
            max_output_tokens=self.model_config.max_tokens,
            system_prompt=system_prompt,
            user_prompt=user_prompt,
            response=llm_response,
            input_tokens=input_tokens,
            output_tokens=output_tokens,
            latency_ms=latency_ms,
            session_id=request.session_id,
            success=success,
            error_message=error_message,
        )

        if not success:
            # Return error response
            return ResponseOutput(
                response_text="I'm having trouble generating a response right now. Could you try again?",
                intervention_type="acknowledge",
                lattice_updates=[],
                follow_up_question=None,
                run_id=run_id,
                latency_ms=latency_ms,
                model=self.model_config.model,
            )

        # Parse response
        parsed = self._parse_response(llm_response)

        # Convert lattice updates
        lattice_updates = [
            LatticeUpdate(
                node_name=u.get("node_name", "Unknown"),
                delta_confidence_alpha=u.get("delta_confidence_alpha", 0),
                delta_confidence_beta=u.get("delta_confidence_beta", 0),
                delta_prior_strength=u.get("delta_prior_strength", 0),
                delta_evidence_weight=u.get("delta_evidence_weight", 0),
                delta_generativity=u.get("delta_generativity", 0),
                reason=u.get("reason", ""),
            )
            for u in parsed.get("lattice_updates", [])
        ]

        # Validate intervention type
        intervention_type = parsed.get("intervention_type", "probe")
        valid_types = [
            "acknowledge", "probe", "crystallize_hunch", "structural_explanation",
            "analogy_extension", "list_compression", "preview_question", "context_recall"
        ]
        if intervention_type not in valid_types:
            intervention_type = "probe"

        return ResponseOutput(
            response_text=parsed.get("response_text", ""),
            intervention_type=intervention_type,
            lattice_updates=lattice_updates,
            follow_up_question=parsed.get("follow_up_question"),
            run_id=run_id,
            latency_ms=latency_ms,
            model=self.model_config.model,
        )


# =============================================================================
# SINGLETON INSTANCE
# =============================================================================

_response_module: Optional[ResponseModule] = None


def get_response_module() -> ResponseModule:
    """Get the ResponseModule singleton."""
    global _response_module
    if _response_module is None:
        _response_module = ResponseModule()
    return _response_module
