"""
Pytest configuration for Journey 2 eval tests.
"""

import pytest
import sys
from pathlib import Path

# Add the eval directory to path so metrics can be imported
eval_dir = Path(__file__).parent
if str(eval_dir) not in sys.path:
    sys.path.insert(0, str(eval_dir))


@pytest.fixture(scope="session")
def test_examples():
    """Load test examples once per session."""
    from eval_harness import load_test_examples
    return load_test_examples()


@pytest.fixture(scope="session")
def test_cases(test_examples):
    """Get test cases from loaded examples."""
    return test_examples.get('test_cases', [])
