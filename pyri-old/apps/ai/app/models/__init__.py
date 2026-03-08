"""
Lattice and Shadow Graph models for Journey 2.

This module exports Pydantic models for the user's mental model graph (Lattice)
and Pyri's prediction system (Shadow Graph).
"""

from .lattice_schema import (
    # Enums
    TargetStatus,

    # UUID Generation
    generate_lattice_node_uuid,
    generate_target_uuid,
    generate_shadow_target_uuid,
    generate_edge_uuid,

    # Core Lattice Models
    LatticeNode,
    LatticeNodeCreate,
    LatticeUpdate,
    LatticeEdge,

    # Shadow Graph Models
    PyriTarget,
    PyriTargetCreate,

    # Relationship Models
    TargetsRelationship,

    # API Request/Response Models
    LatticeResponse,
    LatticeQueryRequest,
    LatticeUpdateRequest,
    LatticeUpdateResponse,
    ShadowGraphRequest,
    ShadowGraphResponse,
    DeltaReportResponse,
    GraphDelta,
    GapsResponse,
    AchieveTargetRequest,
    AchieveTargetResponse,

    # Evolution Tracking
    LatticeEvolutionStep,
    LatticeEvolutionHistory,

    # Health
    LatticeServiceHealth,
)

__all__ = [
    'TargetStatus',
    'generate_lattice_node_uuid',
    'generate_target_uuid',
    'generate_shadow_target_uuid',
    'generate_edge_uuid',
    'LatticeNode',
    'LatticeNodeCreate',
    'LatticeUpdate',
    'LatticeEdge',
    'PyriTarget',
    'PyriTargetCreate',
    'TargetsRelationship',
    'LatticeResponse',
    'LatticeQueryRequest',
    'LatticeUpdateRequest',
    'LatticeUpdateResponse',
    'ShadowGraphRequest',
    'ShadowGraphResponse',
    'DeltaReportResponse',
    'GraphDelta',
    'GapsResponse',
    'AchieveTargetRequest',
    'AchieveTargetResponse',
    'LatticeEvolutionStep',
    'LatticeEvolutionHistory',
    'LatticeServiceHealth',
]
