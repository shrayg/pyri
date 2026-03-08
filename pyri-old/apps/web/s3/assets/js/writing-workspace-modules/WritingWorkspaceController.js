/**
 * WritingWorkspaceController.js - Main Controller for Writing Workspace
 * 
 * Central coordinator that orchestrates all modules and manages the overall application flow.
 * Handles initialization, module coordination, and high-level application logic.
 * 
 * File size: ~300 lines (within modular limits)
 * Dependencies: EventBus.js, StateManager.js
 */

class WritingWorkspaceController {
    constructor() {
        this.eventBus = window.WritingWorkspaceEventBus;
        this.stateManager = null;
        this.modules = new Map();
        this.initialized = false;
        this.currentProjectId = null;
        this.apiClient = null;
        this.intervals = new Set(); // Track intervals for cleanup
        this.eventListeners = new Set(); // Track event listeners for cleanup
        this.autoSaveTimeout = null;
        this.lastSavedContent = '';
        this.lastSavedTitle = '';
        this.isSaving = false;
        this.lastAutoSaveTime = 0;
        this.lastVersionTime = 0;
        this.lastVersionWordCount = 0;
        
        // Configuration
        this.config = {
            autoSaveInterval: 30000, // 30 seconds
            autoSaveDelay: 5000, // 5 seconds after user stops typing (prevent API flooding)
            minAutoSaveInterval: 3000, // Minimum 3 seconds between auto-saves
            conflictCheckInterval: 10000,
            maxRetries: 3,
            debugMode: false,
            // Version history configuration
            versionWordCountThreshold: 50, // Create version when word count changes by 50+ words
            versionTimeThreshold: 300000, // 5 minutes between time-based versions (milliseconds)
            versionIdleThreshold: 120000 // 2 minutes of idle time before creating version (milliseconds)
        };
        
        // Initialize controller
        this.init();
    }
    
    /**
     * Initialize the Writing Workspace Controller
     */
    async init() {
        try {
            
            // Initialize state manager
            this.stateManager = new window.WritingWorkspaceStateManager(this.eventBus);
            
            // Set up API client
            this.setupApiClient();
            
            // Set up event listeners
            this.setupEventListeners();
            
            // Initialize modules
            await this.initializeModules();
            
            // Load project if project ID is provided
            await this.loadInitialProject();
            
            // Start background processes
            this.startBackgroundProcesses();
            
            this.initialized = true;
            
            // Emit UI_READY after a brief delay to ensure all modules are subscribed
            setTimeout(() => {
                this.eventBus.emit(window.WritingWorkspaceEvents.UI_READY, {
                    controller: this,
                    timestamp: new Date()
                });
                }, 50);
            
            
        } catch (error) {
            log.error('[WritingWorkspaceController] Initialization failed:', error);
            this.handleError('INITIALIZATION_ERROR', error);
        }
    }
    
    /**
     * Set up API client for backend communication
     */
    setupApiClient() {
        // Initialize API client from the bundled PyriAPIClient
        if (!window.PyriAPIClient || !window.PyriAPIClient.ApiClient) {
            throw new Error('PyriAPIClient not available - API client bundle not loaded');
        }
        
        // Initialize Writing Workspace API
        if (!window.PyriAPIClient.WritingWorkspaceApi) {
            throw new Error('WritingWorkspaceApi not available in bundle');
        }
        
        this.writingWorkspaceApi = new window.PyriAPIClient.WritingWorkspaceApi();
        log.info('[WritingWorkspaceController] WritingWorkspaceApi initialized successfully');
    }
    
    /**
     * Set up central event listeners
     */
    setupEventListeners() {
        // Content change events
        this.eventBus.on(window.WritingWorkspaceEvents.CONTENT_CHANGED, (event) => {
            this.handleContentChange(event.data);
        });
        
        // Auto-save events
        this.eventBus.on(window.WritingWorkspaceEvents.AUTOSAVE_TRIGGERED, () => {
            this.performAutoSave();
        });
        
        // Set up responsive left pane behavior
        this.setupResponsiveLeftPane();
        
        // Set up sidebar toggle functionality
        this.setupSidebarToggle();
        
        // Project events
        this.eventBus.on(window.WritingWorkspaceEvents.PROJECT_LOADED, (event) => {
            this.handleProjectLoaded(event.data);
        });
        
        // Error events - removed to prevent infinite loop
        // The handleError method already emits ERROR_OCCURRED, so we don't need to listen for it
        // to call handleError again
        
        // UI events
        this.eventBus.on(window.WritingWorkspaceEvents.UI_RESIZE, () => {
            this.handleUIResize();
        });
        
        // Chat events
        this.eventBus.on(window.WritingWorkspaceEvents.CHAT_MESSAGE_SENT, (event) => {
            this.handleChatMessage(event.data);
        });
        
        // Delete events
        this.eventBus.on('document:delete_confirmed', () => {
            this.handleDocumentDelete();
        });
        
        // Listen for custom DOM events (fallback for delete confirmation)
        document.addEventListener('pyri:document-delete-confirmed', () => {
            this.handleDocumentDelete();
        });
        
        // Browser events
        window.addEventListener('beforeunload', (event) => {
            this.handleBeforeUnload(event);
        });
        
        window.addEventListener('resize', () => {
            this.eventBus.emit(window.WritingWorkspaceEvents.UI_RESIZE);
        });
        
        // Keyboard shortcuts
        document.addEventListener('keydown', (event) => {
            this.handleKeyboardShortcuts(event);
        });
        
        // Tab switching functionality
        this.setupTabSwitching();
        
        // Document title editing functionality
        this.setupTitleEditing();
        
        // Customize Summernote toolbar to match static model
        this.customizeSummernoteToolbar();
        
        // Initialize auto-save functionality
        this.initializeAutoSave();
    }
    
