"""
Journey 2: Evaluation Harness

Automated evaluation runner that converts behavior spec into testable automation.
Runs against test_examples.json and reports pass/fail rates.

Usage:
    pytest eval/journey2/eval_harness.py -v
    python eval/journey2/eval_harness.py  # Direct run

Dependencies:
    - docs/behavior-spec/journey2/behavior-spec.md
    - docs/behavior-spec/journey2/scoring-rubric.md
    - pyri_2025/prompts/journey2/baseline/*.prompt.ts
"""

import json
import os
from pathlib import Path
from typing import Dict, List, Any, Optional
from dataclasses import dataclass, asdict
import pytest

from metrics import (
    evaluate_response,
    evaluate_batch,
    EvalResult,
    MetricResult,
    length_check,
    no_lecturing_check,
    context_connection_check,
    intervention_match_check
)


# =============================================================================
# TEST DATA LOADING
# =============================================================================

def get_test_examples_path() -> Path:
    """Get the path to test_examples.json."""
    return Path(__file__).parent / "test_examples.json"


def load_test_examples() -> Dict[str, Any]:
    """Load test examples from JSON file."""
    path = get_test_examples_path()
    with open(path, 'r', encoding='utf-8') as f:
        return json.load(f)


def get_test_cases() -> List[Dict[str, Any]]:
    """Get all test cases from test_examples.json."""
    data = load_test_examples()
    return data.get('test_cases', [])


# =============================================================================
# EVALUATION RUNNER
# =============================================================================

@dataclass
class TestCaseResult:
    """Result for a single test case."""
    test_id: str
    test_name: str
    eval_result: EvalResult
    response_tested: str
    expected_interventions: List[str]


def evaluate_example_response(test_case: Dict[str, Any]) -> TestCaseResult:
    """
    Evaluate the example good response from a test case.

    Args:
        test_case: Test case dictionary from test_examples.json

    Returns:
        TestCaseResult with evaluation details
    """
    example = test_case.get('example_good_response', {})
    context = test_case.get('context', {})
    trigger = test_case.get('trigger', {})

    response = example.get('content', '')
    intervention_type = example.get('intervention_type', 'acknowledge')

    result = evaluate_response(
        response=response,
        intervention_type=intervention_type,
        trigger_type=trigger.get('type', 'highlight'),
        trigger_signal=trigger.get('signal'),
        user_input=trigger.get('content'),
        lattice_node_names=context.get('lattice_node_names'),
        conversation_history=context.get('conversation_history'),
        chapter_concepts=context.get('chapter_concepts'),
        user_objective=context.get('user_objective')
    )

    expected = test_case.get('expected_response', {})
    expected_interventions = expected.get('intervention_types', [])

    return TestCaseResult(
        test_id=test_case.get('id', 'unknown'),
        test_name=test_case.get('name', 'Unnamed'),
        eval_result=result,
        response_tested=response,
        expected_interventions=expected_interventions
    )


def run_all_evaluations() -> Dict[str, Any]:
    """
    Run evaluations on all test cases.

    Returns:
        Dictionary with summary and individual results
    """
    test_cases = get_test_cases()
    results = []

    for case in test_cases:
        result = evaluate_example_response(case)
        results.append(result)

    # Calculate summary
    passed = sum(1 for r in results if r.eval_result.overall_pass)
    total = len(results)

    # Calculate per-metric pass rates
    metric_pass_rates = {}
    for metric_name in ['length', 'no_lecturing', 'context_connection', 'intervention_match']:
        metric_passed = sum(
            1 for r in results
            if r.eval_result.metrics.get(metric_name, MetricResult(False, metric_name)).passed
        )
        metric_pass_rates[metric_name] = metric_passed / total if total > 0 else 0.0

    return {
        'summary': {
            'total': total,
            'passed': passed,
            'failed': total - passed,
            'pass_rate': passed / total if total > 0 else 0.0,
            'metric_pass_rates': metric_pass_rates
        },
        'results': results,
        'meets_phase0_threshold': (passed / total if total > 0 else 0.0) >= 0.70
    }


