/**
 * WritingWorkspaceToolbar.js - Toolbar Module for Writing Workspace
 * 
 * Handles toolbar functionality including panel toggles, tabs,
 * and other UI interactions.
 * 
 * Dependencies: EventBus.js, StateManager.js
 */

class WritingWorkspaceToolbar {
    constructor(eventBus, stateManager) {
        this.eventBus = eventBus;
        this.stateManager = stateManager;
        this.initialized = false;
        this.toggleElements = new Map();
        this.tabElements = new Map();
        this.isUpdatingState = false;
        
        this.init();
    }
    
    /**
     * Initialize the toolbar module
     */
    async init() {
        try {
            log.info('[WritingWorkspaceToolbar] Initializing toolbar...');
            
            // Initialize panel toggles
            this.initializePanelToggles();
            
            // Initialize tabs
            this.initializeTabs();

            // Initialize toolbar action buttons (undo/redo/delete/history)
            this.initializeActionButtons();
            
            // Set up event listeners
            this.setupEventListeners();
            
            this.initialized = true;
            
            log.info('[WritingWorkspaceToolbar] Toolbar initialized successfully');
            
        } catch (error) {
            log.error('[WritingWorkspaceToolbar] Failed to initialize toolbar:', error);
            throw error;
        }
    }
    
    /**
     * Initialize panel toggle functionality
     */
    initializePanelToggles() {
        const leftToggle = document.getElementById('sidebar-toggle');
        const rightToggle = document.getElementById('external-right-toggle-btn');
        const leftPanel = document.getElementById('left-pane');
        const rightPanel = document.getElementById('right-pane');
        
        if (!leftToggle) {
            log.warn('[WritingWorkspaceToolbar] Left toggle button not found');
        }
        if (!rightToggle) {
            log.warn('[WritingWorkspaceToolbar] Right toggle button not found');
        }
        if (!leftPanel) {
            log.warn('[WritingWorkspaceToolbar] Left panel not found');
        }
        if (!rightPanel) {
            log.warn('[WritingWorkspaceToolbar] Right panel not found');
        }
        
        if (!rightToggle || !rightPanel) {
            log.warn('[WritingWorkspaceToolbar] Right panel elements not found, only initializing left panel');
        }
        
        // Store elements for reference (only if they exist)
        if (leftToggle && leftPanel) {
            this.toggleElements.set('left', {
                toggle: leftToggle,
                panel: leftPanel
            });
            
            // Left panel toggle
            leftToggle.addEventListener('click', () => {
                this.togglePanel('left');
            });
        }
        
        if (rightToggle && rightPanel) {
            this.toggleElements.set('right', {
                toggle: rightToggle,
                panel: rightPanel
            });
            
            // Right panel toggle
            rightToggle.addEventListener('click', () => {
                this.togglePanel('right');
            });
        }
        
        log.info('[WritingWorkspaceToolbar] Panel toggles initialized');
    }
    
    /**
     * Initialize tab functionality
     */
    initializeTabs() {
        const tabElements = document.querySelectorAll('.pane-tab');
        
        tabElements.forEach(tab => {
            const tabName = tab.getAttribute('data-target');
            const panelContainer = tab.closest('.left-pane, .right-pane');
            
            if (tabName && panelContainer) {
                // Store tab reference
                this.tabElements.set(tabName, {
                    tab: tab,
                    panel: panelContainer
                });
                
                // Add click handler
                tab.addEventListener('click', () => {
                    this.switchTab(tabName, panelContainer);
                });
            }
        });
        
        log.info('[WritingWorkspaceToolbar] Tabs initialized');
    }

