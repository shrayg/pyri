"""
Pydantic Schemas for DSPy Microservice API

Mirrors the TypeScript contracts in pyri_2025/contracts/journey2/services.ts

@see PYR-18 DSPy Microservice Setup
"""

from datetime import datetime
from typing import List, Optional, Dict, Any, Literal
from pydantic import BaseModel, Field


# =============================================================================
# COMMON TYPES
# =============================================================================

TriggerType = Literal["highlight", "question", "comment", "pyri_initiated"]
InterventionType = Literal[
    "acknowledge",
    "probe",
    "crystallize_hunch",
    "structural_explanation",
    "analogy_extension",
    "list_compression",
    "preview_question",
    "context_recall",
]


class LatticeNodeCompat(BaseModel):
    """Legacy node shape from PHP frontend. Use LatticeNode from lattice_schema for Neo4j operations."""
    id: str
    name: str
    confidence_alpha: float = Field(ge=0, default=1.0)
    confidence_beta: float = Field(ge=0, default=1.0)
    prior_strength: float = Field(ge=0, le=1, default=0.5)
    evidence_weight: float = Field(ge=0, le=1, default=0.5)
    generativity: float = Field(ge=0, le=1, default=0.0)
    last_updated: datetime


# Backward-compatible alias — legacy callers can still import LatticeNode from schemas
LatticeNode = LatticeNodeCompat


class ConversationTurn(BaseModel):
    """Single turn in the conversation history."""
    role: Literal["user", "pyri"]
    content: str
    timestamp: datetime
    trigger_type: Optional[TriggerType] = None


class KeyConcept(BaseModel):
    """Key concept extracted from chapter."""
    name: str
    description: str
    importance: Literal["critical", "important", "supplementary"]
    page_references: List[int] = []


class ChapterArgument(BaseModel):
    """Argument or claim from chapter."""
    claim: str
    supporting_evidence: List[str] = []
    page_reference: Optional[int] = None


class ReadingExample(BaseModel):
    """Example or illustration from chapter."""
    description: str
    illustrates_concept: str
    page_reference: Optional[int] = None


# =============================================================================
# RESPONSE GENERATION
# =============================================================================

class ResponseRequest(BaseModel):
    """Request for Pyri response generation."""
    session_id: str
    trigger_type: TriggerType
    trigger_content: str
    trigger_location: Optional[Dict[str, Any]] = None
    chapter_context: str
    user_lattice: List[LatticeNode]
    conversation_history: List[ConversationTurn]
    user_objective: Optional[str] = None
    chapter_preread: Optional[Dict[str, Any]] = None


class LatticeUpdate(BaseModel):
    """Update to apply to user's Lattice."""
    node_id: Optional[str] = None
    node_name: str
    delta_confidence_alpha: float = 0
    delta_confidence_beta: float = 0
    delta_prior_strength: float = 0
    delta_evidence_weight: float = 0
    delta_generativity: float = 0
    reason: str


class ResponseOutput(BaseModel):
    """Response from Pyri."""
    response_text: str
    intervention_type: InterventionType
    lattice_updates: List[LatticeUpdate] = []
    follow_up_question: Optional[str] = None
    run_id: str
    latency_ms: int
    model: str


# =============================================================================
# USER SKETCH (for personalization)
# =============================================================================

class UserSketch(BaseModel):
    """User's learning profile (Sketch) for personalization."""
    areas: List[str] = Field(
        default_factory=list,
        description="User's areas of interest/focus"
    )
    patterns: Optional[Dict[str, Any]] = Field(
        default=None,
        description="How the user learns (respondsWellTo, strugglesWith, readingPace, engagementStyle)"
    )
    active_objectives: List[str] = Field(
        default_factory=list,
        description="User's current active learning objectives"
    )


# =============================================================================
# OBJECTIVE INFERENCE
# =============================================================================

class ChapterProgressEntry(BaseModel):
    """Progress entry for a single chapter."""
    chapter_number: int
    progress_percentage: int


class ObjectiveInferenceRequest(BaseModel):
    """Request for objective inference."""
    user_id: int
    book_id: int
    book_title: str
    book_author: str
    book_description: Optional[str] = None
    current_chapter_id: int
    current_chapter_title: str
    current_reading_position: int = 0
    chapter_progress: List[ChapterProgressEntry] = Field(default_factory=list)
    user_message: Optional[str] = None


class ObjectiveInferenceResponse(BaseModel):
    """Response for objective inference."""
    objective: str
    model_used: str
    inference_time_ms: float


# =============================================================================
# CHAPTER PRE-READ
# =============================================================================

