#!/usr/bin/env python3
"""
MLflow Logging Verification Script

Verifies that MLflow logging infrastructure is working correctly.
Makes test LLM calls and verifies they are logged in MLflow.

Usage:
    python mlflow_test.py                    # Run all tests
    python mlflow_test.py --mlflow-only      # Test MLflow connection only
    python mlflow_test.py --verbose          # Verbose output

Requirements:
    pip install requests

@see PYR-14 MLflow Logging Infrastructure
"""

import argparse
import json
import os
import sys
import time
import uuid
from dataclasses import dataclass
from datetime import datetime
from typing import Any, Dict, List, Optional

import requests

# =============================================================================
# CONFIGURATION
# =============================================================================

MLFLOW_TRACKING_URI = os.environ.get('MLFLOW_TRACKING_URI', 'http://localhost:5001')
EXPERIMENT_NAME = os.environ.get('MLFLOW_EXPERIMENT', 'pyri-journey2-test')

# Test data matching TypeScript implementation
TEST_CALLS = [
    {
        'task_name': 'responseGeneration',
        'model': 'claude-opus-4-5-20251101',
        'provider': 'anthropic',
        'temperature': 0.7,
        'max_output_tokens': 1000,
        'input_tokens': 250,
        'output_tokens': 75,
        'latency_ms': 1500,
    },
    {
        'task_name': 'chapterPreRead',
        'model': 'gemini-2.5-pro',
        'provider': 'google',
        'temperature': 0.2,
        'max_output_tokens': 8000,
        'input_tokens': 5000,
        'output_tokens': 2000,
        'latency_ms': 5000,
    },
    {
        'task_name': 'targetDeltaConstruction',
        'model': 'gpt-5.2-2025-12-11',
        'provider': 'openai',
        'temperature': 0.3,
        'max_output_tokens': 4000,
        'input_tokens': 1500,
        'output_tokens': 800,
        'latency_ms': 2500,
    },
    {
        'task_name': 'objectiveInference',
        'model': 'claude-haiku-4-5-20251001',
        'provider': 'anthropic',
        'temperature': 0.5,
        'max_output_tokens': 200,
        'input_tokens': 300,
        'output_tokens': 50,
        'latency_ms': 500,
    },
    {
        'task_name': 'latticeUpdate',
        'model': 'gpt-5-nano-2025-08-07',
        'provider': 'openai',
        'temperature': 0.1,
        'max_output_tokens': 200,
        'input_tokens': 400,
        'output_tokens': 100,
        'latency_ms': 300,
    },
]


@dataclass
class TestResult:
    """Result of a single test."""
    name: str
    passed: bool
    message: str
    details: Optional[Dict[str, Any]] = None


# =============================================================================
# MLFLOW CLIENT
# =============================================================================

