#!/usr/bin/env python3
"""
Expand router training dataset to balance multi-tool categories.

CRITICAL WARNING: This script uses Claude to generate training data for a Claude-based router.
This creates a risk of circular reasoning and self-reinforcing biases:
- Generated examples may reflect Claude's interpretation patterns rather than true user behavior
- Model may learn to predict its own outputs rather than genuine user intent
- Overly formal/academic phrasing may not match real user queries

MITIGATIONS:
1. Human review via --review flag (recommended before merge)
2. Adversarial/edge-case example generation
3. Diversity checks for vocabulary and phrasing patterns
4. Few-shot prompting with real examples to ground generation

Usage:
  # Generate and review examples
  python expand_training_data.py --review

  # Generate with custom target
  python expand_training_data.py --target-count 75 --output custom_expanded.json

  # After review, merge back
  python expand_training_data.py --merge --input router_training_data_expanded.json
"""

import json
import logging
import os
import sys
from collections import Counter, defaultdict
from pathlib import Path
from typing import Any, Dict, List, Tuple

import anthropic

# Configure logging
logging.basicConfig(
    level=logging.INFO,
    format='%(asctime)s - %(levelname)s - %(message)s'
)
logger = logging.getLogger(__name__)

# Tool definitions for prompt
TOOL_DEFINITIONS = {
    "vector_search": "Search book content for passages, quotes, author arguments, and textual evidence from the source material",
    "web_search": "Search internet for current information, recent research, facts, news, or real-time data not in the book",
    "lattice_search": "Search user's personal knowledge graph, notes, highlights, mental models, and connections they've made",
    "none": "No tools needed - conversational queries, greetings, acknowledgments, or system interactions"
}

# Multi-tool category definitions
MULTI_TOOL_DEFINITIONS = {
    ("vector_search", "web_search"): "Query needs BOTH book content AND current information (e.g., 'How does the book's theory compare to recent research?')",
    ("vector_search", "lattice_search"): "Query needs BOTH book content AND user's personal notes/mental models (e.g., 'How does chapter 3 connect to what I noted about reasoning?')",
    ("lattice_search", "web_search"): "Query needs user's knowledge graph AND internet info (e.g., 'Do my notes on reasoning align with current research?')",
    ("vector_search", "web_search", "lattice_search"): "Complex query needing ALL THREE sources - book content, user notes, and current research"
}

# Default paths
DEFAULT_INPUT = Path(__file__).parent.parent / "data" / "router_training_data.json"
DEFAULT_OUTPUT = Path(__file__).parent.parent / "data" / "router_training_data_expanded.json"


def load_training_data(path: Path) -> List[Dict[str, Any]]:
    """Load existing training data."""
    if not path.exists():
        logger.error(f"Training data file not found: {path}")
        sys.exit(1)

    with open(path, 'r') as f:
        data = json.load(f)

    logger.info(f"Loaded {len(data)} examples from {path}")
    return data


def get_category_key(expected_tools: List[str]) -> str:
    """Get category key from expected_tools list."""
    if not expected_tools or expected_tools == ["none"]:
        return "none"
    return ", ".join(sorted(expected_tools))


def analyze_distribution(data: List[Dict[str, Any]]) -> Dict[str, int]:
    """Analyze current distribution of examples per category."""
    distribution = Counter()

    for example in data:
        category = get_category_key(example.get("expected_tools", []))
        distribution[category] += 1

    return dict(distribution)


def get_few_shot_examples(data: List[Dict[str, Any]], category: str, count: int = 5) -> List[Dict[str, Any]]:
    """Get few-shot examples for a specific category."""
    category_examples = [
        example for example in data
        if get_category_key(example.get("expected_tools", [])) == category
    ]

    # Return up to `count` examples
    return category_examples[:min(count, len(category_examples))]