class ChapterPreReadRequest(BaseModel):
    """Request for chapter pre-read analysis."""
    chapter_id: str
    chapter_title: str
    chapter_text: str
    book_context: Optional[str] = None
    # Personalization context
    user_sketch: Optional[UserSketch] = Field(
        default=None,
        description="User's learning profile for personalized concept extraction"
    )
    user_objective: Optional[str] = Field(
        default=None,
        description="User's specific objective for this reading session"
    )
    user_lattice: Optional[List[LatticeNode]] = Field(
        default=None,
        description="User's current knowledge lattice for relevance weighting"
    )


class ChapterPreReadOutput(BaseModel):
    """Pre-read analysis of a chapter."""
    chapter_id: str
    key_concepts: List[KeyConcept]
    main_arguments: List[ChapterArgument]
    examples: List[ReadingExample]
    estimated_read_time_minutes: int
    difficulty_level: Literal["beginner", "intermediate", "advanced"]
    prerequisite_concepts: List[str]
    run_id: str
    latency_ms: int
    model: str


# =============================================================================
# TARGET DELTA
# =============================================================================

class TargetConcept(BaseModel):
    """Target concept for user to learn."""
    name: str
    importance: Literal["critical", "important", "supplementary"]
    current_lattice_node_id: Optional[str] = None
    expected_property_deltas: Dict[str, float]
    reason: str


class TargetConnection(BaseModel):
    """Target connection between concepts."""
    from_concept: str
    to_concept: str
    connection_type: Literal["builds_on", "contrasts_with", "example_of", "applies_to"]
    importance: Literal["must_grasp", "should_grasp", "nice_to_have"]


class EngagementSignal(BaseModel):
    """Expected engagement signal."""
    concept: str
    # Allow any string for expected_signals since LLM may return variants like "note", "annotation", etc.
    expected_signals: List[str] = []
    severity_if_missed: Literal["critical", "notable", "minor"] = "minor"


class TargetDeltaRequest(BaseModel):
    """Request for target delta construction."""
    session_id: str
    chapter_id: str
    chapter_preread: ChapterPreReadOutput
    user_lattice: List[LatticeNode]
    user_objective: Optional[str] = None
    reading_history: Optional[List[str]] = None


class TargetDeltaOutput(BaseModel):
    """Personalized learning targets for session."""
    chapter_id: str
    target_concepts: List[TargetConcept]
    target_connections: List[TargetConnection]
    engagement_signals: List[EngagementSignal]
    intervention_priority: List[str]
    run_id: str
    latency_ms: int
    model: str


# =============================================================================
# SUMMARY
# =============================================================================

class MirrorSection(BaseModel):
    """Mirror section of summary - what the user did."""
    highlights_count: int
    questions_count: int
    comments_count: int
    total_engagement_time_minutes: int
    key_moments: List[str]


class TargetDeltaSection(BaseModel):
    """Target delta section of summary - learning goals vs actuals."""
    concepts_targeted: int
    concepts_engaged: int
    concepts_missed: List[str]
    engagement_rate: float


class LatticeGrowthSection(BaseModel):
    """Lattice growth section of summary."""
    nodes_created: int
    nodes_updated: int
    connections_formed: int
    notable_updates: List[str]


class SketchUpdateSection(BaseModel):
    """Sketch update section of summary."""
    patterns_identified: List[str]
    objective_progress: Optional[str] = None
    recommendations: List[str]


class SummaryRequest(BaseModel):
    """Request for session summary generation."""
    session_id: str
    transcript: List[ConversationTurn]
    target_delta: Optional[TargetDeltaOutput] = None  # Optional if session wasn't prepared
    lattice_before: List[LatticeNode]
    lattice_after: List[LatticeNode]
    session_duration_minutes: int


class SummaryOutput(BaseModel):
    """Session summary with four sections."""
    session_id: str
    mirror: MirrorSection
    target_delta: TargetDeltaSection
    lattice_growth: LatticeGrowthSection
    sketch_updates: SketchUpdateSection
    overall_assessment: str
    run_id: str
    latency_ms: int
    model: str


# =============================================================================
# LATTICE UPDATE
# =============================================================================

class LatticeUpdateRequest(BaseModel):
    """Request for updating user's Lattice based on interaction."""
    user_id: str
    session_id: str
    current_lattice: List[LatticeNode]
    interaction_type: TriggerType
    interaction_signal: Optional[str] = None
    interaction_content: str
    concepts_involved: List[str]
    pyri_response: str
    intervention_type: str


