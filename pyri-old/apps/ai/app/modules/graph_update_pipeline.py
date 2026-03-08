"""
Unified Graph Update Pipeline (WS-4).

6-stage pipeline that replaces both AnalyticalReadModule._apply_lattice_updates()
and BayesianUpdateService.apply_updates() with a single, unified function.

Stages:
  1. DISTILL  — Extract semantic blocks from text (shadow mode only)
  2. EXTRACT  — Identify candidate nodes and edges
  3. RESOLVE  — Entity resolution (exact → embedding → LLM)
  4. EVALUATE + CONNECT — Critical evaluation + edge detection
  5. COMPUTE  — Deterministic Bayesian property computation (no LLM)
  6. PERSIST  — Atomic Neo4j transaction
  7. DERIVE   — Compute connectedness from graph topology (post-persist)

@see .sisyphus/plans/shadow-lattice-overhaul.md Section 5
"""

import json
import math
import logging
import time
from typing import List, Dict, Any, Optional, Literal, Tuple
from dataclasses import dataclass, field
from datetime import datetime

from ..config import LLMConfig
from ..llm_client import get_llm_client, LLMResponse
from ..logging_middleware import mlflow_logger
from ..models.lattice_schema import (
    LatticeNode, LatticeEdge, GraphDelta,
    generate_lattice_node_uuid, generate_edge_uuid,
)
from ..core.logging_config import get_logger

logger = get_logger(__name__)


# =============================================================================
# CONSTANTS
# =============================================================================

# ADR-013 edge types
VALID_EDGE_TYPES = {
    'enables', 'precedes', 'supports', 'contradicts',
    'elaborates', 'extends', 'depends_on', 'exemplifies', 'subsumes'
}

# Property initialization by node type (Section 6 of plan)
PROPERTY_DEFAULTS = {
    "insight": {
        "confidence_alpha": 1.0, "confidence_beta": 1.0,
        "prior_strength": 0.0, "evidence_weight": 0.1, "generativity": 0.0,
    },
    "framework": {
        "confidence_alpha": 1.0, "confidence_beta": 1.0,
        "prior_strength": 0.0, "evidence_weight": 0.1, "generativity": 0.0,
    },
    "fact": {
        "confidence_alpha": 1.0, "confidence_beta": 1.0,
        "prior_strength": 0.0, "evidence_weight": 0.1, "generativity": 0.0,
    },
}

# Entity resolution thresholds
EXACT_MATCH_THRESHOLD = 1.0
EMBEDDING_AUTO_MATCH = 0.85
EMBEDDING_LLM_FALLBACK = 0.70

# Edge filtering thresholds
MIN_EDGE_STRENGTH = 0.3
MIN_EDGE_CONFIDENCE = 0.5

# LLM config for pipeline stages
PIPELINE_LLM_CONFIG = LLMConfig(
    model="claude-sonnet-4-20250514",
    temperature=0.3,
    max_tokens=4096,
)


# =============================================================================
# BOUNDED UPDATE FUNCTIONS (Section 6 of plan)
# =============================================================================

def bounded_increase(value: float, delta: float, decay_factor: int = 1) -> float:
    """Increase asymptotically toward 1.0 with diminishing returns."""
    adjusted = delta / math.sqrt(decay_factor) if decay_factor > 1 else delta
    room = 1.0 - value
    return min(1.0, value + (room * adjusted * 0.5))


def bounded_decrease(value: float, delta: float) -> float:
    """Decrease with floor at 0.05 (never fully zero)."""
    return max(0.05, value - delta)


def normalize_name(name: str) -> str:
    """Normalize a concept name to canonical form."""
    return name.lower().strip().replace(" ", "_").replace("-", "_")


# =============================================================================
# DATA CLASSES FOR PIPELINE INTERMEDIATES
# =============================================================================

@dataclass
class SemanticBlock:
    """Output of Stage 1: DISTILL."""
    terms: List[Dict[str, str]] = field(default_factory=list)       # [{term, meaning, context}]
    propositions: List[str] = field(default_factory=list)
    arguments: List[Dict[str, Any]] = field(default_factory=list)   # [{claim, premises, evidence, conclusion}]


@dataclass
class CandidateNode:
    """A candidate node from Stage 2: EXTRACT."""
    canonical_name: str
    display_name: str
    node_type: str  # "insight" | "framework" | "fact"
    description: str
    confidence: float = 0.7