    /**
     * Set up tab switching functionality for left and right panes
     */
    setupTabSwitching() {
        // Handle tab clicks in both left and right panes
        document.addEventListener('click', (event) => {
            // Check if clicked element is a tab
            if (event.target.classList.contains('pane-tab')) {
                this.handleTabClick(event.target);
            }
        });
    }
    
    /**
     * Handle tab click events
     */
    handleTabClick(tabElement) {
        const targetId = tabElement.getAttribute('data-target');
        if (!targetId) {
            log.warn('[WritingWorkspaceController] Tab element missing data-target attribute');
            return;
        }
        
        // Find the pane container (left or right pane)
        const paneContainer = tabElement.closest('.left-pane, .right-pane');
        if (!paneContainer) {
            log.warn('[WritingWorkspaceController] Tab element not within a pane container');
            return;
        }
        
        // Remove active class from all tabs in this pane
        const allTabs = paneContainer.querySelectorAll('.pane-tab');
        allTabs.forEach(tab => tab.classList.remove('active'));
        
        // Add active class to clicked tab
        tabElement.classList.add('active');
        
        // Hide all tab content in this pane
        const allTabContent = paneContainer.querySelectorAll('.tab-content');
        allTabContent.forEach(content => content.classList.remove('active'));
        
        // Show target tab content
        const targetContent = paneContainer.querySelector(`#${targetId}`);
        if (targetContent) {
            targetContent.classList.add('active');
            log.info(`[WritingWorkspaceController] Switched to tab: ${targetId}`);
            
            // Emit event for other modules to respond to tab changes
            this.eventBus.emit(window.WritingWorkspaceEvents.TAB_CHANGED, {
                pane: paneContainer.classList.contains('left-pane') ? 'left' : 'right',
                tabId: targetId,
                tabElement: tabElement,
                contentElement: targetContent
            });
        } else {
            log.warn(`[WritingWorkspaceController] Target tab content not found: ${targetId}`);
        }
    }

