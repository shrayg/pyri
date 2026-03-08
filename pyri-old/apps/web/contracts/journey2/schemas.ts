/**
 * Journey 2: Reading Session - Core Data Schemas
 *
 * These schemas define the data structures used across Journey 2.
 * All services MUST use these types for consistency.
 *
 * @see docs/Plans/journey-2-requirements.md Section 4
 */

import { z } from 'zod';

// =============================================================================
// 4.1 Sketch (User Profile)
// =============================================================================

export const ObjectiveSchema = z.object({
  id: z.string().uuid(),
  description: z.string().min(1),
  relatedArea: z.string(),
  createdAt: z.string().datetime(),
});

export const SketchPatternsSchema = z.object({
  respondsWellTo: z.array(z.string()),
  strugglesWith: z.array(z.string()),
  readingPace: z.enum(['slow', 'medium', 'fast']),
  engagementStyle: z.enum(['highlights_heavily', 'occasional_notes', 'questions_often']),
});

export const SketchSchema = z.object({
  userId: z.string(),
  areas: z.array(z.string()),
  patterns: SketchPatternsSchema,
  activeObjectives: z.array(ObjectiveSchema),
  updatedAt: z.string().datetime(),
});

// =============================================================================
// 4.2 LatticeNode (Mental Model)
// =============================================================================

export const LatticePropertiesSchema = z.object({
  sensitivity: z.number().min(0).max(1),
  bandwidth: z.number().min(0).max(1),
  automaticity: z.number().min(0).max(1),
  precision: z.number().min(0).max(1),
  latency: z.number().min(0).max(1),
});

export const LatticeSourceSchema = z.object({
  type: z.enum(['sketch_inference', 'book_assumption', 'explicit_statement', 'engagement_observed']),
  document: z.string().optional(),
  location: z.string().optional(),
  originalText: z.string().optional(),
});

export const LatticeNodeSchema = z.object({
  id: z.string().uuid(),
  name: z.string().min(1),
  description: z.string().optional(),
  myUnderstanding: z.string().optional(),
  hunches: z.array(z.string()).optional(),
  position: z.enum(['agree', 'disagree', 'modified', 'synthesized', 'exploring']).optional(),
  properties: LatticePropertiesSchema,
  confidence: z.number().min(0).max(1),
  source: LatticeSourceSchema,
  createdAt: z.string().datetime(),
  updatedAt: z.string().datetime(),
});

export const LatticeEdgeSchema = z.object({
  id: z.string().uuid(),
  source: z.string().uuid(),  // LatticeNode id
  target: z.string().uuid(),  // LatticeNode id
  relationship: z.enum([
    'supports', 'contradicts', 'extends', 'depends_on', 'enables',
    'precedes', 'motivates', 'elaborates', 'builds_on'
  ]),
  description: z.string().optional(),
});

// =============================================================================
// 4.3 ChapterPreRead (Two-Stage Extraction)
// =============================================================================

export const ConceptExtractSchema = z.object({
  name: z.string().min(1),
  description: z.string(),
  location: z.string(),
  importance: z.enum(['core', 'supporting', 'aside']),
  prerequisites: z.array(z.string()).optional(),
});

export const ArgumentExtractSchema = z.object({
  claim: z.string(),
  supports: z.array(z.string()),
  location: z.string(),
  strength: z.enum(['central', 'supporting', 'implied']),
});

export const ExampleExtractSchema = z.object({
  conceptIllustrated: z.string(),
  description: z.string(),
  location: z.string(),
});

export const ConnectionExtractSchema = z.object({
  fromConcept: z.string(),
  toPrior: z.string(),
  relationship: z.string(),
});

export const ChapterContentSchema = z.object({
  keyConcepts: z.array(ConceptExtractSchema),
  arguments: z.array(ArgumentExtractSchema),
  examples: z.array(ExampleExtractSchema),
  connectionsToPrior: z.array(ConnectionExtractSchema),
});

export const ChapterPreReadSchema = z.object({
  id: z.string().uuid(),
  chapterId: z.string(),
  documentId: z.string(),
  chapterContent: ChapterContentSchema,
  createdAt: z.string().datetime(),
});

// =============================================================================
// 4.4 TargetLatticeDelta (Personalized Prediction)
// =============================================================================

export const ExpectedNewNodeSchema = z.object({
  name: z.string().min(1),
  description: z.string(),
  sourceLocation: z.string(),
  relevanceToObjective: z.string(),
  connectsToExisting: z.array(z.string()),
  expectedInitialProperties: LatticePropertiesSchema,
  importance: z.enum(['must_grasp', 'should_grasp', 'nice_to_grasp']),
});

export const ExpectedStrengtheningSchema = z.object({
  existingNodeId: z.string().uuid(),
  existingNodeName: z.string(),
  chapterEvidence: z.array(z.string()),
  expectedPropertyDelta: z.object({
    sensitivity: z.number().optional(),
    bandwidth: z.number().optional(),
    automaticity: z.number().optional(),
    precision: z.number().optional(),
    latency: z.number().optional(),
  }),
  reason: z.string(),
});

export const ExpectedNewEdgeSchema = z.object({
  source: z.string(),  // Node name (could be existing or expected new)
  target: z.string(),
  relationship: z.string(),
  basis: z.string(),
});

export const EngagementSignalSchema = z.object({
  conceptName: z.string(),
  expectedEngagement: z.enum(['highlight', 'question', 'connection', 'any']),
  locationHint: z.string(),
  ifMissed: z.object({
    severity: z.enum(['critical', 'notable', 'minor']),
    recoveryPrompt: z.string().optional(),
  }),
});

