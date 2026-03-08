/**
 * WritingWorkspaceOutline.js - Outline Module for Writing Workspace
 * 
 * Handles document outline functionality including outline generation,
 * item management, navigation, and outline-based document structure.
 * 
 * Dependencies: EventBus.js, StateManager.js
 */

class WritingWorkspaceOutline {
    constructor(eventBus, stateManager) {
        this.eventBus = eventBus;
        this.stateManager = stateManager;
        this.container = null;
        this.initialized = false;
        this.outlineItems = [];
        this.currentProjectId = null;
        this.apiClient = null;
        this.autoSaveTimeout = null;
        this.lastSavedOutline = null;
        
        // Configuration
        this.config = {
            autoSaveDelay: 3000, // 3 seconds after user stops making changes
            debounceDelay: 1000   // 1 second debounce for API calls
        };
        
        this.init();
    }
    
    /**
     * Initialize the outline module
     */
    async init() {
        try {
            log.info('[WritingWorkspaceOutline] Initializing outline...');
            
            this.container = document.querySelector('#outline-tab');
            if (!this.container) {
                throw new Error('Outline container not found');
            }
            
            // Initialize API client with singleton pattern
            if (typeof PyriAPIClient !== 'undefined' && PyriAPIClient.WritingWorkspaceApi) {
                this.apiClient = new PyriAPIClient.WritingWorkspaceApi(PyriAPIClient.ApiClient.instance);
                log.info('[WritingWorkspaceOutline] API client initialized');
            } else {
                log.warn('[WritingWorkspaceOutline] PyriAPIClient not available, outline persistence disabled');
            }
            
            // Set up event listeners
            this.setupEventListeners();
            
            // Initialize empty outline (will be populated by loaded data or content)
            this.initializeOutline();
            
            this.initialized = true;
            
            log.info('[WritingWorkspaceOutline] Outline initialized successfully');
            
        } catch (error) {
            log.error('[WritingWorkspaceOutline] Failed to initialize outline:', error);
            throw error;
        }
    }
    
    /**
     * Set up event listeners
     */
    setupEventListeners() {
        // Listen for content changes to auto-update outline
        this.eventBus.on(window.WritingWorkspaceEvents.CONTENT_CHANGED, (event) => {
            if (this.stateManager.getState('outline.auto_generate')) {
                this.updateOutlineFromContent(event.data.content);
            }
        });
        
        // Listen for project loads
        this.eventBus.on(window.WritingWorkspaceEvents.PROJECT_LOADED, (event) => {
            if (event.data.project) {
                this.currentProjectId = event.data.project.id;
                this.loadOutlineFromDatabase(this.currentProjectId).then(() => {
                    log.info('[WritingWorkspaceOutline] Outline loaded from database for project', this.currentProjectId);
                }).catch(error => {
                    log.warn('[WritingWorkspaceOutline] Failed to load outline from database, using default:', error);
                    // Fall back to sections if available
                    if (event.data.project.sections) {
                        this.loadOutline(event.data.project.sections);
                    }
                });
            }
        });
        
        // Listen for outline updates
        this.eventBus.on(window.WritingWorkspaceEvents.OUTLINE_UPDATED, (event) => {
            this.renderOutline(event.data.outline);
        });
        
        // Set up cursor position tracking
        this.setupCursorTracking();
    }
    
