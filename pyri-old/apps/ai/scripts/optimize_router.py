"""
Router Optimization via MIPROv2.

Phase 4.2 of PYR-135 Chat Agent Optimization.

Optimizes the QueryClassifier DSPy module using MIPROv2 (medium mode)
with 250 router classification examples.

DSPy auto-splits 20/80 train/val (50 train, 200 val) per MIPROv2 convention.

Usage:
    python -m scripts.optimize_router [--data-path PATH] [--output-path PATH]

Requires:
    - Dataset A (router_training_data.json) with 250 examples
    - ANTHROPIC_API_KEY environment variable
"""

import json
import logging
import os
import sys
from pathlib import Path

# Add project root to path
sys.path.insert(0, str(Path(__file__).parent.parent))

import dspy

from app.agents.dspy_router import QueryClassifier, parse_tools_output
from app.config import config

logging.basicConfig(level=logging.INFO)
logger = logging.getLogger(__name__)

# Paths
DEFAULT_DATA_PATH = Path(__file__).parent.parent / "data" / "router_training_data.json"
DEFAULT_OUTPUT_PATH = Path(__file__).parent.parent / "data" / "optimized_router.json"
METRICS_OUTPUT_PATH = Path(__file__).parent.parent / "data" / "dspy_metrics.json"


def normalize_tools_label(label: str) -> str:
    """Normalize a tools label by sorting tool names alphabetically.

    Ensures 'vector_search, lattice_search' and 'lattice_search, vector_search'
    are treated as the same class.
    """
    if not label or label == "none":
        return "none"
    tools = sorted(t.strip() for t in label.split(","))
    return ", ".join(tools)


def load_dataset(data_path: Path) -> list:
    """Load and validate router training dataset."""
    if not data_path.exists():
        logger.error(f"Dataset not found: {data_path}")
        sys.exit(1)

    with open(data_path) as f:
        data = json.load(f)

    logger.info(f"Loaded {len(data)} router training examples")
    return data


def create_dspy_examples(data: list) -> list:
    """Convert dataset to DSPy Example objects."""
    examples = []
    for item in data:
        # Convert expected_tools list to comma-separated string
        tools = item["expected_tools"]
        if isinstance(tools, list):
            tools_str = ", ".join(tools) if tools else "none"
        else:
            tools_str = str(tools) if tools else "none"

        ex = dspy.Example(
            query=item["query"],
            tools=tools_str,
            reasoning=item.get("reasoning", ""),
            confidence=1.0,  # Training data is high-confidence
        ).with_inputs("query")
        examples.append(ex)
    return examples


def tool_match_accuracy(example, prediction, trace=None):
    """
    Exact match metric for tool selection.

    Compares predicted tools (as set) against expected tools (as set).
    Returns True if sets match exactly.
    """
    # Parse expected tools
    expected = set()
    if hasattr(example, "tools"):
        if example.tools and example.tools != "none":
            expected = set(t.strip() for t in example.tools.split(","))

    # Parse predicted tools
    predicted_str = prediction.tools if hasattr(prediction, "tools") else ""
    predicted = set(parse_tools_output(predicted_str))

    return predicted == expected


# Class weights: inverse frequency relative to target of 50 examples per class.
# After balanced dataset expansion, all weights become 1.0.
# Before expansion, minority classes get higher weight to incentivize MIPROv2
# to not ignore them during optimization.
CLASS_WEIGHTS = {
    "lattice_search": 1.0,
    "lattice_search, vector_search": 1.0,
    "lattice_search, vector_search, web_search": 1.0,
    "lattice_search, web_search": 1.0,
    "none": 1.0,
    "vector_search": 1.0,
    "vector_search, web_search": 1.0,
    "web_search": 1.0,
}


