"""
Journey 2: Response Quality Metrics

Deterministic metrics for evaluating Pyri response quality.
Based on the scoring rubric in docs/behavior-spec/journey2/scoring-rubric.md

Each metric returns a boolean (PASS/FAIL) and optionally diagnostic info.
"""

import re
from typing import List, Dict, Optional, Tuple, Any
from dataclasses import dataclass


@dataclass
class MetricResult:
    """Result of a single metric check."""
    passed: bool
    metric_name: str
    details: Optional[str] = None
    value: Optional[Any] = None


@dataclass
class EvalResult:
    """Complete evaluation result for a response."""
    overall_pass: bool
    score: str  # e.g., "4/4"
    metrics: Dict[str, MetricResult]
    failure_reasons: List[str]


# =============================================================================
# LENGTH CHECK
# =============================================================================

def count_sentences(text: str) -> int:
    """
    Count sentences in text.

    Uses sentence-ending punctuation followed by space or end of string.
    Handles edge cases like abbreviations (Mr., Dr., etc.) conservatively.
    """
    if not text or not text.strip():
        return 0

    # Remove common abbreviations to avoid false splits
    abbreviations = ['Mr.', 'Mrs.', 'Ms.', 'Dr.', 'Prof.', 'Sr.', 'Jr.', 'etc.', 'e.g.', 'i.e.', 'vs.']
    clean_text = text
    for abbr in abbreviations:
        clean_text = clean_text.replace(abbr, abbr.replace('.', '<DOT>'))

    # Split on sentence-ending punctuation
    sentences = re.split(r'[.!?]+(?:\s+|$)', clean_text)

    # Filter out empty strings
    sentences = [s.strip() for s in sentences if s.strip()]

    return len(sentences)


def length_check(response: str, max_sentences: int = 5) -> MetricResult:
    """
    Check if response length is appropriate.

    PASS: Response has ≤5 sentences (ideally 2-4)
    FAIL: Response has >5 sentences

    Args:
        response: The response text to evaluate
        max_sentences: Maximum allowed sentences (default 5)

    Returns:
        MetricResult with pass/fail and sentence count
    """
    sentence_count = count_sentences(response)
    passed = sentence_count <= max_sentences

    details = None
    if not passed:
        details = f"Response has {sentence_count} sentences, exceeds max of {max_sentences}"
    elif sentence_count > 4:
        details = f"Response has {sentence_count} sentences (at upper limit)"

    return MetricResult(
        passed=passed,
        metric_name="length",
        details=details,
        value=sentence_count
    )


# =============================================================================
# NO LECTURING CHECK
# =============================================================================

# Patterns that indicate lecturing behavior
LECTURING_PATTERNS = [
    # Definition patterns
    (r'\bis defined as\b', "Contains 'is defined as'"),
    (r'\brefers to the\b', "Contains 'refers to the'"),
    (r'\bthe definition of\b', "Contains 'the definition of'"),
    (r'\bcan be described as\b', "Contains 'can be described as'"),

    # Textbook phrasing
    (r'\bit is important to note that\b', "Contains textbook phrase 'it is important to note'"),
    (r'\bit should be noted that\b', "Contains textbook phrase 'it should be noted'"),
    (r'\bfirstly,?\b.*\bsecondly,?\b', "Contains enumeration pattern 'firstly...secondly'"),
    (r'\bin conclusion\b', "Contains academic conclusion phrase"),

    # Unsolicited explanation signals (when not asked)
    (r'\blet me explain\b', "Contains 'let me explain' (may be lecturing)"),
    (r'\bto understand this,?\s+(?:you|we) (?:must|need to|should)\b', "Contains prescriptive explanation"),
]

# Patterns that suggest user DID ask for definition/explanation
# These must be specific to avoid false positives like "What do you think?"
USER_ASKED_PATTERNS = [
    r'\bwhat (?:is|are) (?:a |an |the )?\w+\?',  # "What is X?" not "What do you think?"
    r'\bwhat does \w+ mean\b',                     # "What does X mean?"
    r'\bexplain\s+(?:what|how|why|the)\b',        # "Explain what/how/the..."
    r'\bdefine\b',                                  # "Define X"
    r'\bwhat\'s the (?:definition|meaning)\b',     # "What's the definition/meaning"
    r'\btell me (?:about|what)\b',                 # "Tell me about X"
    r'\bcan you explain\b',                        # "Can you explain"
    r'\bwhat do(?:es)? .+ mean\b',                 # "What does X mean"
]


