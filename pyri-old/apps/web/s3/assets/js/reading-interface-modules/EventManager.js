/**
 * EventManager - Handles all event binding and DOM interactions
 * 
 * ARCHITECTURAL PRINCIPLE: This manager should ONLY handle events and delegate all operations
 * to specialized managers (NotesManager, HighlightManager, etc.). It should NOT contain
 * duplicate business logic - instead, it should call methods from other managers after
 * events are triggered.
 */
export class EventManager {
    constructor(readingInterface, readingApi) {
        this.readingInterface = readingInterface;
        this.readingApi = readingApi;
        this.selectionToolbar = null;
        this.noteModal = null;
        this.boundEventHandlers = new Map();
    }

    initializeElements() {
        // Get DOM elements
        this.leftPane = document.getElementById('left-pane');
        this.rightPane = document.getElementById('right-pane');
        this.centerPane = document.querySelector('.center-pane');
        this.bookContent = document.getElementById('book-content');
        this.tocContainer = document.getElementById('toc-container');
        this.bookTitle = document.getElementById('book-title');
        this.bookAuthor = document.getElementById('book-author');
        this.chapterInfo = document.getElementById('chapter-info');
        this.progressRings = document.getElementById('appleRings');
        this.notesContainer = document.getElementById('notes-list');
        this.selectionToolbar = document.getElementById('pyri-selection-toolbar');
        
        const noteModalElement = document.getElementById('noteModal');
        this.noteModal = noteModalElement ? new bootstrap.Modal(noteModalElement) : null;
    }

    bindEvents() {
        this.bindKeyboardEvents();
        this.bindSelectionEvents();
        this.bindScrollEvents();
        this.bindClickEvents();
        this.bindFormEvents();
        this.bindResizeEvents();
        this.bindThemeEvents();
        this.bindNoteEvents();
    }

    // Bind all events EXCEPT scroll events (called during initialization before position restoration)
    bindNonScrollEvents() {
        this.bindKeyboardEvents();
        this.bindSelectionEvents();
        this.bindClickEvents();
        this.bindFormEvents();
        this.bindResizeEvents();
        this.bindThemeEvents();
        this.bindNoteEvents();
    }

    bindKeyboardEvents() {
        const keydownHandler = (e) => {
            // Escape key - hide selection toolbar and clear selection
            if (e.key === 'Escape') {
                this.readingInterface.uiManager.hideSelectionToolbar();
                window.getSelection().removeAllRanges();
            }
            
            // Arrow key navigation and search shortcut
            if (e.ctrlKey || e.metaKey) {
                switch (e.key) {
                    case 'ArrowLeft':
                        e.preventDefault();
                        this.navigateToPreviousChapter();
                        break;
                    case 'ArrowRight':
                        e.preventDefault();
                        this.navigateToNextChapter();
                        break;
                    case 'f':
                        e.preventDefault();
                        this.openSearchInLeftPane();
                        break;
                }
            }
            
        };

        document.addEventListener('keydown', keydownHandler);
        this.boundEventHandlers.set('keydown', keydownHandler);
    }

    bindSelectionEvents() {
        let selectionTimeout;
        
        const selectionChangeHandler = () => {
            clearTimeout(selectionTimeout);
            selectionTimeout = setTimeout(() => {
                this.handleSelectionChange();
            }, 100);
        };

        const mouseUpHandler = (e) => {
            // Skip text selection handling if clicking on highlights
            if (e.target.closest('.highlight')) {
                return;
            }
            
            setTimeout(() => {
                this.handleTextSelection(e);
            }, 10);
        };

        // Touch selection handling for mobile devices
        const touchEndHandler = (e) => {
            // Skip text selection handling if touching highlights
            if (e.target.closest('.highlight')) {
                return;
            }
            
            // Prevent the default browser context menu on mobile
            if (this.isMobileDevice()) {
                const selection = window.getSelection();
                if (selection.rangeCount > 0 && selection.toString().trim() !== '') {
                    e.preventDefault();
                    
                    // Slight delay to let the selection fully form
                    setTimeout(() => {
                        this.handleTextSelection(e);
                    }, 50);
                }
            }
        };

        // Touch move handler to suppress context menu during selection
        let touchStartTime = 0;
        let touchMoved = false;
        
        const touchStartHandler = (e) => {
            touchStartTime = Date.now();
            touchMoved = false;
        };
        
        const touchMoveHandler = (e) => {
            touchMoved = true;
            // Prevent context menu during text selection gestures
            if (this.isMobileDevice() && Date.now() - touchStartTime > 150) {
                e.preventDefault();
            }
        };

        // Context menu handler to prevent default browser menu
        const contextMenuHandler = (e) => {
            if (this.isMobileDevice()) {
                const selection = window.getSelection();
                if (selection.rangeCount > 0 && selection.toString().trim() !== '') {
                    e.preventDefault();
                    e.stopPropagation();
                    return false;
                }
            }
        };

        document.addEventListener('selectionchange', selectionChangeHandler);
        document.addEventListener('mouseup', mouseUpHandler);
        document.addEventListener('touchend', touchEndHandler);
        document.addEventListener('touchstart', touchStartHandler, { passive: true });
        document.addEventListener('touchmove', touchMoveHandler);
        document.addEventListener('contextmenu', contextMenuHandler);
        
        this.boundEventHandlers.set('selectionchange', selectionChangeHandler);
        this.boundEventHandlers.set('mouseup', mouseUpHandler);
        this.boundEventHandlers.set('touchend', touchEndHandler);
        this.boundEventHandlers.set('touchstart', touchStartHandler);
        this.boundEventHandlers.set('touchmove', touchMoveHandler);
        this.boundEventHandlers.set('contextmenu', contextMenuHandler);
    }

    bindScrollEvents() {
        // Restore reading position before binding scroll events to prevent saving over restored position
        // UNLESS we're navigating to a specific highlight or chapter via URL parameters
        const hasSpecificNavigation = this.readingInterface.highlightId || this.readingInterface.initialChapter;
        if (!hasSpecificNavigation) {
            this.readingInterface.progressTracker.restoreReadingPosition();
        }
        
        let scrollTimeout;
        let notePositionFrame;
        
        const scrollHandler = () => {
            // Update note positions immediately - no requestAnimationFrame delay
            this.updateFloatingNotePositions();

            // Throttle other scroll operations
            clearTimeout(scrollTimeout);
            scrollTimeout = setTimeout(() => {
                this.handleScrollOperations();
                // Save reading position after scroll operations
                this.readingInterface.progressTracker.saveReadingPosition();
            }, 16);
        };

        // Listen to center-pane scroll instead of window scroll
        const centerPane = document.querySelector('.center-pane');
        if (centerPane) {
            centerPane.addEventListener('scroll', scrollHandler, { passive: true });
            this.boundEventHandlers.set('scroll', scrollHandler);
        } else {
            // Fallback to window if center-pane not found
            window.addEventListener('scroll', scrollHandler, { passive: true });
            this.boundEventHandlers.set('scroll', scrollHandler);
        }
    }