def class_weighted_metric(example, prediction, trace=None):
    """
    Per-example metric weighted by inverse class frequency.

    MIPROv2 calls this per-example with signature (example, prediction, trace).
    By returning higher scores for minority classes, the optimizer is
    incentivized to not ignore them during optimization.

    Returns 0.0 for incorrect predictions, weight for correct ones.
    """
    # Parse expected tools
    expected = set()
    if hasattr(example, "tools"):
        if example.tools and example.tools != "none":
            expected = set(t.strip() for t in example.tools.split(","))

    # Parse predicted tools
    predicted_str = prediction.tools if hasattr(prediction, "tools") else ""
    predicted = set(parse_tools_output(predicted_str))

    is_correct = predicted == expected

    if not is_correct:
        return 0.0

    # Weight by inverse class frequency (normalize label for consistent lookup)
    class_label = normalize_tools_label(example.tools if hasattr(example, "tools") else "none")
    weight = CLASS_WEIGHTS.get(class_label, 1.0)
    return weight


def compute_macro_f1(eval_results):
    """
    Compute macro-F1 from a list of (expected_label, predicted_label) tuples.

    NOT compatible with MIPROv2 (batch metric). Use ONLY in the evaluation
    loop after optimization for reporting purposes.

    Returns: (macro_f1, per_class_f1_dict)
    """
    from collections import defaultdict

    f1_stats = defaultdict(lambda: {"tp": 0, "fp": 0, "fn": 0})

    for expected_label, predicted_label in eval_results:
        if expected_label == predicted_label:
            f1_stats[expected_label]["tp"] += 1
        else:
            f1_stats[expected_label]["fn"] += 1
            f1_stats[predicted_label]["fp"] += 1

    per_class_f1 = {}
    f1_scores = []
    for class_label, stats in f1_stats.items():
        tp = stats["tp"]
        fp = stats["fp"]
        fn = stats["fn"]

        precision = tp / (tp + fp) if (tp + fp) > 0 else 0.0
        recall = tp / (tp + fn) if (tp + fn) > 0 else 0.0
        f1 = 2 * precision * recall / (precision + recall) if (precision + recall) > 0 else 0.0

        per_class_f1[class_label] = {
            "precision": round(precision, 4),
            "recall": round(recall, 4),
            "f1": round(f1, 4),
            "support": tp + fn,
        }
        f1_scores.append(f1)

    macro_f1 = sum(f1_scores) / len(f1_scores) if f1_scores else 0.0
    return round(macro_f1, 4), per_class_f1


COMPARISON_OUTPUT_PATH = Path(__file__).parent.parent / "data" / "performance_comparison.md"


