/**
 * Journey 2: Mock API Endpoints Index
 *
 * Exports all mock endpoint handlers for frontend development.
 *
 * Usage (with Express):
 * ```typescript
 * import { mockRouter } from './api/journey2/mock';
 * app.use('/api/journey2/mock', mockRouter);
 * ```
 *
 * Or use individual handlers:
 * ```typescript
 * import { generateMockResponse } from './api/journey2/mock';
 * const response = generateMockResponse(request);
 * ```
 *
 * @see PYR-15 Mock API Endpoints
 */

// Export generators (for direct use)
export { generateMockResponse, handleResponseRequest } from './response';
export { generateMockChapterPreRead, handleChapterPreReadRequest } from './chapter-preread';
export { generateMockTargetDelta, handleTargetDeltaRequest } from './target-delta';
export { generateMockSummary, handleSummaryRequest } from './summary';

// Re-export contract types for convenience
export type {
  ResponseRequest,
  ResponseOutput,
  ChapterPreReadRequest,
  ChapterPreReadOutput,
  TargetDeltaRequest,
  TargetDeltaOutput,
  SummaryRequest,
  SummaryOutput,
  LatticeNode,
  TriggerType,
  TriggerSignal,
  ConversationContext,
  ErrorResponse,
} from '../../../contracts/journey2/services';

/**
 * Mock API endpoint paths
 */
export const MOCK_ENDPOINTS = {
  response: '/api/journey2/mock/response',
  chapterPreRead: '/api/journey2/mock/chapter-preread',
  targetDelta: '/api/journey2/mock/target-delta',
  summary: '/api/journey2/mock/summary',
} as const;

/**
 * Create Express router with all mock endpoints
 *
 * Usage:
 * ```typescript
 * import express from 'express';
 * import { createMockRouter } from './api/journey2/mock';
 *
 * const app = express();
 * app.use(express.json());
 * app.use('/api/journey2/mock', createMockRouter());
 * ```
 */
export function createMockRouter() {
  // This would be implemented with actual Express if we had it as dependency
  // For now, this serves as documentation of the intended usage
  return {
    routes: [
      { method: 'POST', path: '/response', handler: 'handleResponseRequest' },
      { method: 'POST', path: '/chapter-preread', handler: 'handleChapterPreReadRequest' },
      { method: 'POST', path: '/target-delta', handler: 'handleTargetDeltaRequest' },
      { method: 'POST', path: '/summary', handler: 'handleSummaryRequest' },
    ],
  };
}
