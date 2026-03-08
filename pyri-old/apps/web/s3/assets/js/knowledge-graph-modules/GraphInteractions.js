/**
 * Graph Interactions Module
 * VERSION: es6-modules-20251113
 * Handles node highlighting, selection, zooming, and focus operations
 */

import { GRAPH_CONFIG } from './constants.js';
import { getLinkNodeNames, refreshGraph } from './Utils.js';
import { graphEvents, GRAPH_EVENTS } from './EventEmitter.js';

// Get logger from global scope (exposed by logger-bundle.js)
const log = window.log;

export class GraphInteractions {
    constructor(stateManager, nodeDetailManager) {
        this.stateManager = stateManager;
        this.nodeDetailManager = nodeDetailManager;
    }

    // Extracted from lines 196-212
    findConnectedNodesSet(nodeId, graphData) {
        const connectedIds = new Set();
        connectedIds.add(nodeId); // Include the node itself

        // Build lookup maps for filtering
        const nodeTypeMap = new Map();
        const nodeLayerMap = new Map();
        if (window.selectedNodeTypes && window.selectedNodeTypes.size > 0) {
            graphData.nodes.forEach(n => nodeTypeMap.set(n.id, n.type));
        }
        if (window.selectedLayers && window.selectedLayers.size > 0) {
            graphData.nodes.forEach(n => nodeLayerMap.set(n.id, n.layer));
        }

        // Find all connected nodes (both directions)
        graphData.links.forEach(link => {
            const sourceId = link.source?.id || link.source;
            const targetId = link.target?.id || link.target;

            if (sourceId === nodeId) {
                // Only add if node passes type filter
                if (!window.selectedNodeTypes || window.selectedNodeTypes.size === 0 || window.selectedNodeTypes.has(nodeTypeMap.get(targetId))) {
                    // Also filter by layer
                    if (!window.selectedLayers || window.selectedLayers.size === 0 || window.selectedLayers.has(nodeLayerMap.get(targetId))) {
                        connectedIds.add(targetId);
                    }
                }
            }
            if (targetId === nodeId) {
                if (!window.selectedNodeTypes || window.selectedNodeTypes.size === 0 || window.selectedNodeTypes.has(nodeTypeMap.get(sourceId))) {
                    // Also filter by layer
                    if (!window.selectedLayers || window.selectedLayers.size === 0 || window.selectedLayers.has(nodeLayerMap.get(sourceId))) {
                        connectedIds.add(sourceId);
                    }
                }
            }
        });

        return connectedIds;
    }

    // Extracted from lines 338-363
    applyNodeClickLogic(node) {
        // Clear any active insight filter when clicking a node
        const activeFilters = this.stateManager.getActiveFilters();
        if (activeFilters.selectedInsight) {
            log.info('[KG] Clearing insight filter due to node click');
            this.stateManager.clearInsightFilter();
            // Remove visual selection from insight items
            document.querySelectorAll('.insight-item').forEach(item => {
                item.classList.remove('selected');
            });
        }

        // Set selected node and apply highlighting
        window.selectedNode = node;
        const currentGraphData = window.currentCanvasGraph.graphData();
        const connectedNodes = this.applyNodeHighlighting(node.id, currentGraphData);

        // Update tracking sets
        window.highlightedNodes = connectedNodes;
        if (!window.highlightedLinks) window.highlightedLinks = new Set();
        window.highlightedLinks.clear();
        currentGraphData.links.forEach(link => {
            if (link.__highlighted) {
                const { sourceName, targetName } = getLinkNodeNames(link);
                window.highlightedLinks.add(`${sourceName}-${targetName}`);
            }
        });

        log.info('[KG] Selected node:', node.name, 'with', connectedNodes.size - 1, 'connected nodes');

        // Trigger canvas repaint without restarting physics
        // Re-calling an accessor with its current value triggers internal refresh
        if (window.currentCanvasGraph) {
            const graph = window.currentCanvasGraph;
            graph.nodeColor(graph.nodeColor());
        }

        // Animate camera to selected node (Vibeeating-style smooth pan/zoom)
        if (node.x !== undefined && node.y !== undefined) {
            this.centerAndZoomToNode(node, 2.0, 500);
        }

        // Show node detail modal
        if (this.nodeDetailManager) {
            this.nodeDetailManager.showNodeDetailModal(node);
        }
    }

    // Extracted from lines 218-234
    applyNodeHighlighting(nodeId, graphData) {
    const connectedNodeIds = this.findConnectedNodesSet(nodeId, graphData);

    // Highlight connected links
    graphData.links.forEach(link => {
        const sourceId = link.source?.id || link.source;
        const targetId = link.target?.id || link.target;
        link.__highlighted = (sourceId === nodeId || targetId === nodeId);
    });

    // Highlight connected nodes by ID
    graphData.nodes.forEach(node => {
        node.__highlighted = connectedNodeIds.has(node.id);
    });

    return connectedNodeIds;
}