def generate_comparison_report(baseline_path: Path, current_path: Path):
    """
    Generate a before-and-after performance comparison report.

    Reads baseline and current metrics, produces a formatted markdown table
    saved to data/performance_comparison.md.
    """
    with open(baseline_path) as f:
        baseline = json.load(f)
    with open(current_path) as f:
        current = json.load(f)

    b = baseline["dspy_router"]
    c = current["dspy_router"]

    lines = [
        "# DSPy Router Optimization: Before vs After",
        "",
        f"**Date**: {__import__('datetime').datetime.now().strftime('%Y-%m-%d %H:%M')}",
        f"**Model**: {c.get('model', 'unknown')}",
        f"**Optimizer**: {c.get('optimizer', 'unknown')} ({c.get('mode', 'unknown')})",
        "",
        "## Summary",
        "",
        "| Metric | Before | After | Delta | % Change |",
        "|--------|--------|-------|-------|----------|",
    ]

    # Overall accuracy
    b_acc = b.get("accuracy", 0)
    c_acc = c.get("accuracy", 0)
    delta_acc = c_acc - b_acc
    pct_acc = (delta_acc / b_acc * 100) if b_acc > 0 else 0
    lines.append(f"| Overall Accuracy | {b_acc:.1%} | {c_acc:.1%} | {delta_acc:+.1%} | {pct_acc:+.1f}% |")

    # Macro-F1
    b_f1 = b.get("macro_f1", 0)
    c_f1 = c.get("macro_f1", 0)
    delta_f1 = c_f1 - b_f1
    pct_f1 = (delta_f1 / b_f1 * 100) if b_f1 > 0 else 0
    lines.append(f"| Macro-F1 | {b_f1:.4f} | {c_f1:.4f} | {delta_f1:+.4f} | {pct_f1:+.1f}% |")

    # Per-class comparison
    lines.extend([
        "",
        "## Per-Category Comparison",
        "",
        "| Category | Before Acc | After Acc | Delta | Before F1 | After F1 | Delta |",
        "|----------|-----------|-----------|-------|-----------|----------|-------|",
    ])

    # Normalize baseline class labels (sort tool names within each label)
    b_per_class = {}
    for k, v in b.get("per_class", {}).items():
        normalized = ", ".join(sorted(t.strip() for t in k.split(","))) if k != "none" else "none"
        if normalized in b_per_class:
            # Merge duplicate normalized keys
            b_per_class[normalized] = {
                "correct": b_per_class[normalized].get("correct", 0) + v.get("correct", 0),
                "total": b_per_class[normalized].get("total", 0) + v.get("total", 0),
                "accuracy": 0,  # Recompute below
                "f1": max(b_per_class[normalized].get("f1", 0), v.get("f1", 0)),
                "precision": max(b_per_class[normalized].get("precision", 0), v.get("precision", 0)),
                "recall": max(b_per_class[normalized].get("recall", 0), v.get("recall", 0)),
            }
            t = b_per_class[normalized]["total"]
            b_per_class[normalized]["accuracy"] = b_per_class[normalized]["correct"] / t if t else 0
        else:
            b_per_class[normalized] = dict(v)

    all_classes = sorted(set(list(b_per_class.keys()) + list(c.get("per_class", {}).keys())))
    for cls in all_classes:
        b_cls = b_per_class.get(cls, {})
        c_cls = c.get("per_class", {}).get(cls, {})

        b_cls_acc = b_cls.get("accuracy", 0)
        c_cls_acc = c_cls.get("accuracy", 0)
        delta_cls_acc = c_cls_acc - b_cls_acc

        b_cls_f1 = b_cls.get("f1", 0)
        c_cls_f1 = c_cls.get("f1", 0)
        delta_cls_f1 = c_cls_f1 - b_cls_f1

        lines.append(
            f"| {cls} | {b_cls_acc:.1%} | {c_cls_acc:.1%} | {delta_cls_acc:+.1%} | "
            f"{b_cls_f1:.4f} | {c_cls_f1:.4f} | {delta_cls_f1:+.4f} |"
        )

    # Dataset info
    lines.extend([
        "",
        "## Dataset",
        "",
        "| Metric | Before | After |",
        "|--------|--------|-------|",
        f"| Total examples (val) | {b.get('total', 'N/A')} | {c.get('total', 'N/A')} |",
        f"| Correct predictions | {b.get('correct', 'N/A')} | {c.get('correct', 'N/A')} |",
        "",
        "## Configuration Changes",
        "",
        "- max_tokens: 256 → 1024 (optimization only)",
        "- Metric: accuracy → class-weighted accuracy",
        "- Dataset: imbalanced → balanced (50/class)",
        "- Data shuffling: added (seed=42)",
        "",
    ])

    report = "\n".join(lines)

    COMPARISON_OUTPUT_PATH.parent.mkdir(parents=True, exist_ok=True)
    with open(COMPARISON_OUTPUT_PATH, "w") as f:
        f.write(report)
    logger.info(f"Comparison report saved to {COMPARISON_OUTPUT_PATH}")


