"""
OCR Correction Service — Level 2 of the two-level OCR pipeline.

DeepSeek-OCR-2 (Level 1) does fast, cheap extraction. This module uses Claude
to review and correct low-quality pages:
- Text correction: fix OCR errors in extracted text
- Vision re-OCR: re-extract text from page image when OCR completely failed
"""

import asyncio
import base64
import logging
from collections import Counter
from typing import Optional

from ..llm_client import AnthropicClient, LLMResponse
from ..config import LLMConfig

logger = logging.getLogger(__name__)

# Rate limiting for Claude API
_correction_semaphore = asyncio.Semaphore(2)  # Max 2 concurrent Claude calls

TEXT_CORRECTION_TIMEOUT = 60.0    # seconds
VISION_REOCR_TIMEOUT = 120.0     # seconds
MAX_RETRIES = 2
RETRY_DELAYS = [3, 6]            # exponential backoff


def needs_correction(page_result: dict) -> tuple[bool, str]:
    """
    Determine if a page's OCR output needs LLM correction.

    Returns (needs_correction: bool, reason: str).

    Checks:
    1. Error pages (hallucination, timeout) -> always correct (re-OCR with vision)
    2. Very low word count for non-front-matter page -> suspect poor extraction
    3. Very high word count (>1500) -> numbered-list hallucination pattern
    4. High ratio of non-alphabetic characters -> garbled text
    5. Repeated 3-gram ratio > 0.3 -> repetitive (missed by hallucination detector)
    """
    # Error pages always need correction (vision re-OCR)
    if page_result.get("error"):
        return True, f"error:{page_result['error']}"

    markdown = page_result.get("markdown", "")
    word_count = page_result.get("word_count", 0)
    page_num = page_result.get("page_num", 0)

    # Very short output for non-front-matter page
    if word_count < 5 and page_num > 10:
        return True, "too_short"

    # Suspiciously high word count — typical book page is 200-400 words.
    # >1500 words almost always indicates numbered-list hallucination.
    if word_count > 1500:
        return True, "too_long"

    # High non-alpha ratio (garbled text)
    if len(markdown) > 50:
        alpha_chars = sum(1 for c in markdown if c.isalpha())
        if alpha_chars / len(markdown) < 0.4:
            return True, "garbled"

    # Repeated 3-grams (catches patterns hallucination detector might miss)
    words = markdown.split()
    if len(words) >= 30:
        trigrams = [tuple(words[i:i+3]) for i in range(len(words) - 2)]
        counts = Counter(trigrams)
        if counts and counts.most_common(1)[0][1] / len(trigrams) > 0.3:
            return True, "repetitive"

    return False, "ok"


async def correct_ocr_text(
    raw_markdown: str,
    page_num: int,
    client: AnthropicClient,
    config: LLMConfig,
) -> Optional[dict]:
    """
    Use Claude to correct OCR errors in extracted text.

    Returns dict with: markdown, word_count, input_tokens, output_tokens,
    latency_ms, corrected=True, correction_method="text".
    Returns None if correction fails.
    """
    system_prompt = (
        "You are correcting OCR output from a scanned academic book. "
        "The text was extracted by an OCR model and may contain errors.\n\n"
        "Rules:\n"
        "- Fix spelling errors, garbled characters, and broken words\n"
        "- Preserve the original structure (headings, paragraphs, lists)\n"
        "- Do NOT add content that wasn't in the original\n"
        "- Do NOT remove content — only fix errors\n"
        "- Preserve markdown formatting (# headings, **bold**, *italic*)\n"
        "- If a passage is unintelligible, keep it as-is with [unclear] marker\n"
        "- Output corrected markdown only, no explanation"
    )

    async with _correction_semaphore:
        for attempt in range(MAX_RETRIES):
            try:
                resp: LLMResponse = await asyncio.wait_for(
                    client.complete(system_prompt, raw_markdown, config),
                    timeout=TEXT_CORRECTION_TIMEOUT,
                )
                corrected_md = resp.content.strip()
                return {
                    "markdown": corrected_md,
                    "word_count": len(corrected_md.split()),
                    "input_tokens": resp.input_tokens,
                    "output_tokens": resp.output_tokens,
                    "latency_ms": resp.latency_ms,
                    "corrected": True,
                    "correction_method": "text",
                }
            except asyncio.TimeoutError:
                logger.warning(f"Text correction timeout page {page_num} (attempt {attempt+1})")
                if attempt < MAX_RETRIES - 1:
                    await asyncio.sleep(RETRY_DELAYS[attempt])
            except Exception as e:
                err = str(e)
                if "429" in err or "rate_limit" in err.lower():
                    logger.warning(f"Rate limited on correction page {page_num}, backing off")
                    if attempt < MAX_RETRIES - 1:
                        await asyncio.sleep(RETRY_DELAYS[attempt] * 2)
                else:
                    logger.error(f"Text correction failed page {page_num}: {e}")
                    break  # Non-retryable error

    return None  # Correction failed — caller falls back to original


