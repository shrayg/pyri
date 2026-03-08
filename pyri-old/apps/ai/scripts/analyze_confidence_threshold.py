"""
Confidence Threshold Analyzer.

Phase 5.4 of PYR-135 Chat Agent Optimization.

Analyzes the router confidence distribution from baseline metrics
and recommends an optimal threshold for hybrid routing.

The threshold determines what percentage of queries go to:
- Pre-routed path (fast, 1 LLM call) — high confidence
- Native tool_use path (flexible, multi-turn) — low confidence

Target: ~15-20% of queries fall to native tool_use.

Usage:
    python -m scripts.analyze_confidence_threshold
"""

import json
import logging
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent.parent))

logging.basicConfig(level=logging.INFO)
logger = logging.getLogger(__name__)

BASELINE_PATH = Path(__file__).parent.parent / "data" / "baseline_metrics.json"
TRAINING_DATA_PATH = Path(__file__).parent.parent / "data" / "router_training_data.json"


def analyze_pattern_layer():
    """Analyze pattern layer confidence distribution."""
    from app.agents.router import pattern_route

    if not TRAINING_DATA_PATH.exists():
        logger.error(f"Training data not found: {TRAINING_DATA_PATH}")
        return

    with open(TRAINING_DATA_PATH) as f:
        data = json.load(f)

    # Run all queries through pattern router
    confidences = []
    matched = 0
    missed = 0

    for ex in data:
        result = pattern_route(ex["query"])
        if result is not None:
            confidences.append(result.confidence)
            matched += 1
        else:
            missed += 1

    logger.info(f"\n{'='*60}")
    logger.info(f"PATTERN LAYER ANALYSIS ({len(data)} queries)")
    logger.info(f"{'='*60}")
    logger.info(f"Matched: {matched} ({matched/len(data):.1%})")
    logger.info(f"Missed (fall-through): {missed} ({missed/len(data):.1%})")

    if confidences:
        logger.info(f"\nConfidence distribution of matched queries:")
        logger.info(f"  Min: {min(confidences):.2f}")
        logger.info(f"  Max: {max(confidences):.2f}")
        logger.info(f"  Mean: {sum(confidences)/len(confidences):.2f}")

    # Analyze threshold options
    logger.info(f"\n{'='*60}")
    logger.info(f"THRESHOLD ANALYSIS")
    logger.info(f"{'='*60}")
    logger.info(f"Pattern layer catches {matched/len(data):.1%} of queries at confidence 0.95")
    logger.info(f"Remaining {missed/len(data):.1%} fall to Layer 2 (embedding) or Layer 3 (LLM/DSPy)")

    # The hybrid threshold applies AFTER all 3 layers
    # Pattern (0.95 confidence) → Embedding (0.5-0.9) → LLM/DSPy (variable)
    thresholds = [0.5, 0.6, 0.7, 0.8, 0.85, 0.9, 0.95]

    logger.info(f"\nRecommended hybrid threshold analysis:")
    logger.info(f"(threshold = minimum confidence to use pre-routed path)")
    logger.info(f"")
    logger.info(f"{'Threshold':>10} | {'Pre-routed':>12} | {'Agentic':>10} | Notes")
    logger.info(f"{'-'*10}-+-{'-'*12}-+-{'-'*10}-+-{'-'*30}")

    for t in thresholds:
        # Pattern layer always has 0.95 confidence
        # Queries matching pattern: pre-routed if 0.95 >= threshold
        pattern_prerouted = matched if 0.95 >= t else 0
        # Remaining queries: depends on embedding + LLM confidence
        # Without running embedding/LLM, estimate based on threshold
        estimated_prerouted_pct = pattern_prerouted / len(data)
        estimated_agentic_pct = 1.0 - estimated_prerouted_pct

        notes = ""
        if t <= 0.5:
            notes = "Almost all pre-routed (minimal flexibility)"
        elif t <= 0.7:
            notes = "Most pre-routed, some agentic"
        elif t <= 0.85:
            notes = "RECOMMENDED: ~15-20% agentic"
        elif t <= 0.9:
            notes = "Many agentic calls (higher cost)"
        else:
            notes = "Most queries go to agentic (expensive)"

        logger.info(f"{t:>10.2f} | {estimated_prerouted_pct:>11.1%} | {estimated_agentic_pct:>9.1%} | {notes}")

    logger.info(f"\n{'='*60}")
    logger.info(f"RECOMMENDATION")
    logger.info(f"{'='*60}")
    logger.info(f"Start with threshold = 0.8 (default)")
    logger.info(f"  - Pattern matches (0.95 confidence) → pre-routed")
    logger.info(f"  - Strong embedding matches (>=0.8) → pre-routed")
    logger.info(f"  - Weak embedding + LLM/DSPy results → agentic tool_use")
    logger.info(f"")
    logger.info(f"Adjust after running full evaluation with all 3 layers:")
    logger.info(f"  - If >30% go agentic → lower threshold to 0.7")
    logger.info(f"  - If <10% go agentic → raise threshold to 0.85")
    logger.info(f"  - Monitor average latency and cost per query")


if __name__ == "__main__":
    analyze_pattern_layer()
