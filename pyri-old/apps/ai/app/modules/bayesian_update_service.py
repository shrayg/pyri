"""
Bayesian Update Service (PYR-39).

This module implements the three-step Bayesian update mechanism per ADR-014:
1. Query Relevant Prior (deterministic vector search)
2. LLM Judges Bayesian Update (5 possible outcomes)
3. Apply to Graph (deterministic operations)

The BayesianUpdateService is the CORE mechanism governing ALL Lattice operations.

Prior + Evidence = Posterior

Five Possible Posterior Outcomes:
1. no_change — Evidence doesn't shift the prior meaningfully
2. property_update — Evidence changes node properties
3. confidence_update — Evidence changes Pyri's certainty
4. new_node — Evidence introduces concept not in prior
5. new_edge — Evidence reveals relationship not in prior

@see PYR-39 BayesianUpdateService (ADR-014 Core)
@see ADR-014 Bayesian Update as Core Mechanism
"""

import uuid
import time
import json
from datetime import datetime
from typing import List, Dict, Any, Optional, Literal

import logging
import dspy
from anthropic import AsyncAnthropic

from ..config import config
from ..schemas import LatticeNodeCompat as LatticeNodeLegacy
from ..logging_middleware import mlflow_logger
from .vector_search import get_vector_search_service, VectorSearchService
from .graph_update_pipeline import get_pipeline

logger = logging.getLogger(__name__)


# =============================================================================
# TYPE DEFINITIONS
# =============================================================================

BayesianOutcome = Literal[
    "no_change",
    "property_update",
    "confidence_update",
    "new_node",
    "new_edge",
]


# =============================================================================
# BAYESIAN UPDATE DSPy SIGNATURE
# =============================================================================

class BayesianUpdateSignature(dspy.Signature):
    """
    Bayesian Update Judgment Signature.

    Given the user's current Lattice state (prior) and new evidence from a reading
    interaction, determine how to update the mental model graph.

    You are Pyri, a Socratic reading companion. Your job is to track the user's
    mental models as they read. Every user interaction provides evidence about
    their understanding.

    The five possible outcomes:
    1. no_change — The evidence doesn't meaningfully shift our understanding
    2. property_update — Update properties (confidence_alpha, confidence_beta, evidence_weight, generativity) of existing nodes
    3. confidence_update — Update Pyri's certainty about assessment (rare)
    4. new_node — Create a new concept node (user encountered something not in their Lattice)
    5. new_edge — Create a new relationship between concepts

    Guidelines:
    - A highlight typically shows engagement → modest confidence_alpha increase
    - A question shows curiosity → evidence_weight/generativity increase
    - A comment making connections → possibly new_edge
    - If concept not in prior → new_node
    - Only use no_change when evidence truly adds nothing
    """

    prior: str = dspy.InputField(
        desc="Current Lattice state: relevant nodes with their properties"
    )
    evidence: str = dspy.InputField(
        desc="User interaction: type (highlight/question/comment), content, context"
    )

    reasoning: str = dspy.OutputField(
        desc="Brief explanation of why this update is appropriate"
    )
    outcome: str = dspy.OutputField(
        desc="One of: no_change, property_update, confidence_update, new_node, new_edge"
    )
    node_updates: str = dspy.OutputField(
        desc="JSON array of node updates: [{node_id, delta_confidence_alpha, delta_evidence_weight, delta_generativity}]"
    )
    new_nodes: str = dspy.OutputField(
        desc="JSON array of new nodes: [{name, confidence_alpha, confidence_beta, prior_strength, evidence_weight, generativity}]"
    )
    new_edges: str = dspy.OutputField(
        desc="JSON array of new edges: [{source, target, relationship}]"
    )


# =============================================================================
# BAYESIAN UPDATE SERVICE
# =============================================================================

