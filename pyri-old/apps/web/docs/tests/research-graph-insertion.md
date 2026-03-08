# Pyri: An intelligent algorithm for educational knowledge graph construction

Educational knowledge graphs face a fundamental challenge: they must model not just *what* a reader encounters, but *how their understanding develops*. Pyri addresses this through a five-property cognitive model combined with incremental graph construction that mirrors the reader's journey through text. This specification synthesizes research from iText2KG's entity resolution approach, Neo4j's embedding capabilities, GraphRAG's community detection, Adler's analytical reading framework, Bayesian knowledge tracing, and mental model theory into a unified algorithm optimized for quality over latency.

## Core architecture and data model

The system operates on two parallel structures: a **shadow graph** (pre-reading prediction of what the user will learn) and a **lattice** (actual knowledge acquired from highlights and notes). Both use identical node and edge schemas, differing only in their construction triggers.

**Node schema with cognitive properties:**
```typescript
interface KnowledgeNode {
  id: string;                    // UUID
  name: string;                  // Canonical concept name
  type: "insight" | "framework" | "fact";
  description: string;           // Rich semantic description
  embedding: number[];           // 1536-dim vector
  
  // Cognitive properties (0.0 - 1.0)
  sensitivity: number;           // Detection of subtle signals
  bandwidth: number;             // Simultaneous aspect processing
  automaticity: number;          // Application without conscious effort
  precision: number;             // Accuracy of judgments
  latency: number;               // Access speed (INVERSE: lower = faster)
  
  // Metadata
  sourceSection: string[];       // Section IDs where encountered
  firstEncountered: number;      // Section index
  exposureCount: number;         // Times concept appeared
  lastUpdated: timestamp;
}
```

**Edge schema with nine relationship types:**
```typescript
interface KnowledgeEdge {
  id: string;
  source: string;                // Source node ID
  target: string;                // Target node ID
  type: RelationType;
  strength: number;              // 0.0 - 1.0
  confidence: number;            // Extraction confidence
  sourceSection: string;         // Where relationship was found
}

type RelationType = 
  | "extends"      // Target broadens source concept
  | "depends_on"   // Source requires understanding target
  | "elaborates"   // Source adds detail to target
  | "enables"      // Understanding source makes target accessible
  | "precedes"     // Source temporally/logically before target
  | "motivates"    // Source provides rationale for target
  | "builds_on"    // Source uses target as foundation
  | "supports"     // Source provides evidence for target
  | "contradicts"; // Source conflicts with target
```

## Pipeline stages and execution order

The algorithm processes text in **six sequential stages**, with stages 1-4 handling extraction and resolution, and stages 5-6 handling integration and property updates. Shadow graph generation runs all stages on predicted content; lattice updates skip stage 1 (using actual highlights instead).

```
┌─────────────────────────────────────────────────────────────────────────┐
│ STAGE 1: Document Distillation (Shadow only)                           │
│ Transform raw section text into structured semantic blocks              │
└─────────────────────────────┬───────────────────────────────────────────┘
                              ▼
┌─────────────────────────────────────────────────────────────────────────┐
│ STAGE 2: Entity Extraction                                              │
│ Extract concepts, propositions, and arguments as candidate nodes        │
└─────────────────────────────┬───────────────────────────────────────────┘
                              ▼
┌─────────────────────────────────────────────────────────────────────────┐
│ STAGE 3: Entity Resolution (Hybrid)                                     │
│ Match candidates against existing graph: embedding similarity → LLM     │
└─────────────────────────────┬───────────────────────────────────────────┘
                              ▼
┌─────────────────────────────────────────────────────────────────────────┐
│ STAGE 4: Edge Extraction                                                │
│ Detect relationships between new and existing nodes                     │
└─────────────────────────────┬───────────────────────────────────────────┘
                              ▼
┌─────────────────────────────────────────────────────────────────────────┐
│ STAGE 5: Property Initialization/Update                                 │
│ Set cognitive properties for new nodes; update existing nodes           │
└─────────────────────────────┬───────────────────────────────────────────┘
                              ▼
┌─────────────────────────────────────────────────────────────────────────┐
│ STAGE 6: Graph Integration                                              │
│ Batch commit to Neo4j with embedding indexes                            │
└─────────────────────────────────────────────────────────────────────────┘
```

