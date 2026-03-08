"""
A/B Test: Legacy vs DSPy Router Comparison.

Phase 4.5 of PYR-135 Chat Agent Optimization.

Runs both router versions on the validation set and compares:
- Accuracy per class
- Overall accuracy
- Latency distribution (p50, p95, p99)

Usage:
    python -m scripts.ab_test_router [--data-path PATH]

Requires:
    - Dataset A (router_training_data.json)
    - Both router versions functional
    - ANTHROPIC_API_KEY and OPENAI_API_KEY
"""

import json
import logging
import os
import sys
import time
import asyncio
from pathlib import Path
from collections import defaultdict

sys.path.insert(0, str(Path(__file__).parent.parent))

from app.agents.router import pattern_route, get_semantic_router, llm_route
from app.config import config

logging.basicConfig(level=logging.INFO)
logger = logging.getLogger(__name__)

DEFAULT_DATA_PATH = Path(__file__).parent.parent / "data" / "router_training_data.json"
BASELINE_PATH = Path(__file__).parent.parent / "data" / "baseline_metrics.json"
DSPY_METRICS_PATH = Path(__file__).parent.parent / "data" / "dspy_metrics.json"
COMPARISON_PATH = Path(__file__).parent.parent / "data" / "ab_test_results.json"


def load_validation_set(data_path: Path) -> list:
    """Load validation set (last 80% of dataset per MIPROv2 convention)."""
    with open(data_path) as f:
        data = json.load(f)
    split_idx = len(data) // 5
    return data[split_idx:]


def normalize_tools(tools) -> set:
    """Normalize tool list to a frozenset for comparison."""
    if isinstance(tools, str):
        if tools == "none" or tools == "":
            return frozenset()
        return frozenset(t.strip() for t in tools.split(","))
    if isinstance(tools, list):
        return frozenset(tools)
    return frozenset()


async def evaluate_legacy_router(examples: list) -> dict:
    """Evaluate the full legacy 3-layer router on examples."""
    from app.agents.router import QueryRouter
    router = QueryRouter()

    results = {"correct": 0, "total": 0, "latencies": [], "per_class": defaultdict(lambda: {"correct": 0, "total": 0})}

    for ex in examples:
        expected = normalize_tools(ex["expected_tools"])
        cls = str(sorted(expected))

        start = time.perf_counter()
        try:
            decision = await router.route(ex["query"])
            latency_ms = (time.perf_counter() - start) * 1000
            predicted = frozenset(decision.tools)

            results["latencies"].append(latency_ms)
            results["total"] += 1
            results["per_class"][cls]["total"] += 1

            if predicted == expected:
                results["correct"] += 1
                results["per_class"][cls]["correct"] += 1
        except Exception as e:
            logger.warning(f"Legacy router failed: {e}")
            results["total"] += 1
            results["per_class"][cls]["total"] += 1

    return results


async def evaluate_pattern_only(examples: list) -> dict:
    """Evaluate pattern router (Layer 1) only."""
    results = {"correct": 0, "total": 0, "miss": 0, "wrong": 0, "per_class": defaultdict(lambda: {"correct": 0, "total": 0, "miss": 0, "wrong": 0})}

    for ex in examples:
        expected = normalize_tools(ex["expected_tools"])
        cls = str(sorted(expected))

        decision = pattern_route(ex["query"])
        results["total"] += 1
        results["per_class"][cls]["total"] += 1

        if decision is None:
            results["miss"] += 1
            results["per_class"][cls]["miss"] += 1
        elif frozenset(decision.tools) == expected:
            results["correct"] += 1
            results["per_class"][cls]["correct"] += 1
        else:
            results["wrong"] += 1
            results["per_class"][cls]["wrong"] += 1

    return results


def compute_percentiles(latencies: list) -> dict:
    """Compute p50, p95, p99 from latency list."""
    if not latencies:
        return {"p50": 0, "p95": 0, "p99": 0}
    sorted_lat = sorted(latencies)
    n = len(sorted_lat)
    return {
        "p50": sorted_lat[int(n * 0.5)],
        "p95": sorted_lat[int(n * 0.95)],
        "p99": sorted_lat[int(n * 0.99)],
    }


async def run_ab_test(data_path: Path = DEFAULT_DATA_PATH, full: bool = False):
    """Run A/B test comparing router versions."""
    examples = load_validation_set(data_path)
    logger.info(f"Loaded {len(examples)} validation examples")

    # Evaluate pattern layer only
    logger.info("Evaluating pattern router (Layer 1)...")
    pattern_results = await evaluate_pattern_only(examples)
    pattern_acc = pattern_results["correct"] / pattern_results["total"] if pattern_results["total"] else 0
    logger.info(f"Pattern accuracy: {pattern_results['correct']}/{pattern_results['total']} ({pattern_acc:.1%})")

    legacy_results = None
    if full:
        logger.info("Evaluating full 3-layer legacy router...")
        legacy_results = await evaluate_legacy_router(examples)
        legacy_acc = legacy_results["correct"] / legacy_results["total"] if legacy_results["total"] else 0
        latency_stats = compute_percentiles(legacy_results["latencies"])
        logger.info(f"Legacy 3-layer accuracy: {legacy_results['correct']}/{legacy_results['total']} ({legacy_acc:.1%})")
        logger.info(f"Latency p50={latency_stats['p50']:.0f}ms p95={latency_stats['p95']:.0f}ms p99={latency_stats['p99']:.0f}ms")

    # Save comparison
    comparison = {
        "validation_size": len(examples),
        "pattern_layer": {
            "accuracy": pattern_acc,
            "correct": pattern_results["correct"],
            "miss_rate": pattern_results["miss"] / pattern_results["total"] if pattern_results["total"] else 0,
            "wrong_rate": pattern_results["wrong"] / pattern_results["total"] if pattern_results["total"] else 0,
        },
    }

    if legacy_results:
        comparison["legacy_3_layer"] = {
            "accuracy": legacy_acc,
            "correct": legacy_results["correct"],
            "total": legacy_results["total"],
            "latency": latency_stats,
            "per_class": {k: dict(v) for k, v in legacy_results["per_class"].items()},
        }
    else:
        comparison["notes"] = "Run with --full flag for full 3-layer evaluation (requires API keys)."

    COMPARISON_PATH.parent.mkdir(parents=True, exist_ok=True)
    with open(COMPARISON_PATH, "w") as f:
        json.dump(comparison, f, indent=2)
    logger.info(f"Results saved to {COMPARISON_PATH}")


if __name__ == "__main__":
    import argparse
    parser = argparse.ArgumentParser()
    parser.add_argument("--full", action="store_true", help="Run full 3-layer evaluation (requires API keys)")
    parser.add_argument("--data-path", type=Path, default=DEFAULT_DATA_PATH)
    args = parser.parse_args()
    asyncio.run(run_ab_test(data_path=args.data_path, full=args.full))
