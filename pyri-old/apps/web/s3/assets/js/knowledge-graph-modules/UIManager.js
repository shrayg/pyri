/**
 * UI Manager Module
 * VERSION: es6-modules-20251113
 * Handles UI initialization, event handlers, and page setup
 */

import { escapeHtml } from './Utils.js';
import { graphEvents, GRAPH_EVENTS } from './EventEmitter.js';

// Get logger from global scope (exposed by logger-bundle.js)
const log = window.log;

export class UIManager {
    constructor(stateManager, dataLoader, sidebarManager, filterManager, renderer, interactions) {
        this.stateManager = stateManager;
        this.dataLoader = dataLoader;
        this.sidebarManager = sidebarManager;
        this.filterManager = filterManager;
        this.renderer = renderer;
        this.interactions = interactions;
        this._domCache = {};
    }

    getCachedElement(id) {
        if (!this._domCache[id]) {
            this._domCache[id] = document.getElementById(id);
        }
        return this._domCache[id];
    }

    // Main initialization function
    async initializePage() {
        log.info('[KG] Initializing page...');

        // Initialize the interface
        this.initializeInterface();

        // Check for URL parameters (e.g., node_id from book detail page)
        const urlParams = new URLSearchParams(window.location.search);
        const nodeId = urlParams.get('node_id');
        const nodeName = urlParams.get('node_name');

        // Load graph data with streaming for better performance
        await this.dataLoader.loadGraphDataStreaming({}, 1000, () => {
            this.sidebarManager.renderAll();
            this.renderer.renderGraphVisualizationCanvas();
            // Setup node type filter handlers after options are rendered
            this.setupNodeTypeFilterHandlers();
        });

        // If node_id is provided, focus on that node
        if (nodeId) {
            this.interactions.focusOnNode(nodeId, nodeName);
        }
    }

    initializeInterface() {
        this.setupSidebarToggles();
        this.setupTabSwitching();
        this.setupSearchHandlers();
        this.setupGraphControls();
        this.setupChatHandlers();
        this.setupDateFilterHandlers();
        this.setupBloomFilterHandlers();
        this.setupBudgetIndicatorListener();
        this.setupResetHandlers();
        // Note: setupNodeTypeFilterHandlers is called after options are rendered
        // because the checkboxes are dynamically created
    }

    /**
     * Set up listener for budget indicator updates
     * This ensures the indicator is always updated when filters change
     */
    setupBudgetIndicatorListener() {
        // Listen for any filter changes
        graphEvents.on(GRAPH_EVENTS.FILTER_CHANGED, () => {
            if (this.interactions.updateVisibleNodeCount) {
                this.interactions.updateVisibleNodeCount();
            }
        });

        // Also listen for direct visible nodes change events
        graphEvents.on(GRAPH_EVENTS.VISIBLE_NODES_CHANGED, ({ visibleCount, totalCount }) => {
            this.updateBudgetIndicator(visibleCount, totalCount);
        });
    }

