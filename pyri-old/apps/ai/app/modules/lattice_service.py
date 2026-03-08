"""
LatticeService: Knowledge Graph Service for User's Mental Model

Manages the user's Lattice - their personal knowledge graph of concepts.
Provides CRUD operations for nodes and edges, with future Graphiti integration.

@see PYR-23 LatticeService
"""

import uuid
import time
from datetime import datetime
from typing import Optional, List, Dict, Any

from ..config import config
from ..schemas import (
    LatticeNode,
    LatticeUpdateRequest,
    LatticeUpdateOutput,
    LatticeChange,
)
from ..logging_middleware import mlflow_logger


# =============================================================================
# IN-MEMORY STORE (Mock for Graphiti)
# =============================================================================

class InMemoryLatticeStore:
    """
    In-memory storage for Lattice nodes.

    This is a mock implementation that will be replaced with Graphiti
    or another graph database in production.
    """

    def __init__(self):
        # user_id -> {node_id -> LatticeNode}
        self._stores: Dict[str, Dict[str, Dict[str, Any]]] = {}

    def get_user_lattice(self, user_id: str) -> List[Dict[str, Any]]:
        """Get all nodes for a user."""
        if user_id not in self._stores:
            return []
        return list(self._stores[user_id].values())

    def get_node(self, user_id: str, node_id: str) -> Optional[Dict[str, Any]]:
        """Get a specific node."""
        if user_id not in self._stores:
            return None
        return self._stores[user_id].get(node_id)

    def find_by_name(self, user_id: str, name: str) -> Optional[Dict[str, Any]]:
        """Find a node by name."""
        if user_id not in self._stores:
            return None
        for node in self._stores[user_id].values():
            if node.get("name", "").lower() == name.lower():
                return node
        return None

    def upsert_node(self, user_id: str, node: Dict[str, Any]) -> Dict[str, Any]:
        """Create or update a node."""
        if user_id not in self._stores:
            self._stores[user_id] = {}

        node_id = node.get("id") or str(uuid.uuid4())
        node["id"] = node_id
        node["last_updated"] = datetime.utcnow().isoformat()

        self._stores[user_id][node_id] = node
        return node

    def update_node_properties(
        self, user_id: str, node_id: str, updates: Dict[str, Any]
    ) -> Optional[Dict[str, Any]]:
        """Update specific properties of a node."""
        node = self.get_node(user_id, node_id)
        if not node:
            return None

        for key, value in updates.items():
            if key == "properties" and isinstance(value, dict):
                # Merge property deltas
                if "properties" not in node:
                    node["properties"] = {}
                for prop_key, prop_delta in value.items():
                    if isinstance(prop_delta, (int, float)):
                        current = node["properties"].get(prop_key, 0.5)
                        # Clamp between 0 and 1
                        node["properties"][prop_key] = max(0, min(1, current + prop_delta))
            else:
                node[key] = value

        node["last_updated"] = datetime.utcnow().isoformat()
        self._stores[user_id][node_id] = node
        return node

    def delete_node(self, user_id: str, node_id: str) -> bool:
        """Delete a node."""
        if user_id not in self._stores:
            return False
        if node_id not in self._stores[user_id]:
            return False
        del self._stores[user_id][node_id]
        return True


# =============================================================================
# LATTICE SERVICE
# =============================================================================