---

## Stage 1: Document distillation

Following iText2KG's Document Distiller pattern, this stage transforms raw text into structured semantic blocks that guide extraction. The distillation uses Adler's analytical reading framework to identify terms (key concepts), propositions (claims), and arguments (reasoning chains).

**LLM Prompt Template:**
```
You are an expert in analytical reading following Mortimer Adler's methodology.
Given a section of educational text, extract its semantic structure.

ADLER'S FRAMEWORK:
- TERMS: Important words the author uses with specific meaning (Rule 5)
- PROPOSITIONS: Key claims or assertions the author makes (Rule 6)  
- ARGUMENTS: Reasoning chains connecting propositions (Rule 7)

TEXT SECTION:
{section_text}

CONTEXT:
- Book title: {book_title}
- Chapter: {chapter_name}
- Section index: {section_index}
- Previous section summary: {previous_summary}

OUTPUT FORMAT (JSON):
{
  "section_unity": "Single sentence capturing the section's main point",
  "terms": [
    {
      "word": "exact word or phrase from text",
      "meaning": "author's specific intended meaning",
      "type": "insight | framework | fact",
      "importance": 1-10
    }
  ],
  "propositions": [
    {
      "claim": "the assertion being made",
      "supporting_terms": ["term1", "term2"],
      "confidence": "stated | implied | inferred"
    }
  ],
  "arguments": [
    {
      "conclusion": "what the author concludes",
      "premises": ["premise1", "premise2"],
      "structure": "deductive | inductive | analogical"
    }
  ],
  "cross_references": ["concepts from previous sections this builds on"]
}
```

**Processing logic:**
```python
def distill_section(section: Section, context: BookContext) -> SemanticBlock:
    prompt = DISTILLATION_PROMPT.format(
        section_text=section.text,
        book_title=context.title,
        chapter_name=context.current_chapter,
        section_index=section.index,
        previous_summary=context.get_summary(section.index - 1)
    )
    
    response = llm.generate(prompt, temperature=0.3)  # Low temp for consistency
    block = parse_json(response)
    
    # Validate extraction completeness
    if len(block.terms) < 2:
        block = reextract_with_gleaning(section, block)
    
    return block
```

---

## Stage 2: Entity extraction

This stage transforms semantic blocks into candidate knowledge nodes. Each term becomes a candidate node, while propositions and arguments inform the node's description and type classification.

**LLM Prompt Template:**
```
You are extracting knowledge graph entities from educational content.
Each entity represents ONE semantically unique concept that a reader should learn.

SEMANTIC BLOCK:
{semantic_block_json}

SOURCE TEXT:
{original_text}

EXTRACTION RULES:
1. Each entity must represent a SINGLE, distinct concept (not compound ideas)
2. Entity names should be canonical forms (e.g., "neural network" not "neural networks")
3. Types must be one of:
   - "insight": A novel perspective, realization, or mental model shift
   - "framework": A structured approach, methodology, or organizing principle  
   - "fact": A verifiable claim, definition, or piece of knowledge

4. Descriptions must be comprehensive enough for future disambiguation
5. Include the author's specific framing, not generic definitions

OUTPUT FORMAT (JSON array):
[
  {
    "name": "canonical concept name",
    "type": "insight | framework | fact",
    "description": "Comprehensive description including: (1) what it is, (2) why it matters, (3) how the author frames it specifically",
    "source_terms": ["original terms from text that map to this entity"],
    "importance_score": 1-10,
    "requires_concepts": ["concepts this depends on understanding first"]
  }
]

Extract ALL significant concepts. Better to over-extract than miss important ideas.
```

