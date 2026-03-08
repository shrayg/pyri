/**
 * WritingWorkspaceSelectionToolbar.js - Selection Toolbar Module
 * 
 * Handles text selection toolbar that appears when users select text in the editor.
 * Based on the static model reference design with Ask Pyri, formatting, and list functionality.
 * 
 * Dependencies: EventBus.js, StateManager.js
 */

class WritingWorkspaceSelectionToolbar {
    constructor(eventBus, stateManager) {
        this.eventBus = eventBus;
        this.stateManager = stateManager;
        this.toolbar = null;
        this.editorElement = null;
        this.initialized = false;
        
        // State tracking
        this.lastRange = null;
        this.isToolbarVisible = false;
        this.selectedText = '';
        this.isAskPyriMode = false;
        
        this.init();
    }
    
    /**
     * Initialize the selection toolbar module
     */
    async init() {
        try {
            log.info('[WritingWorkspaceSelectionToolbar] Initializing selection toolbar...');
            
            // Get toolbar and editor elements
            this.toolbar = document.getElementById('pyri-selection-toolbar');
            this.editorWrapper = document.querySelector('.editor-wrapper');
            
            if (!this.toolbar) {
                throw new Error('Selection toolbar element not found');
            }
            
            if (!this.editorWrapper) {
                throw new Error('Editor wrapper not found');
            }
            
            // Initialize toolbar HTML structure
            this.initializeToolbarStructure();
            
            // Set up event listeners
            this.setupEventListeners();
            
            this.initialized = true;
            
            log.info('[WritingWorkspaceSelectionToolbar] Selection toolbar initialized successfully');
            
        } catch (error) {
            log.error('[WritingWorkspaceSelectionToolbar] Failed to initialize selection toolbar:', error);
            throw error;
        }
    }
    
    /**
     * Initialize the toolbar HTML structure based on existing HTML
     */
    initializeToolbarStructure() {
        this.toolbar.className = 'selection-toolbar rounded-5 bg-white px-2 py-1 align-items-center gap-2';
        this.toolbar.style.display = 'none';
        this.toolbar.style.position = 'absolute';
        this.toolbar.style.zIndex = '1050';
        
        // Get references to existing elements
        this.defaultButtons = this.toolbar.querySelector('.default-buttons');
        this.textStyleMenuContainer = this.toolbar.querySelector('.text-style-menu-container');
        this.askPyriContainer = this.toolbar.querySelector('.ask-pyri-input-container');
        this.askPyriInput = this.toolbar.querySelector('.ask-pyri-input');
        this.sendBtn = this.toolbar.querySelector('.ask-pyri-send-btn');
        this.cancelBtn = this.toolbar.querySelector('.ask-pyri-cancel-btn');
    }
    
