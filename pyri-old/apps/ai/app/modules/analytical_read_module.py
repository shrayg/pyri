"""
AnalyticalReadModule: DSPy Module for Adlerian Phase 2 - Interpretive Analysis

Implements Mortimer Adler's "How to Read a Book" Rules 5-8 (Analytical Reading):
- Rule 5: Come to terms with the author (find key words and their meanings)
- Rule 6: Grasp the author's leading propositions
- Rule 7: Know the author's arguments
- Rule 8: Determine which problems the author solved

This is Phase 2 of the two-phase Adlerian pre-read system.
Processes sections SEQUENTIALLY with evolving Lattice state (Bayesian updates).
Uses Claude Opus 4.5 for deep reasoning per section.

@see User conversation: "sequential for sure. the whole point is to emulate how human reads"
@see Adler's "How to Read a Book" Chapters 8-11: Rules for Analytical Reading
"""

import json
import time
import uuid
from datetime import datetime
from typing import Optional, List, Dict, Any

from ..config import config
from ..schemas import (
    AnalyticalReadRequest,
    AnalyticalReadOutput,
    AnalyticalReadSectionInput,
    AnalyticalReadSectionOutput,
    SectionAnalysis,
    KeyTermDefinition,
    ArgumentStructure,
    LatticeEvolutionStep,
    LatticeNode,
    KeyConcept,
    ChapterArgument,
    ReadingExample,
    InspectionalReadOutput,
)
from ..logging_middleware import mlflow_logger
from ..llm_client import get_llm_client, LLMResponse
from .graph_update_pipeline import get_pipeline, CalibratedNode


# =============================================================================
# ANALYTICAL READ PROMPT (Adler's Rules 5-8)
# =============================================================================

SYSTEM_PROMPT = """You are a master reader implementing Mortimer Adler's Analytical Reading method.

## Your Task: Interpretive Analysis (Adler's Rules 5-8)

You are analyzing ONE SECTION of a chapter. You have context about:
1. The chapter's overall structure (from inspectional reading)
2. The user's current knowledge (their Lattice)
3. Previous sections (if any) and how they updated the Lattice

### Rule 5: COME TO TERMS
Identify KEY TERMS and their MEANINGS in this section:
- What words does the author use in a special or technical way?
- What is the precise meaning the author intends?
- How does this connect to or differ from common usage?

### Rule 6: GRASP THE PROPOSITIONS
Identify the author's LEADING PROPOSITIONS:
- What statements is the author making?
- Which are assertions of fact vs. expressions of opinion?
- What claims require evidence or argument?

### Rule 7: KNOW THE ARGUMENTS
Identify the ARGUMENTS:
- What are the premises?
- What evidence supports each argument?
- What conclusions does the author draw?

### Rule 8: DETERMINE SOLUTIONS
Identify what PROBLEMS the author SOLVED (or attempted to solve):
- Which of the author's questions got answered?
- Which were left unanswered?
- Were new problems raised?

## Bayesian Lattice Update

After analyzing the section, you must also reason about how this section should UPDATE the user's knowledge Lattice:

For each relevant concept in the user's Lattice, consider:
- CONFIDENCE: Does this section provide confirming or disconfirming evidence? (adjust alpha/beta accordingly)
- EVIDENCE_WEIGHT: Does this section diversify the evidence base? (increase if yes)
- GENERATIVITY: Can the user now produce novel instances of this concept? (increase if yes)

Also consider:
- Should NEW NODES be created for concepts not in the Lattice?
- What updates should be applied to existing nodes?

Use Bayesian reasoning: P(understanding | this_section, prior_lattice) → updated_lattice

## Output Format
{
  "section_analysis": {
    "key_terms": [
      {"term": "the word", "meaning": "the author's intended meaning", "context": "how used in section"}
    ],
    "propositions": ["Proposition 1", "Proposition 2"],
    "arguments": [
      {"claim": "The claim", "premises": ["Premise 1"], "evidence": ["Evidence"], "conclusion": "The conclusion"}
    ],
    "solutions_provided": ["Solution or answer 1"]
  },
  "lattice_evolution": {
    "updates_applied": [
      {"node_id": "existing-node-id", "delta_confidence_alpha": 1.0, "delta_evidence_weight": 0.05, "delta_generativity": 0.1, "reason": "Why this update"}
    ],
    "new_nodes_created": ["New Concept Name"],
    "bayesian_reasoning": "Explanation of why these updates based on the section content and prior knowledge"
  },
  "concepts_found": [
    {"name": "Concept", "description": "Description", "importance": "critical|important|supplementary"}
  ],
  "arguments_found": [
    {"claim": "Claim", "supporting_evidence": ["Evidence"], "page_reference": null}
  ]
}"""


