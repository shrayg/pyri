/**
 * Utility Functions Module
 * Pure utility functions with no dependencies
 * VERSION: es6-modules-20251112
 */

/**
 * Escape HTML special characters to prevent XSS
 */
export function escapeHtml(text) {
    if (!text) return '';
    const map = {
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    };
    return text.toString().replace(/[&<>"']/g, m => map[m]);
}

/**
 * Format date string for display
 */
export function formatDate(dateString) {
    if (!dateString) return '';
    const date = new Date(dateString);
    return date.toLocaleDateString('en-US', {
        year: 'numeric',
        month: 'short',
        day: 'numeric'
    });
}

/**
 * Capitalize first letter of string
 */
export function capitalize(str) {
    if (!str) return '';
    return str.charAt(0).toUpperCase() + str.slice(1);
}

/**
 * Extract source and target node names from a link object
 */
export function getLinkNodeNames(link) {
    const sourceName = typeof link.source === 'object' ? link.source.name : link.source;
    const targetName = typeof link.target === 'object' ? link.target.name : link.target;
    return { sourceName, targetName };
}

/**
 * Check if graph data is loaded
 */
export function hasGraphData(graphData) {
    return graphData && graphData.nodes && graphData.nodes.length > 0;
}

/**
 * Request graph refresh (triggers re-rendering WITHOUT restarting physics)
 * Note: force-graph library doesn't have a refresh() method, but the canvas
 * automatically repaints on next animation frame when node/link properties change
 */
export function refreshGraph() {
    // The force-graph canvas library automatically repaints when __highlighted
    // or other node/link properties are modified. No explicit refresh needed.
    // Calling this function is safe but does nothing - preserved for API compatibility.
}