    /**
     * Set up event listeners
     */
    setupEventListeners() {
        // Selection event handlers for editor wrapper
        this.editorWrapper.addEventListener('mouseup', (e) => {
            setTimeout(() => {
                this.handleTextSelection(e);
            }, 50);
        });
        
        // Keyboard selection handler
        this.editorWrapper.addEventListener('keyup', (e) => {
            setTimeout(() => {
                this.handleTextSelection(e);
            }, 50);
        });
        
        // Click outside to hide
        document.addEventListener('mousedown', (e) => {
            if (this.isToolbarVisible && 
                !this.toolbar.contains(e.target) && 
                !this.editorWrapper.contains(e.target)) {
                this.hideToolbar();
            }
        });
        
        // Escape key handler
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && this.isToolbarVisible) {
                this.hideToolbar();
            }
        });
        
        // Scroll handler
        window.addEventListener('scroll', () => {
            if (this.isToolbarVisible && this.lastRange) {
                this.repositionToolbar();
            }
        });
        
        // Toolbar button handlers
        this.toolbar.addEventListener('click', (e) => {
            this.handleToolbarClick(e);
        });
        
        // Ask Pyri input handlers
        if (this.askPyriInput) {
            this.askPyriInput.addEventListener('input', () => {
                if (this.sendBtn) {
                    this.sendBtn.disabled = this.askPyriInput.value.trim().length === 0;
                }
            });
            
            this.askPyriInput.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' && this.sendBtn && !this.sendBtn.disabled) {
                    e.preventDefault();
                    this.sendAskPyriMessage();
                } else if (e.key === 'Escape') {
                    e.preventDefault();
                    this.resetToDefaultButtons();
                }
            });
        }
        
        if (this.sendBtn) {
            this.sendBtn.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                this.sendAskPyriMessage();
            });
        }
        
        if (this.cancelBtn) {
            this.cancelBtn.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                this.resetToDefaultButtons();
            });
        }
    }
    
    /**
     * Handle text selection
     */
    handleTextSelection(e) {
        const selection = window.getSelection();
        const currentSelectedText = selection.toString().trim();
        
        if (currentSelectedText.length > 0 && selection.rangeCount > 0) {
            const range = selection.getRangeAt(0);
            
            // Check if selection is within the editor wrapper
            const isInEditor = this.editorWrapper && (
                this.editorWrapper.contains(range.commonAncestorContainer) || 
                this.editorWrapper.contains(selection.anchorNode)
            );
            
            if (isInEditor) {
                this.lastRange = range.cloneRange();
                this.selectedText = currentSelectedText;
                this.resetToDefaultButtons();
                this.showToolbar();
                
                log.info('[WritingWorkspaceSelectionToolbar] Text selected:', currentSelectedText);
            } else {
                this.hideToolbar();
            }
        } else {
            this.hideToolbar();
        }
    }
    
    /**
     * Show the toolbar
     */
    showToolbar() {
        if (!this.lastRange) return;
        
        const rect = this.lastRange.getBoundingClientRect();
        
        // Show toolbar temporarily to get dimensions
        this.toolbar.style.visibility = 'hidden';
        this.toolbar.style.display = 'flex';
        
        this.repositionToolbar();
        
        // Show toolbar properly
        this.toolbar.style.visibility = 'visible';
        this.toolbar.classList.add('show');
        this.isToolbarVisible = true;
        
        // Emit event
        this.eventBus.emit('ui:selection:toolbar:shown', {
            selectedText: this.selectedText,
            timestamp: new Date()
        });
    }
    
    /**
     * Hide the toolbar
     */
    hideToolbar() {
        this.toolbar.classList.remove('show');
        this.toolbar.style.display = 'none';
        this.isToolbarVisible = false;
        this.lastRange = null;
        this.selectedText = '';
        this.resetToDefaultButtons();
        
        // Emit event
        this.eventBus.emit('ui:selection:toolbar:hidden', {
            timestamp: new Date()
        });
        
        // Toolbar hidden
    }
    
    /**
     * Reposition toolbar based on selection
     */
    repositionToolbar() {
        if (!this.lastRange) return;
        
        const rect = this.lastRange.getBoundingClientRect();
        const toolbarWidth = this.toolbar.offsetWidth;
        const toolbarHeight = this.toolbar.offsetHeight;
        
        const scrollX = window.pageXOffset || document.documentElement.scrollLeft;
        const scrollY = window.pageYOffset || document.documentElement.scrollTop;
        
        const left = scrollX + rect.left + rect.width/2 - toolbarWidth/2;
        const top = scrollY + rect.top - toolbarHeight - 8;
        
        this.toolbar.style.left = Math.max(10, left) + 'px';
        this.toolbar.style.top = Math.max(10, top) + 'px';
    }
    
    /**
     * Handle toolbar button clicks
     */
    handleToolbarClick(e) {
        const button = e.target.closest('.selection-btn, .ask-pyri-send-btn, .ask-pyri-cancel-btn');
        if (!button) return;
        
        e.preventDefault();
        e.stopPropagation();
        
        const action = button.dataset.action || button.id || button.className;
        log.info('[WritingWorkspaceSelectionToolbar] Toolbar action:', action, 'button ID:', button.id);
        
        // Restore selection before applying formatting
        if (this.lastRange && action !== 'ask-pyri' && button.id !== 'ask-pyri-toggle') {
            const selection = window.getSelection();
            selection.removeAllRanges();
            selection.addRange(this.lastRange);
        }
        
        switch (action) {
            case 'ask-pyri':
            case 'ask-pyri-toggle':
                this.showAskPyriInput();
                break;
            case 'bold':
            case 'bold-btn':
                document.execCommand('bold');
                this.hideToolbar();
                break;
            case 'italic':
            case 'italic-btn':
                document.execCommand('italic');
                this.hideToolbar();
                break;
            case 'list':
                this.insertList();
                break;
            case 'size':
                this.showTextSizeOptions();
                break;
        }
    }
    
    /**
     * Show Ask Pyri input
     */
    showAskPyriInput() {
        if (!this.defaultButtons || !this.askPyriContainer || !this.askPyriInput) return;
        
        this.defaultButtons.classList.add('d-none');
        this.askPyriContainer.classList.remove('d-none');
        this.isAskPyriMode = true;
        
        // Set placeholder with selected text context
        const truncatedText = this.selectedText.length > 30 ? 
            this.selectedText.substring(0, 30) + '...' : this.selectedText;
        this.askPyriInput.placeholder = `Ask about: "${truncatedText}"`;
        
        // Focus the input
        setTimeout(() => {
            this.askPyriInput.focus();
        }, 100);
        
        // Reposition toolbar to accommodate new size
        this.repositionToolbar();
    }
    
    /**
     * Reset to default buttons
     */
    resetToDefaultButtons() {
        if (!this.defaultButtons || !this.askPyriContainer || !this.askPyriInput || !this.sendBtn) return;
        
        this.askPyriContainer.classList.add('d-none');
        this.textStyleMenuContainer.classList.add('d-none');
        this.defaultButtons.classList.remove('d-none');
        this.askPyriInput.value = '';
        this.askPyriInput.placeholder = 'Ask Pyri about this text...';
        this.sendBtn.disabled = true;
        this.isAskPyriMode = false;
    }
    
    /**
     * Send Ask Pyri message
     */
    sendAskPyriMessage() {
        if (!this.askPyriInput) return;
        
        const question = this.askPyriInput.value.trim();
        if (!question) return;
        
        log.info('[WritingWorkspaceSelectionToolbar] Sending to Pyri:', {
            selectedText: this.selectedText,
            question: question
        });
        
        // Emit event for other modules to handle
        this.eventBus.emit('ui:ask-pyri:question', {
            selectedText: this.selectedText,
            question: question,
            timestamp: new Date()
        });
        
        // For now, show a placeholder alert (will be replaced with actual Pyri integration)
        alert(`Question: "${question}"\nSelected text: "${this.selectedText}"\n\nThis would be sent to Pyri AI.`);
        
        this.hideToolbar();
    }
    
    /**
     * Insert list at current selection
     */
    insertList() {
        if (!this.lastRange) return;
        
        // Restore selection
        const selection = window.getSelection();
        selection.removeAllRanges();
        selection.addRange(this.lastRange);
        
        // Insert unordered list
        document.execCommand('insertUnorderedList');
        
        this.hideToolbar();
        
        // Emit event
        this.eventBus.emit('ui:editor:list-inserted', {
            selectedText: this.selectedText,
            timestamp: new Date()
        });
    }
    
    /**
     * Show text style options menu
     */
    showTextSizeOptions() {
        if (!this.defaultButtons || !this.textStyleMenuContainer) return;
        
        this.defaultButtons.classList.add('d-none');
        this.textStyleMenuContainer.classList.remove('d-none');
        
        // Set up click handlers for style options
        const styleOptions = this.textStyleMenuContainer.querySelectorAll('.style-option');
        styleOptions.forEach(option => {
            option.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                this.applyTextStyle(option.dataset.style);
            });
        });
        
        // Reposition toolbar to accommodate new size
        this.repositionToolbar();
    }
    
    /**
     * Apply text style using Summernote API
     */
    applyTextStyle(style) {
        if (!this.lastRange) return;
        
        // Get the editor instance from the global writing workspace
        const editorElement = $('#pyri-editor-demo');
        if (!editorElement.length) {
            log.error('[WritingWorkspaceSelectionToolbar] Editor element not found');
            this.hideToolbar();
            return;
        }
        
        try {
            // Restore selection first
            const selection = window.getSelection();
            selection.removeAllRanges();
            selection.addRange(this.lastRange);
            
            // Focus the editor to ensure it's active
            editorElement.summernote('focus');
            
            // Apply the style using Summernote API
            switch (style) {
                case 'p':
                    editorElement.summernote('formatPara');
                    break;
                case 'h1':
                case 'h2':
                case 'h3':
                case 'h4':
                case 'h5':
                case 'h6':
                    editorElement.summernote('formatH' + style.substr(1));
                    break;
                case 'pre':
                    // Use formatBlock for code block
                    editorElement.summernote('formatBlock', 'PRE');
                    break;
                case 'blockquote':
                    // Use formatBlock for blockquote
                    editorElement.summernote('formatBlock', 'BLOCKQUOTE');
                    break;
                default:
                    log.warn('[WritingWorkspaceSelectionToolbar] Unknown style:', style);
            }
            
            log.info('[WritingWorkspaceSelectionToolbar] Applied text style:', style);
            
            // Emit event
            this.eventBus.emit('ui:editor:style-applied', {
                style: style,
                selectedText: this.selectedText,
                timestamp: new Date()
            });
            
        } catch (error) {
            log.error('[WritingWorkspaceSelectionToolbar] Error applying text style:', error);
        }
        
        // Hide toolbar after applying style
        this.hideToolbar();
    }
    
    /**
     * Get toolbar state
     */
    getState() {
        return {
            visible: this.isToolbarVisible,
            askPyriMode: this.isAskPyriMode,
            selectedText: this.selectedText,
            initialized: this.initialized
        };
    }
    
    /**
     * Destroy selection toolbar and cleanup
     */
    destroy() {
        if (this.toolbar) {
            this.toolbar.style.display = 'none';
        }
        
        this.lastRange = null;
        this.selectedText = '';
        this.isToolbarVisible = false;
        this.isAskPyriMode = false;
        this.initialized = false;
        
        log.info('[WritingWorkspaceSelectionToolbar] Selection toolbar destroyed');
    }
}

// Export for use in other modules
if (typeof module !== 'undefined' && module.exports) {
    module.exports = WritingWorkspaceSelectionToolbar;
} else {
    window.WritingWorkspaceSelectionToolbar = WritingWorkspaceSelectionToolbar;
}