    /**
     * Set up cursor position tracking in the editor
     */
    setupCursorTracking() {
        // Throttle cursor tracking to avoid performance issues
        let cursorTrackingTimeout = null;
        
        const trackCursorPosition = () => {
            if (cursorTrackingTimeout) {
                clearTimeout(cursorTrackingTimeout);
            }
            
            cursorTrackingTimeout = setTimeout(() => {
                this.updateActiveOutlineItemFromCursor();
            }, 50); // Reduced to 50ms for more responsive tracking
        };
        
        // Track cursor position in editor (try both Summernote and direct editor)
        setTimeout(() => {
            // Try both possible editor containers
            const summernoteEditor = document.querySelector('.note-editable');
            const directEditor = document.getElementById('pyri-editor-demo');
            const editorContainer = summernoteEditor || directEditor;
            
            if (editorContainer) {
                // Track selection changes
                editorContainer.addEventListener('selectionchange', trackCursorPosition);
                editorContainer.addEventListener('click', trackCursorPosition);
                
                // Add immediate tracking for arrow keys (no debounce for better responsiveness)
                editorContainer.addEventListener('keydown', (event) => {
                    // Check if it's an arrow key
                    if (event.key === 'ArrowUp' || event.key === 'ArrowDown' || 
                        event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
                        // Update after cursor position changes (keydown fires before cursor moves)
                        setTimeout(() => this.updateActiveOutlineItemFromCursor(), 25);
                        trackCursorPosition();
                    }
                });
                
                // Also track keyup for arrow keys to catch any missed movements
                editorContainer.addEventListener('keyup', (event) => {
                    if (event.key === 'ArrowUp' || event.key === 'ArrowDown' || 
                        event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
                        // Immediate update on keyup (cursor has definitely moved by now)
                        setTimeout(() => this.updateActiveOutlineItemFromCursor(), 5);
                    }
                });
                
                // Also track scroll events to update during scrolling
                editorContainer.addEventListener('scroll', trackCursorPosition);
                
                log.info('[WritingWorkspaceOutline] Cursor tracking initialized on', editorContainer.id || editorContainer.className);
            } else {
                log.warn('[WritingWorkspaceOutline] No editor container found for cursor tracking');
            }
            
            // Also track on document level for selection changes
            document.addEventListener('selectionchange', () => {
                const selection = window.getSelection();
                if (selection.rangeCount > 0) {
                    const range = selection.getRangeAt(0);
                    const summernoteEditor = document.querySelector('.note-editable');
                    const directEditor = document.getElementById('pyri-editor-demo');
                    const editorContainer = summernoteEditor || directEditor;
                    
                    // Only track if selection is within any editor
                    if (editorContainer && (
                        editorContainer.contains(range.commonAncestorContainer) ||
                        range.commonAncestorContainer === editorContainer
                    )) {
                        trackCursorPosition();
                    }
                }
            });
        }, 1000); // Wait for editor to be fully initialized
    }
    
    /**
     * Update active outline item based on cursor position
     */
    updateActiveOutlineItemFromCursor() {
        try {
            // Try both possible editor containers
            const summernoteEditor = document.querySelector('.note-editable');
            const directEditor = document.getElementById('pyri-editor-demo');
            const editorContainer = summernoteEditor || directEditor;
            
            if (!editorContainer || this.outlineItems.length === 0) {
                return;
            }
            
            const selection = window.getSelection();
            if (selection.rangeCount === 0) {
                return;
            }
            
            const range = selection.getRangeAt(0);
            
            // Make sure selection is within the editor
            if (!(editorContainer.contains(range.commonAncestorContainer) || 
                  range.commonAncestorContainer === editorContainer)) {
                return;
            }
            
            // Find all headings in the editor
            const headings = Array.from(editorContainer.querySelectorAll('h1, h2, h3, h4, h5, h6'));
            if (headings.length === 0) {
                return;
            }
            
            // Get cursor position using DOM-aware method that handles empty lines
            const cursorPosition = this.getTextPositionOfCursor(range, editorContainer);
            
            let activeHeading = null;
            
            // Find which section/chapter the cursor is currently in
            // A section spans from a heading to just before the next heading (or end of document)
            for (let i = 0; i < headings.length; i++) {
                const currentHeading = headings[i];
                const nextHeading = headings[i + 1];
                
                // Get section start position
                const sectionStart = this.getTextPositionOfElement(currentHeading, editorContainer);
                
                // Get section end position 
                const sectionEnd = nextHeading 
                    ? this.getTextPositionOfElement(nextHeading, editorContainer)
                    : this.getTotalTextLength(editorContainer);
                
                // Check if cursor is within this section (from heading start to just before next heading)
                if (cursorPosition >= sectionStart && cursorPosition < sectionEnd) {
                    activeHeading = currentHeading;
                    break; // Found the section containing the cursor
                }
            }
            
            // If no heading was found before cursor, use the first heading
            if (!activeHeading && headings.length > 0) {
                activeHeading = headings[0];
            }
            
            // If we found an active heading, update the outline
            if (activeHeading) {
                const headingText = activeHeading.textContent.trim();
                const headingLevel = parseInt(activeHeading.tagName.charAt(1));
                
                // Find the matching outline item
                const matchingItem = this.outlineItems.find(item => 
                    item.title === headingText && item.level === headingLevel
                );
                
                if (matchingItem) {
                    this.setActiveOutlineItem(matchingItem);
                }
            }
        } catch (error) {
            log.warn('[WritingWorkspaceOutline] Error tracking cursor position:', error);
        }
    }
    
    /**
     * Get the position of cursor in document order (not visual position)
     */
    getCursorPositionInDocument(range) {
        // Try both possible editor containers
        const summernoteEditor = document.querySelector('.note-editable');
        const directEditor = document.getElementById('pyri-editor-demo');
        const editorContainer = summernoteEditor || directEditor;
        
        if (!editorContainer) return 0;
        
        // Create a range from start of editor to cursor position
        const startRange = document.createRange();
        startRange.setStart(editorContainer, 0);
        startRange.setEnd(range.startContainer, range.startOffset);
        
        // Count text content length up to cursor
        return startRange.toString().length;
    }
    