async def reocr_page_with_vision(
    image_bytes: bytes,
    page_num: int,
    client: AnthropicClient,
    config: LLMConfig,
) -> Optional[dict]:
    """
    Use Claude Vision to re-extract text from a page image.

    Returns dict with: markdown, word_count, input_tokens, output_tokens,
    latency_ms, corrected=True, correction_method="vision".
    Returns None if vision re-OCR fails.
    """
    b64_image = base64.b64encode(image_bytes).decode("utf-8")

    system_prompt = (
        "Convert this scanned book page to clean markdown. "
        "Preserve headings, paragraphs, lists, tables, and emphasis. "
        "Output only the markdown content, no commentary."
    )

    messages = [{
        "role": "user",
        "content": [
            {
                "type": "image",
                "source": {
                    "type": "base64",
                    "media_type": "image/png",
                    "data": b64_image,
                },
            },
            {
                "type": "text",
                "text": "Convert this PDF page to clean markdown. Preserve all text content, headings, lists, tables, and formatting.",
            },
        ],
    }]

    async with _correction_semaphore:
        for attempt in range(MAX_RETRIES):
            try:
                resp: LLMResponse = await asyncio.wait_for(
                    client.complete_with_messages(system_prompt, messages, config),
                    timeout=VISION_REOCR_TIMEOUT,
                )
                md = resp.content.strip()
                # Strip markdown fences if model wraps output
                if md.startswith("```markdown"):
                    md = md[len("```markdown"):].strip()
                if md.startswith("```"):
                    md = md[3:].strip()
                if md.endswith("```"):
                    md = md[:-3].strip()

                return {
                    "markdown": md,
                    "word_count": len(md.split()),
                    "input_tokens": resp.input_tokens,
                    "output_tokens": resp.output_tokens,
                    "latency_ms": resp.latency_ms,
                    "corrected": True,
                    "correction_method": "vision",
                }
            except asyncio.TimeoutError:
                logger.warning(f"Vision re-OCR timeout page {page_num} (attempt {attempt+1})")
                if attempt < MAX_RETRIES - 1:
                    await asyncio.sleep(RETRY_DELAYS[attempt])
            except Exception as e:
                err = str(e)
                if "429" in err or "rate_limit" in err.lower():
                    logger.warning(f"Rate limited on vision page {page_num}, backing off")
                    if attempt < MAX_RETRIES - 1:
                        await asyncio.sleep(RETRY_DELAYS[attempt] * 2)
                else:
                    logger.error(f"Vision re-OCR failed page {page_num}: {e}")
                    break

    return None  # Vision failed — caller keeps error result


async def correct_page(
    page_result: dict,
    image_bytes: Optional[bytes],
    client: AnthropicClient,
    text_config: LLMConfig,
    vision_config: LLMConfig,
) -> dict:
    """
    Apply appropriate correction strategy to a page.

    - Error pages (hallucination/timeout) + image available -> vision re-OCR
    - Error pages + no image -> return as-is (can't fix without image)
    - Low-quality text -> text correction
    - Good text -> return as-is

    Returns updated page_result dict. On failure, returns original unchanged.
    """
    page_num = page_result.get("page_num", 0)
    has_error = bool(page_result.get("error"))

    if has_error and image_bytes:
        # Vision re-OCR for failed pages
        logger.info(f"Vision re-OCR for page {page_num} (error: {page_result.get('error')})")
        corrected = await reocr_page_with_vision(image_bytes, page_num, client, vision_config)
        if corrected:
            corrected["page_num"] = page_num
            corrected["error"] = None  # Clear the error — page is fixed
            return corrected
        # Vision failed — keep original error result
        return page_result

    if has_error and not image_bytes:
        # Can't fix without image
        return page_result

    # Text correction for low-quality (non-error) pages
    raw_markdown = page_result.get("markdown", "")
    if not raw_markdown.strip():
        return page_result

    logger.info(f"Text correction for page {page_num}")
    corrected = await correct_ocr_text(raw_markdown, page_num, client, text_config)
    if corrected:
        corrected["page_num"] = page_num
        return corrected

    # Correction failed — return original (don't lose data)
    return page_result