export const TargetActualsSchema = z.object({
  nodesCreated: z.array(z.string().uuid()),
  nodesStrengthened: z.array(z.string().uuid()),
  edgesCreated: z.array(z.string().uuid()),
  userExceeded: z.array(z.string()),  // Insights Pyri didn't predict
  userMissed: z.array(z.string()),    // Expected concepts user didn't engage with
  updatedAt: z.string().datetime(),
});

export const TargetLatticeDeltaSchema = z.object({
  id: z.string().uuid(),
  sessionId: z.string().uuid(),
  chapterPrereadId: z.string().uuid(),
  userLatticeSnapshotId: z.string().uuid(),
  userObjective: z.string(),
  userSketchSnapshot: SketchSchema,
  expectedNewNodes: z.array(ExpectedNewNodeSchema),
  expectedStrengthening: z.array(ExpectedStrengtheningSchema),
  expectedNewEdges: z.array(ExpectedNewEdgeSchema),
  priorityConcepts: z.array(z.string()),
  engagementSignals: z.array(EngagementSignalSchema),
  createdAt: z.string().datetime(),
  actuals: TargetActualsSchema.optional(),
});

// =============================================================================
// 4.5 SessionTranscript (Raw Data Storage)
// =============================================================================

export const TriggerSchema = z.object({
  type: z.enum(['highlight', 'comment', 'question', 'pyri_initiated']),
  context: z.string().optional(),
  userInput: z.string().optional(),
  location: z.string().optional(),
});

export const PyriResponseSchema = z.object({
  content: z.string(),
  interventionType: z.string().optional(),
  latticeNodesReferenced: z.array(z.string()),
  targetConceptsAddressed: z.array(z.string()),
});

export const UserReactionSchema = z.object({
  type: z.enum(['continued', 'follow_up', 'dismissed', 'explicit_feedback']),
  content: z.string().optional(),
});

export const TranscriptTurnSchema = z.object({
  turnId: z.string().uuid(),
  timestamp: z.string().datetime(),
  trigger: TriggerSchema,
  pyriResponse: PyriResponseSchema,
  userReaction: UserReactionSchema.optional(),
});

export const SessionTranscriptSchema = z.object({
  id: z.string().uuid(),
  sessionId: z.string().uuid(),
  userId: z.string(),
  bookId: z.string(),
  chapterId: z.string(),
  turns: z.array(TranscriptTurnSchema),
  startedAt: z.string().datetime(),
  endedAt: z.string().datetime().optional(),
});

// =============================================================================
// 4.6 LatticeUpdateEvent (Change Log)
// =============================================================================

export const LatticeUpdateTriggerSchema = z.object({
  transcriptTurnId: z.string().uuid(),
  reason: z.string(),
});

export const LatticeUpdateEventSchema = z.object({
  id: z.string().uuid(),
  sessionId: z.string().uuid(),
  timestamp: z.string().datetime(),
  changeType: z.enum(['node_created', 'node_updated', 'edge_created', 'edge_updated']),
  nodeId: z.string().uuid(),
  before: LatticeNodeSchema.partial().optional(),
  after: LatticeNodeSchema.partial(),
  trigger: LatticeUpdateTriggerSchema,
  confidenceBefore: z.number().min(0).max(1).optional(),
  confidenceAfter: z.number().min(0).max(1),
});

// =============================================================================
// Type Exports
// =============================================================================

export type Objective = z.infer<typeof ObjectiveSchema>;
export type SketchPatterns = z.infer<typeof SketchPatternsSchema>;
export type Sketch = z.infer<typeof SketchSchema>;

export type LatticeProperties = z.infer<typeof LatticePropertiesSchema>;
export type LatticeSource = z.infer<typeof LatticeSourceSchema>;
export type LatticeNode = z.infer<typeof LatticeNodeSchema>;
export type LatticeEdge = z.infer<typeof LatticeEdgeSchema>;

export type ConceptExtract = z.infer<typeof ConceptExtractSchema>;
export type ArgumentExtract = z.infer<typeof ArgumentExtractSchema>;
export type ExampleExtract = z.infer<typeof ExampleExtractSchema>;
export type ConnectionExtract = z.infer<typeof ConnectionExtractSchema>;
export type ChapterContent = z.infer<typeof ChapterContentSchema>;
export type ChapterPreRead = z.infer<typeof ChapterPreReadSchema>;

export type ExpectedNewNode = z.infer<typeof ExpectedNewNodeSchema>;
export type ExpectedStrengthening = z.infer<typeof ExpectedStrengtheningSchema>;
export type ExpectedNewEdge = z.infer<typeof ExpectedNewEdgeSchema>;
export type EngagementSignal = z.infer<typeof EngagementSignalSchema>;
export type TargetActuals = z.infer<typeof TargetActualsSchema>;
export type TargetLatticeDelta = z.infer<typeof TargetLatticeDeltaSchema>;

export type Trigger = z.infer<typeof TriggerSchema>;
export type PyriResponse = z.infer<typeof PyriResponseSchema>;
export type UserReaction = z.infer<typeof UserReactionSchema>;
export type TranscriptTurn = z.infer<typeof TranscriptTurnSchema>;
export type SessionTranscript = z.infer<typeof SessionTranscriptSchema>;

export type LatticeUpdateTrigger = z.infer<typeof LatticeUpdateTriggerSchema>;
export type LatticeUpdateEvent = z.infer<typeof LatticeUpdateEventSchema>;