    setupSidebarToggles() {
        // Main sidebar toggle button
        const sidebarToggle = document.getElementById('sidebar-toggle');
        const leftPane = document.getElementById('left-pane');

        if (sidebarToggle && leftPane) {
            sidebarToggle.addEventListener('click', function() {
                leftPane.classList.toggle('collapsed');
            });
        }

        // Right pane toggle button
        const rightToggleBtn = document.getElementById('external-right-toggle-btn');
        const rightPane = document.getElementById('right-pane');

        if (rightToggleBtn && rightPane) {
            rightToggleBtn.addEventListener('click', function() {
                rightPane.classList.toggle('collapsed');

                // Update toggle button icon
                const icon = rightToggleBtn.querySelector('i');
                if (icon) {
                    if (rightPane.classList.contains('collapsed')) {
                        // Pane is collapsed, show sidebar inset icon (what will appear when you click)
                        icon.className = 'bi bi-layout-sidebar-inset';
                    } else {
                        // Pane is open, show right arrow to close it
                        icon.className = 'bi bi-chevron-right';
                    }
                }
            });

            // Set initial icon based on collapsed state
            const icon = rightToggleBtn.querySelector('i');
            if (icon && rightPane.classList.contains('collapsed')) {
                icon.className = 'bi bi-layout-sidebar-inset';
            }
        }

        // Right pane close button - closes panel AND deselects node (vibeeating behavior)
        const rightPaneCloseBtn = document.getElementById('right-pane-close-btn');
        if (rightPaneCloseBtn) {
            rightPaneCloseBtn.addEventListener('click', () => {
                const rightPane = document.getElementById('right-pane');
                if (rightPane) {
                    rightPane.classList.add('collapsed');
                }

                // Clear node selection and highlighting (vibeeating: closing panel deselects)
                window.selectedNode = null;
                window.highlightedNodes = new Set();
                window.highlightedLinks = new Set();

                // Clear all node/link highlighting
                if (window.currentCanvasGraph) {
                    const graphData = window.currentCanvasGraph.graphData();
                    graphData.nodes.forEach(n => { n.__highlighted = false; });
                    graphData.links.forEach(l => { l.__highlighted = false; });
                    // Trigger repaint
                    window.currentCanvasGraph.nodeColor(window.currentCanvasGraph.nodeColor());
                }

                // Reset node detail content
                const cardContent = document.getElementById('nodeDetailContent');
                if (cardContent) {
                    cardContent.innerHTML = '<div class="text-center py-4 text-muted"><i class="bi bi-diagram-3 fs-1"></i><p class="mt-3">Select a node to view details</p></div>';
                }
            });
        }

        // Graph type filter checkboxes (Lattice / Shadow Graph)
        // Filters by node.layer field, independent of Node Type filter
        const graphTypeCheckboxes = document.querySelectorAll('.graph-type-filter');
        graphTypeCheckboxes.forEach(checkbox => {
            checkbox.addEventListener('change', () => {
                const selectedLayers = new Set();
                document.querySelectorAll('.graph-type-filter:checked').forEach(cb => {
                    selectedLayers.add(cb.value);
                });

                // If both are checked (or none are checked), show all layers
                // Otherwise, filter by selected layers
                if (selectedLayers.size === 0 || selectedLayers.size === 2) {
                    window.selectedLayers = new Set(); // Empty = show all
                } else {
                    window.selectedLayers = selectedLayers;
                }

                // Trigger graph repaint
                if (window.currentCanvasGraph) {
                    window.currentCanvasGraph.nodeColor(window.currentCanvasGraph.nodeColor());
                }
            });
        });

        // Generic sidebar toggle buttons (data-toggle-sidebar attribute)
        const toggles = document.querySelectorAll('[data-toggle-sidebar]');
        toggles.forEach(toggle => {
            toggle.addEventListener('click', () => {
                const targetId = toggle.getAttribute('data-toggle-sidebar');
                const sidebar = document.getElementById(targetId);
                if (sidebar) {
                    const isVisible = sidebar.style.display !== 'none';
                    sidebar.style.display = isVisible ? 'none' : 'block';
                }
            });
        });
    }

    setupTabSwitching() {
        // Tab switching for pane tabs
        const paneTabs = document.querySelectorAll('.pane-tab');

        paneTabs.forEach(tab => {
            tab.addEventListener('click', function() {
                const targetId = this.getAttribute('data-target');
                const parentPane = this.closest('.left-pane') || this.closest('.right-pane');

                if (!parentPane) return;

                // Remove active class from all tabs in this pane
                const tabsInPane = parentPane.querySelectorAll('.pane-tab');
                tabsInPane.forEach(t => t.classList.remove('active'));

                // Add active class to clicked tab
                this.classList.add('active');

                // Hide all tab content in this pane
                const tabContents = parentPane.querySelectorAll('.tab-content');
                tabContents.forEach(content => content.classList.remove('active'));

                // Show target tab content
                const targetContent = document.getElementById(targetId);
                if (targetContent) {
                    targetContent.classList.add('active');
                }
            });
        });
    }