@dataclass
class CandidateEdge:
    """A candidate edge from Stage 2: EXTRACT."""
    source_name: str   # canonical_name of source
    target_name: str   # canonical_name of target
    edge_type: str     # One of VALID_EDGE_TYPES
    strength: float = 0.5
    confidence: float = 0.5
    evidence: str = ""


@dataclass
class ResolvedNode:
    """A resolved node from Stage 3: RESOLVE."""
    canonical_name: str
    display_name: str
    node_type: str
    description: str
    confidence: float
    action: str  # "CREATE" or "UPDATE"
    existing_uuid: Optional[str] = None  # Set for UPDATE nodes
    exposure_count: int = 1


@dataclass
class CalibratedNode:
    """A calibrated node from Stage 5: COMPUTE (formerly CALIBRATE)."""
    canonical_name: str
    display_name: str
    node_type: str
    description: str
    action: str
    existing_uuid: Optional[str] = None
    exposure_count: int = 1
    # V3 computational-level properties
    confidence_alpha: float = 1.0
    confidence_beta: float = 1.0
    prior_strength: float = 0.0
    evidence_weight: float = 0.1
    generativity: float = 0.0
    conceptual_maturity: str = "placeholder"
    # Update rationale
    update_rationale: str = ""

    @property
    def confidence(self) -> float:
        """Derived confidence = alpha / (alpha + beta)."""
        return self.confidence_alpha / (self.confidence_alpha + self.confidence_beta)


@dataclass
class PipelineResult:
    """Complete result from the pipeline."""
    nodes: List[CalibratedNode]
    edges: List[CandidateEdge]
    graph_delta: Optional[GraphDelta] = None
    stage_timings: Dict[str, float] = field(default_factory=dict)


# =============================================================================
# LLM PROMPT TEMPLATES
# =============================================================================

STAGE1_DISTILL_PROMPT = """Analyze this text section and extract its semantic structure.

## Section Text
{section_text}

## Chapter Context
- Thesis: {thesis}
- Classification: {classification}

## Instructions
Extract the following from the text:

1. **Key Terms**: Important technical or conceptual terms with their meanings as used by the author
2. **Propositions**: Key claims or statements the author makes
3. **Arguments**: Structured arguments with claims, premises, evidence, and conclusions

Return a JSON object:
```json
{{
  "terms": [
    {{"term": "...", "meaning": "...", "context": "..."}}
  ],
  "propositions": ["..."],
  "arguments": [
    {{"claim": "...", "premises": ["..."], "evidence": ["..."], "conclusion": "..."}}
  ]
}}
```"""

STAGE2_EXTRACT_PROMPT = """Extract knowledge graph entities and relationships from this semantic analysis.

## Semantic Block
Terms: {terms}
Propositions: {propositions}
Arguments: {arguments}

## Section Text
{section_text}

## Instructions
Extract nodes (concepts) and edges (relationships) for a knowledge graph.

For each concept:
- Classify as "insight" (subtle interpretation/principle), "framework" (multi-component model/theory), or "fact" (concrete, verifiable information)
- Provide a specific description capturing the author's framing (NOT generic Wikipedia-style)

For each relationship, use ONLY these types: {valid_edge_types}

After your initial extraction, do a GLEANING PASS: re-read the text for any missed entities or relationships.

Return a JSON object:
```json
{{
  "nodes": [
    {{
      "canonical_name": "snake_case_name",
      "display_name": "Human Readable Name",
      "node_type": "insight|framework|fact",
      "description": "Specific description from the author's perspective",
      "confidence": 0.7
    }}
  ],
  "edges": [
    {{
      "source_name": "source_canonical_name",
      "target_name": "target_canonical_name",
      "edge_type": "one_of_9_types",
      "strength": 0.5,
      "confidence": 0.5,
      "evidence": "Supporting quote or reason"
    }}
  ]
}}
```"""

STAGE3_LLM_RESOLVE_PROMPT = """Determine if these concepts refer to the same thing.

## Candidate Concept
Name: {candidate_name}
Description: {candidate_description}

## Existing Concepts (possible matches)
{existing_concepts}

## Instructions
For each existing concept, decide: is the candidate the SAME concept (just named differently) or a DIFFERENT concept?

Consider:
- Synonyms and alternate phrasings
- Specificity differences (one might be more general)
- Context overlap

Return a JSON object:
```json
{{
  "matches": [
    {{
      "existing_name": "...",
      "is_match": true/false,
      "confidence": 0.0-1.0,
      "reasoning": "..."
    }}
  ]
}}
```"""

