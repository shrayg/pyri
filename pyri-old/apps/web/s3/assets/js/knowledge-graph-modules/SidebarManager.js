/**
 * Sidebar Manager Module - Complete Implementation
 * VERSION: es6-modules-20251112
 */

import { escapeHtml, capitalize, formatDate } from './Utils.js';
import { getNodeColor, mapNodeTypeToInsightType, calculateNodeImportance, deduplicateNodesByName } from './GraphCalculations.js';
import { graphEvents, GRAPH_EVENTS } from './EventEmitter.js';
import { NODE_TYPE_COLORS, TYPE_DISPLAY_NAMES, RELATIONSHIP_COLORS } from './constants.js';

// Get logger from global scope (exposed by logger-bundle.js)
const log = window.log;

export class SidebarManager {
    constructor(stateManager, filterManager, interactions, nodeDetailManager) {
        this.stateManager = stateManager;
        this.filterManager = filterManager;
        this.interactions = interactions;
        this.nodeDetailManager = nodeDetailManager;
        this._domCache = {};
    }

    getCachedElement(id) {
        if (!this._domCache[id]) {
            this._domCache[id] = document.getElementById(id);
        }
        return this._domCache[id];
    }

    renderAll() {
        this.renderTopics();
        this.renderInsights();
        this.renderSources();
        this.renderOptions();
    }

    /**
     * Get relationships for a given node (up to 3)
     * @param {Object} node - The node to find relationships for
     * @returns {Array} Array of relationship objects
     */
    getNodeRelationships(node) {
        const graphData = this.stateManager.getGraphData();
        const relationships = graphData.relationships || [];
        return relationships.filter(rel => {
            const source = rel.source || rel.from;
            const target = rel.target || rel.to;
            return source === node.name || target === node.name ||
                   source === node.id || target === node.id;
        }).slice(0, 3); // Limit to 3 relationships
    }

    renderTopics() {
        const graphData = this.stateManager.getGraphData();
        const topicsList = this.getCachedElement('topics-list');
        const topicsCount = document.getElementById('topics-count');

        if (!topicsList) return;

        if (!graphData.topics || graphData.topics.length === 0) {
            topicsList.innerHTML = '<div class="text-center py-4 text-muted">No topics found</div>';
            if (topicsCount) topicsCount.textContent = '0';
            return;
        }

        const topicsWithNodeCounts = graphData.topics.map(topic => {
            const latticeCount = topic.count || graphData.nodes.filter(node => {
                if (node.layer === 'shadow') return false;
                const nodeType = node.type || '';
                const nodeDiscipline = node.discipline || '';
                return nodeType === topic.type || nodeDiscipline.includes(topic.name);
            }).length;
            const shadowCount = topic.shadow_count || graphData.nodes.filter(node => {
                if (node.layer !== 'shadow') return false;
                const nodeType = node.type || '';
                return nodeType === topic.type;
            }).length;
            return { ...topic, latticeCount, shadowCount, nodeCount: latticeCount + shadowCount };
        });

        const sortedTopics = topicsWithNodeCounts
            .filter(topic => topic.name && topic.name.trim() !== '')
            .sort((a, b) => (b.nodeCount || 0) - (a.nodeCount || 0))
            .slice(0, 50);

        if (topicsCount) topicsCount.textContent = sortedTopics.length;

        const topicsHTML = sortedTopics.map(topic => {
            const displayName = TYPE_DISPLAY_NAMES[topic.type] || topic.name || topic.type;
            const dotColor = NODE_TYPE_COLORS[topic.type] || NODE_TYPE_COLORS.DEFAULT;
            const countLabel = topic.shadowCount > 0
                ? `${topic.latticeCount} + ${topic.shadowCount}`
                : `${topic.latticeCount}`;
            return `
            <div class="topic-item" data-topic="${topic.id}" data-type="${topic.type}">
                <div class="topic-main" onclick="window.KnowledgeGraph.toggleTopic(this)">
                    <span class="topic-dot" style="background-color: ${dotColor};" aria-label="${displayName} indicator"></span>
                    <span class="topic-label">${escapeHtml(displayName)}</span>
                    <span class="topic-count" title="${topic.latticeCount} lattice + ${topic.shadowCount} shadow">${countLabel}</span>
                </div>
            </div>
            `;
        }).join('');

        topicsList.innerHTML = topicsHTML;
    }

