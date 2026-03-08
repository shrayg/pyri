/**
 * Mock Chapter Pre-Read Endpoint
 *
 * POST /api/journey2/mock/chapter-preread
 *
 * Returns mock chapter analysis for frontend development.
 * Follows the contracts in contracts/journey2/services.ts
 *
 * @see PYR-15 Mock API Endpoints
 */

import {
  ChapterPreReadRequest,
  ChapterPreReadOutput,
} from '../../../contracts/journey2/services';
import { JOURNEY2_CONFIG } from '../../../config/journey2/journey2.config';

// =============================================================================
// MOCK DATA
// =============================================================================

/**
 * Generate mock sections from chapter content
 */
function generateMockSections(content: string, chapterId: string): ChapterPreReadOutput['sections'] {
  // Simple paragraph-based sectioning for mock
  const paragraphs = content.split(/\n\n+/).filter(p => p.trim().length > 50);
  const sectionCount = Math.min(Math.max(3, Math.floor(paragraphs.length / 3)), 8);

  const sections: ChapterPreReadOutput['sections'] = [];
  let offset = 0;

  for (let i = 0; i < sectionCount; i++) {
    const startIdx = Math.floor(i * paragraphs.length / sectionCount);
    const endIdx = Math.floor((i + 1) * paragraphs.length / sectionCount);
    const sectionContent = paragraphs.slice(startIdx, endIdx).join('\n\n');

    sections.push({
      id: chapterId + '-section-' + (i + 1),
      title: 'Section ' + (i + 1) + ': ' + extractTitle(sectionContent),
      startOffset: offset,
      endOffset: offset + sectionContent.length,
      summary: generateSummary(sectionContent),
    });

    offset += sectionContent.length + 2; // +2 for paragraph breaks
  }

  return sections;
}

/**
 * Extract a title from content (first sentence or truncated)
 */
function extractTitle(content: string): string {
  const firstSentence = content.match(/^[^.!?]+[.!?]/);
  if (firstSentence && firstSentence[0].length < 60) {
    return firstSentence[0].trim();
  }
  return content.substring(0, 50).trim() + '...';
}

/**
 * Generate a mock summary
 */
function generateSummary(content: string): string {
  const words = content.split(/\s+/).slice(0, 30);
  return words.join(' ') + (words.length >= 30 ? '...' : '');
}

/**
 * Generate mock key concepts
 */
function generateMockConcepts(content: string, sectionIds: string[]): ChapterPreReadOutput['keyConcepts'] {
  // Find capitalized terms or quoted phrases as mock concepts
  const conceptMatches = content.match(/[A-Z][a-z]+(?:\s+[A-Z][a-z]+)?/g) || [];
  const uniqueConcepts = [...new Set(conceptMatches)].slice(0, 5);

  return uniqueConcepts.map((name, idx) => ({
    name,
    definition: 'A key concept in this chapter relating to ' + name.toLowerCase() + '.',
    importance: idx === 0 ? 'must_grasp' : idx < 3 ? 'should_grasp' : 'nice_to_grasp',
    relatedConcepts: uniqueConcepts.filter(c => c !== name).slice(0, 2),
    locations: [{
      sectionId: sectionIds[idx % sectionIds.length],
      offset: content.indexOf(name),
    }],
  }));
}

/**
 * Generate mock key arguments
 */
function generateMockArguments(content: string, sectionIds: string[]): ChapterPreReadOutput['keyArguments'] {
  // Find sentences that look like claims (contain "is", "should", "must", etc.)
  const sentences = content.match(/[^.!?]+(?:is|are|should|must|can|will)[^.!?]+[.!?]/gi) || [];

  return sentences.slice(0, 3).map((claim, idx) => ({
    claim: claim.trim(),
    evidence: ['Supporting evidence from the text'],
    sectionId: sectionIds[Math.min(idx, sectionIds.length - 1)],
  }));
}

/**
 * Generate mock terminology
 */
function generateMockTerminology(content: string, sectionIds: string[]): ChapterPreReadOutput['terminology'] {
  // Find italicized or quoted terms (simulated)
  const terms = content.match(/"[^"]+"|'[^']+'|\*[^*]+\*/g) || [];
  const cleanTerms = terms.map(t => t.replace(/["'*]/g, '')).slice(0, 4);

  return cleanTerms.map((term, idx) => ({
    term,
    definition: 'Definition of ' + term + ' as used in this context.',
    firstOccurrence: {
      sectionId: sectionIds[0],
      offset: content.indexOf(term),
    },
  }));
}

// =============================================================================
// MOCK ENDPOINT
// =============================================================================

/**
 * Generate a mock chapter pre-read response
 */
export function generateMockChapterPreRead(request: ChapterPreReadRequest): ChapterPreReadOutput {
  const startTime = Date.now();

  // Generate sections
  const sections = generateMockSections(request.chapterContent, request.chapterId);
  const sectionIds = sections.map(s => s.id);

  // Generate other components
  const keyConcepts = generateMockConcepts(request.chapterContent, sectionIds);
  const keyArguments = generateMockArguments(request.chapterContent, sectionIds);
  const terminology = generateMockTerminology(request.chapterContent, sectionIds);

  const latencyMs = Date.now() - startTime + Math.floor(Math.random() * 500) + 500;
  const runId = 'mock-preread-' + Date.now().toString(36);

  return {
    chapterId: request.chapterId,
    sections,
    keyConcepts,
    keyArguments,
    terminology,
    suggestedPath: sections.slice(0, 3).map((s, idx) => ({
      sectionId: s.id,
      reason: idx === 0 ? 'Start here for foundational concepts' :
              idx === 1 ? 'Key arguments in this section' :
              'Important conclusions',
    })),
    runId,
    latencyMs,
    model: JOURNEY2_CONFIG.llm.models.chapterPreRead,
  };
}

/**
 * Express-style handler
 */
export async function handleChapterPreReadRequest(
  req: { body: ChapterPreReadRequest },
  res: { json: (data: ChapterPreReadOutput) => void; status: (code: number) => { json: (data: unknown) => void } }
): Promise<void> {
  try {
    const result = generateMockChapterPreRead(req.body);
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
