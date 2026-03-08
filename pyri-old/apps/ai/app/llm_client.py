"""
LLM Client: Unified interface for multiple LLM providers.

Provides a consistent interface for calling different LLM APIs:
- Anthropic (Claude)
- OpenAI (GPT)
- Google (Gemini)
- OpenRouter (fallback)

@see PYR-24 Real API Endpoints
"""

import os
import json
import time
from typing import Tuple, Optional, Dict, Any
from dataclasses import dataclass
from abc import ABC, abstractmethod

from .config import LLMConfig


@dataclass
class LLMResponse:
    """Standardized LLM response."""
    content: str
    input_tokens: int
    output_tokens: int
    model: str
    latency_ms: int


class BaseLLMClient(ABC):
    """Abstract base class for LLM clients."""

    @abstractmethod
    async def complete(
        self,
        system_prompt: str,
        user_prompt: str,
        config: LLMConfig,
    ) -> LLMResponse:
        """Generate a completion from the LLM."""
        pass


class MockLLMClient(BaseLLMClient):
    """
    Mock LLM client for testing and development.

    Returns predefined responses based on the task type.
    Used in Phase 1A until real API integration in Phase 2.
    """

    def __init__(self):
        self.default_responses: Dict[str, Any] = {}

    def set_response(self, task: str, response: Any):
        """Set a predefined response for a task."""
        self.default_responses[task] = response

    async def complete(
        self,
        system_prompt: str,
        user_prompt: str,
        config: LLMConfig,
        task: str = "default",
    ) -> LLMResponse:
        """Return mock response."""
        start = time.time()

        # Simulate some latency
        time.sleep(0.05)

        # Get response or use empty
        response = self.default_responses.get(task, {})
        content = json.dumps(response) if isinstance(response, dict) else str(response)

        # Estimate tokens (rough approximation)
        input_tokens = len(system_prompt.split()) + len(user_prompt.split())
        output_tokens = len(content.split())

        return LLMResponse(
            content=content,
            input_tokens=input_tokens,
            output_tokens=output_tokens,
            model=config.model,
            latency_ms=int((time.time() - start) * 1000),
        )


class AnthropicClient(BaseLLMClient):
    """
    Anthropic Claude API client.

    Implements real API calls for Claude models.
    Requires ANTHROPIC_API_KEY environment variable.

    @note Implementation pending Phase 2
    """

    def __init__(self, api_key: Optional[str] = None):
        self.api_key = api_key or os.getenv("ANTHROPIC_API_KEY")
        self._client = None

    def _get_client(self):
        """Lazy initialization of Anthropic client."""
        if self._client is None:
            try:
                import anthropic
                self._client = anthropic.Anthropic(api_key=self.api_key)
            except ImportError:
                raise RuntimeError("anthropic package not installed")
        return self._client

    async def complete(
        self,
        system_prompt: str,
        user_prompt: str,
        config: LLMConfig,
    ) -> LLMResponse:
        """Call Claude API."""
        start = time.time()
        client = self._get_client()

        response = client.messages.create(
            model=config.model,
            max_tokens=config.max_tokens,
            temperature=config.temperature,
            system=system_prompt,
            messages=[{"role": "user", "content": user_prompt}],
        )

        content = response.content[0].text if response.content else ""
        input_tokens = response.usage.input_tokens if response.usage else 0
        output_tokens = response.usage.output_tokens if response.usage else 0

        return LLMResponse(
            content=content,
            input_tokens=input_tokens,
            output_tokens=output_tokens,
            model=config.model,
            latency_ms=int((time.time() - start) * 1000),
        )

    async def complete_with_messages(
        self,
        system_prompt: str,
        messages: list,
        config: LLMConfig,
    ) -> LLMResponse:
        """
        Call Claude API with raw messages (supports vision content blocks).

        Unlike complete(), this accepts pre-formed messages list, enabling
        image content blocks for vision tasks.

        Args:
            system_prompt: System prompt string
            messages: List of message dicts with content blocks
            config: LLMConfig with model, temperature, max_tokens
        """
        start = time.time()
        client = self._get_client()

        response = client.messages.create(
            model=config.model,
            max_tokens=config.max_tokens,
            temperature=config.temperature,
            system=system_prompt,
            messages=messages,
        )

        content = response.content[0].text if response.content else ""
        input_tokens = response.usage.input_tokens if response.usage else 0
        output_tokens = response.usage.output_tokens if response.usage else 0

        return LLMResponse(
            content=content,
            input_tokens=input_tokens,
            output_tokens=output_tokens,
            model=config.model,
            latency_ms=int((time.time() - start) * 1000),
        )


