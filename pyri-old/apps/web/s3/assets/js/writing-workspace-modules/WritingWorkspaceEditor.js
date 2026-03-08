/**
 * WritingWorkspaceEditor.js - Editor Module for Writing Workspace
 * 
 * Handles all editor functionality including Summernote initialization,
 * content management, word counting, and editor events.
 * 
 * Dependencies: jQuery, Summernote, EventBus.js, StateManager.js
 */

class WritingWorkspaceEditor {
    constructor(eventBus, stateManager) {
        this.eventBus = eventBus;
        this.stateManager = stateManager;
        this.editor = null;
        this.editorElement = null;
        this.initialized = false;

        this.init();
    }

    /**
     * Initialize the editor module
     */
    async init() {
        try {

            this.editorElement = $('#pyri-editor-demo');
            if (!this.editorElement.length) {
                throw new Error('Editor element not found');
            }

            // Initialize Summernote editor
            this.initializeSummernote();

            // Set up event listeners
            this.setupEventListeners();

            this.initialized = true;

            this.eventBus.emit(window.WritingWorkspaceEvents.EDITOR_INITIALIZED, {
                editor: this,
                timestamp: new Date()
            });


        } catch (error) {
            log.error('[WritingWorkspaceEditor] Failed to initialize editor:', error);
            throw error;
        }
    }

    /**
     * Initialize Summernote WYSIWYG editor
     */
    initializeSummernote() {
        this.editorElement.summernote({
            height: 'calc(100vh - 200px)', // Fill remaining height with space for toolbar and margin
            focus: true,
            placeholder: 'Write something...',
            disableResizeEditor: true, // Disable the resize bar
            toolbar: [
                ['style', ['style']],
                ['font', ['bold', 'italic', 'underline', 'clear']],
                ['fontname', ['fontname']],
                ['color', ['color']],
                ['para', ['ul', 'ol', 'paragraph']],
                ['table', ['table']],
                ['insert', ['link', 'picture', 'video']],
                ['view', ['fullscreen', 'codeview']]
            ],
            callbacks: {
                onChange: (contents, $editable) => {
                    this.handleContentChange(contents);
                },
                onKeyup: (e) => {
                    this.handleKeyUp(e);
                },
                onPaste: (e) => {
                    setTimeout(() => {
                        this.handleContentChange(this.getContent());
                    }, 100);
                },
                onFocus: () => {
                    this.handleFocus();
                },
                onBlur: () => {
                    this.handleBlur();
                }
            }
        });

        this.editor = this.editorElement.data('summernote');
    }

    /**
     * Set up event listeners
     */
    setupEventListeners() {
        // Listen for project content loading
        this.eventBus.on(window.WritingWorkspaceEvents.PROJECT_LOADED, (event) => {
            if (event.data.project && event.data.project.content) {
                this.setContent(event.data.project.content);
            }
        });

        // Listen for undo/redo commands
        this.eventBus.on('editor:undo', () => {
            this.undo();
        });

        this.eventBus.on('editor:redo', () => {
            this.redo();
        });

        // Listen for save commands
        this.eventBus.on('editor:save', () => {
            this.triggerSave();
        });
    }

    /**
     * Handle content changes
     */
    handleContentChange(contents) {
        if (!this.initialized) return;

        // Update word count
        this.updateWordCount(contents);

        // Get plain text version safely
        let plainText = '';
        try {
            if (typeof contents === 'string' && contents) {
                // Use DOM API to safely parse HTML content
                const tempDiv = document.createElement('div');
                tempDiv.innerHTML = contents;
                plainText = tempDiv.textContent || tempDiv.innerText || '';
            }
        } catch (error) {
            // If HTML parsing fails, treat as plain text
            plainText = typeof contents === 'string' ? contents : '';
            log.warn('[WritingWorkspaceEditor] Error parsing content for plain text:', error);
        }

        // Update state
        this.stateManager.setState('project.content', contents);
        this.stateManager.setState('project.content_plain', plainText);
        this.stateManager.setState('editor.dirty', true);

        // Emit content change event
        this.eventBus.emit(window.WritingWorkspaceEvents.CONTENT_CHANGED, {
            content: contents,
            content_plain: plainText,
            word_count: this.getWordCount(contents)
        });
    }

