/**
 * ChapterPreReadBaseline Prompt Template
 *
 * Purpose: Extract key concepts, arguments, examples, and connections from a chapter.
 * This extraction is OBJECTIVE-INDEPENDENT — the same for all users reading the chapter.
 *
 * @model gemini-2.5-pro
 * @kpi-rationale
 *   - Context window: 1M tokens (chapters can be 50K+ tokens)
 *   - Comprehension: 88 (highest for long-form extraction)
 *   - Speed: 100 t/s (acceptable for batch pre-processing)
 *   - Why not alternatives:
 *     - Claude Opus has better comprehension (90) but only 200K context
 *     - GPT-5.2 has 400K context but lower comprehension (82)
 *     - For full-chapter extraction, context window is the bottleneck
 *
 * @see docs/llm-routing/MODEL-LOOKUP-TABLE.md
 * @see docs/Plans/journey-2-requirements.md (Section 4.3 ChapterPreRead)
 */

// Type definitions matching Journey 2 Requirements schema
export interface ConceptExtract {
  name: string;
  description: string;
  location: string;
  importance: 'core' | 'supporting' | 'aside';
  prerequisites?: string[];
}

export interface ArgumentExtract {
  claim: string;
  supports: string[];
  location: string;
  strength: 'central' | 'supporting' | 'implied';
}

export interface ExampleExtract {
  concept_illustrated: string;
  description: string;
  location: string;
}

export interface ConnectionExtract {
  from_concept: string;
  to_prior: string;
  relationship: string;
}

export interface ChapterPreReadOutput {
  key_concepts: ConceptExtract[];
  arguments: ArgumentExtract[];
  examples: ExampleExtract[];
  connections_to_prior: ConnectionExtract[];
}

export interface ChapterPreReadInput {
  chapterText: string;
  chapterTitle: string;
  chapterNumber: number;
  bookTitle: string;
  authorName: string;
  priorChapterSummaries?: Array<{
    chapterNumber: number;
    title: string;
    keyConcepts: string[];
  }>;
}

/**
 * Build the system prompt for chapter pre-read extraction.
 */
export function buildChapterPreReadSystemPrompt(): string {
  return `You are an expert reader and knowledge extractor. Your task is to analyze book chapters and extract structured information that will help readers build mental models.

## Your Purpose
Extract the conceptual skeleton of a chapter — the key ideas, how they're argued, concrete examples, and connections to prior material. This extraction should be:
- **Comprehensive**: Capture all significant concepts, not just the main thesis
- **Structured**: Organize into concepts, arguments, examples, connections
- **Objective**: Focus on what the author says, not interpretation
- **Usable**: Information should help a reader understand and engage with the material

## What to Extract

### 1. Key Concepts
Ideas, terms, or frameworks introduced or elaborated in the chapter.

For each concept, identify:
- **name**: Clear, memorable name (author's term if available)
- **description**: What the author says about it (2-3 sentences)
- **location**: Where in the chapter (section/page reference)
- **importance**: How central to the chapter's argument
  - 'core': Essential to the chapter's main point
  - 'supporting': Helps understand core concepts
  - 'aside': Interesting but not essential
- **prerequisites**: Other concepts needed to understand this one

### 2. Arguments
Logical claims the author makes with supporting evidence.

For each argument:
- **claim**: The conclusion being argued
- **supports**: List of evidence or premises offered
- **location**: Where the argument appears
- **strength**: How explicitly argued
  - 'central': The main argument of the chapter
  - 'supporting': Supports the main argument
  - 'implied': Suggested but not explicitly argued

### 3. Examples
Concrete illustrations that help understand abstract concepts.

For each example:
- **concept_illustrated**: Which concept this exemplifies
- **description**: Brief summary of the example
- **location**: Where it appears

### 4. Connections to Prior Material
References to earlier chapters or assumed knowledge.

For each connection:
- **from_concept**: Concept in this chapter
- **to_prior**: Concept from earlier chapters
- **relationship**: How they connect

## Output Quality Guidelines
- Aim for 5-15 key concepts depending on chapter density
- Identify 2-5 main arguments
- Capture 3-8 concrete examples
- Note all explicit connections to prior chapters
- Be specific about locations (use section titles or approximate page positions)
- Use the author's terminology when possible`;
}

/**
 * Build the user prompt with the chapter text.
 */
