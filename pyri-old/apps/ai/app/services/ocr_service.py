"""
OCR Service - DeepSeek-OCR-2 integration via Novita AI for PDF→HTML conversion.

This service provides standalone OCR conversion for PDFs using DeepSeek-OCR-2
through the Novita AI API. It converts PDF pages to HTML via markdown.

Architecture Note:
- Uses standalone OpenAI client (NOT llm_client.py)
- Returns structured page data for router to handle DB/filesystem operations
- AI service container doesn't have direct MySQL access
"""

import base64
import asyncio
import re
import time
from collections import Counter
from typing import List, Dict, Any, Optional, Callable

import httpx
import mistune
from openai import OpenAI

from app.config import config
from app.core.logging_config import get_logger

logger = get_logger(__name__)


# ── Hallucination detection ──────────────────────────────────────────

class HallucinationError(Exception):
    """Raised when OCR output shows degenerate repetitive patterns."""
    pass


def detect_hallucination(text: str, page_num: int = 0) -> Optional[str]:
    """
    Detect degenerate repetitive output from OCR model.

    The model sometimes enters a loop producing the same phrase/sentence
    hundreds of times. This catches it by looking for:
    1. Any single line repeated >8 times in the output
    2. Any short phrase (<60 chars) that comprises >40% of the text
    3. Suspiciously high ratio of repeated n-grams

    Returns None if text is clean, or a description of the hallucination found.
    """
    if not text or len(text) < 200:
        return None  # Too short to judge

    lines = [l.strip() for l in text.split('\n') if l.strip()]
    if not lines:
        return None

    # Check 1: Any single line repeated more than 8 times
    line_counts = Counter(lines)
    for line, count in line_counts.most_common(3):
        if count > 8 and len(line) > 2:
            pct = (count / len(lines)) * 100
            if pct > 20:
                return (
                    f"Line repeated {count}x ({pct:.0f}% of output): "
                    f"'{line[:80]}...'" if len(line) > 80 else
                    f"Line repeated {count}x ({pct:.0f}% of output): '{line}'"
                )

    # Check 2: Any sentence-level phrase repeated excessively
    # Split into sentences by period or HTML tags
    sentences = re.split(r'[.!?]\s+|</?p>|</?li>', text)
    sentences = [s.strip() for s in sentences if s.strip() and len(s.strip()) > 10]
    if sentences:
        sent_counts = Counter(sentences)
        for sent, count in sent_counts.most_common(3):
            if count > 8:
                total_chars = sum(len(s) for s in sentences)
                repeated_chars = len(sent) * count
                if total_chars > 0 and (repeated_chars / total_chars) > 0.40:
                    return (
                        f"Sentence repeated {count}x ({repeated_chars/total_chars*100:.0f}% "
                        f"of content): '{sent[:80]}'"
                    )

    # Check 3: Extremely low unique-to-total line ratio
    # (e.g., 500 lines but only 5 unique = degenerate)
    if len(lines) > 20:
        unique_ratio = len(line_counts) / len(lines)
        if unique_ratio < 0.10:  # Less than 10% unique lines
            return (
                f"Extremely repetitive: {len(lines)} lines but only "
                f"{len(line_counts)} unique ({unique_ratio*100:.1f}%)"
            )

    return None