class OpenAIClient(BaseLLMClient):
    """
    OpenAI GPT API client.

    Implements real API calls for GPT models (including GPT-5.x).
    Requires OPENAI_API_KEY environment variable.

    Used for:
    - TargetDeltaModule (GPT-5.2 for best reasoning)
    """

    def __init__(self, api_key: Optional[str] = None):
        self.api_key = api_key or os.getenv("OPENAI_API_KEY")
        self._client = None

    def _get_client(self):
        """Lazy initialization of OpenAI client."""
        if self._client is None:
            if not self.api_key:
                raise RuntimeError("OPENAI_API_KEY environment variable not set")
            try:
                import openai
                self._client = openai.OpenAI(api_key=self.api_key)
            except ImportError:
                raise RuntimeError("openai package not installed. Run: pip install openai")
        return self._client

    async def complete(
        self,
        system_prompt: str,
        user_prompt: str,
        config: LLMConfig,
    ) -> LLMResponse:
        """Call OpenAI API."""
        start = time.time()
        client = self._get_client()

        # GPT models use chat completions API
        response = client.chat.completions.create(
            model=config.model,
            max_tokens=config.max_tokens,
            temperature=config.temperature,
            messages=[
                {"role": "system", "content": system_prompt},
                {"role": "user", "content": user_prompt},
            ],
        )

        content = response.choices[0].message.content if response.choices else ""
        input_tokens = response.usage.prompt_tokens if response.usage else 0
        output_tokens = response.usage.completion_tokens if response.usage else 0

        return LLMResponse(
            content=content or "",
            input_tokens=input_tokens,
            output_tokens=output_tokens,
            model=config.model,
            latency_ms=int((time.time() - start) * 1000),
        )


class GoogleClient(BaseLLMClient):
    """
    Google Gemini API client.

    Implements real API calls for Gemini models (including Gemini 2.5 Pro).
    Requires GOOGLE_API_KEY environment variable.

    Used for:
    - ChapterPreReadModule (Gemini 2.5 Pro for 1M context)
    - SummaryModule (Gemini 2.5 Pro for long context synthesis)
    """

    def __init__(self, api_key: Optional[str] = None):
        self.api_key = api_key or os.getenv("GOOGLE_API_KEY")
        self._model = None

    def _get_model(self, model_name: str):
        """Lazy initialization of Gemini model."""
        if not self.api_key:
            raise RuntimeError("GOOGLE_API_KEY environment variable not set")
        try:
            import google.generativeai as genai
            genai.configure(api_key=self.api_key)
            return genai.GenerativeModel(model_name)
        except ImportError:
            raise RuntimeError("google-generativeai package not installed. Run: pip install google-generativeai")

    async def complete(
        self,
        system_prompt: str,
        user_prompt: str,
        config: LLMConfig,
    ) -> LLMResponse:
        """Call Gemini API."""
        start = time.time()

        # Get or create model for this config
        model = self._get_model(config.model)

        # Gemini uses system_instruction for system prompts
        # Combine system prompt with user prompt for now
        # Note: For Gemini 1.5+ you can use system_instruction parameter
        full_prompt = f"{system_prompt}\n\n---\n\n{user_prompt}"

        generation_config = {
            "temperature": config.temperature,
            "max_output_tokens": config.max_tokens,
        }

        response = model.generate_content(
            full_prompt,
            generation_config=generation_config,
        )

        content = ""
        if response.parts:
            content = response.parts[0].text
        elif hasattr(response, 'text'):
            content = response.text

        # Gemini provides token counts in usage_metadata
        input_tokens = 0
        output_tokens = 0
        if hasattr(response, 'usage_metadata'):
            input_tokens = getattr(response.usage_metadata, 'prompt_token_count', 0)
            output_tokens = getattr(response.usage_metadata, 'candidates_token_count', 0)
        else:
            # Estimate if not available
            input_tokens = estimate_tokens(full_prompt)
            output_tokens = estimate_tokens(content)

        return LLMResponse(
            content=content or "",
            input_tokens=input_tokens,
            output_tokens=output_tokens,
            model=config.model,
            latency_ms=int((time.time() - start) * 1000),
        )


def get_llm_client(provider: str, use_mock: bool = True) -> BaseLLMClient:
    """
    Get an LLM client for the specified provider.

    Args:
        provider: The LLM provider ('anthropic', 'openai', 'google', 'openrouter')
        use_mock: If True, return mock client (Phase 1A). If False, return real client.

    Returns:
        LLM client instance
    """
    if use_mock:
        return MockLLMClient()

    if provider == "anthropic":
        return AnthropicClient()
    elif provider == "openai":
        return OpenAIClient()
    elif provider == "google":
        return GoogleClient()
    else:
        # Default to mock for unknown providers
        return MockLLMClient()


# =============================================================================
# RESPONSE PARSING UTILITIES
# =============================================================================

def parse_json_response(content: str) -> Dict[str, Any]:
    """
    Parse JSON from LLM response, handling markdown wrapping.

    Args:
        content: Raw LLM response that may contain JSON

    Returns:
        Parsed JSON as dictionary
    """
    try:
        # Try direct parse first
        return json.loads(content)
    except json.JSONDecodeError:
        pass

    # Handle markdown code blocks
    if "```json" in content:
        start = content.find("```json") + 7
        end = content.find("```", start)
        if end > start:
            content = content[start:end].strip()
    elif "```" in content:
        start = content.find("```") + 3
        end = content.find("```", start)
        if end > start:
            content = content[start:end].strip()

    try:
        return json.loads(content)
    except json.JSONDecodeError:
        return {}


def estimate_tokens(text: str) -> int:
    """
    Estimate token count from text.

    Simple word-based estimation. For accurate counts,
    use the actual tokenizer for each model.

    Args:
        text: Text to estimate tokens for

    Returns:
        Estimated token count
    """
    # Rough approximation: ~1.3 tokens per word for English text
    words = len(text.split())
    return int(words * 1.3)