STAGE4_EVALUATE_PROMPT = """Critically evaluate this text and identify relationships between concepts.

## Section Text
{section_text}

## All Nodes (new + existing relevant)
{all_nodes}

## Instructions

### Part A: Critical Evaluation (Adler's Rules 12-15)
Before criticizing (Rules 9-11):
- Rule 9: Do not criticize before you understand (Stages 1-3 are complete)
- Rule 10: Do not disagree disputatiously — only flag genuine logical/factual issues
- Rule 11: Distinguish what the author fails to prove from what they prove wrong

Now apply:
- Rule 12: Where is the author uninformed? → Create a new supplementary node + extends/elaborates edge
- Rule 13: Where is the author misinformed? → Create a corrective node + contradicts edge
- Rule 14: Where is the author illogical? → Create contradicts edge between existing nodes
- Rule 15: Where is the analysis incomplete? → Create supplementary node + elaborates/extends edge

### Part B: Edge Detection
Identify relationships between ALL nodes (new + existing). Use ONLY these types: {valid_edge_types}

Filter out trivial edges (strength < 0.3 or confidence < 0.5).

Return a JSON object:
```json
{{
  "evaluation_nodes": [
    {{
      "canonical_name": "...",
      "display_name": "...",
      "node_type": "insight|framework|fact",
      "description": "...",
      "rule_triggered": "12|13|14|15",
      "confidence": 0.7
    }}
  ],
  "edges": [
    {{
      "source_name": "...",
      "target_name": "...",
      "edge_type": "...",
      "strength": 0.5,
      "confidence": 0.5,
      "evidence": "..."
    }}
  ]
}}
```"""



# =============================================================================
# PIPELINE CLASS
# =============================================================================