class LatticeService:
    """
    Service for managing user's knowledge Lattice.

    The Lattice is a graph where:
    - Nodes represent concepts the user is learning
    - Each node has V3 properties (confidence_alpha, confidence_beta, prior_strength, evidence_weight, generativity)
    - Edges represent relationships between concepts

    This service:
    1. Tracks concept understanding via node properties
    2. Updates the lattice based on user interactions
    3. Provides context for response generation
    """

    def __init__(self):
        """Initialize the LatticeService."""
        self.model_config = config.lattice_update
        self.store = InMemoryLatticeStore()
        self.provider = self._get_provider()

    def _get_provider(self) -> str:
        """Determine provider from model name."""
        model = self.model_config.model
        if "claude" in model:
            return "anthropic"
        elif "gpt" in model:
            return "openai"
        elif "gemini" in model:
            return "google"
        return "openrouter"

    def get_user_lattice(self, user_id: str) -> List[LatticeNode]:
        """
        Get the user's complete Lattice.

        Args:
            user_id: The user's ID

        Returns:
            List of LatticeNode objects
        """
        nodes = self.store.get_user_lattice(user_id)
        return [self._dict_to_node(n) for n in nodes]

    def _dict_to_node(self, data: Dict[str, Any]) -> LatticeNode:
        """Convert dict to LatticeNode."""
        props = data.get("properties", {})
        return LatticeNode(
            id=data.get("id", str(uuid.uuid4())),
            name=data.get("name", "Unknown"),
            confidence_alpha=props.get("confidence_alpha", 1.0),
            confidence_beta=props.get("confidence_beta", 1.0),
            prior_strength=props.get("prior_strength", 0.0),
            evidence_weight=props.get("evidence_weight", 0.0),
            generativity=props.get("generativity", 0.0),
            last_updated=datetime.fromisoformat(
                data.get("last_updated", datetime.utcnow().isoformat())
            ),
        )

    def _node_to_dict(self, node: LatticeNode) -> Dict[str, Any]:
        """Convert LatticeNode to dict."""
        return {
            "id": node.id,
            "name": node.name,
            "properties": {
                "confidence_alpha": node.confidence_alpha,
                "confidence_beta": node.confidence_beta,
                "prior_strength": node.prior_strength,
                "evidence_weight": node.evidence_weight,
                "generativity": node.generativity,
            },
            "last_updated": node.last_updated.isoformat(),
        }

    def _compute_updates(
        self,
        current_lattice: List[LatticeNode],
        interaction: Dict[str, Any],
    ) -> List[LatticeChange]:
        """
        Compute lattice updates based on an interaction.

        This is a simplified heuristic approach. In production,
        this could be enhanced with LLM-based reasoning.
        """
        changes = []
        concepts_involved = interaction.get("concepts_involved", [])
        trigger_type = interaction.get("type", "highlight")

        # Map existing nodes by name for quick lookup
        existing_by_name = {n.name.lower(): n for n in current_lattice}

        for concept_name in concepts_involved:
            existing_node = existing_by_name.get(concept_name.lower())

            if existing_node:
                # Update existing node
                # Determine property deltas based on interaction type
                property_deltas = self._get_property_deltas(trigger_type)

                new_alpha = max(1.0, existing_node.confidence_alpha + property_deltas.get("confidence_alpha", 0))
                new_evidence_weight = max(0, min(1,
                    existing_node.evidence_weight + property_deltas.get("evidence_weight", 0)
                ))
                new_generativity = max(0, min(1,
                    existing_node.generativity + property_deltas.get("generativity", 0)
                ))

                changes.append(LatticeChange(
                    node_id=existing_node.id,
                    node_name=existing_node.name,
                    change_type="updated",
                    previous_values={
                        "confidence_alpha": existing_node.confidence_alpha,
                        "confidence_beta": existing_node.confidence_beta,
                        "evidence_weight": existing_node.evidence_weight,
                        "generativity": existing_node.generativity,
                    },
                    new_values={
                        "confidence_alpha": new_alpha,
                        "confidence_beta": existing_node.confidence_beta,
                        "prior_strength": existing_node.prior_strength,
                        "evidence_weight": new_evidence_weight,
                        "generativity": new_generativity,
                    },
                    reason=f"Updated based on {trigger_type} interaction",
                ))
            else:
                # Create new node
                new_id = str(uuid.uuid4())
                initial_props = self._get_initial_properties(trigger_type)

                changes.append(LatticeChange(
                    node_id=new_id,
                    node_name=concept_name,
                    change_type="created",
                    previous_values=None,
                    new_values={
                        "id": new_id,
                        "name": concept_name,
                        "confidence_alpha": initial_props.get("confidence_alpha", 1.0),
                        "confidence_beta": initial_props.get("confidence_beta", 1.0),
                        "prior_strength": initial_props.get("prior_strength", 0.0),
                        "evidence_weight": initial_props.get("evidence_weight", 0.0),
                        "generativity": initial_props.get("generativity", 0.0),
                    },
                    reason=f"New concept from {trigger_type} interaction",
                ))

        return changes

    def _get_property_deltas(self, trigger_type: str) -> Dict[str, float]:
        """Get property deltas based on interaction type."""
        deltas = {
            "highlight": {"confidence_alpha": 0.5, "evidence_weight": 0.02, "generativity": 0.01},
            "question": {"confidence_alpha": 0.3, "evidence_weight": 0.05, "generativity": 0.03},
            "comment": {"confidence_alpha": 0.4, "evidence_weight": 0.03, "generativity": 0.05},
            "pyri_initiated": {"confidence_alpha": 0.2, "evidence_weight": 0.02, "generativity": 0.02},
        }
        return deltas.get(trigger_type, {"confidence_alpha": 0.2, "evidence_weight": 0.02, "generativity": 0.02})

    def _get_confidence_alpha_delta(self, trigger_type: str) -> float:
        """Get confidence alpha delta based on interaction type."""
        deltas = {
            "highlight": 0.5,
            "question": 0.3,
            "comment": 0.8,
            "pyri_initiated": 0.2,
        }
        return deltas.get(trigger_type, 0.2)

    def _get_initial_properties(self, trigger_type: str) -> Dict[str, float]:
        """Get initial properties for a new node based on how it was discovered."""
        initial = {
            "highlight": {"confidence_alpha": 1.5, "confidence_beta": 1.0, "prior_strength": 0.0, "evidence_weight": 0.1, "generativity": 0.0},
            "question": {"confidence_alpha": 1.3, "confidence_beta": 1.0, "prior_strength": 0.0, "evidence_weight": 0.15, "generativity": 0.05},
            "comment": {"confidence_alpha": 1.5, "confidence_beta": 1.0, "prior_strength": 0.0, "evidence_weight": 0.2, "generativity": 0.1},
            "pyri_initiated": {"confidence_alpha": 1.0, "confidence_beta": 1.0, "prior_strength": 0.0, "evidence_weight": 0.05, "generativity": 0.0},
        }
        return initial.get(trigger_type, {"confidence_alpha": 1.0, "confidence_beta": 1.0, "prior_strength": 0.0, "evidence_weight": 0.1, "generativity": 0.0})

    async def update_lattice(self, request: LatticeUpdateRequest) -> LatticeUpdateOutput:
        """
        Update the user's Lattice based on an interaction.

        Args:
            request: The lattice update request

        Returns:
            LatticeUpdateOutput with updated lattice and changes
        """
        start_time = time.time()
        run_id = f"lattice-{uuid.uuid4().hex[:12]}"

        # Compute changes
        interaction_dict = {
            "type": request.interaction_type,
            "signal": request.interaction_signal,
            "content": request.interaction_content,
            "concepts_involved": request.concepts_involved,
            "pyri_response": request.pyri_response,
            "intervention_type": request.intervention_type,
        }

        changes = self._compute_updates(request.current_lattice, interaction_dict)

        # Apply changes to store
        for change in changes:
            if change.change_type == "created":
                self.store.upsert_node(request.user_id, {
                    "id": change.node_id,
                    "name": change.node_name,
                    "properties": {
                        "confidence_alpha": change.new_values.get("confidence_alpha", 1.0),
                        "confidence_beta": change.new_values.get("confidence_beta", 1.0),
                        "prior_strength": change.new_values.get("prior_strength", 0.0),
                        "evidence_weight": change.new_values.get("evidence_weight", 0.0),
                        "generativity": change.new_values.get("generativity", 0.0),
                    },
                })
            elif change.change_type == "updated":
                self.store.update_node_properties(
                    request.user_id,
                    change.node_id,
                    {
                        "properties": {
                            "confidence_alpha": change.new_values.get("confidence_alpha", 1.0),
                            "confidence_beta": change.new_values.get("confidence_beta", 1.0),
                            "prior_strength": change.new_values.get("prior_strength", 0.0),
                            "evidence_weight": change.new_values.get("evidence_weight", 0.0),
                            "generativity": change.new_values.get("generativity", 0.0),
                        }
                    }
                )

        # Get updated lattice
        updated_nodes = self.get_user_lattice(request.user_id)

        # Include any nodes from request that weren't updated
        existing_ids = {n.id for n in updated_nodes}
        for node in request.current_lattice:
            if node.id not in existing_ids:
                self.store.upsert_node(request.user_id, self._node_to_dict(node))
                updated_nodes.append(node)

        latency_ms = int((time.time() - start_time) * 1000)

        # Log to MLflow
        await mlflow_logger.log_llm_call(
            task_name="latticeUpdate",
            provider=self.provider,
            model=self.model_config.model,
            temperature=0,  # Deterministic updates
            max_output_tokens=0,
            system_prompt="N/A - Heuristic update",
            user_prompt=str(interaction_dict),
            response=str([c.model_dump() for c in changes]),
            input_tokens=0,
            output_tokens=0,
            latency_ms=latency_ms,
            session_id=request.session_id,
            success=True,
            error_message=None,
        )

        return LatticeUpdateOutput(
            updated_lattice=updated_nodes,
            changes=changes,
            run_id=run_id,
            latency_ms=latency_ms,
            model=self.model_config.model,
        )


# =============================================================================
# SINGLETON INSTANCE
# =============================================================================

_lattice_service: Optional[LatticeService] = None


def get_lattice_service() -> LatticeService:
    """Get the LatticeService singleton."""
    global _lattice_service
    if _lattice_service is None:
        _lattice_service = LatticeService()
    return _lattice_service