def build_generation_prompt(category: str, few_shot_examples: List[Dict[str, Any]], count: int) -> str:
    """Build prompt for Claude to generate new examples."""

    # Parse category into tool list
    if category == "none":
        tools = []
        category_definition = TOOL_DEFINITIONS["none"]
    else:
        tools = [t.strip() for t in category.split(",")]
        tool_tuple = tuple(sorted(tools))
        category_definition = MULTI_TOOL_DEFINITIONS.get(tool_tuple, "")
        if not category_definition:
            # Single tool category
            category_definition = TOOL_DEFINITIONS.get(tools[0], "")

    prompt = f"""You are generating diverse training examples for a semantic router that classifies user queries about books and reading.

TASK: Generate {count} NEW training examples for the category: {category}

CATEGORY DEFINITION:
{category_definition}

TOOL DEFINITIONS:
"""

    for tool, definition in TOOL_DEFINITIONS.items():
        prompt += f"- {tool}: {definition}\n"

    prompt += f"""
REQUIREMENTS:
1. Generate realistic user queries about books, reading, and knowledge management
2. Vary vocabulary, sentence structures, and question types
3. Include different difficulty levels:
   - Easy: Direct, obvious tool needs
   - Medium: Requires some reasoning to classify
   - Hard: Ambiguous boundary cases, adversarial examples
4. AVOID overly formal/academic phrasing (risk of "Claude-isms")
5. Include natural conversational language, typos, abbreviations where realistic
6. Each example must have:
   - query: The user's question/statement
   - expected_tools: {json.dumps(tools if tools else ["none"])}
   - question_type: Category descriptor (e.g., "book_content", "comparison", "personal_notes")
   - difficulty: "easy", "medium", or "hard"
   - reasoning: 1-2 sentences explaining why these tools are needed

EXISTING EXAMPLES (for reference):
"""

    for i, example in enumerate(few_shot_examples, 1):
        prompt += f"""
Example {i}:
{json.dumps(example, indent=2)}
"""

    prompt += f"""
Now generate {count} NEW examples that are DIVERSE from the existing ones.
Focus on:
- Different vocabulary and phrasing
- Different book topics (philosophy, science, fiction, history, etc.)
- Different user intents (learning, research, reflection, comparison)
- Edge cases and ambiguous queries for "hard" difficulty

Return ONLY a JSON array of {count} examples, no other text.
"""

    return prompt


def generate_examples(client: anthropic.Anthropic, category: str, few_shot_examples: List[Dict[str, Any]], count: int) -> List[Dict[str, Any]]:
    """Generate new examples using Claude API."""
    prompt = build_generation_prompt(category, few_shot_examples, count)

    logger.info(f"Generating {count} examples for category: {category}")

    try:
        response = client.messages.create(
            model="claude-sonnet-4-20250514",
            max_tokens=8000,
            temperature=1.0,  # Higher temperature for diversity
            messages=[
                {"role": "user", "content": prompt}
            ]
        )

        # Extract JSON from response
        content = response.content[0].text.strip()

        # Handle markdown code blocks
        if content.startswith("```"):
            # Remove ```json and ``` wrappers
            lines = content.split("\n")
            content = "\n".join(lines[1:-1]) if len(lines) > 2 else content

        examples = json.loads(content)

        if not isinstance(examples, list):
            logger.error(f"Generated content is not a list: {type(examples)}")
            return []

        logger.info(f"Successfully generated {len(examples)} examples")
        return examples

    except json.JSONDecodeError as e:
        logger.error(f"Failed to parse JSON from Claude response: {e}")
        logger.debug(f"Response content: {content}")
        return []
    except Exception as e:
        logger.error(f"Error generating examples: {e}")
        return []


def detect_claude_isms(example: Dict[str, Any]) -> List[str]:
    """Detect potential Claude-isms in generated examples."""
    flags = []

    query = example.get("query", "").lower()

    # Check for overly formal phrasing
    formal_phrases = [
        "could you please",
        "i would like to",
        "i am interested in",
        "with respect to",
        "in relation to",
        "pertaining to",
        "regarding the matter of"
    ]

    for phrase in formal_phrases:
        if phrase in query:
            flags.append(f"Overly formal: '{phrase}'")

    # Check for complex vocabulary
    complex_words = [
        "elucidate",
        "ascertain",
        "delineate",
        "expound",
        "pontificate",
        "discourse"
    ]

    for word in complex_words:
        if word in query:
            flags.append(f"Overly complex: '{word}'")

    # Check reasoning length (too verbose?)
    reasoning = example.get("reasoning", "")
    if len(reasoning) > 200:
        flags.append(f"Verbose reasoning ({len(reasoning)} chars)")

    return flags


def review_examples(examples: List[Dict[str, Any]], category: str):
    """Interactive review of generated examples."""
    print(f"\n{'='*80}")
    print(f"REVIEW: {len(examples)} examples for category '{category}'")
    print(f"{'='*80}\n")

    for i, example in enumerate(examples, 1):
        print(f"\nExample {i}/{len(examples)}:")
        print(json.dumps(example, indent=2))

        # Check for Claude-isms
        flags = detect_claude_isms(example)
        if flags:
            print(f"\n⚠️  POTENTIAL ISSUES:")
            for flag in flags:
                print(f"   - {flag}")

        print()