class LatticeChange(BaseModel):
    """A single change to the Lattice."""
    node_id: str
    node_name: str
    change_type: Literal["created", "updated", "confidence_changed"]
    previous_values: Optional[Dict[str, Any]] = None
    new_values: Dict[str, Any]
    reason: str


class LatticeUpdateOutput(BaseModel):
    """Output from lattice update service."""
    updated_lattice: List[LatticeNode]
    changes: List[LatticeChange]
    run_id: str
    latency_ms: int
    model: str


# =============================================================================
# HEALTH CHECK
# =============================================================================

class HealthResponse(BaseModel):
    """Health check response."""
    status: Literal["healthy", "degraded", "unhealthy"]
    version: str
    timestamp: datetime
    mlflow_connected: bool
    redis_connected: bool
    neo4j_connected: bool = False
    posthog_enabled: bool = False


class StatsResponse(BaseModel):
    """Statistics response."""
    total_calls: int
    successful_calls: int
    failed_calls: int
    avg_latency_ms: float
    total_input_tokens: int
    total_output_tokens: int
    by_task: Dict[str, int]
    by_model: Dict[str, int]


# =============================================================================
# VECTOR SEARCH (PYR-40)
# =============================================================================

class VectorIndexRequest(BaseModel):
    """Request to index a node for vector search."""
    user_id: str
    node_id: str
    name: str
    confidence_alpha: float = Field(ge=0, default=1.0)
    confidence_beta: float = Field(ge=0, default=1.0)
    prior_strength: float = Field(ge=0, le=1, default=0.5)
    evidence_weight: float = Field(ge=0, le=1, default=0.5)
    generativity: float = Field(ge=0, le=1, default=0.0)


class VectorIndexResponse(BaseModel):
    """Response from indexing a node."""
    success: bool
    node_id: str
    message: Optional[str] = None


class VectorSearchRequest(BaseModel):
    """Request for vector similarity search."""
    user_id: str
    query: str
    top_k: int = Field(ge=1, le=100, default=5)


class VectorSearchResult(BaseModel):
    """Single search result."""
    node_id: str
    name: str
    score: float
    confidence_alpha: Optional[float] = None
    confidence_beta: Optional[float] = None
    prior_strength: Optional[float] = None
    evidence_weight: Optional[float] = None
    generativity: Optional[float] = None
    last_updated: Optional[str] = None


class VectorSearchResponse(BaseModel):
    """Response from vector search."""
    results: List[VectorSearchResult]
    query: str
    latency_ms: int


class QueryPriorRequest(BaseModel):
    """Request for Bayesian prior query (ADR-014 Step 1)."""
    user_id: str
    query: str
    top_k: int = Field(ge=1, le=100, default=5)
    min_score: float = Field(ge=0, le=1, default=0.3)


class QueryPriorResponse(BaseModel):
    """Response from prior query with enriched node data."""
    results: List[VectorSearchResult]
    query: str
    latency_ms: int


# =============================================================================
# BAYESIAN UPDATE (PYR-39)
# =============================================================================

class TriggerInput(BaseModel):
    """User trigger input for Bayesian update."""
    type: TriggerType
    content: str
    chapter_context: Optional[str] = None
    location: Optional[Dict[str, Any]] = None


class NodeUpdateResult(BaseModel):
    """Result of a node property update."""
    node_id: str
    delta_confidence_alpha: Optional[float] = None
    delta_confidence_beta: Optional[float] = None
    delta_prior_strength: Optional[float] = None
    delta_evidence_weight: Optional[float] = None
    delta_generativity: Optional[float] = None


class NewNodeResult(BaseModel):
    """Result of a new node creation."""
    id: Optional[str] = None
    name: str
    confidence_alpha: float = Field(ge=0, default=1.0)
    confidence_beta: float = Field(ge=0, default=1.0)
    prior_strength: float = Field(ge=0, le=1, default=0.3)
    evidence_weight: float = Field(ge=0, le=1, default=0.3)
    generativity: float = Field(ge=0, le=1, default=0.0)


class NewEdgeResult(BaseModel):
    """Result of a new edge creation."""
    source: str
    target: str
    relationship: str


class BayesianUpdateResult(BaseModel):
    """Result of LLM Bayesian update judgment."""
    reasoning: str
    outcome: Literal["no_change", "property_update", "confidence_update", "new_node", "new_edge"]
    node_updates: List[NodeUpdateResult] = []
    new_nodes: List[NewNodeResult] = []
    new_edges: List[NewEdgeResult] = []