    bindClickEvents() {
        const clickHandler = (e) => {
            // Handle epub-internal-link clicks
            if (e.target.closest('.epub-internal-link')) {
                e.preventDefault();
                this.handleEpubInternalLink(e.target.closest('.epub-internal-link'));
                return;
            }

            // Check if there's an active note being edited
            const activeEditingNote = document.querySelector('.floating-note.active-editing');
            if (activeEditingNote && !activeEditingNote.contains(e.target)) {
                // Don't trigger blur for mobile bubble-positioned notes
                if (this.isMobileDevice() && activeEditingNote.classList.contains('bubble-positioned')) {
                    return;
                }
                
                // Clicked outside of the editing note - trigger blur to save
                const textarea = activeEditingNote.querySelector('textarea');
                if (textarea) {
                    textarea.blur();
                }
            }

            // Handle highlight clicks - check for all highlight classes
            if (e.target.classList.contains('highlight-yellow') ||
                e.target.classList.contains('highlight-green') ||
                e.target.classList.contains('highlight-blue') ||
                e.target.classList.contains('highlight-purple')) {
                this.handleHighlightClick(e);
                return;
            }

            // Handle floating note clicks
            if (e.target.closest('.floating-note')) {
                this.handleFloatingNoteClick(e);
                return;
            }

            // Handle mobile note icon clicks
            if (e.target.classList.contains('mobile-note-icon') && e.target.dataset.noteId) {
                const noteId = e.target.dataset.noteId;
                // Skip if noteId is literally "null" or "undefined" string (invalid state from null assignment to dataset)
                if (noteId === 'null' || noteId === 'undefined') {
                    log.warn('Invalid noteId on bubble icon:', noteId);
                    return;
                }
                e.preventDefault();
                this.handleMobileNoteClick(noteId);
                return;
            }

            // Hide selection toolbar when clicking elsewhere (but not on highlights)
            if (!e.target.closest('#pyri-selection-toolbar') && !e.target.closest('.highlight')) {
                this.readingInterface.uiManager.hideSelectionToolbar();
            }

        };

        // Left sidebar toggle
        const sidebarToggle = document.getElementById('sidebar-toggle');
        if (sidebarToggle) {
            const leftToggleHandler = () => {
                this.readingInterface.uiManager.toggleLeftPane();
            };
            
            sidebarToggle.addEventListener('click', leftToggleHandler);
            this.boundEventHandlers.set('sidebarToggle', leftToggleHandler);
        }

        // External right sidebar toggle
        const externalRightToggle = document.getElementById('external-right-toggle-btn');
        if (externalRightToggle) {
            const rightToggleHandler = () => {
                this.readingInterface.uiManager.toggleRightPane();
            };
            
            externalRightToggle.addEventListener('click', rightToggleHandler);
            this.boundEventHandlers.set('externalRightToggle', rightToggleHandler);
        }

        // Tab switching for left pane
        document.querySelectorAll('.left-pane .pane-tab').forEach(tab => {
            const leftTabHandler = (e) => {
                this.handleTabSwitch(e, '.left-pane');
            };
            
            tab.addEventListener('click', leftTabHandler);
            this.boundEventHandlers.set(`leftTab-${tab.dataset.target}`, leftTabHandler);
        });

        // Tab switching for right pane
        document.querySelectorAll('.right-pane .pane-tab').forEach(tab => {
            const rightTabHandler = (e) => {
                this.handleTabSwitch(e, '.right-pane');
            };
            
            tab.addEventListener('click', rightTabHandler);
            this.boundEventHandlers.set(`rightTab-${tab.dataset.target}`, rightTabHandler);
        });

        // Selection toolbar button handlers
        const dismissSelectionBtn = document.getElementById('dismiss-selection');
        if (dismissSelectionBtn) {
            dismissSelectionBtn.addEventListener('click', async (e) => {
                e.preventDefault();
                e.stopPropagation();
                
                // If we have current highlight data, delete the highlight
                if (this.currentHighlightData) {
                    await this.readingInterface.notesManager.deleteHighlight(
                        this.currentHighlightData.highlight_id
                    );
                    this.currentHighlightData = null;
                }
                
                window.getSelection().removeAllRanges();
                this.readingInterface.uiManager.hideSelectionToolbar();
            });
        }


        const addNoteBtn = document.getElementById('add-note');
        if (addNoteBtn) {
            addNoteBtn.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                
                // Check if mobile - use modal for mobile, floating note for desktop
                const isMobile = this.readingInterface.uiManager.isMobile();
                
                if (isMobile && this.currentHighlightData) {  
                    // If noteData is null, try to find existing note for this highlight
                    if (!this.currentHighlightData.noteData || !this.currentHighlightData.noteData.id) {
                        const existingNote = this.readingInterface.notesManager.notes.find(note => 
                            note.highlight_id === this.currentHighlightData.highlight_id
                        );
                        if (existingNote) {
                            this.currentHighlightData.noteData = existingNote;
                        }
                    }
                    
                    // Check if the note was deleted (empty text) and clear the ID
                    if (this.currentHighlightData.noteData && this.currentHighlightData.noteData.id && 
                        (!this.currentHighlightData.noteData.note_text || 
                         this.currentHighlightData.noteData.note_text.trim() === '')) {
                        this.currentHighlightData.noteData.id = null;
                    }
                    
                    // On mobile with existing highlight, show the Bootstrap modal
                    this.showNoteModalForHighlight(this.currentHighlightData);
                } else {
                    // On desktop, use the current highlight data stored from the immediate highlight creation
                    if (this.currentHighlightData) {
                        
                        // Find the highlight element and create a floating note for it
                        const highlightElement = document.querySelector(`[data-highlight-id="${this.currentHighlightData.highlight_id}"]`);
                        
                        if (highlightElement) {
                            // Create floating note for this highlight and auto-focus it
                            // Use highlight_id instead of note_id since note may not exist yet (deleted/empty)
                            this.readingInterface.notesManager.autoFocusHighlightId = this.currentHighlightData.highlight_id;
                            this.readingInterface.notesManager.createFloatingNote(this.currentHighlightData.noteData, highlightElement);
                        }
                        
                        // Hide selection toolbar
                        this.readingInterface.uiManager.hideSelectionToolbar();
                    } else {
                        log.warn('No current highlight data available for adding note');
                    }
                }
            });
        }

        const copyTextBtn = document.getElementById('copy-text');
        if (copyTextBtn) {
            copyTextBtn.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                
                let textToCopy = '';
                
                // First try to get text from currentHighlightData if available (just created highlight)
                if (this.currentHighlightData && this.currentHighlightData.noteData && this.currentHighlightData.noteData.selected_text) {
                    textToCopy = this.currentHighlightData.noteData.selected_text;
                } 
                // Otherwise try to get text from selected text (if selection still exists)
                else if (this.readingInterface.notesManager.selectedText) {
                    textToCopy = this.readingInterface.notesManager.selectedText;
                }
                // As a last resort, try to get text from the most recent highlight (not note)
                else if (this.readingInterface.notesManager.notes.length > 0) {
                    // Find the most recently created highlight (filter for highlights only)
                    const highlights = this.readingInterface.notesManager.notes.filter(note => 
                        note.note_type === 'highlight' && note.selected_text
                    );
                    if (highlights.length > 0) {
                        // Get the last highlight
                        const recentHighlight = highlights[highlights.length - 1];
                        textToCopy = recentHighlight.selected_text;
                    }
                }
                
                if (textToCopy) {
                    navigator.clipboard.writeText(textToCopy).then(() => {
                        // Show success feedback
                        const originalIcon = copyTextBtn.innerHTML;
                        copyTextBtn.innerHTML = '<i class="bi bi-check fs-6"></i>';
                        setTimeout(() => {
                            copyTextBtn.innerHTML = originalIcon;
                        }, 1000);
                    }).catch(err => {
                        log.error('Error copying text:', err);
                    });
                } else {
                    log.warn('DEBUG: No text found to copy');
                }
            });
        } else {
            log.warn('DEBUG: Copy button not found in DOM');
        }

        // "Talk to Pyri" button - sends highlighted text to chat
        const talkToPyriBtn = document.getElementById('talk-to-pyri');
        if (talkToPyriBtn) {
            talkToPyriBtn.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();

                let textToQuote = '';

                // Get text from currentHighlightData or selected text
                if (this.currentHighlightData && this.currentHighlightData.noteData && this.currentHighlightData.noteData.selected_text) {
                    textToQuote = this.currentHighlightData.noteData.selected_text;
                } else if (this.readingInterface.notesManager.selectedText) {
                    textToQuote = this.readingInterface.notesManager.selectedText;
                }

                if (textToQuote && window.pyriChat) {
                    window.pyriChat.handleTalkToPyri(textToQuote);
                }

                // Hide selection toolbar
                this.readingInterface.uiManager.hideSelectionToolbar();
            });
        }

        document.addEventListener('click', clickHandler);
        
        this.boundEventHandlers.set('click', clickHandler);
    }

    bindFormEvents() {
        // Note filter buttons
        const noteFilters = document.querySelectorAll('.color-dot');
        noteFilters.forEach(btn => {
            const filterHandler = (e) => {
                const color = e.target.dataset.color;
                this.readingInterface.notesManager.filterNotes(color);
            };
            
            btn.addEventListener('click', filterHandler);
            this.boundEventHandlers.set(`filter-${btn.dataset.color}`, filterHandler);
        });

        // Search functionality is now handled by SearchManager
        // Removed to avoid duplicate event handlers
    }

    bindResizeEvents() {
        const resizeHandler = () => {
            // Update floating note positions
            this.updateFloatingNotePositions();
            
            // Update selection toolbar position
            if (this.selectionToolbar && this.selectionToolbar.style.display !== 'none') {
                this.readingInterface.uiManager.hideSelectionToolbar();
            }
        };

        window.addEventListener('resize', resizeHandler, { passive: true });
        this.boundEventHandlers.set('resize', resizeHandler);
    }

    bindThemeEvents() {
        // Theme controls are handled in UIManager.initializeThemeControls()
        // This method is for any additional theme-related events
    }

    bindNoteEvents() {
        // Selection toolbar highlight buttons (color picker)
        const highlightButtons = document.querySelectorAll('.highlight-btn');
        highlightButtons.forEach(btn => {
            const highlightHandler = (e) => {
                e.preventDefault();
                const color = e.target.dataset.color || e.target.closest('.highlight-btn').dataset.color;

                // Restore the saved selection range so saveHighlight can access the text
                if (this.lastHighlightRange) {
                    const sel = window.getSelection();
                    sel.removeAllRanges();
                    sel.addRange(this.lastHighlightRange);
                }

                // Re-save highlight with new color (backend overlap detection merges automatically)
                this.readingInterface.notesManager.saveHighlight(color);
                this.readingInterface.uiManager.hideSelectionToolbar();

                // Update active state on color buttons
                document.querySelectorAll('#pyri-selection-toolbar .color-btn').forEach(b => b.classList.remove('active'));
                (e.target.closest('.color-btn') || e.target).classList.add('active');
            };

            btn.addEventListener('click', highlightHandler);
            this.boundEventHandlers.set(`highlight-${btn.dataset.color}`, highlightHandler);
        });

        // Note button in selection toolbar
        const noteBtn = document.getElementById('note-btn');
        if (noteBtn) {
            const noteHandler = (e) => {
                e.preventDefault();
                this.handleNoteCreation();
            };
            
            noteBtn.addEventListener('click', noteHandler);
            this.boundEventHandlers.set('note', noteHandler);
        }
    }

    // Event handlers
    handleSelectionChange() {
        const selection = window.getSelection();
        
        if (selection.rangeCount === 0 || selection.toString().trim() === '') {
            // Don't hide toolbar if we're showing it for a highlight click
            if (!this.currentHighlightData) {
                this.readingInterface.uiManager.hideSelectionToolbar();
            }
            return;
        }

        // Only hide toolbar on empty selection - don't create highlights
        // Highlights should only be created on mouseup events
    }

    handleTextSelection(e) {
        
        const selection = window.getSelection();
        
        if (selection.rangeCount === 0 || selection.toString().trim() === '') {
            return;
        }

        // Store selection data for potential note creation
        const range = selection.getRangeAt(0);
        const selectedText = range.toString().trim();
        
        // Check if selection is within book content areas (including chapter containers)
        const bookContent = document.getElementById('book-content');
        const chapterContainers = document.querySelectorAll('.chapter-container');
        let isInBookContent = false;
        
        if (bookContent && bookContent.contains(range.commonAncestorContainer)) {
            isInBookContent = true;
        } else {
            // Check if selection is in any chapter container
            for (const container of chapterContainers) {
                if (container.contains(range.commonAncestorContainer)) {
                    isInBookContent = true;
                    break;
                }
            }
        }
        
        if (!isInBookContent) {
            this.readingInterface.uiManager.hideSelectionToolbar();
            return;
        }

        // Store selection data
        this.readingInterface.notesManager.selectedText = selectedText;
        this.readingInterface.notesManager.selectedRange = range.cloneRange();
        
        // Calculate character positions
        const chapterContainer = range.commonAncestorContainer.closest?.('.chapter-container') ||
                               range.commonAncestorContainer.parentElement?.closest('.chapter-container');
        
        if (chapterContainer) {
            const positions = this.readingInterface.notesManager.getSelectionCharacterPositions(range, chapterContainer);
            this.readingInterface.notesManager.selectedCharacterStart = positions.startPos;
            this.readingInterface.notesManager.selectedCharacterEnd = positions.endPos;
        }
        
        // Calculate coordinates BEFORE creating highlight (selection will be cleared)
        const rect = range.getBoundingClientRect();
        const centerX = rect.left + rect.width / 2;
        const topY = rect.top; // Keep original - fixed positioning doesn't need scroll offset
        
        // Create highlight immediately on text selection (but no floating note)
        this.createImmediateHighlight(range, selectedText, chapterContainer);
        
        // Show selection toolbar on top of the newly created highlight
        this.readingInterface.uiManager.showSelectionToolbar(centerX, topY);
    }

    async createImmediateHighlight(range, selectedText, chapterContainer) {
        // Guard: chapterContainer must exist to create highlight
        if (!chapterContainer) {
            log.warn('createImmediateHighlight: chapterContainer is null, cannot create highlight');
            return;
        }

        // Create highlight immediately when text is selected (but no floating note)
        try {
            const chapterNumber = parseInt(chapterContainer.dataset.chapterNumber);
            const { startPos, endPos } = this.readingInterface.notesManager.getSelectionCharacterPositions(range, chapterContainer);

            const overlaps = this.findOverlappingHighlights(chapterNumber, startPos, endPos);
            let mergedStart = startPos;
            let mergedEnd = endPos;
            let mergeOriginals = null;

            if (overlaps.length > 0) {
                mergedStart = Math.min(startPos, ...overlaps.map(note => note.character_start));
                mergedEnd = Math.max(endPos, ...overlaps.map(note => note.character_end));
                selectedText = this.readingInterface.notesManager.getTextContentByPosition(chapterContainer, mergedStart, mergedEnd);
                mergeOriginals = overlaps.map(note => ({ ...note }));
            }

            // Merge overlapping highlights into a single selection for FUT behavior

            // Create highlight with default yellow color and empty note
            const requestData = {
                book_id: this.readingInterface.bookId,
                chapter_number: chapterNumber,
                note_type: 'highlight',
                selected_text: selectedText,
                highlight_color: 'yellow', // Default color
                character_start: mergedStart,
                character_end: mergedEnd,
                content: '' // Empty note initially (API expects 'content', not 'note_text')
            };

            // Use ReadingApi to save highlight
            const data = await this.readingInterface.notesManager.readingApi.readingInterfacePost('save_note', requestData);

            if (data.success) {
                // STEP 1: Remove overlapping highlights that backend deleted or we merged
                const deletedIds = new Set();
                if (data.data.deleted_highlight_ids && data.data.deleted_highlight_ids.length > 0) {
                    data.data.deleted_highlight_ids.forEach(id => deletedIds.add(id));
                }
                if (mergeOriginals && mergeOriginals.length > 0) {
                    mergeOriginals.forEach(note => deletedIds.add(note.highlight_id));
                }

                if (deletedIds.size > 0) {
                    deletedIds.forEach(deletedHighlightId => {
                        // Remove from notes array
                        this.readingInterface.notesManager.notes = this.readingInterface.notesManager.notes.filter(
                            note => note.highlight_id !== deletedHighlightId
                        );

                        // Remove spans from DOM
                        this.readingInterface.notesManager.removeHighlightSpansById(deletedHighlightId);

                        // Remove floating notes for deleted highlights
                        const floatingNotes = document.querySelectorAll(`.floating-note[data-highlight-id="${deletedHighlightId}"]`);
                        floatingNotes.forEach(note => note.remove());

                        // Remove bubble icons for deleted highlights
                        const bubbleIcons = document.querySelectorAll(`.mobile-note-icon[data-highlight-id="${deletedHighlightId}"]`);
                        bubbleIcons.forEach(icon => icon.remove());
                    });
                }

                // STEP 2: Create note data object
                // Use note_text from response (may contain preserved text from overwritten highlight)
                const noteData = {
                    id: data.data.note_id,
                    highlight_id: data.data.highlight_id,
                    book_id: this.readingInterface.bookId,
                    chapter_number: chapterNumber,
                    note_type: 'highlight',
                    selected_text: selectedText,
                    highlight_color: 'yellow',
                    character_start: mergedStart,
                    character_end: mergedEnd,
                    note_text: data.data.note_text || ''
                };
                
                // Add to notes manager - check for duplicates first
                const existingNoteIndex = this.readingInterface.notesManager.notes.findIndex(
                    note => note.id === noteData.id || 
                           (note.highlight_id === noteData.highlight_id && note.highlight_id)
                );
                
                if (existingNoteIndex === -1) {
                    this.readingInterface.notesManager.notes.push(noteData);
                } else {
                    // Update existing note instead of adding duplicate
                    this.readingInterface.notesManager.notes[existingNoteIndex] = noteData;
                }
                
                // Refresh the right pane to show the new highlight immediately
                this.readingInterface.notesManager.renderNotes();
                
                // Store current highlight data for dismiss button (wrap with metadata)
                this.currentHighlightData = {
                    highlight_id: data.data.highlight_id,
                    noteData: noteData,
                    element: null // Will be set later if needed
                };

                // STEP 3: Create fresh range if overlaps were removed
                let rangeToUse = range;
                const newRange = this.readingInterface.notesManager.createRangeFromCharacterPositions(
                    chapterContainer, mergedStart, mergedEnd
                );
                if (newRange) {
                    rangeToUse = newRange;
                }

                // STEP 4: Apply highlight to the selected range
                // Suppress bubble icon creation for new highlights - it should only appear on page reload
                noteData._suppressBubbleIcon = true;
                this.applyHighlightWithoutFloatingNote(rangeToUse, 'yellow', noteData);
                delete noteData._suppressBubbleIcon;

                // Note: Preserved note text from overwritten highlights is stored in noteData
                // and will be displayed when user clicks on the highlight or page reloads.
                // We don't automatically show a floating note/bubble icon here.

                // Store range before clearing so color buttons can restore it
                this.lastHighlightRange = rangeToUse.cloneRange();

                // Clear text selection after creating highlight to prevent duplicate highlights
                window.getSelection().removeAllRanges();

                // Mark yellow as active in toolbar (default color)
                const yellowBtn = document.querySelector('#pyri-selection-toolbar .color-btn[data-color="yellow"]');
                if (yellowBtn) {
                    document.querySelectorAll('#pyri-selection-toolbar .color-btn').forEach(b => b.classList.remove('active'));
                    yellowBtn.classList.add('active');
                }

                if (this.readingInterface.selectionHandleManager) {
                    this.readingInterface.selectionHandleManager.showForHighlight(noteData.highlight_id, { sticky: true });
                }

                if (mergeOriginals && mergeOriginals.length > 0 && this.readingInterface.selectionHandleManager) {
                    this.readingInterface.selectionHandleManager.showMergeUndoToast(noteData, mergeOriginals, chapterContainer);
                }

                // Journey2: Emit highlight as trigger for Lattice update
                if (this.readingInterface.journey2Session?.isActive?.()) {
                    this.readingInterface.notesManager.emitHighlightTrigger(noteData, chapterContainer);
                }

            } else {
                log.error('Failed to create immediate highlight:', data.message);
            }
        } catch (error) {
            log.error('Error creating immediate highlight:', error);
        }
    }

    applyHighlightWithoutFloatingNote(range, color, noteData) {
        // Apply highlight but don't create floating note automatically
        if (!range || range.collapsed || !range.commonAncestorContainer) {
            log.warn('Invalid range for highlight, skipping:', noteData.id);
            return;
        }

        // Use shared highlighting method for both creation and restoration
        return this.readingInterface.notesManager.createHighlightSpans(range, color, noteData);
    }

    findOverlappingHighlights(chapterNumber, startPos, endPos) {
        return this.readingInterface.notesManager.notes.filter(note => {
            if (!note.highlight_id) return false;
            if (note.chapter_number != chapterNumber) return false;
            if (note.character_start == null || note.character_end == null) return false;
            return note.character_start < endPos && note.character_end > startPos;
        });
    }

    handleScrollOperations() {
        // Hide selection toolbar on scroll
        this.readingInterface.uiManager.hideSelectionToolbar();
        
        // SMART FIX: Block scroll updates only during initial navigation phase
        const navigationStartTime = this.readingInterface.tocManager.navigationStartTime;
        const isInInitialNavigationPhase = navigationStartTime && 
            (Date.now() - navigationStartTime < 800); // Only block for first 800ms
            
        if (!this.readingInterface.tocManager.isNavigating || !isInInitialNavigationPhase) {
            // Update chapter progress tracking
            this.readingInterface.chapterManager.updateCurrentChapterFromScroll();
            this.readingInterface.tocManager.updateTOCActiveChapterFromScroll();
        } else {
            // Debug logging when scroll updates are blocked
            if (Math.random() < 0.1) { // Only log 10% of the time to avoid spam
            }
        }
        
        // Handle infinite scroll (always allowed)
        this.readingInterface.chapterManager.handleInfiniteScroll();
        
        // Update progress tracking (always allowed)
        this.readingInterface.progressTracker.updateScrollDirection();
        
        // Save reading position to localStorage (throttled to every 2 seconds)
        const now = Date.now();
        if (!this.readingInterface.progressTracker.lastPositionSave || 
            now - this.readingInterface.progressTracker.lastPositionSave > 2000) {
            this.readingInterface.progressTracker.saveReadingPosition();
            this.readingInterface.progressTracker.updateProgressRings();
            this.readingInterface.progressTracker.lastPositionSave = now;
        }
    }

    handleHighlightClick(e) {
        e.stopPropagation();

        const highlightElement = e.target;
        const noteId = highlightElement.dataset.noteId;
        const highlightId = highlightElement.dataset.highlightId;

        if (noteId) {
            // Highlight has an existing note
            const noteData = this.readingInterface.notesManager.notes.find(note => note.id == noteId);
            if (noteData) {
                this.readingInterface.notesManager.handleHighlightClick(noteData, highlightElement, e);

                // Feature 044: Scroll right pane to show this note
                this.readingInterface.notesManager.scrollToNoteInRightPane(noteId);
            }
        } else if (highlightId) {
            // Highlight exists but no note - create noteData for this highlight
            // First, find highlight data from database or reconstruct it
            const highlightData = this.readingInterface.notesManager.notes.find(note => note.highlight_id == highlightId);
            
            if (highlightData) {
                // Use existing highlight data but clear the note ID
                const noteDataForHighlight = {
                    ...highlightData,
                    id: null, // Clear note ID since there's no note
                    note_text: '' // Clear note text
                };
                this.readingInterface.notesManager.handleHighlightClick(noteDataForHighlight, highlightElement, e);
            } else {
                // If no highlight data found, reconstruct basic data from DOM element
                const color = highlightElement.className.match(/highlight-(\w+)/)?.[1] || 'yellow';
                const basicNoteData = {
                    id: null,
                    highlight_id: highlightId,
                    user_id: this.readingInterface.userId,
                    book_id: this.readingInterface.bookId,
                    selected_text: highlightElement.textContent,
                    highlight_color: color,
                    note_text: '',
                    chapter_number: parseInt(highlightElement.closest('.chapter-container')?.dataset.chapterNumber) || 1
                };
                this.readingInterface.notesManager.handleHighlightClick(basicNoteData, highlightElement, e);
            }
        }
    }

    handleFloatingNoteClick(e) {
        const floatingNote = e.target.closest('.floating-note');
        if (!floatingNote) return;

        // If the note is already being edited, don't trigger edit again
        if (floatingNote.classList.contains('active-editing')) {
            return;
        }

        // Handle edit button
        if (e.target.closest('.edit-note')) {
            const noteId = floatingNote.dataset.noteId;
            this.readingInterface.notesManager.editFloatingNote(noteId);
            return;
        }

        // Handle delete button
        if (e.target.closest('.delete-note')) {
            const noteId = floatingNote.dataset.noteId;
            this.readingInterface.notesManager.deleteNote(noteId);
            return;
        }

        // Handle general floating note click - enable inline editing
        const noteId = floatingNote.dataset.noteId;
        if (noteId) {
            e.preventDefault();
            e.stopPropagation();
            
            const noteData = this.readingInterface.notesManager.notes.find(note => note.id == noteId);
            if (noteData) {
                this.readingInterface.notesManager.enableInlineNoteEditing(floatingNote, noteData, false, false);
            }
        }
    }

    handleMobileNoteClick(noteId) {
        
        // Find the note data from the notes array
        const noteData = this.readingInterface.notesManager.notes.find(note => note.id == noteId);
        
        if (noteData) {
            // First try to find the floating note element
            let floatingNoteElement = document.querySelector(`.floating-note[data-note-id="${noteId}"]`);
            
            if (floatingNoteElement) {
                this.readingInterface.notesManager.enableInlineNoteEditing(floatingNoteElement, noteData, false, false);
            } else {
                // Check if this is a bubble icon click
                const bubbleIcon = document.querySelector(`.mobile-note-icon[data-note-id="${noteId}"]`);
                
                if (bubbleIcon) {
                    // Find the associated highlight element
                    const highlightElement = document.querySelector(`[data-highlight-id="${noteData.highlight_id}"]`);

                    if (highlightElement) {
                        // Use regular floating note system with bubble icon positioning
                        // Pass bubble icon rect for smart vertical positioning
                        const bubbleIconRect = bubbleIcon.getBoundingClientRect();
                        this.readingInterface.notesManager.createFloatingNoteWithBubble(noteData, highlightElement, bubbleIconRect);
                    } else {
                        log.error('Highlight element not found for highlight_id:', noteData.highlight_id);
                    }
                } else {
                    log.error('Neither floating note nor bubble icon found for noteId:', noteId);
                }
            }
        } else {
            log.error('Note not found:', noteId);
        }
    }

    handleEpubInternalLink(linkElement) {
        const epubSource = linkElement.dataset.epubSource;
        const anchor = linkElement.dataset.anchor;
        
        
        if (anchor && this.readingInterface.anchorMap) {
            // Use the global anchor map to find the correct chapter
            const targetChapter = this.readingInterface.anchorMap[anchor];
            
            if (targetChapter) {
                // ALWAYS navigate to the target chapter (don't assume we're in the right one)
                
                // Load the target chapter with infinite scroll context (preloads adjacent chapters)
                this.readingInterface.chapterManager.loadChapterWithInfiniteScroll(targetChapter)
                    .then(() => {
                        
                        // Use multiple strategies to find and scroll to the anchor quickly
                        const scrollToAnchor = () => {
                            // Strategy 1: Try to find the anchor element by ID
                            let anchorElement = document.getElementById(anchor);
                            
                            if (anchorElement) {
                                anchorElement.scrollIntoView({ behavior: 'smooth', block: 'start' });
                                return true;
                            }
                            
                            // Strategy 2: Try to find anchor with data-chapter-anchor attribute
                            anchorElement = document.querySelector(`[data-chapter-anchor*="${anchor}"]`);
                            if (anchorElement) {
                                anchorElement.scrollIntoView({ behavior: 'smooth', block: 'start' });
                                return true;
                            }
                            
                            // Strategy 3: Try to find anchor by name attribute
                            anchorElement = document.querySelector(`a[name="${anchor}"]`);
                            if (anchorElement) {
                                anchorElement.scrollIntoView({ behavior: 'smooth', block: 'start' });
                                return true;
                            }
                            
                            log.warn('EPUB NAVIGATION: Anchor element not found with any strategy:', anchor);
                            return false;
                        };
                        
                        // Try to scroll immediately after DOM update
                        setTimeout(() => {
                            if (!scrollToAnchor()) {
                                // Fallback: try again after a longer delay in case content is still loading
                                setTimeout(() => {
                                    if (!scrollToAnchor()) {
                                        log.warn('EPUB NAVIGATION: Final fallback - using generic scroll method');
                                        this.readingInterface.scrollToAnchor(anchor);
                                    }
                                }, 500);
                            }
                        }, 100); // Reduced timeout for faster response
                    })
                    .catch(error => {
                        log.error('Error loading target chapter:', error);
                    });
            } else {
                log.warn('Anchor not found in anchor map:', anchor);
                // Fallback: try scrolling to anchor in current chapter
                this.readingInterface.scrollToAnchor(anchor);
            }
        } else if (anchor) {
            // Fallback to old method if anchor map not available
            const tocItem = document.querySelector(`[data-anchor="${anchor}"]`);
            if (tocItem) {
                tocItem.click();
            } else {
                log.warn('Could not find TOC item with anchor:', anchor);
                this.readingInterface.scrollToAnchor(anchor);
            }
        }
    }


    handleNoteCreation() {
        // PDF mode: use the already-captured highlight
        if (this.readingInterface.isPdfMode && this.readingInterface.pdfViewer) {
            const pdfHighlight = this.readingInterface.pdfViewer.getCurrentPdfHighlight();
            if (pdfHighlight) {
                this.readingInterface.uiManager.hideSelectionToolbar();
                this.createModalFloatingNote({
                    id: pdfHighlight.highlight_id,
                    note_text: pdfHighlight.content || '',
                    highlight_color: pdfHighlight.highlight_color || 'purple',
                    selected_text: pdfHighlight.selected_text
                });
                return;
            }
        }

        // EPUB mode: original flow
        if (!this.readingInterface.notesManager.selectedRange) return;
        const selection = window.getSelection();
        if (selection.rangeCount === 0) return;
        this.openNoteModal();
    }
    
    showNoteModalForHighlight(highlightData) {
        // Hide selection toolbar
        this.readingInterface.uiManager.hideSelectionToolbar();
        
        // Create a modal-style floating note with backdrop
        this.createModalFloatingNote(highlightData.noteData);
    }
    
    createModalFloatingNote(noteData) {
        // Remove any existing modal floating note
        const existingModal = document.querySelector('.modal-floating-note');
        if (existingModal) {
            existingModal.remove();
        }
        
        // Create overlay (like bubble positioned notes on mobile)
        const overlay = document.createElement('div');
        overlay.className = 'bubble-note-overlay';
        document.body.appendChild(overlay);
        
        // Disable body scrolling
        document.body.classList.add('modal-open');
        
        // Flag to track if we're interacting with the modal
        let isInteractingWithModal = false;
        
        // Prevent clicks on overlay from closing the note
        overlay.addEventListener('click', (e) => {
            // On mobile, don't allow overlay clicks to close modal at all
            if (this.isMobileDevice()) {
                e.preventDefault();
                e.stopPropagation();
                return;
            }
            
            // Desktop behavior - only prevent if not clicking interactive elements
            if (!e.target.closest('.floating-note') && 
                !e.target.matches('textarea, input, button, .floating-note-color-circle')) {
                e.preventDefault();
                e.stopPropagation();
            }
        });
        
        // Store interaction flag on overlay for access in handlers
        overlay._isInteractingWithModal = () => isInteractingWithModal;
                
        // Create floating note content using exact bubble positioned styling
        const floatingNote = document.createElement('div');
        floatingNote.className = `floating-note desktop-note font-12 p-2 rounded-1 note-${noteData.highlight_color || 'yellow'} bubble-positioned active-editing`;
        floatingNote.dataset.noteId = noteData.id;
        floatingNote.title = "Press Escape to cancel, Enter to save, Shift+Enter for new line, Ctrl+D to delete";
        
        // Create textarea with exact styling
        const textarea = document.createElement('textarea');
        textarea.placeholder = "Add your thoughts about this highlight...";
        textarea.className = "inline-note-editor";
        textarea.value = noteData.note_text || '';
        textarea.style.cssText = `
            width: 100%;
            max-width: 100%;
            min-height: 60px;
            border: medium;
            outline: none;
            background: transparent;
            color: inherit;
            font-family: inherit;
            font-size: inherit;
            line-height: inherit;
            padding: 0px;
            margin: 0px;
            resize: none;
            overflow: hidden;
            box-sizing: border-box;
            overflow-wrap: break-word;
            height: 80px;
        `;
        
        // Create buttons container
        const buttonsDiv = document.createElement('div');
        buttonsDiv.className = "floating-note-buttons";
        buttonsDiv.style.cssText = `
            display: flex;
            justify-content: flex-end;
            gap: 8px;
            margin-top: 8px;
            padding-top: 8px;
            border-top: 1px solid rgba(0, 0, 0, 0.1);
        `;
        
        // Create Cancel button
        const cancelBtn = document.createElement('button');
        cancelBtn.className = "btn btn-sm btn-secondary bg-white floating-note-cancel-btn cancel-note";
        cancelBtn.textContent = "Cancel";
        cancelBtn.style.cssText = `
            font-size: 11px;
            padding: 4px 12px;
            line-height: 1.2;
            min-width: 50px;
        `;
        
        // Create Save button
        const saveBtn = document.createElement('button');
        saveBtn.className = "btn btn-sm btn-primary btn-pyri floating-note-save-btn save-note";
        saveBtn.textContent = "Save";
        saveBtn.style.cssText = `
            font-size: 11px;
            padding: 4px 12px;
            line-height: 1.2;
            border-radius: 50%;
            min-width: 50px;
        `;
        
        // Assemble the floating note
        buttonsDiv.appendChild(cancelBtn);
        buttonsDiv.appendChild(saveBtn);
        floatingNote.appendChild(textarea);
        floatingNote.appendChild(buttonsDiv);
        
        // Add floating note directly to body (like bubble positioned notes)
        document.body.appendChild(floatingNote);
        
        // Store overlay reference for cleanup
        floatingNote._overlay = overlay;
        
        // Simple mobile handling
        if (this.isMobileDevice()) {
            textarea.addEventListener('focus', () => {
                isInteractingWithModal = true;
                log.info('Mobile textarea focused - interaction flag set');
            });
        }

        // Set up event handlers
        this.setupBubbleModalHandlers(floatingNote, noteData, textarea, saveBtn, cancelBtn);
    }
    
    createColorSelectorForModal(noteData) {
        const colorSelector = document.createElement('div');
        colorSelector.className = 'color-selector';
        colorSelector.style.cssText = `
            background: white;
            border-radius: 8px;
            padding: 10px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
            display: flex;
            gap: 8px;
            justify-content: center;
        `;
        
        const colors = ['yellow', 'green', 'blue', 'purple'];
        colors.forEach(color => {
            const colorBtn = document.createElement('button');
            colorBtn.className = `color-btn ${color === (noteData.highlight_color || 'yellow') ? 'active' : ''}`;
            colorBtn.dataset.color = color;
            // The CSS classes will handle the styling based on data-color attribute
            
            colorSelector.appendChild(colorBtn);
        });
        
        return colorSelector;
    }
    
    createSimpleColorSelector(noteData, floatingNote) {
        // Create color selector element (like NotesManager's createColorSelector but without API calls)
        const colorSelector = document.createElement('div');
        colorSelector.className = 'floating-note-color-selector-fixed';
        colorSelector.dataset.noteId = noteData.id || 'new';
        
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
            
            // Handle color selection (local only, no API calls)
            colorCircle.addEventListener('click', (e) => {
                e.stopPropagation();
                
                const selectedColor = e.currentTarget.dataset.color;
                
                // Update active state
                colorSelector.querySelectorAll('.floating-note-color-circle').forEach(circle => {
                    circle.classList.remove('active');
                });
                colorCircle.classList.add('active');
                
                // Update noteData locally (will be saved when Save button is clicked)
                noteData.highlight_color = selectedColor;
                
                // Update floating note appearance
                floatingNote.className = floatingNote.className.replace(/note-\w+/, `note-${selectedColor}`);
                
                // Update highlight in DOM immediately for visual feedback
                const highlightElements = document.querySelectorAll(`[data-highlight-id="${noteData.highlight_id}"]`);
                highlightElements.forEach(el => {
                    el.className = el.className.replace(/highlight-\w+/, `highlight-${selectedColor}`);
                });
            });
            
            colorSelector.appendChild(colorCircle);
        });
        
        // Position the color selector above the floating note
        colorSelector.style.position = 'fixed';
        colorSelector.style.zIndex = '2100';
        colorSelector.style.top = 'calc(50% - 120px)'; // Above the centered floating note
        colorSelector.style.left = '50%';
        colorSelector.style.transform = 'translateX(-50%)';
        
        // Add to document
        document.body.appendChild(colorSelector);
        
        // Store reference for cleanup
        floatingNote._colorSelector = colorSelector;
        
        return colorSelector;
    }

    setupBubbleModalHandlers(floatingNote, noteData, textarea, saveBtn, cancelBtn) {
        // Create color selector using custom logic for new notes (no API calls)
        setTimeout(() => {
            // For new notes, create a simple color selector that only updates locally
            this.createSimpleColorSelector(noteData, floatingNote);
        }, 50);
        
        // Save handler - delegate to NotesManager to avoid duplicate logic
        saveBtn.addEventListener('click', async () => {
            const noteText = textarea.value.trim();
            
            try {
                // Delegate to NotesManager which has the correct save/update logic
                await this.readingInterface.notesManager.saveInlineNoteEdit(floatingNote, noteData, noteText);
                
                // Update highlight color in DOM
                const highlightElements = document.querySelectorAll(`[data-highlight-id="${noteData.highlight_id}"]`);
                highlightElements.forEach(el => {
                    el.className = el.className.replace(/highlight-\w+/, `highlight-${noteData.highlight_color}`);
                });
                
                // Refresh notes display
                this.readingInterface.notesManager.renderNotes();
                
                // Explicitly create bubble icon for mobile after successful save
                // This prevents race conditions in production environments
                await this.ensureBubbleIconCreated(noteData);
                
                // Clean up modal
                this.closeMobileModal(floatingNote);
            } catch (error) {
                log.error('Error saving note:', error);
            }
        });
        
        // Cancel handler (same as bubble positioned notes)
        cancelBtn.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            this.closeMobileModal(floatingNote);
        });
        
        // Escape key handler (same as bubble positioned notes)
        const escapeHandler = (e) => {
            if (e.key === 'Escape') {
                this.closeMobileModal(floatingNote);
                document.removeEventListener('keydown', escapeHandler);
            }
        };
        document.addEventListener('keydown', escapeHandler);
    }
    
    async ensureBubbleIconCreated(noteData) {
        return new Promise((resolve) => {
            // Use requestAnimationFrame to ensure DOM updates are complete
            requestAnimationFrame(() => {
                const existingBubbleIcon = this.readingInterface.notesManager.getBubbleIcon(noteData.id);
                if (!existingBubbleIcon) {
                    this.readingInterface.notesManager.createBubbleIcon(noteData);
                }
                resolve();
            });
        });
    }
    
    closeMobileModal(floatingNote) {
        log.debug('closeMobileModal called from:');
        
        // Clean up color selector
        if (floatingNote._colorSelector) {
            floatingNote._colorSelector.remove();
        }
        
        // Clean up overlay
        if (floatingNote._overlay) {
            floatingNote._overlay.remove();
        }
        
        // Re-enable body scrolling
        document.body.classList.remove('modal-open');
        
        // Remove the floating note
        floatingNote.remove();
    }
    
    setupModalFloatingNoteHandlers(floatingNote, backdrop, noteData) {
        const textarea = floatingNote.querySelector('.inline-note-editor');
        const saveBtn = floatingNote.querySelector('.save-note');
        const cancelBtn = floatingNote.querySelector('.cancel-note');
        const colorSelector = backdrop.querySelector('.color-selector');
        
        // Color selection handler
        if (colorSelector) {
            colorSelector.addEventListener('click', (e) => {
                const colorBtn = e.target.closest('.color-btn');
                if (colorBtn) {
                    const newColor = colorBtn.dataset.color;
                    
                    // Update color selector
                    colorSelector.querySelectorAll('.color-btn').forEach(btn => {
                        btn.classList.remove('active');
                    });
                    colorBtn.classList.add('active');
                    
                    // Update floating note color
                    floatingNote.className = floatingNote.className.replace(/note-\w+/, `note-${newColor}`);
                    noteData.highlight_color = newColor;
                }
            });
        }
        
        // Save handler - delegate to NotesManager to avoid duplicate logic
        saveBtn.addEventListener('click', async () => {
            const noteText = textarea.value.trim();
            
            try {
                // Delegate to NotesManager which has the correct save/update logic
                await this.readingInterface.notesManager.saveInlineNoteEdit(floatingNote, noteData, noteText);
                
                // Update highlight color in DOM
                const highlightElements = document.querySelectorAll(`[data-highlight-id="${noteData.highlight_id}"]`);
                highlightElements.forEach(el => {
                    el.className = el.className.replace(/highlight-\w+/, `highlight-${noteData.highlight_color}`);
                });
                
                // Refresh notes display
                this.readingInterface.notesManager.renderNotes();
                
                // Close modal
                backdrop.remove();
            } catch (error) {
                log.error('Error saving note:', error);
            }
        });
        
        // Cancel handler
        cancelBtn.addEventListener('click', () => {
            backdrop.remove();
        });
        
        // Backdrop click handler
        backdrop.addEventListener('click', (e) => {
            if (e.target === backdrop) {
                backdrop.remove();
            }
        });
        
        // Escape key handler
        document.addEventListener('keydown', function escapeHandler(e) {
            if (e.key === 'Escape') {
                backdrop.remove();
                document.removeEventListener('keydown', escapeHandler);
            }
        });
    }

    async openNoteModal() {
        if (!this.readingInterface.notesManager.selectedText) return;

        // Hide selection toolbar
        this.readingInterface.uiManager.hideSelectionToolbar();

        // Implement V1's exact flow: save empty note and focus
        await this.saveEmptyNoteAndFocus();
    }

    async saveEmptyNoteAndFocus() {
        // Get the current selection data (like V1)
        if (!this.readingInterface.notesManager.selectedText || !this.readingInterface.notesManager.selectedRange) {
            log.error('No text selected');
            return;
        }

        try {
            // Calculate character positions and determine correct chapter like V1
            const chapterContainer = this.readingInterface.notesManager.selectedRange.commonAncestorContainer.closest?.('.chapter-container') ||
                                   this.readingInterface.notesManager.selectedRange.commonAncestorContainer.parentElement?.closest('.chapter-container');
            
            let characterStart = 0;
            let characterEnd = this.readingInterface.notesManager.selectedText.length;
            let chapterNumber = this.readingInterface.currentChapter; // Default fallback
            
            if (chapterContainer) {
                const positions = this.readingInterface.notesManager.getSelectionCharacterPositions(this.readingInterface.notesManager.selectedRange, chapterContainer);
                characterStart = positions.startPos;
                characterEnd = positions.endPos;
                
                // Get the actual chapter number from the container's data attribute
                const containerChapterNumber = parseInt(chapterContainer.dataset.chapterNumber);
                if (!isNaN(containerChapterNumber)) {
                    chapterNumber = containerChapterNumber;
                }
            }

            // Prepare request data exactly like V1
            const requestData = {
                book_id: this.readingInterface.bookId,
                selected_text: this.readingInterface.notesManager.selectedText,
                highlight_color: 'yellow', // Default color like V1
                chapter_number: chapterNumber, // Use detected chapter number
                content: '', // Empty note like V1
                character_start: characterStart,
                character_end: characterEnd
            };

            // Save the note using ReadingApi
            const data = await this.readingApi.readingInterfacePost('save_note', requestData);
            if (data.success) {
                // Clear text selection like V1
                if (window.getSelection) {
                    window.getSelection().removeAllRanges();
                }

                // Mark this note for auto-focus like V1
                this.readingInterface.notesManager.autoFocusNoteId = data.data.note_id;
                this.readingInterface.notesManager.autoFocusHighlightId = data.data.highlight_id;

                // Instead of reloading ALL notes, just add the new note to the array and restore this specific highlight
                const newNoteData = {
                    id: data.data.note_id,
                    highlight_id: data.data.highlight_id,
                    user_id: 18, // Current test user
                    book_id: this.readingInterface.bookId,
                    note_text: '', // Empty note like V1
                    selected_text: requestData.selected_text,
                    highlight_color: requestData.highlight_color,
                    chapter_number: chapterNumber,
                    character_start: requestData.character_start,
                    character_end: requestData.character_end,
                    before_text: null,
                    after_text: null,
                    note_type: 'highlight',
                    section_number: null,
                    page_number: null,
                    is_private: 1,
                    chapter_title: '' // Will be filled by chapter detection
                };
                
                // Add to notes array - check for duplicates first
                const existingNoteIndex = this.readingInterface.notesManager.notes.findIndex(
                    note => note.id === newNoteData.id || 
                           (note.highlight_id === newNoteData.highlight_id && note.highlight_id)
                );
                
                if (existingNoteIndex === -1) {
                    this.readingInterface.notesManager.notes.push(newNoteData);
                } else {
                    // Update existing note instead of adding duplicate
                    this.readingInterface.notesManager.notes[existingNoteIndex] = newNoteData;
                }
                
                // Refresh the right pane to show the new highlight immediately
                this.readingInterface.notesManager.renderNotes();
                
                // Then restore the highlight in the text (async)
                await this.readingInterface.notesManager.restoreHighlightsForChapter(chapterNumber);

                // V1 behavior: Just create the highlight, no floating note yet
                // The floating note will appear when user clicks the highlight

            } else {
                log.error('Error saving note:', data.message);
            }
        } catch (error) {
            log.error('Error saving empty note:', error);
        }
    }

    setupColorButtons() {
        document.querySelectorAll('.color-btn').forEach(btn => {
            btn.onclick = (e) => {
                e.preventDefault();
                // Remove active class from all buttons
                document.querySelectorAll('.color-btn').forEach(b => b.classList.remove('active'));
                // Add active class to clicked button
                btn.classList.add('active');
            };
        });
    }

    setupSaveButton() {
        const saveBtn = document.getElementById('save-note');
        if (saveBtn) {
            // Remove any existing handlers
            const newSaveBtn = saveBtn.cloneNode(true);
            saveBtn.parentNode.replaceChild(newSaveBtn, saveBtn);
            
            newSaveBtn.onclick = async (e) => {
                e.preventDefault();
                
                // Get selected color
                const activeColorBtn = document.querySelector('.color-btn.active');
                const color = activeColorBtn ? activeColorBtn.dataset.color : 'yellow';
                
                // Get note text
                const noteContent = document.getElementById('note-content').value;
                
                // Save the highlight with note
                await this.readingInterface.notesManager.saveHighlight(color, noteContent);
                
                // Hide modal
                this.noteModal.hide();
            };
        }
    }

    navigateToPreviousChapter() {
        const currentChapter = this.readingInterface.currentChapter;
        if (currentChapter > 1) {
            this.readingInterface.tocManager.navigateToChapter(currentChapter - 1);
        }
    }

    navigateToNextChapter() {
        const currentChapter = this.readingInterface.currentChapter;
        const totalChapters = this.readingInterface.chapterManager.totalChapters;
        if (currentChapter < totalChapters) {
            this.readingInterface.tocManager.navigateToChapter(currentChapter + 1);
        }
    }

    /**
     * Open the left pane and focus on the chapter search input (Ctrl+F shortcut)
     */
    openSearchInLeftPane() {
        const leftPane = document.getElementById('left-pane');
        const searchInput = document.getElementById('chapter-search');

        // Open left pane if collapsed
        if (leftPane && leftPane.classList.contains('collapsed')) {
            this.readingInterface.uiManager.toggleLeftPane();
        }

        // Switch to TOC tab (which contains the search)
        const tocTab = document.querySelector('.left-pane .pane-tab[data-target="toc-tab"]');
        if (tocTab && !tocTab.classList.contains('active')) {
            tocTab.click();
        }

        // Focus on the search input after a short delay to allow pane animation
        setTimeout(() => {
            if (searchInput) {
                searchInput.focus();
                searchInput.select();
            }
        }, 100);
    }

    updateFloatingNotePositions() {
        // Delegate to the NotesManager which has the proper logic
        this.readingInterface.notesManager.updateAllFloatingNotePositions();
    }

    handleTabSwitch(e, paneSelector) {
        const clickedTab = e.currentTarget;
        
        // Remove active class from all tabs and contents in this pane
        document.querySelectorAll(`${paneSelector} .pane-tab`).forEach(t => t.classList.remove('active'));
        document.querySelectorAll(`${paneSelector} .tab-content`).forEach(c => c.classList.remove('active'));
        
        // Add active class to clicked tab and corresponding content
        clickedTab.classList.add('active');
        const targetContent = document.getElementById(clickedTab.dataset.target);
        if (targetContent) {
            targetContent.classList.add('active');
        }
    }

    // Utility methods
    isMobileDevice() {
        // Check for touch device and mobile screen size
        return ('ontouchstart' in window || navigator.maxTouchPoints > 0) && 
               (window.innerWidth <= 1024 || /Android|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent));
    }

    throttle(func, delay) {
        let timeoutId;
        let lastExecTime = 0;
        
        return function (...args) {
            const currentTime = Date.now();
            
            if (currentTime - lastExecTime > delay) {
                func.apply(this, args);
                lastExecTime = currentTime;
            } else {
                clearTimeout(timeoutId);
                timeoutId = setTimeout(() => {
                    func.apply(this, args);
                    lastExecTime = Date.now();
                }, delay - (currentTime - lastExecTime));
            }
        };
    }

    debounce(func, delay) {
        let timeoutId;
        return function (...args) {
            clearTimeout(timeoutId);
            timeoutId = setTimeout(() => func.apply(this, args), delay);
        };
    }

    // Cleanup method
    destroy() {
        // Remove all event listeners
        this.boundEventHandlers.forEach((handler, event) => {
            if (event === 'keydown' || event === 'selectionchange' || event === 'mouseup' || event === 'click' || 
                event === 'touchend' || event === 'touchstart' || event === 'touchmove' || event === 'contextmenu') {
                document.removeEventListener(event, handler);
            } else if (event === 'scroll' || event === 'resize') {
                window.removeEventListener(event, handler);
            }
        });
        
        this.boundEventHandlers.clear();
    }

}