    renderInsights() {
        const graphData = this.stateManager.getGraphData();
        const insightsList = this.getCachedElement('insights-list');
        const insightsCount = document.getElementById('insights-count');

        if (!insightsList) return;

        let insightsToDisplay = [];

        if (graphData.nodes && graphData.nodes.length > 0) {
            const nodesWithImportance = graphData.nodes.map(node =>
                calculateNodeImportance(node, graphData.relationships || [])
            );

            const uniqueNodesWithTypes = deduplicateNodesByName(nodesWithImportance);

            const top50Nodes = uniqueNodesWithTypes
                .sort((a, b) => b.importance - a.importance)
                .slice(0, 50);

            insightsToDisplay = top50Nodes.map((node, index) => ({
                id: 'insight_node_' + index,
                description: node.name,
                confidence: Math.min(node.importance / 100, 1),
                source: node.discipline || node.type,
                type: 'factual',
                node: node,
                allTypes: node.allTypes
            }));
        }

        if (insightsToDisplay.length === 0) {
            insightsList.innerHTML = '<div class="text-center py-4 text-muted">No insights yet</div>';
            if (insightsCount) insightsCount.textContent = '0';
            return;
        }

        if (insightsCount) insightsCount.textContent = insightsToDisplay.length;

        const insightsHTML = insightsToDisplay.map(insight => {
            const description = insight.description || '';
            const matchingNode = insight.node;
            const insightType = mapNodeTypeToInsightType(matchingNode.type);
            const badgeColor = getNodeColor(matchingNode.type);

            // Get relationships for badges
            const relationships = this.getNodeRelationships(matchingNode);
            const relationshipBadges = relationships.map(rel => {
                const relType = rel.relation || rel.type || 'RELATED_TO';
                const relColor = RELATIONSHIP_COLORS[relType] || RELATIONSHIP_COLORS.DEFAULT;
                const isPositive = ['SUPPORTS', 'ENABLES', 'ENHANCES', 'CELEBRATES'].includes(relType);
                const isNegative = ['OPPOSES', 'CONFLICTS_WITH', 'CRITIQUES'].includes(relType);
                const badgeClass = isPositive ? 'badge-positive' : isNegative ? 'badge-negative' : 'badge-neutral';
                return `<span class="relationship-badge ${badgeClass}">${relType.replace(/_/g, ' ')}</span>`;
            }).join('');

            return `
            <div class="insight-item" data-insight="${insight.id}" role="listitem">
                <div class="insight-main" onclick="window.KnowledgeGraph.toggleInsight(this)">
                    <div class="insight-header">
                        <span class="insight-source">${escapeHtml(insight.source || 'Unknown')}</span>
                        <span class="insight-timestamp">${insight.confidence ? Math.round(insight.confidence * 100) + '%' : ''}</span>
                    </div>
                    <div class="insight-title">${escapeHtml(description)}</div>
                    ${relationshipBadges ? `<div class="insight-relationships">${relationshipBadges}</div>` : ''}
                    <div class="insight-meta">
                        <span class="insight-type ${insightType}" style="background-color: ${badgeColor};">${escapeHtml(insightType)}</span>
                        <i class="bi bi-chevron-right expand-toggle"></i>
                    </div>
                </div>
            </div>
            `;
        }).join('');

        insightsList.innerHTML = insightsHTML;
    }