    /**
     * Get the position of an element in document order
     */
    getElementPositionInDocument(element) {
        // Try both possible editor containers
        const summernoteEditor = document.querySelector('.note-editable');
        const directEditor = document.getElementById('pyri-editor-demo');
        const editorContainer = summernoteEditor || directEditor;
        
        if (!editorContainer) return 0;
        
        // Create a range from start of editor to start of this element
        const range = document.createRange();
        range.setStart(editorContainer, 0);
        range.setEnd(element, 0);
        
        // Count text content length up to this element
        return range.toString().length;
    }
    
    /**
     * Get improved cursor position using DOM node walking
     */
    getImprovedCursorPosition(range, editorContainer) {
        try {
            const walker = document.createTreeWalker(
                editorContainer,
                NodeFilter.SHOW_TEXT | NodeFilter.SHOW_ELEMENT,
                null,
                false
            );
            
            let position = 0;
            let node;
            
            while (node = walker.nextNode()) {
                if (node === range.startContainer) {
                    return position + range.startOffset;
                }
                
                if (node.nodeType === Node.TEXT_NODE) {
                    if (editorContainer.contains(node) && 
                        this.isNodeBeforeInDocumentOrder(node, range.startContainer, editorContainer)) {
                        position += node.textContent.length;
                    }
                } else if (node.nodeType === Node.ELEMENT_NODE && node.tagName === 'BR') {
                    position += 1; // Count line breaks
                }
                
                // If we've passed the target node, break
                if (!this.isNodeBeforeInDocumentOrder(node, range.startContainer, editorContainer) &&
                    node !== range.startContainer) {
                    break;
                }
            }
            
            return position;
        } catch (error) {
            log.warn('[WritingWorkspaceOutline] Error in improved cursor position calculation, falling back:', error);
            return this.getCursorPositionInDocument(range);
        }
    }
    
    /**
     * Get improved element position using DOM node walking
     */
    getImprovedElementPosition(element, editorContainer) {
        try {
            const walker = document.createTreeWalker(
                editorContainer,
                NodeFilter.SHOW_TEXT | NodeFilter.SHOW_ELEMENT,
                null,
                false
            );
            
            let position = 0;
            let node;
            
            while (node = walker.nextNode()) {
                if (node === element) {
                    return position;
                }
                
                if (node.nodeType === Node.TEXT_NODE) {
                    if (this.isNodeBeforeInDocumentOrder(node, element, editorContainer)) {
                        position += node.textContent.length;
                    }
                } else if (node.nodeType === Node.ELEMENT_NODE && node.tagName === 'BR') {
                    if (this.isNodeBeforeInDocumentOrder(node, element, editorContainer)) {
                        position += 1; // Count line breaks
                    }
                }
                
                // If we've passed the target element, break
                if (!this.isNodeBeforeInDocumentOrder(node, element, editorContainer) &&
                    node !== element) {
                    break;
                }
            }
            
            return position;
        } catch (error) {
            log.warn('[WritingWorkspaceOutline] Error in improved element position calculation, falling back:', error);
            return this.getElementPositionInDocument(element);
        }
    }
    
    /**
     * Check if nodeA comes before nodeB in document order
     */
    isNodeBeforeInDocumentOrder(nodeA, nodeB, container) {
        if (!nodeA || !nodeB || !container) return false;
        
        // Use compareDocumentPosition for accurate ordering
        const position = nodeA.compareDocumentPosition(nodeB);
        return (position & Node.DOCUMENT_POSITION_FOLLOWING) !== 0;
    }
    
    /**
     * Check if cursor is after the given element (handles empty lines and complex DOM)
     */
    isCursorAfterElement(cursorNode, cursorOffset, element, editorContainer) {
        try {
            // Create range at the end of the element
            const elementEndRange = document.createRange();
            elementEndRange.selectNodeContents(element);
            elementEndRange.collapse(false); // Collapse to end
            
            // Create range at cursor position
            const cursorRange = document.createRange();
            cursorRange.setStart(cursorNode, cursorOffset);
            cursorRange.collapse(true);
            
            // Compare the ranges: if cursor range is after element end range, return true
            const comparison = cursorRange.compareBoundaryPoints(Range.START_TO_END, elementEndRange);
            return comparison >= 0; // 0 means equal position, >0 means cursor is after
            
        } catch (error) {
            log.warn('[WritingWorkspaceOutline] Error in isCursorAfterElement:', error);
            // Fallback to document position comparison
            return this.isNodeAfterInDocumentOrder(cursorNode, element);
        }
    }
    
