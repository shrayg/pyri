/**
 * TargetDeltaBaseline Prompt Template
 *
 * Purpose: Construct a personalized hypothesis of what the user should learn
 * from this chapter, given their current Lattice and reading objective.
 *
 * @model gpt-5.2-2025-12-11
 * @kpi-rationale
 *   - Reasoning: 95 (highest — this is a complex inference task)
 *   - Structured output: 96 (excellent JSON adherence)
 *   - Context: 400K (sufficient for Lattice + ChapterPreRead)
 *   - Why not alternatives:
 *     - Claude Opus has dialogue 98 but reasoning only 92
 *     - Gemini 2.5 Pro has reasoning 85, not sufficient for personalization
 *     - This task requires predicting what user should learn — pure reasoning
 *
 * @see docs/llm-routing/MODEL-LOOKUP-TABLE.md
 * @see docs/Plans/journey-2-requirements.md (Section 4.4 TargetLatticeDelta)
 */

import { JOURNEY2_CONFIG } from '../../../config/journey2/journey2.config';

// Type definitions matching Journey 2 Requirements schema
export interface ExpectedNewNode {
  name: string;
  description: string;
  source_location: string;
  relevance_to_objective: string;
  connects_to_existing: string[];
  expected_initial_properties: {
    sensitivity: number;
    bandwidth: number;
    automaticity: number;
    precision: number;
    latency: number;
  };
  importance: 'must_grasp' | 'should_grasp' | 'nice_to_grasp';
}

export interface ExpectedStrengthening {
  existing_node_id: string;
  existing_node_name: string;
  chapter_evidence: string[];
  expected_property_delta: {
    sensitivity?: number;
    bandwidth?: number;
    automaticity?: number;
    precision?: number;
    latency?: number;
  };
  reason: string;
}

export interface ExpectedNewEdge {
  source: string;
  target: string;
  relationship: string;
  basis: string;
}

export interface EngagementSignal {
  concept_name: string;
  expected_engagement: 'highlight' | 'question' | 'connection' | 'any';
  location_hint: string;
  if_missed: {
    severity: 'critical' | 'notable' | 'minor';
    recovery_prompt?: string;
  };
}

export interface TargetDeltaOutput {
  expected_new_nodes: ExpectedNewNode[];
  expected_strengthening: ExpectedStrengthening[];
  expected_new_edges: ExpectedNewEdge[];
  priority_concepts: string[];
  engagement_signals: EngagementSignal[];
}

export interface TargetDeltaInput {
  // ChapterPreRead output
  chapterPreRead: {
    key_concepts: Array<{
      name: string;
      description: string;
      importance: 'core' | 'supporting' | 'aside';
    }>;
    arguments: Array<{
      claim: string;
      strength: 'central' | 'supporting' | 'implied';
    }>;
    examples: Array<{
      concept_illustrated: string;
      description: string;
    }>;
  };

  // User's current mental models
  userLattice: {
    nodes: Array<{
      id: string;
      name: string;
      description?: string;
      confidence: number;
      properties: {
        sensitivity: number;
        bandwidth: number;
        automaticity: number;
        precision: number;
        latency: number;
      };
    }>;
    edges: Array<{
      source: string;
      target: string;
      relationship: string;
    }>;
  };

  // User profile
  userSketch: {
    areas: string[];
    patterns: {
      responds_well_to: string[];
      struggles_with: string[];
    };
  };

  // Why the user is reading
  userObjective: string;

  // Chapter metadata
  chapterInfo: {
    title: string;
    chapterNumber: number;
    bookTitle: string;
  };
}

/**
 * Build the system prompt for target delta construction.
 */
