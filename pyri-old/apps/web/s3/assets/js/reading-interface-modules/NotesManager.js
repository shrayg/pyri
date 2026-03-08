/**
 * NotesManager - Handles highlights, notes, and annotations
 */
export class NotesManager {
    constructor(readingInterface, readingApi) {
        this.readingInterface = readingInterface;
        this.readingApi = readingApi;
        this.notes = [];
        this._selectedText = '';
        this.selectedRange = null;
        this.selectedCharacterStart = 0;
        this.selectedCharacterEnd = 0;
        this.currentFilter = 'all';
        this.autoFocusNoteId = null; // Track which note should be auto-focused after creation
        this.autoFocusHighlightId = null; // Track which highlight should be auto-focused (for new/deleted notes)

        this.initializeResizeListener();
    }
    
    get selectedText() {
        return this._selectedText;
    }
    
    set selectedText(value) {
        this._selectedText = value;
    }
    
    initializeResizeListener() {
        // Add resize listener to refresh note display modes when viewport changes
        this._resizeTimeout = null;
        window.addEventListener('resize', () => {
            // Debounce resize events to avoid excessive recalculations
            clearTimeout(this._resizeTimeout);
            this._resizeTimeout = setTimeout(() => {
                if (!this._isRefreshingDisplayModes && !this._isUpdatingPositions) {
                    this.refreshAllNoteDisplayModes();
                }
            }, 250);
        }, { passive: true });
    }

    // V1's positioning logic
    calculateAvailableSpace() {
        const bookContent = document.getElementById('book-content') || document.querySelector('.book-content');
        let contentRight = window.innerWidth;
        let maxRightPosition = window.innerWidth;
        let availableSpace = 0;
        
        if (bookContent) {
            const contentRect = bookContent.getBoundingClientRect();
            contentRight = contentRect.right;
            
            // Check if right pane is open
            const rightPane = document.getElementById('right-pane');
            const isRightPaneOpen = rightPane && !rightPane.classList.contains('collapsed');
            
            if (isRightPaneOpen) {
                const rightPaneRect = rightPane.getBoundingClientRect();
                maxRightPosition = rightPaneRect.left;
            }
            
            availableSpace = maxRightPosition - contentRight;
        }
        
        const result = {
            contentRight,
            maxRightPosition,
            availableSpace,
            hasEnoughSpace: availableSpace >= 150  // Minimum space needed for floating notes like V1
        };
        
        return result;
    }

    removeDuplicateBubbleIcons() {
        // Find all mobile note icons and group them by note ID
        const bubbleIcons = document.querySelectorAll('.mobile-note-icon');
        const seenNoteIds = new Set();
        const duplicatesToRemove = [];

        bubbleIcons.forEach(icon => {
            const noteId = icon.dataset.noteId;
            if (seenNoteIds.has(noteId)) {
                // This is a duplicate
                duplicatesToRemove.push(icon);
            } else {
                seenNoteIds.add(noteId);
            }
        });

        // Remove duplicates
        duplicatesToRemove.forEach(icon => {
            log.info('Removing duplicate bubble icon for note ID:', icon.dataset.noteId);
            icon.remove();
        });

        if (duplicatesToRemove.length > 0) {
            log.info(`Cleaned up ${duplicatesToRemove.length} duplicate bubble icons`);
        }
    }


    async loadNotes() {
        try {
            // Use ReadingApi to get notes
            const data = await this.readingApi.readingInterfaceGet('get_notes', this.readingInterface.bookId);
            
            if (data.success) {
                // Handle the API returning {notes: [...]} format
                this.notes = (data.data && data.data.notes) ? data.data.notes : [];
                
                // Debug: Log loaded notes to see their content
                this.notes.forEach(note => {
                });
                
                // Clean up any duplicate mobile note icons before rendering
                this.removeDuplicateBubbleIcons();
                
                this.renderNotes();
                await this.restoreAllHighlights();
            }
        } catch (error) {
            log.error('Error loading notes:', error);
        }
    }

    async restoreAllHighlights() {
        const loadedChapters = Array.from(this.readingInterface.chapterManager.loadedChapters);
        
        
        if (loadedChapters.length === 0) {
            // Set up a retry mechanism
            setTimeout(() => {
                this.restoreAllHighlights();
            }, 1000);
            return;
        }
        
        for (const chapterNumber of loadedChapters) {
            await this.restoreHighlightsForChapter(chapterNumber);
        }
        
        // Also check if there are notes for chapters that aren't loaded yet
        const notesChapters = [...new Set(this.notes.map(n => parseInt(n.chapter_number)))];
        const missingChapters = notesChapters.filter(ch => !loadedChapters.includes(ch));
        if (missingChapters.length > 0) {
            // Set up delayed restoration for when these chapters load
            setTimeout(() => {
                this.restoreAllHighlights();
            }, 2000);
        }
    }

    async restoreHighlightsForChapter(chapterNumber) {
        // Ensure this.notes is always an array
        if (!Array.isArray(this.notes)) {
            log.warn('this.notes is not an array in restoreHighlightsForChapter:', this.notes);
            this.notes = [];
        }
        
        const chapterNotes = this.notes.filter(note => {
            const matchesChapter = note.chapter_number == chapterNumber; // Use == to handle string/number conversion
            const isNoteWithHighlight = note.note_type === 'highlight' || note.note_type === 'note';
            return matchesChapter && isNoteWithHighlight;
        });
        

        for (const note of chapterNotes) {
            this.restoreHighlight(note);
        }
    }

    restoreHighlight(noteData) {
        const chapterContainer = document.querySelector(`[data-chapter-number="${noteData.chapter_number}"]`);
        if (!chapterContainer) return;

        // Check if highlight already exists using data-highlight-id
        const highlightId = noteData.highlight_id;
        const existingHighlight = document.querySelector(`[data-highlight-id="${highlightId}"]`);
        if (existingHighlight) {
            // Highlight already exists, but check if we need to create floating note/bubble icon
            if (noteData.note_text && noteData.note_text.trim()) {
                // Check if floating note or bubble icon already exists for this note
                const existingFloatingNote = this.getFloatingNote(noteData.id);
                const existingBubbleIcon = this.getBubbleIcon(noteData.id);
                
                
                if (!existingFloatingNote && !existingBubbleIcon) {
                    this.createFloatingNote(noteData, existingHighlight);
                }
            }
            return;
        }

        try {
            // Use the original's single method approach for highlight restoration
            const highlightElement = this.highlightByCharacterPosition(
                chapterContainer,
                noteData.character_start,
                noteData.character_end,
                noteData.highlight_color,
                noteData
            );

            if (highlightElement) {
                // If this highlight has an associated note with text, display it
                if (noteData.note_text && noteData.note_text.trim()) {
                    this.createFloatingNote(noteData, highlightElement);
                }
            }
        } catch (error) {
            log.warn('Error restoring highlight:', error, noteData);
        }
    }

    highlightTextRange(textNodes, startOffset, endOffset, color, noteData) {
        const range = document.createRange();
        let rangeStartSet = false;

        for (const textNodeInfo of textNodes) {
            const nodeStart = textNodeInfo.startOffset;
            const nodeEnd = textNodeInfo.endOffset;

            if (startOffset < nodeEnd && endOffset > nodeStart) {
                const relativeStart = Math.max(0, startOffset - nodeStart);
                const relativeEnd = Math.min(textNodeInfo.node.textContent.length, endOffset - nodeStart);

                if (!rangeStartSet) {
                    range.setStart(textNodeInfo.node, relativeStart);
                    rangeStartSet = true;
                }
                
                if (endOffset <= nodeEnd) {
                    range.setEnd(textNodeInfo.node, relativeEnd);
                    break;
                }
            }
        }

        if (rangeStartSet) {
            this.applyHighlightToRange(range, color, noteData);
        }
    }

    // Copy exact method from original implementation
    highlightByCharacterPosition(containerNode, startPos, endPos, color, noteData) {
        // Guard against NULL or invalid positions
        if (startPos === null || endPos === null || startPos === undefined || endPos === undefined) {
            log.warn('Skipping highlight due to NULL positions:', startPos, endPos);
            return null;
        }

        // Fix for legacy notes with incorrect character positions
        if (noteData && noteData.selected_text) {
            const calculatedLength = endPos - startPos;
            const expectedLength = noteData.selected_text.length;

            if (calculatedLength !== expectedLength && expectedLength > 0) {
                endPos = startPos + expectedLength;
            }
        }

        // Get the expected text content using the same logic as position calculation
        const targetText = this.getTextContentByPosition(containerNode, startPos, endPos);

        if (!targetText) {
            log.warn('No text found at character positions', startPos, endPos);
            return null;
        }

        // Create a range at the specified character positions
        const range = this.createRangeFromCharacterPositions(containerNode, startPos, endPos);
        if (!range) {
            log.warn('Could not create range for positions', startPos, endPos);
            return null;
        }

        // Use shared highlighting method for both creation and restoration
        return this.createHighlightSpans(range, color, noteData);
    }

    createHighlightSpans(range, color, noteData) {
        // Create individual spans within each text node (proper inner span approach)
        const highlightId = noteData.highlight_id;
        const highlightedSpans = [];
        
        // Get all text nodes that intersect with the range
        const startContainer = range.startContainer;
        const endContainer = range.endContainer;
        const commonAncestor = range.commonAncestorContainer;
        
        // Simplified approach: get all text nodes and filter them
        const walker = document.createTreeWalker(
            commonAncestor,
            NodeFilter.SHOW_TEXT,
            null,
            false
        );
        
        // Collect all text nodes, then filter by range intersection
        const allTextNodes = [];
        let node;
        while (node = walker.nextNode()) {
            allTextNodes.push(node);
        }
        
        // Filter to only nodes that are actually within our range
        const textNodes = [];
        
        // For simple case (single text node), handle directly
        if (startContainer === endContainer && startContainer.nodeType === Node.TEXT_NODE) {
            textNodes.push(startContainer);
        } else {
            // For complex cases, check each text node
            allTextNodes.forEach(textNode => {
                if (this.isTextNodeInRange(textNode, range)) {
                    textNodes.push(textNode);
                }
            });
        }
        
        // Process each text node
        textNodes.forEach((textNode, index) => {
            try {
                let startOffset = 0;
                let endOffset = textNode.textContent.length;
                
                // Adjust offsets for start and end nodes
                if (textNode === startContainer) {
                    startOffset = range.startOffset;
                }
                if (textNode === endContainer) {
                    endOffset = range.endOffset;
                }
                
                // Only create highlight if there's content to highlight
                if (startOffset < endOffset) {                    
                    if (startOffset === 0 && endOffset === textNode.textContent.length) {
                        // Highlight entire text node
                        this.wrapEntireTextNode(textNode, color, highlightId, noteData, highlightedSpans);
                    } else {
                        // Highlight partial text node
                        this.wrapPartialTextNode(textNode, startOffset, endOffset, color, highlightId, noteData, highlightedSpans);
                    }
                }
            } catch (error) {
                log.warn('Error processing text node:', error, textNode);
            }
        });
        
        return highlightedSpans[0] || null;
    }
    
    wrapEntireTextNode(textNode, color, highlightId, noteData, spanArray) {
        const span = document.createElement('span');
        span.className = `highlight-${color}`;
        span.dataset.highlightId = highlightId;
        span.dataset.highlightColor = color;
        span.dataset.selectedText = textNode.textContent;
        span.style.cursor = 'pointer';
        span.title = '';

        // Set data-has-note and data-note-id attributes if the note has text content
        if (noteData && noteData.note_text && noteData.note_text.trim()) {
            span.dataset.hasNote = 'true';
            span.dataset.noteId = noteData.id;

            // Create bubble icon for the note (unless suppressed for new highlight creation)
            if (!noteData._suppressBubbleIcon) {
                setTimeout(() => {
                    this.createBubbleIcon(noteData);
                }, 10);
            }
        }

        // Replace text node with span containing the text node
        const parent = textNode.parentNode;
        parent.insertBefore(span, textNode);
        span.appendChild(textNode);
        
        // Add click handler
        span.addEventListener('click', (e) => {
            e.stopPropagation();
            this.handleHighlightClick(noteData, span, e);
        });
        
        // Inherit exact styling from parent element - apply after DOM insertion
        this.inheritParentStyles(span, textNode.parentNode);
        
        // Also re-apply styles after a short delay to ensure they stick
        setTimeout(() => {
            this.inheritParentStyles(span, textNode.parentNode);
        }, 10);
        
        // Set up persistent style monitoring to prevent overrides
        this.setupStyleProtection(span, textNode.parentNode);
        
        spanArray.push(span);
    }
    
    wrapPartialTextNode(textNode, startOffset, endOffset, color, highlightId, noteData, spanArray) {
        // Use splitText() to preserve proper text node behavior and spacing
        const parent = textNode.parentNode;
        
        // Split the text node into three parts if needed
        let middleNode = textNode;
        let afterNode = null;
        
        // Split at end position first (if not at the end)
        if (endOffset < textNode.textContent.length) {
            afterNode = textNode.splitText(endOffset);
        }
        
        // Split at start position (if not at the beginning)  
        if (startOffset > 0) {
            middleNode = textNode.splitText(startOffset);
        }
        
        // Create the highlight span
        const span = document.createElement('span');
        span.className = `highlight-${color}`;
        span.dataset.highlightId = highlightId;
        span.dataset.highlightColor = color;
        span.dataset.selectedText = middleNode.textContent;
        span.style.cursor = 'pointer';
        span.title = '';

        // Set data-has-note attribute if the note has text content
        if (noteData && noteData.note_text && noteData.note_text.trim()) {
            span.dataset.hasNote = 'true';
            span.dataset.noteId = noteData.id;

            // Create bubble icon for the note (unless suppressed for new highlight creation)
            if (!noteData._suppressBubbleIcon) {
                setTimeout(() => {
                    this.createBubbleIcon(noteData);
                }, 10);
            }
        }

        // Replace the middle text node with the span containing that text
        parent.insertBefore(span, middleNode);
        span.appendChild(middleNode);
        
        // Add click handler
        span.addEventListener('click', (e) => {
            e.stopPropagation();
            this.handleHighlightClick(noteData, span, e);
        });
        
        // Inherit exact styling from parent element - apply after DOM insertion
        this.inheritParentStyles(span, textNode.parentNode);
        
        // Also re-apply styles after a short delay to ensure they stick
        setTimeout(() => {
            this.inheritParentStyles(span, textNode.parentNode);
        }, 10);
        
        // Set up persistent style monitoring to prevent overrides
        this.setupStyleProtection(span, textNode.parentNode);
        
        spanArray.push(span);
    }
    
    inheritParentStyles(span, parentElement) {
        // With CSS inheritance properly set up, we don't need to apply inline styles
        // Just ensure cursor is set for interaction
        span.style.cursor = 'pointer';
        
        // The CSS rules now handle all text property inheritance via 'inherit' values
    }
    
    setupStyleProtection(span, parentElement) {
        // No longer needed - CSS inheritance handles everything
        // Keeping method for backward compatibility but it does nothing
    }
    
    captureParentStyles(parentElement) {
        if (!parentElement || parentElement.nodeType !== Node.ELEMENT_NODE) {
            return {};
        }
        
        const parentComputedStyle = window.getComputedStyle(parentElement);
        const stylesToInherit = [
            'fontFamily', 'fontSize', 'fontWeight', 'fontStyle', 'fontVariant',
            'textDecoration', 'textTransform', 'letterSpacing', 'wordSpacing',
            'lineHeight', 'color', 'fontStretch', 'fontSizeAdjust', 'textShadow',
            'textIndent', 'whiteSpace', 'wordBreak', 'overflowWrap', 'hyphens'
        ];
        
        const capturedStyles = {};
        stylesToInherit.forEach(property => {
            const value = parentComputedStyle.getPropertyValue(this.camelCaseToKebabCase(property));
            if (value && value !== 'initial' && value !== 'inherit' && value !== 'unset') {
                capturedStyles[this.camelCaseToKebabCase(property)] = value;
            }
        });
        
        return capturedStyles;
    }
    
    applyStoredStyles(span, storedStyles) {
        // No longer needed - let CSS inheritance handle everything
        // Just ensure cursor remains set
        span.style.cursor = 'pointer';
        log.info('Skipping inline style application, using CSS inheritance');
    }

    // Re-inherit styles from parent element (used when content styling changes)
    inheritStylesFromParent(highlightElement, parentElement) {
        // With CSS inheritance, we just need to ensure no inline styles interfere
        // Remove all inline styles except cursor
        const cursor = highlightElement.style.cursor || 'pointer';
        highlightElement.removeAttribute('style');
        highlightElement.style.cursor = cursor;
        
    }
    
    camelCaseToKebabCase(str) {
        return str.replace(/([a-z0-9]|(?=[A-Z]))([A-Z])/g, '$1-$2').toLowerCase();
    }
    
    isTextNodeInRange(textNode, range) {
        // Simple check: if the text node is the start or end container, it's definitely in range
        if (textNode === range.startContainer || textNode === range.endContainer) {
            return true;
        }
        
        // For other nodes, check if they're between start and end
        try {
            const nodeRange = document.createRange();
            nodeRange.selectNodeContents(textNode);
            
            // Check if the node is completely after the start and completely before the end
            return (range.compareBoundaryPoints(Range.START_TO_END, nodeRange) >= 0 &&
                    range.compareBoundaryPoints(Range.END_TO_START, nodeRange) <= 0);
        } catch (e) {
            return false;
        }
    }

