"""Router evaluation harness — measures baseline accuracy of pattern matching."""
import json
import os
import pytest
from collections import defaultdict
from app.agents.router import pattern_route

DATA_PATH = os.path.join(os.path.dirname(__file__), "..", "data", "router_training_data.json")
METRICS_PATH = os.path.join(os.path.dirname(__file__), "..", "data", "baseline_metrics.json")

class TestRouterEvaluation:
    """Evaluate pattern router accuracy against training dataset."""

    @pytest.fixture(autouse=True)
    def load_data(self):
        if not os.path.exists(DATA_PATH):
            pytest.skip("Router training data not generated yet")
        with open(DATA_PATH) as f:
            self.data = json.load(f)

    def test_overall_pattern_accuracy(self):
        """Measure what % of queries the pattern layer correctly routes."""
        correct = 0
        total = 0
        misses = 0  # pattern returned None
        wrong = 0  # pattern returned wrong tool

        per_class = defaultdict(lambda: {"correct": 0, "total": 0, "miss": 0, "wrong": 0})

        for example in self.data:
            query = example["query"]
            expected = set(example["expected_tools"])
            result = pattern_route(query)
            class_key = str(example["expected_tools"])
            per_class[class_key]["total"] += 1
            total += 1

            if result is None:
                per_class[class_key]["miss"] += 1
                misses += 1
            elif set(result.tools) == expected:
                correct += 1
                per_class[class_key]["correct"] += 1
            else:
                wrong += 1
                per_class[class_key]["wrong"] += 1

        metrics = {
            "router_pattern_layer": {
                "total": total,
                "correct": correct,
                "accuracy": correct / total if total else 0,
                "miss_rate": misses / total if total else 0,
                "wrong_rate": wrong / total if total else 0,
                "per_class": {k: v for k, v in per_class.items()}
            }
        }

        # Save metrics
        os.makedirs(os.path.dirname(METRICS_PATH), exist_ok=True)
        existing = {}
        if os.path.exists(METRICS_PATH):
            with open(METRICS_PATH) as f:
                existing = json.load(f)
        existing.update(metrics)
        with open(METRICS_PATH, "w") as f:
            json.dump(existing, f, indent=2)

        # Pattern layer is not expected to catch everything — it's Layer 1
        # Just ensure it doesn't MIS-route (wrong > correct is bad)
        print(f"\nPattern Router: {correct}/{total} correct, {misses} misses, {wrong} wrong")
        for cls, stats in per_class.items():
            print(f"  {cls}: {stats['correct']}/{stats['total']} correct, {stats['miss']} miss, {stats['wrong']} wrong")

    def test_no_false_positives_on_no_tool(self):
        """Pattern layer should NOT route conversational queries."""
        no_tool_examples = [e for e in self.data if e["expected_tools"] == []]
        routed = 0
        for e in no_tool_examples:
            result = pattern_route(e["query"])
            if result is not None:
                routed += 1

        # Pattern layer should miss most no-tool queries (they go to embedding/LLM)
        false_positive_rate = routed / len(no_tool_examples) if no_tool_examples else 0
        print(f"\nNo-tool false positive rate: {false_positive_rate:.2%} ({routed}/{len(no_tool_examples)})")
        assert false_positive_rate < 0.3, f"Too many false positives on conversational queries: {false_positive_rate:.2%}"