    /**
     * Handle key up events
     */
    handleKeyUp(e) {
        // Update word count on key up
        this.updateWordCount(this.getContent());

        // Emit selection change if selection changed
        const selection = this.getSelection();
        if (selection !== this.lastSelection) {
            this.lastSelection = selection;
            this.eventBus.emit(window.WritingWorkspaceEvents.EDITOR_SELECTION_CHANGED, {
                selection: selection
            });
        }
    }

    /**
     * Handle editor focus
     */
    handleFocus() {
        this.stateManager.setState('editor.focused', true);
        this.eventBus.emit(window.WritingWorkspaceEvents.EDITOR_FOCUS);
    }

    /**
     * Handle editor blur
     */
    handleBlur() {
        this.stateManager.setState('editor.focused', false);
        this.eventBus.emit(window.WritingWorkspaceEvents.EDITOR_BLUR);
    }

    /**
     * Update word count display
     */
    updateWordCount(content) {
        try {
            const wordCount = this.getWordCount(content);
            const wordCountElement = document.getElementById('word-count');
            if (wordCountElement) {
                wordCountElement.textContent = wordCount;
            }

            // Update state
            this.stateManager.setState('project.word_count', wordCount);
        } catch (error) {
            log.warn('[WritingWorkspaceEditor] Error updating word count:', error);
        }
    }

    /**
     * Get word count from content
     */
    getWordCount(content) {
        try {
            // Handle both HTML and plain text content safely
            let plainText;

            if (typeof content !== 'string' || !content) {
                return 0;
            }

            // Try to parse as HTML first
            try {
                // Create a temporary div to safely parse HTML
                const tempDiv = document.createElement('div');
                tempDiv.innerHTML = content;
                plainText = tempDiv.textContent || tempDiv.innerText || '';
            } catch (htmlError) {
                // If HTML parsing fails, treat as plain text
                plainText = content;
            }

            // Remove extra whitespace and count words
            const trimmed = plainText.trim();
            return trimmed ? trimmed.split(/\s+/).length : 0;

        } catch (error) {
            log.warn('[WritingWorkspaceEditor] Error counting words:', error);
            return 0;
        }
    }

    /**
     * Get current editor content
     */
    getContent() {
        return this.editorElement.summernote('code');
    }

    /**
     * Set editor content
     */
    setContent(content) {
        this.editorElement.summernote('code', content);
        this.updateWordCount(content);
    }

    /**
     * Get current selection
     */
    getSelection() {
        try {
            return this.editorElement.summernote('createRange');
        } catch (error) {
            return null;
        }
    }

    /**
     * Focus the editor
     */
    focus() {
        this.editorElement.summernote('focus');
    }

    /**
     * Undo last action
     */
    undo() {
        // Save current content before undo
        const contentBeforeUndo = this.getContent();
        
        // Perform undo
        this.editorElement.summernote('undo');
        
        // Check if content is empty after undo
        const contentAfterUndo = this.getContent().trim();
        if (!contentAfterUndo || contentAfterUndo === '<p><br></p>' || contentAfterUndo === '<br>' || contentAfterUndo === '') {
            // Restore original content
            this.editorElement.summernote('code', contentBeforeUndo);
            log.info('[WritingWorkspaceEditor] Undo resulted in empty content, restored original');
        }
    }
    
    /**
     * Redo last undone action
     */
    redo() {
        this.editorElement.summernote('redo');
    }

    /**
     * Trigger save
     */
    triggerSave() {
        this.eventBus.emit(window.WritingWorkspaceEvents.CONTENT_SAVED, {
            content: this.getContent(),
            timestamp: new Date()
        });
    }

    /**
     * Clear editor content
     */
    clear() {
        this.editorElement.summernote('code', '');
        this.updateWordCount('');
    }

    /**
     * Enable/disable editor
     */
    setEnabled(enabled) {
        if (enabled) {
            this.editorElement.summernote('enable');
        } else {
            this.editorElement.summernote('disable');
        }
    }

    /**
     * Handle resize events
     */
    handleResize() {
        // Summernote handles resize automatically
    }

    /**
     * Destroy editor and cleanup
     */
    destroy() {
        if (this.editorElement && this.editorElement.length) {
            this.editorElement.summernote('destroy');
        }
        this.editor = null;
        this.editorElement = null;
        this.initialized = false;

    }
}

// Export for use in other modules
if (typeof module !== 'undefined' && module.exports) {
    module.exports = WritingWorkspaceEditor;
} else {
    window.WritingWorkspaceEditor = WritingWorkspaceEditor;
}