    setupSearchHandlers() {
        const topicSearch = document.getElementById('topicSearch');
        const insightSearch = document.getElementById('insightsSearch');
        const sourceSearch = document.getElementById('sourcesSearch');
        const graphSearch = document.getElementById('graph-search-input');

        if (topicSearch) {
            topicSearch.addEventListener('input', (e) => {
                this.filterManager.filterTopics(e.target.value, () => this.sidebarManager.renderTopics());
            });
        }

        if (graphSearch && topicSearch) {
            graphSearch.addEventListener('input', (e) => {
                topicSearch.value = e.target.value;
                this.filterManager.filterTopics(e.target.value, () => this.sidebarManager.renderTopics());
            });
        }

        if (insightSearch) {
            insightSearch.addEventListener('input', (e) => {
                this.filterManager.filterInsights(e.target.value, () => this.sidebarManager.renderInsights());
            });
        }

        if (sourceSearch) {
            sourceSearch.addEventListener('input', (e) => {
                this.filterManager.filterSources(e.target.value, () => this.sidebarManager.renderSources());
            });
        }
    }

    setupGraphControls() {
        const rearrangeBtn = document.getElementById('graph-rearrange-btn');
        const randomBtn = document.getElementById('graph-random-btn');
        const lockBtn = document.getElementById('graph-lock-btn');
        const groupBtn = document.getElementById('graph-group-btn');
        const copyLinkBtn = document.getElementById('graph-copy-link-btn');

        if (rearrangeBtn) {
            rearrangeBtn.addEventListener('click', () => {
                if (window.currentCanvasGraph && window.currentCanvasGraph.d3ReheatSimulation) {
                    window.currentCanvasGraph.d3ReheatSimulation();
                }
            });
        }

        if (randomBtn) {
            randomBtn.addEventListener('click', () => {
                if (!window.currentCanvasGraph) return;
                const data = window.currentCanvasGraph.graphData();
                const nodes = data?.nodes || [];
                if (!nodes.length) return;
                const node = nodes[Math.floor(Math.random() * nodes.length)];
                if (node) {
                    this.interactions.applyNodeClickLogic(node);
                    this.interactions.centerAndZoomToNode(node, 0.35, 800);
                }
            });
        }

        if (lockBtn) {
            lockBtn.addEventListener('click', () => {
                window.graphSelectionLocked = !window.graphSelectionLocked;
                const icon = lockBtn.querySelector('i');
                if (icon) {
                    icon.className = window.graphSelectionLocked ? 'bi bi-lock' : 'bi bi-unlock';
                }
            });
        }

        if (groupBtn) {
            groupBtn.addEventListener('click', () => {
                if (!window.currentCanvasGraph || typeof d3 === 'undefined') return;
                const graph = window.currentCanvasGraph;
                window.graphGroupingEnabled = !window.graphGroupingEnabled;
                if (window.graphGroupingEnabled) {
                    graph.d3Force('radial', d3.forceRadial(250, 0, 0).strength(0.08));
                } else {
                    graph.d3Force('radial', null);
                }
            });
        }

        if (copyLinkBtn) {
            copyLinkBtn.addEventListener('click', async () => {
                const baseUrl = `${window.location.origin}/knowledge-graph`;
                const node = window.selectedNode;
                const url = node ? `${baseUrl}?node_id=${encodeURIComponent(node.neo4jId || node.id)}&node_name=${encodeURIComponent(node.name)}` : baseUrl;
                try {
                    await navigator.clipboard.writeText(url);
                } catch (error) {
                    log.warn('[KG] Clipboard write failed:', error);
                }
            });
        }
    }

    setupChatHandlers() {
        const chatInput = document.getElementById('chat-input');
        const sendButton = document.getElementById('chat-send-btn');

        if (chatInput) {
            chatInput.addEventListener('keypress', (e) => {
                if (e.key === 'Enter' && !e.shiftKey) {
                    e.preventDefault();
                    this.chatManager.sendChatMessage();
                }
            });
        }

        if (sendButton) {
            sendButton.addEventListener('click', () => {
                this.chatManager.sendChatMessage();
            });
        }
    }