class AppliedChange(BaseModel):
    """A single applied change to the graph."""
    type: Literal["property_updated", "node_created", "edge_created"]
    node_id: Optional[str] = None
    name: Optional[str] = None
    deltas: Optional[Dict[str, float]] = None
    source: Optional[str] = None
    target: Optional[str] = None
    relationship: Optional[str] = None


class ShadowUpdate(BaseModel):
    """Shadow node status update."""
    id: str
    new_status: Literal["active", "achieved", "superseded"]


class BayesianUpdateRequest(BaseModel):
    """Request for Bayesian update processing."""
    user_id: str
    session_id: str
    trigger: TriggerInput
    current_lattice: List[LatticeNode]
    shadow_nodes: Optional[List[Dict[str, Any]]] = None


class BayesianUpdateResponse(BaseModel):
    """Response from Bayesian update processing."""
    success: bool
    bayesian_update: Optional[BayesianUpdateResult] = None
    applied_changes: List[AppliedChange] = []
    shadow_updates: List[ShadowUpdate] = []
    event_id: Optional[str] = None
    updated_lattice: List[Dict[str, Any]] = []
    latency_ms: Optional[int] = None
    error: Optional[str] = None


# =============================================================================
# ADLERIAN PRE-READ (Two-Phase System)
# Based on Mortimer Adler's "How to Read a Book"
# Phase 1: Inspectional Read (Rules 1-4) - Structural Analysis
# Phase 2: Analytical Read (Rules 5-8) - Interpretive Analysis with Lattice Evolution
# =============================================================================

# -----------------------------------------------------------------------------
# Phase 1: Inspectional Read Schemas
# -----------------------------------------------------------------------------

class ChapterSection(BaseModel):
    """A section identified during inspectional reading."""
    section_number: int = Field(ge=1, le=20)
    title: str = Field(description="Descriptive title for this section")
    start_marker: str = Field(description="Text snippet (10-30 words) marking section start")
    estimated_concepts: List[str] = Field(
        default_factory=list,
        description="Concepts expected to be covered in this section"
    )


class ChapterStructure(BaseModel):
    """Structure of chapter divided into sections (Adler's Rule 3)."""
    # Relaxed constraint: 1-10 sections (5-10 is ideal, but shorter texts may have fewer)
    total_sections: int = Field(ge=1, le=10, description="Number of sections (ideally 5-10)")
    sections: List[ChapterSection]


class ChapterClassification(BaseModel):
    """Classification of the chapter (Adler's Rule 1)."""
    kind: str = Field(description="Type of text: theoretical, practical, narrative, expository, etc.")
    subject: str = Field(description="Main subject matter")
    genre: Optional[str] = Field(default=None, description="Genre if applicable")


class InspectionalReadRequest(BaseModel):
    """Request for Phase 1: Inspectional Read (Adler's Rules 1-4)."""
    chapter_id: str
    chapter_title: str
    chapter_text: str
    book_context: Optional[str] = Field(
        default=None,
        description="Context about the book (title, author, previous chapters)"
    )


class InspectionalReadOutput(BaseModel):
    """Output from Phase 1: Inspectional Read."""
    chapter_id: str
    # Rule 1: Classify the book/chapter
    classification: ChapterClassification
    # Rule 2: State what the whole is about with brevity
    main_thesis: str = Field(description="The main thesis or central argument in 1-2 sentences")
    # Rule 3: Enumerate the major parts and their order
    chapter_structure: ChapterStructure
    # Rule 4: Define the problem(s) the author is trying to solve
    problem_statement: str = Field(description="The problem(s) the author addresses")
    # Metadata
    run_id: str
    latency_ms: int
    model: str


# -----------------------------------------------------------------------------
# Phase 2: Analytical Read Schemas
# -----------------------------------------------------------------------------

class KeyTermDefinition(BaseModel):
    """A key term and its meaning (Adler's Rule 5)."""
    term: str
    meaning: str
    context: Optional[str] = Field(default=None, description="How the term is used in this section")


class ArgumentStructure(BaseModel):
    """An argument identified in the text (Adler's Rule 7)."""
    claim: str
    premises: List[str] = Field(default_factory=list)
    evidence: List[str] = Field(default_factory=list)
    conclusion: Optional[str] = None


class SectionAnalysis(BaseModel):
    """Analysis of a single section following Adler's Rules 5-8."""
    # Rule 5: Come to terms with the author
    key_terms: List[KeyTermDefinition] = Field(
        default_factory=list,
        description="Important terms and their meanings in this section"
    )
    # Rule 6: Grasp the author's leading propositions
    propositions: List[str] = Field(
        default_factory=list,
        description="Key propositions or statements the author makes"
    )
    # Rule 7: Know the author's arguments
    arguments: List[ArgumentStructure] = Field(
        default_factory=list,
        description="Arguments with their premises and conclusions"
    )
    # Rule 8: Determine which problems the author solved
    solutions_provided: List[str] = Field(
        default_factory=list,
        description="Solutions or answers the author provides"
    )