    /**
     * Initialize toolbar action buttons (undo, redo, delete with confirm, history)
     */
    initializeActionButtons() {
        const undoBtn = document.getElementById('undo-btn');
        const redoBtn = document.getElementById('redo-btn');
        const deleteBtn = document.getElementById('delete-btn');
        const historyBtn = document.getElementById('history-btn');
        const modalEl = document.getElementById('deleteConfirmModal');
        const historyModalEl = document.getElementById('versionHistoryModal');
        let bsModal = null;
        let historyModal = null;
        
        if (typeof bootstrap !== 'undefined' && modalEl) {
            try {
                bsModal = new bootstrap.Modal(modalEl);
            } catch (e) {
                log.warn('[WritingWorkspaceToolbar] Failed to initialize Bootstrap modal:', e);
            }
        }
        
        if (typeof bootstrap !== 'undefined' && historyModalEl) {
            try {
                historyModal = new bootstrap.Modal(historyModalEl);
            } catch (e) {
                log.warn('[WritingWorkspaceToolbar] Failed to initialize History modal:', e);
            }
        }
        
        if (undoBtn) {
            undoBtn.addEventListener('click', () => {
                try {
                    this.eventBus.emit('editor:undo');
                } catch (e) {
                    log.warn('[WritingWorkspaceToolbar] Undo failed:', e);
                }
            });
        }
        
        if (redoBtn) {
            redoBtn.addEventListener('click', () => {
                try {
                    this.eventBus.emit('editor:redo');
                } catch (e) {
                    log.warn('[WritingWorkspaceToolbar] Redo failed:', e);
                }
            });
        }
        
        if (deleteBtn) {
            deleteBtn.addEventListener('click', () => {
                if (bsModal) {
                    bsModal.show();
                } else {
                    // Fallback confirmation if Bootstrap modal not available
                    const confirmed = window.confirm('Delete document? This action cannot be undone.');
                    if (confirmed) this.confirmDelete();
                }
            });
            
            const confirmBtn = document.getElementById('confirm-delete-btn');
            if (confirmBtn) {
                confirmBtn.addEventListener('click', () => {
                    this.confirmDelete();
                    if (bsModal) bsModal.hide();
                });
            }
        }
        
        if (historyBtn) {
            historyBtn.addEventListener('click', () => {
                if (historyModal) {
                    this.showVersionHistory();
                    historyModal.show();
                } else {
                    log.warn('[WritingWorkspaceToolbar] History modal not available');
                }
            });
        }
    }
    
    /**
     * Emit delete confirmed events
     */
    confirmDelete() {
        try {
            this.eventBus.emit('document:delete_confirmed', {});
            document.dispatchEvent(new CustomEvent('pyri:document-delete-confirmed'));
        } catch (e) {
            log.warn('[WritingWorkspaceToolbar] Delete confirm emit failed:', e);
        }
    }
    
    /**
     * Set up event listeners
     */
    setupEventListeners() {
        // Listen for keyboard shortcuts
        document.addEventListener('keydown', (e) => {
            this.handleKeyboardShortcuts(e);
        });
        
        // Listen for state changes
        this.stateManager.watch('ui.layout.left_panel_collapsed', (collapsed) => {
            this.updateToggleState('left', collapsed);
        });
        
        this.stateManager.watch('ui.layout.right_panel_collapsed', (collapsed) => {
            this.updateToggleState('right', collapsed);
        });
    }
    