class BayesianUpdateService:
    """
    Service implementing the three-step Bayesian update mechanism.

    Step 1: Query Relevant Prior (deterministic)
    Step 2: LLM Judges Bayesian Update (5 outcomes)
    Step 3: Apply to Graph (deterministic)
    """

    def __init__(self):
        """Initialize the BayesianUpdateService."""
        self.model_config = config.lattice_update
        self.vector_service = get_vector_search_service()

        # Initialize Anthropic client for Step 2
        self.anthropic = AsyncAnthropic()
        self.model = self.model_config.model

    async def _index_user_lattice(
        self, user_id: str, lattice: List[LatticeNodeLegacy]
    ) -> None:
        """
        Index user's Lattice nodes for vector search.

        Called at session start to enable Step 1 queries.
        """
        for node in lattice:
            await self.vector_service.index_node(user_id, node)

    async def query_relevant_prior(
        self,
        user_id: str,
        evidence: str,
        top_k: int = 5,
        min_score: float = 0.3,
    ) -> List[Dict[str, Any]]:
        """
        Step 1: Query Relevant Prior (deterministic).

        Uses vector similarity search to find nodes related to the evidence.

        Args:
            user_id: The user's ID
            evidence: The content to find relevant nodes for
            top_k: Maximum nodes to return
            min_score: Minimum similarity threshold

        Returns:
            List of relevant nodes with properties and scores
        """
        return await self.vector_service.query_relevant_prior(
            user_id=user_id,
            query=evidence,
            top_k=top_k,
            min_score=min_score,
        )

    async def llm_judge_bayesian_update(
        self,
        prior: List[Dict[str, Any]],
        evidence: Dict[str, Any],
    ) -> Dict[str, Any]:
        """
        Step 2: LLM Judges Bayesian Update.

        Uses frontier LLM to determine posterior outcome.

        Args:
            prior: Relevant Lattice nodes from Step 1
            evidence: User interaction (type, content, context)

        Returns:
            BayesianUpdate with outcome and changes
        """
        start_time = time.time()

        # Format prior for LLM
        prior_str = self._format_prior_for_llm(prior)
        evidence_str = self._format_evidence_for_llm(evidence)

        # Build prompt
        system_prompt = """You are Pyri, a Socratic reading companion that tracks user mental models.

Given the user's current Lattice state (prior) and new evidence from a reading interaction, determine how to update their mental model graph.

IMPORTANT: Return your response as valid JSON with these fields:
- reasoning: string explaining your decision
- outcome: one of "no_change", "property_update", "confidence_update", "new_node", "new_edge"
- node_updates: array of {node_id, delta_confidence_alpha?, delta_evidence_weight?, delta_generativity?}
- new_nodes: array of {name, confidence_alpha, confidence_beta, prior_strength, evidence_weight, generativity}
- new_edges: array of {source, target, relationship}

Guidelines:
- Highlight → modest confidence_alpha increase (+0.5 to +1.0)
- Question → shows curiosity, increase evidence_weight/generativity
- Comment making connections → possibly new_edge
- If concept NOT in prior → new_node with initial values (alpha=1.0, beta=1.0, prior_strength=0.0, evidence_weight=0.1, generativity=0.0)
- Only use no_change when evidence truly adds nothing"""

        user_prompt = f"""## PRIOR (Current Lattice State)
{prior_str}

## EVIDENCE (User Interaction)
{evidence_str}

Based on this prior and evidence, determine the Bayesian posterior update.
Return your response as valid JSON."""

        # Call Anthropic
        try:
            response = await self.anthropic.messages.create(
                model=self.model,
                max_tokens=1000,
                system=system_prompt,
                messages=[{"role": "user", "content": user_prompt}],
            )

            response_text = response.content[0].text

            # Parse JSON response
            result = self._parse_llm_response(response_text)

            latency_ms = int((time.time() - start_time) * 1000)

            # Log to MLflow
            await mlflow_logger.log_llm_call(
                task_name="bayesianUpdate",
                provider="anthropic",
                model=self.model,
                temperature=0,
                max_output_tokens=1000,
                system_prompt=system_prompt,
                user_prompt=user_prompt,
                response=response_text,
                input_tokens=response.usage.input_tokens,
                output_tokens=response.usage.output_tokens,
                latency_ms=latency_ms,
                session_id=evidence.get("session_id", "unknown"),
                success=True,
                error_message=None,
            )

            return result

        except Exception as e:
            print(f"[BayesianUpdateService] LLM Error: {e}")
            # Return no_change on error
            return {
                "reasoning": f"LLM error: {str(e)}",
                "outcome": "no_change",
                "node_updates": [],
                "new_nodes": [],
                "new_edges": [],
            }

    def _format_prior_for_llm(self, prior: List[Dict[str, Any]]) -> str:
        """Format prior nodes for LLM context."""
        if not prior:
            return "No relevant nodes in the user's current Lattice."

        lines = []
        for node in prior:
            alpha = node.get('confidence_alpha', 1.0)
            beta = node.get('confidence_beta', 1.0)
            confidence = alpha / (alpha + beta) if (alpha + beta) > 0 else 0.5
            lines.append(f"- **{node['name']}** (id: {node['node_id']})")
            lines.append(f"  - Similarity score: {node['score']:.2f}")
            lines.append(f"  - Confidence: {confidence:.2f} (alpha={alpha:.1f}, beta={beta:.1f})")
            lines.append(f"  - Evidence weight: {node.get('evidence_weight', 0.0):.2f}")
            lines.append(f"  - Generativity: {node.get('generativity', 0.0):.2f}")
        return "\n".join(lines)

    def _format_evidence_for_llm(self, evidence: Dict[str, Any]) -> str:
        """Format evidence for LLM context."""
        lines = [
            f"Type: {evidence.get('type', 'unknown')}",
            f"Content: {evidence.get('content', '')}",
        ]
        if evidence.get("chapter_context"):
            lines.append(f"Chapter context: {evidence['chapter_context']}")
        return "\n".join(lines)

    def _parse_llm_response(self, response_text: str) -> Dict[str, Any]:
        """Parse LLM JSON response."""
        # Valid outcomes per ADR-014
        VALID_OUTCOMES = {"no_change", "property_update", "confidence_update", "new_node", "new_edge"}

        try:
            # Try to extract JSON from response
            text = response_text.strip()

            # Find JSON object boundaries (handle markdown blocks, extra content)
            json_start = text.find('{')
            if json_start == -1:
                raise json.JSONDecodeError("No JSON object found", text, 0)

            # Find matching closing brace
            brace_count = 0
            json_end = json_start
            for i in range(json_start, len(text)):
                if text[i] == '{':
                    brace_count += 1
                elif text[i] == '}':
                    brace_count -= 1
                    if brace_count == 0:
                        json_end = i + 1
                        break

            text = text[json_start:json_end]

            result = json.loads(text)

            # Get and validate outcome
            raw_outcome = result.get("outcome", "no_change")

            # Normalize outcome - handle compound outcomes from LLM
            if raw_outcome in VALID_OUTCOMES:
                outcome = raw_outcome
            elif "new_node" in raw_outcome.lower() and "new_edge" in raw_outcome.lower():
                # LLM returned compound like "new_nodes_and_edge" - prioritize new_node
                outcome = "new_node"
            elif "new_node" in raw_outcome.lower():
                outcome = "new_node"
            elif "new_edge" in raw_outcome.lower():
                outcome = "new_edge"
            elif "property" in raw_outcome.lower() or "update" in raw_outcome.lower():
                outcome = "property_update"
            elif "confidence" in raw_outcome.lower():
                outcome = "confidence_update"
            else:
                print(f"[BayesianUpdateService] Unknown outcome '{raw_outcome}', defaulting to no_change")
                outcome = "no_change"

            # Validate and normalize
            return {
                "reasoning": result.get("reasoning", ""),
                "outcome": outcome,
                "node_updates": result.get("node_updates", []),
                "new_nodes": result.get("new_nodes", []),
                "new_edges": result.get("new_edges", []),
            }
        except json.JSONDecodeError as e:
            print(f"[BayesianUpdateService] JSON parse error: {e}")
            print(f"[BayesianUpdateService] Raw response: {response_text[:500]}")
            return {
                "reasoning": f"Failed to parse LLM response: {str(e)}",
                "outcome": "no_change",
                "node_updates": [],
                "new_nodes": [],
                "new_edges": [],
            }

    async def apply_bayesian_update(
        self,
        user_id: str,
        update: Dict[str, Any],
        shadow_nodes: Optional[List[Dict[str, Any]]] = None,
    ) -> Dict[str, Any]:
        """
        Step 3: Apply to Graph (deterministic).

        Executes the LLM's judgment on the Lattice graph.

        Args:
            user_id: The user's ID
            update: BayesianUpdate from Step 2
            shadow_nodes: Optional shadow nodes to check for achievement

        Returns:
            Result with applied changes and event ID
        """
        event_id = str(uuid.uuid4())
        applied_changes = []
        errors = []
        shadow_updates = []

        outcome = update.get("outcome", "no_change")

        # Apply node updates
        if outcome == "property_update" and update.get("node_updates"):
            for node_update in update["node_updates"]:
                try:
                    node_id = node_update.get("node_id")
                    if not node_id:
                        continue

                    # Apply deltas to in-memory store via vector service
                    # (In production, this would update Neo4j/Graphiti)
                    applied_changes.append({
                        "type": "property_updated",
                        "node_id": node_id,
                        "deltas": {
                            k: v for k, v in node_update.items()
                            if k.startswith("delta_")
                        },
                    })
                except Exception as e:
                    errors.append(f"Failed to update node {node_update.get('node_id')}: {e}")

        # Create new nodes
        if outcome == "new_node" and update.get("new_nodes"):
            for new_node in update["new_nodes"]:
                try:
                    node_id = new_node.get("id") or str(uuid.uuid4())
                    node = LatticeNodeLegacy(
                        id=node_id,
                        name=new_node.get("name", "Unknown"),
                        confidence_alpha=new_node.get("confidence_alpha", 1.0),
                        confidence_beta=new_node.get("confidence_beta", 1.0),
                        prior_strength=new_node.get("prior_strength", 0.0),
                        evidence_weight=new_node.get("evidence_weight", 0.1),
                        generativity=new_node.get("generativity", 0.0),
                        last_updated=datetime.utcnow(),
                    )
                    await self.vector_service.index_node(user_id, node)

                    applied_changes.append({
                        "type": "node_created",
                        "node_id": node_id,
                        "name": new_node.get("name"),
                    })
                except Exception as e:
                    errors.append(f"Failed to create node {new_node.get('name')}: {e}")

        # Create new edges
        if outcome == "new_edge" and update.get("new_edges"):
            for new_edge in update["new_edges"]:
                # For FUT, we track edges but don't have full edge store
                applied_changes.append({
                    "type": "edge_created",
                    "source": new_edge.get("source"),
                    "target": new_edge.get("target"),
                    "relationship": new_edge.get("relationship"),
                })

        # Check shadow node status updates
        if shadow_nodes:
            for shadow in shadow_nodes:
                shadow_id = shadow.get("id")
                related_node_id = shadow.get("related_user_node")

                # Check if any update to related node exceeds prediction
                for change in applied_changes:
                    if change.get("node_id") == related_node_id:
                        # If update brings node above prediction, mark achieved
                        deltas = change.get("deltas", {})
                        if deltas.get("delta_confidence_alpha", 0) > 0:
                            # Simplified check: any improvement counts
                            shadow_updates.append({
                                "id": shadow_id,
                                "new_status": "achieved",
                            })

        return {
            "success": len(errors) == 0,
            "event_id": event_id,
            "applied_changes": applied_changes,
            "shadow_updates": shadow_updates,
            "errors": errors if errors else None,
        }

    async def apply_pipeline_update(
        self,
        user_id: str,
        session_id: str,
        trigger: Dict[str, Any],
        current_lattice: List[LatticeNodeLegacy],
        lattice_db=None,
    ) -> Dict[str, Any]:
        """
        Apply update via the unified 6-stage pipeline (WS-4, lattice mode).

        Lattice mode skips DISTILL stage and uses highlight text directly.
        Falls back to legacy 3-step process on failure.
        """
        try:
            pipeline = get_pipeline()

            # Convert legacy nodes to pipeline format
            from ..models.lattice_schema import LatticeNode as PipelineLatticeNode, generate_lattice_node_uuid

            existing_graph = []
            for node in current_lattice:
                existing_graph.append(PipelineLatticeNode(
                    uuid=generate_lattice_node_uuid(user_id, node.name.lower().strip()),
                    user_id=user_id,
                    canonical_name=node.name.lower().strip().replace(" ", "_").replace("-", "_"),
                    display_name=node.name,
                    confidence_alpha=getattr(node, 'confidence_alpha', 1.0),
                    confidence_beta=getattr(node, 'confidence_beta', 1.0),
                    prior_strength=getattr(node, 'prior_strength', 0.0),
                    evidence_weight=getattr(node, 'evidence_weight', 0.1),
                    generativity=getattr(node, 'generativity', 0.0),
                    source_session_id=session_id,
                ))

            result = await pipeline.unified_graph_update(
                section_text=trigger.get("content", ""),
                user_id=user_id,
                session_id=session_id,
                section_number=trigger.get("section_number", 0),
                mode="lattice",
                existing_graph=existing_graph,
                chapter_context={"thesis": trigger.get("chapter_context", ""), "classification": ""},
                lattice_db=lattice_db,
            )

            # Convert pipeline result to legacy format
            applied_changes = []
            for cn in result.nodes:
                if cn.action == "CREATE":
                    applied_changes.append({
                        "type": "node_created",
                        "node_id": str(uuid.uuid4()),
                        "name": cn.display_name,
                    })
                elif cn.action == "UPDATE":
                    applied_changes.append({
                        "type": "property_updated",
                        "node_id": cn.existing_uuid or cn.canonical_name,
                        "deltas": {
                            "delta_confidence_alpha": cn.confidence_alpha,
                            "delta_evidence_weight": cn.evidence_weight,
                            "delta_generativity": cn.generativity,
                        },
                    })

            for e in result.edges:
                applied_changes.append({
                    "type": "edge_created",
                    "source": e.source_name,
                    "target": e.target_name,
                    "relationship": e.edge_type,
                })

            # Reconstruct updated lattice
            updated_lattice = list(current_lattice)
            for cn in result.nodes:
                if cn.action == "CREATE":
                    updated_lattice.append(LatticeNodeLegacy(
                        id=str(uuid.uuid4()),
                        name=cn.display_name,
                        confidence_alpha=cn.confidence_alpha,
                        confidence_beta=cn.confidence_beta,
                        prior_strength=cn.prior_strength,
                        evidence_weight=cn.evidence_weight,
                        generativity=cn.generativity,
                        last_updated=datetime.utcnow(),
                    ))

            return {
                "success": True,
                "event_id": str(uuid.uuid4()),
                "applied_changes": applied_changes,
                "shadow_updates": [],
                "pipeline_result": {
                    "nodes": len(result.nodes),
                    "edges": len(result.edges),
                    "timings": result.stage_timings,
                },
                "updated_lattice": [n.model_dump(mode='json') for n in updated_lattice],
            }

        except Exception as e:
            print(f"[BayesianUpdateService] Pipeline failed: {e}")
            raise

    async def process_trigger(
        self,
        user_id: str,
        session_id: str,
        trigger: Dict[str, Any],
        current_lattice: List[LatticeNodeLegacy],
        shadow_nodes: Optional[List[Dict[str, Any]]] = None,
        lattice_db=None,
    ) -> Dict[str, Any]:
        """
        Orchestration: Full Bayesian update pipeline.

        trigger → Step 1 → Step 2 → Step 3 → result

        Args:
            user_id: The user's ID
            session_id: Current session ID
            trigger: User interaction trigger
            current_lattice: Current Lattice state
            shadow_nodes: Optional shadow nodes for achievement tracking
            lattice_db: LatticeDatabase instance for Neo4j persistence

        Returns:
            Full result with update and changes
        """
        start_time = time.time()

        try:
            # Fetch current lattice from Neo4j if not provided by caller
            if not current_lattice and lattice_db:
                logger.info(f"Fetching current lattice from Neo4j for user {user_id}")
                neo4j_nodes = await lattice_db.get_user_lattice(user_id)
                current_lattice = [
                    LatticeNodeLegacy(
                        id=n.uuid,
                        name=n.display_name,
                        confidence_alpha=n.confidence_alpha,
                        confidence_beta=n.confidence_beta,
                        prior_strength=n.prior_strength,
                        evidence_weight=n.evidence_weight,
                        generativity=n.generativity,
                        last_updated=n.updated_at or n.created_at or datetime.utcnow(),
                    )
                    for n in neo4j_nodes
                ]
                logger.info(f"Fetched {len(current_lattice)} lattice nodes from Neo4j")

            # Ensure lattice is indexed
            await self._index_user_lattice(user_id, current_lattice)

            # Always use the unified pipeline — no legacy fallback
            pipeline_result = await self.apply_pipeline_update(
                user_id=user_id,
                session_id=session_id,
                trigger=trigger,
                current_lattice=current_lattice,
                lattice_db=lattice_db,
            )
            if pipeline_result is None:
                raise RuntimeError("Pipeline returned None — no silent fallback allowed")
            pipeline_result["latency_ms"] = int((time.time() - start_time) * 1000)
            return pipeline_result

        except Exception as e:
            logger.error(f"Bayesian update FAILED for session {session_id}: {e}", exc_info=True)
            return {
                "success": False,
                "error": str(e),
                "bayesian_update": None,
                "applied_changes": [],
                "shadow_updates": [],
                "updated_lattice": [n.model_dump(mode='json') for n in current_lattice],
            }


# =============================================================================
# SINGLETON INSTANCE
# =============================================================================

_bayesian_update_service: Optional[BayesianUpdateService] = None


def get_bayesian_update_service() -> BayesianUpdateService:
    """Get the BayesianUpdateService singleton."""
    global _bayesian_update_service
    if _bayesian_update_service is None:
        _bayesian_update_service = BayesianUpdateService()
    return _bayesian_update_service
