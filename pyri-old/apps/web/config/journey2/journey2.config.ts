/**
 * Journey 2: Reading Session - Centralized Configuration
 *
 * This file contains all configurable constants for Journey 2.
 * All agents MUST use these values instead of hardcoding.
 *
 * When you need to add or change a value:
 * 1. Update this file
 * 2. If it's a significant change, create/update an ADR
 *
 * @see docs/decisions/ADR-002-llm-configuration.md
 * @see docs/decisions/ADR-003-session-persistence.md
 * @see docs/decisions/ADR-004-highlight-to-pyri-flow.md
 * @see docs/llm-routing/FINAL-kpi-framework.md - KPI-based model selection
 * @see docs/llm-routing/MODEL-LOOKUP-TABLE.md - Model capability reference
 */

export const JOURNEY2_CONFIG = {
  /**
   * LLM Configuration
   *
   * Model assignments based on KPI framework analysis (January 2026):
   * @see docs/llm-routing/FINAL-kpi-framework.md
   * @see docs/llm-routing/MODEL-LOOKUP-TABLE.md
   * @see docs/principles/LLM-USAGE-PRINCIPLES.md
   *
   * Selection criteria per task:
   * - Match model capabilities to task requirements (comprehension, reasoning, dialogue, JSON, speed)
   * - Diversify across providers to avoid single-provider dependency
   * - Use premium models only where quality is critical (user-facing dialogue)
   */
  llm: {
    /**
     * Primary model selection per task
     *
     * Each selection based on KPI requirements:
     * - chapterPreRead: Needs 100K context, high comprehension → Gemini 2.5 Pro (1M context, 88 comprehension)
     * - objectiveInference: Simple task, needs speed → Claude Haiku (150 t/s, adequate reasoning)
     * - targetDeltaConstruction: Complex reasoning, personalization → GPT-5.2 (95 reasoning, highest)
     * - responseGeneration: CRITICAL user-facing dialogue → Claude Opus (98 dialogue, avoids lecturing)
     * - latticeUpdate: JSON classification, needs speed → GPT-5 nano (200 t/s, 90 JSON)
     * - summaryGeneration: Long context synthesis → Gemini 2.5 Pro (1M context, good comprehension)
     */
    models: {
      chapterPreRead: 'gemini-2.5-pro',                    // KPI: comprehension 88, context 1M
      objectiveInference: 'claude-haiku-4-5-20251001',     // KPI: speed 150 t/s, reasoning 78
      targetDeltaConstruction: 'gpt-5.2-2025-12-11',       // KPI: reasoning 95, JSON 96
      responseGeneration: 'claude-opus-4-5-20251101',      // KPI: dialogue 98, creativity 95 (CRITICAL)
      latticeUpdate: 'gpt-5-nano-2025-08-07',              // KPI: speed 200 t/s, JSON 90
      summaryGeneration: 'gemini-2.5-pro',                 // KPI: comprehension 88, context 1M
    },

    /**
     * Fallback models for API outages only
     * Used when primary provider returns 5xx errors
     * Selected to maintain similar KPI profile as primary
     */
    fallbackModels: {
      chapterPreRead: 'claude-sonnet-4-5-20250929',        // Fallback: comprehension 90, context 200K
      objectiveInference: 'gpt-5-nano-2025-08-07',         // Fallback: speed 200 t/s
      targetDeltaConstruction: 'claude-sonnet-4-5-20250929', // Fallback: reasoning 92
      responseGeneration: 'claude-sonnet-4-5-20250929',    // Fallback: dialogue 88 (acceptable)
      latticeUpdate: 'gpt-5-mini-2025-08-07',              // Fallback: JSON 92, speed 120 t/s
      summaryGeneration: 'claude-sonnet-4-5-20250929',     // Fallback: comprehension 90, context 200K
    },

    /**
     * API provider configuration
     */
    providers: {
      anthropic: {
        baseUrl: 'https://api.anthropic.com',
        version: '2024-01-01',
      },
      openai: {
        baseUrl: 'https://api.openai.com/v1',
      },
      google: {
        baseUrl: 'https://generativelanguage.googleapis.com/v1beta',
      },
      openrouter: {
        baseUrl: 'https://openrouter.ai/api/v1',
        // For open-source fallbacks (DeepSeek, Qwen, Llama)
      },
    },

    // Temperature per task (0-1)
    temperatures: {
      chapterPreRead: 0.2,           // Low creativity, consistent extraction
      objectiveInference: 0.5,       // Some creativity in phrasing
      targetDeltaConstruction: 0.3,  // Consistent predictions
      responseGeneration: 0.7,       // Natural, varied responses
      latticeUpdate: 0.1,            // Very consistent classification
      summaryGeneration: 0.5,        // Natural but accurate
    },

    // Max output tokens per task
    maxOutputTokens: {
      chapterPreRead: 8000,
      objectiveInference: 200,
      targetDeltaConstruction: 4000,
      responseGeneration: 1000,
      latticeUpdate: 200,            // Small structured output
      summaryGeneration: 2000,
    },

    // Max input tokens (for context truncation)
    maxInputTokens: {
      chapterPreRead: 100000,        // Full chapter
      objectiveInference: 2000,
      targetDeltaConstruction: 16000,
      responseGeneration: 8000,
      latticeUpdate: 2000,           // Small context for classification
      summaryGeneration: 32000,
    },

    // Error handling
    retryAttempts: 3,
    retryDelayMs: [1000, 2000, 4000],  // Exponential backoff
    timeoutMs: {
      default: 30000,                  // 30 seconds
      chapterPreRead: 120000,          // 2 minutes (long chapters)
    },

    // Rate limiting
    maxConcurrentCallsPerSession: 10,
  },

  /**
   * Session Configuration
   * @see ADR-003-session-persistence.md
   */
  session: {
    // Auto-save interval for session metadata
    autoSaveIntervalMs: 30000,        // 30 seconds

    // LocalStorage buffer max age before forced sync
    bufferMaxAgeMs: 300000,           // 5 minutes

    // Session abandonment threshold
    abandonmentThresholdHours: 24,

    // Session states
    states: {
      ACTIVE: 'active',
      PAUSED: 'paused',
      COMPLETED: 'completed',
      ABANDONED: 'abandoned',
    } as const,
  },

  /**
   * UX Configuration
   * @see ADR-004-highlight-to-pyri-flow.md
   */
  ux: {
    // Highlight behavior
    highlightAutoTriggersPyri: false,  // Requires explicit "Ask Pyri" click

    // Proactive intervention (Pyri initiates)
    proactiveInterventionEnabled: true,
    zombieDetectionSeconds: 45,        // No engagement while scrolling
    sectionTransitionPromptEnabled: true,

    // Response latency target
    responseLatencyTargetMs: 5000,     // 5 seconds

    // Summary display
    summaryDisplayMode: 'modal' as 'modal' | 'panel',

    // Tab behavior
    autoSwitchToAskPyriOnResponse: true,
  },

  /**
   * Lattice Configuration
   */
  lattice: {
    // New node defaults
    newNodeInitialConfidence: 0.3,
    newNodeInitialProperties: {
      sensitivity: 0.2,
      bandwidth: 0.2,
      automaticity: 0.15,
      precision: 0.2,
      latency: 0.2,
    },

    // Confidence adjustments
    confidenceIncreasePerPositiveSignal: 0.1,
    confidenceDecreasePerNegativeSignal: 0.15,
    maxConfidence: 0.95,
    minConfidence: 0.05,

    // Property adjustments (per interaction type)
    propertyDeltas: {
      highlight: {
        sensitivity: 0.05,
        bandwidth: 0.02,
      },
      question: {
        precision: 0.05,
        bandwidth: 0.03,
      },
      connection: {
        sensitivity: 0.08,
        automaticity: 0.05,
      },
      deepEngagement: {
        sensitivity: 0.1,
        bandwidth: 0.08,
        automaticity: 0.05,
        precision: 0.05,
        latency: 0.03,
      },
    },
  },

  /**
   * Target (TargetLatticeDelta) Configuration
   */
  target: {
    // Importance levels
    importanceLevels: {
      MUST_GRASP: 'must_grasp',
      SHOULD_GRASP: 'should_grasp',
      NICE_TO_GRASP: 'nice_to_grasp',
    } as const,

    // Engagement signal severity
    missedSeverity: {
      CRITICAL: 'critical',
      NOTABLE: 'notable',
      MINOR: 'minor',
    } as const,

    // Rebuild target when objective changes?
    rebuildOnObjectiveChange: true,
  },

  /**
   * Intervention Types
   * @see Journey 2 Requirements Section 7
   */
  interventionTypes: {
    ACKNOWLEDGE: 'acknowledge',
    PROBE: 'probe',
    CRYSTALLIZE_HUNCH: 'crystallize_hunch',
    STRUCTURAL_EXPLANATION: 'structural_explanation',
    ANALOGY_EXTENSION: 'analogy_extension',
    LIST_COMPRESSION: 'list_compression',
    CONTEXT_RECALL: 'context_recall',
    PREVIEW_QUESTION: 'preview_question',
  } as const,

  /**
   * Feature Flags
   * Use these to enable/disable features during development
   */
  features: {
    // Core Journey 2 features
    chapterPreReadEnabled: true,
    objectiveInferenceEnabled: true,
    targetDeltaEnabled: true,
    latticeUpdatesEnabled: true,
    sessionSummaryEnabled: true,

    // Proactive features
    zombieDetectionEnabled: true,
    sectionTransitionPromptsEnabled: true,
    hunchCrystallizationEnabled: true,

    // Experimental
    multiSessionLatticeEnabled: true,  // Lattice persists across sessions
  },

  /**
   * Logging Configuration
   */
  logging: {
    // Log LLM inputs/outputs (disable in production for privacy)
    logLLMInputs: true,
    logLLMOutputs: true,

    // Truncate long strings in logs
    maxLogStringLength: 500,

    // Log levels per component
    levels: {
      services: 'debug',
      llm: 'info',
      lattice: 'debug',
      session: 'info',
    },
  },
} as const;

// Type exports for use in services
export type SessionState = typeof JOURNEY2_CONFIG.session.states[keyof typeof JOURNEY2_CONFIG.session.states];
export type ImportanceLevel = typeof JOURNEY2_CONFIG.target.importanceLevels[keyof typeof JOURNEY2_CONFIG.target.importanceLevels];
export type MissedSeverity = typeof JOURNEY2_CONFIG.target.missedSeverity[keyof typeof JOURNEY2_CONFIG.target.missedSeverity];
export type InterventionType = typeof JOURNEY2_CONFIG.interventionTypes[keyof typeof JOURNEY2_CONFIG.interventionTypes];
