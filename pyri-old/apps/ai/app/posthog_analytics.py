"""
PostHog Analytics Integration for DSPy Microservice

Captures LLM generation events ($ai_generation) and module-level
events for cost/token/latency tracking in PostHog.

@see ADR-007 PostHog for Product Analytics & LLM Observability
"""

import os
from typing import Optional

import posthog

from .config import config


# Model cost per 1K tokens (approximate, USD)
MODEL_COSTS = {
    # Anthropic
    "claude-opus-4-5-20251101": {"input": 0.015, "output": 0.075},
    "claude-sonnet-4-5-20251022": {"input": 0.003, "output": 0.015},
    "claude-haiku-4-5-20251001": {"input": 0.0008, "output": 0.004},
    # OpenAI
    "gpt-5-nano": {"input": 0.001, "output": 0.004},
    "gpt-4o": {"input": 0.005, "output": 0.015},
    # Google
    "gemini-2.5-pro": {"input": 0.00125, "output": 0.01},
    # Novita / DeepSeek
    "deepseek/deepseek-ocr-2": {"input": 0.00003, "output": 0.00003},  # $0.03/M tokens
}


class PostHogAnalytics:
    """PostHog analytics client for LLM observability."""

    def __init__(self):
        self.api_key = os.getenv('POSTHOG_API_KEY')
        self.host = os.getenv('POSTHOG_HOST', 'https://us.i.posthog.com')
        self.enabled = bool(self.api_key)

        if self.enabled:
            posthog.api_key = self.api_key
            posthog.project_api_key = self.api_key  # Backwards compat
            posthog.host = self.host
            print(f"[PostHog] Initialized with host: {self.host}")
        else:
            print("[PostHog] Disabled (no POSTHOG_API_KEY set)")

    def capture_llm_generation(
        self,
        task_name: str,
        provider: str,
        model: str,
        input_tokens: int,
        output_tokens: int,
        latency_ms: int,
        success: bool = True,
        session_id: Optional[str] = None,
        user_id: Optional[str] = None,
        input_text: Optional[str] = None,
        output_text: Optional[str] = None,
        error_message: Optional[str] = None,
    ) -> None:
        """
        Capture an LLM generation event in PostHog format ($ai_generation).

        This mirrors what LiteLLM's PostHog callback would send, but works
        with our direct API client approach.
        """
        if not self.enabled:
            return

        # Estimate cost
        cost = self._estimate_cost(model, input_tokens, output_tokens)
        distinct_id = user_id or session_id or 'system'

        # Truncate input/output for PostHog (avoid huge payloads)
        max_len = 2000
        if input_text and len(input_text) > max_len:
            input_text = input_text[:max_len] + "...[truncated]"
        if output_text and len(output_text) > max_len:
            output_text = output_text[:max_len] + "...[truncated]"

        properties = {
            '$ai_model': model,
            '$ai_provider': provider,
            '$ai_input_tokens': input_tokens,
            '$ai_output_tokens': output_tokens,
            '$ai_total_tokens': input_tokens + output_tokens,
            '$ai_latency_ms': latency_ms,
            '$ai_is_error': not success,
            '$ai_trace_id': session_id,
            # Custom Pyri properties
            'task_name': task_name,
            'estimated_cost_usd': cost,
        }

        if input_text:
            properties['$ai_input'] = input_text
        if output_text:
            properties['$ai_output'] = output_text
        if error_message:
            properties['$ai_error'] = error_message

        try:
            posthog.capture(
                distinct_id=distinct_id,
                event='$ai_generation',
                properties=properties,
            )
        except Exception as e:
            print(f"[PostHog] Error capturing generation: {e}")

    def capture_module_event(
        self,
        module_name: str,
        session_id: Optional[str] = None,
        user_id: Optional[str] = None,
        success: bool = True,
        properties: Optional[dict] = None,
    ) -> None:
        """Capture a DSPy module completion event."""
        if not self.enabled:
            return

        distinct_id = user_id or session_id or 'system'
        event_properties = {
            'module_name': module_name,
            'session_id': session_id,
            'success': success,
        }
        if properties:
            event_properties.update(properties)

        try:
            posthog.capture(
                distinct_id=distinct_id,
                event='dspy_module_completed',
                properties=event_properties,
            )
        except Exception as e:
            print(f"[PostHog] Error capturing module event: {e}")

    def flush(self) -> None:
        """Flush any queued events."""
        if self.enabled:
            try:
                posthog.flush()
            except Exception as e:
                print(f"[PostHog] Error flushing: {e}")

    def shutdown(self) -> None:
        """Shutdown PostHog client."""
        if self.enabled:
            try:
                posthog.flush()
                posthog.shutdown()
            except Exception as e:
                print(f"[PostHog] Error during shutdown: {e}")

    def _estimate_cost(self, model: str, input_tokens: int, output_tokens: int) -> float:
        """Estimate USD cost for a generation."""
        costs = MODEL_COSTS.get(model)
        if not costs:
            # Try partial match
            for model_key, model_costs in MODEL_COSTS.items():
                if model_key in model or model in model_key:
                    costs = model_costs
                    break

        if not costs:
            return 0.0

        input_cost = (input_tokens / 1000) * costs["input"]
        output_cost = (output_tokens / 1000) * costs["output"]
        return round(input_cost + output_cost, 6)


# Global instance
posthog_analytics = PostHogAnalytics()
