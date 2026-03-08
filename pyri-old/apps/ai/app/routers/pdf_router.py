"""
PDF to HTML conversion router — Redis-backed, resumable, per-page persistent.

Provides endpoints for converting PDF documents to HTML using Novita OCR API.
All job state is stored in Redis via OcrJobManager (survives container restarts).
Long-running conversions run as asyncio.Tasks (not FastAPI BackgroundTasks).
"""

import asyncio
import os
import time
import tempfile
from typing import Dict, Any

import httpx
from fastapi import APIRouter, HTTPException, Request
from pydantic import BaseModel

from ..config import config
from ..services.ocr_service import OcrService
from ..services.ocr_job_manager import OcrJobManager
from ..posthog_analytics import posthog_analytics
from ..core.logging_config import get_logger

logger = get_logger(__name__)
router = APIRouter(prefix="/pdf", tags=["pdf"])

# In-memory tracking of running asyncio.Tasks (this process only).
# Redis handles persistent state; this dict just tracks live tasks.
_active_tasks: Dict[int, asyncio.Task] = {}

ocr_service = OcrService()


class ConvertRequest(BaseModel):
    """Request to convert a PDF to HTML."""
    book_id: int
    user_id: int = 1  # For PostHog tracking


def _get_job_manager(request: Request) -> OcrJobManager:
    """Get OcrJobManager from app.state.redis_client."""
    redis_client = getattr(request.app.state, "redis_client", None)
    if redis_client is None:
        raise HTTPException(status_code=503, detail="Redis not available")
    return OcrJobManager(redis_client)


def _task_done_callback(book_id: int, task: asyncio.Task):
    """Remove task from active dict when it finishes."""
    _active_tasks.pop(book_id, None)
    if task.cancelled():
        logger.info(f"OCR task cancelled for book {book_id}")
    elif task.exception():
        logger.error(f"OCR task failed for book {book_id}: {task.exception()}")
    else:
        logger.info(f"OCR task completed for book {book_id}")