    setupDateFilterHandlers() {
        const dateFrom = document.getElementById('date-from');
        const dateTo = document.getElementById('date-to');
        const applyButton = document.getElementById('apply-date-filter');
        const clearButton = document.getElementById('clear-date-filter');

        if (applyButton) {
            applyButton.addEventListener('click', async () => {
                const from = dateFrom?.value || null;
                const to = dateTo?.value || null;

                // Build filters object with date range
                const filters = {};
                if (from) filters.date_from = from;
                if (to) filters.date_to = to;

                // Clear other active filters (topics, sources, insights)
                this.stateManager.resetAllFilters();

                // Reload graph with date filter
                await this.dataLoader.loadGraphDataStreaming(filters, 1000, () => {
                    this.sidebarManager.renderAll();
                    this.renderer.renderGraphVisualizationCanvas();
                    this.setupNodeTypeFilterHandlers();
                });

                log.info('[KG] Date filter applied:', filters);
            });
        }

        if (clearButton) {
            clearButton.addEventListener('click', async () => {
                // Clear date inputs
                if (dateFrom) dateFrom.value = '';
                if (dateTo) dateTo.value = '';

                // Reload graph without date filter
                await this.dataLoader.loadGraphDataStreaming({}, 1000, () => {
                    this.sidebarManager.renderAll();
                    this.renderer.renderGraphVisualizationCanvas();
                    this.setupNodeTypeFilterHandlers();
                });

                log.info('[KG] Date filter cleared');
            });
        }
    }

    setupBloomFilterHandlers() {
        const bloomCheckboxes = document.querySelectorAll('.bloom-filter');
        const selectAllBtn = document.getElementById('bloom-select-all');
        const selectNoneBtn = document.getElementById('bloom-select-none');

        // Store timeout ID to prevent memory leaks from rapid filter changes
        let updateTimeoutId = null;

        // Helper function to apply bloom filter
        const applyBloomLevelFilter = () => {
            const selectedLevels = Array.from(document.querySelectorAll('.bloom-filter:checked'))
                .map(cb => cb.value);

            log.info('[KG] Applying Bloom filter:', selectedLevels);

            // Store selected Bloom levels globally for canvas rendering
            // If no levels selected, set to null (no filter)
            // If some levels selected, create a Set
            window.selectedBloomLevels = selectedLevels.length > 0 ? new Set(selectedLevels) : null;

            // Pre-compute bloom visibility for all nodes ONCE (instead of per-frame)
            // This fixes the O(n²m) per-frame performance issue
            if (window.currentCanvasGraph) {
                const currentData = window.currentCanvasGraph.graphData();
                const nodes = currentData.nodes || [];
                const links = currentData.links || [];

                if (window.selectedBloomLevels && window.selectedBloomLevels.size > 0) {
                    // Build a lookup map of node connections to CognitiveLevel nodes
                    const nodeIdToNode = new Map(nodes.map(n => [n.id, n]));
                    const nodeBloomConnections = new Map(); // nodeId -> Set of connected bloom levels

                    // Single pass through links to build connection map
                    for (const link of links) {
                        const sourceId = link.source?.id || link.source;
                        const targetId = link.target?.id || link.target;
                        const sourceNode = nodeIdToNode.get(sourceId);
                        const targetNode = nodeIdToNode.get(targetId);

                        if (targetNode?.type === 'CognitiveLevel') {
                            if (!nodeBloomConnections.has(sourceId)) {
                                nodeBloomConnections.set(sourceId, new Set());
                            }
                            nodeBloomConnections.get(sourceId).add(targetNode.name);
                        }
                        if (sourceNode?.type === 'CognitiveLevel') {
                            if (!nodeBloomConnections.has(targetId)) {
                                nodeBloomConnections.set(targetId, new Set());
                            }
                            nodeBloomConnections.get(targetId).add(sourceNode.name);
                        }
                    }

                    // Pre-compute visibility flag for each node
                    for (const node of nodes) {
                        if (node.type === 'CognitiveLevel') {
                            node.__bloomVisible = window.selectedBloomLevels.has(node.name);
                        } else {
                            const connectedLevels = nodeBloomConnections.get(node.id);
                            if (connectedLevels) {
                                node.__bloomVisible = [...connectedLevels].some(
                                    level => window.selectedBloomLevels.has(level)
                                );
                            } else {
                                node.__bloomVisible = false;
                            }
                        }
                    }
                } else {
                    // No bloom filter - all nodes visible
                    for (const node of nodes) {
                        node.__bloomVisible = true;
                    }
                }

                // Trigger canvas repaint without restarting physics
                window.currentCanvasGraph.nodeColor(window.currentCanvasGraph.nodeColor());

                // Clear any pending update to prevent memory leak
                if (updateTimeoutId !== null) {
                    clearTimeout(updateTimeoutId);
                }

                // Wait for canvas to finish rendering before counting nodes
                const interactions = this.interactions; // Capture reference
                updateTimeoutId = setTimeout(() => {
                    if (interactions && interactions.updateVisibleNodeCount) {
                        interactions.updateVisibleNodeCount();
                    }
                    updateTimeoutId = null;
                }, 100);
            }

            // Emit filter changed event
            graphEvents.emit(GRAPH_EVENTS.BLOOM_FILTER_CHANGED, {
                selectedLevels: window.selectedBloomLevels
            });
            graphEvents.emit(GRAPH_EVENTS.FILTER_CHANGED);
        };

        // Apply bloom filter when any checkbox changes
        bloomCheckboxes.forEach(checkbox => {
            checkbox.addEventListener('change', () => {
                applyBloomLevelFilter();
            });
        });

        // Select all button
        if (selectAllBtn) {
            selectAllBtn.addEventListener('click', () => {
                bloomCheckboxes.forEach(cb => cb.checked = true);
                applyBloomLevelFilter();
            });
        }

        // Select none / clear button
        if (selectNoneBtn) {
            selectNoneBtn.addEventListener('click', () => {
                bloomCheckboxes.forEach(cb => cb.checked = false);
                applyBloomLevelFilter();
            });
        }
    }

