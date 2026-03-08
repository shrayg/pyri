/**
 * Mock Response Generation Endpoint
 *
 * POST /api/journey2/mock/response
 *
 * Returns mock Pyri responses for frontend development.
 * Follows the contracts in contracts/journey2/services.ts
 *
 * @see PYR-15 Mock API Endpoints
 */

import {
  ResponseRequest,
  ResponseOutput,
  TriggerType,
} from '../../../contracts/journey2/services';
import { JOURNEY2_CONFIG, InterventionType } from '../../../config/journey2/journey2.config';

// =============================================================================
// MOCK DATA
// =============================================================================

/**
 * Map trigger types to appropriate intervention types
 */
const INTERVENTION_MAP: Record<TriggerType, Record<string, InterventionType>> = {
  highlight: {
    simple: 'acknowledge',
    repeated: 'probe',
    key_claim: 'probe',
    dense_list: 'list_compression',
    default: 'acknowledge',
  },
  question: {
    explicit: 'structural_explanation',
    navigation: 'structural_explanation',
    terminology: 'structural_explanation',
    default: 'probe',
  },
  comment: {
    tentative: 'crystallize_hunch',
    confident: 'analogy_extension',
    connection: 'analogy_extension',
    disagree: 'probe',
    default: 'probe',
  },
  pyri_initiated: {
    transition: 'preview_question',
    zombie: 'probe',
    default: 'probe',
  },
};

/**
 * Mock response templates by intervention type
 */
const RESPONSE_TEMPLATES: Record<InterventionType, string[]> = {
  acknowledge: [
    "You've highlighted an important passage. The author is setting up a key argument here.",
    "Good catch on this section. This connects to what we discussed earlier.",
    "This is a foundational concept for what comes next.",
  ],
  probe: [
    "What makes this stand out to you?",
    "How does this connect to your experience?",
    "What would change if this weren't true?",
  ],
  crystallize_hunch: [
    "It sounds like you're noticing a pattern here. Is it that the author is suggesting...",
    "Your intuition seems to be picking up on something. Could it be that...",
    "I sense you're forming a connection. Are you seeing how this relates to...",
  ],
  structural_explanation: [
    "This concept builds on the earlier discussion. The key relationship is how these ideas connect.",
    "The author introduces this term to make a distinction. The main difference is in the scope.",
    "This fits into the larger argument by serving as supporting evidence.",
  ],
  analogy_extension: [
    "That's an interesting connection! You could take it further by considering related domains.",
    "Yes, and this pattern appears in other contexts too.",
    "Building on your observation, this also explains the broader implications.",
  ],
  list_compression: [
    "These items share a common theme. The key takeaway is the underlying principle.",
    "The author lists these to illustrate the main point. The most important ones are highlighted.",
    "This list can be grouped into categories: foundational, applied, and advanced.",
  ],
  context_recall: [
    "Remember when we discussed this earlier? This builds on that foundation.",
    "Earlier you asked about this topic. This section provides more context.",
    "This connects to your previous highlight.",
  ],
  preview_question: [
    "Before moving on, what do you think the author will argue next?",
    "Based on this section, what questions do you have for the next part?",
    "You've covered the key concepts here. What's still unclear?",
  ],
};

// =============================================================================
// MOCK ENDPOINT
// =============================================================================

/**
 * Generate a mock response based on the request
 */
export function generateMockResponse(request: ResponseRequest): ResponseOutput {
  const startTime = Date.now();

  // Determine intervention type
  const signalMap = INTERVENTION_MAP[request.triggerType];
  const interventionType = signalMap[request.triggerSignal || 'default'] || signalMap.default;

  // Get response templates
  const templates = RESPONSE_TEMPLATES[interventionType];
  const template = templates[Math.floor(Math.random() * templates.length)];

  // Build response
  let response = template;

  // Add context from user input for more realistic response
  if (request.userInput && request.userInput.length > 20) {
    const snippet = request.userInput.substring(0, 50);
    if (interventionType === 'acknowledge') {
      response = '"' + snippet + '..." — ' + response;
    }
  }

  const latencyMs = Date.now() - startTime + Math.floor(Math.random() * 100);
  const runId = 'mock-' + Date.now().toString(36) + '-' + Math.random().toString(36).substring(2, 6);

  return {
    response,
    interventionType,
    runId,
    latencyMs,
    model: JOURNEY2_CONFIG.llm.models.responseGeneration,
    suggestedFollowUps: generateFollowUps(interventionType),
    debug: {
      inputTokens: Math.floor(request.userInput.length / 4),
      outputTokens: Math.floor(response.length / 4),
      temperature: JOURNEY2_CONFIG.llm.temperatures.responseGeneration,
    },
  };
}

/**
 * Generate suggested follow-up questions
 */
function generateFollowUps(interventionType: InterventionType): string[] {
  const followUpMap: Record<InterventionType, string[]> = {
    acknowledge: ['What else caught your attention?', 'How does this fit with your understanding?'],
    probe: ['Can you elaborate on that?', 'What made you think of that connection?'],
    crystallize_hunch: ['Does that capture what you were thinking?', 'What else might support this?'],
    structural_explanation: ['Does that clarify things?', 'What questions remain?'],
    analogy_extension: ['Where else might this apply?', 'Can you think of exceptions?'],
    list_compression: ['Which of these resonates most?', 'Are any surprising to you?'],
    context_recall: ['Does that connection help?', 'What new questions does this raise?'],
    preview_question: ['Take a moment to form a prediction.', 'What would surprise you?'],
  };

  return followUpMap[interventionType] || [];
}

/**
 * Express-style handler (for actual server implementation)
 */
export async function handleResponseRequest(
  req: { body: ResponseRequest },
  res: { json: (data: ResponseOutput) => void; status: (code: number) => { json: (data: unknown) => void } }
): Promise<void> {
  try {
    const result = generateMockResponse(req.body);
    res.json(result);
  } catch (error) {
    res.status(500).json({
      error: {
        code: 'MOCK_ERROR',
        message: error instanceof Error ? error.message : 'Unknown error',
      },
    });
  }
}
