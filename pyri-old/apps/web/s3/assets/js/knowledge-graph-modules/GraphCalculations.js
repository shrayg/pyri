/**
 * Graph Calculations Module
 * Mathematical calculations for graph layout and node properties
 * VERSION: es6-modules-20251112
 */

import { GRAPH_CONFIG, RELATIONSHIP_COLORS, NODE_TYPE_COLORS } from './constants.js';

/**
 * Calculate node radius based on degree, descendants, and confidence
 * All nodes use the same formula (degree + descendants + confidence scaling)
 * @param {Object} node - Node object with degree, descendantCount, and confidence
 * @returns {number} Calculated radius in pixels
 */
export function calculateNodeRadius(node) {
    const baseSize = GRAPH_CONFIG.baseNodeSize || 3;

    // Confidence scaling: range 0.7x to 1.3x (knowledge mastery)
    const confidence = node.confidence || 0.3;
    const confidenceScale = 0.7 + (confidence * 0.6);

    // Sqrt-scaled degree boost — steeper curve for dramatic hub visibility
    const degreeBoost = node.degree > 0
        ? Math.sqrt(node.degree) * (GRAPH_CONFIG.degreeBoostMultiplier || 6)
        : 0;

    // Sqrt-scaled descendant boost
    const descendantBoost = node.descendantCount > 0
        ? Math.sqrt(node.descendantCount) * (GRAPH_CONFIG.descendantBoostMultiplier || 3)
        : 0;

    return (baseSize * confidenceScale) + degreeBoost + descendantBoost;
}

/**
 * Calculate link width based on connected node sizes
 * @param {Object} link - Link object with source and target nodes
 * @returns {number} Width in pixels
 */
export function calculateLinkWidth(link) {
    const sourceSize = link.source.descendantCount || 0;
    const targetSize = link.target.descendantCount || 0;
    const maxSize = Math.max(sourceSize, targetSize);

    if (maxSize > (GRAPH_CONFIG.linkWidthThresholdHigh || 100)) return GRAPH_CONFIG.linkWidthHigh || 2.5;
    if (maxSize > (GRAPH_CONFIG.linkWidthThresholdMid || 20)) return GRAPH_CONFIG.linkWidthMid || 2;
    return GRAPH_CONFIG.linkWidthLow || 1.5;
}

/**
 * Calculate node importance (degree + descendants)
 * @param {Object} node - Node object
 * @param {Array} relationships - Array of all relationships
 * @returns {Object} Node with added importance, degree properties
 */
export function calculateNodeImportance(node, relationships) {
    const descendants = node.descendantCount || 0;

    const degree = relationships.filter(r => {
        const source = r.source || r.from;
        const target = r.target || r.to;
        return source === node.name || target === node.name;
    }).length;

    return {
        ...node,
        importance: descendants + degree,
        degree: degree
    };
}

/**
 * Deduplicate nodes by name, keeping highest importance
 * @param {Array} nodes - Array of nodes to deduplicate
 * @returns {Array} Deduplicated nodes with allTypes property
 */
export function deduplicateNodesByName(nodes) {
    const nameGroupsMap = new Map();
    nodes.forEach(node => {
        const name = node.name;
        if (!nameGroupsMap.has(name)) {
            nameGroupsMap.set(name, []);
        }
        nameGroupsMap.get(name).push(node);
    });

    const uniqueNodesWithTypes = [];
    nameGroupsMap.forEach((nodes) => {
        const sortedNodes = nodes.sort((a, b) => b.importance - a.importance);
        const primaryNode = sortedNodes[0];
        const allTypes = [...new Set(nodes.map(n => ({
            type: n.type,
            discipline: n.discipline || '',
            importance: n.importance,
            node: n
        })))];
        uniqueNodesWithTypes.push({ ...primaryNode, allTypes: allTypes });
    });

    return uniqueNodesWithTypes;
}

/**
 * Get color for node type using semantic color mapping
 * Optionally adjusts brightness based on confidence
 * @param {string} type - Node type
 * @param {number} confidence - Optional confidence value (0-1) for brightness variation
 * @returns {string} Hex color string
 */
export function getNodeColor(type, confidence) {
    if (!type) return NODE_TYPE_COLORS['DEFAULT'];
    const baseColor = NODE_TYPE_COLORS[type] || NODE_TYPE_COLORS['DEFAULT'];

    return baseColor;
}

/**
 * Adjust hex color brightness by a factor
 * @param {string} hex - Hex color string
 * @param {number} factor - Brightness factor (< 1 = darker, > 1 = lighter)
 * @returns {string} Adjusted hex color
 */
function adjustColorBrightness(hex, factor) {
    const r = parseInt(hex.slice(1, 3), 16);
    const g = parseInt(hex.slice(3, 5), 16);
    const b = parseInt(hex.slice(5, 7), 16);

    const newR = Math.min(255, Math.round(r * factor));
    const newG = Math.min(255, Math.round(g * factor));
    const newB = Math.min(255, Math.round(b * factor));

    return `#${newR.toString(16).padStart(2, '0')}${newG.toString(16).padStart(2, '0')}${newB.toString(16).padStart(2, '0')}`;
}

/**
 * Get color for relationship type from constants
 * @param {string} relationType - Relationship type
 * @returns {string} Color hex code
 */
export function getRelationshipColor(relationType) {
    return RELATIONSHIP_COLORS[relationType] || RELATIONSHIP_COLORS['DEFAULT'];
}

/**
 * Map node type to insight type for display
 * @param {string} nodeType - Node type
 * @returns {string} Display type
 */
export function mapNodeTypeToInsightType(nodeType) {
    // Return the node type as-is for display
    // This ensures badge names match actual node types
    return nodeType || 'Unknown';
}