    /**
     * Check if cursor is before the given element (handles empty lines and complex DOM)
     */
    isCursorBeforeElement(cursorNode, cursorOffset, element, editorContainer) {
        try {
            // Create range at the start of the element
            const elementStartRange = document.createRange();
            elementStartRange.setStartBefore(element);
            elementStartRange.collapse(true);
            
            // Create range at cursor position
            const cursorRange = document.createRange();
            cursorRange.setStart(cursorNode, cursorOffset);
            cursorRange.collapse(true);
            
            // Compare the ranges: if cursor range is before element start range, return true
            const comparison = cursorRange.compareBoundaryPoints(Range.START_TO_START, elementStartRange);
            return comparison < 0; // <0 means cursor is before element
            
        } catch (error) {
            log.warn('[WritingWorkspaceOutline] Error in isCursorBeforeElement:', error);
            // Fallback to document position comparison
            return this.isNodeBeforeInDocumentOrder(cursorNode, element);
        }
    }
    
    /**
     * Check if nodeA comes after nodeB in document order
     */
    isNodeAfterInDocumentOrder(nodeA, nodeB) {
        if (!nodeA || !nodeB) return false;
        
        const position = nodeA.compareDocumentPosition(nodeB);
        return (position & Node.DOCUMENT_POSITION_PRECEDING) !== 0;
    }
    
    /**
     * Get text position of cursor that handles empty lines correctly
     */
    getTextPositionOfCursor(range, editorContainer) {
        let position = 0;
        const walker = document.createTreeWalker(
            editorContainer,
            NodeFilter.SHOW_TEXT | NodeFilter.SHOW_ELEMENT,
            null,
            false
        );
        
        let node;
        while (node = walker.nextNode()) {
            if (node === range.startContainer) {
                return position + range.startOffset;
            }
            
            if (node.nodeType === Node.TEXT_NODE) {
                position += node.textContent.length;
            } else if (node.nodeType === Node.ELEMENT_NODE) {
                // Count empty line elements (br, empty p, empty div) as 1 character
                if (node.tagName === 'BR' || 
                    (node.tagName === 'P' && node.textContent.trim() === '') ||
                    (node.tagName === 'DIV' && node.textContent.trim() === '')) {
                    position += 1;
                }
            }
        }
        
        return position;
    }
    
    /**
     * Get text position of element that handles empty lines correctly
     */
    getTextPositionOfElement(element, editorContainer) {
        let position = 0;
        const walker = document.createTreeWalker(
            editorContainer,
            NodeFilter.SHOW_TEXT | NodeFilter.SHOW_ELEMENT,
            null,
            false
        );
        
        let node;
        while (node = walker.nextNode()) {
            if (node === element) {
                return position;
            }
            
            if (node.nodeType === Node.TEXT_NODE) {
                position += node.textContent.length;
            } else if (node.nodeType === Node.ELEMENT_NODE) {
                // Count empty line elements as 1 character
                if (node.tagName === 'BR' || 
                    (node.tagName === 'P' && node.textContent.trim() === '') ||
                    (node.tagName === 'DIV' && node.textContent.trim() === '')) {
                    position += 1;
                }
            }
        }
        
        return position;
    }
    
    /**
     * Get total text length that handles empty lines correctly
     */
    getTotalTextLength(editorContainer) {
        let position = 0;
        const walker = document.createTreeWalker(
            editorContainer,
            NodeFilter.SHOW_TEXT | NodeFilter.SHOW_ELEMENT,
            null,
            false
        );
        
        let node;
        while (node = walker.nextNode()) {
            if (node.nodeType === Node.TEXT_NODE) {
                position += node.textContent.length;
            } else if (node.nodeType === Node.ELEMENT_NODE) {
                // Count empty line elements as 1 character
                if (node.tagName === 'BR' || 
                    (node.tagName === 'P' && node.textContent.trim() === '') ||
                    (node.tagName === 'DIV' && node.textContent.trim() === '')) {
                    position += 1;
                }
            }
        }
        
        return position;
    }
    
    /**
     * Set active outline item without triggering scroll
     */
    setActiveOutlineItem(item) {
        if (!this.container) return;
        
        // Find currently active item
        const currentActive = this.container.querySelector('.outline-item.active');
        const targetElement = this.container.querySelector(`[data-item-id="${item.id}"]`);
        
        // Only update if it's a different item
        if (currentActive && targetElement && currentActive === targetElement) {
            return; // Already active
        }
        
        // Remove active class from all items
        this.container.querySelectorAll('.outline-item').forEach(i => {
            i.classList.remove('active');
        });
        
        // Add active class to target item
        if (targetElement) {
            targetElement.classList.add('active');
            
            // Update state
            this.stateManager.setState('outline.selected_item', item);
            
            // Emit selection event (but don't trigger scroll)
            this.eventBus.emit(window.WritingWorkspaceEvents.OUTLINE_ITEM_SELECTED, {
                item: item,
                element: targetElement,
                source: 'cursor'
            });
            
            // Active item updated silently
        }
    }
    