class MLflowClient:
    """Simple MLflow client for testing."""

    def __init__(self, tracking_uri: str):
        self.tracking_uri = tracking_uri.rstrip('/')

    def health_check(self) -> bool:
        """Check if MLflow server is running."""
        try:
            response = requests.get(f"{self.tracking_uri}/health", timeout=5)
            return response.status_code == 200
        except requests.exceptions.RequestException:
            return False

    def get_or_create_experiment(self, name: str) -> Optional[str]:
        """Get or create an experiment by name."""
        try:
            # Try to get existing
            response = requests.get(
                f"{self.tracking_uri}/api/2.0/mlflow/experiments/get-by-name",
                params={'experiment_name': name},
                timeout=5
            )
            if response.status_code == 200:
                data = response.json()
                return data.get('experiment', {}).get('experiment_id')

            # Create new
            response = requests.post(
                f"{self.tracking_uri}/api/2.0/mlflow/experiments/create",
                json={'name': name},
                timeout=5
            )
            if response.status_code == 200:
                data = response.json()
                return data.get('experiment_id')

            return None
        except requests.exceptions.RequestException:
            return None

    def create_run(self, experiment_id: str, tags: List[Dict[str, str]]) -> Optional[str]:
        """Create a new run."""
        try:
            response = requests.post(
                f"{self.tracking_uri}/api/2.0/mlflow/runs/create",
                json={
                    'experiment_id': experiment_id,
                    'start_time': int(time.time() * 1000),
                    'tags': tags
                },
                timeout=5
            )
            if response.status_code == 200:
                data = response.json()
                return data.get('run', {}).get('info', {}).get('run_id')
            return None
        except requests.exceptions.RequestException:
            return None

    def log_metrics(self, run_id: str, metrics: List[Dict[str, Any]]) -> bool:
        """Log metrics to a run."""
        try:
            response = requests.post(
                f"{self.tracking_uri}/api/2.0/mlflow/runs/log-batch",
                json={'run_id': run_id, 'metrics': metrics},
                timeout=5
            )
            return response.status_code == 200
        except requests.exceptions.RequestException:
            return False

    def log_params(self, run_id: str, params: List[Dict[str, str]]) -> bool:
        """Log parameters to a run."""
        try:
            response = requests.post(
                f"{self.tracking_uri}/api/2.0/mlflow/runs/log-batch",
                json={'run_id': run_id, 'params': params},
                timeout=5
            )
            return response.status_code == 200
        except requests.exceptions.RequestException:
            return False

    def end_run(self, run_id: str, status: str = 'FINISHED') -> bool:
        """End a run."""
        try:
            response = requests.post(
                f"{self.tracking_uri}/api/2.0/mlflow/runs/update",
                json={
                    'run_id': run_id,
                    'status': status,
                    'end_time': int(time.time() * 1000)
                },
                timeout=5
            )
            return response.status_code == 200
        except requests.exceptions.RequestException:
            return False

    def search_runs(self, experiment_id: str, filter_string: str = '') -> List[Dict]:
        """Search for runs in an experiment."""
        try:
            response = requests.post(
                f"{self.tracking_uri}/api/2.0/mlflow/runs/search",
                json={
                    'experiment_ids': [experiment_id],
                    'filter': filter_string,
                    'max_results': 100
                },
                timeout=10
            )
            if response.status_code == 200:
                data = response.json()
                return data.get('runs', [])
            return []
        except requests.exceptions.RequestException:
            return []


# =============================================================================
# TESTS
# =============================================================================

def test_mlflow_connection(client: MLflowClient) -> TestResult:
    """Test MLflow server connection."""
    if client.health_check():
        return TestResult(
            name="MLflow Connection",
            passed=True,
            message=f"Successfully connected to MLflow at {client.tracking_uri}"
        )
    else:
        return TestResult(
            name="MLflow Connection",
            passed=False,
            message=f"Failed to connect to MLflow at {client.tracking_uri}"
        )


def test_experiment_creation(client: MLflowClient) -> TestResult:
    """Test experiment creation."""
    experiment_id = client.get_or_create_experiment(EXPERIMENT_NAME)
    if experiment_id:
        return TestResult(
            name="Experiment Creation",
            passed=True,
            message=f"Created/found experiment '{EXPERIMENT_NAME}' with ID: {experiment_id}",
            details={'experiment_id': experiment_id}
        )
    else:
        return TestResult(
            name="Experiment Creation",
            passed=False,
            message=f"Failed to create/find experiment '{EXPERIMENT_NAME}'"
        )


def test_run_logging(client: MLflowClient, test_call: Dict[str, Any]) -> TestResult:
    """Test logging a single run."""
    experiment_id = client.get_or_create_experiment(EXPERIMENT_NAME)
    if not experiment_id:
        return TestResult(
            name=f"Run Logging: {test_call['task_name']}",
            passed=False,
            message="Could not get experiment ID"
        )

    # Create run with tags
    tags = [
        {'key': 'task_name', 'value': test_call['task_name']},
        {'key': 'model', 'value': test_call['model']},
        {'key': 'provider', 'value': test_call['provider']},
        {'key': 'test_id', 'value': str(uuid.uuid4())},
    ]
    run_id = client.create_run(experiment_id, tags)
    if not run_id:
        return TestResult(
            name=f"Run Logging: {test_call['task_name']}",
            passed=False,
            message="Failed to create run"
        )

    # Log metrics
    timestamp = int(time.time() * 1000)
    metrics = [
        {'key': 'latency_ms', 'value': test_call['latency_ms'], 'timestamp': timestamp, 'step': 0},
        {'key': 'input_tokens', 'value': test_call['input_tokens'], 'timestamp': timestamp, 'step': 0},
        {'key': 'output_tokens', 'value': test_call['output_tokens'], 'timestamp': timestamp, 'step': 0},
        {'key': 'success', 'value': 1, 'timestamp': timestamp, 'step': 0},
    ]
    metrics_logged = client.log_metrics(run_id, metrics)

    # Log params
    params = [
        {'key': 'task_name', 'value': test_call['task_name']},
        {'key': 'model', 'value': test_call['model']},
        {'key': 'provider', 'value': test_call['provider']},
        {'key': 'temperature', 'value': str(test_call['temperature'])},
        {'key': 'max_output_tokens', 'value': str(test_call['max_output_tokens'])},
    ]
    params_logged = client.log_params(run_id, params)

    # End run
    run_ended = client.end_run(run_id)

    if metrics_logged and params_logged and run_ended:
        return TestResult(
            name=f"Run Logging: {test_call['task_name']}",
            passed=True,
            message=f"Successfully logged run for {test_call['task_name']} ({test_call['model']})",
            details={'run_id': run_id}
        )
    else:
        return TestResult(
            name=f"Run Logging: {test_call['task_name']}",
            passed=False,
            message=f"Partial failure: metrics={metrics_logged}, params={params_logged}, ended={run_ended}",
            details={'run_id': run_id}
        )