async def _run_conversion_job(
    book_id: int,
    user_id: int,
    job_mgr: OcrJobManager,
):
    """
    Core conversion job: fetch PDF, run batch OCR, persist per-page, send TOC.

    This runs as an asyncio.Task, not a BackgroundTask.
    """
    web_url = os.getenv("WEB_SERVICE_URL", "http://web:80")
    auth_headers = {
        "Authorization": "Bearer test-jwt-token-for-puppeteer",
        "User-Agent": "Puppeteer",
        "Content-Type": "application/json",
    }
    start_time = time.time()

    try:
        # 1. Fetch PDF from web service
        async with httpx.AsyncClient(timeout=120.0) as client:
            resp = await client.get(
                f"{web_url}/api/reading-interface---?action=serve_pdf&book_id={book_id}",
                headers=auth_headers,
            )
            if resp.status_code != 200:
                raise Exception(f"Failed to fetch PDF: HTTP {resp.status_code}")
            pdf_bytes = resp.content

        # 2. Save to temp file
        with tempfile.NamedTemporaryFile(suffix=".pdf", delete=False) as f:
            f.write(pdf_bytes)
            pdf_path = f.name

        try:
            # 3. Determine total pages and create/resume job
            import fitz
            doc = fitz.open(pdf_path)
            total_pages = len(doc)
            doc.close()

            job_mgr.create_job(book_id, total_pages)

            # 4. Get pending pages (resume-aware)
            pages_to_process = job_mgr.get_pending_pages(book_id, total_pages)
            if not pages_to_process:
                logger.info(f"All {total_pages} pages already done for book {book_id}")
                job_mgr.set_status(book_id, "complete")
                # Notify PHP of completion
                async with httpx.AsyncClient(timeout=30.0) as client:
                    await client.post(
                        f"{web_url}/api/reading-interface---?action=update_pdf_status",
                        json={"book_id": book_id, "status": "complete", "pages": []},
                        headers=auth_headers,
                    )
                return

            logger.info(f"Processing {len(pages_to_process)}/{total_pages} pages for book {book_id}")

            # 5. Define per-page callback for incremental persistence + PostHog
            async def on_page_done(bid: int, page_result: dict):
                page_num = page_result["page_num"]
                input_tokens = page_result.get("input_tokens", 0)
                output_tokens = page_result.get("output_tokens", 0)
                latency_ms = page_result.get("latency_ms", 0)

                # Estimate cost for this page
                cost_usd = posthog_analytics._estimate_cost(
                    config.novita_ocr_model, input_tokens, output_tokens
                )

                # Update Redis
                if page_result.get("error"):
                    job_mgr.mark_page_failed(bid, page_num, page_result["error"])
                else:
                    job_mgr.mark_page_done(
                        bid, page_num,
                        input_tokens=input_tokens,
                        output_tokens=output_tokens,
                        cost_usd=cost_usd,
                    )

                # POST single page to PHP (with retry)
                if not page_result.get("error"):
                    page_payload = {
                        "book_id": bid,
                        "status": "processing",
                        "pages": [page_result],
                    }
                    for attempt in range(3):
                        try:
                            async with httpx.AsyncClient(timeout=15.0) as client:
                                php_resp = await client.post(
                                    f"{web_url}/api/reading-interface---?action=update_pdf_status",
                                    json=page_payload,
                                    headers=auth_headers,
                                )
                                if php_resp.status_code == 200:
                                    break
                                logger.warning(
                                    f"PHP POST for page {page_num} returned {php_resp.status_code} "
                                    f"(attempt {attempt + 1}/3)"
                                )
                        except Exception as e:
                            logger.warning(f"PHP POST failed for page {page_num} (attempt {attempt + 1}/3): {e}")
                        if attempt < 2:
                            await asyncio.sleep(2)

                # PostHog per-page event
                posthog_analytics.capture_llm_generation(
                    task_name="ocr_page_conversion",
                    provider="novita",
                    model=config.novita_ocr_model,
                    input_tokens=input_tokens,
                    output_tokens=output_tokens,
                    latency_ms=latency_ms,
                    success=not page_result.get("error"),
                    user_id=str(user_id),
                    error_message=page_result.get("error"),
                )

            # 6. Run batch OCR
            result = await ocr_service.convert_pdf_batch(
                pdf_path,
                book_id,
                pages_to_process=pages_to_process,
                on_page_done=on_page_done,
            )

            # 7. Extract TOC from all completed pages
            all_page_results = result["page_results"]
            toc = ocr_service.extract_toc_from_pages(all_page_results)

            # 8. Notify PHP: complete + TOC
            completion_payload: dict = {
                "book_id": book_id,
                "status": "complete",
                "pages": [],  # All pages already sent incrementally
            }
            if toc:
                completion_payload["table_of_contents"] = toc

            async with httpx.AsyncClient(timeout=30.0) as client:
                await client.post(
                    f"{web_url}/api/reading-interface---?action=update_pdf_status",
                    json=completion_payload,
                    headers=auth_headers,
                )

            # 9. Update Redis status
            job_mgr.set_status(book_id, "complete")

            # 10. PostHog summary event
            job_status = job_mgr.get_status(book_id)
            elapsed = time.time() - start_time
            posthog_analytics.capture_module_event(
                module_name="pdf_ocr_conversion",
                user_id=str(user_id),
                success=True,
                properties={
                    "book_id": book_id,
                    "total_pages": total_pages,
                    "pages_processed": result["pages_processed"],
                    "pages_failed": result["pages_failed"],
                    "total_input_tokens": job_status.get("total_input_tokens", 0) if job_status else 0,
                    "total_output_tokens": job_status.get("total_output_tokens", 0) if job_status else 0,
                    "total_cost_usd": job_status.get("total_cost_usd", 0.0) if job_status else 0.0,
                    "processing_time_seconds": round(elapsed, 2),
                    "toc_entries": len(toc),
                },
            )

        finally:
            try:
                os.unlink(pdf_path)
            except OSError:
                pass

    except asyncio.CancelledError:
        logger.info(f"OCR conversion cancelled for book {book_id}")
        job_mgr.set_status(book_id, "cancelled")
        raise

    except Exception as e:
        logger.error(f"PDF conversion failed for book {book_id}: {e}")
        job_mgr.set_status(book_id, "failed", error=str(e))

        # Notify PHP of failure
        try:
            async with httpx.AsyncClient(timeout=10.0) as client:
                await client.post(
                    f"{web_url}/api/reading-interface---?action=update_pdf_status",
                    json={"book_id": book_id, "status": "failed", "pages": []},
                    headers=auth_headers,
                )
        except Exception:
            pass