    setupNodeTypeFilterHandlers() {
        const typeCheckboxes = document.querySelectorAll('.node-type-filter');
        typeCheckboxes.forEach(checkbox => {
            checkbox.addEventListener('change', () => {
                this.filterManager.applyNodeTypeFilters(() => {
                    this.renderer.renderGraphVisualizationCanvas();

                    // Wait for canvas to finish rendering before counting nodes
                    const interactions = this.interactions;
                    setTimeout(() => {
                        if (interactions && interactions.updateVisibleNodeCount) {
                            interactions.updateVisibleNodeCount();
                        }
                    }, 100);

                    // Emit filter changed event
                    graphEvents.emit(GRAPH_EVENTS.NODE_TYPE_FILTER_CHANGED);
                    graphEvents.emit(GRAPH_EVENTS.FILTER_CHANGED);
                });
            });
        });
    }

    updateBudgetIndicator(visibleCount, totalCount) {
        const indicator = document.getElementById('graph-budget-indicator');
        const visibleSpan = document.getElementById('visible-nodes-count');
        const totalSpan = document.getElementById('total-nodes-count');

        if (!indicator || !visibleSpan || !totalSpan) return;

        // Update counts
        visibleSpan.textContent = visibleCount;
        totalSpan.textContent = totalCount;

        // Show indicator
        indicator.style.display = 'block';
    }