class OcrService:
    """
    Business logic for OCR conversion using DeepSeek-OCR-2.

    This service handles PDF page rendering and OCR conversion,
    returning structured data for the router to persist.
    """

    def __init__(self):
        """Initialize OCR service with standalone OpenAI client."""
        self.config = config

        # Create standalone OpenAI client for Novita AI with HTTP timeout
        if config.novita_api_key:
            self.client = OpenAI(
                api_key=config.novita_api_key,
                base_url=config.novita_base_url,
                timeout=httpx.Timeout(300.0, connect=10.0),
            )
            logger.info(f"OCR service initialized with model: {config.novita_ocr_model}")
        else:
            self.client = None
            logger.warning("OCR service initialized without Novita API key - OCR disabled")

        # Level 2: Claude correction client (if enabled)
        self._correction_client = None
        self._correction_text_config = None
        self._correction_vision_config = None

        if config.ocr_correction_enabled and config.anthropic_api_key:
            from ..llm_client import AnthropicClient
            from ..config import LLMConfig
            self._correction_client = AnthropicClient(api_key=config.anthropic_api_key)
            self._correction_text_config = LLMConfig(
                model=config.ocr_correction_model,
                temperature=config.ocr_correction_temperature,
                max_tokens=config.ocr_correction_max_tokens,
            )
            self._correction_vision_config = LLMConfig(
                model=config.ocr_correction_vision_model,
                temperature=config.ocr_correction_temperature,
                max_tokens=config.ocr_correction_max_tokens,
            )
            logger.info(f"OCR correction enabled: text={config.ocr_correction_model}, vision={config.ocr_correction_vision_model}")
        elif config.ocr_correction_enabled:
            logger.warning("OCR correction enabled but ANTHROPIC_API_KEY not set — correction disabled")

    async def convert_page_to_html(self, image_bytes: bytes, page_num: int) -> Dict[str, Any]:
        """
        Convert a single PDF page image to HTML via OCR.

        Args:
            image_bytes: PNG image bytes of the PDF page
            page_num: Page number (1-indexed)

        Returns:
            Dict with page_num, markdown, html, word_count, input_tokens, output_tokens, latency_ms

        Raises:
            ValueError: If OCR client not initialized
            Exception: On API errors (rate limit, timeout, etc.)
        """
        if not self.client:
            raise ValueError("OCR service not configured - NOVITA_API_KEY missing")

        # Base64 encode the image
        b64_image = base64.b64encode(image_bytes).decode('utf-8')
        data_uri = f"data:image/png;base64,{b64_image}"

        # System prompt for clean markdown conversion
        system_prompt = (
            "Convert this PDF page to clean markdown. "
            "Preserve headings, paragraphs, lists, and emphasis. "
            "Output markdown only, no explanation."
        )

        # Call DeepSeek-OCR-2 via Novita AI
        # Note: openai library uses sync calls, wrap in executor
        try:
            start_ms = int(time.time() * 1000)
            response = await asyncio.to_thread(
                self._call_ocr_api,
                data_uri,
                system_prompt
            )
            latency_ms = int(time.time() * 1000) - start_ms

            raw_markdown = response.choices[0].message.content

            # Extract token usage
            usage = response.usage
            input_tokens = usage.prompt_tokens if usage else 0
            output_tokens = usage.completion_tokens if usage else 0

            # Hallucination detection — check BEFORE converting to HTML
            hallucination = detect_hallucination(raw_markdown, page_num)
            if hallucination:
                logger.warning(
                    f"Hallucination detected on page {page_num}: {hallucination}"
                )
                raise HallucinationError(
                    f"Page {page_num}: {hallucination}"
                )

            # Convert markdown to simple HTML
            html_content = self._markdown_to_html(raw_markdown)

            # Calculate word count
            word_count = len(raw_markdown.split())

            logger.info(f"OCR completed for page {page_num}: {word_count} words, {input_tokens}+{output_tokens} tokens, {latency_ms}ms")

            return {
                "page_num": page_num,
                "markdown": raw_markdown,
                "html": html_content,
                "word_count": word_count,
                "input_tokens": input_tokens,
                "output_tokens": output_tokens,
                "latency_ms": latency_ms,
            }

        except Exception as e:
            logger.error(f"OCR failed for page {page_num}: {e}")
            raise

    def _call_ocr_api(self, data_uri: str, system_prompt: str):
        """
        Synchronous OCR API call (wrapped by asyncio.to_thread).

        Args:
            data_uri: Base64 data URI of the image
            system_prompt: System prompt for conversion instructions

        Returns:
            OpenAI ChatCompletion response
        """
        return self.client.chat.completions.create(
            model=self.config.novita_ocr_model,
            messages=[
                {
                    "role": "system",
                    "content": system_prompt
                },
                {
                    "role": "user",
                    "content": [
                        {
                            "type": "image_url",
                            "image_url": {
                                "url": data_uri
                            }
                        }
                    ]
                }
            ],
            temperature=0.1
        )

    # ── Batch conversion (resume-aware) ──────────────────────────────

    async def convert_pdf_batch(
        self,
        pdf_path: str,
        book_id: int,
        pages_to_process: List[int],
        max_concurrent: int = 5,
        on_page_done: Optional[Callable] = None,
    ) -> Dict[str, Any]:
        """
        Convert specific PDF pages to HTML via OCR, in batches.

        Only processes the pages in `pages_to_process` (resume-aware).
        Fires `on_page_done(book_id, page_result)` after each page for
        incremental persistence.

        Args:
            pdf_path: Absolute path to PDF file
            book_id: Book ID for tracking
            pages_to_process: Only these pages will be OCR'd (1-indexed)
            max_concurrent: Maximum concurrent OCR requests (default 5)
            on_page_done: Async callback(book_id, page_result) fired per page

        Returns:
            Dict with success, page_results, total_pages, pages_processed,
            pages_failed, processing_time_seconds
        """
        if not self.client:
            raise ValueError("OCR service not configured - NOVITA_API_KEY missing")

        start_time = time.time()
        logger.info(
            f"Starting batch OCR for book {book_id}: "
            f"{len(pages_to_process)} pages to process from {pdf_path}"
        )

        import fitz
        doc = fitz.open(pdf_path)
        total_pages = len(doc)

        page_results: List[Dict[str, Any]] = []
        pages_failed = 0

        # Adaptive concurrency state
        current_concurrent = max_concurrent
        consecutive_successes = 0
        semaphore = asyncio.Semaphore(current_concurrent)

        # Process pages in batches of 10
        batch_size = 10
        for batch_start in range(0, len(pages_to_process), batch_size):
            batch = pages_to_process[batch_start:batch_start + batch_size]

            # Rebuild semaphore if concurrency changed
            semaphore = asyncio.Semaphore(current_concurrent)

            async def process_page(page_num: int) -> Dict[str, Any]:
                nonlocal current_concurrent, consecutive_successes, pages_failed

                async with semaphore:
                    page = doc[page_num - 1]  # 0-indexed

                    # Render page to PNG at 300 DPI
                    pixmap = page.get_pixmap(dpi=300)
                    png_bytes = pixmap.tobytes("png")
                    del pixmap  # Free memory immediately

                    # Retry logic
                    max_retries = 3
                    retry_delays = [2, 4, 8]

                    for attempt in range(max_retries):
                        try:
                            result = await asyncio.wait_for(
                                self.convert_page_to_html(png_bytes, page_num),
                                timeout=300.0
                            )

                            # Rate limit spacing
                            await asyncio.sleep(0.2)

                            # Track adaptive concurrency success
                            consecutive_successes += 1
                            if (consecutive_successes >= 3
                                    and current_concurrent < max_concurrent):
                                current_concurrent = min(current_concurrent + 1, max_concurrent)
                                logger.info(f"Restoring concurrency to {current_concurrent}")

                            # Level 2: Correction pass (if enabled)
                            if self._correction_client:
                                from .ocr_correction import needs_correction, correct_page
                                should_correct, reason = needs_correction(result)
                                if should_correct:
                                    logger.info(f"Page {page_num} needs correction: {reason}")
                                    corrected = await correct_page(
                                        result,
                                        png_bytes,
                                        self._correction_client,
                                        self._correction_text_config,
                                        self._correction_vision_config,
                                    )
                                    if corrected and corrected is not result:
                                        corrected["html"] = self._markdown_to_html(corrected["markdown"])
                                        result = corrected

                            # Fire callback for incremental persistence
                            if on_page_done:
                                try:
                                    await on_page_done(book_id, result)
                                except Exception as cb_err:
                                    logger.error(f"on_page_done callback failed for page {page_num}: {cb_err}")

                            return result

                        except HallucinationError as he:
                            logger.warning(
                                f"Hallucination on page {page_num} "
                                f"(attempt {attempt + 1}/{max_retries}): {he}"
                            )
                            if attempt == max_retries - 1:
                                logger.error(
                                    f"Page {page_num} hallucinated on all "
                                    f"{max_retries} attempts"
                                )

                                # Try Claude Vision as last resort
                                if self._correction_client:
                                    from .ocr_correction import reocr_page_with_vision
                                    logger.info(f"Attempting Claude Vision re-OCR for hallucinated page {page_num}")
                                    vision_result = await reocr_page_with_vision(
                                        png_bytes, page_num,
                                        self._correction_client,
                                        self._correction_vision_config,
                                    )
                                    if vision_result:
                                        vision_result["page_num"] = page_num
                                        vision_result["html"] = self._markdown_to_html(vision_result["markdown"])
                                        if on_page_done:
                                            try:
                                                await on_page_done(book_id, vision_result)
                                            except Exception:
                                                pass
                                        return vision_result

                                # Vision also failed or not available — return error result
                                pages_failed += 1
                                error_result = {
                                    "page_num": page_num,
                                    "markdown": f"[Page {page_num}: OCR hallucination]",
                                    "html": f'<p class="pdf-empty-page">[Page {page_num}: OCR produced repetitive/hallucinated output]</p>',
                                    "word_count": 0,
                                    "input_tokens": 0,
                                    "output_tokens": 0,
                                    "latency_ms": 0,
                                    "error": "hallucination",
                                }
                                if on_page_done:
                                    try:
                                        await on_page_done(book_id, error_result)
                                    except Exception:
                                        pass
                                return error_result
                            # Short delay before retry — model is non-deterministic
                            await asyncio.sleep(retry_delays[attempt])

                        except asyncio.TimeoutError:
                            logger.warning(f"OCR timeout for page {page_num} (attempt {attempt + 1}/{max_retries})")
                            if attempt == max_retries - 1:
                                logger.error(f"OCR failed for page {page_num} after {max_retries} timeout attempts")

                                # Try Claude Vision as last resort for timeout pages
                                if self._correction_client:
                                    from .ocr_correction import reocr_page_with_vision
                                    logger.info(f"Attempting Claude Vision re-OCR for timed-out page {page_num}")
                                    vision_result = await reocr_page_with_vision(
                                        png_bytes, page_num,
                                        self._correction_client,
                                        self._correction_vision_config,
                                    )
                                    if vision_result:
                                        vision_result["page_num"] = page_num
                                        vision_result["html"] = self._markdown_to_html(vision_result["markdown"])
                                        if on_page_done:
                                            try:
                                                await on_page_done(book_id, vision_result)
                                            except Exception:
                                                pass
                                        return vision_result

                                # Vision also failed or not available
                                pages_failed += 1
                                error_result = {
                                    "page_num": page_num,
                                    "markdown": f"[Page {page_num}: OCR timeout]",
                                    "html": f'<p class="pdf-empty-page">[Page {page_num}: OCR timeout]</p>',
                                    "word_count": 0,
                                    "input_tokens": 0,
                                    "output_tokens": 0,
                                    "latency_ms": 0,
                                    "error": "timeout",
                                }
                                if on_page_done:
                                    try:
                                        await on_page_done(book_id, error_result)
                                    except Exception:
                                        pass
                                return error_result
                            await asyncio.sleep(retry_delays[attempt])

                        except Exception as e:
                            error_str = str(e)

                            # Adaptive concurrency on 429
                            if "429" in error_str or "rate_limit" in error_str.lower():
                                consecutive_successes = 0
                                old_concurrent = current_concurrent
                                current_concurrent = max(1, current_concurrent // 2)
                                logger.warning(
                                    f"Rate limit on page {page_num}, "
                                    f"concurrency {old_concurrent} -> {current_concurrent} "
                                    f"(attempt {attempt + 1}/{max_retries})"
                                )
                                if attempt == max_retries - 1:
                                    pages_failed += 1
                                    return {
                                        "page_num": page_num,
                                        "markdown": f"[Page {page_num}: Rate limit exceeded]",
                                        "html": f'<p class="pdf-empty-page">[Page {page_num}: Rate limit exceeded]</p>',
                                        "word_count": 0,
                                        "input_tokens": 0,
                                        "output_tokens": 0,
                                        "latency_ms": 0,
                                        "error": "rate_limit",
                                    }
                                await asyncio.sleep(30)  # Long wait on 429
                            else:
                                logger.error(f"OCR error for page {page_num}: {e}")
                                pages_failed += 1
                                return {
                                    "page_num": page_num,
                                    "markdown": f"[Page {page_num}: OCR error]",
                                    "html": f'<p class="pdf-empty-page">[Page {page_num}: OCR error]</p>',
                                    "word_count": 0,
                                    "input_tokens": 0,
                                    "output_tokens": 0,
                                    "latency_ms": 0,
                                    "error": str(e),
                                }

                    # Should not reach here
                    pages_failed += 1
                    return {
                        "page_num": page_num,
                        "markdown": f"[Page {page_num}: Unknown error]",
                        "html": f'<p class="pdf-empty-page">[Page {page_num}: Unknown error]</p>',
                        "word_count": 0,
                        "input_tokens": 0,
                        "output_tokens": 0,
                        "latency_ms": 0,
                        "error": "unknown",
                    }

            # Run batch with gather
            tasks = [process_page(pn) for pn in batch]
            batch_results = await asyncio.gather(*tasks, return_exceptions=True)

            for i, result in enumerate(batch_results):
                if isinstance(result, Exception):
                    pn = batch[i]
                    logger.error(f"Exception processing page {pn}: {result}")
                    pages_failed += 1
                    page_results.append({
                        "page_num": pn,
                        "markdown": f"[Page {pn}: Processing exception]",
                        "html": f'<p class="pdf-empty-page">[Page {pn}: Processing exception]</p>',
                        "word_count": 0,
                        "input_tokens": 0,
                        "output_tokens": 0,
                        "latency_ms": 0,
                        "error": str(result),
                    })
                else:
                    page_results.append(result)

        doc.close()

        elapsed = time.time() - start_time
        logger.info(
            f"Batch OCR completed for book {book_id}: "
            f"{len(pages_to_process)} pages in {elapsed:.2f}s, "
            f"{pages_failed} failed"
        )

        return {
            "success": True,
            "page_results": page_results,
            "total_pages": total_pages,
            "pages_processed": len(pages_to_process),
            "pages_failed": pages_failed,
            "processing_time_seconds": elapsed,
        }

    # ── TOC extraction from OCR results ──────────────────────────────

    def extract_toc_from_pages(self, page_results: List[Dict[str, Any]]) -> List[Dict[str, Any]]:
        """
        Extract table of contents from OCR markdown by detecting heading patterns.

        Scans each page's markdown for markdown headings (#, ##, etc.) and
        structural patterns (Chapter N:, Part N:, numbered sections).

        Markdown headings take precedence over regex pattern matches.

        Returns:
            List of dicts: [{title, page, level}]
        """
        toc: List[Dict[str, Any]] = []
        seen_titles: set = set()

        # Regex patterns for structural headings (lower priority)
        chapter_re = re.compile(r'^(?:Chapter|CHAPTER)\s+(\d+)\s*[:\.\-–—]\s*(.+)', re.IGNORECASE)
        part_re = re.compile(r'^(?:Part|PART)\s+(\w+)\s*[:\.\-–—]\s*(.+)', re.IGNORECASE)
        numbered_section_re = re.compile(r'^(\d+(?:\.\d+)*)\s+([A-Z].{2,})')

        for page_result in page_results:
            if page_result.get("error"):
                continue

            page_num = page_result["page_num"]
            markdown = page_result.get("markdown", "")
            if not markdown:
                continue

            for line in markdown.split('\n'):
                line = line.strip()
                if not line:
                    continue

                title = None
                level = None

                # Priority 1: Markdown headings
                if line.startswith('#### '):
                    title = line[5:].strip()
                    level = 4
                elif line.startswith('### '):
                    title = line[4:].strip()
                    level = 3
                elif line.startswith('## '):
                    title = line[3:].strip()
                    level = 2
                elif line.startswith('# '):
                    title = line[2:].strip()
                    level = 1
                else:
                    # Priority 2: Structural patterns (require title-case or ALL-CAPS)
                    m = chapter_re.match(line)
                    if m:
                        title = f"Chapter {m.group(1)}: {m.group(2).strip()}"
                        level = 1
                    else:
                        m = part_re.match(line)
                        if m:
                            title = f"Part {m.group(1)}: {m.group(2).strip()}"
                            level = 1
                        else:
                            m = numbered_section_re.match(line)
                            if m:
                                section_num = m.group(1)
                                section_title = m.group(2).strip()
                                # Determine level from section depth
                                depth = section_num.count('.') + 2
                                title = f"{section_num} {section_title}"
                                level = min(depth, 4)

                if title and title not in seen_titles:
                    # Skip very short or likely false-positive titles
                    if len(title) < 3:
                        continue
                    seen_titles.add(title)
                    toc.append({
                        "title": title,
                        "page": page_num,
                        "level": level,
                    })

        logger.info(f"TOC extracted: {len(toc)} entries from {len(page_results)} pages")
        return toc

    # ── Legacy method (deprecated) ───────────────────────────────────

    async def convert_pdf_to_html(
        self,
        pdf_path: str,
        book_id: int,
        max_concurrent: int = 5,
        status_callback: Optional[callable] = None
    ) -> Dict[str, Any]:
        """
        DEPRECATED: Use convert_pdf_batch() instead.

        Convert entire PDF to HTML via OCR with rate limiting.
        Kept for backwards compatibility.
        """
        logger.warning(
            "convert_pdf_to_html is deprecated — use convert_pdf_batch() "
            "for resume-aware, per-page persistent conversion"
        )

        if not self.client:
            raise ValueError("OCR service not configured - NOVITA_API_KEY missing")

        start_time = time.time()
        logger.info(f"Starting OCR conversion for book {book_id}: {pdf_path}")

        import fitz
        doc = fitz.open(pdf_path)
        total_pages = len(doc)
        logger.info(f"PDF has {total_pages} pages")

        if status_callback:
            status_callback(0, total_pages)

        pages_done = 0
        semaphore = asyncio.Semaphore(max_concurrent)

        async def process_page(page_num: int):
            async with semaphore:
                page = doc[page_num - 1]
                pixmap = page.get_pixmap(dpi=300)
                png_bytes = pixmap.tobytes("png")
                del pixmap

                max_retries = 3
                retry_delays = [2, 4, 8]

                for attempt in range(max_retries):
                    try:
                        result = await asyncio.wait_for(
                            self.convert_page_to_html(png_bytes, page_num),
                            timeout=90.0
                        )
                        await asyncio.sleep(0.2)
                        nonlocal pages_done
                        pages_done += 1
                        if status_callback:
                            status_callback(pages_done, total_pages)
                        return result

                    except asyncio.TimeoutError:
                        logger.warning(f"OCR timeout for page {page_num} (attempt {attempt + 1}/{max_retries})")
                        if attempt == max_retries - 1:
                            return {
                                "page_num": page_num,
                                "markdown": f"[Page {page_num}: OCR timeout]",
                                "html": f'<p class="pdf-empty-page">[Page {page_num}: OCR timeout]</p>',
                                "word_count": 0,
                                "error": "timeout",
                            }
                        await asyncio.sleep(retry_delays[attempt])

                    except Exception as e:
                        error_str = str(e)
                        if "429" in error_str or "rate_limit" in error_str.lower():
                            if attempt == max_retries - 1:
                                return {
                                    "page_num": page_num,
                                    "markdown": f"[Page {page_num}: Rate limit exceeded]",
                                    "html": f'<p class="pdf-empty-page">[Page {page_num}: Rate limit exceeded]</p>',
                                    "word_count": 0,
                                    "error": "rate_limit",
                                }
                            await asyncio.sleep(retry_delays[attempt])
                        else:
                            return {
                                "page_num": page_num,
                                "markdown": f"[Page {page_num}: OCR error]",
                                "html": f'<p class="pdf-empty-page">[Page {page_num}: OCR error]</p>',
                                "word_count": 0,
                                "error": str(e),
                            }

                return {
                    "page_num": page_num,
                    "markdown": f"[Page {page_num}: Unknown error]",
                    "html": f'<p class="pdf-empty-page">[Page {page_num}: Unknown error]</p>',
                    "word_count": 0,
                    "error": "unknown",
                }

        tasks = [process_page(i + 1) for i in range(total_pages)]
        page_results = await asyncio.gather(*tasks, return_exceptions=True)

        processed_results = []
        for i, result in enumerate(page_results):
            if isinstance(result, Exception):
                logger.error(f"Exception processing page {i + 1}: {result}")
                processed_results.append({
                    "page_num": i + 1,
                    "markdown": f"[Page {i + 1}: Processing exception]",
                    "html": f'<p class="pdf-empty-page">[Page {i + 1}: Processing exception]</p>',
                    "word_count": 0,
                    "error": str(result),
                })
            else:
                processed_results.append(result)

        doc.close()

        elapsed = time.time() - start_time
        logger.info(
            f"OCR conversion completed for book {book_id}: "
            f"{total_pages} pages in {elapsed:.2f}s"
        )

        return {
            "success": True,
            "page_results": processed_results,
            "page_count": total_pages,
            "processing_time_seconds": elapsed,
        }

    # ── HTML conversion (untouched) ──────────────────────────────────

    def _markdown_to_html(self, markdown: str) -> str:
        """
        Convert OCR markdown to well-formatted HTML using mistune.

        Handles: headings, paragraphs, bold, italic, code, code blocks,
        tables, blockquotes, ordered/unordered lists, horizontal rules.

        Args:
            markdown: Raw markdown text

        Returns:
            HTML representation
        """
        if not markdown or not markdown.strip():
            return ""

        # Strip any markdown code fences the OCR model may wrap output in
        text = markdown.strip()
        if text.startswith("```markdown"):
            text = text[len("```markdown"):].strip()
        if text.startswith("```"):
            text = text[3:].strip()
        if text.endswith("```"):
            text = text[:-3].strip()

        return mistune.html(text)

    def _process_inline_markdown(self, text: str) -> str:
        """
        Process inline markdown formatting (**bold**, *italic*, etc.).

        Args:
            text: Text line with inline markdown

        Returns:
            Text with HTML tags
        """
        # Bold: **text** -> <strong>text</strong>
        text = re.sub(r'\*\*(.+?)\*\*', r'<strong>\1</strong>', text)

        # Italic: *text* -> <em>text</em>
        text = re.sub(r'\*(.+?)\*', r'<em>\1</em>', text)

        # Code: `text` -> <code>text</code>
        text = re.sub(r'`(.+?)`', r'<code>\1</code>', text)

        return text