    /**
     * Toggle panel visibility
     */
    togglePanel(side) {
        if (this.isUpdatingState) return; // Prevent recursive calls
        
        const elements = this.toggleElements.get(side);
        if (!elements) return;
        
        const { toggle, panel } = elements;
        
        this.isUpdatingState = true;
        
        try {
            // Handle left panel toggle with button repositioning (like reading interface)
            if (side === 'left') {
                const centerPane = document.querySelector('.center-pane');
                const leftPaneNav = document.querySelector('.left-pane-nav');
                const appHeader = document.querySelector('.app-header');
                
                if (!centerPane || !leftPaneNav || !appHeader) {
                    log.error('[WritingWorkspaceToolbar] Required elements not found for left panel toggle');
                    return;
                }
                
                // Toggle the collapsed state
                panel.classList.toggle('collapsed');
                centerPane.classList.toggle('collapsed');
                toggle.classList.toggle('collapsed');
                
                // Toggle with-left-pane class for layout management and body class for button positioning
                if (panel.classList.contains('collapsed')) {
                    centerPane.classList.remove('with-left-pane');
                    document.body.classList.add('left-pane-collapsed');
                } else {
                    centerPane.classList.add('with-left-pane');
                    document.body.classList.remove('left-pane-collapsed');
                }
                
                // Update the button icon based on collapsed state
                const icon = toggle.querySelector('i');
                if (icon) {
                    if (panel.classList.contains('collapsed')) {
                        icon.className = 'bi bi-chevron-right';
                        toggle.setAttribute('aria-label', 'Open Sidebar');
                    } else {
                        icon.className = 'bi bi-chevron-left';
                        toggle.setAttribute('aria-label', 'Close Sidebar');
                    }
                }
            } else if (side === 'right') {
                // Handle right panel toggle
                const centerPane = document.querySelector('.center-pane');
                
                if (!centerPane) {
                    log.error('[WritingWorkspaceToolbar] Center pane not found for right panel toggle');
                    return;
                }
                
                panel.classList.toggle('collapsed');
                
                // Update center pane class for layout management
                if (panel.classList.contains('collapsed')) {
                    document.body.classList.remove('right-pane-open');
                    centerPane.classList.remove('with-right-pane');
                } else {
                    document.body.classList.add('right-pane-open');
                    centerPane.classList.add('with-right-pane');
                }
                
                // Update toggle button icon
                const icon = toggle.querySelector('i');
                if (icon) {
                    if (panel.classList.contains('collapsed')) {
                        icon.className = 'bi bi-layout-sidebar-inset';
                        toggle.setAttribute('aria-label', 'Open Right Sidebar');
                    } else {
                        icon.className = 'bi bi-chevron-right';
                        toggle.setAttribute('aria-label', 'Close Right Sidebar');
                    }
                }
            }
            
            // Update state
            const stateKey = `ui.layout.${side}_panel_collapsed`;
            this.stateManager.setState(stateKey, panel.classList.contains('collapsed'), { _internal: true });
            
            // Emit event
            this.eventBus.emit('ui:panel:toggled', {
                side: side,
                collapsed: panel.classList.contains('collapsed'),
                timestamp: new Date()
            });
            
            log.info(`[WritingWorkspaceToolbar] ${side} panel ${panel.classList.contains('collapsed') ? 'collapsed' : 'expanded'}`);
        } finally {
            this.isUpdatingState = false;
        }
    }
    
    /**
     * Switch tab
     */
    switchTab(tabName, panelContainer) {
        if (!panelContainer) return;
        
        // Remove active class from all tabs in this panel
        panelContainer.querySelectorAll('.pane-tab').forEach(t => {
            t.classList.remove('active');
        });
        
        panelContainer.querySelectorAll('.tab-content').forEach(p => {
            p.classList.remove('active');
        });
        
        // Add active class to clicked tab and corresponding pane
        const clickedTab = panelContainer.querySelector(`[data-target="${tabName}"]`);
        const targetPane = panelContainer.querySelector(`#${tabName}`);
        
        if (clickedTab && targetPane) {
            clickedTab.classList.add('active');
            targetPane.classList.add('active');
            
            // Emit event
            this.eventBus.emit('ui:tab:switched', {
                tabName: tabName,
                panel: panelContainer.classList.contains('left-pane') ? 'left' : 'right',
                timestamp: new Date()
            });
            
            log.info(`[WritingWorkspaceToolbar] Switched to tab: ${tabName}`);
        }
    }
    
