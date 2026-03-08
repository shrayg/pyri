/**
 * Graph State Manager Module
 * Manages graph data state, filters, and filter operations
 * VERSION: es6-modules-20251113
 */

import { graphEvents, GRAPH_EVENTS } from './EventEmitter.js';

// Get logger from global scope (exposed by logger-bundle.js)
const log = window.log;

export class GraphStateManager {
    constructor() {
        // Graph data
        this.graphData = {
            nodes: [],
            relationships: [],
            topics: [],
            insights: [],
            sources: []
        };

        // Store original unfiltered sources for sidebar display
        this.originalSources = [];

        // Store source connection counts from initial load (never changes with filters)
        this.sourceConnectionCounts = {};

        // Active filters
        this.activeFilters = {
            selectedTopic: null,   // Currently selected topic for filtering
            selectedInsight: null, // Currently selected insight for filtering
            selectedSource: null   // Currently selected source for filtering
        };

        // Hovered node tracking for visual feedback
        this.hoveredNode = null;

        // Graph instance reference
        this.graphInstance = null;

        // Bloom level filters (stored globally for canvas access)
        window.selectedBloomLevels = null;

        // Node type filters (stored globally for canvas access)
        window.selectedNodeTypes = new Set();
    }

    /**
     * Set the currently hovered node
     * @param {Object|null} node - Node being hovered, or null when hover ends
     */
    setHoveredNode(node) {
        this.hoveredNode = node;
    }

    /**
     * Get the currently hovered node
     * @returns {Object|null} Currently hovered node or null
     */
    getHoveredNode() {
        return this.hoveredNode;
    }

    /**
     * Set the graph instance reference
     * @param {Object} graph - ForceGraph instance
     */
    setGraph(graph) {
        this.graphInstance = graph;
    }

    /**
     * Get the graph instance
     * @returns {Object|null} ForceGraph instance or null
     */
    getGraph() {
        return this.graphInstance;
    }

    /**
     * Check if any filters (topic, insight, or source) are currently active
     * @returns {boolean} True if any filter is active
     */
    hasActiveFilters() {
        return !!(this.activeFilters.selectedTopic ||
                  this.activeFilters.selectedInsight ||
                  this.activeFilters.selectedSource);
    }

    /**
     * Check if node type filters are currently active
     * @returns {boolean} True if node type filters are active
     */
    hasNodeTypeFilters() {
        return !!(window.selectedNodeTypes && window.selectedNodeTypes.size > 0);
    }

    /**
     * Clear filter selections by type
     * @param {string} filterType - 'topic', 'insight', 'source', or 'all'
     */
    clearFilterSelection(filterType) {
        const selectors = {
            'topic': { class: '.topic-item', key: 'selectedTopic' },
            'insight': { class: '.insight-item', key: 'selectedInsight' },
            'source': { class: '.source-card', key: 'selectedSource' }
        };

        if (filterType === 'all') {
            Object.values(selectors).forEach(({ class: className, key }) => {
                document.querySelectorAll(className).forEach(el =>
                    el.classList.remove('selected')
                );
                this.activeFilters[key] = null;
            });
        } else {
            const config = selectors[filterType];
            if (config) {
                document.querySelectorAll(config.class).forEach(el =>
                    el.classList.remove('selected')
                );
                this.activeFilters[config.key] = null;
            }
        }
    }

    /**
     * Reset all filters to their default state
     */
    resetAllFilters() {
        log.info('[KG] Resetting all filters');

        // Clear source filter
        if (this.activeFilters.selectedSource) {
            document.querySelectorAll('.source-card').forEach(card => {
                card.classList.remove('selected');
            });
            this.activeFilters.selectedSource = null;
        }

        // Clear topic filter
        if (this.activeFilters.selectedTopic) {
            document.querySelectorAll('.topic-item').forEach(item => {
                item.classList.remove('selected');
            });
            this.activeFilters.selectedTopic = null;
        }

        // Clear insight filter
        if (this.activeFilters.selectedInsight) {
            document.querySelectorAll('.insight-item').forEach(item => {
                item.classList.remove('selected');
            });
            this.activeFilters.selectedInsight = null;
        }

        // Clear Bloom level filter - check all checkboxes
        const bloomCheckboxes = document.querySelectorAll('.bloom-filter');
        bloomCheckboxes.forEach(cb => cb.checked = true);
        window.selectedBloomLevels = null;

        // Clear any date range filters if they exist
        const dateFromInput = document.getElementById('filter-date-from');
        const dateToInput = document.getElementById('filter-date-to');
        if (dateFromInput) dateFromInput.value = '';
        if (dateToInput) dateToInput.value = '';

        // Clear any topic type filters if they exist
        const topicTypeCheckboxes = document.querySelectorAll('.topic-type-filter');
        topicTypeCheckboxes.forEach(cb => cb.checked = true);

        log.info('[KG] All filters cleared');

        // Emit event that all filters were cleared
        graphEvents.emit(GRAPH_EVENTS.FILTER_CHANGED);
    }