# =============================================================================
# PYTEST TESTS
# =============================================================================

class TestEvalMetrics:
    """Test individual metric functions."""

    def test_length_check_pass_short(self):
        """Short responses should pass."""
        result = length_check("This is a test. It has two sentences.")
        assert result.passed
        assert result.value == 2

    def test_length_check_pass_four_sentences(self):
        """4 sentences should pass."""
        result = length_check("One. Two. Three. Four.")
        assert result.passed
        assert result.value == 4

    def test_length_check_pass_five_sentences(self):
        """5 sentences should pass (at limit)."""
        result = length_check("One. Two. Three. Four. Five.")
        assert result.passed
        assert result.value == 5

    def test_length_check_fail_six_sentences(self):
        """6 sentences should fail."""
        result = length_check("One. Two. Three. Four. Five. Six.")
        assert not result.passed
        assert result.value == 6

    def test_no_lecturing_pass_conversational(self):
        """Conversational responses should pass."""
        result = no_lecturing_check(
            "Good catch — valence is fundamental here. How do you think it relates to evolution?"
        )
        assert result.passed

    def test_no_lecturing_fail_definition(self):
        """Responses with definition patterns should fail (unless user asked)."""
        result = no_lecturing_check(
            "Valence is defined as the intrinsic attractiveness or aversiveness of an event.",
            user_input="What do you think about this?"  # User didn't ask for definition
        )
        assert not result.passed

    def test_no_lecturing_pass_definition_when_asked(self):
        """Definition is OK if user asked for it."""
        result = no_lecturing_check(
            "Valence is defined as the approach/avoid signal in organisms.",
            user_input="What is valence?"
        )
        assert result.passed

    def test_context_connection_pass_lattice_ref(self):
        """Response referencing Lattice node should pass."""
        result = context_connection_check(
            "This connects to your understanding of evolution as optimizer.",
            lattice_node_names=["Evolution as Optimizer"],
            chapter_concepts=["valence"]
        )
        assert result.passed

    def test_context_connection_pass_history_ref(self):
        """Response referencing history should pass."""
        result = context_connection_check(
            "As you mentioned earlier, this relates to approach behavior.",
            lattice_node_names=[],
            chapter_concepts=["valence"]
        )
        assert result.passed

    def test_context_connection_pass_chapter_ref(self):
        """Response referencing chapter concept should pass."""
        result = context_connection_check(
            "This valence concept is fundamental to the chapter.",
            lattice_node_names=[],
            chapter_concepts=["valence", "steering"]
        )
        assert result.passed

    def test_context_connection_fail_generic(self):
        """Generic response with no context should fail."""
        result = context_connection_check(
            "That's an interesting point to consider.",
            lattice_node_names=["Evolution"],
            chapter_concepts=["valence"]
        )
        assert not result.passed

    def test_intervention_match_highlight_acknowledge(self):
        """Acknowledge is valid for simple highlight."""
        result = intervention_match_check("acknowledge", "highlight", "simple")
        assert result.passed

    def test_intervention_match_highlight_probe(self):
        """Probe is valid for simple highlight."""
        result = intervention_match_check("probe", "highlight", "simple")
        assert result.passed

    def test_intervention_match_hunch_crystallize(self):
        """Crystallize is valid for tentative comment."""
        result = intervention_match_check("crystallize_hunch", "comment", "tentative")
        assert result.passed

    def test_intervention_match_fail_wrong_type(self):
        """Wrong intervention type should fail."""
        result = intervention_match_check("list_compression", "comment", "tentative")
        assert not result.passed