    /**
     * Set up handlers for PKG reset functionality
     */
    setupResetHandlers() {
        const resetButton = document.getElementById('reset-pkg-button');
        const confirmationInput = document.getElementById('reset-confirmation-input');
        const confirmButton = document.getElementById('confirm-reset-button');
        const errorMessage = document.getElementById('reset-confirmation-error');

        if (!resetButton || !confirmationInput || !confirmButton) {
            log.warn('[KG] Reset PKG elements not found');
            return;
        }

        // Show modal when reset button is clicked
        resetButton.addEventListener('click', () => {
            // Reset modal state
            confirmationInput.value = '';
            confirmButton.disabled = true;
            errorMessage.style.display = 'none';

            // Show modal using Bootstrap
            const modal = new bootstrap.Modal(document.getElementById('resetPkgModal'));
            modal.show();
        });

        // Enable confirm button only when correct phrase is typed
        confirmationInput.addEventListener('input', (e) => {
            const requiredPhrase = 'DELETE MY KNOWLEDGE GRAPH';
            const typedValue = e.target.value.trim();

            if (typedValue === requiredPhrase) {
                confirmButton.disabled = false;
                errorMessage.style.display = 'none';
            } else {
                confirmButton.disabled = true;
            }
        });

        // Handle confirm deletion
        confirmButton.addEventListener('click', async () => {
            const requiredPhrase = 'DELETE MY KNOWLEDGE GRAPH';
            const typedValue = confirmationInput.value.trim();

            if (typedValue !== requiredPhrase) {
                errorMessage.style.display = 'block';
                return;
            }

            // Disable button and show loading state
            confirmButton.disabled = true;
            confirmButton.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Deleting...';

            try {
                // Call the reset API endpoint using PyriAPIClient
                const apiClient = new PyriAPIClient.KnowledgeGraphApi(PyriAPIClient.ApiClient.instance);

                // Call DELETE endpoint with action parameter
                const result = await apiClient.knowledgeGraphResetDelete('reset_pkg');

                if (result.success) {
                    // Close modal
                    const modal = bootstrap.Modal.getInstance(document.getElementById('resetPkgModal'));
                    modal.hide();

                    // Show success toast notification
                    this.showSuccessToast('Knowledge graph has been reset successfully');

                    // Clear local state
                    this.stateManager.clearAllData();

                    // Reload the page after a short delay
                    setTimeout(() => {
                        window.location.reload();
                    }, 1500);
                } else {
                    throw new Error(result.message || 'Failed to reset knowledge graph');
                }
            } catch (error) {
                log.error('[KG] Error resetting PKG:', error);

                // Show error message
                errorMessage.textContent = 'Error: ' + (error.message || 'Failed to reset knowledge graph');
                errorMessage.style.display = 'block';

                // Reset button state
                confirmButton.disabled = false;
                confirmButton.innerHTML = '<i class="bi bi-trash3 me-1"></i> Delete Everything';

                // Show error toast
                this.showErrorToast(error.message || 'Failed to reset knowledge graph');
            }
        });
    }

    /**
     * Show success toast notification
     */
    showSuccessToast(message) {
        const toastHtml = `
            <div class="toast align-items-center text-white bg-success border-0" role="alert" aria-live="assertive" aria-atomic="true" style="position: fixed; top: 20px; right: 20px; z-index: 9999;">
                <div class="d-flex">
                    <div class="toast-body">
                        <i class="bi bi-check-circle me-2"></i>${escapeHtml(message)}
                    </div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
                </div>
            </div>
        `;

        const toastContainer = document.createElement('div');
        toastContainer.innerHTML = toastHtml;
        document.body.appendChild(toastContainer);

        const toastElement = toastContainer.querySelector('.toast');
        const toast = new bootstrap.Toast(toastElement, { delay: 3000 });
        toast.show();

        toastElement.addEventListener('hidden.bs.toast', () => {
            toastContainer.remove();
        });
    }

    /**
     * Show error toast notification
     */
    showErrorToast(message) {
        const toastHtml = `
            <div class="toast align-items-center text-white bg-danger border-0" role="alert" aria-live="assertive" aria-atomic="true" style="position: fixed; top: 20px; right: 20px; z-index: 9999;">
                <div class="d-flex">
                    <div class="toast-body">
                        <i class="bi bi-exclamation-triangle me-2"></i>${escapeHtml(message)}
                    </div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
                </div>
            </div>
        `;

        const toastContainer = document.createElement('div');
        toastContainer.innerHTML = toastHtml;
        document.body.appendChild(toastContainer);

        const toastElement = toastContainer.querySelector('.toast');
        const toast = new bootstrap.Toast(toastElement, { delay: 5000 });
        toast.show();

        toastElement.addEventListener('hidden.bs.toast', () => {
            toastContainer.remove();
        });
    }

    showLoadingState() {
        // Loading spinners are already in the HTML
        log.info('[KG] Showing loading state');
    }

    showErrorState(message) {
        const containers = [
            'topics-list',
            'insights-list',
            'sources-list',
            'graph-container'
        ];

        containers.forEach(id => {
            const container = document.getElementById(id);
            if (container) {
                container.innerHTML = `
                    <div class="text-center py-4 text-danger">
                        <i class="bi bi-exclamation-triangle" style="font-size: 2rem;"></i>
                        <p class="mt-2">${escapeHtml(message)}</p>
                    </div>
                `;
            }
        });
    }
}
