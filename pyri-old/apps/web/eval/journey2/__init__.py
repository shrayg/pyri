"""
Journey 2 Evaluation Module

Contains automated evaluation harness for Pyri response quality.

Components:
- metrics.py: Deterministic response quality metrics
- eval_harness.py: Automated evaluation runner
- test_examples.json: Structured test cases

Usage:
    pytest pyri_2025/eval/journey2/ -v
    python pyri_2025/eval/journey2/eval_harness.py
"""

from .metrics import (
    evaluate_response,
    evaluate_batch,
    EvalResult,
    MetricResult,
    length_check,
    no_lecturing_check,
    context_connection_check,
    intervention_match_check
)

__all__ = [
    'evaluate_response',
    'evaluate_batch',
    'EvalResult',
    'MetricResult',
    'length_check',
    'no_lecturing_check',
    'context_connection_check',
    'intervention_match_check'
]