    /**
     * Apply Bloom's level filter to graph visualization
     * This is a frontend-only filter that hides/shows nodes based on selected Bloom levels
     */
    applyBloomLevelFilter() {
        const selectedLevels = Array.from(document.querySelectorAll('.bloom-filter:checked'))
            .map(cb => cb.value);

        log.info('[KG] Applying Bloom filter:', selectedLevels);

        // Store selected Bloom levels globally for canvas rendering
        window.selectedBloomLevels = selectedLevels.length > 0 ? new Set(selectedLevels) : null;

        // Trigger canvas repaint
        if (window.currentCanvasGraph && window.currentCanvasGraph.refresh) {
            window.currentCanvasGraph.refresh();
        }
    }

    /**
     * Clear all active filters (topics, sources, insights)
     */
    clearAllActiveFilters() {
        this.clearFilterSelection('all');
    }

    /**
     * Set graph data
     * @param {Object} data - Graph data object
     */
    setGraphData(data) {
        // Calculate node degrees and importance before storing
        if (data.nodes && data.relationships) {
            data.nodes = data.nodes.map(node => {
                // Calculate degree (number of connections)
                const degree = data.relationships.filter(r => {
                    const source = r.source || r.from;
                    const target = r.target || r.to;
                    return source === node.name || target === node.name;
                }).length;

                return {
                    ...node,
                    degree: degree,
                    importance: (node.descendantCount || 0) + degree
                };
            });
        }

        this.graphData = data;
    }

    /**
     * Get graph data
     * @returns {Object} Current graph data
     */
    getGraphData() {
        return this.graphData;
    }

    /**
     * Set topic filter
     * @param {string} topicId - Topic ID to filter by
     * @param {string} topicLabel - Topic label/name for display
     */
    setTopicFilter(topicId, topicLabel, topicType) {
        this.activeFilters.selectedTopic = {
            id: topicId,
            label: topicLabel,
            type: topicType || ''
        };
        graphEvents.emit(GRAPH_EVENTS.TOPIC_FILTER_CHANGED, { topicId, topicLabel, topicType });
        graphEvents.emit(GRAPH_EVENTS.FILTER_CHANGED);
    }

    /**
     * Set insight filter
     * @param {string} insightId - Insight ID to filter by
     * @param {string} insightTitle - Insight title/name for display
     */
    setInsightFilter(insightId, insightTitle) {
        this.activeFilters.selectedInsight = {
            id: insightId,
            title: insightTitle
        };
        graphEvents.emit(GRAPH_EVENTS.INSIGHT_FILTER_CHANGED, { insightId, insightTitle });
        graphEvents.emit(GRAPH_EVENTS.FILTER_CHANGED);
    }

    /**
     * Clear insight filter
     */
    clearInsightFilter() {
        this.activeFilters.selectedInsight = null;
        graphEvents.emit(GRAPH_EVENTS.INSIGHT_FILTER_CHANGED, { insightId: null });
        graphEvents.emit(GRAPH_EVENTS.FILTER_CHANGED);
    }

    /**
     * Set source filter
     * @param {number} sourceId - Source/book ID to filter by
     * @param {string} [sourceTitle] - Optional source title/name for display
     */
    setSourceFilter(sourceId, sourceTitle = null) {
        this.activeFilters.selectedSource = {
            id: sourceId,
            title: sourceTitle
        };
        graphEvents.emit(GRAPH_EVENTS.SOURCE_FILTER_CHANGED, { sourceId, sourceTitle });
        graphEvents.emit(GRAPH_EVENTS.FILTER_CHANGED);
    }

    /**
     * Get active filters
     * @returns {Object} Active filters object
     */
    getActiveFilters() {
        return this.activeFilters;
    }

    /**
     * Clear all graph data (used when resetting PKG)
     */
    clearAllData() {
        log.info('[KG] Clearing all graph data');

        // Reset graph data to empty state
        this.graphData = {
            nodes: [],
            relationships: [],
            topics: [],
            insights: [],
            sources: []
        };

        // Clear original sources
        this.originalSources = [];

        // Clear source connection counts
        this.sourceConnectionCounts = {};

        // Reset all filters
        this.activeFilters = {
            selectedTopic: null,
            selectedInsight: null,
            selectedSource: null
        };

        // Clear Bloom level filters
        window.selectedBloomLevels = null;

        // Clear node type filters
        window.selectedNodeTypes = new Set();

        // Emit data cleared event
        graphEvents.emit(GRAPH_EVENTS.FILTER_CHANGED);
    }
}