class UnifiedGraphUpdatePipeline:
    """
    7-stage pipeline for updating the knowledge graph from text.

    Replaces both AnalyticalReadModule._apply_lattice_updates()
    and BayesianUpdateService.apply_updates().
    """

    def __init__(
        self,
        provider: str = "anthropic",
        llm_config: Optional[LLMConfig] = None,
    ):
        self.provider = provider
        self.llm_config = llm_config or PIPELINE_LLM_CONFIG
        self.vector_service = None  # Lazy init

    def _get_vector_service(self):
        if self.vector_service is None:
            from .vector_search import get_vector_search_service
            self.vector_service = get_vector_search_service()
        return self.vector_service

    async def _call_llm(
        self,
        system_prompt: str,
        user_prompt: str,
        task_name: str = "pipeline_llm_call",
        session_id: Optional[str] = None,
        user_id: Optional[str] = None,
    ) -> str:
        """Call LLM and return parsed content string, with MLflow/PostHog tracing."""
        sys_prompt = "You are a knowledge graph extraction specialist. Always return valid JSON."
        client = get_llm_client(self.provider, use_mock=False)
        response: LLMResponse = await client.complete(
            system_prompt=sys_prompt,
            user_prompt=user_prompt,
            config=self.llm_config,
        )

        # Log to MLflow + PostHog (ADR-007)
        try:
            await mlflow_logger.log_llm_call(
                task_name=task_name,
                provider=self.provider,
                model=self.llm_config.model,
                temperature=self.llm_config.temperature,
                max_output_tokens=self.llm_config.max_tokens,
                system_prompt=sys_prompt,
                user_prompt=user_prompt[:5000],
                response=response.content[:5000],
                input_tokens=response.input_tokens,
                output_tokens=response.output_tokens,
                latency_ms=response.latency_ms,
                session_id=session_id,
                user_id=user_id,
            )
        except Exception as e:
            logger.warning(f"Failed to log pipeline LLM call to MLflow: {e}")

        return response.content

    def _parse_json(self, text: str) -> Dict[str, Any]:
        """Extract JSON from LLM response text."""
        # Try direct parse first
        try:
            return json.loads(text)
        except json.JSONDecodeError:
            pass
        # Try to find JSON block in markdown
        import re
        match = re.search(r'```(?:json)?\s*\n(.*?)\n```', text, re.DOTALL)
        if match:
            try:
                return json.loads(match.group(1))
            except json.JSONDecodeError:
                pass
        # Try to find any JSON object
        match = re.search(r'\{.*\}', text, re.DOTALL)
        if match:
            try:
                return json.loads(match.group(0))
            except json.JSONDecodeError:
                pass
        logger.warning(f"Failed to parse JSON from LLM response: {text[:200]}")
        return {}

    # =========================================================================
    # MAIN ENTRY POINT
    # =========================================================================

    async def unified_graph_update(
        self,
        section_text: str,
        user_id: str,
        session_id: str,
        section_number: int,
        mode: Literal["shadow", "lattice"] = "shadow",
        existing_graph: Optional[List[LatticeNode]] = None,
        chapter_context: Optional[Dict[str, str]] = None,
        lattice_db: Optional[Any] = None,
    ) -> PipelineResult:
        """
        Run the full 6-stage pipeline.

        Args:
            section_text: The text to analyze
            user_id: User ID for graph ownership
            session_id: Current reading session
            section_number: Section index within the chapter
            mode: "shadow" (analytical read) or "lattice" (highlight trigger)
            existing_graph: Current user lattice nodes
            chapter_context: Dict with 'thesis', 'classification' keys
            lattice_db: LatticeDatabase instance for persistence (Stage 6)

        Returns:
            PipelineResult with calibrated nodes, edges, and optional GraphDelta
        """
        import time
        timings = {}
        existing_graph = existing_graph or []
        chapter_context = chapter_context or {"thesis": "", "classification": ""}

        # Stage 1: DISTILL
        t0 = time.time()
        if mode == "shadow":
            semantic_block = await self._stage1_distill(section_text, chapter_context, section_number=section_number, session_id=session_id, user_id=user_id)
        else:
            # Lattice mode: use highlight text directly as a simple semantic block
            semantic_block = SemanticBlock(
                terms=[],
                propositions=[section_text],
                arguments=[],
            )
        timings["stage1_distill"] = time.time() - t0

        # Stage 2: EXTRACT
        t0 = time.time()
        candidate_nodes, candidate_edges = await self._stage2_extract(
            semantic_block, section_text, section_number=section_number, session_id=session_id, user_id=user_id
        )
        timings["stage2_extract"] = time.time() - t0

        # Stage 3: RESOLVE
        t0 = time.time()
        resolved_nodes = await self._stage3_resolve(
            candidate_nodes, existing_graph, user_id, section_number=section_number, session_id=session_id
        )
        timings["stage3_resolve"] = time.time() - t0

        # Stage 4: EVALUATE + CONNECT
        t0 = time.time()
        eval_nodes, all_edges = await self._stage4_evaluate_connect(
            section_text, resolved_nodes, candidate_edges, existing_graph, section_number=section_number, session_id=session_id, user_id=user_id
        )
        # Merge evaluation nodes into resolved_nodes
        for en in eval_nodes:
            resolved_nodes.append(ResolvedNode(
                canonical_name=en.canonical_name,
                display_name=en.display_name,
                node_type=en.node_type,
                description=en.description,
                confidence=en.confidence,
                action="CREATE",
            ))
        timings["stage4_evaluate_connect"] = time.time() - t0

        # Stage 5: COMPUTE (deterministic Bayesian — no LLM call)
        t0 = time.time()
        calibrated_nodes = self._stage5_compute(
            resolved_nodes, existing_graph, session_id=session_id
        )
        timings["stage5_compute"] = time.time() - t0

        # Stage 6: PERSIST (only if lattice_db provided)
        t0 = time.time()
        graph_delta = None
        if lattice_db is not None:
            graph_delta = await self._stage6_persist(
                calibrated_nodes, all_edges, user_id, session_id,
                section_number, lattice_db, mode
            )
        else:
            logger.warning(
                f"Stage 6 PERSIST SKIPPED: lattice_db is None. "
                f"{len(calibrated_nodes)} nodes computed but NOT written to Neo4j."
            )
        timings["stage6_persist"] = time.time() - t0

        logger.info(
            f"Pipeline complete: {len(calibrated_nodes)} nodes, {len(all_edges)} edges, "
            f"mode={mode}, timings={timings}"
        )

        return PipelineResult(
            nodes=calibrated_nodes,
            edges=all_edges,
            graph_delta=graph_delta,
            stage_timings=timings,
        )

    # =========================================================================
    # STAGE 1: DISTILL
    # =========================================================================

    async def _stage1_distill(
        self, section_text: str, chapter_context: Dict[str, str],
        section_number: int = 0, session_id: Optional[str] = None, user_id: Optional[str] = None
    ) -> SemanticBlock:
        """Stage 1: Extract semantic structure from text (Adler Rules 1-4, 5-8)."""
        prompt = STAGE1_DISTILL_PROMPT.format(
            section_text=section_text[:6000],  # Truncate for token limits
            thesis=chapter_context.get("thesis", ""),
            classification=chapter_context.get("classification", ""),
        )

        response = await self._call_llm("", prompt, task_name=f"pipeline_s{section_number}_stage1_distill", session_id=session_id, user_id=user_id)
        data = self._parse_json(response)

        return SemanticBlock(
            terms=data.get("terms", []),
            propositions=data.get("propositions", []),
            arguments=data.get("arguments", []),
        )

    # =========================================================================
    # STAGE 2: EXTRACT
    # =========================================================================

    async def _stage2_extract(
        self, semantic_block: SemanticBlock, section_text: str,
        section_number: int = 0, session_id: Optional[str] = None, user_id: Optional[str] = None
    ) -> Tuple[List[CandidateNode], List[CandidateEdge]]:
        """Stage 2: Extract candidate nodes and edges (Adler Rules 5-8)."""
        prompt = STAGE2_EXTRACT_PROMPT.format(
            terms=json.dumps(semantic_block.terms, indent=2),
            propositions=json.dumps(semantic_block.propositions, indent=2),
            arguments=json.dumps(semantic_block.arguments, indent=2),
            section_text=section_text[:4000],
            valid_edge_types=", ".join(sorted(VALID_EDGE_TYPES)),
        )

        response = await self._call_llm("", prompt, task_name=f"pipeline_s{section_number}_stage2_extract", session_id=session_id, user_id=user_id)
        data = self._parse_json(response)

        nodes = []
        for n in data.get("nodes", []):
            node_type = n.get("node_type", "fact")
            if node_type not in ("insight", "framework", "fact"):
                node_type = "fact"
            nodes.append(CandidateNode(
                canonical_name=normalize_name(n.get("canonical_name", n.get("display_name", "unknown"))),
                display_name=n.get("display_name", n.get("canonical_name", "Unknown")),
                node_type=node_type,
                description=n.get("description", ""),
                confidence=min(1.0, max(0.0, n.get("confidence", 0.7))),
            ))

        edges = []
        for e in data.get("edges", []):
            edge_type = e.get("edge_type", "supports")
            if edge_type not in VALID_EDGE_TYPES:
                edge_type = "supports"  # Safe fallback
            strength = min(1.0, max(0.0, e.get("strength", 0.5)))
            confidence = min(1.0, max(0.0, e.get("confidence", 0.5)))
            if strength >= MIN_EDGE_STRENGTH and confidence >= MIN_EDGE_CONFIDENCE:
                edges.append(CandidateEdge(
                    source_name=normalize_name(e.get("source_name", "")),
                    target_name=normalize_name(e.get("target_name", "")),
                    edge_type=edge_type,
                    strength=strength,
                    confidence=confidence,
                    evidence=e.get("evidence", ""),
                ))

        logger.info(f"Stage 2: extracted {len(nodes)} nodes, {len(edges)} edges")
        return nodes, edges

    # =========================================================================
    # STAGE 3: RESOLVE
    # =========================================================================

    async def _stage3_resolve(
        self,
        candidates: List[CandidateNode],
        existing_graph: List[LatticeNode],
        user_id: str,
        section_number: int = 0, session_id: Optional[str] = None
    ) -> List[ResolvedNode]:
        """
        Stage 3: Entity resolution — 3-tier strategy.

        Tier 1: Exact canonical name match
        Tier 2: Embedding similarity (>= 0.85 auto-match)
        Tier 3: LLM judgment (0.70-0.85 range)
        """
        # Build lookup from existing graph
        existing_by_name = {}
        for node in existing_graph:
            cn = normalize_name(node.canonical_name)
            existing_by_name[cn] = node

        resolved = []
        vector_service = self._get_vector_service()

        for candidate in candidates:
            cn = normalize_name(candidate.canonical_name)

            # Tier 1: Exact match
            if cn in existing_by_name:
                existing = existing_by_name[cn]
                resolved.append(ResolvedNode(
                    canonical_name=cn,
                    display_name=candidate.display_name,
                    node_type=candidate.node_type,
                    description=candidate.description,
                    confidence=candidate.confidence,
                    action="UPDATE",
                    existing_uuid=existing.uuid,
                    exposure_count=getattr(existing, 'exposure_count', 1) + 1,
                ))
                continue

            # Tier 2: Embedding similarity
            try:
                embedding = await vector_service.compute_node_embedding(
                    candidate.display_name, candidate.description
                )
                similar = await vector_service.search(user_id, candidate.display_name, top_k=3)

                best_match = None
                best_score = 0.0
                for match in similar:
                    if match.get("score", 0) > best_score:
                        best_score = match["score"]
                        best_match = match

                if best_match and best_score >= EMBEDDING_AUTO_MATCH:
                    # Auto-match: high similarity
                    match_name = normalize_name(best_match.get("name", ""))
                    if match_name in existing_by_name:
                        existing = existing_by_name[match_name]
                        resolved.append(ResolvedNode(
                            canonical_name=match_name,
                            display_name=candidate.display_name,
                            node_type=candidate.node_type,
                            description=candidate.description,
                            confidence=candidate.confidence,
                            action="UPDATE",
                            existing_uuid=existing.uuid,
                            exposure_count=getattr(existing, 'exposure_count', 1) + 1,
                        ))
                        continue

                if best_match and best_score >= EMBEDDING_LLM_FALLBACK:
                    # Tier 3: LLM judgment
                    is_match = await self._llm_entity_resolution(
                        candidate, [best_match], section_number=section_number, session_id=session_id, user_id=user_id
                    )
                    if is_match:
                        match_name = normalize_name(best_match.get("name", ""))
                        if match_name in existing_by_name:
                            existing = existing_by_name[match_name]
                            resolved.append(ResolvedNode(
                                canonical_name=match_name,
                                display_name=candidate.display_name,
                                node_type=candidate.node_type,
                                description=candidate.description,
                                confidence=candidate.confidence,
                                action="UPDATE",
                                existing_uuid=existing.uuid,
                                exposure_count=getattr(existing, 'exposure_count', 1) + 1,
                            ))
                            continue
            except Exception as e:
                logger.warning(f"Embedding resolution failed for {cn}: {e}")

            # No match found → CREATE
            resolved.append(ResolvedNode(
                canonical_name=cn,
                display_name=candidate.display_name,
                node_type=candidate.node_type,
                description=candidate.description,
                confidence=candidate.confidence,
                action="CREATE",
            ))

        logger.info(
            f"Stage 3: resolved {len(resolved)} nodes "
            f"({sum(1 for r in resolved if r.action == 'CREATE')} new, "
            f"{sum(1 for r in resolved if r.action == 'UPDATE')} updates)"
        )
        return resolved

    async def _llm_entity_resolution(
        self, candidate: CandidateNode, matches: List[Dict[str, Any]],
        section_number: int = 0, session_id: Optional[str] = None, user_id: Optional[str] = None
    ) -> bool:
        """Use LLM to judge if candidate matches an existing concept."""
        existing_text = "\n".join(
            f"- {m.get('name', 'unknown')} (score: {m.get('score', 0):.2f})"
            for m in matches
        )
        prompt = STAGE3_LLM_RESOLVE_PROMPT.format(
            candidate_name=candidate.display_name,
            candidate_description=candidate.description,
            existing_concepts=existing_text,
        )

        response = await self._call_llm("", prompt, task_name=f"pipeline_s{section_number}_stage3_resolve", session_id=session_id, user_id=user_id)
        data = self._parse_json(response)

        for match in data.get("matches", []):
            if match.get("is_match", False) and match.get("confidence", 0) >= 0.7:
                return True
        return False

    # =========================================================================
    # STAGE 4: EVALUATE + CONNECT
    # =========================================================================

    async def _stage4_evaluate_connect(
        self,
        section_text: str,
        resolved_nodes: List[ResolvedNode],
        candidate_edges: List[CandidateEdge],
        existing_graph: List[LatticeNode],
        section_number: int = 0, session_id: Optional[str] = None, user_id: Optional[str] = None
    ) -> Tuple[List[CandidateNode], List[CandidateEdge]]:
        """
        Stage 4: Critical evaluation (Rules 12-15) + edge detection.

        Returns new evaluation nodes and all edges (candidate + evaluated + cross-section).
        """
        # Build node list for the prompt
        all_node_names = []
        for rn in resolved_nodes:
            all_node_names.append(f"- {rn.display_name} ({rn.node_type}, {rn.action}): {rn.description}")
        # Include relevant existing nodes
        for eg in existing_graph[:20]:  # Limit to avoid token overflow
            cn = normalize_name(eg.canonical_name)
            if not any(normalize_name(rn.canonical_name) == cn for rn in resolved_nodes):
                all_node_names.append(f"- {eg.display_name} (existing {getattr(eg, 'node_type', 'fact')})")

        prompt = STAGE4_EVALUATE_PROMPT.format(
            section_text=section_text[:4000],
            all_nodes="\n".join(all_node_names),
            valid_edge_types=", ".join(sorted(VALID_EDGE_TYPES)),
        )

        response = await self._call_llm("", prompt, task_name=f"pipeline_s{section_number}_stage4_evaluate", session_id=session_id, user_id=user_id)
        data = self._parse_json(response)

        # Parse evaluation nodes
        eval_nodes = []
        for en in data.get("evaluation_nodes", []):
            node_type = en.get("node_type", "insight")
            if node_type not in ("insight", "framework", "fact"):
                node_type = "insight"
            eval_nodes.append(CandidateNode(
                canonical_name=normalize_name(en.get("canonical_name", "")),
                display_name=en.get("display_name", ""),
                node_type=node_type,
                description=en.get("description", ""),
                confidence=min(1.0, max(0.0, en.get("confidence", 0.6))),
            ))

        # Parse new edges and merge with candidate edges
        all_edges = list(candidate_edges)
        for e in data.get("edges", []):
            edge_type = e.get("edge_type", "supports")
            if edge_type not in VALID_EDGE_TYPES:
                edge_type = "supports"
            strength = min(1.0, max(0.0, e.get("strength", 0.5)))
            confidence = min(1.0, max(0.0, e.get("confidence", 0.5)))
            if strength >= MIN_EDGE_STRENGTH and confidence >= MIN_EDGE_CONFIDENCE:
                # Dedup: skip if same source+target+type already exists
                key = (normalize_name(e.get("source_name", "")),
                       normalize_name(e.get("target_name", "")),
                       edge_type)
                existing_keys = {
                    (normalize_name(ce.source_name), normalize_name(ce.target_name), ce.edge_type)
                    for ce in all_edges
                }
                if key not in existing_keys:
                    all_edges.append(CandidateEdge(
                        source_name=normalize_name(e.get("source_name", "")),
                        target_name=normalize_name(e.get("target_name", "")),
                        edge_type=edge_type,
                        strength=strength,
                        confidence=confidence,
                        evidence=e.get("evidence", ""),
                    ))

        logger.info(
            f"Stage 4: {len(eval_nodes)} evaluation nodes, {len(all_edges)} total edges"
        )
        return eval_nodes, all_edges

    # =========================================================================
    # STAGE 5: COMPUTE (replaces CALIBRATE — deterministic Bayesian)
    # =========================================================================

    def _stage5_compute(
        self,
        resolved_nodes: List[ResolvedNode],
        existing_graph: List[LatticeNode],
        session_id: Optional[str] = None,
    ) -> List[CalibratedNode]:
        """
        Stage 5: Deterministic Bayesian computation of V3 properties.

        No LLM call — pure math. Replaces the old _stage5_calibrate which
        used an LLM to guess property values.

        For NEW nodes: Beta(1,1) uniform prior, all V3 props at defaults.
        For UPDATE nodes: Beta update (alpha += 1 for re-encounter),
            prior_strength increases logarithmically with exposure.
        """
        if not resolved_nodes:
            return []

        existing_by_name = {}
        for node in existing_graph:
            cn = normalize_name(node.canonical_name)
            existing_by_name[cn] = node

        calibrated = []
        for rn in resolved_nodes:
            cn = normalize_name(rn.canonical_name)

            if rn.action == "UPDATE" and cn in existing_by_name:
                existing = existing_by_name[cn]
                # Beta update: re-encounter counts as supporting evidence
                alpha = getattr(existing, 'confidence_alpha', 1.0) + 1
                beta = getattr(existing, 'confidence_beta', 1.0)
                # Prior strength: logarithmic increase with exposure
                exp = rn.exposure_count
                prior = min(1.0, 1 - 1 / math.log2(exp + 2)) if exp > 0 else 0.0
                # Evidence weight: unchanged for same-source re-encounter
                ew = getattr(existing, 'evidence_weight', 0.1)
                # Generativity: unchanged in text mode (only behavior changes it)
                gen = getattr(existing, 'generativity', 0.0)
            else:
                # NEW node: Beta(1,1) = uniform prior
                alpha, beta = 1.0, 1.0
                prior = 0.0
                ew = 0.1  # first encounter, one source
                gen = 0.0  # must be earned through behavior

            # Derive conceptual maturity
            from app.models.spac_schema import compute_maturity
            maturity = compute_maturity(alpha, beta, gen, ew).value

            calibrated.append(CalibratedNode(
                canonical_name=rn.canonical_name,
                display_name=rn.display_name,
                node_type=rn.node_type,
                description=rn.description,
                action=rn.action,
                existing_uuid=rn.existing_uuid,
                exposure_count=rn.exposure_count,
                # V3 properties
                confidence_alpha=alpha,
                confidence_beta=beta,
                prior_strength=prior,
                evidence_weight=ew,
                generativity=gen,
                conceptual_maturity=maturity,
                update_rationale=f"{'Re-encountered' if rn.action == 'UPDATE' else 'New'} {rn.node_type} — Bayesian COMPUTE",
            ))

        logger.info(f"Stage 5: computed {len(calibrated)} nodes (deterministic)")
        return calibrated

    # =========================================================================
    # STAGE 6: PERSIST
    # =========================================================================

    async def _stage6_persist(
        self,
        calibrated_nodes: List[CalibratedNode],
        edges: List[CandidateEdge],
        user_id: str,
        session_id: str,
        section_number: int,
        lattice_db,
        mode: str = "shadow",
    ) -> GraphDelta:
        """
        Stage 6: Atomic persistence to Neo4j.

        Converts pipeline intermediates to LatticeNode/LatticeEdge and
        calls lattice_db.batch_upsert_nodes_and_edges().
        """
        # Convert CalibratedNodes to LatticeUpdate-compatible objects
        from ..models.lattice_schema import LatticeUpdate

        lattice_updates = []
        for cn in calibrated_nodes:
            update_kwargs = {
                "canonical_name": cn.canonical_name,
                "display_name": cn.display_name,
                "reason": cn.update_rationale,
                "node_type": cn.node_type,
                "description": cn.description,
                "exposure_count": cn.exposure_count,
                # V3 properties
                "confidence_alpha": cn.confidence_alpha,
                "confidence_beta": cn.confidence_beta,
                "prior_strength": cn.prior_strength,
                "evidence_weight": cn.evidence_weight,
                "generativity": cn.generativity,
            }
            lattice_updates.append(LatticeUpdate(**update_kwargs))

        # Build name→UUID mapping for edge resolution
        name_to_uuid = {}
        for cn in calibrated_nodes:
            uuid = cn.existing_uuid or generate_lattice_node_uuid(user_id, cn.canonical_name)
            name_to_uuid[cn.canonical_name] = uuid

        # Convert CandidateEdges to LatticeEdge
        lattice_edges = []
        for e in edges:
            source_uuid = name_to_uuid.get(e.source_name)
            target_uuid = name_to_uuid.get(e.target_name)
            if not source_uuid or not target_uuid:
                continue  # Skip edges where nodes aren't in this batch
            edge_uuid = generate_edge_uuid(source_uuid, target_uuid, e.edge_type)
            lattice_edges.append(LatticeEdge(
                uuid=edge_uuid,
                source_id=source_uuid,
                target_id=target_uuid,
                type=e.edge_type,
                strength=e.strength,
                confidence=e.confidence,
                source_section=section_number,
                source_session_id=session_id,
                evidence=e.evidence,
            ))

        # Atomic batch persist
        label = "pyri_target" if mode == "shadow" else "user_lattice"
        graph_delta = await lattice_db.batch_upsert_nodes_and_edges(
            user_id=user_id,
            nodes=lattice_updates,
            edges=lattice_edges,
            session_id=session_id,
            section_number=section_number,
            label=label,
        )

        # Index new nodes in vector store
        try:
            vector_service = self._get_vector_service()
            for cn in calibrated_nodes:
                if cn.action == "CREATE":
                    class _TmpNode:
                        pass
                    tmp = _TmpNode()
                    tmp.uuid = name_to_uuid.get(cn.canonical_name, "")
                    tmp.canonical_name = cn.canonical_name
                    tmp.display_name = cn.display_name
                    tmp.description = cn.description
                    tmp.node_type = cn.node_type
                    tmp.confidence_alpha = cn.confidence_alpha
                    tmp.confidence_beta = cn.confidence_beta
                    tmp.prior_strength = cn.prior_strength
                    tmp.evidence_weight = cn.evidence_weight
                    tmp.generativity = cn.generativity
                    await vector_service.index_lattice_node(user_id, tmp)
        except Exception as e:
            logger.warning(f"Vector indexing failed (non-fatal): {e}")

        logger.info(
            f"Stage 6: persisted {len(graph_delta.created_nodes)} new nodes, "
            f"{len(graph_delta.updated_nodes)} updated, "
            f"{len(graph_delta.created_edges)} new edges"
        )
        return graph_delta


# =============================================================================
# MODULE-LEVEL CONVENIENCE FUNCTION
# =============================================================================

_pipeline_instance: Optional[UnifiedGraphUpdatePipeline] = None


def get_pipeline() -> UnifiedGraphUpdatePipeline:
    """Get the pipeline singleton."""
    global _pipeline_instance
    if _pipeline_instance is None:
        _pipeline_instance = UnifiedGraphUpdatePipeline()
    return _pipeline_instance