**Gleaning for missed entities** (following GraphRAG pattern):
```python
def extract_with_gleaning(block: SemanticBlock, max_gleanings: int = 2) -> list[Entity]:
    entities = initial_extraction(block)
    
    for i in range(max_gleanings):
        assessment = llm.generate(f"""
            Given these extracted entities: {entities}
            And source block: {block}
            
            Were any important concepts missed? Answer YES or NO only.
        """, logit_bias={"YES": 100, "NO": 100})
        
        if assessment == "NO":
            break
            
        additional = llm.generate(f"""
            MANY entities were missed. Extract additional concepts not in this list:
            {[e.name for e in entities]}
            
            Source: {block}
        """)
        entities.extend(parse_entities(additional))
    
    return deduplicate_local(entities)
```

---

## Stage 3: Hybrid entity resolution

This is the critical stage that prevents duplicate nodes. It uses a **three-tier resolution strategy**: exact match → embedding similarity → LLM judgment. Based on iText2KG research, the optimal thresholds are **0.85 for auto-match** and **0.70 for LLM fallback**.

**Resolution algorithm:**
```python
SIMILARITY_THRESHOLD_MATCH = 0.85    # Auto-merge above this
SIMILARITY_THRESHOLD_MAYBE = 0.70    # LLM decides in this range
EMBEDDING_WEIGHT_NAME = 0.6          # Weight for name embedding
EMBEDDING_WEIGHT_DESC = 0.4          # Weight for description embedding

async def resolve_entity(
    candidate: Entity, 
    existing_graph: Neo4jGraph
) -> tuple[Entity, ResolutionResult]:
    
    # Tier 1: Exact name match (case-insensitive, normalized)
    normalized_name = normalize(candidate.name)
    exact_match = await existing_graph.find_exact(normalized_name)
    if exact_match:
        return exact_match, ResolutionResult.EXACT_MATCH
    
    # Tier 2: Embedding similarity search
    candidate_embedding = compute_weighted_embedding(
        candidate.name, 
        candidate.description,
        name_weight=EMBEDDING_WEIGHT_NAME,
        desc_weight=EMBEDDING_WEIGHT_DESC
    )
    
    similar_nodes = await existing_graph.vector_search(
        embedding=candidate_embedding,
        top_k=5,
        min_score=SIMILARITY_THRESHOLD_MAYBE
    )
    
    if not similar_nodes:
        return candidate, ResolutionResult.NEW_ENTITY
    
    top_match = similar_nodes[0]
    
    if top_match.score >= SIMILARITY_THRESHOLD_MATCH:
        return top_match.node, ResolutionResult.EMBEDDING_MATCH
    
    # Tier 3: LLM judgment for ambiguous cases (0.70 - 0.85)
    llm_decision = await llm_resolution_check(candidate, similar_nodes[:3])
    
    if llm_decision.is_match:
        return llm_decision.matched_node, ResolutionResult.LLM_MATCH
    else:
        return candidate, ResolutionResult.NEW_ENTITY
```

**LLM Resolution Prompt:**
```
You are an entity resolution expert for educational knowledge graphs.
Determine if the NEW entity refers to the same concept as any EXISTING entity.

NEW ENTITY:
- Name: {candidate.name}
- Type: {candidate.type}
- Description: {candidate.description}
- Source context: {candidate.source_text[:500]}

CANDIDATE MATCHES (ranked by embedding similarity):
{for i, match in enumerate(candidates)}
{i+1}. Name: {match.name} (similarity: {match.score:.3f})
   Type: {match.type}
   Description: {match.description}
{/for}

DECISION CRITERIA:
- Same underlying concept = MATCH (even with different phrasing, tense, specificity)
- Related but distinct concepts = NO MATCH (e.g., "machine learning" vs "deep learning")
- Same name but different meaning in context = NO MATCH

OUTPUT (JSON):
{
  "decision": "MATCH" | "NO_MATCH",
  "matched_index": null | 1-3,
  "confidence": 0.0-1.0,
  "reasoning": "Brief explanation of why these are/aren't the same concept"
}
```