    /**
     * Initialize empty outline
     */
    initializeOutline() {
        this.outlineItems = [];
        
        // Clear container
        if (this.container) {
            this.container.innerHTML = '';
        }
        
        // Update state
        this.stateManager.setState('outline.items', []);
    }
    
    /**
     * Render outline items in the container - Google Docs style with indentation
     */
    renderOutline(items) {
        if (!this.container) return;
        
        // Clear existing items
        this.container.innerHTML = '';
        
        items.forEach((item, index) => {
            const div = document.createElement('div');
            const level = item.level || 1;
            
            div.className = `outline-item outline-level-${level} ${index === 0 ? 'active' : ''}`;
            div.setAttribute('data-item-id', item.id || `item-${index}`);
            div.setAttribute('data-level', level);
            
            // Clean title text (remove HTML tags if present)
            const cleanTitle = item.title ? item.title.replace(/<[^>]*>/g, '').trim() : 'Untitled';
            
            div.innerHTML = `
                <div class="outline-title">${cleanTitle}</div>
            `;
            
            // Add click handler
            div.addEventListener('click', () => {
                this.selectItem(item, div);
            });
            
            this.container.appendChild(div);
        });
    }
    
    /**
     * Select an outline item
     */
    selectItem(item, element) {
        // Remove active class from all items
        this.container.querySelectorAll('.outline-item').forEach(i => {
            i.classList.remove('active');
        });
        
        // Add active class to selected item
        element.classList.add('active');
        
        // Update state
        this.stateManager.setState('outline.selected_item', item);
        
        // Scroll to the heading in the editor
        this.scrollToHeading(item);
        
        // Emit selection event
        this.eventBus.emit(window.WritingWorkspaceEvents.OUTLINE_ITEM_SELECTED, {
            item: item,
            element: element
        });
        
        // Item selected
    }
    
    /**
     * Update outline from content
     */
    updateOutlineFromContent(content) {
        try {
            const headings = this.extractHeadingsFromContent(content);
            
            // Always merge with existing manual items (even if no headings found)
            // This ensures auto-generated items are removed when all headings are deleted
            const mergedOutline = this.mergeAutoGeneratedWithPersisted(headings, this.outlineItems);
            this.outlineItems = mergedOutline;
            this.renderOutline(mergedOutline);
            
            // Update state
            this.stateManager.setState('outline.items', mergedOutline);
            
            // Auto-save to database with debouncing
            this.scheduleAutoSave();
            
            // Emit update event
            this.eventBus.emit(window.WritingWorkspaceEvents.OUTLINE_UPDATED, {
                outline: mergedOutline,
                source: 'content'
            });
        } catch (error) {
            log.error('[WritingWorkspaceOutline] Failed to update outline from content:', error);
        }
    }
    
    /**
     * Extract headings from HTML content
     */
    extractHeadingsFromContent(content) {
        const parser = new DOMParser();
        const doc = parser.parseFromString(content, 'text/html');
        const headings = [];
        
        const headingElements = doc.querySelectorAll('h1, h2, h3, h4, h5, h6');
        headingElements.forEach((heading, index) => {
            const level = parseInt(heading.tagName.charAt(1));
            const title = heading.textContent.trim();
            
            if (title) {
                // Generate a unique identifier for the heading
                const headingId = `heading-${index}-${Date.now()}`;
                
                // Add data attribute to the heading in the actual editor
                // This will be used for scrolling
                heading.setAttribute('data-outline-id', headingId);
                
                headings.push({
                    id: headingId,
                    title: title,
                    desc: null, // Don't generate description here - let merge function preserve existing ones
                    level: level,
                    type: this.classifyHeading(title),
                    content_selector: headingId // Store for scrolling reference
                });
            }
        });
        
        return headings;
    }
    
    /**
     * Generate description for heading - Google Docs style (no generic labels)
     */
    generateDescription(title, level) {
        // In Google Docs style, we don't add generic descriptions
        // The hierarchy is shown through indentation, not labels
        return '';
    }
    