    /**
     * Update toggle state based on state changes
     */
    updateToggleState(side, collapsed) {
        if (this.isUpdatingState) return; // Prevent recursive calls
        
        const elements = this.toggleElements.get(side);
        if (!elements) return;
        
        const { toggle, panel } = elements;
        const icon = toggle.querySelector('i');
        
        if (side === 'left') {
            const centerPane = document.querySelector('.center-pane');
            const leftPaneNav = document.querySelector('.left-pane-nav');
            const appHeader = document.querySelector('.app-header');
            
            if (!centerPane || !leftPaneNav || !appHeader) return;
            
            if (collapsed) {
                panel.classList.add('collapsed');
                centerPane.classList.remove('with-left-pane');
                centerPane.classList.add('collapsed');
                toggle.classList.add('collapsed');
                document.body.classList.add('left-pane-collapsed');
                if (icon) {
                    icon.className = 'bi bi-chevron-right';
                }
                toggle.setAttribute('aria-label', 'Open Sidebar');
            } else {
                panel.classList.remove('collapsed');
                centerPane.classList.add('with-left-pane');
                centerPane.classList.remove('collapsed');
                toggle.classList.remove('collapsed');
                document.body.classList.remove('left-pane-collapsed');
                if (icon) {
                    icon.className = 'bi bi-chevron-left';
                }
                toggle.setAttribute('aria-label', 'Close Sidebar');
            }
        } else if (side === 'right') {
            const centerPane = document.querySelector('.center-pane');
            
            if (!centerPane) return;
            
            if (collapsed) {
                panel.classList.add('collapsed');
                document.body.classList.remove('right-pane-open');
                centerPane.classList.remove('with-right-pane');
                if (icon) {
                    icon.className = 'bi bi-layout-sidebar-inset';
                }
                toggle.setAttribute('aria-label', 'Open Right Sidebar');
            } else {
                panel.classList.remove('collapsed');
                document.body.classList.add('right-pane-open');
                centerPane.classList.add('with-right-pane');
                if (icon) {
                    icon.className = 'bi bi-chevron-right';
                }
                toggle.setAttribute('aria-label', 'Close Right Sidebar');
            }
        }
    }
    
    /**
     * Handle keyboard shortcuts
     */
    handleKeyboardShortcuts(e) {
        // Ctrl/Cmd + [ - Toggle left panel
        if ((e.ctrlKey || e.metaKey) && e.key === '[') {
            e.preventDefault();
            this.togglePanel('left');
        }
        
        // Ctrl/Cmd + ] - Toggle right panel
        if ((e.ctrlKey || e.metaKey) && e.key === ']') {
            e.preventDefault();
            this.togglePanel('right');
        }
        
        // Ctrl/Cmd + 1 - Switch to outline tab
        if ((e.ctrlKey || e.metaKey) && e.key === '1') {
            e.preventDefault();
            const leftPanel = document.querySelector('.left-pane');
            if (leftPanel) {
                this.switchTab('outline-tab', leftPanel);
            }
        }
        
        // Ctrl/Cmd + 2 - Switch to citations tab
        if ((e.ctrlKey || e.metaKey) && e.key === '2') {
            e.preventDefault();
            const leftPanel = document.querySelector('.left-pane');
            if (leftPanel) {
                this.switchTab('citations-tab', leftPanel);
            }
        }
    }
    
    /**
     * Collapse panel
     */
    collapsePanel(side) {
        const elements = this.toggleElements.get(side);
        if (!elements) return;
        
        const { panel } = elements;
        if (!panel.classList.contains('collapsed')) {
            this.togglePanel(side);
        }
    }
    
    /**
     * Expand panel
     */
    expandPanel(side) {
        const elements = this.toggleElements.get(side);
        if (!elements) return;
        
        const { panel } = elements;
        if (panel.classList.contains('collapsed')) {
            this.togglePanel(side);
        }
    }
    
    /**
     * Get panel state
     */
    getPanelState(side) {
        const elements = this.toggleElements.get(side);
        if (!elements) return null;
        
        return {
            collapsed: elements.panel.classList.contains('collapsed'),
            visible: !elements.panel.classList.contains('collapsed')
        };
    }
    