**Neo4j Cypher for vector search:**
```cypher
// Create vector index (setup)
CREATE VECTOR INDEX `concept-embeddings` IF NOT EXISTS
FOR (n:Concept) ON (n.embedding)
OPTIONS {indexConfig: {
  `vector.dimensions`: 1536,
  `vector.similarity_function`: 'cosine'
}}

// Similarity search query
CALL db.index.vector.queryNodes('concept-embeddings', $top_k, $query_embedding)
YIELD node AS concept, score
WHERE score >= $min_score
RETURN concept.id, concept.name, concept.type, concept.description, score
ORDER BY score DESC
```

---

## Stage 4: Edge extraction

After entity resolution, this stage identifies relationships between nodes. It processes two categories: **(1) edges between new nodes** and **(2) edges from new nodes to existing graph nodes** (cross-section dependencies).

**LLM Prompt Template:**
```
You are extracting relationships for an educational knowledge graph.
Given entities and source text, identify how concepts relate to each other.

SOURCE TEXT:
{section_text}

NEW ENTITIES FROM THIS SECTION:
{new_entities_list}

RELEVANT EXISTING ENTITIES (from previous sections):
{existing_entities_list}

RELATIONSHIP TYPES (use EXACTLY these):
- extends: Target broadens/generalizes source concept
- depends_on: Source REQUIRES understanding target first (prerequisite)
- elaborates: Source adds detail/depth to target
- enables: Understanding source makes target accessible
- precedes: Source comes temporally/logically before target  
- motivates: Source provides rationale/justification for target
- builds_on: Source uses target as foundation (weaker than depends_on)
- supports: Source provides evidence/examples for target
- contradicts: Source conflicts with or challenges target

EXTRACTION RULES:
1. Only extract relationships that are EXPLICITLY stated or STRONGLY implied
2. Prefer specific relationships over generic ones
3. "depends_on" should be reserved for TRUE prerequisites
4. Direction matters: source → target follows the relationship semantics
5. Include cross-section relationships when a concept references prior material

OUTPUT (JSON array):
[
  {
    "source": "exact entity name",
    "target": "exact entity name", 
    "type": "relationship type from list above",
    "evidence": "quote or paraphrase from text supporting this relationship",
    "strength": 0.0-1.0,
    "is_cross_section": true | false
  }
]
```

**Cross-section dependency detection:**
```python
async def detect_cross_section_edges(
    new_entities: list[Entity],
    section_index: int,
    graph: Neo4jGraph
) -> list[Edge]:
    
    # Get entities from previous sections that might be referenced
    prior_entities = await graph.get_entities_before_section(section_index)
    
    # Filter to most relevant using embedding similarity
    relevant_prior = []
    for new_entity in new_entities:
        similar = await graph.vector_search(
            embedding=new_entity.embedding,
            top_k=10,
            filter={"firstEncountered": {"$lt": section_index}}
        )
        relevant_prior.extend([s.node for s in similar if s.score > 0.5])
    
    relevant_prior = deduplicate(relevant_prior)[:20]  # Limit context size
    
    # LLM extraction with cross-section context
    edges = await extract_edges(new_entities, relevant_prior, section_index)
    
    return [e for e in edges if e.is_cross_section]
```

---

## Stage 5: Cognitive property initialization and updates

This stage sets the five cognitive properties for new nodes and updates existing nodes based on re-encounter. The heuristics draw from Bayesian knowledge tracing and cognitive science research on skill acquisition.

### Property initialization for new nodes

Properties are initialized based on **node type** and **content richness**:

```python
def initialize_properties(entity: Entity, section: Section) -> CognitiveProperties:
    base_values = {
        "insight": {
            "sensitivity": 0.15,    # Insights are subtle to detect initially
            "bandwidth": 0.20,      # Limited aspects understood at first
            "automaticity": 0.05,   # Never automatic initially  
            "precision": 0.25,      # Low precision early on
            "latency": 0.85         # Slow access (high = slow)
        },
        "framework": {
            "sensitivity": 0.25,    # Frameworks are more recognizable
            "bandwidth": 0.15,      # Many components to grasp
            "automaticity": 0.05,
            "precision": 0.30,
            "latency": 0.80
        },
        "fact": {
            "sensitivity": 0.40,    # Facts are easiest to detect
            "bandwidth": 0.50,      # Usually single-dimensional
            "automaticity": 0.10,
            "precision": 0.45,      # Higher initial precision
            "latency": 0.70
        }
    }
    
    props = base_values[entity.type].copy()
    
    # Adjust based on content richness
    description_depth = len(entity.description) / 500  # Normalize
    props["bandwidth"] += min(0.1, description_depth * 0.1)
    
    # Adjust based on explicit examples in text
    if has_examples(entity, section):
        props["precision"] += 0.1
        props["sensitivity"] += 0.05
    
    # Adjust based on prerequisite clarity
    if len(entity.requires_concepts) > 0:
        props["sensitivity"] -= 0.05  # Harder to detect if dependencies unclear
    
    return CognitiveProperties(**props)
```

### Property update rules for existing nodes

When a concept is re-encountered, properties update based on the **nature of the re-encounter**:

```python
@dataclass
class UpdateTrigger:
    """What happened when re-encountering the concept"""
    exposure_type: str           # "mention" | "application" | "elaboration" | "contrast"
    depth_increase: bool         # Did text add new depth?
    example_provided: bool       # Was a concrete example given?
    connection_made: bool        # Was it connected to other concepts?
    contradiction_found: bool    # Does it contradict previous understanding?

def update_properties(
    current: CognitiveProperties,
    trigger: UpdateTrigger,
    exposure_count: int
) -> CognitiveProperties:
    
    updated = current.copy()
    
    # SENSITIVITY: Increases with varied contexts showing subtle applications
    if trigger.exposure_type == "application":
        updated.sensitivity = bounded_increase(
            current.sensitivity, 
            delta=0.08,
            decay_factor=exposure_count  # Diminishing returns
        )
    elif trigger.exposure_type == "contrast":
        # Seeing what it ISN'T helps detection
        updated.sensitivity = bounded_increase(current.sensitivity, delta=0.05)
    
    # BANDWIDTH: Increases when new aspects/dimensions revealed
    if trigger.depth_increase:
        updated.bandwidth = bounded_increase(
            current.bandwidth,
            delta=0.10,
            decay_factor=exposure_count
        )
    if trigger.connection_made:
        updated.bandwidth = bounded_increase(current.bandwidth, delta=0.05)
    
    # AUTOMATICITY: Increases with repeated exposure (power law)
    # Based on Fitts & Posner's skill acquisition research
    automaticity_gain = 0.03 * (1 / math.sqrt(exposure_count))  # Power law decay
    if trigger.exposure_type in ["mention", "application"]:
        updated.automaticity = bounded_increase(
            current.automaticity,
            delta=automaticity_gain
        )
    
    # PRECISION: Increases with examples and corrections
    if trigger.example_provided:
        updated.precision = bounded_increase(current.precision, delta=0.08)
    if trigger.contradiction_found:
        # Contradictions first decrease then increase precision
        if current.precision < 0.5:
            updated.precision = bounded_decrease(current.precision, delta=0.05)
        else:
            updated.precision = bounded_increase(current.precision, delta=0.03)
    
    # LATENCY: Decreases (improves) with exposure, especially repeated retrieval
    # Based on spreading activation theory
    latency_improvement = 0.05 * (1 / math.sqrt(exposure_count))
    updated.latency = bounded_decrease(
        current.latency,
        delta=latency_improvement
    )
    
    return updated

def bounded_increase(value: float, delta: float, decay_factor: int = 1) -> float:
    """Increase with diminishing returns near ceiling"""
    adjusted_delta = delta / math.sqrt(decay_factor) if decay_factor > 1 else delta
    room = 1.0 - value
    return value + (room * adjusted_delta * 0.5)  # Asymptotic approach

def bounded_decrease(value: float, delta: float) -> float:
    """Decrease with floor at 0.05"""
    return max(0.05, value - delta)
```