    /**
     * Set up document title editing functionality
     */
    setupTitleEditing() {
        const titleDisplay = document.getElementById('doc-title-display');
        const titleInput = document.getElementById('doc-title-input');
        
        if (!titleDisplay || !titleInput) {
            log.warn('[WritingWorkspaceController] Title editing elements not found');
            return;
        }
        
        // Click on title to edit
        titleDisplay.addEventListener('click', () => {
            this.startTitleEdit();
        });
        
        // Handle input events
        titleInput.addEventListener('blur', () => {
            this.finishTitleEdit();
        });
        
        titleInput.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                this.finishTitleEdit();
            } else if (event.key === 'Escape') {
                event.preventDefault();
                this.cancelTitleEdit();
            }
        });
        
        // Prevent losing focus when clicking on input
        titleInput.addEventListener('mousedown', (event) => {
            event.stopPropagation();
        });
        
    }
    
    /**
     * Start editing the document title
     */
    startTitleEdit() {
        const titleDisplay = document.getElementById('doc-title-display');
        const titleInput = document.getElementById('doc-title-input');
        
        if (!titleDisplay || !titleInput) return;
        
        // Hide display, show input
        titleDisplay.style.display = 'none';
        titleInput.style.display = 'block';
        
        // Set input value and select text
        titleInput.value = titleDisplay.textContent;
        titleInput.focus();
        titleInput.select();
        
    }
    
    /**
     * Finish editing the document title and save changes
     */
    finishTitleEdit() {
        const titleDisplay = document.getElementById('doc-title-display');
        const titleInput = document.getElementById('doc-title-input');
        
        if (!titleDisplay || !titleInput) return;
        
        const newTitle = titleInput.value.trim();
        
        // Validate title
        if (newTitle === '') {
            this.cancelTitleEdit();
            return;
        }
        
        // Update display
        titleDisplay.textContent = newTitle;
        
        // Hide input, show display
        titleInput.style.display = 'none';
        titleDisplay.style.display = 'block';
        
        // Update document title in browser tab
        document.title = `${newTitle} - Writing Workspace - Pyri`;
        
        // Update state and trigger save
        if (this.stateManager) {
            this.stateManager.updateState('project', {
                title: newTitle,
                last_modified: new Date().toISOString()
            });
            
            // Mark as dirty for auto-save
            this.stateManager.setState('editor.dirty', true);
        }
        
        // Emit title changed event
        this.eventBus.emit(window.WritingWorkspaceEvents.PROJECT_CHANGED, {
            type: 'title_changed',
            title: newTitle,
            timestamp: new Date()
        });
        
    }
    
    /**
     * Cancel title editing and revert changes
     */
    cancelTitleEdit() {
        const titleDisplay = document.getElementById('doc-title-display');
        const titleInput = document.getElementById('doc-title-input');
        
        if (!titleDisplay || !titleInput) return;
        
        // Hide input, show display (no changes)
        titleInput.style.display = 'none';
        titleDisplay.style.display = 'block';
        
    }
    
    /**
     * Customize Summernote toolbar to match static model (only B, I, Aa buttons)
     */
    customizeSummernoteToolbar() {
        // Wait for Summernote to be initialized
        setTimeout(() => {
            const toolbar = document.querySelector('.note-toolbar');
            if (!toolbar) {
                log.warn('[WritingWorkspaceController] Summernote toolbar not found, retrying...');
                // Retry after a longer delay
                setTimeout(() => this.customizeSummernoteToolbar(), 2000);
                return;
            }
            
            // Hide unwanted button groups to create minimalist toolbar
            const unwantedGroups = toolbar.querySelectorAll('.note-style, .note-color, .note-fontname, .note-para, .note-insert, .note-table, .note-view');
            unwantedGroups.forEach(group => {
                group.style.display = 'none';
            });
            
            // Hide individual unwanted buttons in the font group
            const unwantedButtons = toolbar.querySelectorAll('[data-original-title*="Underline"], [data-original-title*="Remove Font Style"]');
            unwantedButtons.forEach(button => {
                button.style.display = 'none';
            });
            
            // Add font size control similar to reading-interface.html
            this.addFontSizeControl(toolbar);
            
        }, 1000);
    }
    
    /**
     * Add font size control to toolbar (similar to reading-interface.html)
     */
    addFontSizeControl(toolbar) {
        // Create font size control container
        const fontSizeControl = document.createElement('div');
        fontSizeControl.className = 'note-btn-group btn-group font-size-control';
        fontSizeControl.innerHTML = `
            <div class="text-style-btn-group d-flex align-items-center gap-2">
                <span class="small text-muted" id="font-size-display">16px</span>
                <button type="button" class="text-style-btn note-btn btn btn-light btn-sm" id="font-size-decrease" title="Decrease font size">-</button>
                <button type="button" class="text-style-btn note-btn btn btn-light btn-sm" id="font-size-increase" title="Increase font size">+</button>
            </div>
        `;
        
        // Insert after the font group
        const fontGroup = toolbar.querySelector('.note-font');
        if (fontGroup && fontGroup.nextSibling) {
            toolbar.insertBefore(fontSizeControl, fontGroup.nextSibling);
        } else {
            toolbar.appendChild(fontSizeControl);
        }
        
        // Initialize font size functionality
        this.initializeFontSizeControl();
    }
    
    /**
     * Initialize font size control functionality
     */
    initializeFontSizeControl() {
        const decreaseBtn = document.getElementById('font-size-decrease');
        const increaseBtn = document.getElementById('font-size-increase');
        const display = document.getElementById('font-size-display');
        const editor = document.querySelector('.note-editable');
        
        let currentFontSize = 16; // Default font size
        
        // Update display
        const updateDisplay = () => {
            display.textContent = `${currentFontSize}px`;
            if (editor) {
                editor.style.fontSize = `${currentFontSize}px`;
            }
        };
        
        // Decrease font size
        decreaseBtn?.addEventListener('click', (e) => {
            e.preventDefault();
            if (currentFontSize > 10) {
                currentFontSize -= 2;
                updateDisplay();
            }
        });
        
        // Increase font size
        increaseBtn?.addEventListener('click', (e) => {
            e.preventDefault();
            if (currentFontSize < 24) {
                currentFontSize += 2;
                updateDisplay();
            }
        });
        
        // Set initial font size
        updateDisplay();
    }
    
    /**
     * Initialize auto-save functionality
     */
    initializeAutoSave() {
        // Check if we have a project ID in URL
        const urlParams = new URLSearchParams(window.location.search);
        const projectIdFromUrl = urlParams.get('project_id');
        
        if (projectIdFromUrl) {
            // DON'T set currentProjectId here - let loadInitialProject() handle it
            // This ensures the project actually gets loaded, not just the ID set
            this.needsNewProject = false;
        } else {
            // Create new project on first content change
            this.setupNewProjectCreation();
        }
        
        // Note: Auto-save listeners will be set up AFTER project loading is complete
        // This prevents auto-save from triggering before content is loaded
    }
    
    /**
     * Load an existing project
     */
    async loadProject(projectId) {
        try {
            
            // Use generated API client
            const data = await this.writingWorkspaceApi.getWritingWorkspaceProject(projectId);
            
            if (data.success && data.data) {
                const project = data.data;
                this.currentProjectId = project.id;
                
                // Set title with retry mechanism to ensure DOM elements are available
                const updateTitle = () => {
                    const titleDisplay = document.getElementById('doc-title-display');
                    const titleInput = document.getElementById('doc-title-input');
                    
                    if (titleDisplay && titleInput) {
                        titleDisplay.textContent = project.title;
                        titleInput.value = project.title;
                        this.lastSavedTitle = project.title;
                        
                        // Update browser title bar
                        document.title = `${project.title} - Writing Workspace - Pyri`;
                        
                        return true;
                    }
                    return false;
                };
                
                // Try to update title immediately
                if (!updateTitle()) {
                    // If title elements aren't available yet, retry after a delay
                    setTimeout(() => {
                        if (!updateTitle()) {
                            log.warn('[WritingWorkspaceController] Title elements still not available after retry');
                        }
                    }, 500);
                }
                
                // Set content with retry mechanism
                const updateContent = () => {
                    const editor = document.querySelector('.note-editable');
                    if (editor) {
                        editor.innerHTML = project.content || '';
                        this.lastSavedContent = project.content || '';
                        
                        // Initialize version tracking
                        this.lastVersionTime = Date.now();
                        this.lastVersionWordCount = this.getWordCountFromContent(project.content || '');
                        
                        return true;
                    }
                    return false;
                };
                
                // Try to update content immediately
                if (!updateContent()) {
                    // If editor isn't available yet, retry after a delay
                    setTimeout(() => {
                        if (!updateContent()) {
                            log.warn('[WritingWorkspaceController] Editor element still not available after retry');
                        }
                    }, 500);
                }
                
            } else {
                log.error('[WritingWorkspaceController] Failed to load project:', data.error);
            }
        } catch (error) {
            log.error('[WritingWorkspaceController] Error loading project:', error);
        }
    }
    
    /**
     * Setup new project creation on first content change
     */
    setupNewProjectCreation() {
        this.needsNewProject = true;
    }
    
    /**
     * Setup content change listeners for auto-save
     */
    setupContentChangeListeners() {
        // Wait for Summernote to be initialized
        setTimeout(() => {
            const editor = document.querySelector('.note-editable');
            if (editor) {
                // Listen for content changes in Summernote
                editor.addEventListener('input', () => this.handleContentChange());
                editor.addEventListener('paste', () => setTimeout(() => this.handleContentChange(), 100));
                editor.addEventListener('keyup', () => this.handleContentChange());
                
            }
        }, 1000);
    }
    
    /**
     * Setup title change listeners
     */
    setupTitleChangeListeners() {
        const titleInput = document.getElementById('doc-title-input');
        if (titleInput) {
            titleInput.addEventListener('input', () => this.handleTitleChange());
            titleInput.addEventListener('blur', () => this.handleTitleChange());
        }
    }
    
    /**
     * Handle content changes (unified method for both DOM events and event bus)
     */
    handleContentChange(contentData = null) {
        // Removed verbose debug logging - keeping only error logs
        
        // Get content either from parameter or directly from DOM
        let content, plainText, wordCount;
        
        if (contentData && typeof contentData === 'object') {
            // Called from event bus with data object
            content = contentData.content;
            plainText = contentData.content_plain;
            wordCount = contentData.word_count;
        } else if (typeof contentData === 'string') {
            // Called with content string directly
            content = contentData;
            plainText = content.replace(/<[^>]*>/g, '');
            wordCount = plainText.split(/\s+/).filter(w => w.length > 0).length;
        } else {
            // Called without parameters - get content from DOM
            const editor = document.querySelector('.note-editable');
            if (!editor) {
                log.warn('[WritingWorkspaceController] handleContentChange called but no editor found');
                return;
            }
            content = editor.innerHTML;
            plainText = content.replace(/<[^>]*>/g, '');
            wordCount = plainText.split(/\s+/).filter(w => w.length > 0).length;
        }
        
        
        // Update state if we have stateManager
        if (this.stateManager) {
            this.stateManager.updateState('project', {
                content: content,
                content_plain: plainText || '',
                word_count: wordCount || 0,
                last_modified: new Date().toISOString()
            });
            
            this.stateManager.setState('editor.dirty', true);
            
            // Note: Outline updates are now handled by WritingWorkspaceOutline module
        }
        
        // Check if content actually changed
        if (content === this.lastSavedContent) {
            log.info('[WritingWorkspaceController] Content unchanged, skipping auto-save');
            return;
        }
        
        // Skip auto-save for empty or default template content during project loading
        if (!this.initialized && (!content || content.trim() === '' || content.includes('<!-- Blank content area ready for writing -->'))) {
            log.info('[WritingWorkspaceController] Skipping auto-save for empty/default content during initialization');
            return;
        }
        
        // Clear existing timeout
        if (this.autoSaveTimeout) {
            clearTimeout(this.autoSaveTimeout);
        }
        
        // Set new timeout for auto-save
        this.autoSaveTimeout = setTimeout(() => {
            this.performAutoSave(content);
        }, this.config.autoSaveDelay);
    }
    
    /**
     * Handle title changes
     */
    handleTitleChange() {
        const titleInput = document.getElementById('doc-title-input');
        if (!titleInput) return;
        
        const currentTitle = titleInput.value;
        
        // Check if title actually changed
        if (currentTitle === this.lastSavedTitle) {
            return;
        }
        
        // Update display
        const titleDisplay = document.getElementById('doc-title-display');
        if (titleDisplay) {
            titleDisplay.textContent = currentTitle;
        }
        
        // Clear existing timeout
        if (this.autoSaveTimeout) {
            clearTimeout(this.autoSaveTimeout);
        }
        
        // Set new timeout for auto-save
        this.autoSaveTimeout = setTimeout(() => {
            const editor = document.querySelector('.note-editable');
            const currentContent = editor ? editor.innerHTML : '';
            this.performAutoSave(currentContent, currentTitle);
        }, this.config.autoSaveDelay);
    }
    
    /**
     * Perform auto-save operation
     */
    async performAutoSave(content, title = null) {
        if (this.isSaving) {
            log.info('[WritingWorkspaceController] Auto-save already in progress, skipping');
            return;
        }
        
        // Check minimum interval between auto-saves to prevent API flooding
        const now = Date.now();
        const timeSinceLastSave = now - this.lastAutoSaveTime;
        if (timeSinceLastSave < this.config.minAutoSaveInterval) {
            return;
        }
        
        this.isSaving = true;
        this.lastAutoSaveTime = now;
        
        // If no content provided, get it from the DOM
        if (!content) {
            const editor = document.querySelector('.note-editable');
            content = editor ? editor.innerHTML : '';
        }
        
        // If no title provided, get it from the DOM
        if (!title) {
            const titleElement = document.querySelector('#doc-title-display');
            title = titleElement ? titleElement.textContent : 'Untitled Document';
        }
        
        // Validate content before proceeding
        if (!content || content.trim() === '' || content.trim() === '<br>' || content.trim() === '<p></p>') {
            log.info('[WritingWorkspaceController] Auto-save skipped - no meaningful content to save');
            this.isSaving = false;
            return;
        }
        
        try {
            
            if (this.needsNewProject) {
                // Create new project
                await this.createNewProject(content, title);
            } else if (this.currentProjectId) {
                // Update existing project
                await this.updateExistingProject(content, title);
            } else {
                log.warn('[WritingWorkspaceController] No project ID and needsNewProject is false - this should not happen');
                // Fallback: create new project
                await this.createNewProject(content, title);
            }
        } catch (error) {
            log.error('[WritingWorkspaceController] Auto-save error:', error);
        } finally {
            this.isSaving = false;
        }
    }
    
    /**
     * Create a new project using the modified auto-save API
     */
    async createNewProject(content, title = null) {
        try {
            const projectTitle = title || 'Untitled Document';
            
            
            // Use generated API client
            const request = new window.PyriAPIClient.AutoSaveWritingWorkspaceProjectRequest(content || '<p></p>');
            request.title = projectTitle;
            // No project_id - this will trigger new project creation
            
            const data = await this.writingWorkspaceApi.autoSaveWritingWorkspaceProject(request);
            
            if (data.success && data.project_id) {
                this.currentProjectId = data.project_id;
                this.needsNewProject = false;
                this.lastSavedContent = content;
                this.lastSavedTitle = projectTitle;
                
                
                // Update URL with project ID
                this.updateUrlWithProjectId(data.project_id);
                
                
                // Update title display with saved project title
                const titleDisplay = document.getElementById('doc-title-display');
                const titleInput = document.getElementById('doc-title-input');
                if (titleDisplay && titleInput) {
                    titleDisplay.textContent = projectTitle;
                    titleInput.value = projectTitle;
                }
                
                // Update browser title bar
                document.title = `${projectTitle} - Writing Workspace - Pyri`;
                
            } else {
                log.error('[WritingWorkspaceController] Failed to create project:', data.error || 'Unknown error');
                log.error('[WritingWorkspaceController] Full response:', data);
            }
        } catch (error) {
            log.error('[WritingWorkspaceController] Error creating project:', error);
        }
    }
    
    /**
     * Update existing project
     */
    async updateExistingProject(content, title = null) {
        try {
            // Check if we should create a version before updating
            const shouldCreateVersion = this.shouldCreateVersion(content, title);
            
            if (shouldCreateVersion) {
                log.info('[WritingWorkspaceController] Creating version due to:', shouldCreateVersion.reason);
                await this.createProjectVersion(shouldCreateVersion.reason, shouldCreateVersion.comment);
            }
            
            // Use generated API client
            const request = new window.PyriAPIClient.AutoSaveWritingWorkspaceProjectRequest(content);
            request.project_id = this.currentProjectId;
            
            // Include title if changed
            if (title !== null && title !== this.lastSavedTitle) {
                request.title = title;
            }
            
            const data = await this.writingWorkspaceApi.autoSaveWritingWorkspaceProject(request);
            
            if (data.success) {
                this.lastSavedContent = content;
                if (title !== null) {
                    this.lastSavedTitle = title;
                }
                
                // Update version tracking after successful save
                if (shouldCreateVersion) {
                    this.lastVersionTime = Date.now();
                    this.lastVersionWordCount = this.getWordCountFromContent(content);
                }
                
            } else {
                log.error('[WritingWorkspaceController] Auto-save failed:', data.error);
            }
        } catch (error) {
            log.error('[WritingWorkspaceController] Error updating project:', error);
        }
    }
    
    /**
     * Check if a version should be created based on change-based triggers
     */
    shouldCreateVersion(content, title = null) {
        if (!this.currentProjectId) {
            return false; // Can't create version without project ID
        }
        
        const now = Date.now();
        const currentWordCount = this.getWordCountFromContent(content);
        const wordCountDiff = Math.abs(currentWordCount - this.lastVersionWordCount);
        
        // Check word count threshold (significant change)
        if (wordCountDiff >= this.config.versionWordCountThreshold) {
            return {
                reason: 'word_count_change',
                comment: `Word count changed by ${wordCountDiff} words (${this.lastVersionWordCount} → ${currentWordCount})`
            };
        }
        
        // Check title change (document structure change)
        if (title !== null && title !== this.lastSavedTitle && this.lastSavedTitle) {
            return {
                reason: 'title_change',
                comment: `Title changed from "${this.lastSavedTitle}" to "${title}"`
            };
        }
        
        // Check document structure changes (headings added/removed/modified)
        if (this.hasStructuralChanges(content, this.lastSavedContent)) {
            return {
                reason: 'structure_change',
                comment: 'Document structure changed (headings modified)'
            };
        }
        
        // Check time-based threshold (periodic backup)
        if (this.lastVersionTime > 0 && (now - this.lastVersionTime) >= this.config.versionTimeThreshold) {
            return {
                reason: 'time_based',
                comment: `Periodic version after ${Math.round((now - this.lastVersionTime) / 60000)} minutes`
            };
        }
        
        // Check idle threshold after changes (user stopped editing after significant changes)
        if (this.lastAutoSaveTime > 0 && (now - this.lastAutoSaveTime) >= this.config.versionIdleThreshold) {
            // Only create idle version if there were actual changes
            if (content !== this.lastSavedContent || (title && title !== this.lastSavedTitle)) {
                return {
                    reason: 'idle_after_changes',
                    comment: `Idle version after ${Math.round((now - this.lastAutoSaveTime) / 60000)} minutes of inactivity`
                };
            }
        }
        
        return false; // No version needed
    }
    
    /**
     * Check if document has structural changes (headings)
     */
    hasStructuralChanges(newContent, oldContent) {
        if (!oldContent) return false;
        
        const getHeadings = (content) => {
            const parser = new DOMParser();
            const doc = parser.parseFromString(content, 'text/html');
            const headings = [];
            const headingElements = doc.querySelectorAll('h1, h2, h3, h4, h5, h6');
            headingElements.forEach((heading) => {
                headings.push({
                    level: parseInt(heading.tagName.charAt(1)),
                    text: heading.textContent.trim()
                });
            });
            return headings;
        };
        
        const oldHeadings = getHeadings(oldContent);
        const newHeadings = getHeadings(newContent);
        
        // Compare heading count and content
        if (oldHeadings.length !== newHeadings.length) {
            return true;
        }
        
        for (let i = 0; i < oldHeadings.length; i++) {
            if (oldHeadings[i].level !== newHeadings[i].level || 
                oldHeadings[i].text !== newHeadings[i].text) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Get word count from content string
     */
    getWordCountFromContent(content) {
        if (!content) return 0;
        
        // Remove HTML tags and get plain text
        const plainText = content.replace(/<[^>]*>/g, '').trim();
        
        if (!plainText) return 0;
        
        // Count words
        return plainText.split(/\s+/).filter(w => w.length > 0).length;
    }
    
    /**
     * Create a project version using the API
     */
    async createProjectVersion(reason, comment) {
        try {
            // Initialize the writing workspace API if not already done
            if (!this.writingWorkspaceApi) {
                this.writingWorkspaceApi = new window.PyriAPIClient.WritingWorkspaceApi();
            }
            
            const request = new window.PyriAPIClient.CreateWritingProjectVersionRequest(this.currentProjectId);
            request.version_comment = comment || `Auto-created version (${reason})`;
            
            const response = await this.writingWorkspaceApi.writingWorkspaceHistoryPost(request);
            
            if (response.success) {
                log.info('[WritingWorkspaceController] Version created successfully:', response.version_id);
                return response.version_id;
            } else {
                log.error('[WritingWorkspaceController] Failed to create version:', response.error);
                return null;
            }
        } catch (error) {
            log.error('[WritingWorkspaceController] Error creating version:', error);
            return null;
        }
    }
    
    /**
     * Update URL with project ID
     */
    updateUrlWithProjectId(projectId) {
        const url = new URL(window.location);
        url.searchParams.set('project_id', projectId);
        window.history.replaceState({}, '', url);
    }

    /**
     * Initialize all writing workspace modules
     */
    async initializeModules() {
        const moduleConfigs = [
            { name: 'Editor', className: 'WritingWorkspaceEditor', required: true },
            { name: 'Outline', className: 'WritingWorkspaceOutline', required: true },
            { name: 'Chat', className: 'WritingWorkspaceChat', required: true },
            { name: 'Toolbar', className: 'WritingWorkspaceToolbar', required: true },
            { name: 'SelectionToolbar', className: 'WritingWorkspaceSelectionToolbar', required: true },
            { name: 'StatusBar', className: 'WritingWorkspaceStatusBar', required: false },
            { name: 'Settings', className: 'WritingWorkspaceSettings', required: false }
        ];
        
        
        for (const config of moduleConfigs) {
            try {
                if (window[config.className]) {
                    const module = new window[config.className](this.eventBus, this.stateManager);
                    this.modules.set(config.name, module);
                } else if (config.required) {
                    throw new Error(`Required module ${config.className} not found`);
                } else {
                }
            } catch (error) {
                log.error(`[WritingWorkspaceController] Failed to initialize module ${config.name}:`, error);
                if (config.required) {
                    throw error;
                }
            }
        }
        
    }
    
    /**
     * Load initial project from URL parameters or storage
     */
    async loadInitialProject() {
        try {
            // Check URL parameters for project ID
            const urlParams = new URLSearchParams(window.location.search);
            const projectId = urlParams.get('project') || urlParams.get('project_id') || urlParams.get('id');

            if (projectId) {
                await this.loadProject(parseInt(projectId));
            } else {
                // No project ID in URL - this means user wants to create a new project
                // Don't load last project from localStorage - start with blank workspace
                log.info('[WritingWorkspaceController] No project ID in URL - starting with blank workspace');
                this.needsNewProject = true;
            }
        } catch (error) {
            log.error('[WritingWorkspaceController] Failed to load initial project:', error);
            this.showProjectSelection();
        } finally {
            // Set up auto-save listeners AFTER project loading attempt
            // This works for both existing projects (after loading) and new projects (ready for first save)
            this.setupContentChangeListeners();
            this.setupTitleChangeListeners();
        }
    }
    
    /**
     * Load a specific project
     */
    async loadProject(projectId) {
        try {
            this.stateManager.setState('ui.loading', true);
            
            // Prevent loading the same project multiple times
            if (this.currentProjectId === projectId) {
                return;
            }
            
            // Call API to load project
            const response = await this.writingWorkspaceApi.getWritingWorkspaceProject(projectId);
            
            if (response.success) {
                this.currentProjectId = projectId;
                this.stateManager.setState('project', response.data);
                
                // Store last opened project
                localStorage.setItem('writing_workspace_last_project', projectId.toString());
                
                this.eventBus.emit(window.WritingWorkspaceEvents.PROJECT_LOADED, {
                    project: response.data,
                    projectId: projectId
                });
                
            } else {
                throw new Error(response.error || 'Failed to load project');
            }
            
        } catch (error) {
            log.error('[WritingWorkspaceController] Failed to load project:', error);
            this.handleError('PROJECT_LOAD_ERROR', error);
        } finally {
            this.stateManager.setState('ui.loading', false);
        }
    }
    
    
    
    /**
     * Handle keyboard shortcuts
     */
    handleKeyboardShortcuts(event) {
        // Ctrl/Cmd + S for save
        if ((event.ctrlKey || event.metaKey) && event.key === 's') {
            event.preventDefault();
            this.performManualSave();
        }
        
        // Ctrl/Cmd + Z for undo
        if ((event.ctrlKey || event.metaKey) && event.key === 'z' && !event.shiftKey) {
            event.preventDefault();
            this.performUndo();
        }
        
        // Ctrl/Cmd + Shift + Z for redo
        if ((event.ctrlKey || event.metaKey) && event.key === 'z' && event.shiftKey) {
            event.preventDefault();
            this.performRedo();
        }
        
        // F11 for fullscreen
        if (event.key === 'F11') {
            event.preventDefault();
            this.toggleFullscreen();
        }
    }
    
    /**
     * Perform manual save
     */
    async performManualSave() {
        // Implementation for manual save
        await this.performAutoSave();
    }
    
    /**
     * Handle before unload event
     */
    handleBeforeUnload(event) {
        // Safety check for stateManager before accessing it
        if (!this.stateManager) {
            log.warn('[WritingWorkspaceController] StateManager not initialized yet');
            return;
        }
        
        const isDirty = this.stateManager.getState('editor.dirty');
        
        if (isDirty) {
            event.preventDefault();
            event.returnValue = 'You have unsaved changes. Are you sure you want to leave?';
            return event.returnValue;
        }
    }
    
    /**
     * Start background processes
     */
    startBackgroundProcesses() {
        // Auto-save interval - track for cleanup
        const autoSaveInterval = setInterval(() => {
            if (this.stateManager.getState('settings.auto_save')) {
                this.eventBus.emit(window.WritingWorkspaceEvents.AUTOSAVE_TRIGGERED);
            }
        }, this.config.autoSaveInterval);
        this.intervals.add(autoSaveInterval);
        
        // Conflict check interval - track for cleanup
        const conflictInterval = setInterval(() => {
            this.checkForConflicts();
        }, this.config.conflictCheckInterval);
        this.intervals.add(conflictInterval);
    }
    
    /**
     * Check for content conflicts
     */
    async checkForConflicts() {
        if (!this.currentProjectId) {
            return;
        }
        
        if (!this.writingWorkspaceApi) {
            return;
        }
        
        try {
            const lastModified = this.stateManager.getState('project.last_modified');
            // Implementation would check server timestamp vs local timestamp
        } catch (error) {
            log.warn('[WritingWorkspaceController] Conflict check failed:', error);
        }
    }
    
    /**
     * Handle errors centrally
     */
    handleError(type, error) {
        log.error(`[WritingWorkspaceController] Error ${type}:`, error);
        
        // Update error state
        const errors = this.stateManager.getState('ui.errors') || [];
        errors.push({
            type,
            message: error.message || error,
            timestamp: new Date()
        });
        this.stateManager.setState('ui.errors', errors);
        
        // Emit error event for UI handling
        this.eventBus.emit(window.WritingWorkspaceEvents.ERROR_OCCURRED, {
            type,
            error,
            timestamp: new Date()
        });
    }
    
    /**
     * Show project selection interface
     */
    showProjectSelection() {
        // Implementation for project selection UI
    }
    
    /**
     * Handle project loaded event
     */
    handleProjectLoaded(data) {
        
        // Update window title
        if (data.project && data.project.title) {
            document.title = `${data.project.title} - Writing Workspace - Pyri`;
            
            // Also update the document title display element
            const titleDisplay = document.getElementById('doc-title-display');
            const titleInput = document.getElementById('doc-title-input');
            
            if (titleDisplay) {
                titleDisplay.textContent = data.project.title;
            }
            
            if (titleInput) {
                titleInput.value = data.project.title;
            }
        }
    }
    
    /**
     * Handle chat message
     */
    handleChatMessage(data) {
        // Implementation for chat message handling
    }
    
    /**
     * Handle document delete confirmation
     */
    async handleDocumentDelete() {
        if (!this.currentProjectId) {
            log.warn('[WritingWorkspaceController] No project ID available for deletion');
            return;
        }
        
        try {
            log.info(`[WritingWorkspaceController] Deleting project ${this.currentProjectId}...`);
            
            // Use the generated API client to delete the project
            const response = await this.writingWorkspaceApi.deleteWritingWorkspaceProject(this.currentProjectId);
            
            if (response.success) {
                log.info('[WritingWorkspaceController] Project deleted successfully');
                
                // Redirect to research-creator page immediately
                // No need to clear state since we're leaving the page
                window.location.href = '/research-creator';
                
            } else {
                log.error('[WritingWorkspaceController] Delete failed:', response.error);
                alert('Failed to delete document: ' + (response.message || response.error || 'Unknown error'));
            }
        } catch (error) {
            log.error('[WritingWorkspaceController] Delete error:', error);
            alert('Error deleting document: ' + error.message);
        }
    }
    
    /**
     * Handle UI resize
     */
    handleUIResize() {
        // Notify modules about resize
        this.modules.forEach((module, name) => {
            if (module.handleResize) {
                module.handleResize();
            }
        });
    }
    
    /**
     * Toggle fullscreen mode
     */
    toggleFullscreen() {
        const isFullscreen = this.stateManager.getState('ui.layout.fullscreen');
        this.stateManager.setState('ui.layout.fullscreen', !isFullscreen);
    }
    
    /**
     * Perform undo operation
     */
    performUndo() {
        log.info('[WritingWorkspaceController] Undo triggered');
        // Implementation would depend on editor module
    }
    
    /**
     * Perform redo operation
     */
    performRedo() {
        log.info('[WritingWorkspaceController] Redo triggered');
        // Implementation would depend on editor module
    }
    
    /**
     * Get module by name
     */
    getModule(name) {
        return this.modules.get(name);
    }
    
    /**
     * Get current state
     */
    getState(path = null) {
        if (!this.stateManager) {
            log.warn('[WritingWorkspaceController] StateManager not initialized yet');
            return null;
        }
        return this.stateManager.getState(path);
    }
    
    /**
     * Update state
     */
    setState(path, value, options = {}) {
        if (!this.stateManager) {
            log.warn('[WritingWorkspaceController] StateManager not initialized yet');
            return;
        }
        this.stateManager.setState(path, value, options);
    }
    
    /**
     * Set up responsive left pane behavior
     */
    setupResponsiveLeftPane() {
        // Check screen size on load and set initial state
        this.updateLeftPaneForScreenSize();
        
        // Listen for window resize events
        const resizeHandler = () => {
            this.updateLeftPaneForScreenSize();
        };
        
        window.addEventListener('resize', resizeHandler);
        this.eventListeners.add({
            element: window,
            type: 'resize',
            handler: resizeHandler
        });
    }
    
    /**
     * Update left pane visibility based on screen size
     */
    updateLeftPaneForScreenSize() {
        const leftPane = document.getElementById('left-pane');
        const centerPane = document.querySelector('.center-pane');
        const toggleButton = document.getElementById('sidebar-toggle');
        const leftPaneNav = document.querySelector('.left-pane-nav');
        const headerControls = document.querySelector('.header-controls');
        const body = document.body;
        const isSmallScreen = window.innerWidth <= 991;
        
        if (!leftPane || !centerPane || !toggleButton || !leftPaneNav || !headerControls) {
            log.warn('[WritingWorkspaceController] Elements not found for responsive setup');
            return;
        }
        
        if (isSmallScreen) {
            // On small screens, collapse by default
            leftPane.classList.add('collapsed');
            centerPane.classList.add('collapsed');
            toggleButton.classList.add('collapsed');
            body.classList.remove('left-pane-expanded');
            body.classList.add('left-pane-collapsed'); // Add collapsed class for CSS styling
            
            // Update button icon to show right-pointing chevron (collapsed state)
            const icon = toggleButton.querySelector('i');
            if (icon) {
                icon.classList.remove('bi-chevron-left');
                icon.classList.add('bi-chevron-right');
                toggleButton.setAttribute('aria-label', 'Open Sidebar');
            }
            
        } else {
            // On large screens, show by default
            leftPane.classList.remove('collapsed');
            centerPane.classList.remove('collapsed');
            toggleButton.classList.remove('collapsed');
            body.classList.add('left-pane-expanded');
            body.classList.remove('left-pane-collapsed'); // Remove collapsed class for CSS styling
            
            // Move button back to left-pane-nav
            if (toggleButton.parentNode !== leftPaneNav) {
                leftPaneNav.appendChild(toggleButton);
            }
            
            // Update button icon to show left-pointing chevron (expanded state)
            const icon = toggleButton.querySelector('i');
            if (icon) {
                icon.classList.remove('bi-chevron-right');
                icon.classList.add('bi-chevron-left');
                toggleButton.setAttribute('aria-label', 'Close Sidebar');
            }
        }
        
        log.info('[WritingWorkspaceController] Updated left pane for screen size:', isSmallScreen ? 'mobile' : 'desktop');
    }
    
    /**
     * Set up sidebar toggle functionality
     */
    setupSidebarToggle() {
        const toggleButton = document.getElementById('sidebar-toggle');
        
        if (!toggleButton) {
            log.warn('[WritingWorkspaceController] Sidebar toggle button not found');
            return;
        }
        
        const toggleHandler = (e) => {
            e.preventDefault();
            this.toggleLeftPane();
        };
        
        toggleButton.addEventListener('click', toggleHandler);
        this.eventListeners.add({
            element: toggleButton,
            type: 'click',
            handler: toggleHandler
        });
    }
    
    /**
     * Toggle left pane visibility
     */
    toggleLeftPane() {
        const body = document.body;
        const isCurrentlyExpanded = body.classList.contains('left-pane-expanded');
        
        if (isCurrentlyExpanded) {
            body.classList.remove('left-pane-expanded');
        } else {
            body.classList.add('left-pane-expanded');
        }
        
        // Emit event for other modules
        this.eventBus.emit(window.WritingWorkspaceEvents.LEFT_PANE_TOGGLED, {
            expanded: !isCurrentlyExpanded,
            screenWidth: window.innerWidth
        });
        
        log.info('[WritingWorkspaceController] Left pane toggled:', !isCurrentlyExpanded);
    }
    
    /**
     * Destroy controller and cleanup
     */
    destroy() {
        
        // Clear all intervals
        this.intervals.forEach(intervalId => {
            clearInterval(intervalId);
        });
        this.intervals.clear();
        
        // Remove all event listeners
        this.eventListeners.forEach(listener => {
            listener.element.removeEventListener(listener.type, listener.handler);
        });
        this.eventListeners.clear();
        
        // Cleanup modules
        this.modules.forEach((module, name) => {
            if (module.destroy) {
                try {
                    module.destroy();
                } catch (error) {
                    log.warn(`Error destroying module ${name}:`, error);
                }
            }
        });
        this.modules.clear();
        
        // Cleanup state manager
        if (this.stateManager) {
            this.stateManager.destroy();
            this.stateManager = null;
        }
        
        // Clear references
        this.apiClient = null;
        this.currentProjectId = null;
        this.initialized = false;
        
    }
}

// Export for use in other modules
if (typeof module !== 'undefined' && module.exports) {
    module.exports = WritingWorkspaceController;
} else {
    window.WritingWorkspaceController = WritingWorkspaceController;
}