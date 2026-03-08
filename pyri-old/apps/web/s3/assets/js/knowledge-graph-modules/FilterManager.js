/**
 * Filter Manager Module
 * Handles search and filtering operations for topics, insights, sources, and nodes
 * VERSION: es6-modules-20251112
 */

import { escapeHtml } from './Utils.js';
import { getNodeColor, mapNodeTypeToInsightType } from './GraphCalculations.js';

// Get logger from global scope (exposed by logger-bundle.js)
const log = window.log;

export class FilterManager {
    constructor(stateManager) {
        this.stateManager = stateManager;
    }

    /**
     * Get cached DOM element
     */
    getCachedElement(id) {
        if (!this._domCache) this._domCache = {};
        if (!this._domCache[id]) {
            this._domCache[id] = document.getElementById(id);
        }
        return this._domCache[id];
    }

    /**
     * Filter topics list by search query
     */
    filterTopics(query, renderCallback) {
        const topicsList = this.getCachedElement('topics-list');
        const topicsCount = document.getElementById('topics-count');

        if (!topicsList) return;

        const lowerQuery = query.toLowerCase().trim();

        if (!query) {
            // Re-render when search is cleared
            if (renderCallback) renderCallback();
            return;
        }

        const graphData = this.stateManager.getGraphData();

        if (!graphData.topics || graphData.topics.length === 0) {
            topicsList.innerHTML = '<div class="text-center py-4 text-muted">No topics to search</div>';
            if (topicsCount) topicsCount.textContent = '0';
            return;
        }

        // Filter topics by name or type
        const matchingTopics = graphData.topics.filter(topic => {
            if (!topic.name || topic.name.trim() === '') return false;
            const name = (topic.name || '').toLowerCase();
            const type = (topic.type || '').toLowerCase();
            return name.includes(lowerQuery) || type.includes(lowerQuery);
        });

        // Calculate node counts
        const matchesWithNodeCounts = matchingTopics.map(topic => {
            const nodeCount = graphData.nodes.filter(node => {
                const nodeDiscipline = node.discipline || '';
                return nodeDiscipline.includes(topic.name);
            }).length;
            return { ...topic, nodeCount };
        });

        const sortedMatches = matchesWithNodeCounts.sort((a, b) => (b.nodeCount || 0) - (a.nodeCount || 0));

        if (sortedMatches.length === 0) {
            topicsList.innerHTML = `<div class="text-center py-4 text-muted">No results for "${escapeHtml(query)}"</div>`;
            if (topicsCount) topicsCount.textContent = '0';
            return;
        }

        // Update count
        if (topicsCount) {
            topicsCount.textContent = sortedMatches.length;
        }

        // Render matching topics
        const topicsHTML = sortedMatches.map(topic => `
            <div class="topic-item" data-topic="${topic.id}" data-type="${topic.type}">
                <div class="topic-main" onclick="window.KnowledgeGraph.toggleTopic(this)">
                    <div class="topic-dot ${topic.type}"></div>
                    <span class="topic-label">${escapeHtml(topic.name)}</span>
                    <span class="topic-count">${topic.nodeCount || 0}</span>
                </div>
                ${topic.subtopics && topic.subtopics.length > 0 ? `
                    <div class="subtopics">
                        ${topic.subtopics.map(sub => `
                            <div class="subtopic-item" data-id="${sub.id}" onclick="window.KnowledgeGraph.selectSubtopic('${sub.id}')">
                                ${escapeHtml(sub.name)}
                            </div>
                        `).join('')}
                    </div>
                ` : ''}
            </div>
        `).join('');

        topicsList.innerHTML = topicsHTML;
    }