### Update trigger detection via LLM

```
Analyze how this concept reappears in the current section.

CONCEPT: {concept.name}
PREVIOUS DESCRIPTION: {concept.description}
NEW CONTEXT: {section_text_excerpt}

Classify the re-encounter:
1. exposure_type: How does the concept appear?
   - "mention": Brief reference without elaboration
   - "application": Used to explain/do something new
   - "elaboration": More detail/depth added
   - "contrast": Compared with alternatives or counterexamples

2. depth_increase: Does this add NEW dimensions not in previous description? (true/false)
3. example_provided: Is a concrete example given? (true/false)  
4. connection_made: Is it explicitly connected to other concepts? (true/false)
5. contradiction_found: Does this contradict previous understanding? (true/false)

OUTPUT (JSON):
{
  "exposure_type": "...",
  "depth_increase": true/false,
  "example_provided": true/false,
  "connection_made": true/false,
  "contradiction_found": true/false,
  "evidence": "brief quote supporting classification"
}
```

---

## Stage 6: Graph integration with Neo4j

The final stage commits all changes to Neo4j in optimized batch operations. For shadow graph generation (**30-60 seconds acceptable**), quality is prioritized over speed. For lattice updates (**under 10 seconds**), operations are batched per section.

**Batch node creation:**
```cypher
// Create/update nodes in batch
UNWIND $nodes AS node
MERGE (c:Concept {id: node.id})
ON CREATE SET 
    c.name = node.name,
    c.type = node.type,
    c.description = node.description,
    c.sensitivity = node.sensitivity,
    c.bandwidth = node.bandwidth,
    c.automaticity = node.automaticity,
    c.precision = node.precision,
    c.latency = node.latency,
    c.firstEncountered = node.sectionIndex,
    c.exposureCount = 1,
    c.createdAt = datetime()
ON MATCH SET
    c.description = CASE 
        WHEN size(node.description) > size(c.description) 
        THEN node.description 
        ELSE c.description 
    END,
    c.sensitivity = node.sensitivity,
    c.bandwidth = node.bandwidth,
    c.automaticity = node.automaticity,
    c.precision = node.precision,
    c.latency = node.latency,
    c.exposureCount = c.exposureCount + 1,
    c.sourceSection = c.sourceSection + [node.sectionIndex],
    c.updatedAt = datetime()
WITH c, node
CALL db.create.setNodeVectorProperty(c, 'embedding', node.embedding)
RETURN c.id
```

**Batch edge creation with deduplication:**
```cypher
// Create edges, avoiding duplicates
UNWIND $edges AS edge
MATCH (source:Concept {id: edge.sourceId})
MATCH (target:Concept {id: edge.targetId})
// Use MERGE with relationship type to prevent duplicates
CALL apoc.merge.relationship(
    source, 
    edge.type, 
    {sourceSection: edge.sourceSection}, 
    {
        strength: edge.strength,
        confidence: edge.confidence,
        createdAt: datetime()
    }, 
    target
) YIELD rel
// Update strength if relationship already existed
SET rel.strength = CASE 
    WHEN rel.strength IS NOT NULL 
    THEN (rel.strength + edge.strength) / 2  // Average on re-encounter
    ELSE edge.strength 
END
RETURN count(rel) AS created
```

**Cross-section dependency index:**
```cypher
// Index for efficient cross-section queries
CREATE INDEX concept_section IF NOT EXISTS 
FOR (c:Concept) ON (c.firstEncountered);

// Query pattern for finding prerequisites
MATCH (current:Concept)-[:depends_on|builds_on*1..3]->(prereq:Concept)
WHERE current.firstEncountered = $sectionIndex
  AND prereq.firstEncountered < $sectionIndex
RETURN prereq, 
       length(shortestPath((current)-[*]-(prereq))) AS distance
ORDER BY distance
```

---

## Error handling and confidence calibration

### Contradiction detection and resolution