    /**
     * Classify heading type based on content
     */
    classifyHeading(text) {
        const lowerText = text.toLowerCase();
        
        if (lowerText.includes('introduction') || lowerText.includes('intro')) {
            return 'introduction';
        } else if (lowerText.includes('conclusion') || lowerText.includes('summary')) {
            return 'conclusion';
        } else if (lowerText.includes('method') || lowerText.includes('approach')) {
            return 'methodology';
        } else if (lowerText.includes('result') || lowerText.includes('finding')) {
            return 'results';
        } else if (lowerText.includes('background') || lowerText.includes('literature')) {
            return 'background';
        } else if (lowerText.includes('discussion') || lowerText.includes('analysis')) {
            return 'discussion';
        } else {
            return 'content';
        }
    }
    
    /**
     * Add new outline item
     */
    addItem(title, desc = '', level = 1) {
        const newItem = {
            id: `item-${Date.now()}`,
            title: title,
            description: desc, // Use 'description' for API consistency
            level: level,
            type: this.classifyHeading(title),
            sort_order: this.outlineItems.length,
            is_auto_generated: false
        };
        
        this.outlineItems.push(newItem);
        this.renderOutline(this.outlineItems);
        
        // Update state
        this.stateManager.setState('outline.items', this.outlineItems);
        
        // Auto-save to database
        this.scheduleAutoSave();
        
        // Emit update event
        this.eventBus.emit(window.WritingWorkspaceEvents.OUTLINE_UPDATED, {
            outline: this.outlineItems,
            source: 'manual',
            action: 'add',
            item: newItem
        });
        
        return newItem;
    }
    
    /**
     * Remove outline item
     */
    removeItem(itemId) {
        const index = this.outlineItems.findIndex(item => item.id === itemId);
        if (index !== -1) {
            const removedItem = this.outlineItems.splice(index, 1)[0];
            this.renderOutline(this.outlineItems);
            
            // Update state
            this.stateManager.setState('outline.items', this.outlineItems);
            
            // Delete from database if we have API client and project ID
            if (this.apiClient && this.currentProjectId) {
                this.deleteOutlineItemFromDatabase(itemId);
            }
            
            // Emit update event
            this.eventBus.emit(window.WritingWorkspaceEvents.OUTLINE_UPDATED, {
                outline: this.outlineItems,
                source: 'manual',
                action: 'remove',
                item: removedItem
            });
            
            return removedItem;
        }
        return null;
    }
    
    /**
     * Load outline from data
     */
    loadOutline(items) {
        this.outlineItems = items;
        this.renderOutline(items);
        
        // Update state
        this.stateManager.setState('outline.items', items);
    }
    
    /**
     * Get current outline items
     */
    getOutline() {
        return this.outlineItems;
    }
    
    /**
     * Get selected item
     */
    getSelectedItem() {
        return this.stateManager.getState('outline.selected_item');
    }
    
    /**
     * Toggle auto-generation
     */
    setAutoGenerate(enabled) {
        this.stateManager.setState('outline.auto_generate', enabled);
    }
    
    /**
     * Scroll to heading in the editor
     */
    scrollToHeading(item) {
        try {
            // Try both possible editor containers
            const summernoteEditor = document.querySelector('.note-editable');
            const directEditor = document.getElementById('pyri-editor-demo');
            const editorContainer = summernoteEditor || directEditor;
            
            if (!editorContainer) {
                log.warn('[WritingWorkspaceOutline] Editor container not found');
                return;
            }
            
            // Search for headings with matching text
            const headings = editorContainer.querySelectorAll('h1, h2, h3, h4, h5, h6');
            let targetHeading = null;
            
            // First try to find by data-outline-id if available
            if (item.content_selector) {
                targetHeading = editorContainer.querySelector(`[data-outline-id="${item.content_selector}"]`);
            }
            
            // If not found by ID, search by text content and level
            if (!targetHeading) {
                for (let heading of headings) {
                    const headingText = heading.textContent.trim();
                    const headingLevel = parseInt(heading.tagName.charAt(1));
                    
                    if (headingText === item.title && headingLevel === (item.level || 1)) {
                        targetHeading = heading;
                        // Add data attribute for future reference
                        if (item.content_selector) {
                            heading.setAttribute('data-outline-id', item.content_selector);
                        }
                        break;
                    }
                }
            }
            
            if (targetHeading) {
                // Scroll the heading into view
                targetHeading.scrollIntoView({
                    behavior: 'smooth',
                    block: 'start',
                    inline: 'nearest'
                });
                
                // Add a visual highlight effect
                targetHeading.classList.add('outline-highlight');
                setTimeout(() => {
                    targetHeading.classList.remove('outline-highlight');
                }, 2000);
                
                // Set focus to the editor at this position
                if (window.$ && window.$.summernote) {
                    // Get the Summernote instance
                    const $editor = $('#pyri-editor-demo');
                    if ($editor.length) {
                        // Create a range at the heading
                        const range = document.createRange();
                        range.selectNodeContents(targetHeading);
                        range.collapse(false); // Collapse to end of heading
                        
                        // Set the selection
                        const selection = window.getSelection();
                        selection.removeAllRanges();
                        selection.addRange(range);
                        
                        // Focus the editor
                        $editor.summernote('focus');
                    }
                }
                
                // Scrolled to heading
            } else {
                log.warn('[WritingWorkspaceOutline] Heading not found in editor:', item.title);
            }
        } catch (error) {
            log.error('[WritingWorkspaceOutline] Failed to scroll to heading:', error);
        }
    }
    
