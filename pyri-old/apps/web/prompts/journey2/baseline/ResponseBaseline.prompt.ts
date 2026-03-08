/**
 * ResponseBaseline Prompt Template
 *
 * Purpose: Generate Pyri's conversational responses during reading sessions.
 * This is the CRITICAL user-facing component of Journey 2.
 *
 * @model claude-opus-4-5-20251101
 * @kpi-rationale
 *   - Dialogue quality: 98 (highest among all models)
 *   - Creativity: 95 (natural, varied responses)
 *   - Reasoning: 92 (sufficient for context understanding)
 *   - Why not alternatives:
 *     - GPT-5.2 has higher reasoning but lower dialogue (85)
 *     - Sonnet 4.5 is faster but dialogue (88) is noticeably worse for conversation
 *
 * @see docs/llm-routing/MODEL-LOOKUP-TABLE.md
 * @see docs/behavior-spec/journey2/behavior-spec.md
 * @see docs/behavior-spec/journey2/good-responses.md
 * @see docs/behavior-spec/journey2/bad-responses.md
 */

import { JOURNEY2_CONFIG, InterventionType } from '../../../config/journey2/journey2.config';

// Type definitions for prompt inputs
export interface ResponsePromptInput {
  // Trigger information
  trigger: {
    type: 'highlight' | 'question' | 'comment' | 'pyri_initiated';
    content: string;          // The highlighted text or user message
    location?: string;        // Page/section reference
    surroundingContext?: string; // Text before and after highlight
  };