export function buildTargetDeltaSystemPrompt(): string {
  return `You are an expert learning scientist who constructs personalized learning targets. Given what a reader already knows and why they're reading, you predict what they should learn from a chapter.

## Your Purpose
Create a TargetLatticeDelta — a hypothesis about:
1. What NEW mental models this reader should acquire from this chapter
2. Which EXISTING mental models should be strengthened
3. What NEW CONNECTIONS should form between concepts
4. What engagement signals to watch for during reading

## Key Principles

### 1. Personalization Matters
The same chapter produces different Targets for different readers:
- A cognitive science expert reading about evolution needs different things than a software engineer
- Someone with strong "Evolution as Optimizer" shouldn't re-learn it but should see new applications
- A user struggling with "dense lists" shouldn't be expected to absorb a detailed taxonomy

### 2. Importance Levels
Not all learning is equally critical:
- **must_grasp**: Essential for the chapter to make sense; blocks understanding of later chapters
- **should_grasp**: Important for full understanding; user would miss significant value without it
- **nice_to_grasp**: Enriches understanding but not essential

### 3. Realistic Property Estimates
New concepts start weak:
- sensitivity: 0.2-0.3 (just learning to recognize)
- bandwidth: 0.2-0.3 (can handle simple cases)
- automaticity: 0.1-0.2 (requires conscious effort)
- precision: 0.2-0.3 (still fuzzy on boundaries)
- latency: 0.2-0.3 (slow to apply)

### 4. Engagement Signals
Predict HOW the user might engage with each key concept:
- **highlight**: They'll mark this as interesting
- **question**: They'll ask about this
- **connection**: They'll relate it to something else
- **any**: Any engagement counts

### 5. Recovery Prompts
For missed content, provide gentle prompts that Pyri could use:
- NOT accusatory ("You skipped...")
- Instead: curious, helpful ("The author made an interesting point about X on page Y. Worth a look?")

## Output Structure
Your output should enable Pyri to:
1. Know what to look for during reading
2. Recognize when user engages with expected concepts
3. Notice when user exceeds expectations (unexpected insights)
4. Detect when user misses something important`;
}

/**
 * Build the user prompt with specific context.
 */
export function buildTargetDeltaUserPrompt(input: TargetDeltaInput): string {
  // Format Lattice
  const latticeNodesStr = input.userLattice.nodes.length > 0
    ? input.userLattice.nodes
        .map(n => `- ${n.name} (confidence: ${n.confidence.toFixed(2)})
    Properties: S=${n.properties.sensitivity.toFixed(2)}, B=${n.properties.bandwidth.toFixed(2)}, A=${n.properties.automaticity.toFixed(2)}, P=${n.properties.precision.toFixed(2)}, L=${n.properties.latency.toFixed(2)}
    ${n.description ? `Description: ${n.description}` : ''}`)
        .join('\n')
    : '(No existing mental models — cold start)';

  const latticeEdgesStr = input.userLattice.edges.length > 0
    ? input.userLattice.edges
        .map(e => `- ${e.source} → ${e.target} (${e.relationship})`)
        .join('\n')
    : '(No existing connections)';

  // Format ChapterPreRead
  const conceptsStr = input.chapterPreRead.key_concepts
    .map(c => `- ${c.name} [${c.importance}]: ${c.description}`)
    .join('\n');

  const argumentsStr = input.chapterPreRead.arguments
    .map(a => `- ${a.claim} [${a.strength}]`)
    .join('\n');

  const examplesStr = input.chapterPreRead.examples
    .map(e => `- ${e.concept_illustrated}: ${e.description}`)
    .join('\n');

  return `## Chapter Information

**Book:** ${input.chapterInfo.bookTitle}
**Chapter ${input.chapterInfo.chapterNumber}:** ${input.chapterInfo.title}

## What's In This Chapter (ChapterPreRead)

### Key Concepts
${conceptsStr}

### Arguments
${argumentsStr}

### Examples
${examplesStr}

## User's Current State

### Reading Objective
${input.userObjective}

### Areas of Interest
${input.userSketch.areas.join(', ')}

### Learning Patterns
- Responds well to: ${input.userSketch.patterns.responds_well_to.join(', ')}
- Struggles with: ${input.userSketch.patterns.struggles_with.join(', ')}

### Current Mental Models (Lattice)

**Nodes:**
${latticeNodesStr}

**Connections:**
${latticeEdgesStr}

## Your Task

Construct a TargetLatticeDelta that:
1. Identifies NEW mental models this user should acquire (considering what they already know)
2. Identifies EXISTING mental models that should strengthen (with specific property deltas)
3. Predicts NEW CONNECTIONS they should make
4. Prioritizes concepts by relevance to their objective
5. Defines engagement signals to watch during reading

Respond in JSON format:
{
  "expected_new_nodes": [
    {
      "name": "Concept name",
      "description": "What user should understand",
      "source_location": "Where in chapter",
      "relevance_to_objective": "How this helps their goal",
      "connects_to_existing": ["existing node names"],
      "expected_initial_properties": {
        "sensitivity": 0.2-0.3,
        "bandwidth": 0.2-0.3,
        "automaticity": 0.1-0.2,
        "precision": 0.2-0.3,
        "latency": 0.2-0.3
      },
      "importance": "must_grasp|should_grasp|nice_to_grasp"
    }
  ],
  "expected_strengthening": [
    {
      "existing_node_id": "node-id",
      "existing_node_name": "Node name",
      "chapter_evidence": ["What in chapter relates"],
      "expected_property_delta": {
        "sensitivity": +0.05 to +0.15,
        "precision": +0.05 to +0.15
      },
      "reason": "Why this should strengthen"
    }
  ],
  "expected_new_edges": [
    {
      "source": "Node name",
      "target": "Node name",
      "relationship": "supports|extends|enables|etc",
      "basis": "What in chapter establishes this connection"
    }
  ],
  "priority_concepts": ["Ordered list of concept names by relevance to objective"],
  "engagement_signals": [
    {
      "concept_name": "Concept name",
      "expected_engagement": "highlight|question|connection|any",
      "location_hint": "Where user might encounter this",
      "if_missed": {
        "severity": "critical|notable|minor",
        "recovery_prompt": "Gentle suggestion Pyri could make"
      }
    }
  ]
}`;
}