    async renderSources() {
        const sourcesList = this.getCachedElement('sources-list');
        const sourcesCount = document.getElementById('sources-count');
        if (!sourcesList) return;

        // Check if sources were provided by the API (new behavior)
        const graphData = this.stateManager.getGraphData();
        if (graphData.sources && graphData.sources.length > 0) {
            if (sourcesCount) sourcesCount.textContent = graphData.sources.length;
            this.renderSourcesList(graphData.sources);
            return;
        }

        // Fallback: check cached original sources
        if (this.stateManager.originalSources.length > 0) {
            if (sourcesCount) sourcesCount.textContent = this.stateManager.originalSources.length;
            this.renderSourcesList(this.stateManager.originalSources);
            return;
        }

        // Fallback: extract book IDs from nodes
        const bookIds = new Set();

        if (graphData.nodes && graphData.nodes.length > 0) {
            graphData.nodes.forEach(node => {
                if (node.book_id) {
                    const nodeBookIds = Array.isArray(node.book_id) ? node.book_id : [node.book_id];
                    nodeBookIds.forEach(bookId => bookIds.add(bookId));
                }
            });
        }

        if (bookIds.size === 0) {
            sourcesList.innerHTML = '<div class="text-center py-4 text-muted">No sources found. Start reading to build your knowledge graph!</div>';
            if (sourcesCount) sourcesCount.textContent = '0';
            return;
        }

        sourcesList.innerHTML = '<div class="text-center py-4"><div class="spinner-border text-primary"></div></div>';

        const authToken = localStorage.getItem('pyri_auth_token');
        const books = [];

        for (const bookId of bookIds) {
            try {
                const response = await fetch(`/api/_book-info?action=get&id=${bookId}`, {
                    headers: { 'Authorization': `Bearer ${authToken}` }
                });
                if (response.ok) {
                    const result = await response.json();
                    if (result.success && result.data) {
                        books.push({
                            book_id: bookId,
                            title: result.data.title,
                            author: result.data.author
                        });
                    }
                }
            } catch (error) {
                log.error(`[KG] Error fetching book info:`, error);
            }
        }

        this.stateManager.originalSources = books;
        if (sourcesCount) sourcesCount.textContent = books.length;
        this.renderSourcesList(books);
    }

    renderSourcesList(sources) {
        const sourcesList = this.getCachedElement('sources-list');
        const activeFilters = this.stateManager.getActiveFilters();

        if (!sourcesList) return;

        if (!sources || sources.length === 0) {
            sourcesList.innerHTML = '<div class="text-center py-4 text-muted">No sources found. Start reading to build your knowledge graph!</div>';
            return;
        }

        const sourcesHTML = sources.map(source => {
            const isSelected = activeFilters.selectedSource && activeFilters.selectedSource.id === source.book_id;
            const title = escapeHtml(source.title || source.book_title || 'Unknown Title');
            const connectionCount = source.connection_count || 0;
            return `
                <div class="source-item${isSelected ? ' selected' : ''}" data-book-id="${source.book_id}" role="listitem"
                     onclick="window.KnowledgeGraph.selectSource(${source.book_id}, '${title.replace(/'/g, "\\'")}')">
                    <div class="source-title">${title}</div>
                    <div class="source-author">${escapeHtml(source.author || 'Unknown Author')}</div>
                    <div class="source-meta">
                        <span class="source-connections">${connectionCount} connections</span>
                    </div>
                </div>
            `;
        }).join('');

        sourcesList.innerHTML = sourcesHTML;
    }

    renderOptions(onComplete) {
        const graphData = this.stateManager.getGraphData();
        const optionsContainer = document.getElementById('topic-type-filters');
        if (!optionsContainer) return;

        const nodeTypes = [...new Set(graphData.nodes.map(n => n.type).filter(t => t))];
        nodeTypes.sort();

        const checkboxesHTML = nodeTypes.map(type => `
            <div class="col-6">
                <div class="form-check">
                    <input class="form-check-input node-type-filter" type="checkbox" id="filter-${type}" value="${type}" checked>
                    <label class="form-check-label" for="filter-${type}">${capitalize(type)}</label>
                </div>
            </div>
        `).join('');

        optionsContainer.innerHTML = checkboxesHTML;

        // Call callback after rendering (to allow event handlers to be attached)
        if (onComplete) {
            onComplete();
        }
    }