    // Extracted from lines 243-258
    highlightAndSelectNode(node, graphData) {
    window.selectedNode = node;
    const connectedNodes = this.applyNodeHighlighting(node.id, graphData);

    // Update tracking sets
    window.highlightedNodes = connectedNodes;
    if (!window.highlightedLinks) window.highlightedLinks = new Set();
    window.highlightedLinks.clear();
    graphData.links.forEach(link => {
        if (link.__highlighted) {
            const { sourceName, targetName } = getLinkNodeNames(link);
            window.highlightedLinks.add(`${sourceName}-${targetName}`);
        }
    });
    
    return connectedNodes;
}

    // Extracted from lines 266-274
    centerAndZoomToNode(node, zoomLevel = 0.5, duration = 1000) {
    if (!window.currentCanvasGraph) {
        log.warn('[KG] Cannot center: graph not initialized');
        return;
    }
    
    window.currentCanvasGraph.centerAt(node.x, node.y, duration);
    window.currentCanvasGraph.zoom(zoomLevel, duration);
}

    // Extracted from lines 368-474
    updateTopVisibleNodesForLabels() {
    if (!window.currentCanvasGraph) return;

    const graphData = window.currentCanvasGraph.graphData();
    if (!graphData || !graphData.nodes) return;

    const activeFilters = this.stateManager.getActiveFilters();
    const selectedNode = window.selectedNode;

    const hasActiveFilters = !!(
        activeFilters.selectedSource ||
        activeFilters.selectedTopic ||
        activeFilters.selectedInsight ||
        (window.selectedBloomLevels && window.selectedBloomLevels.size > 0)
    );

    const hasHighlighting = !!selectedNode;

    if (hasHighlighting || hasActiveFilters) {
        // Filter to visible nodes based on current state
        const visibleNodes = graphData.nodes.filter(node => {
            // Check if node would be visible (opacity > 0.1) with current filters
            // Replicate the same filter logic from nodeCanvasObject rendering

            // If highlighting is active, only highlighted nodes are visible
            if (hasHighlighting) {
                return node.__highlighted === true;
            }

            // Otherwise check filters
            // Source filter
            if (activeFilters.selectedSource) {
                if (node.book_id) {
                    const bookIds = Array.isArray(node.book_id) ? node.book_id : [node.book_id];
                    if (!bookIds.includes(activeFilters.selectedSource.id)) {
                        return false;
                    }
                }
            }

            // Topic filter
            if (activeFilters.selectedTopic) {
                const topicLabel = activeFilters.selectedTopic.label.toLowerCase();
                const nodeDiscipline = node.discipline ? node.discipline.toLowerCase() : '';
                const nodeType = node.type ? node.type.toLowerCase() : '';
                const nodeName = node.name ? node.name.toLowerCase() : '';

                const matches = nodeDiscipline.includes(topicLabel) ||
                              nodeType.includes(topicLabel) ||
                              nodeName.includes(topicLabel);

                if (!matches) {
                    return false;
                }
            }

            // Insight filter
            if (activeFilters.selectedInsight) {
                if (node.insight_id && node.insight_id !== activeFilters.selectedInsight.id) {
                    return false;
                }
            }

            // Bloom level filter - use pre-computed visibility flag
            // (Pre-computed in UIManager.applyBloomLevelFilter to avoid O(n²m) complexity)
            if (window.selectedBloomLevels && window.selectedBloomLevels.size > 0) {
                return node.__bloomVisible === true;
            }

            return true;
        });

        // Calculate importance and select top nodes from visible set
        const calculateNodeImportance = (n) => {
            const degreeScore = (n.degree || 0) * 2;
            const descendantScore = (n.descendantCount || 0) * 3;
            return degreeScore + descendantScore;
        };

        const topNodeCount = Math.min(20, Math.ceil(visibleNodes.length * 0.1)); // Top 10% or max 20
        const sortedNodes = [...visibleNodes].sort((a, b) =>
            calculateNodeImportance(b) - calculateNodeImportance(a)
        );
        window.topVisibleNodesForLabels = new Set(sortedNodes.slice(0, topNodeCount).map(n => n.name));

        log.info(`[KG] Updated top visible nodes for labels: ${topNodeCount} from ${visibleNodes.length} visible nodes`);
    } else {
        // No filters or highlighting - use all nodes
        window.topVisibleNodesForLabels = window.topNodeNamesForLabels;
    }
}

    // Extracted from lines 481-587
    updateVisibleNodeCount() {
    if (!window.currentCanvasGraph) return;

    const graphData = window.currentCanvasGraph.graphData();
    if (!graphData || !graphData.nodes) return;

    const totalNodes = graphData.nodes.length;

    // Update which nodes should show labels based on visible set
    this.updateTopVisibleNodesForLabels();

    // Count visible nodes based on their computed opacity
    // Nodes with opacity > 0.1 are considered visible (not dimmed)
    const visibleCount = graphData.nodes.filter(node => {
        return node.__opacity && node.__opacity > 0.1;
    }).length;

    // Emit event for budget indicator to update
    graphEvents.emit(GRAPH_EVENTS.VISIBLE_NODES_CHANGED, {
        visibleCount: visibleCount,
        totalCount: totalNodes
    });
}