/**
 * Example input for testing
 */
export const EXAMPLE_INPUT: TargetDeltaInput = {
  chapterPreRead: {
    key_concepts: [
      { name: 'Valence', description: 'What determines whether something is experienced as good or bad', importance: 'core' },
      { name: 'Approach/Avoid', description: 'Basic behavior pattern: approach good, avoid bad', importance: 'core' },
      { name: 'Steering', description: 'Adjusting behavior based on improvement/decline', importance: 'core' },
      { name: 'Habituation', description: 'Reflex weakening with harmless repetition', importance: 'supporting' },
      { name: 'Sensitization', description: 'Reflex strengthening when paired with danger', importance: 'supporting' }
    ],
    arguments: [
      { claim: 'Intelligent behavior predates brains', strength: 'central' },
      { claim: 'Learning can occur without central nervous system', strength: 'supporting' }
    ],
    examples: [
      { concept_illustrated: 'Steering', description: 'E. coli chemical gradient comparison' },
      { concept_illustrated: 'Learning without brain', description: 'Aplysia gill withdrawal reflex modification' }
    ]
  },
  userLattice: {
    nodes: [
      {
        id: 'stub-001',
        name: 'Evolution as Optimizer',
        description: 'Natural selection optimizes for survival',
        confidence: 0.5,
        properties: { sensitivity: 0.5, bandwidth: 0.4, automaticity: 0.6, precision: 0.3, latency: 0.5 }
      }
    ],
    edges: []
  },
  userSketch: {
    areas: ['Building Pyri', 'Cognitive science', 'AI/ML'],
    patterns: {
      responds_well_to: ['Socratic questioning', 'Analogies to lived experience'],
      struggles_with: ['Dense lists without chunking']
    }
  },
  userObjective: 'Understand how intelligence evolved to inform Pyri\'s design',
  chapterInfo: {
    title: 'The Birth of Good and Bad',
    chapterNumber: 2,
    bookTitle: 'A Brief History of Intelligence'
  }
};

/**
 * Expected output structure for validation
 */
export const EXAMPLE_EXPECTED_OUTPUT: Partial<TargetDeltaOutput> = {
  expected_new_nodes: [
    {
      name: 'Valence',
      importance: 'must_grasp',
      relevance_to_objective: 'Core concept for understanding how intelligence navigates the world — directly applicable to Pyri\'s design',
      connects_to_existing: ['Evolution as Optimizer'],
      expected_initial_properties: {
        sensitivity: 0.25,
        bandwidth: 0.25,
        automaticity: 0.15,
        precision: 0.25,
        latency: 0.25
      },
      source_location: 'Opening section',
      description: 'The fundamental approach/avoid signal that determines whether something is experienced as good or bad'
    }
  ],
  expected_strengthening: [
    {
      existing_node_id: 'stub-001',
      existing_node_name: 'Evolution as Optimizer',
      chapter_evidence: ['Valence as evolved solution to navigation', 'Learning mechanisms shaped by selection'],
      expected_property_delta: {
        precision: 0.1,  // Chapter provides concrete mechanisms
        sensitivity: 0.05  // More contexts where evolution applies
      },
      reason: 'Chapter shows specific mechanisms evolution produced, increasing precision'
    }
  ],
  priority_concepts: ['Valence', 'Steering', 'Approach/Avoid', 'Habituation', 'Sensitization'],
  engagement_signals: [
    {
      concept_name: 'Valence',
      expected_engagement: 'highlight',
      location_hint: 'Definition in opening section',
      if_missed: {
        severity: 'critical',
        recovery_prompt: 'The section on valence is worth revisiting — it\'s foundational to everything that follows.'
      }
    }
  ]
};