    /**
     * Load outline from database
     */
    async loadOutlineFromDatabase(projectId) {
        if (!this.apiClient || !projectId) {
            log.warn('[WritingWorkspaceOutline] Cannot load outline: missing API client or project ID');
            return;
        }
        
        try {
            const response = await this.apiClient.getProjectOutline(projectId);
            
            if (response && response.outline) {
                this.outlineItems = response.outline.map(item => ({
                    ...item,
                    desc: item.description // Map description to desc for backward compatibility
                }));
                this.lastSavedOutline = JSON.stringify(this.outlineItems);
                this.renderOutline(this.outlineItems);
                
                // Update state
                this.stateManager.setState('outline.items', this.outlineItems);
                
                log.info('[WritingWorkspaceOutline] Loaded', this.outlineItems.length, 'outline items from database');
                
                // Emit loaded event
                this.eventBus.emit(window.WritingWorkspaceEvents.OUTLINE_LOADED, {
                    outline: this.outlineItems,
                    source: 'database'
                });
            }
        } catch (error) {
            log.error('[WritingWorkspaceOutline] Failed to load outline from database:', error);
            throw error;
        }
    }
    
    /**
     * Save outline to database
     */
    async saveOutlineToDatabase() {
        if (!this.apiClient || !this.currentProjectId) {
            log.warn('[WritingWorkspaceOutline] Cannot save outline: missing API client or project ID');
            return;
        }
        
        // Check if outline has changed
        const currentOutlineStr = JSON.stringify(this.outlineItems);
        if (currentOutlineStr === this.lastSavedOutline) {
            // Outline unchanged, skipping save
            return;
        }
        
        try {
            const outlineRequest = {
                project_id: this.currentProjectId,
                outline: this.outlineItems.map((item, index) => ({
                    id: item.id,
                    title: item.title,
                    description: item.desc || item.description || '',
                    level: item.level || 1,
                    type: item.type || 'content',
                    sort_order: item.sort_order !== undefined ? item.sort_order : index,
                    is_auto_generated: item.is_auto_generated || false,
                    content_selector: item.content_selector || null
                })),
                merge_mode: 'replace'
            };
            
            const response = await this.apiClient.saveProjectOutline(outlineRequest);
            
            if (response && response.success) {
                this.lastSavedOutline = currentOutlineStr;
                log.info('[WritingWorkspaceOutline] Outline saved to database:', response.items_saved, 'items');
                
                // Emit saved event
                this.eventBus.emit(window.WritingWorkspaceEvents.OUTLINE_SAVED, {
                    outline: this.outlineItems,
                    source: 'database',
                    items_saved: response.items_saved
                });
            }
        } catch (error) {
            log.error('[WritingWorkspaceOutline] Failed to save outline to database:', error);
            
            // Emit error event
            this.eventBus.emit(window.WritingWorkspaceEvents.OUTLINE_SYNC_ERROR, {
                error: error,
                action: 'save'
            });
        }
    }
    
    /**
     * Delete outline item from database
     */
    async deleteOutlineItemFromDatabase(itemId) {
        if (!this.apiClient || !this.currentProjectId) {
            log.warn('[WritingWorkspaceOutline] Cannot delete outline item: missing API client or project ID');
            return;
        }
        
        try {
            const response = await this.apiClient.deleteOutlineItem(this.currentProjectId, itemId);
            
            if (response && response.success) {
                log.info('[WritingWorkspaceOutline] Outline item deleted from database:', itemId);
            }
        } catch (error) {
            log.error('[WritingWorkspaceOutline] Failed to delete outline item from database:', error);
            
            // Emit error event
            this.eventBus.emit(window.WritingWorkspaceEvents.OUTLINE_SYNC_ERROR, {
                error: error,
                action: 'delete',
                item_id: itemId
            });
        }
    }
    
