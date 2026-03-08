/**
 * Journey 2: Service Contracts
 *
 * TypeScript interfaces defining request/response schemas for all Journey 2 services.
 * These contracts are the source of truth for frontend-backend communication.
 *
 * @see PYR-15 Mock API Endpoints
 * @see JOURNEY2_CONFIG for model assignments and configuration
 */

import { InterventionType, ImportanceLevel, MissedSeverity } from '../../config/journey2/journey2.config';

// =============================================================================
// COMMON TYPES
// =============================================================================

/**
 * Lattice node representing a concept in user's mental model
 */
export interface LatticeNode {
  id: string;
  name: string;
  confidence: number;  // 0-1
  properties: {
    sensitivity: number;   // 0-1: How likely to notice related content
    bandwidth: number;     // 0-1: How much information can be processed
    automaticity: number;  // 0-1: How automatic the understanding is
    precision: number;     // 0-1: How accurate the understanding is
    latency: number;       // 0-1: How quickly concept is accessed
  };
  relatedConcepts: string[];  // IDs of related nodes
  lastUpdated: string;        // ISO timestamp
}

/**
 * Trigger types that can initiate Pyri response
 */
export type TriggerType = 'highlight' | 'question' | 'comment' | 'pyri_initiated';

/**
 * Trigger signals for more specific classification
 */
export type TriggerSignal =
  | 'simple'           // Basic highlight
  | 'repeated'         // Repeated highlight of same concept
  | 'key_claim'        // Highlighted a main argument
  | 'dense_list'       // Highlighted a list
  | 'explicit'         // Direct question
  | 'navigation'       // "Where do I find X?"
  | 'terminology'      // "What does X mean?"
  | 'tentative'        // Uncertain comment
  | 'confident'        // Confident assertion
  | 'connection'       // Making a connection
  | 'disagree'         // Disagreement
  | 'transition'       // Moving to new section
  | 'zombie';          // No engagement detected

/**
 * Context from conversation history
 */
export interface ConversationContext {
  recentTurns: Array<{
    role: 'user' | 'pyri';
    content: string;
    timestamp: string;
  }>;
  highlightedTexts: string[];
  currentSection: string;
  userObjective?: string;
}

// =============================================================================
// RESPONSE GENERATION SERVICE
// =============================================================================

/**
 * Request for generating a Pyri response
 * @endpoint POST /api/journey2/response
 */
export interface ResponseRequest {
  // Trigger information
  triggerType: TriggerType;
  triggerSignal?: TriggerSignal;
  userInput: string;              // The user's input (highlight, question, or comment)

  // Context
  chapterId: string;
  sessionId: string;
  userId?: string;

  // Chapter content (pre-read output)
  chapterPreRead: ChapterPreReadOutput;

  // User context
  lattice: LatticeNode[];
  conversationContext: ConversationContext;

  // Target delta (what user should learn)
  targetDelta?: TargetDeltaOutput;
}

/**
 * Response from response generation service
 */
export interface ResponseOutput {
  // The response content
  response: string;
  interventionType: InterventionType;

  // Metadata
  runId: string;                  // For MLflow tracking
  latencyMs: number;
  model: string;

  // Suggested follow-ups (optional)
  suggestedFollowUps?: string[];

  // Lattice updates to apply
  latticeUpdates?: Array<{
    nodeId: string;
    propertyDeltas: Partial<LatticeNode['properties']>;
    confidenceDelta: number;
  }>;

  // Debug info (only in development)
  debug?: {
    inputTokens: number;
    outputTokens: number;
    temperature: number;
  };
}

// =============================================================================
// CHAPTER PRE-READ SERVICE
// =============================================================================

/**
 * Request for pre-reading a chapter
 * @endpoint POST /api/journey2/chapter-preread
 */
export interface ChapterPreReadRequest {
  chapterId: string;
  chapterContent: string;         // Full chapter text
  chapterTitle: string;
  bookTitle: string;
  userId?: string;
  userObjective?: string;         // User's reading goal
}

/**
 * Output from chapter pre-read service
 */
export interface ChapterPreReadOutput {
  chapterId: string;

  // Structural analysis
  sections: Array<{
    id: string;
    title: string;
    startOffset: number;
    endOffset: number;
    summary: string;
  }>;

  // Key concepts extracted
  keyConcepts: Array<{
    name: string;
    definition: string;
    importance: ImportanceLevel;
    relatedConcepts: string[];
    locations: Array<{
      sectionId: string;
      offset: number;
    }>;
  }>;

  // Main arguments/claims
  keyArguments: Array<{
    claim: string;
    evidence: string[];
    sectionId: string;
  }>;

  // Terminology
  terminology: Array<{
    term: string;
    definition: string;
    firstOccurrence: {
      sectionId: string;
      offset: number;
    };
  }>;

  // Reading path suggestions
  suggestedPath?: Array<{
    sectionId: string;
    reason: string;
  }>;

  // Metadata
  runId: string;
  latencyMs: number;
  model: string;
}

