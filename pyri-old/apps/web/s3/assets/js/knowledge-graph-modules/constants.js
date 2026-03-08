/**
 * Knowledge Graph Constants
 * Centralized configuration and constants for the knowledge graph
 * VERSION: es6-modules-20251112
 */

// Debug mode - set to true to enable detailed console logging
export const DEBUG_MODE = false;

// Version marker
export const VERSION = 'es6-modules-20251112';

// Semantic node type colors (vibeeating.com style - saturated, solid)
export const NODE_TYPE_COLORS = {
    // Pipeline node types (ADR-013) — warm, soft palette
    'fact': '#E8956D',              // Warm salmon - factual knowledge
    'insight': '#6E94BE',           // Soft steel blue - insights
    'framework': '#8FB89A',         // Sage green - frameworks

    // Legacy node types
    'lattice_node': '#E8956D',      // Warm salmon - primary concept nodes
    'lattice_concept': '#F2CC8F',   // Gold/beige - concept variations
    'CognitiveLevel': '#8FB89A',    // Sage green - cognitive levels
    'Concept': '#6B8E8E',           // Muted teal - general concepts
    'DEFAULT': '#9AABB8'            // Medium gray-blue - fallback
};

// Human-friendly display names for node types
export const TYPE_DISPLAY_NAMES = {
    // Pipeline node types (ADR-013)
    'fact': 'Fact',
    'insight': 'Insight',
    'framework': 'Framework',

    // Legacy node types
    'lattice_node': 'Concept',
    'lattice_concept': 'Concept',
    'CognitiveLevel': 'Cognitive Level',
    'Concept': 'Concept',
    'DEFAULT': 'Node'
};

// Graph configuration
export const GRAPH_CONFIG = {
    // Force simulation settings
    warmupTicks: 150,
    cooldownTime: 4000,
    d3AlphaDecay: 0.008,
    d3VelocityDecay: 0.25,

    // Node sizing
    baseNodeSize: 3,
    degreeBoostMultiplier: 6,
    descendantBoostMultiplier: 3,
    confidenceBoostMultiplier: 1.25,

    // Link sizing
    linkWidthThresholdHigh: 100,
    linkWidthThresholdMid: 20,
    linkWidthHigh: 2.5,
    linkWidthMid: 2,
    linkWidthLow: 1.5,

    // Force strengths
    chargeStrength: -500,
    chargeDistanceMax: 900,
    chargeTheta: 0.9,
    collisionRadiusBuffer: 40,
    collisionStrength: 0.8,
    collisionIterations: 5,
    linkForceStrength: 0.3,

    // Visual settings
    nodeRelSize: 3,
    nodeLabelFontSize: 10,
    labelStrokeWidth: 2,

    // Label visibility
    topNodeCountForLabels: 12,
    topNodePercentageForLabels: 0.03,

    // Animation
    autoCenterDelay: 2000,
    defaultZoomLevel: 1.5,
    zoomAnimationDuration: 1000
};

// Relationship type color mapping
export const RELATIONSHIP_COLORS = {
    // Structural relationships (blue tones)
    'PARENT_OF': '#4A90E2',
    'CHILD_OF': '#5BA3F5',
    'PART_OF': '#6BB6FF',
    'CONTAINS': '#357ABD',

    // Semantic relationships (purple tones)
    'RELATED_TO': '#9B59B6',
    'SIMILAR_TO': '#8E44AD',
    'EXTENDS': '#A569BD',
    'SPECIALIZES': '#BB8FCE',

    // Support/Agreement (green tones)
    'SUPPORTS': '#27AE60',
    'ENABLES': '#2ECC71',
    'SUPPORTED_BY': '#52BE80',
    'ENHANCES': '#58D68D',
    'CELEBRATES': '#7DCEA0',

    // Opposition/Conflict (red tones)
    'OPPOSES': '#E74C3C',
    'CONFLICTS_WITH': '#C0392B',
    'CONTRASTS_WITH': '#E67E73',
    'CRITIQUES': '#EC7063',
    'CRITIQUE_OF': '#F1948A',

    // Influence/Impact (orange tones)
    'INFLUENCES': '#E67E22',
    'SHAPES': '#F39C12',
    'IMPACT_ON': '#F8B739',
    'RESULTS_IN': '#F5B041',
    'LEADS_TO': '#FAD7A0',

    // Transformation/Evolution (amber tones)
    'EVOLVES_INTO': '#D68910',
    'TRANSFORMS_INTO': '#CA6F1E',
    'DERIVES_FROM': '#BA4A00',
    'PRECEDES': '#DC7633',

    // Content relationships (teal tones)
    'EXPLORES_THEME': '#16A085',
    'WRITTEN_BY': '#1ABC9C',
    'FEATURES_CHARACTER': '#48C9B0',
    'HAS_GENRE': '#73C6B6',
    'PUBLISHED_BY': '#85C1B5',

    // Contextual (cyan tones)
    'PROVIDES_CONTEXT_FOR': '#3498DB',
    'CONTEXTUALIZES': '#5DADE2',
    'BRIDGES': '#7FB3D5',
    'ENCOMPASSES': '#A9CCE3',

    // Association (gray-blue tones)
    'ASSOCIATED_WITH': '#5D6D7E',
    'RELATES_TO': '#717D8C',
    'RESONATES_WITH': '#85929E',

    // Mentorship/Influence (warm tones)
    'MENTORED': '#D35400',
    'DISILLUSIONED_WITH': '#A04000',
    'REVIVES': '#E59866',

    // ADR-013 pipeline edge types
    'CONTRADICTS': '#E74C3C',       // Red - opposition
    'ELABORATES': '#5DADE2',        // Cyan - expansion
    'DEPENDS_ON': '#F39C12',        // Gold - dependency
    'SUBSUMES': '#8E44AD',          // Purple - subsumption

    // Conceptual relationships
    'EXEMPLIFIES': '#95A5A6',
    'COGNITIVE_LEVEL_OF': '#95A5A6',
    'AROSE_FROM': '#95A5A6',

    // Default
    'DEFAULT': '#95A5A6'
};

// Data loading configuration
export const DATA_CONFIG = {
    defaultBatchSize: 100,
    streamingEnabled: true
};