    /**
     * Schedule auto-save with debouncing
     */
    scheduleAutoSave() {
        // Clear existing timeout
        if (this.autoSaveTimeout) {
            clearTimeout(this.autoSaveTimeout);
        }
        
        // Schedule new auto-save
        this.autoSaveTimeout = setTimeout(() => {
            this.saveOutlineToDatabase();
        }, this.config.autoSaveDelay);
    }
    
    /**
     * Merge auto-generated headings with existing persisted items
     */
    mergeAutoGeneratedWithPersisted(autoGenerated, persisted) {
        const merged = [];
        const persistedMap = new Map();
        const persistedByTitle = new Map();
        const autoGeneratedTitles = new Set();
        
        // Create a set of auto-generated titles for quick lookup
        autoGenerated.forEach(item => {
            autoGeneratedTitles.add(`${item.title}-${item.level}`);
        });
        
        // Map existing persisted items by ID and title/level combination
        persisted.forEach(item => {
            persistedMap.set(item.id, item);
            // Map by title+level for both auto-generated AND manual items to preserve descriptions
            const key = `${item.title}-${item.level}`;
            persistedByTitle.set(key, item);
        });
        
        // Add auto-generated items, preserving descriptions from ANY existing items (not just auto-generated)
        autoGenerated.forEach((item, index) => {
            const titleKey = `${item.title}-${item.level}`;
            const existingItem = persistedByTitle.get(titleKey);
            
            // Check both desc and description fields, prioritizing existing data
            let finalDesc = '';
            let finalDescription = '';
            
            if (existingItem) {
                // Preserve existing descriptions from either field - use the first non-empty one found
                finalDesc = existingItem.desc || existingItem.description;
                finalDescription = existingItem.description || existingItem.desc;
                
                // If we have any existing description, use it (even if empty string was intentionally set)
                if (finalDesc !== undefined && finalDesc !== null) {
                    // Keep the existing description as-is
                } else if (finalDescription !== undefined && finalDescription !== null) {
                    finalDesc = finalDescription;
                } else {
                    // Only generate if no description exists at all
                    finalDesc = this.generateDescription(item.title, item.level);
                    finalDescription = finalDesc;
                }
            } else {
                // No existing item, generate new description
                finalDesc = this.generateDescription(item.title, item.level);
                finalDescription = finalDesc;
            }
            
            // Ensure we have string values
            finalDesc = finalDesc || '';
            finalDescription = finalDescription || '';
            
            merged.push({
                ...item,
                sort_order: index,
                is_auto_generated: true,
                desc: finalDesc,
                description: finalDescription
            });
        });
        
        // Add persisted manual items (non-auto-generated), but ONLY if they still exist in content OR are manual
        persisted.forEach(item => {
            const titleKey = `${item.title}-${item.level}`;
            
            // Keep manual items (non-auto-generated) regardless of whether they exist in content
            // Remove auto-generated items that no longer exist in content
            if (!item.is_auto_generated || autoGeneratedTitles.has(titleKey)) {
                // Only add if not already added above
                const alreadyAdded = merged.some(mergedItem => 
                    mergedItem.title === item.title && mergedItem.level === item.level
                );
                
                if (!alreadyAdded) {
                    merged.push({
                        ...item,
                        sort_order: item.sort_order || merged.length
                    });
                }
            }
        });
        
        // Sort by sort_order
        merged.sort((a, b) => (a.sort_order || 0) - (b.sort_order || 0));
        
        return merged;
    }
    
    /**
     * Handle resize events
     */
    handleResize() {
        // Outline doesn't need specific resize handling
        log.info('[WritingWorkspaceOutline] Handling resize');
    }
    
    /**
     * Destroy outline and cleanup
     */
    destroy() {
        // Clear auto-save timeout
        if (this.autoSaveTimeout) {
            clearTimeout(this.autoSaveTimeout);
            this.autoSaveTimeout = null;
        }
        
        // Save any pending changes before destroying
        if (this.apiClient && this.currentProjectId && this.outlineItems.length > 0) {
            this.saveOutlineToDatabase().catch(error => {
                log.warn('[WritingWorkspaceOutline] Failed to save outline during destroy:', error);
            });
        }
        
        this.outlineItems = [];
        this.initialized = false;
        this.currentProjectId = null;
        this.apiClient = null;
        this.lastSavedOutline = null;
        
        if (this.container) {
            this.container.innerHTML = '';
        }
        
        log.info('[WritingWorkspaceOutline] Outline destroyed');
    }
}

// Export for use in other modules
if (typeof module !== 'undefined' && module.exports) {
    module.exports = WritingWorkspaceOutline;
} else {
    window.WritingWorkspaceOutline = WritingWorkspaceOutline;
}