// =============================================================================
// TARGET DELTA SERVICE
// =============================================================================

/**
 * Request for constructing target lattice delta
 * @endpoint POST /api/journey2/target-delta
 */
export interface TargetDeltaRequest {
  chapterId: string;
  chapterPreRead: ChapterPreReadOutput;
  userLattice: LatticeNode[];
  userObjective?: string;
  userId?: string;
  sessionId: string;
}

/**
 * Output from target delta service
 * Defines what the user should learn from this chapter
 */
export interface TargetDeltaOutput {
  chapterId: string;

  // Target concepts to grasp
  targetConcepts: Array<{
    name: string;
    importance: ImportanceLevel;
    currentLatticeNodeId?: string;  // If already in lattice
    expectedPropertyDeltas: Partial<LatticeNode['properties']>;
    reason: string;                  // Why this is a target
  }>;

  // Connections to form
  targetConnections: Array<{
    fromConcept: string;
    toConcept: string;
    connectionType: 'builds_on' | 'contrasts_with' | 'example_of' | 'applies_to';
    importance: ImportanceLevel;
  }>;

  // Engagement signals to watch for
  engagementSignals: Array<{
    concept: string;
    expectedSignals: TriggerType[];
    severityIfMissed: MissedSeverity;
  }>;

  // Priority order for interventions
  interventionPriority: string[];  // Concept names in priority order

  // Metadata
  runId: string;
  latencyMs: number;
  model: string;
}

// =============================================================================
// SUMMARY SERVICE
// =============================================================================

/**
 * Request for generating session summary
 * @endpoint POST /api/journey2/summary
 */
export interface SummaryRequest {
  sessionId: string;
  chapterId: string;
  userId?: string;

  // Session data
  conversationHistory: ConversationContext['recentTurns'];
  highlightsWithResponses: Array<{
    highlightedText: string;
    pyriResponse: string;
    interventionType: InterventionType;
  }>;

  // State at end of session
  latticeAtEnd: LatticeNode[];
  targetDelta: TargetDeltaOutput;
  chapterPreRead: ChapterPreReadOutput;

  // Session metadata
  sessionDurationMinutes: number;
  sectionsCovered: string[];
}

/**
 * Output from summary service
 */
export interface SummaryOutput {
  sessionId: string;

  // Summary content
  summary: {
    keyTakeaways: string[];           // Main points learned
    conceptsExplored: string[];       // Concepts discussed
    questionsRaised: string[];        // Open questions
    connectionsFormed: string[];      // Connections made
  };

  // Progress assessment
  progress: {
    targetConceptsCovered: number;    // % of target concepts engaged
    targetConnectionsMade: number;    // % of target connections formed
    overallEngagement: 'deep' | 'moderate' | 'surface';
  };

  // Recommendations
  recommendations: {
    reviewConcepts: string[];         // Concepts to revisit
    nextSteps: string[];              // Suggested next actions
    relatedChapters?: string[];       // Related content to explore
  };

  // Metadata
  runId: string;
  latencyMs: number;
  model: string;
}

// =============================================================================
// LATTICE UPDATE SERVICE
// =============================================================================

/**
 * Request for updating lattice based on interaction
 * @endpoint POST /api/journey2/lattice-update
 */
export interface LatticeUpdateRequest {
  userId: string;
  sessionId: string;

  // Current lattice state
  currentLattice: LatticeNode[];

  // Interaction that triggered update
  interaction: {
    type: TriggerType;
    signal?: TriggerSignal;
    content: string;
    conceptsInvolved: string[];
    pyriResponse: string;
    interventionType: InterventionType;
  };
}

/**
 * Output from lattice update service
 */
export interface LatticeUpdateOutput {
  // Updated lattice (full state)
  updatedLattice: LatticeNode[];

  // Changes made (for audit/undo)
  changes: Array<{
    nodeId: string;
    nodeName: string;
    changeType: 'created' | 'updated' | 'confidence_changed';
    previousValues?: Partial<LatticeNode>;
    newValues: Partial<LatticeNode>;
    reason: string;
  }>;

  // Metadata
  runId: string;
  latencyMs: number;
  model: string;
}

// =============================================================================
// ERROR RESPONSE
// =============================================================================

/**
 * Standard error response format
 */
export interface ErrorResponse {
  error: {
    code: string;
    message: string;
    details?: Record<string, unknown>;
  };
  runId?: string;
}

// =============================================================================
// API ENDPOINT SUMMARY
// =============================================================================

/**
 * All Journey 2 API endpoints:
 *
 * POST /api/journey2/response      - Generate Pyri response
 * POST /api/journey2/chapter-preread - Pre-read chapter content
 * POST /api/journey2/target-delta  - Construct learning targets
 * POST /api/journey2/summary       - Generate session summary
 * POST /api/journey2/lattice-update - Update user's mental model
 *
 * All endpoints:
 * - Accept JSON request body
 * - Return JSON response
 * - Include runId for MLflow tracking
 * - Include latencyMs for performance monitoring
 */
