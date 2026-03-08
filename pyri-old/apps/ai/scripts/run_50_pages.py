"""
Run OCR on the first 50 pages of book 28 (Mental Models), then mark complete.

This exercises the full pipeline: batch OCR, per-page persistence,
TOC extraction, and completion notification.
"""

import asyncio
import os
import sys
import time
import tempfile
import urllib.request

# Add app to path
sys.path.insert(0, "/app")

from app.services.ocr_service import OcrService
from app.services.ocr_job_manager import OcrJobManager
from app.posthog_analytics import posthog_analytics
from app.config import config

import redis
import httpx


BOOK_ID = 28
MAX_PAGES = 50
WEB_URL = os.getenv("WEB_SERVICE_URL", "http://web:80")
AUTH_HEADERS = {
    "Authorization": "Bearer test-jwt-token-for-puppeteer",
    "User-Agent": "Puppeteer",
    "Content-Type": "application/json",
}


async def main():
    # Connect Redis
    redis_client = redis.Redis(
        host=os.getenv("REDIS_HOST", "redis-2026-claude"),
        port=int(os.getenv("REDIS_PORT", 6379)),
        db=0,
        decode_responses=True,
        socket_connect_timeout=5,
    )
    redis_client.ping()
    print(f"Redis connected")

    job_mgr = OcrJobManager(redis_client)
    ocr_service = OcrService()

    if not ocr_service.client:
        print("ERROR: Novita API key not configured")
        return

    # 1. Fetch PDF
    print(f"Fetching PDF for book {BOOK_ID}...")
    req = urllib.request.Request(
        f"{WEB_URL}/api/reading-interface---?action=serve_pdf&book_id={BOOK_ID}",
        headers=AUTH_HEADERS,
    )
    with urllib.request.urlopen(req, timeout=120) as resp:
        pdf_bytes = resp.read()
    print(f"PDF fetched: {len(pdf_bytes):,} bytes")

    # Save to temp
    with tempfile.NamedTemporaryFile(suffix=".pdf", delete=False) as f:
        f.write(pdf_bytes)
        pdf_path = f.name

    try:
        # 2. Get total pages
        import fitz
        doc = fitz.open(pdf_path)
        total_pages = len(doc)
        doc.close()
        pages_to_run = min(MAX_PAGES, total_pages)
        print(f"Total pages: {total_pages}, processing first {pages_to_run}")

        # 3. Create job (pretend total is just our subset for clean progress)
        job_mgr.create_job(BOOK_ID, pages_to_run)

        pages_to_process = job_mgr.get_pending_pages(BOOK_ID, pages_to_run)
        print(f"Pending pages: {len(pages_to_process)}")

        # 4. Per-page callback
        async def on_page_done(bid, page_result):
            page_num = page_result["page_num"]
            input_tokens = page_result.get("input_tokens", 0)
            output_tokens = page_result.get("output_tokens", 0)
            cost_usd = posthog_analytics._estimate_cost(
                config.novita_ocr_model, input_tokens, output_tokens
            )

            if page_result.get("error"):
                job_mgr.mark_page_failed(bid, page_num, page_result["error"])
                print(f"  Page {page_num}: FAILED - {page_result['error']}")
            else:
                new_done = job_mgr.mark_page_done(
                    bid, page_num,
                    input_tokens=input_tokens,
                    output_tokens=output_tokens,
                    cost_usd=cost_usd,
                )
                print(f"  Page {page_num}: OK ({page_result.get('word_count', 0)} words, "
                      f"{input_tokens}+{output_tokens} tokens, ${cost_usd:.6f}) "
                      f"[{new_done}/{pages_to_run}]")

            # POST to PHP
            if not page_result.get("error"):
                payload = {"book_id": bid, "status": "processing", "pages": [page_result]}
                for attempt in range(3):
                    try:
                        async with httpx.AsyncClient(timeout=15.0) as client:
                            php_resp = await client.post(
                                f"{WEB_URL}/api/reading-interface---?action=update_pdf_status",
                                json=payload,
                                headers=AUTH_HEADERS,
                            )
                            if php_resp.status_code == 200:
                                break
                    except Exception as e:
                        if attempt == 2:
                            print(f"  WARNING: PHP POST failed for page {page_num}: {e}")
                    await asyncio.sleep(1)

        # 5. Run batch OCR
        start = time.time()
        print(f"\nStarting OCR (concurrency=3, batch_size=10)...")
        result = await ocr_service.convert_pdf_batch(
            pdf_path,
            BOOK_ID,
            pages_to_process=pages_to_process,
            max_concurrent=3,
            on_page_done=on_page_done,
        )
        elapsed = time.time() - start

        print(f"\n=== OCR Complete ===")
        print(f"Pages processed: {result['pages_processed']}")
        print(f"Pages failed: {result['pages_failed']}")
        print(f"Time: {elapsed:.1f}s ({result['pages_processed']/elapsed:.2f} pages/sec)")

        # 6. Extract TOC
        toc = ocr_service.extract_toc_from_pages(result["page_results"])
        print(f"\nTOC entries extracted: {len(toc)}")
        for entry in toc[:10]:
            indent = "  " * (entry.get("level", 1) - 1)
            print(f"  {indent}[p.{entry['page']}] {entry['title']}")
        if len(toc) > 10:
            print(f"  ... and {len(toc) - 10} more")

        # 7. Send completion to PHP with TOC
        completion = {
            "book_id": BOOK_ID,
            "status": "complete",
            "pages": [],
        }
        if toc:
            completion["table_of_contents"] = toc

        async with httpx.AsyncClient(timeout=30.0) as client:
            resp = await client.post(
                f"{WEB_URL}/api/reading-interface---?action=update_pdf_status",
                json=completion,
                headers=AUTH_HEADERS,
            )
            print(f"\nPHP completion status: {resp.status_code}")

        # 8. Update Redis
        job_mgr.set_status(BOOK_ID, "complete")

        # 9. Summary
        status = job_mgr.get_status(BOOK_ID)
        print(f"\n=== Final Status ===")
        print(f"Status: {status['status']}")
        print(f"Pages done: {status['pages_done']}/{status['total_pages']}")
        print(f"Total tokens: {status['total_input_tokens']} in + {status['total_output_tokens']} out")
        print(f"Total cost: ${status['total_cost_usd']:.6f}")

    finally:
        os.unlink(pdf_path)


if __name__ == "__main__":
    asyncio.run(main())
