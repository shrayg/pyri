/**
 * Graph Data Loader Module
 * Handles API integration and data loading
 * VERSION: es6-modules-20251112
 */

// Get logger from global scope (exposed by logger-bundle.js)
const log = window.log;

export class GraphDataLoader {
    constructor(stateManager) {
        this.stateManager = stateManager;
    }

    /**
     * Show loading state
     */
    showLoadingState() {
        const graphContainer = document.getElementById('graph-container');
        if (graphContainer) {
            graphContainer.innerHTML = `
                <div class="text-center py-5">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-3 text-muted">Loading your personal knowledge graph...</p>
                </div>
            `;
        }
    }

    /**
     * Show error state
     */
    showErrorState(message) {
        const graphContainer = document.getElementById('graph-container');
        if (graphContainer) {
            graphContainer.innerHTML = `
                <div class="text-center py-5">
                    <i class="bi bi-exclamation-triangle text-warning" style="font-size: 3rem;"></i>
                    <p class="mt-3 text-muted">${message}</p>
                </div>
            `;
        }
    }

    /**
     * Stream graph data progressively with pagination for better performance
     * @param {Object} filters - Optional filters
     * @param {number} batchSize - Number of nodes per batch
     * @param {Function} renderCallback - Function to call after data loaded
     */
    async loadGraphDataStreaming(filters = {}, batchSize = 1000, renderCallback) {
        try {
            log.info('[KG] Starting streaming load with batch size:', batchSize);
            this.showLoadingState();

            // Get auth token from localStorage
            const authToken = localStorage.getItem('pyri_auth_token') || 'test-jwt-token-for-puppeteer';

            // Reset graph data for fresh load
            const freshData = {
                nodes: [],
                relationships: [],
                topics: [],
                insights: [],
                sources: []
            };

            let cursor = null;
            let hasMore = true;
            let batchCount = 0;

            // Stream data in batches
            while (hasMore) {
                batchCount++;
                log.info(`[KG] Loading batch ${batchCount} (cursor: ${cursor || 'start'})`);

                // Build query parameters
                const queryParams = new URLSearchParams({
                    action: 'get_user_graph',
                    limit: batchSize
                });

                if (cursor) queryParams.append('cursor', cursor);
                if (filters.book_id) queryParams.append('book_id', filters.book_id);
                if (filters.highlight_id) queryParams.append('highlight_id', filters.highlight_id);
                if (filters.writing_id) queryParams.append('writing_id', filters.writing_id);
                if (filters.date_from) queryParams.append('date_from', filters.date_from);
                if (filters.date_to) queryParams.append('date_to', filters.date_to);

                // Fetch batch
                const response = await fetch(`/api/knowledge-graph---query?${queryParams.toString()}`, {
                    headers: {
                        'Authorization': `Bearer ${authToken}`,
                        'Content-Type': 'application/json'
                    }
                });

                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }

                const data = await response.json();

                if (!data.success) {
                    throw new Error(data.message || 'Failed to load graph data');
                }

                const batchData = data.data;

                // Merge batch data
                if (batchData.nodes) freshData.nodes.push(...batchData.nodes);
                if (batchData.relationships) freshData.relationships.push(...batchData.relationships);

                // Topics, insights, sources only in first batch
                if (batchCount === 1) {
                    freshData.topics = batchData.topics || [];
                    freshData.insights = batchData.insights || [];
                    freshData.sources = batchData.sources || [];
                }

                // Check pagination
                const pagination = batchData.pagination || {};
                hasMore = pagination.has_more || false;
                cursor = pagination.next_cursor || null;

                log.info(`[KG] Batch ${batchCount} loaded: ${batchData.nodes?.length || 0} nodes, ${batchData.relationships?.length || 0} relationships`);

                // Small delay between batches
                if (hasMore) {
                    await new Promise(resolve => setTimeout(resolve, 100));
                }
            }

            log.info(`[KG] Streaming complete: ${batchCount} batches, ${freshData.nodes.length} total nodes`);

            // Update state
            this.stateManager.setGraphData(freshData);

            // Store original sources
            if (!filters || Object.keys(filters).length === 0) {
                this.stateManager.originalSources = freshData.sources || [];
            }

            // Call render callback
            if (renderCallback) {
                renderCallback();
            }

        } catch (error) {
            log.error('[KG] Error streaming graph data:', error);
            this.showErrorState(error.message);
        }
    }

    /**
     * Load graph data from API (non-streaming, legacy)
     * @param {Object} filters - Optional filters
     * @param {Function} renderCallback - Function to call after data loaded
     */
    async loadGraphData(filters = {}, renderCallback) {
        try {
            log.info('[KG] Loading graph data with filters:', filters);
            this.showLoadingState();

            const authToken = localStorage.getItem('pyri_auth_token');

            const queryParams = new URLSearchParams({ action: 'get_user_graph' });
            if (filters.book_id) queryParams.append('book_id', filters.book_id);
            if (filters.highlight_id) queryParams.append('highlight_id', filters.highlight_id);
            if (filters.writing_id) queryParams.append('writing_id', filters.writing_id);
            if (filters.date_from) queryParams.append('date_from', filters.date_from);
            if (filters.date_to) queryParams.append('date_to', filters.date_to);

            const response = await fetch(`/api/knowledge-graph---query?${queryParams.toString()}`, {
                headers: {
                    'Authorization': `Bearer ${authToken}`,
                    'Content-Type': 'application/json'
                }
            });

            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }

            const data = await response.json();

            if (data.success) {
                this.stateManager.setGraphData(data.data);

                // Store original sources and calculate connection counts
                if (!filters || Object.keys(filters).length === 0) {
                    this.stateManager.originalSources = data.data.sources || [];
                    this._calculateSourceConnectionCounts(data.data);
                }

                log.info('[KG] Graph data loaded:', {
                    nodes: data.data.nodes?.length || 0,
                    relationships: data.data.relationships?.length || 0,
                    topics: data.data.topics?.length || 0,
                    sources: data.data.sources?.length || 0
                });

                if (renderCallback) {
                    renderCallback();
                }
            } else {
                throw new Error(data.message || 'Failed to load graph data');
            }

        } catch (error) {
            log.error('[KG] Error loading graph data:', error);
            this.showErrorState('Failed to load knowledge graph. Please try again later.');
        }
    }

    /**
     * Calculate connection counts for sources
     * @private
     */
    _calculateSourceConnectionCounts(graphData) {
        this.stateManager.sourceConnectionCounts = {};

        // Create map of chunk_id to book_title
        const chunkToBook = {};
        (graphData.sources || []).forEach(source => {
            if (source.chunk_id && source.book_title) {
                chunkToBook[source.chunk_id] = source.book_title;
            }
        });

        // Count nodes per book
        const bookNodeCounts = {};
        (graphData.nodes || []).forEach(node => {
            if (node.chunk_ids && Array.isArray(node.chunk_ids)) {
                node.chunk_ids.forEach(chunkId => {
                    const bookTitle = chunkToBook[chunkId];
                    if (bookTitle) {
                        if (!bookNodeCounts[bookTitle]) {
                            bookNodeCounts[bookTitle] = new Set();
                        }
                        bookNodeCounts[bookTitle].add(node.id);
                    }
                });
            }
        });

        // Convert Sets to counts
        Object.keys(bookNodeCounts).forEach(bookTitle => {
            this.stateManager.sourceConnectionCounts[bookTitle] = bookNodeCounts[bookTitle].size;
        });
    }
}
