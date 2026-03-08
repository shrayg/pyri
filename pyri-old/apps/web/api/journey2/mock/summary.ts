/**
 * Mock Summary Endpoint
 *
 * POST /api/journey2/mock/summary
 *
 * Returns mock session summaries for frontend development.
 * Follows the contracts in contracts/journey2/services.ts
 *
 * @see PYR-15 Mock API Endpoints
 */

import {
  SummaryRequest,
  SummaryOutput,
} from '../../../contracts/journey2/services';
import { JOURNEY2_CONFIG } from '../../../config/journey2/journey2.config';

// =============================================================================
// MOCK ENDPOINT
// =============================================================================

/**
 * Generate a mock summary response
 */
export function generateMockSummary(request: SummaryRequest): SummaryOutput {
  const startTime = Date.now();

  // Extract concepts from highlights
  const conceptsExplored = request.highlightsWithResponses
    .map(h => extractMainConcept(h.highlightedText))
    .filter((c, i, arr) => arr.indexOf(c) === i)
    .slice(0, 5);

  // Generate key takeaways
  const keyTakeaways = [
    'You engaged deeply with the core concepts of this chapter.',
    'Several connections were made between new material and prior knowledge.',
    'Key terminology was explored through your questions.',
  ];

  // Generate questions raised
  const questionsRaised = request.highlightsWithResponses
    .filter(h => h.interventionType === 'probe')
    .map(h => 'What is the significance of: ' + h.highlightedText.substring(0, 30) + '...')
    .slice(0, 3);

  // Calculate progress
  const targetConceptsCovered = Math.min(
    100,
    Math.floor((request.highlightsWithResponses.length / Math.max(1, request.targetDelta.targetConcepts.length)) * 100)
  );
  const targetConnectionsMade = Math.min(100, Math.floor(targetConceptsCovered * 0.7));

  // Determine engagement level
  const engagementLevel =
    request.highlightsWithResponses.length >= 10 ? 'deep' :
    request.highlightsWithResponses.length >= 5 ? 'moderate' : 'surface';

  const latencyMs = Date.now() - startTime + Math.floor(Math.random() * 400) + 300;
  const runId = 'mock-summary-' + Date.now().toString(36);

  return {
    sessionId: request.sessionId,
    summary: {
      keyTakeaways,
      conceptsExplored,
      questionsRaised,
      connectionsFormed: conceptsExplored.slice(0, 2).map(c => 'Connected ' + c + ' to prior knowledge'),
    },
    progress: {
      targetConceptsCovered,
      targetConnectionsMade,
      overallEngagement: engagementLevel,
    },
    recommendations: {
      reviewConcepts: request.targetDelta.targetConcepts
        .filter(tc => tc.importance === 'must_grasp')
        .map(tc => tc.name)
        .slice(0, 3),
      nextSteps: [
        'Review the highlighted passages',
        'Consider the questions that were raised',
        'Continue to the next chapter to build on these concepts',
      ],
    },
    runId,
    latencyMs,
    model: JOURNEY2_CONFIG.llm.models.summaryGeneration,
  };
}

/**
 * Extract main concept from highlighted text
 */
function extractMainConcept(text: string): string {
  // Find first capitalized phrase or just use first few words
  const match = text.match(/[A-Z][a-z]+(?:\s+[A-Z][a-z]+)?/);
  if (match) return match[0];
  return text.split(/\s+/).slice(0, 3).join(' ');
}

/**
 * Express-style handler
 */
export async function handleSummaryRequest(
  req: { body: SummaryRequest },
  res: { json: (data: SummaryOutput) => void; status: (code: number) => { json: (data: unknown) => void } }
): Promise<void> {
  try {
    const result = generateMockSummary(req.body);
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