    toggleTopic(element) {
        const topicItem = element.closest('.topic-item');
        const topicId = topicItem.getAttribute('data-topic');
        const topicLabel = topicItem.querySelector('.topic-label').textContent;
        const activeFilters = this.stateManager.getActiveFilters();

        // Check if this topic is already selected (active filter)
        const isCurrentlySelected = topicItem.classList.contains('selected');

        if (isCurrentlySelected) {
            // Deselect - clear filter and show all nodes
            topicItem.classList.remove('selected');
            this.stateManager.clearTopicFilter();
            log.info('[KG] Cleared topic filter - showing all nodes');

            // Emit filter changed event
            graphEvents.emit(GRAPH_EVENTS.TOPIC_FILTER_CHANGED);
            graphEvents.emit(GRAPH_EVENTS.FILTER_CHANGED);

            // Re-render graph without filter
            if (window.currentCanvasGraph) {
                const graphData = this.stateManager.getGraphData();
                const renderer = window.KnowledgeGraph.modules.renderer;
                if (renderer) {
                    renderer.renderGraphVisualizationCanvas();

                    // Wait for rendering then update count
                    setTimeout(() => {
                        if (this.interactions.updateVisibleNodeCount) {
                            this.interactions.updateVisibleNodeCount();
                        }
                    }, 100);
                }
            }
        } else {
            // Select this topic
            // Remove selection from all other topics
            document.querySelectorAll('.topic-item').forEach(item => {
                item.classList.remove('selected');
            });

            // Clear insight and source filters if active
            if (activeFilters.selectedInsight) {
                document.querySelectorAll('.insight-item').forEach(item => {
                    item.classList.remove('selected');
                });
                this.stateManager.clearInsightFilter();
            }

            if (activeFilters.selectedSource) {
                document.querySelectorAll('.source-card').forEach(card => {
                    card.classList.remove('selected');
                });
                this.stateManager.clearSourceFilter();
            }

            // Mark this topic as selected
            topicItem.classList.add('selected');
            const topicType = topicItem.getAttribute('data-type') || '';
            this.stateManager.setTopicFilter(topicId, topicLabel, topicType);
            log.info('[KG] Filtering by topic:', topicLabel, 'type:', topicType);

            // Emit filter changed event
            graphEvents.emit(GRAPH_EVENTS.TOPIC_FILTER_CHANGED);
            graphEvents.emit(GRAPH_EVENTS.FILTER_CHANGED);

            // Re-render graph with filter
            if (window.currentCanvasGraph) {
                const renderer = window.KnowledgeGraph.modules.renderer;
                if (renderer) {
                    renderer.renderGraphVisualizationCanvas();

                    // Wait for rendering then update count
                    setTimeout(() => {
                        if (this.interactions.updateVisibleNodeCount) {
                            this.interactions.updateVisibleNodeCount();
                        }
                    }, 100);
                }
            }
        }

        // Always toggle expansion state
        topicItem.classList.toggle('expanded');
    }

    toggleInsight(element) {
        const insightItem = element.closest('.insight-item');
        const insightId = insightItem.getAttribute('data-insight');
        const insightTitle = insightItem.querySelector('.insight-title').textContent;
        const activeFilters = this.stateManager.getActiveFilters();

        // Check if this insight is already selected (active filter)
        const isCurrentlySelected = insightItem.classList.contains('selected');

        if (isCurrentlySelected) {
            // Deselect - clear filter and show all nodes
            insightItem.classList.remove('selected');
            this.stateManager.clearInsightFilter();
            log.info('[KG] Cleared insight filter - showing all nodes');

            // Update visible node count
            if (this.interactions.updateVisibleNodeCount) {
                this.interactions.updateVisibleNodeCount();
            }
        } else {
            // Select this insight
            // Remove selection from all other insights
            document.querySelectorAll('.insight-item').forEach(item => {
                item.classList.remove('selected');
            });

            // Clear topic and source filters if active
            if (activeFilters.selectedTopic) {
                document.querySelectorAll('.topic-item').forEach(item => {
                    item.classList.remove('selected');
                });
                this.stateManager.clearTopicFilter();
            }

            if (activeFilters.selectedSource) {
                document.querySelectorAll('.source-card').forEach(card => {
                    card.classList.remove('selected');
                });
                this.stateManager.clearSourceFilter();
            }

            // Mark this insight as selected
            insightItem.classList.add('selected');
            this.stateManager.setInsightFilter(insightId, insightTitle);
            log.info('[KG] Centering on insight node:', insightTitle);

            // After rendering, zoom to the insight node
            setTimeout(() => {
                if (window.currentCanvasGraph) {
                    const currentGraphData = window.currentCanvasGraph.graphData();
                    const insightTitleLower = insightTitle.toLowerCase();

                    // Try to get the insight preview (type) for more accurate matching
                    const insightPreview = insightItem.querySelector('.insight-preview')?.textContent || '';
                    const insightType = insightPreview.split(' ')[0]; // Extract type like "Concept", "Theme", etc.

                    // Find node matching the insight title - prefer exact matches with type
                    let matchingNode = currentGraphData.nodes.find(n => {
                        const nodeName = n.name ? n.name.toLowerCase() : '';
                        const nodeType = n.type ? n.type.toLowerCase() : '';

                        // Exact match on name and type
                        if (nodeName === insightTitleLower && nodeType === insightType.toLowerCase()) {
                            return true;
                        }
                        return false;
                    });

                    // If no exact match with type, try exact name match only
                    if (!matchingNode) {
                        matchingNode = currentGraphData.nodes.find(n => {
                            const nodeName = n.name ? n.name.toLowerCase() : '';
                            return nodeName === insightTitleLower;
                        });
                    }

                    if (matchingNode) {
                        log.info('[KG] Zooming to insight node:', matchingNode.name);

                        // Set as selected node and highlight
                        this.interactions.highlightAndSelectNode(matchingNode, currentGraphData);

                        // Center and zoom to node
                        this.interactions.centerAndZoomToNode(matchingNode);

                        // Show node detail card
                        if (this.nodeDetailManager) {
                            this.nodeDetailManager.showNodeDetailModal(matchingNode);
                        }
                    } else {
                        log.info('[KG] No exact node match found for insight:', insightTitle);
                    }
                }
            }, 600); // Wait for graph to render

            // Update visible node count
            if (this.interactions.updateVisibleNodeCount) {
                this.interactions.updateVisibleNodeCount();
            }
        }

        // Close all other insights
        document.querySelectorAll('.insight-item').forEach(item => {
            if (item !== insightItem) {
                item.classList.remove('expanded');
            }
        });

        // Always toggle expansion state
        insightItem.classList.toggle('expanded');
    }