```python
async def handle_contradiction(
    new_claim: Entity,
    existing_claim: Entity,
    section: Section
) -> ContradictionResolution:
    
    # Use LLM to classify contradiction type
    classification = await llm.generate(f"""
        These two claims appear to contradict:
        
        EXISTING: {existing_claim.description}
        (from section {existing_claim.firstEncountered})
        
        NEW: {new_claim.description}
        (from section {section.index})
        
        Classify the contradiction:
        1. REFINEMENT: New claim refines/updates old (keep new, mark old as superseded)
        2. PERSPECTIVE: Different valid viewpoints (keep both, link with 'contradicts')
        3. ERROR: One is factually wrong (flag for review)
        4. SCOPE: Different contexts where each applies (keep both, add context)
        
        OUTPUT: {{type, explanation, recommended_action}}
    """)
    
    if classification.type == "REFINEMENT":
        # Update existing node, don't create duplicate
        existing_claim.description = f"{existing_claim.description}\n\nUPDATED (section {section.index}): {new_claim.description}"
        existing_claim.precision *= 0.9  # Slight precision hit for needing update
        return ContradictionResolution.MERGED
        
    elif classification.type == "PERSPECTIVE":
        # Create contradiction edge
        edge = Edge(
            source=new_claim.id,
            target=existing_claim.id,
            type="contradicts",
            strength=0.8,
            evidence=classification.explanation
        )
        return ContradictionResolution.LINKED
        
    elif classification.type == "ERROR":
        # Flag for human review
        await flag_for_review(new_claim, existing_claim, classification.explanation)
        return ContradictionResolution.FLAGGED
        
    else:  # SCOPE
        # Add context tags to both
        new_claim.context = classification.new_context
        existing_claim.context = classification.existing_context
        return ContradictionResolution.CONTEXTUALIZED
```

### Confidence calibration

Following the DoublyCal framework, we calibrate confidence on two levels:

```python
def calibrate_extraction_confidence(
    llm_confidence: float,
    entity: Entity,
    resolution_result: ResolutionResult
) -> float:
    """
    Calibrate raw LLM confidence using evidence quality signals
    """
    base_confidence = llm_confidence
    
    # Adjust based on resolution path
    resolution_adjustments = {
        ResolutionResult.EXACT_MATCH: 1.0,      # High confidence
        ResolutionResult.EMBEDDING_MATCH: 0.95,
        ResolutionResult.LLM_MATCH: 0.85,
        ResolutionResult.NEW_ENTITY: 0.90       # Slightly lower for new
    }
    
    adjusted = base_confidence * resolution_adjustments[resolution_result]
    
    # Adjust based on description quality
    if len(entity.description) < 50:
        adjusted *= 0.9  # Short descriptions = lower confidence
    
    # Adjust based on source evidence
    if entity.evidence_quote and len(entity.evidence_quote) > 20:
        adjusted = min(1.0, adjusted * 1.05)  # Boost for explicit evidence
    
    return round(adjusted, 3)
```

---

## Redundancy prevention strategies

The algorithm employs multiple redundancy prevention mechanisms:

| Mechanism | Stage | Purpose |
|-----------|-------|---------|
| Local deduplication | Stage 2 | Remove duplicates within single extraction |
| Embedding similarity threshold | Stage 3 | Catch semantic duplicates across graph |
| LLM resolution fallback | Stage 3 | Handle ambiguous near-duplicates |
| Edge MERGE pattern | Stage 6 | Prevent duplicate relationships |
| Minimum strength threshold | Stage 4 | Filter trivial relationships (strength < 0.3) |

**Trivial edge filtering:**
```python
def is_trivial_edge(edge: Edge, source: Entity, target: Entity) -> bool:
    """Filter edges that add no meaningful information"""
    
    # Same entity type with generic relationship
    if source.type == target.type and edge.type in ["supports", "elaborates"]:
        if edge.strength < 0.4:
            return True
    
    # Reflexive or near-reflexive
    if source.name.lower() in target.name.lower():
        return True
    
    # Low confidence extraction
    if edge.confidence < 0.5:
        return True
    
    return False
```