class LatticeEvolutionStep(BaseModel):
    """Record of how Lattice evolved after processing a section."""
    section_number: int
    nodes_before: int
    nodes_after: int
    updates_applied: List[Dict[str, Any]] = Field(
        default_factory=list,
        description="List of updates applied to Lattice nodes"
    )
    new_nodes_created: List[str] = Field(
        default_factory=list,
        description="Names of new nodes created"
    )
    bayesian_reasoning: str = Field(
        description="Explanation of why updates were made based on Bayesian inference"
    )
    # For single-section endpoint: the evolved Lattice state after this section
    evolved_lattice: Optional[List[Dict[str, Any]]] = Field(
        default=None,
        description="Evolved Lattice state after this section (for per-section processing)"
    )


class AnalyticalReadSectionInput(BaseModel):
    """Input for a single section in analytical read."""
    section_number: int
    section_text: str
    section_title: str


class AnalyticalReadRequest(BaseModel):
    """Request for Phase 2: Analytical Read (Adler's Rules 5-8)."""
    session_id: str
    chapter_id: str
    user_id: str = Field(
        ...,
        description="User ID for persisting lattice updates to Neo4j"
    )
    inspectional_output: InspectionalReadOutput
    sections: List[AnalyticalReadSectionInput]
    user_lattice: List[LatticeNode]
    user_objective: Optional[str] = Field(
        default=None,
        description="User's specific learning objective"
    )
    user_sketch: Optional[UserSketch] = Field(
        default=None,
        description="User's learning profile for personalization"
    )


class AnalyticalReadSingleSectionRequest(BaseModel):
    """Request for processing a SINGLE section in analytical read.

    This endpoint allows PHP to process sections one at a time,
    enabling per-section progress updates in the UI.
    """
    session_id: str
    chapter_id: str
    inspectional_output: InspectionalReadOutput
    section: AnalyticalReadSectionInput
    current_lattice: List[LatticeNode] = Field(
        description="Current state of Lattice (evolved from prior sections)"
    )
    user_objective: Optional[str] = None
    user_sketch: Optional[UserSketch] = None


class AnalyticalReadSectionOutput(BaseModel):
    """Output from analyzing a single section."""
    section_number: int
    section_title: str
    section_analysis: SectionAnalysis
    lattice_evolution: LatticeEvolutionStep
    # Extracted for aggregation
    concepts_found: List[KeyConcept] = Field(default_factory=list)
    arguments_found: List[ChapterArgument] = Field(default_factory=list)
    run_id: str
    latency_ms: int
    model: str


class AnalyticalReadOutput(BaseModel):
    """Complete output from Phase 2: Analytical Read."""
    chapter_id: str
    section_outputs: List[AnalyticalReadSectionOutput]
    # Final evolved Lattice after all sections
    final_lattice: List[LatticeNode]
    # Aggregated from all sections (compatible with existing ChapterPreReadOutput)
    key_concepts: List[KeyConcept]
    main_arguments: List[ChapterArgument]
    examples: List[ReadingExample] = Field(default_factory=list)
    # Lattice evolution trace
    lattice_evolution_trace: List[LatticeEvolutionStep]
    # Summary stats
    estimated_read_time_minutes: int
    difficulty_level: Literal["beginner", "intermediate", "advanced"]
    prerequisite_concepts: List[str] = Field(default_factory=list)
    # Metadata
    total_latency_ms: int
    model: str
    run_id: str


# -----------------------------------------------------------------------------
# Combined Adlerian Pre-Read Request/Output
# -----------------------------------------------------------------------------

class AdlerianPreReadRequest(BaseModel):
    """Combined request for full Adlerian pre-read (both phases)."""
    session_id: str
    chapter_id: str
    chapter_title: str
    chapter_text: str
    book_context: Optional[str] = None
    user_lattice: List[LatticeNode] = Field(default_factory=list)
    user_objective: Optional[str] = None
    user_sketch: Optional[UserSketch] = None


class AdlerianPreReadOutput(BaseModel):
    """Combined output from full Adlerian pre-read."""
    chapter_id: str
    # Phase 1 results
    inspectional: InspectionalReadOutput
    # Phase 2 results (includes aggregated key_concepts, main_arguments compatible with ChapterPreReadOutput)
    analytical: AnalyticalReadOutput
    # Total timing
    total_latency_ms: int
