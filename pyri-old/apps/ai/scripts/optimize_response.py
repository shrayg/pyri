"""
Response Generator Optimization via BootstrapFewShot.

Phase 4.3 of PYR-135 Chat Agent Optimization.

Optimizes the ResponseGenerator DSPy module using human-rated
response quality examples. Uses LLM-as-judge for automated scoring.

Usage:
    python -m scripts.optimize_response [--data-path PATH] [--output-path PATH]

Requires:
    - Dataset B (response_quality_data.json) with rated examples
    - ANTHROPIC_API_KEY environment variable
    - OPENAI_API_KEY environment variable
"""

import json
import logging
import os
import sys
from pathlib import Path

# Add project root to path
sys.path.insert(0, str(Path(__file__).parent.parent))

import dspy

from app.agents.dspy_router import ResponseGenerator
from app.config import config

logging.basicConfig(level=logging.INFO)
logger = logging.getLogger(__name__)

# Paths
DEFAULT_DATA_PATH = Path(__file__).parent.parent / "data" / "response_quality_data.json"
DEFAULT_OUTPUT_PATH = Path(__file__).parent.parent / "data" / "optimized_response.json"


def load_dataset(data_path: Path) -> list:
    """Load and validate response quality dataset."""
    if not data_path.exists():
        logger.error(f"Dataset not found: {data_path}")
        logger.info("Dataset B must be generated first. See Phase 3.2 of the optimization plan.")
        logger.info("Required format: [{query, tool_results, expected_response, quality_scores}, ...]")
        sys.exit(1)

    with open(data_path) as f:
        data = json.load(f)

    logger.info(f"Loaded {len(data)} response quality examples")

    # Filter to high-quality examples only (quality >= 0.8)
    good_examples = [
        ex for ex in data
        if ex.get("quality_scores", {}).get("overall", 0) >= 0.8
        or ex.get("quality", "good") == "good"
    ]

    logger.info(f"Filtered to {len(good_examples)} high-quality examples")
    return good_examples


def create_dspy_examples(data: list) -> list:
    """Convert dataset to DSPy Example objects."""
    examples = []
    for item in data:
        ex = dspy.Example(
            query=item["query"],
            tool_results=item.get("tool_results", ""),
            user_background=item.get("user_background", ""),
            response=item.get("expected_response", item.get("response", ""))
        ).with_inputs("query", "tool_results", "user_background")
        examples.append(ex)
    return examples


def response_quality_metric(example, prediction, trace=None):
    """
    LLM-as-judge metric for response quality.

    Scores on three dimensions:
    1. Relevance: Does it answer the question using tool results?
    2. Socratic quality: Does it promote deeper thinking?
    3. Helpfulness: Would the user learn something?

    Returns average score (0.0-1.0).
    """
    judge_prompt = f"""Rate this reading companion response on three dimensions (0-10 each):

Question: {example.query}
Context provided: {example.tool_results[:500]}
Response: {prediction.response[:1000]}

Rate:
1. RELEVANCE (0-10): Does it answer the question using the provided context?
2. SOCRATIC (0-10): Does it promote deeper thinking, not just regurgitate?
3. HELPFULNESS (0-10): Would the user learn something valuable?

Output ONLY three numbers separated by commas, e.g.: 8,7,9"""

    try:
        judge = dspy.Predict("prompt -> scores")
        result = judge(prompt=judge_prompt)
        scores = [float(s.strip()) / 10.0 for s in result.scores.split(",")[:3]]
        return sum(scores) / len(scores) >= 0.7
    except Exception:
        # Fallback: check response is non-empty and reasonable length
        return len(prediction.response) > 50 and len(prediction.response) < 5000


def optimize(data_path: Path = DEFAULT_DATA_PATH, output_path: Path = DEFAULT_OUTPUT_PATH):
    """Run BootstrapFewShot optimization on ResponseGenerator."""

    # Configure DSPy with Anthropic
    lm = dspy.LM(
        model=f"anthropic/{config.chat_response.model}",
        api_key=config.anthropic_api_key,
        max_tokens=config.chat_response.max_tokens,
        temperature=config.chat_response.temperature,
    )
    dspy.configure(lm=lm)

    # Load data
    data = load_dataset(data_path)
    examples = create_dspy_examples(data)

    if len(examples) < 10:
        logger.error(f"Need at least 10 examples, got {len(examples)}")
        sys.exit(1)

    logger.info(f"Optimizing ResponseGenerator with {len(examples)} examples")

    # Create module
    module = dspy.ChainOfThought(ResponseGenerator)

    # Optimize with BootstrapFewShot
    optimizer = dspy.BootstrapFewShot(
        metric=response_quality_metric,
        max_bootstrapped_demos=4,
        max_labeled_demos=8,
    )

    optimized = optimizer.compile(module, trainset=examples)

    # Save optimized program
    output_path.parent.mkdir(parents=True, exist_ok=True)
    optimized.save(str(output_path))
    logger.info(f"Optimized response generator saved to {output_path}")

    # Run quick evaluation
    logger.info("Running evaluation on training set...")
    correct = 0
    for ex in examples[:20]:  # Quick eval on first 20
        try:
            pred = optimized(
                query=ex.query,
                tool_results=ex.tool_results,
                user_background=ex.user_background,
            )
            if response_quality_metric(ex, pred):
                correct += 1
        except Exception as e:
            logger.warning(f"Eval failed: {e}")

    eval_count = min(20, len(examples))
    logger.info(f"Evaluation: {correct}/{eval_count} ({correct/eval_count:.1%}) passed quality threshold")


if __name__ == "__main__":
    import argparse
    parser = argparse.ArgumentParser(description="Optimize ResponseGenerator with BootstrapFewShot")
    parser.add_argument("--data-path", type=Path, default=DEFAULT_DATA_PATH)
    parser.add_argument("--output-path", type=Path, default=DEFAULT_OUTPUT_PATH)
    args = parser.parse_args()

    optimize(data_path=args.data_path, output_path=args.output_path)