def merge_data(original_path: Path, expanded_path: Path, output_path: Path):
    """Merge expanded data back into original dataset."""
    original_data = load_training_data(original_path)
    expanded_data = load_training_data(expanded_path)

    logger.info(f"Merging {len(expanded_data)} new examples into {len(original_data)} existing")

    merged_data = original_data + expanded_data

    with open(output_path, 'w') as f:
        json.dump(merged_data, f, indent=2)

    logger.info(f"Merged dataset saved to {output_path}")
    logger.info(f"Total examples: {len(merged_data)}")

    # Show new distribution
    distribution = analyze_distribution(merged_data)
    print("\nNew distribution:")
    for category, count in sorted(distribution.items(), key=lambda x: x[1], reverse=True):
        print(f"  {category}: {count}")


def main():
    import argparse

    parser = argparse.ArgumentParser(
        description="Expand router training dataset to balance categories",
        formatter_class=argparse.RawDescriptionHelpFormatter,
        epilog=__doc__
    )

    parser.add_argument(
        "--input",
        type=Path,
        default=DEFAULT_INPUT,
        help="Input training data JSON file"
    )

    parser.add_argument(
        "--output",
        type=Path,
        default=DEFAULT_OUTPUT,
        help="Output expanded data JSON file"
    )

    parser.add_argument(
        "--target-count",
        type=int,
        default=50,
        help="Target number of examples per category"
    )

    parser.add_argument(
        "--review",
        action="store_true",
        help="Print generated examples for human review"
    )

    parser.add_argument(
        "--merge",
        action="store_true",
        help="Merge expanded data back into original dataset"
    )

    parser.add_argument(
        "--categories",
        nargs="+",
        help="Only expand specific categories (space-separated)"
    )

    args = parser.parse_args()

    # Handle merge mode
    if args.merge:
        logger.info("Merge mode: merging expanded data into original")
        merge_data(args.input, args.input, args.input)
        return

    # Load existing data
    data = load_training_data(args.input)

    # Analyze distribution
    distribution = analyze_distribution(data)

    print("\nCurrent distribution:")
    for category, count in sorted(distribution.items(), key=lambda x: x[1], reverse=True):
        print(f"  {category}: {count}")

    # Determine which categories need expansion
    categories_to_expand = {}
    for category, count in distribution.items():
        if args.categories and category not in args.categories:
            continue

        if count < args.target_count:
            needed = args.target_count - count
            categories_to_expand[category] = needed

    if not categories_to_expand:
        logger.info("All categories meet target count. No expansion needed.")
        return

    print(f"\nCategories needing expansion (target: {args.target_count}):")
    for category, needed in sorted(categories_to_expand.items(), key=lambda x: x[1], reverse=True):
        print(f"  {category}: needs {needed} more")

    # Initialize Claude client
    api_key = os.getenv("ANTHROPIC_API_KEY")
    if not api_key:
        logger.error("ANTHROPIC_API_KEY environment variable not set")
        sys.exit(1)

    client = anthropic.Anthropic(api_key=api_key)

    # Generate examples for each category
    all_generated = []

    for category, needed in categories_to_expand.items():
        few_shot_examples = get_few_shot_examples(data, category, count=5)

        if not few_shot_examples:
            logger.warning(f"No existing examples for category '{category}', skipping")
            continue

        generated = generate_examples(client, category, few_shot_examples, needed)

        if args.review:
            review_examples(generated, category)

        all_generated.extend(generated)

    # Save expanded data
    with open(args.output, 'w') as f:
        json.dump(all_generated, f, indent=2)

    logger.info(f"Generated {len(all_generated)} new examples")
    logger.info(f"Saved to {args.output}")

    if args.review:
        print(f"\n{'='*80}")
        print("REVIEW COMPLETE")
        print(f"{'='*80}")
        print(f"\nGenerated {len(all_generated)} examples saved to {args.output}")
        print("\nNext steps:")
        print(f"  1. Review the generated examples")
        print(f"  2. Edit {args.output} to remove/modify problematic examples")
        print(f"  3. Run with --merge to merge into {args.input}")
        print(f"\nMerge command:")
        print(f"  python {Path(__file__).name} --merge --input {args.output}")
    else:
        print(f"\nTo review before merging, run with --review flag")
        print(f"To merge into original dataset, run with --merge flag")


if __name__ == "__main__":
    main()