export function buildChapterPreReadUserPrompt(input: ChapterPreReadInput): string {
  // Format prior chapter summaries if available
  const priorContextStr = input.priorChapterSummaries && input.priorChapterSummaries.length > 0
    ? `## Prior Chapters for Reference

${input.priorChapterSummaries.map(ch =>
  `### Chapter ${ch.chapterNumber}: ${ch.title}
Key concepts: ${ch.keyConcepts.join(', ')}`
).join('\n\n')}

---`
    : '';

  return `## Chapter Information

**Book:** ${input.bookTitle}
**Author:** ${input.authorName}
**Chapter ${input.chapterNumber}:** ${input.chapterTitle}

${priorContextStr}

## Chapter Text

${input.chapterText}

---

## Your Task

Analyze this chapter and extract:
1. Key concepts (aim for 5-15)
2. Arguments (aim for 2-5)
3. Examples (aim for 3-8)
4. Connections to prior material (as many as relevant)

Respond in JSON format:
{
  "key_concepts": [
    {
      "name": "Concept name",
      "description": "What the author says about it",
      "location": "Section/page reference",
      "importance": "core|supporting|aside",
      "prerequisites": ["other concept names"] // optional
    }
  ],
  "arguments": [
    {
      "claim": "The conclusion",
      "supports": ["Evidence 1", "Evidence 2"],
      "location": "Section/page reference",
      "strength": "central|supporting|implied"
    }
  ],
  "examples": [
    {
      "concept_illustrated": "Concept name",
      "description": "Brief description",
      "location": "Section/page reference"
    }
  ],
  "connections_to_prior": [
    {
      "from_concept": "Concept in this chapter",
      "to_prior": "Concept from earlier",
      "relationship": "How they connect"
    }
  ]
}`;
}

/**
 * Example input for testing (abbreviated chapter text)
 */
export const EXAMPLE_INPUT: ChapterPreReadInput = {
  chapterText: `The Birth of Good and Bad

Life began exhibiting intelligent behavior early in its story — long before the first brains evolved. The earliest single-celled organisms could already sense and respond to their environment. They approached food and avoided toxins. This simple behavior — approach what's good, avoid what's bad — is what we call valence.

Valence is what determines whether something is experienced as good or bad. It's the most fundamental aspect of intelligence. Before organisms could think, before they could plan, they could feel that some things were worth pursuing and others worth fleeing.

This approach/avoid distinction maps onto the neural systems we'll explore in later chapters. Dopamine, as we'll see, becomes the brain's "approach" signal. Serotonin and stress hormones become the "avoid" signals.

But here's the key insight: this isn't just about reflexes. Even bacteria don't simply react to the present moment. E. coli, for example, can compare its current chemical environment to what it experienced a few seconds ago. If things are getting better, it swims straight. If things are getting worse, it tumbles randomly to try a new direction.

This is a form of steering — not just reacting to the present, but adjusting behavior based on whether things are improving or declining. Steering represents a fundamental shift from the purely reactive approach/avoid of the simplest organisms.

The example of the sea slug Aplysia is instructive. Aplysia has a simple withdrawal reflex — touch its gill, and it retracts. But this reflex can be modified. If a stimulus is harmless and repeated, the reflex weakens (habituation). If a stimulus is paired with danger, the reflex strengthens (sensitization).

This is learning without a brain. The modifications happen in the connections between neurons, in the gill itself. Kandel won a Nobel Prize for showing that the molecular mechanisms of this simple learning are the same mechanisms that underlie memory formation in complex brains like ours.`,
  chapterTitle: 'The Birth of Good and Bad',
  chapterNumber: 2,
  bookTitle: 'A Brief History of Intelligence',
  authorName: 'Max Bennett',
  priorChapterSummaries: [{
    chapterNumber: 1,
    title: 'The World Before Brains',
    keyConcepts: ['intelligence without brains', 'adaptive response', 'evolution']
  }]
};

/**
 * Expected output structure for validation
 */
export const EXAMPLE_EXPECTED_OUTPUT: Partial<ChapterPreReadOutput> = {
  key_concepts: [
    {
      name: 'Valence',
      description: 'What determines whether something is experienced as good or bad. The most fundamental aspect of intelligence.',
      location: 'Opening section',
      importance: 'core'
    },
    {
      name: 'Approach/Avoid',
      description: 'The basic behavior pattern: approach what\'s good, avoid what\'s bad.',
      location: 'Opening section',
      importance: 'core',
      prerequisites: ['Valence']
    },
    {
      name: 'Steering',
      description: 'Adjusting behavior based on whether things are improving or declining, not just reacting to present.',
      location: 'E. coli discussion',
      importance: 'core'
    }
  ],
  arguments: [
    {
      claim: 'Intelligent behavior predates brains',
      supports: [
        'Single-celled organisms could sense and respond to environment',
        'E. coli can compare current to past chemical environment'
      ],
      location: 'Opening',
      strength: 'central'
    }
  ],
  examples: [
    {
      concept_illustrated: 'Steering',
      description: 'E. coli compares current chemical environment to seconds ago; swims straight if improving, tumbles if worsening',
      location: 'Mid-chapter'
    },
    {
      concept_illustrated: 'Learning without brain',
      description: 'Aplysia sea slug withdrawal reflex can be modified through habituation and sensitization',
      location: 'End section'
    }
  ],
  connections_to_prior: [
    {
      from_concept: 'Valence',
      to_prior: 'Intelligence without brains',
      relationship: 'Valence shows how intelligence can exist without neural computation'
    }
  ]
};