USER_PROMPT_TEMPLATE = """## Chapter Context (from Inspectional Reading)
Chapter: {chapter_title}
Classification: {classification}
Main Thesis: {main_thesis}
Problem: {problem_statement}
Total Sections: {total_sections}

## Current Section ({section_number} of {total_sections})
Title: {section_title}

## Section Text
{section_text}

## User's Current Lattice State
{lattice_state}

## User's Learning Objective
{user_objective}

## Previous Sections Summary (if any)
{previous_sections_summary}

---

Perform Adlerian analytical reading (Rules 5-8) on this section.
Then reason about Bayesian updates to the user's Lattice based on this section."""


# =============================================================================
# ANALYTICAL READ MODULE
# =============================================================================

class AnalyticalReadModule:
    """
    DSPy Module for Phase 2: Analytical Reading (Adler's Rules 5-8).

    Processes sections SEQUENTIALLY with evolving Lattice state:
    1. For each section, analyze using Adler's Rules 5-8
    2. Apply Bayesian updates to user's Lattice
    3. Pass evolved Lattice to next section
    4. Aggregate results into final output

    Uses Claude Opus 4.5 for deep reasoning per section.
    """

    def __init__(self):
        """Initialize the AnalyticalReadModule."""
        self.model_config = config.analytical_read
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

    def _format_lattice(self, lattice: List[LatticeNode]) -> str:
        """Format Lattice for prompt."""
        if not lattice:
            return "User has no prior knowledge recorded (cold start)."

        lines = []
        for node in lattice[:20]:  # Limit to 20 most relevant
            if isinstance(node, dict):
                name = node.get('name', 'Unknown')
                alpha = node.get('confidence_alpha', 1.0)
                beta = node.get('confidence_beta', 1.0)
                evidence_weight = node.get('evidence_weight', 0.0)
                generativity = node.get('generativity', 0.0)
                node_id = node.get('id', 'unknown')
            else:
                name = getattr(node, 'name', 'Unknown')
                alpha = getattr(node, 'confidence_alpha', 1.0)
                beta = getattr(node, 'confidence_beta', 1.0)
                evidence_weight = getattr(node, 'evidence_weight', 0.0)
                generativity = getattr(node, 'generativity', 0.0)
                node_id = getattr(node, 'id', 'unknown')
            confidence = alpha / (alpha + beta) if (alpha + beta) > 0 else 0.5
            lines.append(
                f"- [{node_id}] {name} (confidence: {confidence:.2f}, evidence_weight: {evidence_weight:.2f}, generativity: {generativity:.2f})"
            )
        return "\n".join(lines)

    def _format_previous_sections(self, section_outputs: List[AnalyticalReadSectionOutput]) -> str:
        """Format summary of previous sections."""
        if not section_outputs:
            return "This is the first section."

        lines = []
        for output in section_outputs:
            lines.append(f"### Section {output.section_number}: {output.section_title}")
            # Summarize key findings
            if output.section_analysis.key_terms:
                terms = [t.term for t in output.section_analysis.key_terms[:3]]
                lines.append(f"  Key terms: {', '.join(terms)}")
            if output.section_analysis.propositions:
                lines.append(f"  Propositions: {len(output.section_analysis.propositions)} identified")
            # Summarize Lattice changes
            evo = output.lattice_evolution
            if evo.updates_applied or evo.new_nodes_created:
                lines.append(f"  Lattice: {len(evo.updates_applied)} updates, {len(evo.new_nodes_created)} new nodes")
            lines.append("")

        return "\n".join(lines)

    def _build_section_prompt(
        self,
        section: AnalyticalReadSectionInput,
        inspectional: InspectionalReadOutput,
        current_lattice: List[LatticeNode],
        previous_outputs: List[AnalyticalReadSectionOutput],
        user_objective: Optional[str],
    ) -> str:
        """Build the user prompt for a single section."""
        # Get classification info
        classification = f"{inspectional.classification.kind} - {inspectional.classification.subject}"
        if inspectional.classification.genre:
            classification += f" ({inspectional.classification.genre})"

        return USER_PROMPT_TEMPLATE.format(
            chapter_title=inspectional.chapter_id,  # Use chapter_id as title reference
            classification=classification,
            main_thesis=inspectional.main_thesis,
            problem_statement=inspectional.problem_statement,
            total_sections=inspectional.chapter_structure.total_sections,
            section_number=section.section_number,
            section_title=section.section_title,
            section_text=section.section_text,
            lattice_state=self._format_lattice(current_lattice),
            user_objective=user_objective or "No specific objective set.",
            previous_sections_summary=self._format_previous_sections(previous_outputs),
        )

    def _parse_section_response(self, llm_response: str) -> Dict[str, Any]:
        """Parse LLM response JSON for a section."""
        try:
            # Handle markdown code blocks
            if "```json" in llm_response:
                start = llm_response.find("```json") + 7
                end = llm_response.find("```", start)
                llm_response = llm_response[start:end].strip()
            elif "```" in llm_response:
                start = llm_response.find("```") + 3
                end = llm_response.find("```", start)
                llm_response = llm_response[start:end].strip()

            return json.loads(llm_response)
        except json.JSONDecodeError:
            return {
                "section_analysis": {
                    "key_terms": [],
                    "propositions": [],
                    "arguments": [],
                    "solutions_provided": []
                },
                "lattice_evolution": {
                    "updates_applied": [],
                    "new_nodes_created": [],
                    "bayesian_reasoning": "Unable to parse response."
                },
                "concepts_found": [],
                "arguments_found": []
            }

    async def _apply_pipeline_updates(
        self,
        section_text: str,
        current_lattice: List[LatticeNode],
        section_number: int,
        session_id: str,
        user_id: str,
        chapter_context: Optional[Dict[str, str]] = None,
        lattice_db=None,
    ) -> List[LatticeNode]:
        """
        Apply lattice updates via the unified 6-stage pipeline (WS-4).

        Full entity resolution, all 5 BPS properties, edge creation,
        and Neo4j persistence. Raises on failure (no silent fallback).
        """
        try:
            pipeline = get_pipeline()

            # Convert legacy LatticeNode (from schemas.py) to pipeline-compatible format
            # The pipeline expects LatticeNode from lattice_schema.py
            from ..models.lattice_schema import LatticeNode as PipelineLatticeNode, generate_lattice_node_uuid

            existing_graph = []
            for node in current_lattice:
                # Support both Pydantic models (LatticeNodeCompat) and dicts
                if isinstance(node, dict):
                    name = node.get('name', 'Unknown')
                    vals = {k: node.get(k, d) for k, d in [
                        ('confidence_alpha', 1.0), ('confidence_beta', 1.0),
                        ('prior_strength', 0.0), ('evidence_weight', 0.1), ('generativity', 0.0)
                    ]}
                else:
                    name = getattr(node, 'name', 'Unknown')
                    vals = {k: getattr(node, k, d) for k, d in [
                        ('confidence_alpha', 1.0), ('confidence_beta', 1.0),
                        ('prior_strength', 0.0), ('evidence_weight', 0.1), ('generativity', 0.0)
                    ]}
                existing_graph.append(PipelineLatticeNode(
                    uuid=generate_lattice_node_uuid(user_id, name.lower().strip()),
                    user_id=user_id,
                    canonical_name=name.lower().strip().replace(" ", "_").replace("-", "_"),
                    display_name=name,
                    confidence_alpha=vals['confidence_alpha'],
                    confidence_beta=vals['confidence_beta'],
                    prior_strength=vals['prior_strength'],
                    evidence_weight=vals['evidence_weight'],
                    generativity=vals['generativity'],
                    source_session_id=session_id,
                ))

            result = await pipeline.unified_graph_update(
                section_text=section_text,
                user_id=user_id,
                session_id=session_id,
                section_number=section_number,
                mode="shadow",
                existing_graph=existing_graph,
                chapter_context=chapter_context,
                lattice_db=lattice_db,
            )

            # Convert pipeline output back to legacy LatticeNode format for PHP compatibility
            # Use dicts instead of LatticeNode objects to preserve node_type and all properties
            evolved_lattice = list(current_lattice)  # Keep existing nodes
            for cn in result.nodes:
                if cn.action == "CREATE":
                    evolved_lattice.append({
                        'id': f"node-{uuid.uuid4().hex[:8]}",
                        'name': cn.display_name,
                        'node_type': cn.node_type,
                        'confidence_alpha': cn.confidence_alpha,
                        'confidence_beta': cn.confidence_beta,
                        'prior_strength': cn.prior_strength,
                        'evidence_weight': cn.evidence_weight,
                        'generativity': cn.generativity,
                        'last_updated': datetime.utcnow().isoformat(),
                    })
                elif cn.action == "UPDATE":
                    # Update existing node properties
                    for node in evolved_lattice:
                        node_name = node.get('name', '') if isinstance(node, dict) else getattr(node, 'name', '')
                        if node_name.lower().strip() == cn.display_name.lower().strip():
                            if isinstance(node, dict):
                                node['confidence_alpha'] = cn.confidence_alpha
                                node['confidence_beta'] = cn.confidence_beta
                                node['prior_strength'] = cn.prior_strength
                                node['evidence_weight'] = cn.evidence_weight
                                node['generativity'] = cn.generativity
                                node['node_type'] = cn.node_type
                            else:
                                node.confidence_alpha = cn.confidence_alpha
                                node.confidence_beta = cn.confidence_beta
                                node.prior_strength = cn.prior_strength
                                node.evidence_weight = cn.evidence_weight
                                node.generativity = cn.generativity
                            break

            import logging
            logging.getLogger(__name__).info(
                f"Pipeline update for section {section_number}: "
                f"{len(result.nodes)} nodes, {len(result.edges)} edges"
            )

            return evolved_lattice

        except Exception as e:
            import logging
            logging.getLogger(__name__).error(
                f"Pipeline failed for section {section_number}: {e}"
            )
            raise

    async def _call_llm(self, system_prompt: str, user_prompt: str) -> tuple[str, int, int]:
        """
        Call the LLM and return (response, input_tokens, output_tokens).

        Uses Claude Opus 4.5 for deep reasoning per section.
        Per user request: "Opus for phase 2 only"
        """
        client = get_llm_client(self.provider, use_mock=False)

        response: LLMResponse = await client.complete(
            system_prompt=system_prompt,
            user_prompt=user_prompt,
            config=self.model_config,
        )

        return response.content, response.input_tokens, response.output_tokens

    async def _analyze_section(
        self,
        section: AnalyticalReadSectionInput,
        inspectional: InspectionalReadOutput,
        current_lattice: List[LatticeNode],
        previous_outputs: List[AnalyticalReadSectionOutput],
        user_objective: Optional[str],
        session_id: str,
        lattice_db=None,
    ) -> tuple[AnalyticalReadSectionOutput, List[LatticeNode]]:
        """
        Analyze a single section and return output with evolved Lattice.

        Returns:
            Tuple of (section_output, evolved_lattice)
        """
        start_time = time.time()
        run_id = f"analytical-s{section.section_number}-{uuid.uuid4().hex[:8]}"

        # Build prompts
        system_prompt = SYSTEM_PROMPT
        user_prompt = self._build_section_prompt(
            section, inspectional, current_lattice, previous_outputs, user_objective
        )

        # Call LLM
        try:
            llm_response, input_tokens, output_tokens = await self._call_llm(
                system_prompt, user_prompt
            )
            success = True
            error_message = None
        except Exception as e:
            llm_response = ""
            input_tokens = 0
            output_tokens = 0
            success = False
            error_message = str(e)

        latency_ms = int((time.time() - start_time) * 1000)

        # Log to MLflow
        # Note: section_number is included in task_name for tracking
        await mlflow_logger.log_llm_call(
            task_name=f"analyticalReadSection_{section.section_number}",
            provider=self.provider,
            model=self.model_config.model,
            temperature=self.model_config.temperature,
            max_output_tokens=self.model_config.max_tokens,
            system_prompt=system_prompt,
            user_prompt=user_prompt[:5000],
            response=llm_response,
            input_tokens=input_tokens,
            output_tokens=output_tokens,
            latency_ms=latency_ms,
            session_id=session_id,
            success=success,
            error_message=error_message,
        )

        # Parse response
        parsed = self._parse_section_response(llm_response)

        # Build section analysis
        analysis_data = parsed.get("section_analysis", {})
        key_terms = [
            KeyTermDefinition(
                term=t.get("term", ""),
                meaning=t.get("meaning", ""),
                context=t.get("context"),
            )
            for t in analysis_data.get("key_terms", [])
        ]

        arguments = [
            ArgumentStructure(
                claim=a.get("claim", ""),
                premises=a.get("premises", []),
                evidence=a.get("evidence", []),
                conclusion=a.get("conclusion"),
            )
            for a in analysis_data.get("arguments", [])
        ]

        section_analysis = SectionAnalysis(
            key_terms=key_terms,
            propositions=analysis_data.get("propositions", []),
            arguments=arguments,
            solutions_provided=analysis_data.get("solutions_provided", []),
        )

        # Build lattice evolution
        evolution_data = parsed.get("lattice_evolution", {})
        # Normalize new_nodes_created: LLM may return dicts instead of strings
        raw_new_nodes = evolution_data.get("new_nodes_created", [])
        new_nodes_created = []
        for node in raw_new_nodes:
            if isinstance(node, str):
                new_nodes_created.append(node)
            elif isinstance(node, dict):
                # Extract name from dict (handles LLM returning {node_id, name, ...})
                name = node.get("name") or node.get("node_id") or node.get("canonical_name") or str(node)
                new_nodes_created.append(name)
            else:
                new_nodes_created.append(str(node))

        lattice_evolution = LatticeEvolutionStep(
            section_number=section.section_number,
            nodes_before=len(current_lattice),
            nodes_after=len(current_lattice) + len(new_nodes_created),
            updates_applied=evolution_data.get("updates_applied", []),
            new_nodes_created=new_nodes_created,
            bayesian_reasoning=evolution_data.get("bayesian_reasoning", "No reasoning provided."),
        )

        # Build concepts found (for aggregation)
        concepts_found = [
            KeyConcept(
                name=c.get("name", "Unknown"),
                description=c.get("description", ""),
                importance=c.get("importance", "supplementary"),
                page_references=[],
            )
            for c in parsed.get("concepts_found", [])
        ]

        # Build arguments found (for aggregation)
        arguments_found = [
            ChapterArgument(
                claim=a.get("claim", ""),
                supporting_evidence=a.get("supporting_evidence", []),
                page_reference=a.get("page_reference"),
            )
            for a in parsed.get("arguments_found", [])
        ]

        section_output = AnalyticalReadSectionOutput(
            section_number=section.section_number,
            section_title=section.section_title,
            section_analysis=section_analysis,
            lattice_evolution=lattice_evolution,
            concepts_found=concepts_found,
            arguments_found=arguments_found,
            run_id=run_id,
            latency_ms=latency_ms,
            model=self.model_config.model,
        )

        # Always use the 6-stage pipeline for rich graph output
        evolved_lattice = await self._apply_pipeline_updates(
            section_text=section.section_text,
            current_lattice=current_lattice,
            section_number=section.section_number,
            session_id=session_id,
            user_id=getattr(section, 'user_id', '1'),
            chapter_context={
                "thesis": inspectional.main_thesis if inspectional else "",
                "classification": f"{inspectional.classification.kind}" if inspectional else "",
            },
            lattice_db=lattice_db,
        )

        return section_output, evolved_lattice

    async def analyze_single_section(
        self,
        session_id: str,
        chapter_id: str,
        inspectional: InspectionalReadOutput,
        section: AnalyticalReadSectionInput,
        current_lattice: List[LatticeNode],
        user_objective: Optional[str] = None,
        user_sketch: Optional[Any] = None,
        lattice_db=None,
    ) -> AnalyticalReadSectionOutput:
        """
        Analyze a SINGLE section and return output with evolved Lattice.

        This endpoint allows PHP to orchestrate section-by-section processing,
        enabling per-section progress updates in the UI.

        The evolved Lattice is included in the output so PHP can pass it
        to the next section call.

        Args:
            session_id: The session identifier
            chapter_id: The chapter identifier
            inspectional: The inspectional read output (chapter structure)
            section: The section to analyze
            current_lattice: Current Lattice state (evolved from prior sections)
            user_objective: Optional user learning objective
            user_sketch: Optional user learning profile

        Returns:
            AnalyticalReadSectionOutput with evolved Lattice attached
        """
        # Use _analyze_section with empty previous_outputs since caller manages state
        section_output, evolved_lattice = await self._analyze_section(
            section=section,
            inspectional=inspectional,
            current_lattice=current_lattice,
            previous_outputs=[],  # Caller manages context between calls
            user_objective=user_objective,
            session_id=session_id,
            lattice_db=lattice_db,
        )

        # Attach evolved Lattice to output so PHP can use it for next section
        # We need to serialize LatticeNode objects to dicts for JSON response
        evolved_lattice_dicts = []
        for node in evolved_lattice:
            if hasattr(node, 'model_dump'):
                evolved_lattice_dicts.append(node.model_dump())
            elif hasattr(node, 'dict'):
                evolved_lattice_dicts.append(node.dict())
            else:
                evolved_lattice_dicts.append(node)

        # Update lattice_evolution to include evolved_lattice for caller
        section_output.lattice_evolution.evolved_lattice = evolved_lattice_dicts

        return section_output

    async def analyze(self, request: AnalyticalReadRequest, lattice_db=None) -> AnalyticalReadOutput:
        """
        Perform analytical reading on all sections SEQUENTIALLY.

        This is the core of the Adlerian approach:
        - Process sections in order
        - Evolve Lattice after each section
        - Use evolved Lattice as prior for next section

        Args:
            request: The analytical read request with sections and Lattice
            lattice_db: Optional LatticeDatabase instance for Neo4j persistence

        Returns:
            AnalyticalReadOutput with all section analyses and final Lattice
        """
        start_time = time.time()
        run_id = f"analytical-{uuid.uuid4().hex[:12]}"

        # Initialize
        section_outputs: List[AnalyticalReadSectionOutput] = []
        lattice_evolution_trace: List[LatticeEvolutionStep] = []
        current_lattice = list(request.user_lattice)  # Start with user's current Lattice

        # Process sections SEQUENTIALLY (the whole point of approach 2)
        for section in request.sections:
            section_output, evolved_lattice = await self._analyze_section(
                section=section,
                inspectional=request.inspectional_output,
                current_lattice=current_lattice,
                previous_outputs=section_outputs,
                user_objective=request.user_objective,
                session_id=request.session_id,
                lattice_db=lattice_db,
            )

            section_outputs.append(section_output)
            lattice_evolution_trace.append(section_output.lattice_evolution)

            # Neo4j persistence is handled by the 6-stage pipeline (Stage 6 PERSIST)
            # via lattice_db passed through _apply_pipeline_updates()

            # Update Lattice for next section (Bayesian update)
            current_lattice = evolved_lattice

        total_latency_ms = int((time.time() - start_time) * 1000)

        # Aggregate key concepts from all sections
        all_concepts: List[KeyConcept] = []
        concept_names_seen = set()
        for output in section_outputs:
            for concept in output.concepts_found:
                if concept.name not in concept_names_seen:
                    all_concepts.append(concept)
                    concept_names_seen.add(concept.name)

        # Aggregate arguments from all sections
        all_arguments: List[ChapterArgument] = []
        for output in section_outputs:
            all_arguments.extend(output.arguments_found)

        # Estimate difficulty based on concepts and arguments
        critical_count = sum(1 for c in all_concepts if c.importance == "critical")
        if critical_count > 5:
            difficulty_level = "advanced"
        elif critical_count > 2:
            difficulty_level = "intermediate"
        else:
            difficulty_level = "beginner"

        # Estimate read time (rough: 250 words/minute)
        total_words = sum(len(s.section_text.split()) for s in request.sections)
        estimated_read_time = max(5, total_words // 250)

        # Extract prerequisite concepts from first section analysis
        prerequisite_concepts = []
        if section_outputs and section_outputs[0].section_analysis.key_terms:
            # Terms introduced in first section are likely prerequisites
            for term in section_outputs[0].section_analysis.key_terms[:5]:
                prerequisite_concepts.append(term.term)

        return AnalyticalReadOutput(
            chapter_id=request.chapter_id,
            section_outputs=section_outputs,
            final_lattice=current_lattice,
            key_concepts=all_concepts,
            main_arguments=all_arguments,
            examples=[],  # Examples are extracted less frequently in analytical read
            lattice_evolution_trace=lattice_evolution_trace,
            estimated_read_time_minutes=estimated_read_time,
            difficulty_level=difficulty_level,
            prerequisite_concepts=prerequisite_concepts,
            total_latency_ms=total_latency_ms,
            model=self.model_config.model,
            run_id=run_id,
        )


# =============================================================================
# SINGLETON INSTANCE
# =============================================================================

_analytical_module: Optional[AnalyticalReadModule] = None


def get_analytical_read_module() -> AnalyticalReadModule:
    """Get the AnalyticalReadModule singleton."""
    global _analytical_module
    if _analytical_module is None:
        _analytical_module = AnalyticalReadModule()
    return _analytical_module