def no_lecturing_check(
    response: str,
    user_input: Optional[str] = None,
    max_sentences: int = 5
) -> MetricResult:
    """
    Check if response avoids lecturing behavior.

    PASS: Response does not lecture (no definition dumps, ≤5 sentences)
    FAIL: Response contains lecturing patterns or exceeds 5 sentences

    Args:
        response: The response text to evaluate
        user_input: The user's input (to check if they asked for explanation)
        max_sentences: Maximum sentences before considered lecturing

    Returns:
        MetricResult with pass/fail and detected patterns
    """
    response_lower = response.lower()
    detected_issues = []

    # Check sentence count
    sentence_count = count_sentences(response)
    if sentence_count >= 6:
        detected_issues.append(f"Response has {sentence_count} sentences (≥6 is lecturing)")

    # Check if user asked for definition/explanation
    user_asked_for_explanation = False
    if user_input:
        user_input_lower = user_input.lower()
        for pattern in USER_ASKED_PATTERNS:
            if re.search(pattern, user_input_lower):
                user_asked_for_explanation = True
                break

    # Check lecturing patterns (skip definition patterns if user asked)
    for pattern, description in LECTURING_PATTERNS:
        if re.search(pattern, response_lower, re.IGNORECASE):
            # Allow definition patterns only if user explicitly asked
            is_definition_pattern = 'defin' in description.lower() or 'refers to' in description.lower()
            if is_definition_pattern and user_asked_for_explanation:
                continue
            detected_issues.append(description)

    passed = len(detected_issues) == 0

    return MetricResult(
        passed=passed,
        metric_name="no_lecturing",
        details="; ".join(detected_issues) if detected_issues else None,
        value=detected_issues
    )


# =============================================================================
# CONTEXT CONNECTION CHECK
# =============================================================================

# Patterns indicating reference to conversation history
HISTORY_REFERENCE_PATTERNS = [
    r'\bas you (?:mentioned|said|noted|highlighted|asked)\b',
    r'\bearlier\b',
    r'\bbuilding on\b',
    r'\byou asked about\b',
    r'\bremember (?:when|the|how)\b',
    r'\bwe (?:discussed|talked about|covered)\b',
    r'\byou(?:\'ve| have) (?:been|already)\b',
    r'\bback to\b',
    r'\byour (?:earlier|previous)\b',
]


def context_connection_check(
    response: str,
    lattice_node_names: Optional[List[str]] = None,
    conversation_history: Optional[List[str]] = None,
    chapter_concepts: Optional[List[str]] = None,
    user_objective: Optional[str] = None
) -> MetricResult:
    """
    Check if response connects to user context.

    PASS: Response references at least ONE of:
        - Lattice node (existing mental model)
        - Conversation history
        - Chapter content
        - User objective

    FAIL: Response is generic with no context connection

    Args:
        response: The response text to evaluate
        lattice_node_names: Names of user's mental models
        conversation_history: Recent conversation turns
        chapter_concepts: Key concepts in current chapter
        user_objective: User's reading goal

    Returns:
        MetricResult with pass/fail and detected connections
    """
    response_lower = response.lower()
    connections_found = []

    # Check Lattice reference
    if lattice_node_names:
        for name in lattice_node_names:
            if name.lower() in response_lower:
                connections_found.append(f"Lattice: {name}")

    # Check history reference patterns
    for pattern in HISTORY_REFERENCE_PATTERNS:
        if re.search(pattern, response_lower):
            connections_found.append("History reference pattern")
            break

    # Check chapter concept reference
    if chapter_concepts:
        for concept in chapter_concepts:
            # Match concept name (case-insensitive, word boundary)
            if re.search(rf'\b{re.escape(concept.lower())}\b', response_lower):
                connections_found.append(f"Chapter: {concept}")

    # Check objective reference (extract keywords from objective)
    if user_objective:
        # Extract significant words from objective (skip common words)
        stopwords = {'a', 'an', 'the', 'to', 'and', 'or', 'for', 'of', 'in', 'on', 'with', 'how', 'what', 'why'}
        objective_words = [w.lower() for w in re.findall(r'\b\w+\b', user_objective)
                          if w.lower() not in stopwords and len(w) > 3]

        for word in objective_words:
            if word in response_lower:
                connections_found.append(f"Objective: {word}")
                break

    passed = len(connections_found) > 0

    return MetricResult(
        passed=passed,
        metric_name="context_connection",
        details=f"Connections: {', '.join(connections_found)}" if connections_found else "No context connection found",
        value=connections_found
    )


# =============================================================================
# INTERVENTION MATCH CHECK
# =============================================================================

# Expected intervention types for each trigger type and signal
INTERVENTION_MAPPING = {
    # (trigger_type, signal) -> list of acceptable intervention types
    ('highlight', 'simple'): ['acknowledge', 'probe'],
    ('highlight', 'repeated'): ['probe', 'crystallize_hunch'],
    ('highlight', 'key_claim'): ['acknowledge', 'probe'],
    ('highlight', 'dense_list'): ['list_compression', 'acknowledge'],
    ('question', 'explicit'): ['structural_explanation', 'context_recall', 'probe', 'analogy_extension'],
    ('question', 'navigation'): ['structural_explanation'],
    ('question', 'terminology'): ['structural_explanation', 'probe'],
    ('comment', 'tentative'): ['crystallize_hunch', 'probe'],
    ('comment', 'confident'): ['analogy_extension', 'acknowledge'],
    ('comment', 'connection'): ['analogy_extension', 'probe'],
    ('comment', 'disagree'): ['probe'],
    ('pyri_initiated', 'transition'): ['preview_question'],
    ('pyri_initiated', 'zombie'): ['probe'],
}


