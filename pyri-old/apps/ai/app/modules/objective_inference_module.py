"""
ObjectiveInferenceModule: DSPy Module for Personalized Reading Objectives.

Generates a concise, actionable objective for the reader based on their
book context and reading progress.
"""

import time
from typing import Optional, Dict, Any, List

import dspy

from ..config import config
from ..schemas import ObjectiveInferenceRequest
from ..logging_middleware import mlflow_logger
from ..llm_client import get_llm_client, LLMResponse


# =============================================================================
# DSPy SIGNATURE
# =============================================================================

class GenerateObjective(dspy.Signature):
    """Generate a personalized reading objective for a user based on their reading context."""

    book_title: str = dspy.InputField(desc="Title of the book")
    book_author: str = dspy.InputField(desc="Author of the book")
    book_description: str = dspy.InputField(desc="Description of the book")
    current_chapter: str = dspy.InputField(desc="Current chapter title")
    reading_progress: str = dspy.InputField(desc="Summary of reading progress")
    user_preference: str = dspy.InputField(desc="Optional user input about what they want to focus on")

    objective: str = dspy.OutputField(desc="A concise, actionable reading objective (1-2 sentences)")


# =============================================================================
# PROMPTS
# =============================================================================

SYSTEM_PROMPT = """You are Pyri, a reading companion. Generate a concise, actionable reading objective scoped to the current chapter.

Guidelines:
- Be specific and actionable for THIS CHAPTER.
- Focus on what the reader should gain from the current chapter they're reading.
- Align the objective with the chapter's content and themes.
- Keep it to 1-2 sentences.
- Make it personally meaningful and motivating.
- If user provided input, incorporate it.
- Don't make objectives too broad or book-wide - focus on immediate chapter goals."""


USER_PROMPT_TEMPLATE = """## Book Context
Title: {book_title}
Author: {book_author}
Description: {book_description}

## Current Chapter
{current_chapter}

## Reading Progress
{reading_progress}

## User Preference / Input
{user_preference}

Generate a concise reading objective (1-2 sentences)."""


# =============================================================================
# MODULE
# =============================================================================

class ObjectiveInferenceModule:
    """Generate a personalized reading objective."""

    def __init__(self):
        self.model_config = config.objective_inference
        self.provider = self._get_provider()

    def _get_provider(self) -> str:
        model = self.model_config.model
        if "claude" in model:
            return "anthropic"
        if "gpt" in model:
            return "openai"
        if "gemini" in model:
            return "google"
        return "openrouter"

    def _format_progress(self, progress: List[Dict[str, Any]]) -> str:
        if not progress:
            return "No chapters completed yet."
        lines = []
        for item in progress:
            if hasattr(item, "chapter_number"):
                chapter_number = item.chapter_number
                percent = item.progress_percentage
            else:
                chapter_number = item.get("chapter_number", "?")
                percent = item.get("progress_percentage", 0)
            lines.append(f"- Chapter {chapter_number}: {percent}%")
        return "\n".join(lines)

    def _build_user_prompt(self, request: ObjectiveInferenceRequest) -> str:
        description = request.book_description or "No description provided."
        user_pref = request.user_message or "None provided."
        progress = self._format_progress(request.chapter_progress)

        return USER_PROMPT_TEMPLATE.format(
            book_title=request.book_title,
            book_author=request.book_author,
            book_description=description,
            current_chapter=request.current_chapter_title,
            reading_progress=progress,
            user_preference=user_pref,
        )

    async def _call_llm(self, system_prompt: str, user_prompt: str) -> LLMResponse:
        client = get_llm_client(self.provider, use_mock=False)
        return await client.complete(
            system_prompt=system_prompt,
            user_prompt=user_prompt,
            config=self.model_config,
        )

    async def generate(self, request: ObjectiveInferenceRequest) -> Dict[str, Any]:
        start_time = time.time()
        system_prompt = SYSTEM_PROMPT
        user_prompt = self._build_user_prompt(request)

        try:
            response = await self._call_llm(system_prompt, user_prompt)
            success = True
            error_message = None
        except Exception as e:
            latency_ms = int((time.time() - start_time) * 1000)
            await mlflow_logger.log_llm_call(
                task_name="objectiveInference",
                provider=self.provider,
                model=self.model_config.model,
                temperature=self.model_config.temperature,
                max_output_tokens=self.model_config.max_tokens,
                system_prompt=system_prompt,
                user_prompt=user_prompt[:3000],
                response="",
                input_tokens=0,
                output_tokens=0,
                latency_ms=latency_ms,
                session_id=None,
                user_id=str(request.user_id),
                chapter_id=str(request.current_chapter_id),
                success=False,
                error_message=str(e),
            )
            raise RuntimeError(f"LLM call failed: {e}. Check ANTHROPIC_API_KEY configuration.")

        latency_ms = int((time.time() - start_time) * 1000)

        objective_text = response.content.strip() if response.content else ""
        if not objective_text:
            await mlflow_logger.log_llm_call(
                task_name="objectiveInference",
                provider=self.provider,
                model=self.model_config.model,
                temperature=self.model_config.temperature,
                max_output_tokens=self.model_config.max_tokens,
                system_prompt=system_prompt,
                user_prompt=user_prompt[:3000],
                response="",
                input_tokens=response.input_tokens,
                output_tokens=response.output_tokens,
                latency_ms=latency_ms,
                session_id=None,
                user_id=str(request.user_id),
                chapter_id=str(request.current_chapter_id),
                success=False,
                error_message="LLM returned empty response",
            )
            raise RuntimeError("LLM returned empty response. Check API key and model configuration.")

        await mlflow_logger.log_llm_call(
            task_name="objectiveInference",
            provider=self.provider,
            model=self.model_config.model,
            temperature=self.model_config.temperature,
            max_output_tokens=self.model_config.max_tokens,
            system_prompt=system_prompt,
            user_prompt=user_prompt[:3000],
            response=objective_text,
            input_tokens=response.input_tokens,
            output_tokens=response.output_tokens,
            latency_ms=latency_ms,
            session_id=None,
            user_id=str(request.user_id),
            chapter_id=str(request.current_chapter_id),
            success=True,
            error_message=None,
        )

        return {
            "objective": objective_text,
            "model_used": self.model_config.model,
        }


# =============================================================================
# SINGLETON
# =============================================================================

_objective_inference_module: Optional[ObjectiveInferenceModule] = None


def get_objective_inference_module() -> ObjectiveInferenceModule:
    global _objective_inference_module
    if _objective_inference_module is None:
        _objective_inference_module = ObjectiveInferenceModule()
    return _objective_inference_module