    // Extracted from lines 941-1038
    autoZoomToVisibleNodes() {
    if (!window.currentCanvasGraph) {
        log.warn('[KG] Cannot auto-zoom: graph not initialized');
        return;
    }

    const graph = window.currentCanvasGraph;
    const graphData = graph.graphData();

    if (!graphData.nodes || graphData.nodes.length === 0) {
        log.warn('[KG] Cannot auto-zoom: no nodes in graph');
        return;
    }

    // Filter visible nodes based on Bloom level using pre-computed visibility flag
    // (Pre-computed in UIManager.applyBloomLevelFilter to avoid O(n²m) complexity)
    const visibleNodes = graphData.nodes.filter(node => {
        if (!window.selectedBloomLevels || window.selectedBloomLevels.size === 0) {
            return true; // All visible if no filter
        }
        return node.__bloomVisible === true;
    });

    if (visibleNodes.length === 0) {
        log.warn('[KG] No visible nodes after filter');
        return;
    }

    log.info(`[KG] Auto-zooming to ${visibleNodes.length} visible nodes`);

    // Calculate bounding box of visible nodes
    const bounds = visibleNodes.reduce((acc, node) => {
        return {
            minX: Math.min(acc.minX, node.x || 0),
            maxX: Math.max(acc.maxX, node.x || 0),
            minY: Math.min(acc.minY, node.y || 0),
            maxY: Math.max(acc.maxY, node.y || 0)
        };
    }, {
        minX: Infinity,
        maxX: -Infinity,
        minY: Infinity,
        maxY: -Infinity
    });

    // Calculate center point
    const centerX = (bounds.minX + bounds.maxX) / 2;
    const centerY = (bounds.minY + bounds.maxY) / 2;

    // Calculate appropriate zoom level to fit all visible nodes
    const graphContainer = document.getElementById('graph-container');
    if (!graphContainer) return;

    const containerWidth = graphContainer.clientWidth;
    const containerHeight = graphContainer.clientHeight;

    const contentWidth = bounds.maxX - bounds.minX;
    const contentHeight = bounds.maxY - bounds.minY;

    // Add padding (20% on each side)
    const padding = 0.2;
    const zoomX = containerWidth / (contentWidth * (1 + padding * 2));
    const zoomY = containerHeight / (contentHeight * (1 + padding * 2));

    // Use the smaller zoom to ensure everything fits
    let targetZoom = Math.min(zoomX, zoomY);

    // Clamp zoom between reasonable bounds
    targetZoom = Math.max(0.05, Math.min(2, targetZoom));

    log.info(`[KG] Centering at (${centerX.toFixed(0)}, ${centerY.toFixed(0)}) with zoom ${targetZoom.toFixed(3)}`);

    // Apply smooth animation to center and zoom
    graph.centerAt(centerX, centerY, 1000);
    graph.zoom(targetZoom, 1000);
}

    // Extracted from lines 4192-4242
    focusOnNode(nodeId, nodeName) {
    log.info('[KG] Focusing on node:', nodeId, nodeName);

    // Wait for graph to be ready with timeout to ensure nodes have loaded
    setTimeout(() => {
        if (!window.currentCanvasGraph) {
            log.warn('[KG] Graph not initialized yet');
            return;
        }

        const currentGraphData = window.currentCanvasGraph.graphData();

        // Find the node in the graph data
        // Priority: 1) Use nodeName if provided, 2) Try nodeId as-is, 3) Try parseInt of nodeId
        let node = null;
        
        if (nodeName) {
            // Try exact match on node name first
            node = currentGraphData.nodes.find(n => n.name === nodeName);
            
            // If no exact match, try case-insensitive match
            if (!node) {
                const lowerName = nodeName.toLowerCase();
                node = currentGraphData.nodes.find(n => n.name && n.name.toLowerCase() === lowerName);
            }
        }
        
        // If not found by name, try by ID
        if (!node && nodeId) {
            node = currentGraphData.nodes.find(n => n.id === nodeId || n.id === parseInt(nodeId, 10));
        }

        if (!node) {
            log.warn('[KG] Node not found in graph. NodeId:', nodeId, 'NodeName:', nodeName);
            return;
        }

        log.info('[KG] Found node, zooming to:', node.name);

        // Set as selected node and apply highlighting (same as insight behavior)
        highlightAndSelectNode(node, currentGraphData);

        // Center and zoom to node (same as insight behavior)
        centerAndZoomToNode(node);

        // Show node details in side panel
        showNodeDetailModal(node);

        log.info('[KG] Successfully focused on node:', node.name);
    }, 800); // Wait for graph to render and position nodes
}
}