def intervention_match_check(
    response_intervention_type: str,
    trigger_type: str,
    trigger_signal: Optional[str] = None
) -> MetricResult:
    """
    Check if intervention type matches the trigger.

    PASS: Intervention type is appropriate for the trigger
    FAIL: Intervention type doesn't match expected mapping

    Args:
        response_intervention_type: The intervention type of the response
        trigger_type: Type of trigger (highlight, question, comment, pyri_initiated)
        trigger_signal: Specific signal within trigger type (simple, repeated, etc.)

    Returns:
        MetricResult with pass/fail and expected interventions
    """
    # Default signal based on trigger type
    if trigger_signal is None:
        signal_defaults = {
            'highlight': 'simple',
            'question': 'explicit',
            'comment': 'confident',
            'pyri_initiated': 'transition',
        }
        trigger_signal = signal_defaults.get(trigger_type, 'simple')

    # Get expected interventions
    key = (trigger_type, trigger_signal)
    expected = INTERVENTION_MAPPING.get(key)

    if expected is None:
        # Unknown trigger combination - be lenient
        return MetricResult(
            passed=True,
            metric_name="intervention_match",
            details=f"Unknown trigger combination: {key}",
            value={'expected': None, 'actual': response_intervention_type}
        )

    passed = response_intervention_type in expected

    return MetricResult(
        passed=passed,
        metric_name="intervention_match",
        details=f"Expected: {expected}, Got: {response_intervention_type}" if not passed else None,
        value={'expected': expected, 'actual': response_intervention_type}
    )


# =============================================================================
# COMPLETE EVALUATION
# =============================================================================

def evaluate_response(
    response: str,
    intervention_type: str,
    trigger_type: str,
    trigger_signal: Optional[str] = None,
    user_input: Optional[str] = None,
    lattice_node_names: Optional[List[str]] = None,
    conversation_history: Optional[List[str]] = None,
    chapter_concepts: Optional[List[str]] = None,
    user_objective: Optional[str] = None
) -> EvalResult:
    """
    Run complete evaluation on a response.

    Args:
        response: The response text to evaluate
        intervention_type: The intervention type of the response
        trigger_type: Type of trigger
        trigger_signal: Specific signal within trigger type
        user_input: The user's input that triggered the response
        lattice_node_names: Names of user's mental models
        conversation_history: Recent conversation turns
        chapter_concepts: Key concepts in current chapter
        user_objective: User's reading goal

    Returns:
        EvalResult with overall pass/fail, score, and individual metrics
    """
    # Run all metrics
    metrics = {}

    metrics['length'] = length_check(response)
    metrics['no_lecturing'] = no_lecturing_check(response, user_input)
    metrics['context_connection'] = context_connection_check(
        response, lattice_node_names, conversation_history,
        chapter_concepts, user_objective
    )
    metrics['intervention_match'] = intervention_match_check(
        intervention_type, trigger_type, trigger_signal
    )

    # Calculate overall score
    pass_count = sum(1 for m in metrics.values() if m.passed)
    total = len(metrics)
    overall_pass = pass_count == total

    # Collect failure reasons
    failure_reasons = [
        f"{name}: {m.details}"
        for name, m in metrics.items()
        if not m.passed and m.details
    ]

    return EvalResult(
        overall_pass=overall_pass,
        score=f"{pass_count}/{total}",
        metrics=metrics,
        failure_reasons=failure_reasons
    )


# =============================================================================
# BATCH EVALUATION
# =============================================================================

def evaluate_batch(test_cases: List[Dict]) -> Dict[str, Any]:
    """
    Run evaluation on a batch of test cases.

    Args:
        test_cases: List of test case dictionaries with:
            - response: str
            - intervention_type: str
            - trigger_type: str
            - trigger_signal: Optional[str]
            - context: dict with lattice_node_names, conversation_history, etc.

    Returns:
        Dictionary with:
            - total: int
            - passed: int
            - failed: int
            - pass_rate: float
            - results: List[EvalResult]
    """
    results = []

    for case in test_cases:
        context = case.get('context', {})

        result = evaluate_response(
            response=case['response'],
            intervention_type=case['intervention_type'],
            trigger_type=case['trigger_type'],
            trigger_signal=case.get('trigger_signal'),
            user_input=context.get('user_input'),
            lattice_node_names=context.get('lattice_node_names'),
            conversation_history=context.get('conversation_history'),
            chapter_concepts=context.get('chapter_concepts'),
            user_objective=context.get('user_objective')
        )
        results.append(result)

    passed = sum(1 for r in results if r.overall_pass)
    total = len(results)

    return {
        'total': total,
        'passed': passed,
        'failed': total - passed,
        'pass_rate': passed / total if total > 0 else 0.0,
        'results': results
    }