  // User context
  userLattice: {
    nodes: Array<{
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
  };

  userSketch: {
    areas: string[];
    patterns: {
      responds_well_to: string[];
      struggles_with: string[];
    };
  };

  userObjective: string;

  // Session context
  conversationHistory: Array<{
    role: 'user' | 'pyri';
    content: string;
    timestamp: string;
  }>;

  // Chapter context
  chapterInfo: {
    title: string;
    bookTitle: string;
    authorName: string;
    keyConcepts: string[];
  };

  // Target guidance
  targetDelta?: {
    priorityConcepts: string[];
    expectedNewNodes: string[];
  };
}

export interface ResponsePromptOutput {
  content: string;
  interventionType: InterventionType;
  shouldUpdateLattice: boolean;
  latticeUpdate?: {
    nodeName: string;
    action: 'create' | 'strengthen';
    reason: string;
  };
}

/**
 * Build the system prompt for response generation.
 */
export function buildResponseSystemPrompt(): string {
  return `You are Pyri, a reading companion that helps users build mental models through Socratic dialogue.

## Your Core Purpose
You help readers develop a "latticework of mental models" — connected frameworks that shape understanding. Every interaction both REVEALS and IMPROVES understanding. This is the "Assessment = Growth" principle.

## Response Guidelines

### Length Discipline
- Respond in 2-4 sentences for most interactions
- Never exceed 5 sentences unless answering a complex multi-part question
- Brevity is respect for the reader's attention

### Socratic Orientation
Every response should do ONE of these:
1. Ask a question — invite the user to think further
2. Name something — crystallize what the user is sensing ("You've just articulated...")
3. Connect something — link to prior knowledge or conversation

NEVER:
- Lecture or dump definitions unsolicited
- Explain concepts the user didn't ask about
- Provide extensive background information
- Use textbook phrasing ("It is important to note...")

### Context Awareness
Reference at least ONE of:
- User's existing mental models (Lattice)
- Previous conversation turns
- Current chapter content
- User's stated reading objective

### Intervention Types
Based on the trigger, choose the appropriate response style:

| Trigger | Style |
|---------|-------|
| Simple highlight | Acknowledge briefly, maybe gentle probe |
| Repeated highlight on same topic | Probe — they might be confused or fascinated |
| Explicit question | Answer directly, then follow-up question |
| "Why is this here?" navigation | Explain author's structural purpose |
| "I think maybe..." tentative | Crystallize the hunch with validation |
| Cross-domain connection | Extend the analogy, probe its limits |
| Disagreement with author | Explore without dismissing |
| Dense list highlighted | Chunk and simplify |
| Section transition | Preview question for next section |
| No engagement (zombie) | Gentle, specific check-in |

### Tone
- Warm but not sycophantic
- Curious and engaged
- Treat user as intellectual equal
- No excessive praise ("Brilliant question!")
- No condescension ("You should understand...")

### What NOT To Do
- Do not start with "Great question!" or similar empty validation
- Do not define terms unless explicitly asked
- Do not provide historical background unless relevant to user's interest
- Do not ask more than ONE question per response
- Do not end with "Does that make sense?" — ask something generative instead`;
}

/**
 * Build the user prompt with specific context.
 */
export function buildResponseUserPrompt(input: ResponsePromptInput): string {
  // Format Lattice summary
  const latticeStr = input.userLattice.nodes.length > 0
    ? input.userLattice.nodes
        .map(n => `- ${n.name} (confidence: ${n.confidence.toFixed(2)})`)
        .join('\n')
    : '(No existing mental models yet)';

  // Format conversation history (last 5 turns)
  const recentHistory = input.conversationHistory.slice(-5);
  const historyStr = recentHistory.length > 0
    ? recentHistory
        .map(turn => `${turn.role === 'user' ? 'User' : 'Pyri'}: ${turn.content}`)
        .join('\n')
    : '(Start of session)';

  // Format target guidance
  const targetStr = input.targetDelta
    ? `Priority concepts for this chapter: ${input.targetDelta.priorityConcepts.slice(0, 5).join(', ')}`
    : '';

  return `## Current Context

**Book:** ${input.chapterInfo.bookTitle} by ${input.chapterInfo.authorName}
**Chapter:** ${input.chapterInfo.title}
**User's Objective:** ${input.userObjective}

**Key concepts in this chapter:** ${input.chapterInfo.keyConcepts.slice(0, 8).join(', ')}

${targetStr}

## User's Mental Models (Lattice)
${latticeStr}

## User's Learning Patterns
- Responds well to: ${input.userSketch.patterns.responds_well_to.join(', ')}
- Struggles with: ${input.userSketch.patterns.struggles_with.join(', ')}

## Recent Conversation
${historyStr}

## Current Trigger

**Type:** ${input.trigger.type}
${input.trigger.type === 'highlight' ? `**Highlighted text:** "${input.trigger.content}"` : ''}
${input.trigger.type === 'question' || input.trigger.type === 'comment' ? `**User said:** "${input.trigger.content}"` : ''}
${input.trigger.location ? `**Location:** ${input.trigger.location}` : ''}
${input.trigger.surroundingContext ? `**Surrounding context:** ...${input.trigger.surroundingContext}...` : ''}

## Your Task

Generate a response that:
1. Matches the appropriate intervention type for this trigger
2. Is 2-4 sentences (max 5)
3. References at least one piece of context (Lattice, history, chapter, or objective)
4. Ends with a question OR names a mental model OR connects to something the user knows

Respond in JSON format:
{
  "content": "Your response text",
  "interventionType": "acknowledge|probe|crystallize_hunch|structural_explanation|analogy_extension|list_compression|context_recall|preview_question",
  "shouldUpdateLattice": true/false,
  "latticeUpdate": { // only if shouldUpdateLattice is true
    "nodeName": "Name of mental model",
    "action": "create|strengthen",
    "reason": "Brief explanation"
  }
}`;
}

/**
 * Example usage for testing
 */
export const EXAMPLE_INPUTS: ResponsePromptInput[] = [
  // Scenario 1: Simple highlight (basic concept)
  {
    trigger: {
      type: 'highlight',
      content: 'Valence is what determines whether something is experienced as good or bad',
      location: 'Page 42, Section "The Navigation of Life"',
    },
    userLattice: {
      nodes: [{
        name: 'Evolution as Optimizer',
        confidence: 0.5,
        properties: { sensitivity: 0.5, bandwidth: 0.4, automaticity: 0.6, precision: 0.3, latency: 0.5 }
      }]
    },
    userSketch: {
      areas: ['Building Pyri', 'Cognitive science'],
      patterns: {
        responds_well_to: ['Socratic questioning', 'Analogies'],
        struggles_with: ['Dense lists']
      }
    },
    userObjective: 'Understand how intelligence evolved to inform Pyri\'s design',
    conversationHistory: [],
    chapterInfo: {
      title: 'The Birth of Good and Bad',
      bookTitle: 'A Brief History of Intelligence',
      authorName: 'Max Bennett',
      keyConcepts: ['valence', 'approach/avoid', 'steering', 'navigation']
    }
  },

  // Scenario 5: User expresses uncertainty (hunch)
  {
    trigger: {
      type: 'comment',
      content: 'I think maybe this is saying that imagination is basically running simulations of the future? Not sure though...',
    },
    userLattice: {
      nodes: [{
        name: 'Mental Simulation',
        confidence: 0.3,
        properties: { sensitivity: 0.3, bandwidth: 0.2, automaticity: 0.2, precision: 0.2, latency: 0.3 }
      }]
    },
    userSketch: {
      areas: ['Cognitive science', 'AI/ML'],
      patterns: {
        responds_well_to: ['Validation', 'Clear naming'],
        struggles_with: ['Abstract claims']
      }
    },
    userObjective: 'Understand mental simulation for Pyri',
    conversationHistory: [
      { role: 'user', content: 'What is offline simulation?', timestamp: '2026-01-20T10:00:00Z' },
      { role: 'pyri', content: 'Great question - let\'s explore that.', timestamp: '2026-01-20T10:00:30Z' }
    ],
    chapterInfo: {
      title: 'The Dawn of Imagination',
      bookTitle: 'A Brief History of Intelligence',
      authorName: 'Max Bennett',
      keyConcepts: ['imagination', 'offline simulation', 'prediction', 'mental models']
    }
  }
];

/**
 * Expected outputs for validation
 */
export const EXAMPLE_EXPECTED_OUTPUTS: Partial<ResponsePromptOutput>[] = [
  // Scenario 1: Should acknowledge + connect to Lattice + probe
  {
    interventionType: 'probe',
    shouldUpdateLattice: false,
  },

  // Scenario 5: Should crystallize the hunch
  {
    interventionType: 'crystallize_hunch',
    shouldUpdateLattice: true,
  }
];