    /**
     * Filter insights list by search query
     * Searches ALL insights in the dataset, not just displayed ones
     */
    filterInsights(query, renderCallback) {
        const insightsList = this.getCachedElement('insights-list');
        const insightsCount = document.getElementById('insights-count');

        if (!insightsList) return;

        const lowerQuery = query.toLowerCase().trim();

        if (!query) {
            // Re-render when search is cleared
            if (renderCallback) renderCallback();
            return;
        }

        const graphData = this.stateManager.getGraphData();

        if (!graphData.nodes || graphData.nodes.length === 0) {
            insightsList.innerHTML = '<div class="text-center py-4 text-muted">No insights to search</div>';
            if (insightsCount) insightsCount.textContent = '0';
            return;
        }

        // Calculate importance for all nodes
        const nodesWithImportance = graphData.nodes.map(node => {
            const degree = (graphData.relationships || []).filter(r => {
                const source = r.source || r.from;
                const target = r.target || r.to;
                return source === node.name || target === node.name;
            }).length;

            const importance = (node.descendantCount || 0) + degree + (node.confidence || 0) * 10;

            return {
                ...node,
                importance: importance
            };
        });

        // Filter nodes by name matching the query
        const matchingNodes = nodesWithImportance.filter(node => {
            if (!node.name || node.name.trim() === '') return false;
            const name = (node.name || '').toLowerCase();
            return name.includes(lowerQuery);
        });

        if (matchingNodes.length === 0) {
            insightsList.innerHTML = `<div class="text-center py-4 text-muted">No results for "${escapeHtml(query)}"</div>`;
            if (insightsCount) insightsCount.textContent = '0';
            return;
        }

        // Sort by importance
        const sortedMatches = matchingNodes.sort((a, b) => b.importance - a.importance);

        // Update count
        if (insightsCount) {
            insightsCount.textContent = sortedMatches.length;
        }

        // Render matching insights
        const insightsHTML = sortedMatches.map((node, index) => {
            const description = node.name;
            const insightType = mapNodeTypeToInsightType(node.type);
            const badgeColor = getNodeColor(node.type);
            const confidence = Math.min(node.importance / 100, 1);

            return `
            <div class="insight-item" data-insight="insight_node_${index}">
                <div class="insight-main" onclick="window.KnowledgeGraph.toggleInsight(this)">
                    <div class="insight-header">
                        <span class="insight-source">${escapeHtml(node.discipline || node.type || 'Unknown')}</span>
                        <span class="insight-timestamp">${Math.round(confidence * 100)}%</span>
                    </div>
                    <div class="insight-title">${escapeHtml(description)}</div>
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

    /**
     * Filter sources list by search query
     */
    filterSources(query) {
        const sourcesList = this.getCachedElement('sources-list');
        if (!sourcesList) return;

        const sourceCards = sourcesList.querySelectorAll('.source-card');
        const lowerQuery = query.toLowerCase();

        if (!query) {
            sourceCards.forEach(card => card.style.display = '');
            return;
        }

        sourceCards.forEach(card => {
            const title = card.querySelector('h6')?.textContent.toLowerCase() || '';
            const author = card.querySelector('.text-muted.small.mb-2')?.textContent.toLowerCase() || '';

            if (title.includes(lowerQuery) || author.includes(lowerQuery)) {
                card.style.display = '';
            } else {
                card.style.display = 'none';
            }
        });
    }

    /**
     * Apply topic filter to nodes array
     */
    applyTopicFilter(nodes) {
        const graphData = this.stateManager.getGraphData();
        const activeFilters = this.stateManager.getActiveFilters();

        const topicLabel = activeFilters.selectedTopic.label.toLowerCase();

        // Filter nodes that match the topic
        const filteredNodes = nodes.filter(n => {
            const matchesType = n.type && n.type.toLowerCase().includes(topicLabel);
            const matchesDiscipline = n.discipline && n.discipline.toLowerCase().includes(topicLabel);
            const matchesName = n.name && n.name.toLowerCase().includes(topicLabel);
            return matchesType || matchesDiscipline || matchesName;
        });

        // Include connected nodes to show context
        const filteredNodeNames = new Set(filteredNodes.map(n => n.name));

        // Find all relationships involving filtered nodes
        const relatedLinks = (graphData.relationships || []).filter(r => {
            const source = r.source || r.from;
            const target = r.target || r.to;
            return filteredNodeNames.has(source) || filteredNodeNames.has(target);
        });

        // Collect all node names in relationships
        const relatedNodeNames = new Set();
        relatedLinks.forEach(r => {
            relatedNodeNames.add(r.source || r.from);
            relatedNodeNames.add(r.target || r.to);
        });

        // Include matched nodes even if they have no relationships
        filteredNodes.forEach(n => relatedNodeNames.add(n.name));

        const result = nodes.filter(n => relatedNodeNames.has(n.name));

        log.info('[KG] Topic filter:', activeFilters.selectedTopic.label);
        log.info('[KG] Filtered nodes:', result.length, 'from:', graphData.nodes.length);

        return result;
    }

    /**
     * Apply insight filter to nodes array
     */
    applyInsightFilter(nodes) {
        const graphData = this.stateManager.getGraphData();
        const activeFilters = this.stateManager.getActiveFilters();

        const insightTitle = activeFilters.selectedInsight.title.toLowerCase();

        // Find nodes matching the insight
        const filteredNodes = nodes.filter(n => {
            const nodeName = n.name ? n.name.toLowerCase() : '';
            // Exact match
            if (nodeName === insightTitle) return true;
            // Partial match
            if (nodeName.includes(insightTitle) || insightTitle.includes(nodeName)) return true;
            return false;
        });

        if (filteredNodes.length === 0) {
            log.warn('[KG] No nodes found for insight:', insightTitle);
            return [];
        }

        // Include connected nodes
        const filteredNodeNames = new Set(filteredNodes.map(n => n.name));

        const relatedLinks = (graphData.relationships || []).filter(r => {
            const source = r.source || r.from;
            const target = r.target || r.to;
            return filteredNodeNames.has(source) || filteredNodeNames.has(target);
        });

        const relatedNodeNames = new Set();
        relatedLinks.forEach(r => {
            relatedNodeNames.add(r.source || r.from);
            relatedNodeNames.add(r.target || r.to);
        });

        filteredNodes.forEach(n => relatedNodeNames.add(n.name));

        const result = nodes.filter(n => relatedNodeNames.has(n.name));

        log.info('[KG] Insight filter:', insightTitle);
        log.info('[KG] Filtered nodes:', result.length);

        return result;
    }

    /**
     * Apply node type filters (from Options panel checkboxes)
     * If nothing is selected, show all nodes
     */
    applyNodeTypeFilters(renderCallback) {
        // Get selected node types from checkboxes
        const checkedTypes = new Set(
            Array.from(document.querySelectorAll('.node-type-filter:checked'))
                .map(cb => cb.value)
        );

        log.info('[KG] Applying node type filters:', Array.from(checkedTypes));

        // If nothing is selected, set to null to show all nodes
        // Otherwise, store the selected types for filtering
        window.selectedNodeTypes = checkedTypes.size > 0 ? checkedTypes : null;

        // Re-render the graph with the filter applied
        if (renderCallback) {
            renderCallback();
        }
    }

    /**
     * Check if node should be dimmed by active filters
     * Note: Insight filters do NOT dim nodes - they only highlight connections
     */
    isNodeDimmedByFilters(node) {
        const activeFilters = this.stateManager.getActiveFilters();
        let nodeOpacity = 1.0;

        // Check Bloom level filter
        if (window.selectedBloomLevels && window.selectedBloomLevels.size > 0) {
            const nodes = window.currentCanvasGraph.graphData().nodes;
            const links = window.currentCanvasGraph.graphData().links;

            const hasSelectedBloomLevel = links.some(link => {
                const sourceId = link.source?.id || link.source;
                const targetId = link.target?.id || link.target;
                const sourceNode = nodes.find(n => n.id === sourceId);
                const targetNode = nodes.find(n => n.id === targetId);

                if (sourceId === node.id && targetNode?.type === 'CognitiveLevel') {
                    return window.selectedBloomLevels.has(targetNode.name);
                }
                if (targetId === node.id && sourceNode?.type === 'CognitiveLevel') {
                    return window.selectedBloomLevels.has(sourceNode.name);
                }
                return false;
            });

            if (node.type === 'CognitiveLevel') {
                nodeOpacity = window.selectedBloomLevels.has(node.name) ? 1.0 : 0.1;
            } else {
                nodeOpacity = hasSelectedBloomLevel ? 1.0 : 0.1;
            }
        }

        // Check source filter (book_id)
        if (activeFilters.selectedSource && nodeOpacity > 0.1) {
            if (node.book_id) {
                const bookIds = Array.isArray(node.book_id) ? node.book_id : [node.book_id];
                if (!bookIds.includes(activeFilters.selectedSource.id)) {
                    nodeOpacity = 0.1;
                }
            }
        }

        // Check topic filter (matches nodes by discipline)
        if (activeFilters.selectedTopic && nodeOpacity > 0.1) {
            const topicLabel = activeFilters.selectedTopic.label;
            const nodeDiscipline = node.discipline || '';
            if (!nodeDiscipline.includes(topicLabel)) {
                nodeOpacity = 0.1;
            }
        }

        // Note: Insight filters are NOT checked here - they use highlighting instead of dimming
        // This allows clicking any node to switch from insight view to that node's connections

        // Node is dimmed if opacity is 0.1 or less
        return nodeOpacity <= 0.1;
    }
}
