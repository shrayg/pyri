"""
SPAC V3 Bloom-Centered Flywheel Data Models

This module defines the core types for the SPAC V3 system, based on
Griffiths' "The Laws of Thought" using Marr's three-level analysis:

**Computational Level (What & Why):**
Four properties that model the ideal representation of knowledge:

1. confidence_alpha/confidence_beta: Beta distribution parameters modeling belief strength
2. prior_strength: Resistance to updating (0=new concept, 1=deeply held belief)
3. evidence_weight: Diversity/quality of evidence supporting understanding
4. generativity: Ability to produce novel instances (earned through behavior)
"""

from pydantic import BaseModel, Field
from typing import Dict, Optional, Literal
from datetime import datetime
from enum import Enum


class BloomLevel(str, Enum):
    """Bloom's Taxonomy levels for cognitive assessment."""
    REMEMBER = "REMEMBER"
    UNDERSTAND = "UNDERSTAND"
    APPLY = "APPLY"
    ANALYZE = "ANALYZE"
    EVALUATE = "EVALUATE"
    CREATE = "CREATE"


class ConceptualMaturity(str, Enum):
    """Susan Carey's knowledge acquisition lifecycle stages.

    Derived deterministically from V3 computational properties.
    Not stored in Neo4j — always computed on access.
    """
    PLACEHOLDER = "placeholder"    # Saw symbol, no referential understanding
    FAST_MAPPED = "fast_mapped"    # Rough association from ~1 exposure
    PARTIAL = "partial"            # Some features, not full structure
    INTEGRATED = "integrated"      # Understood within framework, relates correctly
    GENERATIVE = "generative"      # Can produce novel instances and predictions


def compute_maturity(
    confidence_alpha: float,
    confidence_beta: float,
    generativity: float,
    evidence_weight: float,
) -> ConceptualMaturity:
    """Derive conceptual maturity from V3 computational properties.

    Thresholds based on Susan Carey's knowledge acquisition taxonomy:
    - GENERATIVE: high generativity + substantial evidence
    - INTEGRATED: confident with some generativity and evidence diversity
    - PARTIAL: multiple confirming observations but incomplete
    - FAST_MAPPED: at least one real observation beyond prior
    - PLACEHOLDER: only the uniform prior, no observations
    """
    if generativity >= 0.5 and evidence_weight >= 0.5:
        return ConceptualMaturity.GENERATIVE
    if confidence_alpha > 5 and generativity >= 0.2 and evidence_weight >= 0.3:
        return ConceptualMaturity.INTEGRATED
    if confidence_alpha > 2:
        return ConceptualMaturity.PARTIAL
    if confidence_alpha > 1 or evidence_weight > 0:
        return ConceptualMaturity.FAST_MAPPED
    return ConceptualMaturity.PLACEHOLDER


class ComputationalProperties(BaseModel):
    """
    Computational-level properties for a knowledge node.

    Based on Marr's computational level: describes WHAT the cognitive system
    computes and WHY, independent of HOW it's implemented.
    """
    confidence_alpha: float = Field(
        default=1.0, ge=1.0,
        description="Beta distribution α (confirming observations)"
    )
    confidence_beta: float = Field(
        default=1.0, ge=1.0,
        description="Beta distribution β (disconfirming observations)"
    )
    prior_strength: float = Field(
        default=0.0, ge=0.0, le=1.0,
        description="Resistance to updating (0=new concept, 1=deeply held belief)"
    )
    evidence_weight: float = Field(
        default=0.0, ge=0.0, le=1.0,
        description="Diversity/quality of evidence (not just exposure count)"
    )
    generativity: float = Field(
        default=0.0, ge=0.0, le=1.0,
        description="Can produce novel instances (earned through behavior)"
    )

    @property
    def confidence_mean(self) -> float:
        """Expected value of Beta(α, β) distribution."""
        return self.confidence_alpha / (self.confidence_alpha + self.confidence_beta)

    @property
    def confidence_variance(self) -> float:
        """Variance of Beta(α, β) distribution."""
        a = self.confidence_alpha
        b = self.confidence_beta
        return (a * b) / ((a + b) ** 2 * (a + b + 1))

    @property
    def conceptual_maturity(self) -> 'ConceptualMaturity':
        """Derived lifecycle stage from Carey's knowledge acquisition taxonomy."""
        return compute_maturity(
            self.confidence_alpha, self.confidence_beta,
            self.generativity, self.evidence_weight,
        )


class BloomQuestion(BaseModel):
    """A question targeting a specific Bloom level for a concept."""
    concept_name: str
    bloom_level: BloomLevel
    question_text: str
    ground_truth_answer: Optional[str] = None
    rubric: Optional[str] = None


class BloomAssessment(BaseModel):
    """Result of assessing a learner's response to a Bloom-level question."""
    concept_name: str
    bloom_level: BloomLevel
    question_text: str
    reader_response: str
    score: float = Field(ge=0.0, le=1.0)
    failure_type: Optional[Literal["extraction", "schema", "none"]] = None


class BloomProfile(BaseModel):
    """Complete Bloom taxonomy assessment profile for a single concept."""
    concept_name: str
    bloom_scores: Dict[BloomLevel, Optional[float]] = Field(
        default_factory=dict,
        description="Score for each Bloom level, None if not assessed"
    )
    cold_start: bool = Field(
        default=False,
        description="True if concept had < 2 edges (sparse graph)"
    )
    error: Optional[str] = Field(
        default=None,
        description="Error message if assessment failed"
    )
    assessed_at: Optional[datetime] = None


class DiagnosticResult(BaseModel):
    """Result of diagnosing why a Bloom assessment failed."""
    concept_name: str
    failure_type: Literal["extraction", "schema", "none"]
    evidence: str = Field(description="Explanation of classification")
    recommendation: Optional[str] = None


