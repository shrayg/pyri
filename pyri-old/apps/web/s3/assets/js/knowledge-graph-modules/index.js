/**
 * Knowledge Graph - Main Entry Point (ES6 Modules)
 * VERSION: es6-modules-20251112
 *
 * Complete modularization of the knowledge graph visualization system
 */

import { VERSION, DEBUG_MODE } from './constants.js';
import { GraphStateManager } from './GraphStateManager.js';
import { GraphDataLoader } from './GraphDataLoader.js';
import { FilterManager } from './FilterManager.js';
import { SidebarManager } from './SidebarManager.js';
import { NodeDetailManager } from './NodeDetailManager.js';
import { GraphInteractions } from './GraphInteractions.js';
import { GraphRenderer } from './GraphRenderer.js';
import { UIManager } from './UIManager.js';

// Get logger from global scope (exposed by logger-bundle.js)
const log = window.log;

log.info(`[KG] Knowledge Graph ES6 Modules ${VERSION} initializing...`);

// Create module instances with dependency injection
const stateManager = new GraphStateManager();
const dataLoader = new GraphDataLoader(stateManager);
const filterManager = new FilterManager(stateManager);
const nodeDetailManager = new NodeDetailManager(stateManager);
const interactions = new GraphInteractions(stateManager, nodeDetailManager);
const sidebarManager = new SidebarManager(stateManager, filterManager, interactions, nodeDetailManager);
const renderer = new GraphRenderer(stateManager, filterManager, interactions);
const uiManager = new UIManager(stateManager, dataLoader, sidebarManager, filterManager, renderer, interactions);

// Expose window.updateBudgetIndicator for GraphInteractions
window.updateBudgetIndicator = (visibleCount, totalCount) => {
    uiManager.updateBudgetIndicator(visibleCount, totalCount);
};

// Expose global KnowledgeGraph API for HTML onclick handlers
window.KnowledgeGraph = {
    // Version info
    VERSION,
    DEBUG_MODE,

    // Main initialization
    init: () => uiManager.initializePage(),

    // State management
    getGraphData: () => stateManager.getGraphData(),
    resetAllFilters: () => {
        stateManager.resetAllFilters();
        sidebarManager.renderAll();
        renderer.renderGraphVisualizationCanvas();
    },

    // Sidebar interactions (called from HTML onclick)
    toggleTopic: (element) => sidebarManager.toggleTopic(element),
    toggleInsight: (element) => sidebarManager.toggleInsight(element),
    selectTypeVariant: (element, nodeName, nodeType) => sidebarManager.selectTypeVariant(element, nodeName, nodeType),
    selectSubtopic: (subtopicId) => sidebarManager.selectSubtopic(subtopicId),
    selectSource: (bookId, bookTitle) => {
        sidebarManager.selectSource(bookId, bookTitle);
        renderer.renderGraphVisualizationCanvas();
    },

    // Node detail panel
    closeNodeDetail: () => nodeDetailManager.closeNodeDetail(),

    // Graph interactions
    focusOnNode: (nodeId, nodeName) => interactions.focusOnNode(nodeId, nodeName),

    // Rendering
    refreshGraph: () => {
        if (window.currentCanvasGraph) {
            window.currentCanvasGraph.refresh();
        }
    },
    renderGraph: () => renderer.renderGraphVisualizationCanvas(),

    // Module access (for debugging)
    modules: {
        stateManager,
        dataLoader,
        filterManager,
        sidebarManager,
        nodeDetailManager,
        interactions,
        renderer,
        uiManager
    }
};

// Auto-initialize when DOM is ready
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        log.info('[KG] DOM ready, starting initialization');
        window.KnowledgeGraph.init();
    });
} else {
    // DOM already loaded
    log.info('[KG] DOM already loaded, starting initialization');
    window.KnowledgeGraph.init();
}

log.info('[KG] Knowledge Graph ES6 modules loaded successfully');

// Export for potential use by other modules
export {
    stateManager,
    dataLoader,
    filterManager,
    sidebarManager,
    nodeDetailManager,
    interactions,
    renderer,
    uiManager
};
