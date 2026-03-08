/**
 * Graph Renderer Module
 * VERSION: es6-modules-20251112
 * Handles 3D graph visualization using ForceGraph3D
 */

import { GRAPH_CONFIG, RELATIONSHIP_COLORS } from './constants.js';
import { calculateNodeRadius, calculateLinkWidth, getNodeColor, getRelationshipColor } from './GraphCalculations.js';
import { escapeHtml, refreshGraph, getLinkNodeNames } from './Utils.js';

// Get logger from global scope (exposed by logger-bundle.js)
const log = window.log;

export class GraphRenderer {
    constructor(stateManager, filterManager, interactions) {
        this.stateManager = stateManager;
        this.filterManager = filterManager;
        this.interactions = interactions;
    }

    // Extracted from lines 2279-3209 (931 lines)
renderGraphVisualizationCanvas() {
    log.info('[KG] renderGraphVisualizationCanvas called');
    const graphData = this.stateManager.getGraphData();
    const activeFilters = this.stateManager.getActiveFilters();
    const graphContainer = document.getElementById('graph-container');
    if (!graphContainer) {
        log.error('[KG] Graph container not found!');
        return;
    }

    // Check if ForceGraph library is available
    if (typeof ForceGraph === 'undefined') {
        log.error('[KG] ForceGraph library not loaded!');
        graphContainer.innerHTML = `
            <div class="text-center py-5">
                <i class="bi bi-exclamation-triangle" style="font-size: 4rem; color: #dc3545;"></i>
                <p class="mt-3 text-danger">ForceGraph library failed to load</p>
                <p class="text-muted small">Please refresh the page</p>
            </div>
        `;
        return;
    }

    log.info('[KG] Graph nodes:', graphData.nodes?.length || 0);
    log.info('[KG] Graph relationships:', graphData.relationships?.length || 0);

    // Check if we have nodes and relationships to visualize
    if (!graphData.nodes || graphData.nodes.length === 0) {
        log.info('[KG] No nodes to visualize');
        graphContainer.innerHTML = `
            <div class="text-center py-5">
                <i class="bi bi-diagram-3" style="font-size: 4rem; color: #ccc;"></i>
                <p class="mt-3 text-muted">No graph data available yet</p>
                <p class="text-muted small">Your knowledge graph will appear here as you read and annotate content</p>
            </div>
        `;
        return;
    }

    // CANVAS RENDERING PATH - Use force-graph for better performance
    log.info('[KG] Creating Canvas visualization with force-graph...');

    const width = graphContainer.clientWidth;
    const height = graphContainer.clientHeight;

    // Render all nodes at once
    let nodesToRender = graphData.nodes;

    // Helper function to generate unique node ID
    const getNodeId = (node) => {
        if (node.type === 'CognitiveLevel' && node.concept_uuid) {
            return `${node.name}_${node.concept_uuid}`;
        }
        if (node.layer === 'shadow') {
            return `shadow:${node.name}`;
        }
        return node.name;
    };

    // Build lookup map: nodeId -> node (for relationship processing)
    const nodesMap = {};
    nodesToRender.forEach(node => {
        const nodeId = getNodeId(node);
        if (!nodesMap[nodeId]) nodesMap[nodeId] = [];
        nodesMap[nodeId].push(node);
        // Secondary index: all nodes also reachable by plain name (for link resolution)
        if (!nodesMap[node.name]) nodesMap[node.name] = [];
        if (!nodesMap[node.name].includes(node)) nodesMap[node.name].push(node);
    });

    // Prepare nodes - map to canvas-compatible format with unique IDs
    let nodes = nodesToRender.map(n => ({
        id: getNodeId(n),  // Unique ID: name_uuid for CognitiveLevel, name for others
        neo4jId: n.id,
        name: n.name,
        concept_uuid: n.concept_uuid,
        type: n.type,
        layer: n.layer || 'lattice',
        discipline: n.discipline,
        bloom_level: n.bloom_level,
        confidence: n.confidence,
        maturity: n.maturity,
        description: n.description,
        descendantCount: n.descendantCount || 0,
        degree: n.degree || 0,
        importance: n.overallImportance || 0,
        // V3 properties object (confidence_alpha, confidence_beta, evidence_weight, prior_strength, generativity)
        properties: n.properties || {},
        // Legacy property passthrough
        sensitivity: n.properties?.sensitivity ?? n.sensitivity,
        bandwidth: n.properties?.bandwidth ?? n.bandwidth,
        automaticity: n.properties?.automaticity ?? n.automaticity,
        precision: n.properties?.precision ?? n.precision,
        latency: n.properties?.latency ?? n.latency,
        // Preserve OptimizedGraphState properties for later use
        children: n.children,
        parents: n.parents,
        isLeaf: n.isLeaf,
        isCategory: n.isCategory,
        // Preserve metadata for node detail cards
        chunk_ids: n.chunk_ids,
        book_id: n.book_id,
        highlight_id: n.highlight_id
    }));

    // Apply node type filter if active
    if (window.selectedNodeTypes && window.selectedNodeTypes.size > 0) {
        nodes = nodes.filter(n => window.selectedNodeTypes.has(n.type));
        log.info('[KG] Filtered by node types:', nodes.length, 'nodes remaining');
    }

    // Apply topic filter if active
    if (activeFilters.selectedTopic) {
        nodes = this.filterManager.applyTopicFilter(nodes);
    }

    // Apply insight filter if active
    if (activeFilters.selectedInsight) {
        nodes = this.filterManager.applyInsightFilter(nodes);
        if (!nodes) return; // Filter returned null = no matches found
    }

    // Deduplicate nodes by unique ID (not by name - allows multiple "Remember" nodes)
    const seenIds = new Set();
    nodes = nodes.filter(node => {
        if (seenIds.has(node.id)) {
            log.warn('[KG] Removing duplicate node ID:', node.id, node.name);
            return false;
        }
        seenIds.add(node.id);
        return true;
    });

    // Build ID lookup map for link processing
    const nodeIdMap = new Map();
    nodes.forEach(node => {
        nodeIdMap.set(node.id, node);
    });

    // Prepare links - convert name-based relationships to ID-based
    let links = [];
    (graphData.relationships || []).forEach(r => {
        const sourceName = r.source || r.from;
        const targetName = r.target || r.to;

        // Find all nodes with this name
        const sourceNodes = nodesMap[sourceName] || [];
        const targetNodes = nodesMap[targetName] || [];

        // Special handling for CognitiveLevel <-> Concept relationships
        // They should only connect when concept_uuid matches
        const isCognitiveLevelRelationship =
            (sourceNodes.some(n => n.type === 'CognitiveLevel') && targetNodes.some(n => n.type === 'Concept')) ||
            (sourceNodes.some(n => n.type === 'Concept') && targetNodes.some(n => n.type === 'CognitiveLevel'));

        if (isCognitiveLevelRelationship) {
            // Match by concept_uuid
            let matchedLinks = 0;
            sourceNodes.forEach(sourceNode => {
                const sourceId = getNodeId(sourceNode);
                if (!nodeIdMap.has(sourceId)) return;

                targetNodes.forEach(targetNode => {
                    const targetId = getNodeId(targetNode);
                    if (!nodeIdMap.has(targetId)) return;

                    // Only create link if concept_uuid matches
                    if (sourceNode.concept_uuid && targetNode.concept_uuid &&
                        sourceNode.concept_uuid === targetNode.concept_uuid) {
                        links.push({
                            source: sourceId,
                            target: targetId,
                            type: r.relation || r.type || 'COGNITIVE_LEVEL_OF'
                        });
                        matchedLinks++;
                    }
                });
            });

            if (matchedLinks > 0) {
                log.info(`[KG] Matched ${matchedLinks} CognitiveLevel links for ${sourceName} <-> ${targetName}`);
            }
        } else {
            // Normal handling: create links for all combinations (handles duplicate names)
            sourceNodes.forEach(sourceNode => {
                const sourceId = getNodeId(sourceNode);
                if (!nodeIdMap.has(sourceId)) return;

                targetNodes.forEach(targetNode => {
                    const targetId = getNodeId(targetNode);
                    if (!nodeIdMap.has(targetId)) return;

                    links.push({
                        source: sourceId,
                        target: targetId,
                        type: r.relation || r.type || 'RELATED_TO'
                    });
                });
            });
        }
    });

    // Deduplicate links - multiple relationships might create duplicate links
    const linkMap = new Map();
    links.forEach(link => {
        const linkKey = `${link.source}|${link.target}|${link.type}`;
        if (!linkMap.has(linkKey)) {
            linkMap.set(linkKey, link);
        }
    });
    links = Array.from(linkMap.values());

    log.info('[KG] Prepared', nodes.length, 'nodes and', links.length, 'links for Canvas rendering (after deduplication)');

    // Calculate metrics only if OptimizedGraphState wasn't used (i.e., when filters are active)
    if (true) {
        log.info('[KG] Calculating metrics for filtered view...');

        // Calculate descendant counts using BFS to handle cycles and multiple paths correctly
        const calculateDescendants = (nodeId) => {
            const allDescendants = new Set();
            const queue = [nodeId];
            const visited = new Set([nodeId]); // Track visited to avoid infinite loops

            while (queue.length > 0) {
                const currentId = queue.shift();

                // Get all children of current node
                const children = links
                    .filter(link => link.source === currentId)
                    .map(link => link.target);

                children.forEach(childId => {
                    allDescendants.add(childId); // Add to descendants set

                    // Only traverse if not visited (prevents infinite loops in cycles)
                    if (!visited.has(childId)) {
                        visited.add(childId);
                        queue.push(childId);
                    }
                });
            }

            return allDescendants.size;
        };

        nodes.forEach(node => {
            node.descendantCount = calculateDescendants(node.id);
        });

        // Calculate degree (incoming + outgoing connections) using node IDs
        nodes.forEach(node => {
            const incoming = links.filter(link => link.target === node.id).length;
            const outgoing = links.filter(link => link.source === node.id).length;
            node.degree = incoming + outgoing;
        });
    } else {
        log.info('[KG] Using pre-computed metrics from OptimizedGraphState');
    }

    // Calculate top nodes by importance for label visibility
    // Show labels for top ~20 nodes by importance
    const calculateNodeImportance = (node) => {
        const degreeScore = (node.degree || 0) * 2;
        const descendantScore = (node.descendantCount || 0) * 3;
        return degreeScore + descendantScore;
    };

    // Sort nodes by importance and mark top N for label display
    const nodesWithImportance = nodes.map(n => ({
        ...n,
        importance: calculateNodeImportance(n)
    }));

    // For small graphs (<50), show more labels by default; for large graphs, fewer
    const topNodeCount = nodes.length < 50
        ? Math.min(5, Math.ceil(nodes.length * 0.15)) // 15% for small graphs (max 5)
        : Math.min(12, Math.ceil(nodes.length * 0.03)); // 3% for large graphs
    const sortedNodes = [...nodesWithImportance].sort((a, b) => b.importance - a.importance);
    const topNodeNames = new Set(sortedNodes.slice(0, topNodeCount).map(n => n.name));

    log.info(`[KG] Marking top ${topNodeCount} nodes for label visibility:`,
        Array.from(topNodeNames).slice(0, 5).join(', ') + '...');

    // Store top node names globally for label rendering
    window.topNodeNamesForLabels = topNodeNames;
    window.topVisibleNodesForLabels = topNodeNames; // Alias for label rendering

    // LOD disabled for Canvas - performance is good enough without it

    // Use global helper function
    const getNodeRadius = calculateNodeRadius;

    const getNodeOpacity = (node) => {
        if (node.descendantCount > 50) return 0.95;
        if (node.descendantCount > 10) return 0.85;
        if (node.descendantCount > 0) return 0.75;
        return 0.65;
    };

    // Use global helper function
    const getLinkWidth = calculateLinkWidth;

    const truncateLabel = (name, descendantCount) => {
        const baseLength = 15;
        const bonusLength = descendantCount > 0 ? Math.floor(Math.sqrt(descendantCount) * 2) : 0;
        const maxLength = baseLength + bonusLength;
        return name.length > maxLength ? name.substring(0, maxLength) + '...' : name;
    };

    // LOD visibility check removed - Canvas performs well without it

    // Ensure nodes have initial spread positions for small graphs
    // This prevents symmetry collapse when all nodes start at origin
    if (nodes.length < 30) {
        nodes.forEach(node => {
            if (node.x === undefined || node.y === undefined) {
                node.x = (Math.random() - 0.5) * 400;
                node.y = (Math.random() - 0.5) * 400;
            }
        });
    }

    // Clear container
    graphContainer.innerHTML = '';

    // Create force-graph instance with beautiful styling
    const Graph = ForceGraph()(graphContainer)
        .graphData({ nodes, links })
        .width(width)
        .height(height)
        .backgroundColor('#faf8f5') // Soft neutral background

        // Node configuration
        .nodeId('id')
        .nodeLabel(null) // No tooltip - labels are always visible
        .nodeRelSize(4) // Size multiplier (force-graph uses sqrt(nodeVal) * nodeRelSize)
        .nodeVal(node => {
            const radius = getNodeRadius(node);
            // force-graph uses Math.sqrt(nodeVal) * nodeRelSize for actual radius
            // So we need to square our desired radius and divide by nodeRelSize squared
            return Math.pow(radius / 4, 2);
        }) // Dynamic radius based on degree/descendants
        .nodeColor(node => getNodeColor(node.type))
        .nodeCanvasObject((node, ctx, globalScale) => {
            // Check all filters and apply transparency
            let nodeOpacity = 1.0;

            // Check Bloom level filter using pre-computed visibility flag
            // (Pre-computed in UIManager.applyBloomLevelFilter to avoid O(n²m) per-frame)
            if (window.selectedBloomLevels && window.selectedBloomLevels.size > 0) {
                nodeOpacity = node.__bloomVisible ? 1.0 : 0.1;
            }

            // Check source filter (book_id)
            if (activeFilters.selectedSource && nodeOpacity > 0.1) {
                // Node is visible only if it has the selected source's book_id
                // book_id is an array, check if it contains the selected source
                if (node.book_id) {
                    const bookIds = Array.isArray(node.book_id) ? node.book_id : [node.book_id];
                    if (!bookIds.includes(activeFilters.selectedSource.id)) {
                        nodeOpacity = 0.1;
                    }
                }
            }

            // Check topic filter (matches nodes by type or discipline)
            if (activeFilters.selectedTopic && nodeOpacity > 0.1) {
                const topicLabel = activeFilters.selectedTopic.label; // e.g., "Fact", "Insight"
                const topicType = activeFilters.selectedTopic.type || ''; // e.g., "fact", "insight"
                const nodeType = node.type || '';
                const nodeDiscipline = node.discipline || '';

                // Match by node type (pipeline topics) or discipline (legacy topics)
                const matchesType = topicType && nodeType === topicType;
                const matchesDiscipline = nodeDiscipline.includes(topicLabel);
                if (!matchesType && !matchesDiscipline) {
                    nodeOpacity = 0.1;
                }
            }

            // Insight filter uses the highlight system instead of opacity-based filtering
            // so we don't need to check activeFilters.selectedInsight here

            // Check layer filter (shadow vs lattice)
            if (window.selectedLayers && window.selectedLayers.size > 0 && nodeOpacity > 0.1) {
                if (!window.selectedLayers.has(node.layer)) {
                    nodeOpacity = 0.1;
                }
            }

            // Check node type filter (from Options panel checkboxes)
            if (window.selectedNodeTypes && window.selectedNodeTypes.size > 0 && nodeOpacity > 0.1) {
                // If node type filters are active, only show nodes of selected types
                if (!window.selectedNodeTypes.has(node.type)) {
                    nodeOpacity = 0.1;
                }
            }

            // Dim all nodes by default except selected/window.hovered
            // Hover takes precedence over click selection
            if (window.hoveredNode) {
                // Hover is active - check if this node is in the hover set
                // Use node.id since hoverHighlightedNodes contains IDs (important for CognitiveLevel nodes)
                if (!window.hoverHighlightedNodes.has(node.id)) {
                    nodeOpacity *= 0.2; // Dim non-highlighted nodes to 20%
                }
            } else if (window.selectedNode) {
                // No window.hover active, but click selection is active
                if (node.__highlighted === false) {
                    nodeOpacity *= 0.2; // Dim non-highlighted nodes to 20%
                }
            } else {
                // Check if any filters are active
                const hasActiveFilters = !!(
                    activeFilters.selectedSource ||
                    activeFilters.selectedTopic ||
                    activeFilters.selectedInsight ||
                    (window.selectedBloomLevels && window.selectedBloomLevels.size > 0) ||
                    (window.selectedNodeTypes && window.selectedNodeTypes.size > 0)
                );

                // Only apply default dimming if no filters are active
                // When filters are active, the filter opacity (0.1 or 1.0) is already set above
                if (!hasActiveFilters) {
                    nodeOpacity *= 1.0; // Fully opaque nodes (vibeeating.com style)
                }
            }

            // Store computed opacity on node for counting visible nodes
            node.__opacity = nodeOpacity;

            // Save current context state
            ctx.save();
            ctx.globalAlpha = nodeOpacity;

            // Draw the node circle (vibeeating.com style - solid colored circles)
            let radius = getNodeRadius(node);
            const nodeColor = getNodeColor(node.type, node.confidence);

            // Hover expansion - grow by 1.3x when hovered
            if (window.hoveredNode && window.hoverHighlightedNodes && window.hoverHighlightedNodes.has(node.id)) {
                radius = radius * 1.3;
            }

            // Draw filled circle with subtle border (vibeeating.com style)
            ctx.beginPath();
            ctx.arc(node.x, node.y, radius, 0, 2 * Math.PI, false);
            ctx.fillStyle = nodeColor;
            ctx.globalAlpha = nodeOpacity;
            ctx.fill();

            // Subtle darker border for definition
            ctx.strokeStyle = nodeColor;
            ctx.lineWidth = 0.5;
            ctx.globalAlpha = nodeOpacity * 0.3;
            ctx.stroke();

            // Shadow nodes render without dashed ring — size difference is sufficient

            // Highlight ring + glow on hover (visible feedback even for isolated nodes)
            if (window.hoveredNode && window.hoverHighlightedNodes && window.hoverHighlightedNodes.has(node.id)) {
                // Outer glow
                ctx.beginPath();
                ctx.arc(node.x, node.y, radius + 6, 0, 2 * Math.PI, false);
                ctx.fillStyle = nodeColor;
                ctx.globalAlpha = 0.15;
                ctx.fill();
                // Highlight ring
                ctx.beginPath();
                ctx.arc(node.x, node.y, radius + 3, 0, 2 * Math.PI, false);
                ctx.strokeStyle = nodeColor;
                ctx.lineWidth = 2.5;
                ctx.globalAlpha = 0.7;
                ctx.stroke();
            }
            // Highlight ring on click selection
            if (node.__highlighted === true && window.selectedNode && node.id === window.selectedNode.id) {
                ctx.beginPath();
                ctx.arc(node.x, node.y, radius + 3, 0, 2 * Math.PI, false);
                ctx.strokeStyle = nodeColor;
                ctx.lineWidth = 2.5;
                ctx.globalAlpha = 0.7;
                ctx.stroke();
            }

            // Labels shown dynamically on hover/click only (vibeeating.com style)
            // When nothing is hovered/selected, show labels for top nodes only
            const isHoveredOrConnected = window.hoveredNode &&
                (window.hoverHighlightedNodes && window.hoverHighlightedNodes.has(node.id));
            const isHighlighted = node.__highlighted === true;
            const currentZoomForLabel = Graph.zoom ? Graph.zoom() : 1;
            const isTopNode = (nodeOpacity > 0.1) &&
                             window.topVisibleNodesForLabels &&
                             window.topVisibleNodesForLabels.has(node.name) &&
                             currentZoomForLabel > 0.15; // Hide ambient labels when very zoomed out
            const hasActiveInteraction = !!(window.hoveredNode || window.selectedNode);

            const shouldShowLabel = isHoveredOrConnected || isHighlighted ||
                (!hasActiveInteraction && isTopNode);

            if (shouldShowLabel) {
                const label = node.name;

                // Constant screen-size labels: 14/globalScale (vibeeating.com exact formula)
                const globalScale = Graph.zoom ? Graph.zoom() : 1;
                const fontSize = 14 / globalScale;

                ctx.font = `${fontSize}px monospace`;
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillStyle = '#6b7280'; // Medium gray (vibeeating style)
                ctx.globalAlpha = 1.0; // Full opacity for labels

                // Text wrapping for long labels
                const maxWidth = radius * 8; // Max width is 8x the node radius
                const words = label.split(' ');
                const lines = [];
                let currentLine = '';

                // Word-wrap algorithm
                words.forEach(word => {
                    const testLine = currentLine ? currentLine + ' ' + word : word;
                    const metrics = ctx.measureText(testLine);

                    if (metrics.width > maxWidth && currentLine) {
                        lines.push(currentLine);
                        currentLine = word;
                    } else {
                        currentLine = testLine;
                    }
                });
                if (currentLine) {
                    lines.push(currentLine);
                }

                // Limit to 3 lines maximum with ellipsis
                const maxLines = 3;
                if (lines.length > maxLines) {
                    // Truncate to 3 lines
                    lines.splice(maxLines);

                    // Add ellipsis to the last line
                    let lastLine = lines[maxLines - 1];
                    const ellipsis = '...';

                    // Try to fit ellipsis by removing words if needed
                    while (ctx.measureText(lastLine + ellipsis).width > maxWidth && lastLine.includes(' ')) {
                        lastLine = lastLine.substring(0, lastLine.lastIndexOf(' '));
                    }

                    lines[maxLines - 1] = lastLine + ellipsis;
                }

                // Center labels on node (vibeeating style)
                const lineHeight = fontSize * 1.2;
                const totalHeight = lines.length * lineHeight;
                const startY = node.y - (totalHeight / 2) + (lineHeight / 2);

                // Draw each line with text shadow for readability (vibeeating.com style)
                lines.forEach((line, index) => {
                    const lineY = startY + (index * lineHeight);
                    // White text shadow for contrast against ambient dots
                    ctx.strokeStyle = 'rgba(250, 248, 245, 0.95)';
                    ctx.lineWidth = 2.5 / globalScale; // Zoom-independent stroke
                    ctx.globalAlpha = 1.0;
                    ctx.strokeText(line, node.x, lineY);
                    // Dark text
                    ctx.fillStyle = '#6b7280';
                    ctx.globalAlpha = 1.0;
                    ctx.fillText(line, node.x, lineY);
                });
            }

            // Restore context state
            ctx.restore();
        })
        .nodeCanvasObjectMode(() => 'replace') // Replace default node rendering to apply opacity to circles too
        .nodePointerAreaPaint((node, color, ctx) => {
            // Expanded click target - minimum 10px radius (20px diameter)
            const radius = Math.max(getNodeRadius(node), 10);
            ctx.beginPath();
            ctx.arc(node.x, node.y, radius, 0, 2 * Math.PI);
            ctx.fillStyle = color;
            ctx.fill();
        })

        // Link configuration
        .linkSource('source')
        .linkTarget('target')
        .linkColor(link => {
            // Get base color
            const baseColor = getRelationshipColor(link.type);

            // Hide edges when connected nodes are filtered out by graph type
            if (window.selectedNodeTypes && window.selectedNodeTypes.size > 0) {
                const sourceType = link.source?.type || '';
                const targetType = link.target?.type || '';
                if (!window.selectedNodeTypes.has(sourceType) || !window.selectedNodeTypes.has(targetType)) {
                    return 'rgba(0,0,0,0)'; // Fully transparent
                }
            }

            // Hide edges when connected nodes are filtered out by layer
            if (window.selectedLayers && window.selectedLayers.size > 0) {
                const sourceLayer = link.source?.layer || 'lattice';
                const targetLayer = link.target?.layer || 'lattice';
                if (!window.selectedLayers.has(sourceLayer) || !window.selectedLayers.has(targetLayer)) {
                    return 'rgba(0,0,0,0)';
                }
            }

            // Always show edges; highlighted ones are more opaque
            const isHighlighted = link.__highlighted === true;

            if (isHighlighted) {
                return baseColor + 'CC'; // 80% opacity for highlighted
            } else {
                return baseColor + '40'; // 25% opacity baseline (subtle, vibeeating style)
            }
        })
        .linkWidth(0.5) // Thin edges (vibeeating style)
        .linkDirectionalArrowLength(link => {
            // Show arrows only for highlighted links
            // Make arrow size static (independent of zoom) like labels
            if (link.__highlighted !== true) return 0;

            const currentZoom = Graph.zoom ? Graph.zoom() : 1;
            const baseArrowLength = 15; // Base arrow length in pixels
            return baseArrowLength / currentZoom; // Adjust inversely to zoom
        })
        .linkDirectionalArrowRelPos(0.33) // Position arrows at 1/3 point to reduce overlap with reverse arrows
        .linkDirectionalParticles(0) // Disable animated particles
        .linkDirectionalParticleWidth(3) // Larger particles for better visibility
        .linkDirectionalParticleSpeed(0.005) // Slower, more elegant movement
        .linkCanvasObjectMode(() => 'after')
        .linkCanvasObject((link, ctx, globalScale) => {
            // Check Bloom level filter for link opacity using pre-computed visibility
            // (Pre-computed in UIManager.applyBloomLevelFilter to avoid O(m²n) per-frame)
            let linkOpacity = 1.0;
            if (window.selectedBloomLevels && window.selectedBloomLevels.size > 0) {
                const start = link.source;
                const end = link.target;
                const sourceVisible = start?.__bloomVisible;
                const targetVisible = end?.__bloomVisible;

                // If either node is filtered out, make link very transparent
                linkOpacity = (sourceVisible && targetVisible) ? 1.0 : 0.05;
            }

            // Link visibility: always show at baseline, brighter when highlighted
            if (window.hoveredNode) {
                const start = link.source;
                const end = link.target;
                const sourceName = typeof start === 'object' ? start.name : start;
                const targetName = typeof end === 'object' ? end.name : end;
                const linkKey = `${sourceName}-${targetName}`;
                const reverseLinkKey = `${targetName}-${sourceName}`;

                if (!window.hoverHighlightedLinks.has(linkKey) && !window.hoverHighlightedLinks.has(reverseLinkKey)) {
                    linkOpacity *= 0.15; // Dim non-highlighted links
                }
            } else if (window.selectedNode) {
                if (link.__highlighted !== true) {
                    linkOpacity *= 0.15; // Dim non-highlighted links
                }
            } else {
                // No highlighting - show all links at baseline opacity
                linkOpacity *= 0.55;
            }

            // Only show link labels when highlighted AND zoomed in enough
            // Edge labels disappear on zoom out regardless of highlight state (vibeeating behavior)
            const isLinkHighlighted = link.__highlighted === true ||
                (window.hoveredNode && linkOpacity > 0.5);
            if (!isLinkHighlighted || globalScale < 1.2) {
                return; // Skip: not highlighted, or too zoomed out for edge labels
            }

            // Save context and apply opacity
            ctx.save();
            ctx.globalAlpha = linkOpacity;

            // Draw link labels with white halo for readability
            const start = link.source;
            const end = link.target;

            // Format label from UPPER_CASE to Title Case
            const formatLabel = (type) => {
                if (!type) return '';
                return type.split('_')
                    .map(word => word.charAt(0) + word.slice(1).toLowerCase())
                    .join(' ');
            };

            const label = formatLabel(link.type);
            if (!label) {
                ctx.restore();
                return;
            }

            // Calculate midpoint
            const midX = (start.x + end.x) / 2;
            const midY = (start.y + end.y) / 2;

            // Check for bidirectional edges and apply offset
            const hasReverse = links.some(l =>
                l !== link &&
                ((typeof l.source === 'object' ? l.source.name : l.source) === (typeof end === 'object' ? end.name : end)) &&
                ((typeof l.target === 'object' ? l.target.name : l.target) === (typeof start === 'object' ? start.name : start))
            );

            let labelX = midX;
            let labelY = midY;

            if (hasReverse) {
                // Calculate perpendicular offset for bidirectional edges
                const dx = end.x - start.x;
                const dy = end.y - start.y;
                const length = Math.sqrt(dx * dx + dy * dy);

                if (length > 0) {
                    const perpX = -dy / length;
                    const perpY = dx / length;
                    const offset = 15 / globalScale; // Scale offset with zoom

                    labelX = midX + perpX * offset;
                    labelY = midY + perpY * offset;
                }
            }

            // Set font
            const fontSize = 9 / globalScale; // Scale font with zoom
            ctx.font = `${fontSize}px "Work Sans", Sans-Serif`;
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';

            // Measure text to create background rectangle
            const textMetrics = ctx.measureText(label);
            const textWidth = textMetrics.width;
            const textHeight = fontSize;
            const padding = 3 / globalScale; // Padding around text

            // Draw white background with 80% opacity
            ctx.fillStyle = 'rgba(255, 255, 255, 0.8)';
            ctx.fillRect(
                labelX - textWidth / 2 - padding,
                labelY - textHeight / 2 - padding,
                textWidth + padding * 2,
                textHeight + padding * 2
            );

            // Draw white stroke/halo for additional readability
            ctx.strokeStyle = 'rgba(255, 255, 255, 0.95)';
            ctx.lineWidth = 4 / globalScale; // Thicker stroke for better contrast
            ctx.strokeText(label, labelX, labelY);

            // Draw actual label text in dark color for light background
            ctx.fillStyle = '#333333'; // Dark gray text
            ctx.fillText(label, labelX, labelY);

            // Restore context state
            ctx.restore();
        })

        // Interactions
        .onNodeClick(node => {
            try {
                log.info('[KG] Node clicked:', node.name);
                window.lastClickedNode = node.name; // Debug marker

                // Check if node is currently dimmed due to active filters
                const isNodeDimmed = this.filterManager.isNodeDimmedByFilters(node);
                
                if (isNodeDimmed) {
                    log.info('[KG] Node is dimmed by filters - clearing filters first');
                    this.stateManager.resetAllFilters();
                    // Small delay to allow UI to update before applying highlighting
                    setTimeout(() => {
                        this.interactions.applyNodeClickLogic(node);
                    }, 100);
                } else {
                    // Node is visible - apply normal click logic
                    this.interactions.applyNodeClickLogic(node);
                }
            } catch (error) {
                log.error('[KG] Error in node click handler:', error);
                window.lastClickError = error.message;
            }
        })
        .onNodeHover(node => {
            if (window.graphSelectionLocked && window.selectedNode) {
                return;
            }
            // Show connections on window.hover
            graphContainer.style.cursor = node ? 'pointer' : 'default';

            if (node) {
                // Hovering over a node - highlight it and its connections
                window.hoveredNode = node;
                const currentGraphData = Graph.graphData();

                // Apply highlighting using consolidated helper
                const connectedNodes = this.interactions.applyNodeHighlighting(node.id, currentGraphData);

                // Update tracking sets
                window.hoverHighlightedNodes = connectedNodes;
                if (!window.hoverHighlightedLinks) window.hoverHighlightedLinks = new Set();
                window.hoverHighlightedLinks.clear();
                currentGraphData.links.forEach(link => {
                    if (link.__highlighted) {
                        const { sourceName, targetName } = getLinkNodeNames(link);
                        window.hoverHighlightedLinks.add(`${sourceName}-${targetName}`);
                    }
                });

                // Trigger canvas repaint without restarting physics
                Graph.nodeColor(Graph.nodeColor());
            } else {
                // Mouse left - clear window.hover highlighting
                window.hoveredNode = null;
                if (!window.hoverHighlightedNodes) window.hoverHighlightedNodes = new Set();
                window.hoverHighlightedNodes.clear();
                if (!window.hoverHighlightedLinks) window.hoverHighlightedLinks = new Set();
                window.hoverHighlightedLinks.clear();

                const currentGraphData = Graph.graphData();

                // Restore selection if there was one
                if (window.selectedNode) {
                    this.interactions.applyNodeHighlighting(window.selectedNode.id, currentGraphData);
                } else {
                    // Clear all highlighting
                    currentGraphData.links.forEach(link => {
                        link.__highlighted = false;
                    });
                    currentGraphData.nodes.forEach(n => {
                        n.__highlighted = false;
                    });
                }

                // Trigger canvas repaint without restarting physics
                Graph.nodeColor(Graph.nodeColor());
            }
        })
        .onZoom(() => {
            // LOD visibility updates automatically via nodeCanvasObject
        })

        // Enable interactions
        .enableZoomInteraction(true)
        .enablePanInteraction(true)
        .enableNodeDrag(true) // Allow node drag (vibeeating-style)

        // Force simulation settings for smooth, organic movement
        .warmupTicks(150) // More pre-calculation for better initial layout
        .cooldownTime(4000) // Longer stabilization time for elegant settling
        .d3AlphaDecay(0.008) // Even slower decay for gradual, smooth movement
        .d3VelocityDecay(0.25); // Lower velocity decay for fluid, organic motion

    // Generate ambient background dots (vibeeating.com style)
    const ambientDots = [];
    const dotColors = ['#7C9CBF', '#E8956D', '#8FB89A', '#B0A3D4', '#B8C4CE', '#D4A5A5', '#A5C4D4'];
    for (let i = 0; i < 300; i++) {
        ambientDots.push({
            x: (Math.random() - 0.5) * 4000,
            y: (Math.random() - 0.5) * 4000,
            r: 1.5 + Math.random() * 3.5,
            color: dotColors[Math.floor(Math.random() * dotColors.length)],
            opacity: 0.04 + Math.random() * 0.08
        });
    }

    // Draw ambient dots behind everything
    Graph.onRenderFramePre((ctx, globalScale) => {
        ctx.save();
        ambientDots.forEach(dot => {
            ctx.beginPath();
            ctx.arc(dot.x, dot.y, dot.r, 0, 2 * Math.PI);
            ctx.fillStyle = dot.color;
            ctx.globalAlpha = dot.opacity;
            ctx.fill();
        });
        ctx.restore();
    });

    // Store reference for global functions
    window.currentCanvasGraph = Graph;

    // Clear any existing auto-center timeout
    if (window.autoCenterTimeout) {
        clearTimeout(window.autoCenterTimeout);
    }

    // After 2-3 seconds, center on most important node with smooth animation
    window.autoCenterTimeout = setTimeout(() => {
        if (!Graph) return;

        // Don't auto-center if user has already interacted with filters
        if (window.userHasFilteredGraph) {
            log.info('[KG] Skipping auto-center - user has filtered graph');
            return;
        }

        // Get current graph data to find most important node
        const currentGraphData = Graph.graphData();
        if (!currentGraphData.nodes || currentGraphData.nodes.length === 0) return;

        // Find the most important node from the current graph
        const nodesArray = currentGraphData.nodes;

        // Calculate importance for each node
        const nodesWithImportance = nodesArray.map(n => ({
            node: n,
            importance: ((n.degree || 0) * 2) + ((n.descendantCount || 0) * 3)
        }));

        // Sort by importance and get the top node
        nodesWithImportance.sort((a, b) => b.importance - a.importance);
        const mostImportantNode = nodesWithImportance[0]?.node;

        if (!mostImportantNode) {
            log.info('[KG] Cannot center - no most important node found');
            return;
        }

        // Calculate centroid of all nodes for centering
        let centroidX = 0, centroidY = 0;
        nodesArray.forEach(n => { centroidX += (n.x || 0); centroidY += (n.y || 0); });
        centroidX /= nodesArray.length;
        centroidY /= nodesArray.length;

        log.info('[KG] Centering on centroid:', centroidX, centroidY);

        const nodeCount = nodesArray.length;
        let targetZoom;

        if (nodeCount > 500) {
            targetZoom = 0.15;
        } else if (nodeCount > 200) {
            targetZoom = 0.22;
        } else if (nodeCount > 100) {
            targetZoom = 0.30;
        } else if (nodeCount > 50) {
            targetZoom = 0.40;
        } else {
            targetZoom = 0.55; // Small graphs - fit all nodes with room
        }

        log.info('[KG] Applying smart zoom:', targetZoom, 'for', nodeCount, 'nodes');

        // Stop the force simulation to prevent nodes from moving
        // This only stops physics, not user interactions
        if (Graph.d3Force) {
            // Reduce to low residual forces instead of zeroing (preserves organic drag response)
            Graph.d3Force('charge').strength(-50);
            Graph.d3Force('link').strength(0.05);
            // Keep radial force active for cohesion
        }
        log.info('[KG] Force simulation stopped - nodes locked in position');

        // Center on centroid and zoom simultaneously for smooth unified animation
        Graph.centerAt(centroidX, centroidY, 1200);
        Graph.zoom(targetZoom, 1200);

        log.info('[KG] Centering on', mostImportantNode.name, 'and zooming to', targetZoom, 'simultaneously');
        log.info('[KG] Graph animation complete - user can interact (click, zoom, pan)');

    }, 2500); // 2.5 seconds after load

    // Mark container as rendered (for potential future use)
    graphContainer.dataset.hasRendered = 'true';

    // Update budget indicator
    updateBudgetIndicator(nodes.length, graphData.nodes.length);

    // Configure D3 forces after graph creation
    // Link force - control distance between connected nodes based on actual node sizes
    const linkForce = Graph.d3Force('link');
    if (linkForce) {
        linkForce.distance(link => {
            const sourceRadius = getNodeRadius(link.source);
            const targetRadius = getNodeRadius(link.target);
            const radiusSum = sourceRadius + targetRadius;

            if (nodes.length < 50) {
                // Compact layout for small graphs
                return radiusSum * 1.2 + 40;
            }
            return radiusSum * 1.5 + 60;
        });
        linkForce.strength(0.3);
    }

    // Charge force - moderate repulsion for readable layout
    const chargeForce = Graph.d3Force('charge');
    if (chargeForce) {
        chargeForce.strength(nodes.length < 50 ? -200 : -500)
            .distanceMax(nodes.length < 50 ? 500 : 900)
            .theta(0.9);
    }

    // Collision force - prevent node overlap
    const collisionForce = Graph.d3Force('collide');
    if (collisionForce) {
        collisionForce
            .radius(node => getNodeRadius(node) + (nodes.length < 50 ? 20 : 40))
            .strength(0.8)
            .iterations(5);
    }

    // Pull all nodes toward center to prevent disconnected cluster drift (vibeeating style)
    if (typeof d3 !== 'undefined') {
        const radialRadius = nodes.length < 50 ? 200 : 400;
        const radialStrength = nodes.length < 50 ? 0.03 : 0.02;
        Graph.d3Force('radial', d3.forceRadial(radialRadius, 0, 0).strength(radialStrength));
    }

    // No auto-selection - all nodes start fully visible (vibeeating.com style)
    // User clicks a node to highlight its connections

    log.info('[KG] Canvas graph visualization complete!');
}
}