    selectTypeVariant(element, nodeName, nodeType) {
        log.info('[KG] Selecting type variant:', nodeName, nodeType);
    }

    async selectSubtopic(subtopicId) {
        log.info('[KG] Selecting subtopic:', subtopicId);
    }

    async selectSource(bookId, bookTitle) {
        log.info('[KG] Selecting source:', bookId, bookTitle);
        const activeFilters = this.stateManager.getActiveFilters();

        // Check if this source is already selected
        const isCurrentlySelected = activeFilters.selectedSource && activeFilters.selectedSource.id === bookId;

        if (isCurrentlySelected) {
            // Deselect - clear filter and show all nodes
            document.querySelectorAll('.source-card').forEach(card => {
                card.classList.remove('selected');
            });
            this.stateManager.clearSourceFilter();
            log.info('[KG] Cleared source filter - showing all nodes');

            // Emit filter changed event
            graphEvents.emit(GRAPH_EVENTS.SOURCE_FILTER_CHANGED);
            graphEvents.emit(GRAPH_EVENTS.FILTER_CHANGED);

            // Re-render graph without filter
            if (window.currentCanvasGraph) {
                const renderer = window.KnowledgeGraph.modules.renderer;
                if (renderer) {
                    renderer.renderGraphVisualizationCanvas();

                    // Wait for rendering then update count
                    setTimeout(() => {
                        if (this.interactions.updateVisibleNodeCount) {
                            this.interactions.updateVisibleNodeCount();
                        }
                    }, 100);
                }
            }
        } else {
            // Select this source
            // Remove selection from all other sources
            document.querySelectorAll('.source-card').forEach(card => {
                card.classList.remove('selected');
            });

            // Clear topic and insight filters if active
            if (activeFilters.selectedTopic) {
                document.querySelectorAll('.topic-item').forEach(item => {
                    item.classList.remove('selected');
                });
                this.stateManager.clearTopicFilter();
            }

            if (activeFilters.selectedInsight) {
                document.querySelectorAll('.insight-item').forEach(item => {
                    item.classList.remove('selected');
                });
                this.stateManager.clearInsightFilter();
            }

            // Mark this source as selected
            this.stateManager.setSourceFilter(bookId, bookTitle);
            log.info('[KG] Filtering by source:', bookTitle);

            // Emit filter changed event
            graphEvents.emit(GRAPH_EVENTS.SOURCE_FILTER_CHANGED);
            graphEvents.emit(GRAPH_EVENTS.FILTER_CHANGED);

            // Re-render graph with filter
            if (window.currentCanvasGraph) {
                const renderer = window.KnowledgeGraph.modules.renderer;
                if (renderer) {
                    renderer.renderGraphVisualizationCanvas();

                    // Wait for rendering then update count
                    setTimeout(() => {
                        if (this.interactions.updateVisibleNodeCount) {
                            this.interactions.updateVisibleNodeCount();
                        }
                    }, 100);
                }
            }
        }
    }
}
