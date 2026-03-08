"""
Novita API rate limit probing test.

Sends OCR requests at increasing concurrency levels to find the
optimal parallelism before 429 rate limits kick in.
"""

import asyncio
import time
import base64
import os
import sys

import fitz
import httpx
from openai import OpenAI

NOVITA_KEY = os.getenv("NOVITA_API_KEY")
if not NOVITA_KEY:
    print("ERROR: No NOVITA_API_KEY set")
    sys.exit(1)

client = OpenAI(
    api_key=NOVITA_KEY,
    base_url="https://api.novita.ai/openai",
    timeout=httpx.Timeout(90.0, connect=10.0),
)


def fetch_pdf(book_id=28):
    """Fetch PDF from web service."""
    import urllib.request
    req = urllib.request.Request(
        f"http://web:80/api/reading-interface---?action=serve_pdf&book_id={book_id}",
        headers={
            "Authorization": "Bearer test-jwt-token-for-puppeteer",
            "User-Agent": "Puppeteer",
        },
    )
    with urllib.request.urlopen(req, timeout=60) as resp:
        return resp.read()


def render_pages(pdf_bytes, n_pages=20):
    """Render first N pages to base64 data URIs."""
    doc = fitz.open(stream=pdf_bytes, filetype="pdf")
    total = len(doc)
    images = []
    for i in range(min(n_pages, total)):
        pix = doc[i].get_pixmap(dpi=300)
        png = pix.tobytes("png")
        b64 = base64.b64encode(png).decode()
        images.append(f"data:image/png;base64,{b64}")
        del pix
    doc.close()
    return images, total


def call_ocr(data_uri, page_num):
    """Synchronous OCR call."""
    try:
        resp = client.chat.completions.create(
            model="deepseek/deepseek-ocr-2",
            messages=[
                {"role": "system", "content": "Convert this PDF page to clean markdown. Output markdown only."},
                {"role": "user", "content": [{"type": "image_url", "image_url": {"url": data_uri}}]},
            ],
            max_tokens=4096,
            temperature=0.1,
        )
        tokens = resp.usage.total_tokens if resp.usage else 0
        return {"page": page_num, "status": "ok", "tokens": tokens}
    except Exception as e:
        err = str(e)
        if "429" in err or "rate" in err.lower():
            return {"page": page_num, "status": "429", "error": err[:200]}
        return {"page": page_num, "status": "error", "error": err[:200]}


async def test_concurrency(page_images, concurrency, pages_to_test):
    """Fire N concurrent OCR requests and measure results."""
    sem = asyncio.Semaphore(concurrency)
    results = []
    start = time.time()

    async def do_page(idx):
        async with sem:
            t0 = time.time()
            result = await asyncio.to_thread(call_ocr, page_images[idx % len(page_images)], idx + 1)
            result["latency_ms"] = int((time.time() - t0) * 1000)
            results.append(result)

    tasks = [do_page(i) for i in range(pages_to_test)]
    await asyncio.gather(*tasks)
    elapsed = time.time() - start

    ok = sum(1 for r in results if r["status"] == "ok")
    rate_limited = sum(1 for r in results if r["status"] == "429")
    errors = sum(1 for r in results if r["status"] == "error")
    avg_lat = sum(r["latency_ms"] for r in results) / len(results) if results else 0

    print(f"\n=== Concurrency {concurrency}, {pages_to_test} pages ===")
    print(f"  OK: {ok}, 429: {rate_limited}, Errors: {errors}")
    print(f"  Total time: {elapsed:.1f}s, Avg latency: {avg_lat:.0f}ms")
    if elapsed > 0 and ok > 0:
        print(f"  Throughput: {ok / elapsed:.2f} pages/sec")

    for r in results:
        if r["status"] != "ok":
            print(f"  Page {r['page']}: {r['status']} - {r.get('error', '')}")

    return rate_limited, ok, elapsed


async def main():
    print("Fetching PDF for book 28...")
    pdf_bytes = fetch_pdf(28)
    print(f"PDF fetched: {len(pdf_bytes):,} bytes")

    print("Rendering pages to base64...")
    page_images, total_pages = render_pages(pdf_bytes, n_pages=20)
    print(f"Rendered {len(page_images)} of {total_pages} pages")

    # Test increasing concurrency levels
    for conc in [5, 10, 15, 20]:
        pages = min(conc, len(page_images))
        rate_limited, ok, elapsed = await test_concurrency(page_images, conc, pages)
        if rate_limited > 0:
            print(f"\n>>> HIT RATE LIMIT at concurrency {conc}! <<<")
            print(f">>> Recommended max concurrency: {conc - 5 if conc > 5 else conc} <<<")
            break
        # Pause between tests to avoid cross-test rate limiting
        print("  Pausing 5s before next test...")
        await asyncio.sleep(5)
    else:
        print(f"\n>>> No rate limits hit up to concurrency 20 <<<")
        print(f">>> You can safely increase max_concurrent beyond 20 <<<")


if __name__ == "__main__":
    asyncio.run(main())