def optimize(data_path: Path = DEFAULT_DATA_PATH, output_path: Path = DEFAULT_OUTPUT_PATH):
    """Run MIPROv2 optimization on QueryClassifier."""

    # Configure DSPy with Anthropic (Haiku for routing - fast + cheap)
    lm = dspy.LM(
        model=f"anthropic/{config.chat_routing.model}",
        api_key=config.anthropic_api_key,
        max_tokens=1024,  # Higher limit for MIPROv2 meta-prompting (production uses 256 via config)
        temperature=config.chat_routing.temperature,
    )
    dspy.configure(lm=lm)

    # Load data
    data = load_dataset(data_path)
    examples = create_dspy_examples(data)

    # Shuffle before splitting to avoid category clustering
    import random
    random.seed(42)  # Reproducible split
    random.shuffle(examples)

    # MIPROv2 uses 20/80 train/val split (inverted from normal ML)
    split_idx = len(examples) // 5  # 20% for training
    trainset = examples[:split_idx]
    valset = examples[split_idx:]

    logger.info(f"Split: {len(trainset)} train, {len(valset)} val (20/80 per MIPROv2)")

    # Create module
    module = dspy.ChainOfThought(QueryClassifier)

    # Optimize with MIPROv2
    optimizer = dspy.MIPROv2(
        metric=class_weighted_metric,
        auto="medium",  # Medium mode: good for 200+ examples
    )

    optimized = optimizer.compile(
        module,
        trainset=trainset,
        valset=valset,
    )

    # Save optimized program
    output_path.parent.mkdir(parents=True, exist_ok=True)
    optimized.save(str(output_path))
    logger.info(f"Optimized router saved to {output_path}")

    # Evaluate on validation set
    logger.info("Running evaluation on validation set...")
    correct = 0
    per_class = {}
    eval_results = []  # For macro-F1 computation

    for ex in valset:
        try:
            pred = optimized(query=ex.query)
            is_correct = tool_match_accuracy(ex, pred)
            if is_correct:
                correct += 1

            # Track per-class accuracy (normalize label ordering)
            cls = normalize_tools_label(ex.tools)
            if cls not in per_class:
                per_class[cls] = {"correct": 0, "total": 0}
            per_class[cls]["total"] += 1
            if is_correct:
                per_class[cls]["correct"] += 1

            # Track for macro-F1 (both labels normalized for consistent comparison)
            expected_label = cls  # Already normalized above
            predicted_str = pred.tools if hasattr(pred, "tools") else ""
            predicted_tools = parse_tools_output(predicted_str)
            predicted_label = ", ".join(sorted(predicted_tools)) if predicted_tools else "none"
            eval_results.append((expected_label, predicted_label))

        except Exception as e:
            logger.warning(f"Eval failed for '{ex.query[:50]}': {e}")

    accuracy = correct / len(valset) if valset else 0
    logger.info(f"Validation accuracy: {correct}/{len(valset)} ({accuracy:.1%})")

    # Compute macro-F1
    macro_f1, per_class_f1 = compute_macro_f1(eval_results)
    logger.info(f"Macro-F1: {macro_f1:.4f}")

    for cls, stats in per_class.items():
        cls_acc = stats["correct"] / stats["total"] if stats["total"] else 0
        f1_info = per_class_f1.get(cls, {})
        logger.info(
            f"  {cls}: {stats['correct']}/{stats['total']} ({cls_acc:.1%})"
            f" | F1={f1_info.get('f1', 0):.4f}"
            f" P={f1_info.get('precision', 0):.4f}"
            f" R={f1_info.get('recall', 0):.4f}"
        )

    # Save metrics
    metrics = {
        "dspy_router": {
            "total": len(valset),
            "correct": correct,
            "accuracy": accuracy,
            "macro_f1": macro_f1,
            "per_class": {
                cls: {
                    "correct": stats["correct"],
                    "total": stats["total"],
                    "accuracy": stats["correct"] / stats["total"] if stats["total"] else 0,
                    "f1": per_class_f1.get(cls, {}).get("f1", 0.0),
                    "precision": per_class_f1.get(cls, {}).get("precision", 0.0),
                    "recall": per_class_f1.get(cls, {}).get("recall", 0.0),
                }
                for cls, stats in per_class.items()
            },
            "optimizer": "MIPROv2",
            "mode": "medium",
            "model": config.chat_routing.model,
        }
    }

    METRICS_OUTPUT_PATH.parent.mkdir(parents=True, exist_ok=True)
    with open(METRICS_OUTPUT_PATH, "w") as f:
        json.dump(metrics, f, indent=2)
    logger.info(f"Metrics saved to {METRICS_OUTPUT_PATH}")

    # Generate comparison report if baseline exists
    baseline_path = METRICS_OUTPUT_PATH.parent / "dspy_metrics_baseline.json"
    if baseline_path.exists():
        generate_comparison_report(baseline_path, METRICS_OUTPUT_PATH)


if __name__ == "__main__":
    import argparse
    parser = argparse.ArgumentParser(description="Optimize QueryClassifier with MIPROv2")
    parser.add_argument("--data-path", type=Path, default=DEFAULT_DATA_PATH)
    parser.add_argument("--output-path", type=Path, default=DEFAULT_OUTPUT_PATH)
    args = parser.parse_args()

    optimize(data_path=args.data_path, output_path=args.output_path)