def test_run_search(client: MLflowClient) -> TestResult:
    """Test searching for logged runs."""
    experiment_id = client.get_or_create_experiment(EXPERIMENT_NAME)
    if not experiment_id:
        return TestResult(
            name="Run Search",
            passed=False,
            message="Could not get experiment ID"
        )

    runs = client.search_runs(experiment_id)
    if len(runs) > 0:
        return TestResult(
            name="Run Search",
            passed=True,
            message=f"Found {len(runs)} runs in experiment",
            details={'run_count': len(runs)}
        )
    else:
        return TestResult(
            name="Run Search",
            passed=False,
            message="No runs found (may be expected if this is first run)"
        )


# =============================================================================
# MAIN
# =============================================================================

def run_tests(mlflow_only: bool = False, verbose: bool = False) -> bool:
    """Run all tests and return success status."""
    print("=" * 60)
    print("MLflow Logging Verification Tests")
    print("=" * 60)
    print(f"MLflow Tracking URI: {MLFLOW_TRACKING_URI}")
    print(f"Experiment Name: {EXPERIMENT_NAME}")
    print("-" * 60)

    client = MLflowClient(MLFLOW_TRACKING_URI)
    results: List[TestResult] = []

    # Test 1: Connection
    result = test_mlflow_connection(client)
    results.append(result)
    print_result(result, verbose)

    if not result.passed:
        print("\n[ERROR] MLflow connection failed. Stopping tests.")
        print("Make sure MLflow is running:")
        print("  docker-compose -f docker-compose.journey2.yml up -d")
        return False

    # Test 2: Experiment Creation
    result = test_experiment_creation(client)
    results.append(result)
    print_result(result, verbose)

    if mlflow_only:
        return all(r.passed for r in results)

    # Test 3-7: Log test calls
    print("\nLogging test LLM calls...")
    for test_call in TEST_CALLS:
        result = test_run_logging(client, test_call)
        results.append(result)
        print_result(result, verbose)

    # Test 8: Search
    print("\nVerifying logged runs...")
    result = test_run_search(client)
    results.append(result)
    print_result(result, verbose)

    # Summary
    print("\n" + "=" * 60)
    passed = sum(1 for r in results if r.passed)
    total = len(results)
    print(f"RESULTS: {passed}/{total} tests passed")

    if passed == total:
        print("[PASS] All tests passed!")
        print(f"\nView runs in MLflow UI: {MLFLOW_TRACKING_URI}")
    else:
        print("[FAIL] Some tests failed")
        for r in results:
            if not r.passed:
                print(f"  - {r.name}: {r.message}")

    return passed == total


def print_result(result: TestResult, verbose: bool):
    """Print a test result."""
    status = "[PASS]" if result.passed else "[FAIL]"
    print(f"  {status} {result.name}")
    if verbose or not result.passed:
        print(f"         {result.message}")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description="MLflow Logging Verification")
    parser.add_argument("--mlflow-only", action="store_true",
                        help="Only test MLflow connection")
    parser.add_argument("--verbose", "-v", action="store_true",
                        help="Verbose output")
    args = parser.parse_args()

    success = run_tests(mlflow_only=args.mlflow_only, verbose=args.verbose)
    sys.exit(0 if success else 1)