    /**
     * Get active tab for panel
     */
    getActiveTab(panelSide) {
        const panelClass = panelSide === 'left' ? '.left-pane' : '.right-pane';
        const panel = document.querySelector(panelClass);
        
        if (panel) {
            const activeTab = panel.querySelector('.pane-tab.active');
            if (activeTab) {
                return activeTab.getAttribute('data-target');
            }
        }
        
        return null;
    }
    
    /**
     * Show version history modal
     */
    async showVersionHistory() {
        try {
            // Get current project ID from multiple possible sources
            let currentProjectId = this.stateManager.getState('project.id');
            
            // Try alternative sources if not in state
            if (!currentProjectId) {
                // Check URL parameters
                const urlParams = new URLSearchParams(window.location.search);
                currentProjectId = urlParams.get('project_id') || urlParams.get('project') || urlParams.get('id');
            }
            
            // Check if the controller has the project ID
            if (!currentProjectId && window.writingWorkspace && window.writingWorkspace.currentProjectId) {
                currentProjectId = window.writingWorkspace.currentProjectId;
            }
            
            if (!currentProjectId) {
                alert('Please save your document first to enable version history.\n\nVersion history is available after your first save.');
                return;
            }
            
            // Initialize version history functionality
            this.initializeVersionHistoryModal(parseInt(currentProjectId));
            
            // Load version history
            await this.loadVersionHistory(parseInt(currentProjectId));
            
        } catch (error) {
            log.error('[WritingWorkspaceToolbar] Error showing version history:', error);
            alert('Error loading version history: ' + error.message);
        }
    }
    
    /**
     * Initialize version history modal functionality
     */
    initializeVersionHistoryModal(projectId) {
        this.currentProjectId = projectId;
        this.selectedVersionId = null;
        
        // Initialize API client for version history
        if (!this.writingWorkspaceApi) {
            this.writingWorkspaceApi = new window.PyriAPIClient.WritingWorkspaceApi();
        }
        
        // Set up modal event listeners only once
        if (!this.versionHistoryInitialized) {
            const createVersionBtn = document.getElementById('create-version-btn');
            const restoreVersionBtn = document.getElementById('restore-version-btn');
            
            if (createVersionBtn) {
                createVersionBtn.addEventListener('click', () => {
                    this.createManualVersion();
                });
            }
            
            if (restoreVersionBtn) {
                restoreVersionBtn.addEventListener('click', () => {
                    this.restoreVersion();
                });
            }
            
            this.versionHistoryInitialized = true;
        }
    }
    
    /**
     * Load version history from API
     */
    async loadVersionHistory(projectId) {
        try {
            const versionList = document.getElementById('version-list');
            if (!versionList) return;
            
            // Show loading state
            versionList.innerHTML = `
                <div class="text-center py-4">
                    <div class="loading-spinner me-2"></div>
                    Loading versions...
                </div>
            `;
            
            // Use generated API client
            const data = await this.writingWorkspaceApi.writingWorkspaceHistoryGet(projectId, null, 50, 0);
            
            if (data.success && data.data) {
                this.renderVersionList(data.data);
            } else {
                throw new Error(data.error || 'Failed to load versions');
            }
            
        } catch (error) {
            log.error('[WritingWorkspaceToolbar] Error loading version history:', error);
            const versionList = document.getElementById('version-list');
            if (versionList) {
                versionList.innerHTML = `
                    <div class="text-center py-4 text-danger">
                        <i class="bi bi-exclamation-triangle fs-1"></i>
                        <p>Error loading versions</p>
                        <small>${error.message}</small>
                    </div>
                `;
            }
        }
    }
    