---

## Use case differentiation

### Shadow graph generation (pre-reading)

```python
async def generate_shadow_graph(
    section: Section,
    user_sketch: str,           # User's prediction of what they'll learn
    book_context: BookContext
) -> ShadowGraph:
    """
    Generate predicted knowledge graph before user reads.
    Optimize for QUALITY - 30-60 seconds acceptable.
    """
    # Stage 1: Distill with user sketch context
    semantic_block = await distill_section(
        section, 
        book_context,
        additional_context=f"User predicts learning: {user_sketch}"
    )
    
    # Stage 2-4: Full extraction pipeline
    entities = await extract_entities(semantic_block)
    resolved = await batch_resolve_entities(entities, book_context.graph)
    edges = await extract_edges(resolved, section)
    
    # Stage 5: Initialize properties (all new for shadow)
    for entity in resolved.new_entities:
        entity.properties = initialize_properties(entity, section)
    
    # Stage 6: Create shadow subgraph (not committed to main graph)
    shadow = ShadowGraph(
        entities=resolved.all_entities,
        edges=edges,
        predictions=generate_predictions(resolved, user_sketch)
    )
    
    return shadow
```

### Lattice updates (during reading)

```python
async def update_lattice(
    highlights: list[Highlight],
    notes: list[Note],
    questions: list[Question],
    section: Section,
    lattice: Neo4jGraph
) -> LatticeUpdate:
    """
    Update knowledge graph based on actual reading engagement.
    Optimize for QUALITY but batch per section - under 10 seconds.
    """
    # Skip Stage 1 - use actual highlights instead
    semantic_block = SemanticBlock(
        terms=[h.as_term() for h in highlights],
        propositions=[n.as_proposition() for n in notes],
        questions=[q.as_gap() for q in questions]
    )
    
    # Stage 2-4: Extraction pipeline
    entities = await extract_entities(semantic_block)
    resolved = await batch_resolve_entities(entities, lattice)
    edges = await extract_edges(resolved, section)
    
    # Stage 5: Differential property updates
    for entity in resolved.matched_entities:
        trigger = await detect_update_trigger(entity, section)
        entity.properties = update_properties(
            entity.properties,
            trigger,
            entity.exposureCount
        )
    
    for entity in resolved.new_entities:
        entity.properties = initialize_properties(entity, section)
    
    # Stage 6: Batch commit
    await lattice.batch_upsert(resolved.all_entities, edges)
    
    return LatticeUpdate(
        new_nodes=len(resolved.new_entities),
        updated_nodes=len(resolved.matched_entities),
        new_edges=len(edges)
    )
```

---

## Performance optimization patterns

**For shadow graph (quality-optimized):**
- Full gleaning passes (up to 3 iterations)
- Conservative similarity threshold (0.85)
- Complete cross-section dependency scan
- LLM judgment for all ambiguous resolutions

**For lattice updates (balanced):**
- Single extraction pass with higher temperature (0.4)
- Aggressive similarity threshold (0.80)
- Limited cross-section scan (last 5 sections only)
- Cache embeddings for frequently accessed nodes

```python
# Caching strategy for lattice updates
@lru_cache(maxsize=1000)
def get_cached_embedding(node_id: str) -> np.ndarray:
    return graph.get_node(node_id).embedding

# Batch embedding computation
async def compute_embeddings_batch(texts: list[str]) -> list[np.ndarray]:
    """Process embeddings in batches of 100 for API efficiency"""
    embeddings = []
    for batch in chunks(texts, 100):
        batch_result = await embedding_model.encode_batch(batch)
        embeddings.extend(batch_result)
    return embeddings
```

This algorithm synthesizes the best practices from academic research and production systems into a cohesive pipeline optimized for educational knowledge graph construction. The cognitive property model provides a unique foundation for tracking not just *what* a learner knows, but *how well* they know it across multiple dimensions of expertise.