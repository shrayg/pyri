/**
 * Journey 2 Baseline Prompts Index
 *
 * This file exports all baseline prompt templates for Journey 2.
 * These prompts are hand-crafted and serve as the starting point
 * before DSPy optimization.
 *
 * @see docs/behavior-spec/journey2/ for behavior specifications
 * @see config/journey2/journey2.config.ts for model assignments
 * @see docs/llm-routing/MODEL-LOOKUP-TABLE.md for model selection rationale
 */

// Response Generation (user-facing dialogue)
export {
  buildResponseSystemPrompt,
  buildResponseUserPrompt,
  EXAMPLE_INPUTS as RESPONSE_EXAMPLE_INPUTS,
  EXAMPLE_EXPECTED_OUTPUTS as RESPONSE_EXAMPLE_OUTPUTS,
  type ResponsePromptInput,
  type ResponsePromptOutput,
} from './ResponseBaseline.prompt';

// Chapter Pre-Read Extraction
export {
  buildChapterPreReadSystemPrompt,
  buildChapterPreReadUserPrompt,
  EXAMPLE_INPUT as CHAPTER_PREREAD_EXAMPLE_INPUT,
  EXAMPLE_EXPECTED_OUTPUT as CHAPTER_PREREAD_EXAMPLE_OUTPUT,
  type ChapterPreReadInput,
  type ChapterPreReadOutput,
  type ConceptExtract,
  type ArgumentExtract,
  type ExampleExtract,
  type ConnectionExtract,
} from './ChapterPreReadBaseline.prompt';

// Target Delta Construction
export {
  buildTargetDeltaSystemPrompt,
  buildTargetDeltaUserPrompt,
  EXAMPLE_INPUT as TARGET_DELTA_EXAMPLE_INPUT,
  EXAMPLE_EXPECTED_OUTPUT as TARGET_DELTA_EXAMPLE_OUTPUT,
  type TargetDeltaInput,
  type TargetDeltaOutput,
  type ExpectedNewNode,
  type ExpectedStrengthening,
  type ExpectedNewEdge,
  type EngagementSignal,
} from './TargetDeltaBaseline.prompt';

/**
 * Model assignments for baseline prompts
 * @see docs/llm-routing/MODEL-LOOKUP-TABLE.md
 */
export const MODEL_ASSIGNMENTS = {
  responseGeneration: {
    model: 'claude-opus-4-5-20251101',
    kpiRationale: 'Dialogue 98 (highest), Creativity 95 — CRITICAL for user-facing conversation',
    temperature: 0.7,
    maxOutputTokens: 1000,
  },
  chapterPreRead: {
    model: 'gemini-2.5-pro',
    kpiRationale: 'Context 1M (full chapter), Comprehension 88 — chapters can exceed 50K tokens',
    temperature: 0.2,
    maxOutputTokens: 8000,
  },
  targetDelta: {
    model: 'gpt-5.2-2025-12-11',
    kpiRationale: 'Reasoning 95 (highest), JSON 96 — complex personalization inference',
    temperature: 0.3,
    maxOutputTokens: 4000,
  },
} as const;