    getTextContentByPosition(containerNode, startPos, endPos) {
        // Walk through text nodes to get the actual text content at specified positions
        const walker = document.createTreeWalker(
            containerNode,
            NodeFilter.SHOW_TEXT,
            null,
            false
        );

        let currentPos = 0;
        let result = '';
        let node;

        while (node = walker.nextNode()) {
            const nodeLength = node.textContent.length;
            const nodeStart = currentPos;
            const nodeEnd = currentPos + nodeLength;

            // If this node intersects with our target range
            if (nodeStart < endPos && nodeEnd > startPos) {
                const textStart = Math.max(0, startPos - nodeStart);
                const textEnd = Math.min(nodeLength, endPos - nodeStart);
                result += node.textContent.substring(textStart, textEnd);
            }

            currentPos += nodeLength;

            // If we've passed the end position, we're done
            if (currentPos >= endPos) {
                break;
            }
        }

        return result;
    }

    createRangeFromCharacterPositions(containerNode, startPos, endPos) {
        const walker = document.createTreeWalker(
            containerNode,
            NodeFilter.SHOW_TEXT,
            null,
            false
        );

        let currentPos = 0;
        let startNode = null, endNode = null;
        let startOffset = 0, endOffset = 0;

        let node;
        while (node = walker.nextNode()) {
            const nodeLength = node.textContent.length;

            // Find start position
            if (!startNode && currentPos + nodeLength > startPos) {
                startNode = node;
                startOffset = startPos - currentPos;
            }

            // Find end position
            if (!endNode && currentPos + nodeLength >= endPos) {
                endNode = node;
                endOffset = endPos - currentPos;
                break;
            }

            currentPos += nodeLength;
        }

        if (!startNode || !endNode) {
            return null;
        }

        const range = document.createRange();
        range.setStart(startNode, startOffset);
        range.setEnd(endNode, endOffset);
        return range;
    }

    applyHighlightToRange(range, color, noteData) {
        // Validate the range before attempting to apply highlight
        if (!range || range.collapsed || !range.commonAncestorContainer) {
            log.warn('Invalid range for highlight, skipping:', noteData.id);
            return;
        }

        // Use shared highlighting method for both creation and restoration
        return this.createHighlightSpans(range, color, noteData);
    }

    // Update styling of all existing highlights to match current content styling
    refreshHighlightStyling() {
        
        // Debounce rapid calls to avoid performance issues
        if (this.highlightRefreshTimeout) {
            clearTimeout(this.highlightRefreshTimeout);
        }
        
        this.highlightRefreshTimeout = setTimeout(() => {
            // Find all highlight elements in the DOM
            const highlightElements = document.querySelectorAll('[data-highlight-id]');
            
            highlightElements.forEach(highlightElement => {
                // Re-inherit styles from the current parent element
                this.inheritStylesFromParent(highlightElement, highlightElement.parentElement);
            });
            
            // Also refresh floating note positioning and styling
            this.refreshFloatingNotePositions();
        }, 100); // Small delay to batch multiple rapid changes
    }
    
    // Refresh positions and styling of floating notes after content changes
    refreshFloatingNotePositions() {
        const floatingNotes = document.querySelectorAll('.floating-note:not(.temporary-floating-note)');

        // First reset any height constraints
        this.resetFloatingNoteHeights();

        floatingNotes.forEach(floatingNote => {
            const noteId = floatingNote.dataset.noteId;
            const highlightElement = document.querySelector(`[data-highlight-id="${floatingNote.dataset.highlightId || noteId}"]`);

            if (highlightElement && floatingNote.style.display !== 'none') {
                // Reposition the floating note
                this.positionFloatingNote(floatingNote, highlightElement);
            }
        });

        // After positioning, check for overlaps and adjust heights
        setTimeout(() => {
            this.adjustFloatingNoteHeights();
        }, 10); // Small delay to ensure positioning is complete
    }

    // Calculate the top position for a note relative to a highlight element
    calculateNoteTopPosition(rect) {
        const noteTop = rect.top;
        return noteTop;
    }

    // Check if two floating notes overlap
    checkNotesOverlap(note1, note2) {
        const rect1 = note1.getBoundingClientRect();
        const rect2 = note2.getBoundingClientRect();

        return !(rect1.right < rect2.left ||
                 rect2.right < rect1.left ||
                 rect1.bottom < rect2.top ||
                 rect2.bottom < rect1.top);
    }

    // Get all visible floating notes sorted by top position (excluding notes being edited)
    getVisibleFloatingNotes() {
        const floatingNotes = document.querySelectorAll('.floating-note:not(.temporary-floating-note):not(.bubble-positioned):not(.mobile-positioned):not(.active-editing)');
        return Array.from(floatingNotes)
            .filter(note => {
                const rect = note.getBoundingClientRect();
                return rect.height > 0 && rect.width > 0;
            })
            .sort((a, b) => {
                const rectA = a.getBoundingClientRect();
                const rectB = b.getBoundingClientRect();
                return rectA.top - rectB.top;
            });
    }

    // Adjust floating note heights to prevent overlaps
    adjustFloatingNoteHeights() {
        // Prevent recursive calls
        if (this._isAdjustingHeights) {
            return;
        }
        this._isAdjustingHeights = true;

        try {
            const notes = this.getVisibleFloatingNotes();

        for (let i = 0; i < notes.length - 1; i++) {
            const currentNote = notes[i];
            const nextNote = notes[i + 1];

            if (this.checkNotesOverlap(currentNote, nextNote)) {
                const currentRect = currentNote.getBoundingClientRect();
                const nextRect = nextNote.getBoundingClientRect();

                // Calculate the maximum height for the current note to avoid overlap
                const maxHeight = nextRect.top - currentRect.top - 2; // 2px gap

                if (maxHeight > 0 && maxHeight < currentRect.height) {
                    // Get computed styles to calculate accurate dimensions
                    const computedStyle = window.getComputedStyle(currentNote);
                    const paddingTop = parseFloat(computedStyle.paddingTop) || 0;
                    const paddingBottom = parseFloat(computedStyle.paddingBottom) || 0;
                    const fontSize = parseFloat(computedStyle.fontSize) || 12;
                    const lineHeight = parseFloat(computedStyle.lineHeight) || fontSize * 1.3;

                    // Calculate available content height (excluding padding)
                    const contentHeight = maxHeight - paddingTop - paddingBottom;
                    // Calculate max lines that can fit - be conservative
                    let maxLines = Math.floor(contentHeight / lineHeight);
                    // Reduce by 1 to ensure no overflow after ellipsis
                    if (maxLines > 2) {
                        maxLines = maxLines - 1;
                    }
                    maxLines = Math.max(1, maxLines);

                    // Apply height constraint and single-line ellipsis truncation
                    currentNote.style.maxHeight = `${maxHeight}px`;
                    currentNote.style.overflow = 'hidden';
                    currentNote.style.display = 'block';
                    currentNote.style.whiteSpace = 'nowrap';
                    currentNote.style.textOverflow = 'ellipsis';
                    currentNote.style.lineHeight = `${lineHeight}px`;

                    // Add title attribute for full text on hover
                    if (!currentNote.title) {
                        currentNote.title = currentNote.textContent;
                    }
                }
            }
        }
        } finally {
            this._isAdjustingHeights = false;
        }
    }

    // Reset floating note height constraints
    resetFloatingNoteHeights() {
        const notes = this.getVisibleFloatingNotes();
        notes.forEach(note => {
            note.style.maxHeight = '';
            note.style.overflow = '';
            note.style.textOverflow = '';
            note.style.display = '';
            note.style.webkitBoxOrient = '';
            note.style.webkitLineClamp = '';
            note.style.whiteSpace = '';
            note.style.wordWrap = '';
            note.style.wordBreak = '';
            note.style.lineClamp = '';
            note.style.position = '';
            note.style.clipPath = '';
        });
    }

    // Reset height constraints for a specific note (when starting to edit)
    resetNoteHeightConstraints(note) {
        note.style.maxHeight = '';
        note.style.overflow = '';
        note.style.textOverflow = '';
        note.style.display = '';
        note.style.webkitBoxOrient = '';
        note.style.webkitLineClamp = '';
        note.style.whiteSpace = '';
        note.style.wordWrap = '';
        note.style.wordBreak = '';
        note.style.lineClamp = '';
        note.style.position = '';
        note.style.clipPath = '';
    }

    // Position a floating note relative to its highlight element
    positionFloatingNote(floatingNote, highlightElement) {
        const isMobile = this.isMobileDevice();
        const rect = highlightElement.getBoundingClientRect();

        if (isMobile) {
            // Mobile positioning: center on screen
            floatingNote.style.position = 'fixed';
            floatingNote.style.top = '50%';
            floatingNote.style.left = '50%';
            floatingNote.style.transform = 'translate(-50%, -50%)';
        } else {
            // Desktop positioning: align with top of highlight
            const spaceInfo = this.calculateAvailableSpace();
            const noteLeft = this.calculateNotePosition(spaceInfo);
            const noteTop = this.calculateNoteTopPosition(rect);

            floatingNote.style.position = 'fixed';
            floatingNote.style.top = `${noteTop}px`;
            floatingNote.style.left = `${noteLeft}px`;
            floatingNote.style.transform = 'none';
        }
    }

    async saveHighlight(color, noteText = '') {
        const selection = window.getSelection();
        if (selection.rangeCount === 0) return;

        const range = selection.getRangeAt(0);
        const selectedText = range.toString().trim();

        if (!selectedText) return;

        // Get chapter context
        const chapterContainer = range.commonAncestorContainer.closest?.('.chapter-container') ||
                               range.commonAncestorContainer.parentElement?.closest('.chapter-container');
        
        if (!chapterContainer) return;

        const chapterNumber = parseInt(chapterContainer.dataset.chapterNumber);
        
        // Calculate character positions
        const { startPos, endPos } = this.getSelectionCharacterPositions(range, chapterContainer);

        // NOTE: Removed frontend overlap detection - backend now handles overlap logic
        // Backend will delete shorter overlapping highlights and keep the longest one

        try {
            const requestData = {
                book_id: this.readingInterface.bookId,
                chapter_number: chapterNumber,
                note_type: 'highlight',
                selected_text: selectedText,
                highlight_color: color,
                character_start: startPos,
                character_end: endPos,
                content: noteText || '' // API expects 'content', not 'note_text'
            };

            // Use ReadingApi to save note
            const data = await this.readingApi.readingInterfacePost('save_note', requestData);

            if (data.success) {
                // STEP 1: Remove overlapping highlights that backend deleted
                // CRITICAL: Do this BEFORE creating new highlight!
                if (data.data.deleted_highlight_ids && data.data.deleted_highlight_ids.length > 0) {
                    data.data.deleted_highlight_ids.forEach(deletedHighlightId => {
                        // Remove from notes array
                        this.notes = this.notes.filter(note => note.highlight_id !== deletedHighlightId);

                        // Find and unwrap ALL spans with this highlight ID
                        const spans = document.querySelectorAll(`[data-highlight-id="${deletedHighlightId}"]`);

                        spans.forEach(span => {
                            const parent = span.parentNode;
                            if (parent) {
                                // Unwrap: replace <span>text</span> with text node
                                const textNode = document.createTextNode(span.textContent);
                                parent.replaceChild(textNode, span);
                                parent.normalize();
                            }
                        });
                    });
                }

                // STEP 2: Reconstruct the note data from the API response
                const noteData = {
                    id: data.data.note_id,
                    highlight_id: data.data.highlight_id,
                    book_id: this.readingInterface.bookId,
                    chapter_number: chapterNumber,
                    note_type: 'highlight',
                    selected_text: selectedText,
                    highlight_color: color,
                    character_start: startPos,
                    character_end: endPos,
                    note_text: noteText || ''
                };

                this.notes.push(noteData);

                // Mark this note for auto-focus before applying highlights
                this.autoFocusNoteId = noteData.id;
                this.autoFocusHighlightId = noteData.highlight_id;

                // STEP 3: Create fresh range on clean DOM (after removing old highlights)
                let rangeToUse = range;
                if (data.data.deleted_highlight_ids && data.data.deleted_highlight_ids.length > 0) {
                    const newRange = this.createRangeFromCharacterPositions(chapterContainer, startPos, endPos);
                    if (newRange) {
                        rangeToUse = newRange;
                    }
                }

                // STEP 4: Apply new highlight
                this.applyHighlightToRange(rangeToUse, color, noteData);
                this.renderNotes();

                // Feature 049: Show breathing orb after saving highlight/note
                if (this.readingInterface.thoughtCaptureManager) {
                    this.readingInterface.thoughtCaptureManager.showBreathingOrb();
                }

                // Journey2: Emit highlight as trigger for Lattice update
                if (this.readingInterface.journey2Session?.isActive?.()) {
                    this.emitHighlightTrigger(noteData, chapterContainer);
                }

                // Clear the auto-focus flags after a brief delay
                setTimeout(() => {
                    this.autoFocusNoteId = null;
                    this.autoFocusHighlightId = null;
                }, 500);
            }
        } catch (error) {
            log.error('Error saving highlight:', error);
        }
    }

    getSelectionCharacterPositions(range, container) {
        try {
            const startRange = document.createRange();
            startRange.selectNodeContents(container);
            startRange.setEnd(range.startContainer, range.startOffset);

            const endRange = document.createRange();
            endRange.selectNodeContents(container);
            endRange.setEnd(range.endContainer, range.endOffset);

            const startPos = startRange.toString().length;
            const endPos = endRange.toString().length;
            return { startPos, endPos };
        } catch (error) {
            log.warn('Fallback to TreeWalker for selection positions:', error);
        }

        const walker = document.createTreeWalker(
            container,
            NodeFilter.SHOW_TEXT,
            null,
            false
        );

        let currentPosition = 0;
        let startPos = 0;
        let endPos = 0;

        let textNode;
        while (textNode = walker.nextNode()) {
            if (textNode === range.startContainer) {
                startPos = currentPosition + range.startOffset;
            }

            if (textNode === range.endContainer) {
                endPos = currentPosition + range.endOffset;
                break;
            }

            currentPosition += textNode.textContent.length;
        }

        return { startPos, endPos };
    }

    getParagraphBounds(paragraphElement, chapterContainer) {
        if (!chapterContainer) {
            return { startPos: 0, endPos: 0 };
        }
        if (!paragraphElement || paragraphElement === chapterContainer) {
            const textLength = chapterContainer.textContent?.length || 0;
            return { startPos: 0, endPos: textLength };
        }

        try {
            const walker = document.createTreeWalker(
                chapterContainer,
                NodeFilter.SHOW_TEXT,
                null,
                false
            );

            let currentPosition = 0;
            let startPos = null;
            let endPos = null;
            let textNode;

            while (textNode = walker.nextNode()) {
                const nodeLength = textNode.textContent.length;
                if (paragraphElement.contains(textNode)) {
                    if (startPos === null) {
                        startPos = currentPosition;
                    }
                    endPos = currentPosition + nodeLength;
                }
                currentPosition += nodeLength;
            }

            if (startPos !== null && endPos !== null) {
                return { startPos, endPos };
            }
        } catch (error) {
            // Fall through to default bounds
        }

        const textLength = chapterContainer.textContent?.length || 0;
        return { startPos: 0, endPos: textLength };
    }

    handleHighlightClick(noteData, highlightElement, event = null) {
        // Get the position of the clicked highlight element (viewport coordinates for fixed positioning)
        const rect = highlightElement.getBoundingClientRect();
        const centerX = rect.left + (rect.width / 2);
        const topY = rect.top;

        // Store current highlight data for toolbar actions FIRST (before showing toolbar)
        this.readingInterface.eventManager.currentHighlightData = {
            highlight_id: noteData.highlight_id,
            noteData: noteData,
            element: highlightElement
        };

        // Feature 044: Scroll right pane to show this note when clicked
        if (noteData.id) {
            this.scrollToNoteInRightPane(noteData.id);
        }

        // Show selection toolbar above the highlight with a small delay to ensure proper positioning
        setTimeout(() => {
            this.readingInterface.uiManager.showSelectionToolbar(centerX, topY);
        }, 10);
    }





    showTemporaryFloatingNote(bubbleIcon, noteData) {
        // Simplified: just use the regular floating note system
        // Find the associated highlight element
        const highlightElement = document.querySelector(`[data-highlight-id="${noteData.highlight_id}"]`) || bubbleIcon.parentElement;
        if (!highlightElement) return;

        // Get bubble icon position before we potentially remove it
        const bubbleIconRect = bubbleIcon ? bubbleIcon.getBoundingClientRect() : null;

        // FORCE floating note creation regardless of space constraints for editing
        // This ensures the editing textarea appears even when bubble icons are normally shown
        this._createFloatingNoteInternal(noteData, highlightElement, true, bubbleIconRect);

        // Auto-focus for editing if this note should be focused
        setTimeout(() => {
            const floatingNote = this.getFloatingNote(noteData.id);
            if (floatingNote) {
                this.enableInlineNoteEditing(floatingNote, noteData, true, false);
            }
        }, 100);
    }