# ── Endpoints ────────────────────────────────────────────────────────


@router.post("/convert-to-html")
async def convert_to_html(request: Request, body: ConvertRequest):
    """
    Trigger PDF to HTML conversion. Runs as asyncio.Task.

    Resume logic:
    - Redis 'processing' + active task -> already_processing
    - Redis 'processing' + NO active task (container restarted) -> resume
    - Redis 'complete' -> already_complete
    - Otherwise -> start new job
    """
    if not ocr_service.client:
        raise HTTPException(status_code=400, detail="Novita API key not configured")

    job_mgr = _get_job_manager(request)
    book_id = body.book_id
    user_id = body.user_id

    # Check existing state
    status = job_mgr.get_status(book_id)

    if status:
        current_status = status.get("status")

        if current_status == "complete":
            return {"success": True, "status": "already_complete"}

        if current_status == "processing":
            if book_id in _active_tasks and not _active_tasks[book_id].done():
                return {"success": True, "status": "already_processing"}

            # Container restarted — resume
            logger.info(f"Resuming OCR job for book {book_id} (container restart detected)")
            task = asyncio.create_task(
                _run_conversion_job(book_id, user_id, job_mgr)
            )
            task.add_done_callback(lambda t: _task_done_callback(book_id, t))
            _active_tasks[book_id] = task
            return {
                "success": True,
                "status": "resuming",
                "pages_done": status.get("pages_done", 0),
                "total_pages": status.get("total_pages", 0),
            }

    # Start new job
    task = asyncio.create_task(
        _run_conversion_job(book_id, user_id, job_mgr)
    )
    task.add_done_callback(lambda t: _task_done_callback(book_id, t))
    _active_tasks[book_id] = task

    return {"success": True, "status": "processing"}


@router.get("/convert-status/{book_id}")
async def get_convert_status(request: Request, book_id: int):
    """
    Check conversion status from Redis (survives container restart).

    Returns:
        - status, pages_done, total_pages, total_cost_usd, error
    """
    job_mgr = _get_job_manager(request)
    status = job_mgr.get_status(book_id)
    if not status:
        return {"status": "not_found"}
    return status


@router.delete("/convert-cancel/{book_id}")
async def cancel_conversion(request: Request, book_id: int):
    """
    Cancel a running OCR conversion.

    Cancels the asyncio.Task if running. Sets Redis status to 'cancelled'.
    Preserves completed pages in Redis (can resume later).
    """
    job_mgr = _get_job_manager(request)

    # Cancel asyncio task if running
    task = _active_tasks.get(book_id)
    if task and not task.done():
        task.cancel()
        logger.info(f"Cancelling OCR task for book {book_id}")

    # Update Redis
    status = job_mgr.get_status(book_id)
    if status:
        job_mgr.set_status(book_id, "cancelled")
        return {
            "success": True,
            "status": "cancelled",
            "pages_done": status.get("pages_done", 0),
            "total_pages": status.get("total_pages", 0),
        }

    return {"success": True, "status": "not_found"}
