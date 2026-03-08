/**
 * Mock Target Delta Endpoint
 *
 * POST /api/journey2/mock/target-delta
 *
 * Returns mock learning targets for frontend development.
 * Follows the contracts in contracts/journey2/services.ts
 *
 * @see PYR-15 Mock API Endpoints
 */

import {
  TargetDeltaRequest,
  TargetDeltaOutput,
  TriggerType,
} from '../../../contracts/journey2/services';
import { JOURNEY2_CONFIG } from '../../../config/journey2/journey2.config';

// =============================================================================
// MOCK ENDPOINT
// =============================================================================

/**
 * Generate a mock target delta response
 */
export function generateMockTargetDelta(request: TargetDeltaRequest): TargetDeltaOutput {
  const startTime = Date.now();

  // Use concepts from pre-read
  const preReadConcepts = request.chapterPreRead.keyConcepts || [];
  const existingNodeIds = new Set(request.userLattice.map(n => n.id));

  // Generate target concepts
  const targetConcepts = preReadConcepts.map((concept, idx) => {
    const existingNode = request.userLattice.find(n =>
      n.name.toLowerCase() === concept.name.toLowerCase()
    );

    return {
      name: concept.name,
      importance: concept.importance,
      currentLatticeNodeId: existingNode?.id,
      expectedPropertyDeltas: {
        sensitivity: 0.1,
        bandwidth: 0.05,
        precision: existingNode ? 0.08 : 0.15,
      },
      reason: existingNode
        ? 'Deepen existing understanding of ' + concept.name
        : 'New concept to acquire: ' + concept.name,
    };
  });

  // Generate target connections
  const targetConnections: TargetDeltaOutput['targetConnections'] = preReadConcepts.slice(0, -1).map((concept, idx) => ({
    fromConcept: concept.name,
    toConcept: preReadConcepts[idx + 1]?.name || preReadConcepts[0].name,
    connectionType: (idx % 2 === 0 ? 'builds_on' : 'example_of') as 'builds_on' | 'contrasts_with' | 'example_of' | 'applies_to',
    importance: idx === 0 ? 'must_grasp' : 'should_grasp',
  }));

  // Generate engagement signals
  const engagementSignals: TargetDeltaOutput['engagementSignals'] = preReadConcepts.slice(0, 3).map((concept, idx) => ({
    concept: concept.name,
    expectedSignals: ['highlight', 'question'] as TriggerType[],
    severityIfMissed: (idx === 0 ? 'critical' : idx === 1 ? 'notable' : 'minor') as 'critical' | 'notable' | 'minor',
  }));

  const latencyMs = Date.now() - startTime + Math.floor(Math.random() * 300) + 200;
  const runId = 'mock-delta-' + Date.now().toString(36);

  return {
    chapterId: request.chapterId,
    targetConcepts,
    targetConnections,
    engagementSignals,
    interventionPriority: preReadConcepts.map(c => c.name),
    runId,
    latencyMs,
    model: JOURNEY2_CONFIG.llm.models.targetDeltaConstruction,
  };
}

/**
 * Express-style handler
 */
export async function handleTargetDeltaRequest(
  req: { body: TargetDeltaRequest },
  res: { json: (data: TargetDeltaOutput) => void; status: (code: number) => { json: (data: unknown) => void } }
): Promise<void> {
  try {
    const result = generateMockTargetDelta(req.body);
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