    /**
     * Render version list
     */
    renderVersionList(versions) {
        const versionList = document.getElementById('version-list');
        if (!versionList) return;
        
        if (versions.length === 0) {
            versionList.innerHTML = `
                <div class="text-center py-4 text-muted">
                    <i class="bi bi-clock-history fs-1"></i>
                    <p>No versions yet</p>
                    <small>Versions will be created automatically as you write.<br>You can also create a manual version using the "Save Current" button above.</small>
                </div>
            `;
            return;
        }
        
        let html = '';
        versions.forEach(version => {
            const date = new Date(version.created_at);
            const timeAgo = this.getTimeAgo(date);
            
            html += `
                <div class="version-item" data-version-id="${version.id}">
                    <div class="version-meta">
                        <span class="version-number">Version ${version.version_number}</span>
                        <span class="version-date">${timeAgo}</span>
                    </div>
                    <div class="version-info">
                        <span>${version.word_count} words</span>
                        <span class="version-type-badge version-type-${version.version_type}">${version.version_type}</span>
                    </div>
                    ${version.version_comment ? `<div class="version-comment">${version.version_comment}</div>` : ''}
                </div>
            `;
        });
        
        versionList.innerHTML = html;
        
        // Add click handlers for version items
        versionList.querySelectorAll('.version-item').forEach(item => {
            item.addEventListener('click', () => {
                this.selectVersion(item.dataset.versionId);
            });
        });
    }
    
    /**
     * Select a version and load preview
     */
    async selectVersion(versionId) {
        try {
            // Update selected state in UI
            document.querySelectorAll('.version-item').forEach(item => {
                item.classList.remove('active');
            });
            
            const selectedItem = document.querySelector(`[data-version-id="${versionId}"]`);
            if (selectedItem) {
                selectedItem.classList.add('active');
            }
            
            this.selectedVersionId = versionId;
            
            // Enable restore button
            const restoreBtn = document.getElementById('restore-version-btn');
            if (restoreBtn) {
                restoreBtn.disabled = false;
            }
            
            // Load version details
            await this.loadVersionPreview(versionId);
            
        } catch (error) {
            log.error('[WritingWorkspaceToolbar] Error selecting version:', error);
        }
    }
    
    /**
     * Load version preview
     */
    async loadVersionPreview(versionId) {
        try {
            const preview = document.getElementById('version-preview');
            if (!preview) return;
            
            // Show loading state
            preview.innerHTML = `
                <div class="text-center py-4">
                    <div class="loading-spinner me-2"></div>
                    Loading preview...
                </div>
            `;
            
            // Use generated API client to get specific version
            const data = await this.writingWorkspaceApi.writingWorkspaceHistoryGet(this.currentProjectId, versionId);
            
            if (data.success && data.data) {
                this.renderVersionPreview(data.data);
            } else {
                throw new Error(data.error || 'Failed to load version');
            }
            
        } catch (error) {
            log.error('[WritingWorkspaceToolbar] Error loading version preview:', error);
            const preview = document.getElementById('version-preview');
            if (preview) {
                preview.innerHTML = `
                    <div class="text-center py-4 text-danger">
                        <p>Error loading preview</p>
                        <small>${error.message}</small>
                    </div>
                `;
            }
        }
    }
    
    /**
     * Render version preview
     */
    renderVersionPreview(version) {
        const preview = document.getElementById('version-preview');
        if (!preview) return;
        
        const date = new Date(version.created_at);
        const formattedDate = date.toLocaleString();
        
        preview.innerHTML = `
            <div class="version-preview-content">
                <div class="version-preview-header">
                    <h5 class="version-preview-title">${version.title}</h5>
                    <div class="version-preview-meta">
                        <span><i class="bi bi-calendar3"></i> ${formattedDate}</span>
                        <span><i class="bi bi-type"></i> ${version.word_count} words</span>
                        <span><i class="bi bi-tag"></i> ${version.version_type}</span>
                    </div>
                </div>
                <div class="version-content">${version.content || '<p class="text-muted">No content available</p>'}</div>
            </div>
        `;
    }
    