class TestEvalHarness:
    """Test the evaluation harness on example responses."""

    def test_load_test_examples(self):
        """Test examples should load successfully."""
        data = load_test_examples()
        assert 'test_cases' in data
        assert len(data['test_cases']) >= 10  # Per spec, should have 10+ examples

    def test_all_test_cases_have_required_fields(self):
        """All test cases should have required fields."""
        test_cases = get_test_cases()
        required_fields = ['id', 'name', 'trigger', 'context', 'example_good_response']

        for case in test_cases:
            for field in required_fields:
                assert field in case, f"Test case {case.get('id')} missing field: {field}"

    def test_example_responses_meet_threshold(self):
        """Example good responses should achieve >70% pass rate."""
        results = run_all_evaluations()

        summary = results['summary']
        pass_rate = summary['pass_rate']

        # Print detailed results for debugging
        print(f"\n{'='*60}")
        print(f"EVAL RESULTS SUMMARY")
        print(f"{'='*60}")
        print(f"Total: {summary['total']}")
        print(f"Passed: {summary['passed']}")
        print(f"Failed: {summary['failed']}")
        print(f"Pass Rate: {pass_rate:.1%}")
        print(f"\nMetric Pass Rates:")
        for metric, rate in summary['metric_pass_rates'].items():
            print(f"  {metric}: {rate:.1%}")
        print(f"{'='*60}")

        # Show failures
        for r in results['results']:
            if not r.eval_result.overall_pass:
                print(f"\nFAILED: {r.test_id} - {r.test_name}")
                print(f"  Score: {r.eval_result.score}")
                print(f"  Failures: {r.eval_result.failure_reasons}")

        assert pass_rate >= 0.70, f"Pass rate {pass_rate:.1%} below 70% threshold"


# Parametrized tests for each scenario
@pytest.fixture
def test_cases():
    return get_test_cases()


@pytest.mark.parametrize("case_index", range(12))  # 12 test cases
def test_individual_scenario(case_index):
    """Test each scenario individually."""
    test_cases = get_test_cases()
    if case_index >= len(test_cases):
        pytest.skip(f"Test case index {case_index} out of range")

    case = test_cases[case_index]
    result = evaluate_example_response(case)

    # Report details
    print(f"\n{case['name']}")
    print(f"  Response: {result.response_tested[:100]}...")
    print(f"  Score: {result.eval_result.score}")

    if not result.eval_result.overall_pass:
        print(f"  Failures: {result.eval_result.failure_reasons}")

    # Don't assert pass here - we just want visibility
    # The threshold test above checks overall pass rate


# =============================================================================
# DIRECT EXECUTION
# =============================================================================

def print_evaluation_report():
    """Print a detailed evaluation report."""
    results = run_all_evaluations()
    summary = results['summary']

    print("\n" + "=" * 70)
    print("JOURNEY 2 EVAL HARNESS REPORT")
    print("=" * 70)

    print(f"\nOVERALL RESULTS")
    print("-" * 40)
    print(f"Total Test Cases: {summary['total']}")
    print(f"Passed: {summary['passed']}")
    print(f"Failed: {summary['failed']}")
    print(f"Pass Rate: {summary['pass_rate']:.1%}")
    print(f"Meets Phase 0 Threshold (≥70%): {'YES' if results['meets_phase0_threshold'] else 'NO'}")

    print(f"\nPER-METRIC PASS RATES")
    print("-" * 40)
    for metric, rate in summary['metric_pass_rates'].items():
        status = "PASS" if rate >= 0.80 else "WARN" if rate >= 0.70 else "FAIL"
        print(f"  {metric:25s}: {rate:5.1%} [{status}]")

    print(f"\nINDIVIDUAL TEST RESULTS")
    print("-" * 40)
    for r in results['results']:
        status = "PASS" if r.eval_result.overall_pass else "FAIL"
        print(f"  [{status}] {r.test_id}")
        if not r.eval_result.overall_pass:
            for reason in r.eval_result.failure_reasons:
                print(f"        - {reason}")

    print("\n" + "=" * 70)


if __name__ == "__main__":
    print_evaluation_report()