    enableInlineNoteEditing(floatingNoteElement, noteData, autoFocus = false, isNewNote = false) {
        // Check if floatingNoteElement exists
        if (!floatingNoteElement) {
            log.error('enableInlineNoteEditing: floatingNoteElement is null');
            return;
        }
        
        // Prevent multiple edit sessions on the same note
        if (floatingNoteElement.querySelector('textarea')) {
            return;
        }
        
        // Check if this is a bubble-positioned note (opened from bubble icon on mobile)
        const isBubblePositioned = floatingNoteElement.classList.contains('bubble-positioned');
        
        // Create overlay for bubble-positioned notes
        let overlay = null;
        if (isBubblePositioned && this.isMobileDevice()) {
            overlay = document.createElement('div');
            overlay.className = 'bubble-note-overlay';
            document.body.appendChild(overlay);
            
            // Disable body scrolling
            document.body.classList.add('modal-open');
            
            // Store reference for cleanup
            floatingNoteElement._overlay = overlay;
            
            // Prevent clicks on overlay from closing the note
            overlay.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
            });
        }
        
        // Ensure right pane stays open when editing notes
        const rightPane = document.getElementById('right-pane');
        if (rightPane && rightPane.classList.contains('collapsed')) {
            // Don't auto-open the right pane, but ensure it doesn't close if already open
        }

        // TEMPORARILY DISABLED: Save any other notes that are currently being edited
        // const activeEditingNotes = document.querySelectorAll('.floating-note.active-editing');
        // activeEditingNotes.forEach(activeNote => {
        //     if (activeNote !== floatingNoteElement) {
        //         const textarea = activeNote.querySelector('textarea');
        //         if (textarea) {
        //             // Save the current content before blurring
        //             const currentNoteData = this.notes.find(note => note.id == activeNote.dataset.noteId);
        //             if (currentNoteData) {
        //                 // Remove blur handler to prevent unwanted saves during programmatic blur
        //                 if (textarea._blurHandler) {
        //                     textarea.removeEventListener('blur', textarea._blurHandler);
        //                 }
        //                 // Manually save the content
        //                 this.saveInlineNoteEdit(activeNote, currentNoteData, textarea.value.trim());
        //             }
        //         }
        //     }
        // });

        // Store original properties
        const originalText = floatingNoteElement.textContent;
        const originalCursor = floatingNoteElement.style.cursor;
        const originalTitle = floatingNoteElement.title;

        // Clear the floating note content
        floatingNoteElement.innerHTML = '';

        // Create textarea with same styling as the original note
        const textarea = document.createElement('textarea');
        textarea.value = noteData.note_text || '';
        // Use meaningful placeholder text (never use selected text as placeholder)
        textarea.placeholder = autoFocus ? 'Add your thoughts about this highlight...' : 'Click to add your note...';
        textarea.className = 'inline-note-editor';

        // Copy styles from the original floating note
        textarea.style.cssText = `
            width: 100%;
            max-width: 100%;
            min-height: ${autoFocus ? '60px' : '50px'};
            border: none;
            outline: none;
            background: transparent;
            color: inherit;
            font-family: inherit;
            font-size: inherit;
            line-height: inherit;
            padding: 0;
            margin: 0;
            resize: none;
            overflow: hidden;
            box-sizing: border-box;
            word-wrap: break-word;
            overflow-wrap: break-word;
        `;

        // Auto-resize functionality
        const autoResize = () => {
            textarea.style.height = 'auto';
            const minHeight = autoFocus ? 80 : 60;
            textarea.style.height = Math.max(textarea.scrollHeight, minHeight) + 'px';
        };

        // Create save/cancel buttons container
        const buttonsContainer = document.createElement('div');
        buttonsContainer.className = 'floating-note-buttons';
        buttonsContainer.style.cssText = `
            display: flex;
            justify-content: flex-end;
            gap: 8px;
            margin-top: 8px;
            padding-top: 8px;
            border-top: 1px solid rgba(0,0,0,0.1);
        `;

        // Create save button
        const saveButton = document.createElement('button');
        saveButton.className = 'btn btn-sm btn-primary btn-pyri floating-note-save-btn';
        saveButton.textContent = 'Save';
        saveButton.style.cssText = `
            font-size: 11px;
            padding: 4px 12px;
            line-height: 1.2;
            border-radius: 50%;
            min-width: 50px;
        `;

        // Create cancel button
        const cancelButton = document.createElement('button');
        cancelButton.className = 'btn btn-sm btn-secondary bg-white floating-note-cancel-btn';
        cancelButton.textContent = 'Cancel';
        cancelButton.style.cssText = `
            font-size: 11px;
            padding: 4px 12px;
            line-height: 1.2;
            min-width: 50px;
        `;

        // Add buttons to container
        buttonsContainer.appendChild(cancelButton);
        buttonsContainer.appendChild(saveButton);

        // Add textarea and buttons to floating note
        floatingNoteElement.appendChild(textarea);
        floatingNoteElement.appendChild(buttonsContainer);

        // Button event handlers
        // Prevent blur when clicking save button - use mousedown which fires before blur
        saveButton.addEventListener('mousedown', (e) => {
            e.preventDefault(); // Prevent the blur from happening
            e.stopPropagation();
        });
        
        saveButton.addEventListener('click', async (e) => {
            e.stopPropagation();
            await this.saveInlineNoteEdit(floatingNoteElement, noteData, textarea.value.trim());
        });

        // Prevent blur when clicking cancel button - use mousedown which fires before blur
        cancelButton.addEventListener('mousedown', (e) => {
            e.preventDefault(); // Prevent the blur from happening
            e.stopPropagation();
        });
        
        cancelButton.addEventListener('click', (e) => {
            e.stopPropagation();
            // For new notes (created via "Add Note" button), save with empty content (backend will delete)
            if (isNewNote) {
                this.saveInlineNoteEdit(floatingNoteElement, noteData, ''); // Save empty content
            } else {
                // For existing notes, restore original text without triggering blur save
                this.cancelInlineNoteEdit(floatingNoteElement, originalText, originalCursor, originalTitle);
            }
        });

        // Create color selector using the dedicated method
        this.createColorSelector(noteData, floatingNoteElement);
        
        // Override CSS to maintain original floating note size and font
        floatingNoteElement.style.minWidth = '180px';
        floatingNoteElement.style.maxWidth = '200px';
        floatingNoteElement.style.fontSize = '12px';
        floatingNoteElement.style.padding = '8px';
        floatingNoteElement.style.lineHeight = '1.3';

        // Add active editing class for highlighting
        floatingNoteElement.classList.add('active-editing');

        // Reset any height constraints to show full note content during editing
        this.resetNoteHeightConstraints(floatingNoteElement);

        // Higher z-index to appear above other floating notes during editing
        floatingNoteElement.style.zIndex = '2000';

        // Focus textarea based on autoFocus parameter - prevent scroll        
        // Use a small delay to ensure the DOM is ready and focus works reliably
        setTimeout(() => {
            if (autoFocus) {
                // For mobile bubble-positioned notes, use simplified focus logic
                if (isBubblePositioned && this.isMobileDevice()) {
                    // Simplified mobile focus - avoid multiple focus calls that trigger keyboard issues
                    textarea.focus({ preventScroll: true });
                    textarea.setSelectionRange(0, 0);
                } else {
                    // For new notes, focus and position cursor at beginning for typing
                    textarea.focus({ preventScroll: true });
                    textarea.setSelectionRange(0, 0);
                    
                    // Ensure the textarea is truly active by triggering a click if needed
                    if (document.activeElement !== textarea) {
                        textarea.click();
                        textarea.focus({ preventScroll: true });
                    }
                }
            } else {
                // For existing notes, focus and select all text for editing
                textarea.focus({ preventScroll: true });
                textarea.select();
            }
        }, isBubblePositioned && this.isMobileDevice() ? 50 : 10); // Longer delay for mobile bubble notes

        // Auto-resize initially
        autoResize();

        // Auto-resize on input
        textarea.addEventListener('input', (e) => {
            e.stopPropagation(); // Prevent event bubbling
            autoResize();
        });
        
        // Prevent click events from bubbling up and potentially closing the right pane
        textarea.addEventListener('click', (e) => {
            e.stopPropagation();
        });
        
        
        floatingNoteElement.addEventListener('click', (e) => {
            e.stopPropagation();
        });

        // Handle blur (focus out) - save the note
        const blurHandler = async (e) => {
            // Skip blur handler for bubble-positioned notes on mobile
            if (isBubblePositioned && this.isMobileDevice()) {
                // Don't save on blur for bubble-positioned notes
                // They should only be saved via Save button
                return;
            }
            
            // Check if we're in the middle of canceling - if so, don't save
            if (textarea.getAttribute('data-canceling') === 'true') {
                return;
            }
            
            // Check if the blur is due to interacting with color selector (from V1)
            if (floatingNoteElement._isInteractingWithColorSelector && floatingNoteElement._isInteractingWithColorSelector()) {
                // Refocus the textarea after a small delay
                setTimeout(() => {
                    textarea.focus();
                }, 50);
                return;
            }
            await this.saveInlineNoteEdit(floatingNoteElement, noteData, textarea.value.trim());
        };
        
        // Store reference for later removal
        textarea._blurHandler = blurHandler;
        
        // Only add blur handler if not a bubble-positioned note on mobile
        if (!(isBubblePositioned && this.isMobileDevice())) {
            textarea.addEventListener('blur', blurHandler);
        }

        // Handle keyboard shortcuts - READWISE BEHAVIOR
        textarea.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                e.preventDefault(); // Prevent blur from happening
                // Escape - cancel editing
                // For new notes (created via "Add Note" button), save with empty content (backend will delete)
                if (isNewNote) {
                    this.saveInlineNoteEdit(floatingNoteElement, noteData, ''); // Save empty content
                } else {
                    // For existing notes, restore original text without triggering blur save
                    this.cancelInlineNoteEdit(floatingNoteElement, originalText, originalCursor, originalTitle);
                }
            } else if ((e.ctrlKey || e.metaKey) && e.key === 'd') {
                // Ctrl+D (or Cmd+D on Mac) - delete note by saving empty content
                e.preventDefault();
                if (confirm('Are you sure you want to delete this note?')) {
                    this.saveInlineNoteEdit(floatingNoteElement, noteData, ''); // Save empty content to delete
                }
            } else if (e.key === 'Enter') {
                // READWISE BEHAVIOR: Return saves note (unless Shift+Enter for new line)
                if (e.shiftKey) {
                    // Shift+Enter - insert new line (default textarea behavior)
                    return;
                } else {
                    // Enter - save note
                    e.preventDefault();
                    // Cleanup color selector when pressing Enter to close note
                    this.cleanupColorSelector(floatingNoteElement);
                    this.saveInlineNoteEdit(floatingNoteElement, noteData, textarea.value.trim());
                }
            } else if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
                // Ctrl+Enter (or Cmd+Enter on Mac) - also save and close (for compatibility)
                e.preventDefault();
                // Cleanup color selector when pressing Ctrl+Enter to close note
                this.cleanupColorSelector(floatingNoteElement);
                this.saveInlineNoteEdit(floatingNoteElement, noteData, textarea.value.trim());
            }
        });

        // Update floating note appearance during editing
        floatingNoteElement.style.cursor = 'text';
        floatingNoteElement.title = 'Press Escape to cancel, Enter to save, Shift+Enter for new line, Ctrl+D to delete';
    }

    async saveInlineNoteEdit(floatingNoteElement, noteData, newText) {
        
        // Check if element is being edited (has textarea)
        const hasTextarea = floatingNoteElement.querySelector('textarea');
        if (!hasTextarea) {
            return; // Already saved or not in edit mode
        }

        // Remove overlay if it exists
        if (floatingNoteElement._overlay) {
            floatingNoteElement._overlay.remove();
            floatingNoteElement._overlay = null;
            // Re-enable body scrolling
            document.body.classList.remove('modal-open');
        }

        try {
            // Check if this is an existing note or a new note for an existing highlight
            // Use note ID to determine if it's new or existing, not just empty text content
            const isNewNote = !noteData.id;
            const action = isNewNote ? 'save_note' : 'update_note';
            
            let requestData;
            if (isNewNote) {
                // For new notes on existing highlights, use save_note format
                requestData = {
                    book_id: this.readingInterface.bookId,
                    content: newText,
                    highlight_color: noteData.highlight_color,
                    highlight_id: noteData.highlight_id,
                    // Only include selected_text if we don't have an existing highlight_id
                    // This prevents creating duplicate highlights
                    chapter_id: noteData.chapter_number,
                    page_number: noteData.page_number
                };
                
                // If no existing highlight_id, include positioning data for new highlight creation
                if (!noteData.highlight_id) {
                    requestData.selected_text = noteData.selected_text || '';
                    requestData.character_start = noteData.character_start;
                    requestData.character_end = noteData.character_end;
                    requestData.before_text = noteData.before_text;
                    requestData.after_text = noteData.after_text;
                }
            } else {
                // For updating existing notes, use update_note format
                requestData = {
                    note_id: noteData.id,
                    book_id: this.readingInterface.bookId,
                    content: newText,
                    highlight_color: noteData.highlight_color,
                    highlight_id: noteData.highlight_id
                };
            }
            

            // Use ReadingApi with the appropriate action
            const data = await this.readingApi.readingInterfacePost(action, requestData);

            if (data.success) {
                // For new notes, update the noteData with the returned note ID
                if (isNewNote && data.data && data.data.note_id) {
                    noteData.id = data.data.note_id;
                    noteData.note_text = newText;
                    floatingNoteElement.dataset.noteId = data.data.note_id;
                    
                    // Update EventManager's currentHighlightData if it references this note
                    if (this.readingInterface.eventManager.currentHighlightData && 
                        this.readingInterface.eventManager.currentHighlightData.highlight_id === noteData.highlight_id) {
                        this.readingInterface.eventManager.currentHighlightData.noteData = noteData;
                    }
                    
                    // Add the new note to the notes array if it's not already there
                    const existingNoteIndex = this.notes.findIndex(note => note.id === data.data.note_id);
                    if (existingNoteIndex === -1) {
                        // This is a completely new note, add it to the array
                        this.notes.push(noteData);
                    } else {
                        // Update existing note in array
                        this.notes[existingNoteIndex] = noteData;
                    }

                    // Refresh the right pane to show the new note immediately
                    this.renderNotes();

                    // Feature 049: Show breathing orb after saving note
                    if (this.readingInterface.thoughtCaptureManager) {
                        this.readingInterface.thoughtCaptureManager.showBreathingOrb();
                    }
                }
                
                // Check if note was deleted (empty content)
                let noteWasDeleted = (data.data && data.data.message && data.data.message.includes('deleted')) || 
                                    (data.message && data.message.includes('deleted'));
                
                if (noteWasDeleted) {
                    // Note was deleted due to empty content - remove floating note but keep highlight
                    
                    // Clean up highlight data attributes so new notes can be created
                    const highlightElements = document.querySelectorAll(`[data-highlight-id="${noteData.highlight_id}"]`);
                    highlightElements.forEach(el => {
                        // Remove note ID from highlight so it knows to create new note next time
                        delete el.dataset.noteId;
                    });
                    
                    // Save the note ID before clearing - needed for cleanup operations below
                    const deletedNoteId = noteData.id;

                    floatingNoteElement.remove();

                    // Remove mobile bubble icon if it exists (use saved ID)
                    const bubbleIcon = this.getBubbleIcon(deletedNoteId);
                    if (bubbleIcon) {
                        bubbleIcon.remove();
                    }

                    // Remove color selector if it exists (use saved ID)
                    const colorSelector = this.getColorSelector(deletedNoteId);
                    if (colorSelector) {
                        colorSelector.remove();
                    }

                    // Update the note in the array to have empty note_text and clear ID (keep the highlight)
                    // The note ID must be cleared because the backend deleted the user_notes record
                    const noteIndex = this.notes.findIndex(note => note.id === deletedNoteId);
                    if (noteIndex !== -1) {
                        this.notes[noteIndex].note_text = '';
                        this.notes[noteIndex].id = null; // Clear the stale note ID
                    }

                    // Clear the ID from the current noteData object to prevent stale references
                    noteData.id = null;

                    // Clear the stale note ID from EventManager's currentHighlightData
                    // Don't null out currentHighlightData entirely - just clear the ID so "Add Note" still works
                    if (this.readingInterface.eventManager.currentHighlightData &&
                        this.readingInterface.eventManager.currentHighlightData.noteData) {
                        this.readingInterface.eventManager.currentHighlightData.noteData.id = null;
                    }

                    // Refresh notes display
                    this.renderNotes();
                } else {
                    // Note was updated normally - check if we should show floating note or convert to bubble icon
                    noteData.note_text = newText;
                    
                    // Update the note in the notes array as well
                    const noteIndex = this.notes.findIndex(note => note.id === noteData.id);
                    if (noteIndex !== -1) {
                        this.notes[noteIndex].note_text = newText;
                    }
                    
                    // Check if this is a bubble-positioned floating note - if so, always hide and restore bubble icon
                    if (floatingNoteElement.classList.contains('bubble-positioned')) {
                        // Clean up color selector before removing the floating note
                        this.cleanupColorSelector(floatingNoteElement);
                        
                        // Remove the floating note entirely and restore bubble icon
                        const noteId = floatingNoteElement.dataset.noteId;
                        floatingNoteElement.remove();
                        
                        // Recreate bubble icon for this note if it doesn't exist
                        const existingBubbleIcon = this.getBubbleIcon(noteId);
                        if (!existingBubbleIcon) {
                            const highlightElement = document.querySelector(`[data-highlight-id="${noteData.highlight_id}"]`);
                            if (highlightElement) {
                                this.createBubbleIcon(noteData);
                            }
                        }
                        noteWasDeleted = true; // Prevent further processing of the floating note
                    } else {
                        // Check responsive conditions BEFORE restoring the floating note
                        const spaceInfo = this.calculateAvailableSpace();
                        const isVeryWideViewport = window.innerWidth >= 1800;
                        const rightPane = document.getElementById('right-pane');
                        const isRightPaneOpen = rightPane && !rightPane.classList.contains('collapsed');
                        
                        // Show floating notes only when there's sufficient space and appropriate screen size
                        const shouldShowFloatingNote = (isVeryWideViewport && !isRightPaneOpen) || 
                                                      (window.innerWidth >= 1400 && spaceInfo.hasEnoughSpace && spaceInfo.availableSpace >= 250);
                        
                        if (shouldShowFloatingNote) {
                            // Desktop: Restore floating note with updated text
                            floatingNoteElement.innerHTML = '';
                            
                            // Show placeholder if no text (shouldn't happen since backend deletes empty notes)
                            if (!newText || !newText.trim()) {
                                floatingNoteElement.innerHTML = '';
                                floatingNoteElement.classList.add('empty-note');
                                floatingNoteElement.title = '';
                            } else {
                                floatingNoteElement.textContent = newText;
                                floatingNoteElement.classList.remove('empty-note');
                                floatingNoteElement.title = '';
                            }
                            
                            // Restore original styles and REMOVE active-editing class
                            floatingNoteElement.style.cursor = 'pointer';
                            floatingNoteElement.classList.remove('active-editing');
                            // Reset z-index to default floating note level
                            floatingNoteElement.style.zIndex = '1001';

                            // Remove inline width styles that were added during editing
                            this.removeEditingInlineStyles(floatingNoteElement);

                            // Trigger overlap checking after editing ends
                            setTimeout(() => {
                                this.adjustFloatingNoteHeights();
                            }, 50);
                        } else {
                            // Mobile/Tablet: Remove floating note and create bubble icon instead
                            const highlightElement = floatingNoteElement.highlightElement;
                            floatingNoteElement.remove(); // Remove the floating note completely
                            
                            if (highlightElement) {
                                // Create bubble icon using the existing createFloatingNote logic
                                this.createFloatingNote(noteData, highlightElement);
                            }
                            noteWasDeleted = true; // Prevent further processing of the floating note
                        }
                    }
                }


                // Cleanup color selector (only if note wasn't deleted and element exists)
                if (!noteWasDeleted && floatingNoteElement.parentNode) {
                    this.cleanupColorSelector(floatingNoteElement);
                }

                // Refresh notes display (only if note wasn't already refreshed during deletion)
                if (!noteWasDeleted) {
                    this.renderNotes();
                }
            } else {
                // Check if error is "Note not found" - this can happen when a note was already deleted
                if (data.message && data.message.includes('Note not found')) {
                    // If user is trying to save content (not delete), retry with save_note
                    if (newText && newText.trim()) {
                        // Retry as new note creation using highlight_id
                        const retryRequestData = {
                            book_id: this.readingInterface.bookId,
                            content: newText,
                            highlight_color: noteData.highlight_color,
                            highlight_id: noteData.highlight_id,
                            chapter_id: noteData.chapter_number,
                            page_number: noteData.page_number
                        };

                        try {
                            const retryData = await this.readingApi.readingInterfacePost('save_note', retryRequestData);
                            if (retryData.success) {
                                // Update noteData with new note_id
                                noteData.id = retryData.data.note_id;
                                noteData.note_text = newText;
                                floatingNoteElement.dataset.noteId = retryData.data.note_id;

                                // Update notes array
                                const existingNoteIndex = this.notes.findIndex(note => note.highlight_id === noteData.highlight_id);
                                if (existingNoteIndex !== -1) {
                                    this.notes[existingNoteIndex] = noteData;
                                } else {
                                    this.notes.push(noteData);
                                }

                                // Update floating note display - replace textarea with text content
                                const textarea = floatingNoteElement.querySelector('textarea');
                                if (textarea) {
                                    floatingNoteElement.innerHTML = newText;
                                    floatingNoteElement.style.cursor = 'pointer';
                                    floatingNoteElement.title = '';
                                }

                                // Cleanup and refresh
                                this.cleanupColorSelector(floatingNoteElement);
                                this.renderNotes();
                                return; // Success - exit early
                            }
                        } catch (retryError) {
                            log.error('Error retrying note save:', retryError);
                        }
                    }

                    // If retry failed or user was deleting content, treat as deletion
                    floatingNoteElement.remove();

                    // Remove mobile bubble icon if it exists
                    const bubbleIcon = this.getBubbleIcon(noteData.id);
                    if (bubbleIcon) {
                        bubbleIcon.remove();
                    }

                    // Remove color selector if it exists
                    const colorSelector = this.getColorSelector(noteData.id);
                    if (colorSelector) {
                        colorSelector.remove();
                    }

                    // Update the note in the array to have empty note_text (keep the highlight)
                    const noteIndex = this.notes.findIndex(note => note.id === noteData.id);
                    if (noteIndex !== -1) {
                        this.notes[noteIndex].note_text = '';
                    }

                    // Refresh notes display
                    this.renderNotes();
                } else {
                    log.error('Error saving note:', data.message);
                    // Restore original content on other errors
                    this.cancelInlineNoteEdit(floatingNoteElement, noteData.note_text || '', 'pointer', '');
                }
            }
        } catch (error) {
            log.error('Error saving note:', error);
            
            // Check if error response contains "Note not found"
            if (error.response && error.response.body && error.response.body.message && 
                error.response.body.message.includes('Note not found')) {
                // Treat as successful deletion - remove the floating note
                floatingNoteElement.remove();
                
                // Remove mobile bubble icon if it exists
                const bubbleIcon = this.getBubbleIcon(noteData.id);
                if (bubbleIcon) {
                    bubbleIcon.remove();
                }
                
                // Remove color selector if it exists
                const colorSelector = this.getColorSelector(noteData.id);
                if (colorSelector) {
                    colorSelector.remove();
                }
                
                // Update the note in the array to have empty note_text (keep the highlight)
                const noteIndex = this.notes.findIndex(note => note.id === noteData.id);
                if (noteIndex !== -1) {
                    this.notes[noteIndex].note_text = '';
                }
                
                // Refresh notes display
                this.renderNotes();
            } else {
                log.error('Error saving note (general error):', error);
                // Ensure editing state is cleared even on error
                floatingNoteElement.classList.remove('active-editing');
                // Reset z-index to default floating note level
                floatingNoteElement.style.zIndex = '1001';
                // Remove inline width styles that were added during editing
                this.removeEditingInlineStyles(floatingNoteElement);
                // Restore original content on other errors
                this.cancelInlineNoteEdit(floatingNoteElement, noteData.note_text || '', 'pointer', '');
            }
        }
    }

    /**
     * Remove inline styles that were added during editing mode
     * @param {HTMLElement} floatingNoteElement - The floating note element
     */
    removeEditingInlineStyles(floatingNoteElement) {
        // Remove inline width styles that were added during editing
        floatingNoteElement.style.minWidth = '';
        floatingNoteElement.style.maxWidth = '';
        floatingNoteElement.style.fontSize = '';
        floatingNoteElement.style.padding = '';
        floatingNoteElement.style.lineHeight = '';
    }

    cancelInlineNoteEdit(floatingNoteElement, originalText, originalCursor, originalTitle) {
        // Cleanup color selector
        this.cleanupColorSelector(floatingNoteElement);
        
        // Remove overlay if it exists
        if (floatingNoteElement._overlay) {
            floatingNoteElement._overlay.remove();
            floatingNoteElement._overlay = null;
            // Re-enable body scrolling
            document.body.classList.remove('modal-open');
        }
        
        // Check if this is a bubble-positioned floating note (from bubble icon click)
        if (floatingNoteElement.classList.contains('bubble-positioned')) {
            // Remove the floating note entirely and restore bubble icon
            const noteId = floatingNoteElement.dataset.noteId;
            floatingNoteElement.remove();
            
            // Recreate bubble icon for this note if it doesn't exist
            const existingBubbleIcon = this.getBubbleIcon(noteId);
            if (!existingBubbleIcon) {
                const noteData = this.notes.find(note => note.id == noteId);
                if (noteData) {
                    const highlightElement = document.querySelector(`[data-highlight-id="${noteData.highlight_id}"]`);
                    if (highlightElement) {
                        this.createBubbleIcon(noteData);
                    }
                }
            }
        } else {
            // Regular floating note behavior: restore original content
            floatingNoteElement.innerHTML = originalText;
            floatingNoteElement.style.cursor = originalCursor;
            floatingNoteElement.title = originalTitle;
            floatingNoteElement.classList.remove('active-editing');
            // Reset z-index to default floating note level
            floatingNoteElement.style.zIndex = '1001';

            // Remove inline width styles that were added during editing
            this.removeEditingInlineStyles(floatingNoteElement);

            // Trigger overlap checking after canceling edit
            setTimeout(() => {
                this.adjustFloatingNoteHeights();
            }, 50);
        }
    }

    createBubbleIcon(noteData) {
        // Don't create bubble icon without a valid note ID
        if (!noteData.id || noteData.id === null) {
            return;
        }

        // Check if bubble icon already exists
        const existingBubbleIcon = this.getBubbleIcon(noteData.id);
        if (existingBubbleIcon) {
            existingBubbleIcon.title = noteData.note_text || '';
            return;
        }

        const bubbleIcon = document.createElement('i');
        bubbleIcon.className = 'bi bi-chat-left-fill mobile-note-icon';
        bubbleIcon.dataset.noteId = noteData.id;
        bubbleIcon.title = noteData.note_text || '';

        // Position after the LAST highlight span element (for multi-span highlights)
        // IMPORTANT: Only search within the book content area, NOT in the notes panel
        const highlightId = noteData.highlight_id;
        const bookContent = document.getElementById('book-content');
        if (!bookContent) return;

        const allHighlightElements = bookContent.querySelectorAll(`[data-highlight-id="${highlightId}"]`);
        const lastHighlightElement = allHighlightElements[allHighlightElements.length - 1];

        if (lastHighlightElement) {
            if (lastHighlightElement.nextSibling) {
                lastHighlightElement.parentNode.insertBefore(bubbleIcon, lastHighlightElement.nextSibling);
            } else {
                lastHighlightElement.parentNode.appendChild(bubbleIcon);
            }
        }
    }

    async addNoteToHighlight(noteId) {
        const noteData = this.notes.find(note => note.id == noteId);
        if (!noteData) return;

        // Find the highlight element using the highlight_id
        const highlightElement = noteData.highlight_id ? 
            document.querySelector(`[data-highlight-id="${noteData.highlight_id}"]`) : null;
        if (!highlightElement) return;

        // Create temporary floating note for editing
        this.createEditableFloatingNote(noteData, highlightElement);
    }

    createEditableFloatingNote(noteData, highlightElement) {
        const rect = highlightElement.getBoundingClientRect();
        const scrollTop = this.readingInterface.getScrollTop();
        
        const floatingNote = document.createElement('div');
        floatingNote.className = 'floating-note editing';
        floatingNote.dataset.noteId = noteData.id;
        
        floatingNote.innerHTML = `
            <div class="floating-note-content">
                <textarea class="form-control" placeholder="Add your thoughts about this highlight..." rows="3">${noteData.note_text || ''}</textarea>
                <div class="floating-note-actions mt-2">
                    <button class="btn btn-sm btn-primary save-note">Save</button>
                    <button class="btn btn-sm btn-secondary cancel-note">Cancel</button>
                </div>
            </div>
        `;

        floatingNote.style.position = 'absolute';
        floatingNote.style.top = (rect.bottom + scrollTop + 5) + 'px';
        floatingNote.style.left = rect.left + 'px';
        floatingNote.style.zIndex = '1001';

        document.body.appendChild(floatingNote);

        // Focus textarea
        const textarea = floatingNote.querySelector('textarea');
        textarea.focus();

        // Bind events
        floatingNote.querySelector('.save-note').addEventListener('click', () => {
            this.saveFloatingNote(noteData.id, textarea.value, floatingNote);
        });

        floatingNote.querySelector('.cancel-note').addEventListener('click', () => {
            floatingNote.remove();
        });
    }

    async saveFloatingNote(noteId, noteText, floatingNoteElement) {
        try {
            // Find the note to get highlight_id and highlight_color
            const noteData = this.notes.find(note => note.id == noteId);
            if (!noteData) {
                throw new Error('Note not found');
            }
            
            const requestData = {
                note_id: noteId,
                content: noteText,
                highlight_color: noteData.highlight_color,
                highlight_id: noteData.highlight_id
            };
            
            // Use ReadingApi to update note
            const data = await this.readingApi.readingInterfacePost('update_note', requestData);
            
            if (data.success) {
                // Update local note data
                const noteIndex = this.notes.findIndex(note => note.id == noteId);
                if (noteIndex !== -1) {
                    this.notes[noteIndex].note_text = noteText;
                }

                floatingNoteElement.remove();
                this.renderNotes();

                // Create permanent floating note if text is not empty
                if (noteText.trim()) {
                    // Find the highlight element using the highlight_id
                    const updatedNote = this.notes[noteIndex];
                    const highlightElement = updatedNote.highlight_id ?
                        document.querySelector(`[data-highlight-id="${updatedNote.highlight_id}"]`) : null;
                    if (highlightElement) {
                        this.createFloatingNote(updatedNote, highlightElement);
                    }
                }
            }
        } catch (error) {
            log.error('Error saving note:', error);
        }
    }

    createFloatingNoteForced(noteData, highlightElement) {
        this._createFloatingNoteInternal(noteData, highlightElement, true);

        // Auto-focus the floating note for immediate editing (like temporary floating notes)
        setTimeout(() => {
            const floatingNote = this.getFloatingNote(noteData.id);
            if (floatingNote) {
                this.enableInlineNoteEditing(floatingNote, noteData, true, false); // autoFocus=true
            }
        }, 100);
    }

    createFloatingNoteWithBubble(noteData, highlightElement, bubbleIconRect) {
        log.info('DEBUG: Creating floating note with bubble icon rect', bubbleIconRect);
        this._createFloatingNoteInternal(noteData, highlightElement, true, bubbleIconRect);

        // Auto-focus the floating note for immediate editing (like temporary floating notes)
        setTimeout(() => {
            const floatingNote = this.getFloatingNote(noteData.id);
            if (floatingNote) {
                this.enableInlineNoteEditing(floatingNote, noteData, true, false); // autoFocus=true
            }
        }, 100);
    }

    createFloatingNote(noteData, highlightElement) {

        // Only create note displays for notes that actually have text content
        if (!noteData.note_text || !noteData.note_text.trim()) {
            // If this is an auto-focus note (user just clicked "Add Note"), allow creation
            // Use highlight_id for matching since note_id may be null for new/deleted notes
            const shouldAutoFocus = this.autoFocusHighlightId && noteData.highlight_id == this.autoFocusHighlightId;
            if (!shouldAutoFocus) {
                return;
            }
        }

        this._createFloatingNoteInternal(noteData, highlightElement, false);
    }

    _createFloatingNoteInternal(noteData, highlightElement, forceFloatingNote = false, bubbleIconRect = null) {

        // Remove existing floating note for this highlight
        const existingNote = this.getFloatingNote(noteData.id);
        if (existingNote) {
            existingNote.remove();
        }

        // Check for overlapping notes before creating new ones (unless forced)
        if (!forceFloatingNote) {
            const overlappingNote = this.findOverlappingNote(noteData);
            if (overlappingNote) {
                // Prevent creating note altogether if there's already a note in these character positions
                return;
            }
        }

        // Store bubble icon reference before potentially removing it
        const bubbleIcon = this.getBubbleIcon(noteData.id);
        if (bubbleIcon && !bubbleIconRect) {
            bubbleIconRect = bubbleIcon.getBoundingClientRect();
        }
        
        // Remove existing mobile note icon for this highlight (except when forcing from bubble click)
        if (bubbleIcon && !forceFloatingNote) {
            bubbleIcon.remove();
        }

        // Use unified width-based logic to determine display mode
        const spaceInfo = this.calculateAvailableSpace();
        const highlightColor = this.getHighlightColor(highlightElement);
        
        // Check both viewport width and available space for floating notes
        // Only show floating notes on very wide screens (>1800px) when right pane is closed, or when there's enough space
        const isVeryWideViewport = window.innerWidth >= 1800;
        const rightPane = document.getElementById('right-pane');
        const isRightPaneOpen = rightPane && !rightPane.classList.contains('collapsed');
        
        // Check current line width setting - if full width, always use bubble icons (except for forced)
        const bookContent = document.getElementById('book-content') || document.querySelector('.book-content');
        const isFullWidth = bookContent && bookContent.classList.contains('line-width-full');
        
        // Show floating notes only when:
        // 1. Very wide screen (1800px+) AND right pane closed, OR
        // 2. Sufficient space available regardless of screen size
        // 3. Force floating note (bubble icon clicks)
        // 4. NOT full line width (unless forced)
        const shouldShowFloatingNote = forceFloatingNote ||
                                      (!isFullWidth && (
                                          (isVeryWideViewport && !isRightPaneOpen) ||
                                          (window.innerWidth >= 1400 && spaceInfo.hasEnoughSpace && spaceInfo.availableSpace >= 250)
                                      ));

        if (shouldShowFloatingNote) {
            // Enough space and large viewport: Create floating note
            const floatingNote = document.createElement('div');
            floatingNote.className = `floating-note desktop-note font-12 p-2 rounded-1 note-${highlightColor}`;
            floatingNote.dataset.noteId = noteData.id;
            
            // Show placeholder text if no content, unless this note should auto-focus
            // Check both note_id and highlight_id for auto-focus (highlight_id for new/deleted notes)
            const shouldAutoFocus = (this.autoFocusNoteId && noteData.id == this.autoFocusNoteId) ||
                                   (this.autoFocusHighlightId && noteData.highlight_id == this.autoFocusHighlightId);
            
            if (!noteData.note_text || !noteData.note_text.trim()) {
                if (shouldAutoFocus) {
                    // For auto-focus notes, show empty content - editing will be enabled immediately
                    floatingNote.textContent = '';
                    floatingNote.classList.add('empty-note', 'auto-focus-note');
                } else {
                    floatingNote.innerHTML = '';
                    floatingNote.classList.add('empty-note');
                }
            } else {
                floatingNote.innerHTML = this.escapeHtml(noteData.note_text);
            }
            floatingNote.style.cursor = 'pointer';
            floatingNote.style.pointerEvents = 'auto';
            floatingNote.title = noteData.note_text ? '' : '';
            
            // Store character position data for more accurate positioning
            if (noteData.character_start !== null && noteData.character_end !== null) {
                floatingNote.dataset.characterStart = noteData.character_start;
                floatingNote.dataset.characterEnd = noteData.character_end;
            }
            
            // Position the floating note
            const rect = highlightElement.getBoundingClientRect();
            const isMobile = this.isMobileDevice();
            
            // Check if we have bubble icon position (either from existing icon or stored position)
            const currentBubbleIcon = this.getBubbleIcon(noteData.id);
            const effectiveBubbleRect = currentBubbleIcon ? currentBubbleIcon.getBoundingClientRect() : bubbleIconRect;
            
            if (effectiveBubbleRect && isMobile) {
                // Center both horizontally and vertically when opened from bubble icon on mobile
                // All positioning is handled by the CSS class
                floatingNote.classList.add('bubble-positioned');
            } else if (isMobile) {
                // Mobile positioning without bubble: center on screen
                floatingNote.style.position = 'fixed';
                floatingNote.style.top = '50%';
                floatingNote.style.left = '50%';
                floatingNote.style.transform = 'translate(-50%, -50%)';
                floatingNote.style.maxWidth = '90vw';
                floatingNote.style.maxHeight = '80vh';
                floatingNote.style.zIndex = '1000';
                floatingNote.classList.add('mobile-positioned');
            } else {
                // Desktop positioning: centered horizontally, smart vertical positioning
                const spaceInfo = this.calculateAvailableSpace();
                const noteLeft = this.calculateNotePosition(spaceInfo);

                // Try vertical positioning: below bubble icon -> above highlight -> centered
                let noteTop;
                if (effectiveBubbleRect) {
                    log.info('DEBUG: Desktop with bubble icon, using smart vertical positioning');
                    noteTop = this.calculateVerticalPosition(effectiveBubbleRect, rect);
                } else {
                    noteTop = this.calculateNoteTopPosition(rect);
                }
                
                floatingNote.style.position = 'fixed';
                floatingNote.style.top = `${noteTop}px`;
                floatingNote.style.left = `${noteLeft}px`;
                floatingNote.style.right = 'auto';
                floatingNote.style.transform = 'none';
                floatingNote.style.zIndex = '1001';
            }

            document.body.appendChild(floatingNote);

            // Store references
            highlightElement.floatingNote = floatingNote;
            floatingNote.highlightElement = highlightElement;
            
            // Add click handler to floating note for editing
            floatingNote.addEventListener('click', (e) => {
                e.stopPropagation();
                this.enableInlineNoteEditing(floatingNote, noteData, false, false); // autoFocus=false, isNewNote=false
            });
            
            // Auto-trigger editing for newly created notes that should auto-focus
            if (shouldAutoFocus) {
                // Use a small delay to ensure the DOM is ready
                setTimeout(() => {
                    this.enableInlineNoteEditing(floatingNote, noteData, true, true); // autoFocus=true, isNewNote=true
                }, 10);
            }

            // Add hover effects
            highlightElement.addEventListener('mouseenter', () => {
                floatingNote.style.opacity = '1';
                floatingNote.style.transform = 'scale(1.02)';
            });

            highlightElement.addEventListener('mouseleave', () => {
                floatingNote.style.opacity = '1';
                floatingNote.style.transform = 'scale(1)';
            });

            // Update position on scroll and resize - pass cached values for performance
            this.updateFloatingNotePosition(floatingNote, highlightElement, spaceInfo, isMobile);

            // Check for overlaps with other floating notes and adjust heights if needed
            setTimeout(() => {
                this.adjustFloatingNoteHeights();
            }, 20); // Small delay to ensure positioning is complete
        } else {
            // Limited space or smaller viewport: Create bubble icon
            // Don't create bubble icon without a valid note ID
            if (!noteData.id || noteData.id === null) {
                return;
            }

            // First check if bubble icon already exists for this note
            const existingBubbleIcon = this.getBubbleIcon(noteData.id);
            if (existingBubbleIcon) {
                // Update existing bubble icon
                existingBubbleIcon.title = noteData.note_text || '';
                return; // Don't create duplicate
            }

            const bubbleIcon = document.createElement('i');
            bubbleIcon.className = 'bi bi-chat-left-fill mobile-note-icon';
            bubbleIcon.dataset.noteId = noteData.id;
            bubbleIcon.title = noteData.note_text || '';

            // Click handler is managed by EventManager.handleMobileNoteClick
            // No individual click handler needed here

            // Position after the LAST highlight span element (for multi-span highlights)
            // IMPORTANT: Only search within the book content area, NOT in the notes panel
            const highlightId = noteData.highlight_id;
            const bookContent = document.getElementById('book-content');
            if (!bookContent) return;

            const allHighlightElements = bookContent.querySelectorAll(`[data-highlight-id="${highlightId}"]`);
            const lastHighlightElement = allHighlightElements[allHighlightElements.length - 1];

            if (!lastHighlightElement) {
                return;
            }

            // Check if there's already a bubble icon after this highlight
            const nextSibling = lastHighlightElement.nextSibling;
            if (nextSibling && nextSibling.classList && nextSibling.classList.contains('mobile-note-icon')) {
                // Don't add another bubble icon if one already exists
                return;
            }

            if (lastHighlightElement.nextSibling) {
                lastHighlightElement.parentNode.insertBefore(bubbleIcon, lastHighlightElement.nextSibling);
            } else {
                lastHighlightElement.parentNode.appendChild(bubbleIcon);
            }
            
            // Auto-trigger temporary note for newly created notes that should auto-focus
            // Check both note_id and highlight_id (highlight_id for new/deleted notes)
            const shouldAutoFocus = (this.autoFocusNoteId && noteData.id == this.autoFocusNoteId) ||
                                   (this.autoFocusHighlightId && noteData.highlight_id == this.autoFocusHighlightId);
            if (shouldAutoFocus) {
                // Use a small delay to ensure the DOM is ready
                setTimeout(() => {
                    this.showTemporaryFloatingNote(bubbleIcon, noteData);
                }, 10);
            }
        }
    }



    getHighlightColor(highlightElement) {
        const classList = highlightElement.className;
        if (classList.includes('highlight-yellow')) return 'yellow';
        if (classList.includes('highlight-green')) return 'green';
        if (classList.includes('highlight-blue')) return 'blue';
        if (classList.includes('highlight-purple')) return 'purple';
        return 'yellow'; // default
    }

    isMobileDevice() {
        // Check for touch device and mobile screen size
        return ('ontouchstart' in window || navigator.maxTouchPoints > 0) && 
               (window.innerWidth <= 1024 || /Android|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent));
    }


    calculateNotePosition(spaceInfo) {
        return spaceInfo.contentRight; // No gap - positioned right at content edge since book content has its own padding/margin
    }

    calculateVerticalPosition(bubbleRect, highlightRect) {
        // Vertical positioning with fallbacks:
        // 1. Try 10px below bubble icon
        // 2. Try 10px above highlight top
        // 3. Fall back to centered on screen

        const noteHeight = 40; // Minimum note height
        const padding = 10;
        const viewport = {
            height: window.innerHeight
        };

        log.info('DEBUG: Vertical positioning calculation', {
            bubbleBottom: bubbleRect.bottom,
            highlightTop: highlightRect.top,
            viewportHeight: viewport.height,
            noteHeight: noteHeight,
            padding: padding
        });

        // Strategy 1: 10px below bubble icon
        const belowBubble = bubbleRect.bottom + padding;
        if (belowBubble + noteHeight <= viewport.height - padding) {
            log.info('DEBUG: Using strategy 1 - Below bubble icon', {
                position: belowBubble,
                spaceNeeded: belowBubble + noteHeight,
                spaceAvailable: viewport.height - padding
            });
            return belowBubble;
        }

        // Strategy 2: 10px above highlight top
        const aboveHighlight = highlightRect.top - noteHeight - padding;
        if (aboveHighlight >= padding) {
            log.info('DEBUG: Using strategy 2 - Above highlight', {
                position: aboveHighlight,
                spaceFromTop: aboveHighlight,
                minimumSpace: padding
            });
            return aboveHighlight;
        }

        // Strategy 3: Centered on screen (fallback)
        const centered = (viewport.height / 2) - (noteHeight / 2);
        log.info('DEBUG: Using strategy 3 - Centered fallback', {
            position: centered,
            reason: 'No space above or below'
        });
        return centered;
    }

    hasOverlappingCharacterPositions(noteData) {
        return this.findOverlappingNote(noteData) !== null;
    }

    findOverlappingNote(noteData) {
        // Find and return the first overlapping note, or null if none found
        const newStart = noteData.character_start;
        const newEnd = noteData.character_end;
        const newChapter = noteData.chapter_number;
        const newNoteId = noteData.id;

        // Skip if no character position data
        if (newStart === null || newEnd === null || newStart === undefined || newEnd === undefined) {
            return null;
        }

        // Check against all existing notes in the same chapter
        for (const existingNote of this.notes) {
            // Skip the same note (when updating existing notes)
            if (existingNote.id === newNoteId) {
                continue;
            }

            // Skip notes in different chapters
            if (existingNote.chapter_number !== newChapter) {
                continue;
            }

            // Skip notes without character position data
            if (existingNote.character_start === null || existingNote.character_end === null ||
                existingNote.character_start === undefined || existingNote.character_end === undefined) {
                continue;
            }

            const existingStart = existingNote.character_start;
            const existingEnd = existingNote.character_end;

            // Check for character position overlap
            // Two ranges overlap if: start1 < end2 && start2 < end1
            const hasOverlap = newStart < existingEnd && existingStart < newEnd;

            if (hasOverlap) {
                // Only consider it a blocking overlap if the existing note has content
                // This allows notes with actual content to display even if they overlap with highlight-only notes
                if (existingNote.note_text && existingNote.note_text.trim()) {
                    // Both notes have content - prioritize the longer/more specific one
                    const newTextLength = noteData.selected_text ? noteData.selected_text.length : 0;
                    const existingTextLength = existingNote.selected_text ? existingNote.selected_text.length : 0;

                    // If the new note has longer selected text, allow it (don't block)
                    if (newTextLength > existingTextLength) {
                        return null; // Don't block - allow the more specific note
                    }

                    return existingNote; // Block with shorter/equal text
                }
                // If existing note has no content, don't block creation of notes with content
            }
        }

        return null; // No overlapping note found
    }

    showContextMenuForNote(noteData) {
        // Find the highlight element for this note
        const highlightElement = document.querySelector(`[data-highlight-id="${noteData.highlight_id}"]`);

        if (highlightElement) {
            // Use the existing highlight click handler to show the context menu
            this.handleHighlightClick(noteData, highlightElement);
        }
    }

    updateFloatingNotePosition(floatingNote, highlightElement, cachedSpaceInfo = null, cachedIsMobile = null) {
        // Position the note immediately (called from updateAllFloatingNotePositions)
        // No individual scroll listeners needed - handled centrally now
        if (!document.body.contains(highlightElement) || !document.body.contains(floatingNote)) {
            return;
        }

        const noteId = floatingNote.dataset.noteId;
        const bubbleIcon = this.getBubbleIcon(noteId);
        const isMobile = cachedIsMobile !== null ? cachedIsMobile : this.isMobileDevice();
        
        if (bubbleIcon) {
            // Center both horizontally and vertically when bubble-positioned
            // Remove any conflicting inline styles - let CSS handle all positioning
            floatingNote.style.top = '';
            floatingNote.style.left = '';
            floatingNote.style.transform = '';
            floatingNote.classList.remove('mobile-positioned');
            floatingNote.classList.add('bubble-positioned');
        } else if (isMobile) {
            // Mobile positioning: keep centered - no expensive calculations needed
            floatingNote.style.top = '50%';
            floatingNote.style.left = '50%';
            floatingNote.style.transform = 'translate(-50%, -50%)';
            floatingNote.classList.add('mobile-positioned');
            floatingNote.classList.remove('bubble-positioned');
        } else {
            // Desktop positioning: centered horizontally, smart vertical positioning
            const spaceInfo = cachedSpaceInfo || this.calculateAvailableSpace();
            const rect = highlightElement.getBoundingClientRect();
            const noteLeft = this.calculateNotePosition(spaceInfo);

            // Try vertical positioning: below bubble icon -> above highlight -> centered
            let noteTop;
            if (bubbleIcon) {
                const bubbleRect = bubbleIcon.getBoundingClientRect();
                noteTop = this.calculateVerticalPosition(bubbleRect, rect);
            } else {
                noteTop = this.calculateNoteTopPosition(rect);
            }

            floatingNote.style.top = `${noteTop}px`;
            floatingNote.style.left = `${noteLeft}px`;
            floatingNote.style.transform = 'none';
            floatingNote.classList.remove('mobile-positioned', 'bubble-positioned');
        }

        // Store reference for the central positioning system
        floatingNote.highlightElement = highlightElement;
    }

    updateAllFloatingNotePositions() {
        // Prevent recursive calls
        if (this._isUpdatingPositions) {
            return;
        }
        this._isUpdatingPositions = true;
        
        try {
            // Find all floating notes (including those without desktop-note class for backward compatibility)
            const floatingNotes = document.querySelectorAll('.floating-note');
            const bubbleIcons = document.querySelectorAll('.mobile-note-icon');
            
            // Early return if no notes AND no bubble icons
            if (floatingNotes.length === 0 && bubbleIcons.length === 0) {
                return;
            }
            
            // If we have bubble icons but no floating notes, we need to check if they should be converted
            if (floatingNotes.length === 0 && bubbleIcons.length > 0) {
                // Check if conditions are right for floating notes
                const spaceInfo = this.calculateAvailableSpace();
                const isVeryWideViewport = window.innerWidth >= 1800;
                const rightPane = document.getElementById('right-pane');
                const isRightPaneOpen = rightPane && !rightPane.classList.contains('collapsed');
                const bookContent = document.getElementById('book-content') || document.querySelector('.book-content');
                const isFullWidth = bookContent && bookContent.classList.contains('line-width-full');
                
                const shouldShowFloatingNote = !isFullWidth && (
                    (isVeryWideViewport && !isRightPaneOpen) || 
                    (window.innerWidth >= 1400 && spaceInfo.hasEnoughSpace && spaceInfo.availableSpace >= 250)
                );
                
                if (shouldShowFloatingNote) {
                    // Convert each bubble icon back to floating note
                    bubbleIcons.forEach(bubbleIcon => {
                        const noteId = bubbleIcon.dataset.noteId;
                        
                        // Find the note data
                        const noteData = this.notes.find(n => n.id == noteId);
                        if (noteData) {
                            // Find the highlight element
                            const highlightElement = document.querySelector(`[data-highlight-id="${noteData.highlight_id}"]`);
                            if (highlightElement) {
                                // Remove the bubble icon and create floating note
                                bubbleIcon.remove();
                                this.createFloatingNote(noteData, highlightElement);
                            }
                        }
                    });
                }
                return;
            }

            // Cache expensive operations that are the same for all notes (minimal performance optimization)
            const spaceInfo = this.calculateAvailableSpace();
            const isVeryWideViewport = window.innerWidth >= 1800;
            const rightPane = document.getElementById('right-pane');
            const isRightPaneOpen = rightPane && !rightPane.classList.contains('collapsed');

        floatingNotes.forEach(note => {
            // Get the associated highlight element (restored original logic)
            const noteId = note.getAttribute('data-note-id');
            // Find the highlight by looking for the note's highlight_id
            const noteData = this.notes.find(n => n.id == noteId);
            let highlightElement = null;
            
            if (noteData && noteData.highlight_id) {
                // Find the first span with this highlight_id (highlights can span multiple elements)
                highlightElement = document.querySelector(`[data-highlight-id="${noteData.highlight_id}"]`);
            }
            
            // If no highlight element by ID, try to find it using stored reference or character position
            if (!highlightElement) {
                highlightElement = note.highlightElement;
                
                if (!highlightElement && note.dataset.characterStart && note.dataset.characterEnd) {
                    highlightElement = this.findHighlightElementByPosition(
                        parseInt(note.dataset.characterStart),
                        parseInt(note.dataset.characterEnd)
                    );
                    // Store the reference for future use
                    if (highlightElement) {
                        note.highlightElement = highlightElement;
                        highlightElement.floatingNote = note;
                    }
                }
            }
            
            if (!highlightElement || !highlightElement.parentNode) {
                // Don't hide notes that are currently being edited (new notes being created)
                if (note.classList.contains('active-editing')) {
                    return;
                }
                note.style.display = 'none';
                return;
            }

            // Use unified width-based logic to determine display mode
            
            // Check current line width setting - if full width, always use bubble icons
            const bookContent = document.getElementById('book-content') || document.querySelector('.book-content');
            const isFullWidth = bookContent && bookContent.classList.contains('line-width-full');
            
            // Show floating notes only when there's sufficient space and appropriate screen size AND not full width
            const shouldShowFloatingNote = !isFullWidth && (
                (isVeryWideViewport && !isRightPaneOpen) || 
                (window.innerWidth >= 1400 && spaceInfo.hasEnoughSpace && spaceInfo.availableSpace >= 250)
            );
            
            // If conditions not met for floating notes, convert to bubble icon
            if (!shouldShowFloatingNote) {
                // Don't hide bubble-positioned notes that are currently being edited
                if (note.classList.contains('bubble-positioned') && note.classList.contains('active-editing')) {
                    // Skip hiding this note - it's a mobile bubble modal being edited
                    return;
                }
                
                // Don't remove and recreate notes if this note is currently being edited
                if (note.classList.contains('active-editing')) {
                    note.style.display = 'none';
                    return; // Skip conversion during editing
                }

                // Check if bubble icon already exists
                const existingIcon = this.findExistingBubbleIcon(noteId);

                // Always remove the floating note when conditions say not to show it
                // This prevents hidden floating notes from persisting and appearing unexpectedly
                const noteData = this.notes.find(n => n.id == noteId);
                if (noteData) {
                    // Temporarily disable event handlers to prevent recursion
                    const wasRefreshing = this._isRefreshingDisplayModes;
                    const wasUpdating = this._isUpdatingPositions;
                    this._isRefreshingDisplayModes = true;
                    this._isUpdatingPositions = true;

                    try {
                        note.remove();
                        // Only create bubble icon if one doesn't exist
                        if (!existingIcon) {
                            this.createFloatingNote(noteData, highlightElement);
                        }
                    } finally {
                        this._isRefreshingDisplayModes = wasRefreshing;
                        this._isUpdatingPositions = wasUpdating;
                    }
                } else {
                    note.style.display = 'none';
                }
                return;
            }

            // Check if there's a bubble icon that needs to be removed
            const existingBubbleIcon = this.getBubbleIcon(noteId);
            if (existingBubbleIcon) {
                existingBubbleIcon.remove();
            }

            // Continue with positioning the floating note (restored original logic)
            if (highlightElement && highlightElement.parentNode) {
                // First ensure the note is not hidden
                if (note.style.display === 'none') {
                    note.style.display = 'block';
                }
                // Recalculate position based on current highlight element position
                const rect = highlightElement.getBoundingClientRect();

                // Only update if the highlight element is visible and has dimensions
                if (rect.height > 0 && rect.width > 0) {
                    // Remove bubble-positioned class when converting to regular floating note
                    note.classList.remove('bubble-positioned');
                    
                    const noteLeft = this.calculateNotePosition(spaceInfo);
                    const noteTop = this.calculateNoteTopPosition(rect);

                    note.style.top = `${noteTop}px`;
                    note.style.left = `${noteLeft}px`;
                    // Clear any transform that bubble-positioned might have set
                    note.style.transform = '';

                    // Check if note would fit within available space
                    const noteWidth = 180; // Approximate width of floating note
                    const noteRight = noteLeft + noteWidth;
                    
                    if (noteRight > spaceInfo.maxRightPosition) {
                        // Note would be cut off - convert to bubble icon instead
                        note.style.display = 'none';
                        
                        const existingIcon = this.findExistingBubbleIcon(noteId);
                        if (!existingIcon) {
                            // Get the full note data from the notes array instead of reconstructing it partially
                            const noteData = this.notes.find(n => n.id == noteId);
                            if (noteData) {
                                // Temporarily disable event handlers to prevent recursion
                                const wasRefreshing = this._isRefreshingDisplayModes;
                                const wasUpdating = this._isUpdatingPositions;
                                this._isRefreshingDisplayModes = true;
                                this._isUpdatingPositions = true;
                                
                                try {
                                    note.remove();
                                    this.createFloatingNote(noteData, highlightElement);
                                } finally {
                                    this._isRefreshingDisplayModes = wasRefreshing;
                                    this._isUpdatingPositions = wasUpdating;
                                }
                            }
                        }
                    } else {
                        // Show the floating note regardless of viewport position
                        // Floating notes should always be positioned and visible, browser handles viewport clipping
                        note.style.display = 'block';
                    }
                } else {
                    // Hide note if highlight element has no dimensions
                    note.style.display = 'none';
                }
            } else {
                // Hide note if highlight element cannot be found
                note.style.display = 'none';
            }
        });

        // Check for highlights that have notes but no floating notes or bubble icons
        // This handles the case where right pane is toggled and we need to create bubble icons
        this.notes.forEach(noteData => {
            if (noteData.note_type === 'highlight') {
                const highlightElement = noteData.highlight_id ? 
                    document.querySelector(`[data-highlight-id="${noteData.highlight_id}"]`) : null;
                if (highlightElement) {
                    // Check if this highlight has any note display (floating note or bubble icon)
                    const hasFloatingNote = this.getFloatingNote(noteData.id);
                    const hasBubbleIcon = this.getBubbleIcon(noteData.id);
                    
                    if (!hasFloatingNote && !hasBubbleIcon) {
                        
                        // Check if any note is currently being edited - if so, skip creation
                        const isAnyNoteBeingEdited = document.querySelector('.floating-note.active-editing');
                        if (isAnyNoteBeingEdited) {
                            return; // Skip creating new notes while editing is active
                        }
                        
                        // No note display exists - create the appropriate one based on space
                        // Temporarily disable event handlers to prevent recursion
                        const wasRefreshing = this._isRefreshingDisplayModes;
                        const wasUpdating = this._isUpdatingPositions;
                        this._isRefreshingDisplayModes = true;
                        this._isUpdatingPositions = true;
                        
                        try {
                            this.createFloatingNote(noteData, highlightElement);
                        } finally {
                            this._isRefreshingDisplayModes = wasRefreshing;
                            this._isUpdatingPositions = wasUpdating;
                        }
                    } else {
                        // Handle conversion between display modes based on current space
                        const spaceInfo = this.calculateAvailableSpace();
                        const isVeryWideViewport = window.innerWidth >= 1800;
                        const rightPane = document.getElementById('right-pane');
                        const isRightPaneOpen = rightPane && !rightPane.classList.contains('collapsed');
                        const shouldShowFloatingNote = (isVeryWideViewport && !isRightPaneOpen) || 
                                                      (window.innerWidth >= 1400 && spaceInfo.hasEnoughSpace && spaceInfo.availableSpace >= 250);
                        
                        if (shouldShowFloatingNote && hasBubbleIcon && !hasFloatingNote) {
                            // Check if any note is currently being edited before converting
                            const isAnyNoteBeingEdited = document.querySelector('.floating-note.active-editing');
                            if (isAnyNoteBeingEdited) {
                                return; // Skip conversion while editing is active
                            }
                            
                            // Convert bubble icon to floating note when space becomes available
                            
                            // Temporarily disable event handlers to prevent recursion
                            const wasRefreshing = this._isRefreshingDisplayModes;
                            const wasUpdating = this._isUpdatingPositions;
                            this._isRefreshingDisplayModes = true;
                            this._isUpdatingPositions = true;
                            
                            try {
                                hasBubbleIcon.remove();
                                this.createFloatingNote(noteData, highlightElement);
                            } finally {
                                this._isRefreshingDisplayModes = wasRefreshing;
                                this._isUpdatingPositions = wasUpdating;
                            }
                        }
                    }
                }
            }
        });

        // Update positions of floating color selectors
        this.updateFloatingColorSelectorPositions();

        // Check for overlaps and adjust heights after all positioning is complete
        setTimeout(() => {
            this.adjustFloatingNoteHeights();
        }, 10); // Small delay to ensure all positioning is complete

        } finally {
            this._isUpdatingPositions = false;
        }
    }

    refreshAllNoteDisplayModes() {
        // Don't refresh display modes if any note is currently being edited
        const isAnyNoteBeingEdited = document.querySelector('.floating-note.active-editing');
        if (isAnyNoteBeingEdited) {
            return; // Skip refresh during editing
        }
        
        // Clean up any duplicate bubble icons before refreshing
        this.removeDuplicateBubbleIcons();
        
        // Recalculate and refresh display mode for all existing notes
        // This method switches between floating notes and bubble icons based on current available space
        
        
        // The updateAllFloatingNotePositions method now handles both conversions:
        // 1. Floating notes -> bubble icons when space is insufficient
        // 2. Bubble icons -> floating notes when space becomes available
        this.updateAllFloatingNotePositions();
    }

    // Debug method to manually test the refresh
    debugRefreshNotes() {
        this.refreshAllNoteDisplayModes();
    }

    findHighlightElementByPosition(startPos, endPos) {
        // Try to find highlight element by character position
        // This is a fallback method for when note ID matching fails
        const highlights = document.querySelectorAll('[data-character-start]');
        for (const highlight of highlights) {
            const highlightStart = parseInt(highlight.dataset.characterStart);
            const highlightEnd = parseInt(highlight.dataset.characterEnd);
            if (highlightStart === startPos && highlightEnd === endPos) {
                return highlight;
            }
        }
        return null;
    }

    /**
     * Helper method to get bubble icon for a note
     * @param {string|number} noteId - The note ID
     * @returns {HTMLElement|null} The bubble icon element or null
     */
    getBubbleIcon(noteId) {
        return document.querySelector(`.mobile-note-icon[data-note-id="${noteId}"]`);
    }

    /**
     * Helper method to get floating note element
     * @param {string|number} noteId - The note ID
     * @returns {HTMLElement|null} The floating note element or null
     */
    getFloatingNote(noteId) {
        return document.querySelector(`.floating-note[data-note-id="${noteId}"]`);
    }

    /**
     * Helper method to get color selector for a note
     * @param {string|number} noteId - The note ID
     * @returns {HTMLElement|null} The color selector element or null
     */
    getColorSelector(noteId) {
        return document.querySelector(`.floating-note-color-selector-fixed[data-note-id="${noteId}"]`);
    }

    findExistingBubbleIcon(noteId) {
        // For multi-span highlights, check after the LAST highlight element
        const noteData = this.notes.find(n => n.id == noteId);
        if (noteData) {
            const highlightId = noteData.highlight_id;
            const allHighlightElements = document.querySelectorAll(`[data-highlight-id="${highlightId}"]`);
            const lastHighlightElement = allHighlightElements[allHighlightElements.length - 1];
            
            // Check if next sibling of last highlight element is a bubble icon
            if (lastHighlightElement) {
                const nextSibling = lastHighlightElement.nextElementSibling;
                if (nextSibling && nextSibling.classList.contains('mobile-note-icon')) {
                    return nextSibling;
                }
            }
        }
        
        // Fallback: use helper method
        return this.getBubbleIcon(noteId);
    }

    updateFloatingColorSelectorPositions() {
        // Find all floating color selectors
        const colorSelectors = document.querySelectorAll('.floating-note-color-selector-fixed');

        colorSelectors.forEach(colorSelector => {
            const noteId = colorSelector.dataset.noteId;
            const floatingNote = this.getFloatingNote(noteId);
            
            if (floatingNote && floatingNote.style.display !== 'none') {
                const noteRect = floatingNote.getBoundingClientRect();
                
                // Special positioning for bubble-positioned floating notes
                if (floatingNote.classList.contains('bubble-positioned')) {
                    colorSelector.style.top = `${noteRect.top - 40}px`; // Extra space above smaller note
                    colorSelector.style.left = `${noteRect.left + (noteRect.width / 2)}px`;
                    colorSelector.style.transform = 'translateX(-50%)';
                    
                    // Ensure color selector doesn't go off-screen
                    const colorSelectorWidth = 120;
                    const windowWidth = window.innerWidth;
                    const leftEdge = noteRect.left + (noteRect.width / 2) - (colorSelectorWidth / 2);
                    
                    if (leftEdge < 10) {
                        colorSelector.style.left = '10px';
                        colorSelector.style.transform = 'none';
                    } else if (leftEdge + colorSelectorWidth > windowWidth - 10) {
                        colorSelector.style.left = (windowWidth - colorSelectorWidth - 10) + 'px';
                        colorSelector.style.transform = 'none';
                    }
                } else {
                    // Regular positioning for desktop floating notes
                    colorSelector.style.top = `${noteRect.top - 35}px`;
                    colorSelector.style.left = `${noteRect.left + (noteRect.width / 2)}px`;
                    colorSelector.style.transform = 'translateX(-50%)';
                }
                
                colorSelector.style.display = 'block'; // Ensure it's visible
            } else {
                // Hide color selector if note is hidden
                colorSelector.style.display = 'none';
            }
        });
    }

    renderNotes() {
        const notesContainer = document.getElementById('notes-list');
        if (!notesContainer) {
            return;
        }

        // Clean up any duplicate bubble icons before rendering
        this.removeDuplicateBubbleIcons();
        
        // Clean up any orphaned color selectors
        this.cleanupColorSelector(null);

        // Ensure this.notes is always an array
        if (!Array.isArray(this.notes)) {
            log.warn('this.notes is not an array:', this.notes);
            this.notes = [];
        }

        if (this.notes.length === 0) {
            notesContainer.innerHTML = `
                <div class="text-center py-4">
                    <i class="bi bi-highlighter text-muted fs-1"></i>
                    <p class="text-muted">No highlights or notes yet</p>
                    <small class="text-muted">Select text to create highlights and add notes</small>
                </div>
            `;
            return;
        }

        // Sort notes by appearance order in the book
        const sortedNotes = [...this.notes].sort((a, b) => {
            // First sort by chapter number
            const chapterA = a.chapter_number || 999999; // Put notes without chapter at end
            const chapterB = b.chapter_number || 999999;
            if (chapterA !== chapterB) {
                return chapterA - chapterB;
            }
            // If same chapter, sort by character position
            const posA = a.character_start || 0;
            const posB = b.character_start || 0;
            if (posA !== posB) {
                return posA - posB;
            }
            // If same position, sort by creation date as fallback
            const dateA = a.created_at ? new Date(a.created_at) : new Date();
            const dateB = b.created_at ? new Date(b.created_at) : new Date();
            return dateA - dateB;
        });

        const notesHTML = sortedNotes.map(note => {
            // Use reusable method for chapter title
            let chapterTitle = this.readingInterface.getChapterTitle(note);

            // Determine if note has content for menu text
            const hasNoteText = note.note_text && note.note_text.trim().length > 0;
            const editText = hasNoteText ? 'Edit Note' : 'Add Note';
            const editIcon = hasNoteText ? 'bi-pencil' : 'bi-plus';

            // Use note.id if available, otherwise fall back to highlight_id for identification
            const itemId = note.id || note.highlight_id;
            const idType = note.id ? 'note' : 'highlight';

            return `
                <div class="note-item-minimal note-${note.highlight_color}"
                     data-color="${note.highlight_color}"
                     data-note-id="${note.id || ''}"
                     data-panel-highlight-id="${note.highlight_id || ''}"
                     data-id-type="${idType}"
                     data-chapter-number="${note.chapter_number || this.readingInterface.currentChapter}"
                     data-character-start="${note.character_start || 0}"
                     data-character-end="${note.character_end || 0}"
                     data-selected-text="${encodeURIComponent(note.selected_text || '')}"
                     onclick="window.readingInterface.navigateToNote(this)">
                    <div class="note-meta-minimal">
                        <span class="note-meta-text">
                            ${chapterTitle ? `${chapterTitle} • ` : ''}${note.created_at ? new Date(note.created_at).toLocaleDateString() : 'Just now'}
                        </span>
                        <div class="note-actions-menu">
                            <button class="note-actions-btn dropdown-toggle"
                                    type="button"
                                    data-bs-toggle="dropdown"
                                    aria-expanded="false"
                                    onclick="event.stopPropagation()">
                                <i class="bi bi-three-dots"></i>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <li><a class="dropdown-item" href="#" onclick="event.stopPropagation(); window.readingInterface.notesManager.startInlineNotePanelEdit('${itemId}', '${idType}'); return false;">
                                    <i class="bi ${editIcon} me-2"></i>${editText}
                                </a></li>
                                <li><a class="dropdown-item text-danger" href="#" onclick="event.stopPropagation(); window.readingInterface.notesManager.confirmDeleteNote('${itemId}', '${idType}'); return false;">
                                    <i class="bi bi-trash me-2"></i>Delete
                                </a></li>
                            </ul>
                        </div>
                    </div>
                    <div class="note-content-minimal" data-note-id="${note.id || ''}" data-panel-highlight-id="${note.highlight_id || ''}">
                        ${note.selected_text ? `
                            <div class="note-quote highlight-${note.highlight_color} mb-2">
                                "${note.selected_text}"
                            </div>
                        ` : ''}
                        ${note.note_text ? `
                            <div class="note-text-minimal">${note.note_text}</div>
                        ` : ``}
                    </div>
                </div>
            `;
        }).join('');
        
        notesContainer.innerHTML = notesHTML;
        // Apply current filter after rendering
        this.applyCurrentFilter();
    }

    applyCurrentFilter() {
        // Apply the current filter state to newly rendered notes
        if (this.currentFilter && this.currentFilter !== 'all') {
            const noteItems = document.querySelectorAll('#notes-list .note-item-minimal');
            let visibleCount = 0;
            
            noteItems.forEach(item => {
                if (item.dataset.color === this.currentFilter) {
                    item.style.display = 'block';
                    visibleCount++;
                } else {
                    item.style.display = 'none';
                }
            });

            // Show "no notes" message if no notes match the filter
            if (visibleCount === 0) {
                const notesContainer = document.getElementById('notes-list');
                if (notesContainer) {
                    notesContainer.innerHTML = `
                        <div class="text-center py-4">
                            <i class="bi bi-funnel text-muted fs-1"></i>
                            <p class="text-muted">No ${this.currentFilter} highlights</p>
                            <small class="text-muted">Try selecting a different color filter</small>
                        </div>
                    `;
                }
            }
        }
    }

    filterNotes(color) {
        this.currentFilter = this.currentFilter === color ? 'all' : color;
        this.renderNotes();

        // Update filter button states
        document.querySelectorAll('.color-dot').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.color === this.currentFilter);
        });
    }

    async scrollToNote(noteId) {
        const noteData = this.notes.find(note => note.id == noteId);
        if (!noteData) return;

        // Ensure chapter is loaded
        await this.readingInterface.chapterManager.ensureChapterLoaded(noteData.chapter_number);

        // Find highlight element using highlight_id
        const highlightElement = noteData.highlight_id ?
            document.querySelector(`[data-highlight-id="${noteData.highlight_id}"]`) : null;
        if (highlightElement) {
            highlightElement.scrollIntoView({ behavior: 'smooth', block: 'center' });

            // Briefly highlight the note
            highlightElement.classList.add('pulse-highlight');
            setTimeout(() => {
                highlightElement.classList.remove('pulse-highlight');
            }, 2000);
        }
    }

    async scrollToHighlightById(highlightId) {
        const highlightElement = document.querySelector(`[data-highlight-id="${highlightId}"]`);
        if (highlightElement) {
            highlightElement.scrollIntoView({ behavior: 'smooth', block: 'center' });
            highlightElement.classList.add('pulse-highlight');
            setTimeout(() => {
                highlightElement.classList.remove('pulse-highlight');
            }, 2000);
        }
    }

    /**
     * Find the note that is currently most visible in the center pane viewport
     * Feature 044: Used when opening the right pane to scroll to the relevant note
     */
    getCurrentlyVisibleNote() {
        // Get all highlights with notes
        const highlights = document.querySelectorAll('.highlight-yellow, .highlight-green, .highlight-blue, .highlight-purple');
        if (highlights.length === 0) return null;

        // Get the center pane - this is the actual scrolling container
        const centerPane = document.querySelector('.center-pane');
        if (!centerPane) return null;

        // Get viewport dimensions
        const centerPaneRect = centerPane.getBoundingClientRect();
        const viewportCenter = centerPaneRect.top + (centerPaneRect.height / 2);

        let closestNote = null;
        let closestDistance = Infinity;

        // Find the highlight closest to the center of the viewport using actual viewport coordinates
        highlights.forEach(highlight => {
            const noteId = highlight.dataset.noteId;
            if (!noteId) return;

            // Get the highlight's position in the viewport
            const rect = highlight.getBoundingClientRect();
            const highlightCenter = rect.top + (rect.height / 2);

            // Calculate distance from viewport center
            const distance = Math.abs(highlightCenter - viewportCenter);

            if (distance < closestDistance) {
                closestDistance = distance;
                closestNote = noteId;
            }
        });

        return closestNote;
    }

    /**
     * Scroll the right pane notes list to show a specific note
     * Feature 044: Called when clicking a note in the middle pane
     */
    scrollToNoteInRightPane(noteId) {
        if (!noteId) return;

        // Find the note item in the right pane
        const noteElement = document.querySelector(`#notes-list [data-note-id="${noteId}"]`);
        if (!noteElement) {
            return;
        }

        // Check if right pane is visible
        const rightPane = document.getElementById('right-pane');
        if (!rightPane || rightPane.classList.contains('collapsed')) {
            return;
        }

        // Scroll the notes list container to make the note visible
        const notesContainer = document.getElementById('notes-list');
        if (!notesContainer) {
            return;
        }

        // Calculate scroll position to center the note in the container
        const containerRect = notesContainer.getBoundingClientRect();
        const noteRect = noteElement.getBoundingClientRect();

        // Check if container has proper dimensions
        if (containerRect.height === 0) {
            log.warn('scrollToNoteInRightPane: Container height is 0, skipping scroll');
            return;
        }

        const scrollTop = notesContainer.scrollTop;
        const noteRelativeTop = noteRect.top - containerRect.top;
        const targetScroll = scrollTop + noteRelativeTop - (containerRect.height / 2) + (noteRect.height / 2);

        // Instant scroll to ensure it completes (smooth scroll can be interrupted)
        notesContainer.scrollTo({
            top: Math.max(0, targetScroll),
            behavior: 'instant'
        });

        // Briefly highlight the note in the right pane
        noteElement.classList.add('pulse-highlight');
        setTimeout(() => {
            noteElement.classList.remove('pulse-highlight');
        }, 2000);
    }


    createColorSelector(noteData, floatingNoteElement) {
        // Prevent creating multiple color selectors for the same note
        if (floatingNoteElement._colorSelector) {
            return floatingNoteElement._colorSelector;
        }
        
        // Clean up any existing orphaned color selectors for this note first
        const noteId = floatingNoteElement.dataset.noteId;
        if (noteId) {
            const orphanedSelectors = document.querySelectorAll(`.floating-note-color-selector-fixed[data-note-id="${noteId}"]`);
            orphanedSelectors.forEach(selector => selector.remove());
        }
        
        // Create color selector element (exactly like V1)
        const colorSelector = document.createElement('div');
        colorSelector.className = 'floating-note-color-selector-fixed';
        colorSelector.dataset.noteId = noteData.id;
        
        // Flag to track color selector interaction (from V1)
        let isInteractingWithColorSelector = false;
        
        // Create color circles for each available color
        const colors = ['yellow', 'green', 'blue', 'purple'];
        colors.forEach(color => {
            const colorCircle = document.createElement('div');
            colorCircle.className = 'floating-note-color-circle';
            colorCircle.dataset.color = color;
            colorCircle.title = `${color.charAt(0).toUpperCase() + color.slice(1)} highlight`;
            
            // Mark current color as active
            if (color === noteData.highlight_color) {
                colorCircle.classList.add('active');
            }
            
            // Track mouse interaction with color circles (from V1)
            colorCircle.addEventListener('mouseenter', () => {
                isInteractingWithColorSelector = true;
            });
            
            colorCircle.addEventListener('mouseleave', () => {
                isInteractingWithColorSelector = false;
            });
            
            // Handle color selection
            colorCircle.addEventListener('click', async (e) => {
                e.stopPropagation(); // Prevent blur on textarea
                isInteractingWithColorSelector = false; // Reset flag
                
                // Get the selected color from the clicked element (avoids closure issues)
                const selectedColor = e.currentTarget.dataset.color;
                
                // Update active state
                colorSelector.querySelectorAll('.floating-note-color-circle').forEach(circle => {
                    circle.classList.remove('active');
                });
                colorCircle.classList.add('active');
                
                
                // Change color in database and update all elements (like V1)
                await this.changeNoteColor(noteData, selectedColor, floatingNoteElement);
                
                // Hide the color selector after selection (like V1)
                setTimeout(() => {
                    const colorSelectorToRemove = this.getColorSelector(noteData.id);
                    if (colorSelectorToRemove) {
                        colorSelectorToRemove.remove();
                    }
                    
                    // If this is a temporary floating note (mobile), close it after color change
                    if (floatingNoteElement && floatingNoteElement.classList.contains('temporary-floating-note')) {
                        floatingNoteElement.remove();
                        // Also remove any event listeners that were added for the temporary note
                        const hideHandlers = floatingNoteElement._hideHandlers;
                        if (hideHandlers) {
                            document.removeEventListener('click', hideHandlers.hideNote);
                            document.removeEventListener('keydown', hideHandlers.hideOnEscape);
                        }
                    }
                }, 50);
            });
            
            colorSelector.appendChild(colorCircle);
        });
        
        // Position color selector above the floating note (like V1)
        // Wait for floating note to be properly positioned, then position color selector
        setTimeout(() => {
            const floatingNoteRect = floatingNoteElement.getBoundingClientRect();
            
            colorSelector.style.position = 'fixed';
            colorSelector.style.zIndex = '2100';
            
            // Special positioning for bubble-positioned floating notes
            if (floatingNoteElement.classList.contains('bubble-positioned')) {
                // Position above the bubble-positioned note with adjusted spacing
                colorSelector.style.top = (floatingNoteRect.top - 40) + 'px'; // Extra space above smaller note
                colorSelector.style.left = (floatingNoteRect.left + floatingNoteRect.width / 2) + 'px';
                colorSelector.style.transform = 'translateX(-50%)'; // Center horizontally
                
                // Ensure color selector doesn't go off-screen
                const colorSelectorWidth = 120; // Approximate width of color selector
                const windowWidth = window.innerWidth;
                const leftEdge = floatingNoteRect.left + (floatingNoteRect.width / 2) - (colorSelectorWidth / 2);
                
                if (leftEdge < 10) {
                    // Too far left, adjust position
                    colorSelector.style.left = '10px';
                    colorSelector.style.transform = 'none';
                } else if (leftEdge + colorSelectorWidth > windowWidth - 10) {
                    // Too far right, adjust position
                    colorSelector.style.left = (windowWidth - colorSelectorWidth - 10) + 'px';
                    colorSelector.style.transform = 'none';
                }
            } else {
                // Regular positioning for desktop floating notes
                colorSelector.style.top = (floatingNoteRect.top - 35) + 'px'; // 35px above the note
                colorSelector.style.left = (floatingNoteRect.left + floatingNoteRect.width / 2) + 'px';
                colorSelector.style.transform = 'translateX(-50%)'; // Center horizontally
            }
        }, 10); // Small delay to ensure floating note is positioned
        
        // Add to document body
        document.body.appendChild(colorSelector);
        
        // Store reference for cleanup and flag access
        floatingNoteElement._colorSelector = colorSelector;
        floatingNoteElement._isInteractingWithColorSelector = () => isInteractingWithColorSelector;
        
        return colorSelector;
    }

    cleanupColorSelector(floatingNoteElement) {
        // Clean up reference-based selector
        if (floatingNoteElement && floatingNoteElement._colorSelector) {
            floatingNoteElement._colorSelector.remove();
            floatingNoteElement._colorSelector = null;
        }
        
        // Also remove any orphaned color selectors for this note
        const noteId = floatingNoteElement ? floatingNoteElement.dataset.noteId : null;
        if (noteId) {
            const orphanedSelectors = document.querySelectorAll(`.floating-note-color-selector-fixed[data-note-id="${noteId}"]`);
            orphanedSelectors.forEach(selector => {
                log.info('Removing orphaned color selector for note:', noteId);
                selector.remove();
            });
        }
        
        // Skip expensive O(n²) orphaned color selector cleanup - let them be cleaned up naturally
    }

    async changeNoteColor(noteData, newColor, floatingNoteElement) {
        try {

            // Get current content from textarea if editing, otherwise use stored content
            let currentContent = noteData.note_text;
            if (floatingNoteElement) {
                const textarea = floatingNoteElement.querySelector('textarea');
                if (textarea) {
                    currentContent = textarea.value.trim();
                }
            }

            // Update highlight color via API
            const requestBody = {
                book_id: this.readingInterface.bookId,
                note_id: noteData.id,
                highlight_color: newColor,
                content: currentContent,
                highlight_id: noteData.highlight_id
            };

            // Use ReadingApi to update note
            const data = await this.readingApi.readingInterfacePost('update_note', requestBody);

            if (data.success) {
                // Update local note data
                noteData.highlight_color = newColor;

                // Update highlight color in the text using data-highlight-id
                const highlightId = noteData.highlight_id;
                const highlightElements = document.querySelectorAll(`[data-highlight-id="${highlightId}"]`);
                highlightElements.forEach(highlightElement => {
                    // Remove old color classes
                    highlightElement.classList.remove('highlight-yellow', 'highlight-green', 'highlight-blue', 'highlight-purple');
                    // Add new color class
                    highlightElement.classList.add(`highlight-${newColor}`);
                    // Update the data-highlight-color attribute as well
                    highlightElement.dataset.highlightColor = newColor;
                });

                // Update floating note color class (like V1)
                if (floatingNoteElement) {
                    floatingNoteElement.classList.remove('note-yellow', 'note-green', 'note-blue', 'note-purple');
                    floatingNoteElement.classList.add(`note-${newColor}`);
                }

                // Update notes in the right panel to reflect color change
                this.renderNotes();

            } else {
                log.error('Error updating note color:', data.message);
            }
        } catch (error) {
            log.error('Error changing note color:', error);
        }
    }

    async deleteHighlight(highlightId) {
        try {
            // Build request body with highlight_id and book_id
            const requestBody = {
                highlight_id: highlightId,
                book_id: this.readingInterface.bookId
            };

            // Call API to delete highlight (and associated note if exists)
            const data = await this.readingApi.readingInterfacePost('delete_highlight', requestBody);

            if (data.success) {
                const deletedNoteIds = data.data.deleted_note_ids || [];
                const deletedHighlightId = data.data.highlight_id;
                
                
                // Remove highlight elements from DOM using the highlight ID
                const highlightElements = document.querySelectorAll(`[data-highlight-id="${deletedHighlightId}"]`);
                highlightElements.forEach(element => {
                    // Check if there's a mobile icon next to this highlight element before removing
                    const nextSibling = element.nextSibling;
                    if (nextSibling && nextSibling.classList && nextSibling.classList.contains('mobile-note-icon')) {
                        nextSibling.remove();
                    }
                    
                    // Unwrap the text and restore original HTML structure
                    const parent = element.parentNode;
                    if (parent) {
                        // Get the text content of the highlight span
                        const textContent = element.textContent;
                        
                        // Create a clean text node with the content
                        const textNode = document.createTextNode(textContent);
                        
                        // Replace the highlight span with the text node
                        parent.replaceChild(textNode, element);
                        
                        // Normalize the parent to merge adjacent text nodes
                        parent.normalize();
                    }
                });

                // Remove specific floating notes and related elements using the deleted note IDs
                deletedNoteIds.forEach(noteId => {
                    // Remove floating notes (both permanent and temporary)
                    const floatingNotes = document.querySelectorAll(`[data-note-id="${noteId}"].floating-note, [data-note-id="${noteId}"].temporary-floating-note`);
                    floatingNotes.forEach(note => note.remove());
                    
                    // Remove mobile bubble icons
                    const bubbleIcon = this.getBubbleIcon(noteId);
                    if (bubbleIcon) {
                        bubbleIcon.remove();
                    }
                    
                    // Remove color selectors
                    const colorSelector = this.getColorSelector(noteId);
                    if (colorSelector) {
                        colorSelector.remove();
                    }
                });
                
                // Additional cleanup: Find any remaining mobile icons for notes that belonged to this highlight
                const allMobileIcons = document.querySelectorAll('.mobile-note-icon');
                allMobileIcons.forEach(icon => {
                    const iconNoteId = icon.dataset.noteId;
                    const associatedNote = this.notes.find(note => note.id == iconNoteId);
                    // If the note's highlight_id matches the deleted highlight, remove the icon
                    if (associatedNote && associatedNote.highlight_id === deletedHighlightId) {
                        icon.remove();
                    }
                });

                // Remove from notes array using specific note IDs and highlight_id
                this.notes = this.notes.filter(note => {
                    // Remove if it's the deleted highlight or one of the deleted notes
                    return note.highlight_id !== deletedHighlightId && !deletedNoteIds.includes(note.id);
                });

                // Hide selection toolbar
                this.readingInterface.uiManager.hideSelectionToolbar();

                if (this.readingInterface.selectionHandleManager &&
                    this.readingInterface.selectionHandleManager.activeHighlightId === deletedHighlightId) {
                    this.readingInterface.selectionHandleManager.hideHandles();
                }
                
                // Clear current highlight data
                this.readingInterface.eventManager.currentHighlightData = null;

                // Refresh notes panel
                this.renderNotes();

                log.info('Highlight deleted successfully. Deleted note IDs:', deletedNoteIds);

            } else {
                log.error('Error deleting highlight:', data.message);
            }
        } catch (error) {
            log.error('Error deleting highlight:', error);
        }
    }

    removeHighlightSpansById(highlightId) {
        const highlightElements = document.querySelectorAll(`[data-highlight-id="${highlightId}"]`);
        highlightElements.forEach(element => {
            const parent = element.parentNode;
            if (!parent) return;
            const textNode = document.createTextNode(element.textContent);
            parent.replaceChild(textNode, element);
            parent.normalize();
        });
    }

    previewHighlightRange(highlightId, startPos, endPos, chapterContainer, noteData) {
        if (!chapterContainer) return;
        this.removeHighlightSpansById(highlightId);

        const range = this.createRangeFromCharacterPositions(chapterContainer, startPos, endPos);
        if (!range) return;

        const selectedText = this.getTextContentByPosition(chapterContainer, startPos, endPos);
        const previewData = {
            ...noteData,
            character_start: startPos,
            character_end: endPos,
            selected_text: selectedText,
            _suppressBubbleIcon: true
        };

        this.createHighlightSpans(range, noteData.highlight_color || 'yellow', previewData);
        delete previewData._suppressBubbleIcon;
    }

    async updateHighlightBoundaries(noteData, startPos, endPos, chapterContainer) {
        if (!noteData || !noteData.highlight_id) return;
        if (!chapterContainer) return;

        const selectedText = this.getTextContentByPosition(chapterContainer, startPos, endPos);
        const requestBody = {
            highlight_id: noteData.highlight_id,
            book_id: this.readingInterface.bookId,
            chapter_number: noteData.chapter_number,
            selected_text: selectedText,
            character_start: startPos,
            character_end: endPos,
            highlight_color: noteData.highlight_color || 'yellow'
        };

        const data = await this.readingApi.readingInterfacePost('update_highlight', requestBody);
        if (!data.success) {
            throw new Error(data.message || 'Failed to update highlight');
        }

        noteData.character_start = startPos;
        noteData.character_end = endPos;
        noteData.selected_text = selectedText;

        const noteIndex = this.notes.findIndex(note => note.highlight_id == noteData.highlight_id);
        if (noteIndex !== -1) {
            this.notes[noteIndex] = { ...this.notes[noteIndex], ...noteData };
        }

        this.removeHighlightSpansById(noteData.highlight_id);
        const range = this.createRangeFromCharacterPositions(chapterContainer, startPos, endPos);
        if (range) {
            const previewData = { ...noteData, _suppressBubbleIcon: true };
            this.createHighlightSpans(range, noteData.highlight_color || 'yellow', previewData);
        }

        this.renderNotes();
        return data;
    }

    async createHighlightFromData(noteData, chapterContainer) {
        if (!noteData || !chapterContainer) return null;

        const selectedText = noteData.selected_text ||
            this.getTextContentByPosition(chapterContainer, noteData.character_start, noteData.character_end);

        const requestData = {
            book_id: this.readingInterface.bookId,
            chapter_number: noteData.chapter_number,
            note_type: noteData.note_type || 'highlight',
            selected_text: selectedText,
            highlight_color: noteData.highlight_color || 'yellow',
            character_start: noteData.character_start,
            character_end: noteData.character_end,
            content: noteData.note_text || ''
        };

        const data = await this.readingApi.readingInterfacePost('save_note', requestData);
        if (!data.success) {
            throw new Error(data.message || 'Failed to restore highlight');
        }

        const restoredNoteData = {
            ...noteData,
            id: data.data.note_id,
            highlight_id: data.data.highlight_id,
            selected_text: selectedText,
            note_text: data.data.note_text || noteData.note_text || '',
            note_type: noteData.note_type || 'highlight'
        };

        const existingIndex = this.notes.findIndex(note => note.highlight_id == restoredNoteData.highlight_id);
        if (existingIndex === -1) {
            this.notes.push(restoredNoteData);
        } else {
            this.notes[existingIndex] = restoredNoteData;
        }

        const range = this.createRangeFromCharacterPositions(chapterContainer, restoredNoteData.character_start, restoredNoteData.character_end);
        if (range) {
            this.createHighlightSpans(range, restoredNoteData.highlight_color || 'yellow', restoredNoteData);
        }

        this.renderNotes();
        return restoredNoteData;
    }

    async deleteNote(noteId) {
        try {
            // Find the note data to get the highlight_id
            const noteData = this.notes.find(note => note.id == noteId);
            if (!noteData) {
                log.error('Note not found:', noteId);
                return;
            }

            // Build request body to delete just the note (save empty content)
            const requestBody = {
                book_id: this.readingInterface.bookId,
                note_id: noteId,
                content: '', // Empty content will trigger deletion
                highlight_color: noteData.highlight_color,
                highlight_id: noteData.highlight_id
            };

            // Call API to delete the note
            const data = await this.readingApi.readingInterfacePost('update_note', requestBody);

            if (data.success) {
                // Clean up highlight data attributes so new notes can be created
                const highlightElements = document.querySelectorAll(`[data-highlight-id="${noteData.highlight_id}"]`);
                highlightElements.forEach(el => {
                    // Remove note ID from highlight so it knows to create new note next time
                    delete el.dataset.noteId;
                });
                
                // Clear cached highlight data in EventManager to prevent using stale note IDs
                if (this.readingInterface.eventManager.currentHighlightData && 
                    this.readingInterface.eventManager.currentHighlightData.noteData.id == noteId) {
                    this.readingInterface.eventManager.currentHighlightData = null;
                }
                
                // Remove floating note element
                const floatingNote = document.querySelector(`[data-note-id="${noteId}"].floating-note, [data-note-id="${noteId}"].temporary-floating-note`);
                if (floatingNote) {
                    floatingNote.remove();
                }

                // Remove mobile bubble icon completely since note was deleted
                const bubbleIcon = this.getBubbleIcon(noteId);
                if (bubbleIcon) {
                    bubbleIcon.remove();
                }

                // Remove color selector if it exists
                const colorSelector = this.getColorSelector(noteId);
                if (colorSelector) {
                    colorSelector.remove();
                }

                // Update the note in the array to have empty note_text (keep the highlight)
                const noteIndex = this.notes.findIndex(note => note.id == noteId);
                if (noteIndex !== -1) {
                    this.notes[noteIndex].note_text = '';
                }

                // Refresh notes display
                this.renderNotes();

                log.info('Note deleted successfully:', noteId);
            } else {
                log.error('Error deleting note:', data.message);
            }
        } catch (error) {
            log.error('Error deleting note:', error);
        }
    }

    escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    /**
     * Start inline editing of a note in the right panel
     * Adapts existing floating note editing for right panel notes
     */
    startInlineNotePanelEdit(itemId, idType = 'note') {
        // Find the note element based on id type
        let noteElement;
        if (idType === 'highlight') {
            noteElement = document.querySelector(`#notes-list [data-panel-highlight-id="${itemId}"]`);
        } else {
            noteElement = document.querySelector(`#notes-list [data-note-id="${itemId}"]`);
        }
        if (!noteElement) {
            log.error('Note element not found in notes list for:', idType, itemId);
            return;
        }
        
        const contentElement = noteElement.querySelector('.note-content-minimal');
        if (!contentElement) {
            log.error('Content element not found for noteId:', noteId);
            return;
        }
        
        // Close any open Bootstrap dropdowns
        const openDropdowns = document.querySelectorAll('.dropdown-menu.show');
        openDropdowns.forEach(dropdown => {
            const toggleButton = dropdown.previousElementSibling;
            if (toggleButton && toggleButton.classList.contains('dropdown-toggle')) {
                toggleButton.click(); // This will close the dropdown
            }
        });
        
        // Find the note data from existing notes array
        let noteData;
        if (idType === 'highlight') {
            noteData = this.notes.find(note => note.highlight_id == itemId);
        } else {
            noteData = this.notes.find(note => note.id == itemId);
        }
        if (!noteData) {
            log.error('Note not found:', idType, itemId);
            return;
        }

        // Use note.id for save/cancel if available, otherwise use highlight_id
        const saveId = noteData.id || noteData.highlight_id;
        const saveIdType = noteData.id ? 'note' : 'highlight';

        // Get the actual note text from the note data, not just the display text
        const currentText = noteData.note_text || '';

        // Get the existing quote/highlight content to preserve it
        const quoteElement = contentElement.querySelector('.note-quote');
        const quoteHTML = quoteElement ? quoteElement.outerHTML : '';

        // Create edit interface that preserves the highlight and only replaces the note text area
        const editHTML = `
            ${quoteHTML}
            <div class="note-edit-mode">
                <textarea class="note-edit-textarea" placeholder="Add your note...">${this.escapeHtml(currentText)}</textarea>
                <div class="note-edit-controls">
                    <button class="note-edit-btn cancel" onclick="window.readingInterface.notesManager.cancelInlineNotePanelEdit('${saveId}', '${saveIdType}')">
                        Cancel
                    </button>
                    <button class="note-edit-btn save" onclick="window.readingInterface.notesManager.saveInlineNotePanelEdit('${saveId}', '${saveIdType}')">
                        Save
                    </button>
                </div>
            </div>
        `;
        
        // Store original content and note data
        contentElement.dataset.originalContent = contentElement.innerHTML;
        contentElement.dataset.noteData = JSON.stringify(noteData);
        contentElement.innerHTML = editHTML;
        
        // Focus textarea (no auto-save on blur for right panel notes)
        const textarea = contentElement.querySelector('.note-edit-textarea');
        textarea.focus();
        
        // Add editing class for styling
        contentElement.classList.add('active-editing');
    }

    /**
     * Cancel note editing and restore original content
     * Reuses existing cancel pattern
     */
    cancelInlineNotePanelEdit(itemId, idType = 'note') {
        let noteElement;
        if (idType === 'highlight') {
            noteElement = document.querySelector(`#notes-list [data-panel-highlight-id="${itemId}"]`);
        } else {
            noteElement = document.querySelector(`#notes-list [data-note-id="${itemId}"]`);
        }
        if (!noteElement) {
            log.error('Note element not found in notes list for:', idType, itemId);
            return;
        }
        const contentElement = noteElement.querySelector('.note-content-minimal');
        
        // Restore original content
        contentElement.innerHTML = contentElement.dataset.originalContent;
        delete contentElement.dataset.originalContent;
        delete contentElement.dataset.noteData;
        contentElement.classList.remove('active-editing');
    }

    /**
     * Save edited note content - direct API call for right panel notes
     */
    async saveInlineNotePanelEdit(itemId, idType = 'note') {
        let noteElement;
        if (idType === 'highlight') {
            noteElement = document.querySelector(`#notes-list [data-panel-highlight-id="${itemId}"]`);
        } else {
            noteElement = document.querySelector(`#notes-list [data-note-id="${itemId}"]`);
        }
        if (!noteElement) {
            log.error('Note element not found in notes list for:', idType, itemId);
            return;
        }
        const contentElement = noteElement.querySelector('.note-content-minimal');
        const textarea = contentElement.querySelector('.note-edit-textarea');

        if (!textarea) return; // Already saved or cancelled

        const newText = textarea.value.trim();
        const noteData = JSON.parse(contentElement.dataset.noteData);

        try {
            // Determine if this is a new note or existing note update
            const isNewNote = !noteData.id;
            const action = isNewNote ? 'save_note' : 'update_note';

            let requestData;
            if (isNewNote) {
                // New note - include all highlight data
                requestData = {
                    book_id: this.readingInterface.bookId,
                    chapter_id: noteData.chapter_number || this.readingInterface.currentChapter,
                    character_start: noteData.character_start || 0,
                    character_end: noteData.character_end || 0,
                    selected_text: noteData.selected_text || '',
                    content: newText,
                    highlight_color: noteData.highlight_color || 'yellow',
                    highlight_id: noteData.highlight_id || null
                };
            } else {
                // Existing note - just update the text (using correct parameter names)
                requestData = {
                    note_id: noteData.id,
                    book_id: this.readingInterface.bookId,
                    content: newText,
                    highlight_color: noteData.highlight_color,
                    highlight_id: noteData.highlight_id
                };
            }

            // Make API call
            const response = await this.readingApi.readingInterfacePost(action, requestData);

            if (response.success) {
                // Update local notes array
                if (isNewNote && response.data && response.data.note_id) {
                    noteData.id = response.data.note_id;
                    noteData.note_text = newText;
                    // Update existing entry in notes array (for highlight-only entries that now have a note)
                    const existingIndex = this.notes.findIndex(n => n.highlight_id == noteData.highlight_id);
                    if (existingIndex !== -1) {
                        this.notes[existingIndex] = noteData;
                    } else {
                        this.notes.push(noteData);
                    }
                } else {
                    // Update existing note in array
                    const noteIndex = this.notes.findIndex(note => note.id == noteData.id);
                    if (noteIndex !== -1) {
                        this.notes[noteIndex].note_text = newText;
                    }
                }

                // Always refresh the notes display to update menu items
                this.renderNotes();

                // Clean up editing state
                delete contentElement.dataset.originalContent;
                delete contentElement.dataset.noteData;
                contentElement.classList.remove('active-editing');

            } else {
                log.error('Error saving note:', response.message || 'Unknown error');
                this.cancelInlineNotePanelEdit(itemId, idType);
            }

        } catch (error) {
            log.error('Error saving note panel edit:', error);
            this.cancelInlineNotePanelEdit(noteId);
        }
    }

    /**
     * Update the note display in the right panel after save
     */
    updateNotePanelDisplay(noteId, newText, contentElement) {
        const originalContent = contentElement.dataset.originalContent;
        let updatedContent = originalContent;
        
        // Update or add note text
        if (newText) {
            if (updatedContent.includes('note-text-minimal')) {
                updatedContent = updatedContent.replace(
                    /<div class="note-text-minimal">.*?<\/div>/s,
                    `<div class="note-text-minimal">${newText}</div>`
                );
            } else {
                updatedContent += `<div class="note-text-minimal">${newText}</div>`;
            }
        } else {
            // Remove note text if empty
            updatedContent = updatedContent.replace(
                /<div class="note-text-minimal">.*?<\/div>/s,
                ''
            );
        }
        
        contentElement.innerHTML = updatedContent;
    }

    /**
     * Confirm and delete note using Bootstrap modal
     */
    confirmDeleteNote(itemId, idType = 'note') {
        // Find the note data based on id type
        let noteData;
        let noteElement;
        if (idType === 'highlight') {
            noteData = this.notes.find(note => note.highlight_id == itemId);
            noteElement = document.querySelector(`#notes-list [data-panel-highlight-id="${itemId}"]`);
        } else {
            noteData = this.notes.find(note => note.id == itemId);
            noteElement = document.querySelector(`#notes-list [data-note-id="${itemId}"]`);
        }
        if (!noteElement) {
            log.error('Note element not found in notes list for:', idType, itemId);
            return;
        }

        // Check if this is a highlight-only entry (no note text)
        const hasNoteText = noteData && noteData.note_text && noteData.note_text.trim().length > 0;
        const deleteLabel = hasNoteText ? 'Delete Note' : 'Delete Highlight';
        const deleteMessage = hasNoteText
            ? 'Are you sure you want to delete this note? This action cannot be undone.'
            : 'Are you sure you want to delete this highlight? This action cannot be undone.';

        // Create Bootstrap modal for delete confirmation
        const modalHTML = `
            <div class="modal fade font-inter" id="deleteNoteModal" tabindex="-1" aria-labelledby="deleteNoteModalLabel" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="deleteNoteModalLabel">
                                <i class="bi bi-exclamation-triangle text-warning me-2"></i>${deleteLabel}
                            </h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p>${deleteMessage}</p>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="button" class="btn btn-danger" id="confirmDeleteBtn">
                                <i class="bi bi-trash me-1"></i>${deleteLabel}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        `;

        // Remove existing modal if present
        const existingModal = document.getElementById('deleteNoteModal');
        if (existingModal) {
            existingModal.remove();
        }

        // Add modal to body
        document.body.insertAdjacentHTML('beforeend', modalHTML);

        // Get modal instance and show it
        const modal = document.getElementById('deleteNoteModal');
        const bootstrapModal = new bootstrap.Modal(modal);

        // Add event listener for delete confirmation
        const confirmBtn = modal.querySelector('#confirmDeleteBtn');
        confirmBtn.addEventListener('click', () => {
            if (idType === 'highlight' || (!hasNoteText && noteData && noteData.highlight_id)) {
                // Highlight-only entry: delete the highlight entirely
                this.deleteHighlight(noteData.highlight_id);
            } else {
                // Has note text: delete just the note, keep the highlight
                this.deleteNote(itemId);
            }
            bootstrapModal.hide();
        });
        
        // Clean up modal after it's hidden
        modal.addEventListener('hidden.bs.modal', () => {
            modal.remove();
        });

        bootstrapModal.show();
    }

    /**
     * Journey2: Fire-and-forget highlight trigger for Lattice processing
     * Called after a highlight/note is saved to trigger Bayesian update
     */
    async emitHighlightTrigger(noteData, chapterContainer) {
        try {
            const sessionManager = this.readingInterface.journey2Session;
            const sessionId = sessionManager.getSessionId();
            const targetDelta = sessionManager.getTargetDelta();

            if (!sessionId) return;

            // Extract chapter context (500 chars before/after highlight)
            const chapterText = chapterContainer?.textContent || '';
            const start = Math.max(0, noteData.character_start - 500);
            const end = Math.min(chapterText.length, noteData.character_end + 500);
            const chapterContext = chapterText.substring(start, end);

            // Fire-and-forget POST to highlight trigger endpoint
            fetch('/api/journey2/highlight-trigger', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Authorization': `Bearer ${localStorage.getItem('auth_token')}`,
                },
                body: JSON.stringify({
                    session_id: sessionId,
                    trigger_type: 'highlight',
                    trigger_content: noteData.selected_text,
                    trigger_location: {
                        chapter_id: noteData.chapter_number,
                        character_start: noteData.character_start,
                        character_end: noteData.character_end,
                    },
                    chapter_context: chapterContext,
                    note_text: noteData.note_text || '',
                    shadow_nodes: targetDelta?.target_concepts || [],
                }),
            }).then(resp => resp.json())
            .then(data => {
                if (!data.success) {
                    console.warn('[Journey2] Highlight trigger failed:', data.error);
                }
            })
            .catch(err => console.warn('[Journey2] Highlight trigger network error:', err.message));
        } catch (err) {
            console.debug('Journey2 highlight trigger error:', err.message);
        }
    }
}