    /**
     * Create manual version
     */
    async createManualVersion() {
        try {
            // Prevent multiple clicks by disabling the button temporarily
            const createBtn = document.getElementById('create-version-btn');
            if (createBtn && createBtn.disabled) {
                return; // Already creating a version
            }
            
            if (createBtn) {
                createBtn.disabled = true;
                createBtn.innerHTML = '<span class="loading-spinner me-1"></span>Creating...';
            }
            
            const request = new window.PyriAPIClient.CreateWritingProjectVersionRequest(this.currentProjectId);
            request.version_comment = 'Manual save';
            
            const data = await this.writingWorkspaceApi.writingWorkspaceHistoryPost(request);
            
            if (data.success) {
                // Reload version history
                await this.loadVersionHistory(this.currentProjectId);
            } else {
                throw new Error(data.error || 'Failed to create version');
            }
            
        } catch (error) {
            log.error('[WritingWorkspaceToolbar] Error creating version:', error);
            alert('Error creating version: ' + error.message);
        } finally {
            // Re-enable the button
            const createBtn = document.getElementById('create-version-btn');
            if (createBtn) {
                createBtn.disabled = false;
                createBtn.innerHTML = '<i class="bi bi-plus-lg me-1"></i>Save Current';
            }
        }
    }
    
    /**
     * Restore selected version
     */
    async restoreVersion() {
        try {
            if (!this.selectedVersionId) {
                alert('Please select a version to restore');
                return;
            }
            
            const confirmed = confirm('Are you sure you want to restore this version? Your current work will be saved as a backup.');
            
            if (!confirmed) return;
            
            const request = new window.PyriAPIClient.RestoreWritingProjectVersionRequest(this.currentProjectId, this.selectedVersionId);
            request.create_backup = true;
            
            const data = await this.writingWorkspaceApi.writingWorkspaceHistoryPut(request);
            
            if (data.success) {
                // Reload the page to show restored content (no alert)
                window.location.reload();
            } else {
                throw new Error(data.error || 'Failed to restore version');
            }
            
        } catch (error) {
            log.error('[WritingWorkspaceToolbar] Error restoring version:', error);
            alert('Error restoring version: ' + error.message);
        }
    }
    
    /**
     * Get human-readable time ago
     */
    getTimeAgo(date) {
        // Backend now returns proper ISO 8601 timestamps with timezone info
        const now = new Date();
        const versionDate = new Date(date);
        
        const diffMs = now.getTime() - versionDate.getTime();
        const diffMins = Math.floor(diffMs / (1000 * 60));
        const diffHours = Math.floor(diffMs / (1000 * 60 * 60));
        const diffDays = Math.floor(diffMs / (1000 * 60 * 60 * 24));
        
        if (diffMins < 1) {
            return 'Just now';
        } else if (diffMins < 60) {
            return `${diffMins}m ago`;
        } else if (diffHours < 24) {
            return `${diffHours}h ago`;
        } else if (diffDays < 7) {
            return `${diffDays}d ago`;
        } else {
            return versionDate.toLocaleDateString();
        }
    }
    
    /**
     * Handle resize events
     */
    handleResize() {
        // Check if panels need to be adjusted for mobile
        const isMobile = window.innerWidth < 768;
        
        if (isMobile) {
            // On mobile, ensure panels are handled differently
            this.stateManager.setState('ui.layout.mobile', true);
        } else {
            this.stateManager.setState('ui.layout.mobile', false);
        }
        
        log.info('[WritingWorkspaceToolbar] Handling resize, mobile:', isMobile);
    }
    
    /**
     * Destroy toolbar and cleanup
     */
    destroy() {
        this.toggleElements.clear();
        this.tabElements.clear();
        this.initialized = false;
        
        log.info('[WritingWorkspaceToolbar] Toolbar destroyed');
    }
}

// Export for use in other modules
if (typeof module !== 'undefined' && module.exports) {
    module.exports = WritingWorkspaceToolbar;
} else {
    window.WritingWorkspaceToolbar = WritingWorkspaceToolbar;
}