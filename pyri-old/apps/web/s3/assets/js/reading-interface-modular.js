/**
 * Reading Interface - Modular Version
 * Main entry point that coordinates all modules
 */

import { ChapterManager } from './reading-interface-modules/ChapterManager.js';
import { NotesManager } from './reading-interface-modules/NotesManager.js';
import { UIManager } from './reading-interface-modules/UIManager.js';
import { TOCManager } from './reading-interface-modules/TOCManager.js';
import { ProgressTracker } from './reading-interface-modules/ProgressTracker.js';
import { EventManager } from './reading-interface-modules/EventManager.js';
import { SearchManager } from './reading-interface-modules/SearchManager.js';
import { ThoughtCaptureManager } from './reading-interface-modules/ThoughtCaptureManager.js';
import { ObjectivesManager } from './reading-interface-modules/ObjectivesManager.js';
import { AudioNotificationManager } from './reading-interface-modules/AudioNotificationManager.js';
import { SelectionHandleManager } from './reading-interface-modules/SelectionHandleManager.js';
import { MarksManager } from './reading-interface-modules/MarksManager.js';
import { AskPyriTab } from './journey2/components/AskPyriTab.js';
import { NotesTab } from './journey2/components/NotesTab.js';
import { SessionSummaryModal } from './journey2/components/SessionSummaryModal.js';
import { Journey2SessionManager } from './journey2/Journey2SessionManager.js';

window.PYRI_JOURNEY2_UI = true;

class ReadingInterface {
    constructor(bookId, options = {}) {
        this.bookId = bookId;
        this.currentChapter = 1;
        this.isInitialized = false;
        this.isInitializing = false;
        this.isPdfMode = false;

        // Store initial navigation options
        this.options = options;
        this.initialChapter = options.initialChapter || null;
        this.highlightId = options.highlightId || null;

        // Initialize API client from the global PyriAPIClient bundle
        if (typeof window.PyriAPIClient === 'undefined') {
            throw new Error('PyriAPIClient not loaded. Make sure pyri-api-client-bundle.js is loaded first.');
        }

        // Configure API client with extended timeout for chat microservice calls
        // Chat microservice operations (objective generation, summaries) can take 60-120+ seconds
        window.PyriAPIClient.ApiClient.instance.timeout = 180000; // 3 minutes timeout

        // Use the bundle's API classes
        this.readingApi = new window.PyriAPIClient.ReadingApi();

        // Initialize all managers with API client
        this.chapterManager = new ChapterManager(this, this.readingApi);
        this.notesManager = new NotesManager(this, this.readingApi);
        this.uiManager = new UIManager(this, this.readingApi);
        this.tocManager = new TOCManager(this, this.readingApi);
        this.progressTracker = new ProgressTracker(this, this.readingApi);
        this.eventManager = new EventManager(this, this.readingApi);
        this.searchManager = new SearchManager(this, this.readingApi);
        this.thoughtCaptureManager = new ThoughtCaptureManager(this);
        this.objectivesManager = new ObjectivesManager(this, this.readingApi);
        this.audioManager = new AudioNotificationManager();
        this.selectionHandleManager = new SelectionHandleManager(this);
        this.marksManager = new MarksManager(this, this.readingApi);
        // Journey 2 components
        this.journey2Session = null;
        this.askPyriTab = null;
        this.notesTab = null;
        this.sessionSummaryModal = null;

        // Store epub source map for internal link resolution
        this.epubSourceMap = null;

        // Store anchor to chapter mapping
        this.anchorMap = null;

        // Initialize the interface
        this.init();
    }

    /**
     * Get the scrolling container element
     * Returns .center-pane for reading interface, window for others
     */
    getScrollContainer() {
        return document.querySelector('.center-pane') || document.documentElement;
    }

    /**
     * Get current scroll position
     */
    getScrollTop() {
        const container = this.getScrollContainer();
        return container === document.documentElement
            ? (window.pageYOffset || document.documentElement.scrollTop)
            : container.scrollTop;
    }

    /**
     * Scroll to a specific position
     */
    scrollToPosition(top, behavior = 'smooth') {
        const container = this.getScrollContainer();
        if (container === document.documentElement) {
            window.scrollTo({ top, behavior });
        } else {
            container.scrollTo({ top, behavior });
        }
    }

    async init() {
        if (this.isInitialized || this.isInitializing) {
            return;
        }

        this.isInitializing = true;

        try {
            // Initialize DOM elements
            this.eventManager.initializeElements();
            
            // Initialize UI components
            this.uiManager.initializeTooltips();
            this.uiManager.initializePaneClasses();

            // Initialize Journey 2 session manager
            // Set useMockEndpoints: false to use real orchestration APIs
            this.journey2Session = new Journey2SessionManager(this, {
                useMockEndpoints: false, // Phase 2D: Using real API integration
            });

            // Initialize Journey 2 frontend components with session manager config
            const askPyriConfig = this.journey2Session.getAskPyriConfig();
            const summaryConfig = this.journey2Session.getSummaryConfig();

            this.askPyriTab = new AskPyriTab(this, askPyriConfig);
            this.notesTab = new NotesTab(this);
            this.sessionSummaryModal = new SessionSummaryModal(this, summaryConfig);
            
            // Bind NON-SCROLL events first (UI events, etc.)
            this.eventManager.bindNonScrollEvents();
            
            // Load data in parallel (critical path only)
            await Promise.all([
                this.loadBookInfo(),
                this.uiManager.loadUserProfile(),
                this.tocManager.loadTableOfContents(),
                this.loadAnchorMap(),
                this.notesManager.loadNotes(),
                this.progressTracker.loadProgressData()
            ]);

            // Initialize objectives independently (non-blocking)
            // This runs in background and doesn't block book content loading
            this.objectivesManager.initialize().catch(err => {
                log.info('Objectives initialization failed, will retry on user interaction', err);
            });

            // Initialize theme controls after user profile is loaded
            this.uiManager.initializeThemeControls();

            // PDF format routing — branch before content loading
            if (this.bookInfo && this.bookInfo.format === 'pdf') {
                this.isPdfMode = true;
                // Dynamic import — PDF.js only loaded for PDF books
                const { default: PdfViewerManager } = await import('./pdf-viewer-manager.js');
                this.pdfViewer = new PdfViewerManager(this);
                await this.pdfViewer.init();

                // PdfViewerManager handles: rendering, navigation, text extraction,
                // Journey 2 session init, progress tracking, scroll/selection events

                // Wire PDF Ask Pyri event to AskPyriTab
                // Initialize window handler storage
                this._pdfWindowHandlers = this._pdfWindowHandlers || [];

                const askPyriHandler = (e) => {
                    if (this.askPyriTab) {
                        const { selectedText, pageText, pageNum } = e.detail;
                        // Activate the right pane and switch to Ask Pyri tab
                        const rightPane = document.querySelector('.right-pane');
                        if (rightPane && !rightPane.classList.contains('active')) {
                            rightPane.classList.add('active');
                        }
                        // Click the Ask Pyri tab button if it exists
                        const askPyriTabBtn = document.querySelector('[data-tab="ask-pyri"]');
                        if (askPyriTabBtn) askPyriTabBtn.click();
                        // Pre-fill the input with context about the selection
                        const input = document.getElementById('askPyriInput');
                        if (input) {
                            input.value = `Regarding this text from page ${pageNum}: "${selectedText}"`;
                            input.focus();
                        }
                    }
                };
                window.addEventListener('pdfviewer:ask-pyri', askPyriHandler);
                this._pdfWindowHandlers.push({ event: 'pdfviewer:ask-pyri', handler: askPyriHandler });

                // Wire shared #pyri-selection-toolbar buttons for PDF mode.
                // When a PDF highlight is created, store it on eventManager so the
                // existing toolbar button handlers can act on it.
                const highlightCreatedHandler = (e) => {
                    const detail = e.detail;
                    // Set currentHighlightData in the format EventManager expects
                    this.eventManager.currentHighlightData = {
                        highlight_id: detail.highlight_id,
                        noteData: {
                            id: detail.note_id || null,
                            highlight_id: detail.highlight_id,
                            selected_text: detail.selected_text,
                            highlight_color: detail.highlight_color,
                            page_number: detail.page_number,
                            note_text: ''
                        },
                        isPdf: true
                    };
                };
                window.addEventListener('pdfviewer:highlight-created', highlightCreatedHandler);
                this._pdfWindowHandlers.push({ event: 'pdfviewer:highlight-created', handler: highlightCreatedHandler });

                // Override shared toolbar button behaviors for PDF mode.
                // We re-bind click handlers on the toolbar buttons so that when
                // isPdfMode is true, they delegate to the PdfViewerManager.
                this._wirePdfToolbarButtons();

                this.isInitialized = true;
                this.isInitializing = false;
                return; // Exit init() early — PdfViewerManager handles the rest
            }

            // EPUB/HTML mode — initialize HTML-specific managers
            this.selectionHandleManager.init();
            this.marksManager.initialize();

            // Load initial content
            if (this.highlightId) {
                // If highlight_id is provided, navigate to the highlight
                await this.navigateToHighlight(this.highlightId);
            } else if (this.initialChapter) {
                // If chapter is provided, navigate to that chapter
                await this.navigateToContent({ chapter: this.initialChapter });
            } else {
                // Otherwise, navigate to current progress
                await this.navigateToContent();
            }

            // Initialize Journey 2 session after content is loaded (we now know the chapter)
            // This runs in background and doesn't block the UI
            this.initializeJourney2Session().catch(err => {
                log.error('Journey2 session initialization failed:', err);
            });

            // Restore scroll position from localStorage after content is loaded
            // (unless we're navigating to a specific highlight/chapter)
            if (!this.highlightId && !this.initialChapter) {
                await this.progressTracker.restoreReadingPosition();
            }

            // NOW bind scroll events after position is restored
            this.eventManager.bindScrollEvents();

            // Enable infinite scroll after initial load
            setTimeout(() => {
                this.chapterManager.enableInfiniteScroll();
            }, 1000);

            // Save initial reading position after all data is loaded
            this.progressTracker.saveReadingPosition();

            // Update progress rings to ensure they show correct data
            this.progressTracker.updateProgressRings();

            this.isInitialized = true;
            
        } catch (error) {
            log.error('Error initializing reading interface:', error);
            this.showInitializationError(error);
        } finally {
            this.isInitializing = false;
        }
    }

    /**
     * Initialize Journey 2 session with chapter pre-read
     * This starts the session, prepares it with chapter content analysis
     */
    async initializeJourney2Session() {
        try {
            // Step 1: Start the session
            const initResult = await this.journey2Session.initSession(this.bookId, this.currentChapter);
            log.info('Journey2 session started:', initResult);

            // If session was resumed, check server-side status before calling prepare
            if (initResult.resumed) {
                const serverStatus = initResult.status;
                if (serverStatus === 'ready' || serverStatus === 'active') {
                    log.info('Journey2 session resumed with status:', serverStatus, '- skipping prepare');
                    // Fetch targetDelta from server since prepareSession() won't run
                    this._fetchTargetDelta(initResult.sessionId || this.journey2Session.sessionId);
                    return initResult;
                }
                if (serverStatus === 'preparing') {
                    log.info('Journey2 session resumed but preread still in progress (status:', serverStatus, ') - skipping duplicate prepare');
                    // Start polling — targetDelta will be fetched when status becomes ready
                    this._pollSessionStatus(initResult.sessionId || this.journey2Session.sessionId);
                    return initResult;
                }
                if (serverStatus === 'initializing' || serverStatus === 'failed') {
                    log.info('Journey2 session resumed in', serverStatus, 'state - proceeding to prepare');
                    // Fall through to prepare step below
                } else {
                    log.info('Journey2 session resumed with status:', serverStatus, '- skipping prepare');
                    return initResult;
                }
            }

            // Step 2: Get chapter content for pre-read
            // Wait a moment for content to fully render
            await new Promise(resolve => setTimeout(resolve, 500));

            const bookContent = document.getElementById('book-content');
            if (bookContent) {
                // Extract text content from the rendered chapter
                const chapterText = bookContent.innerText || bookContent.textContent || '';

                // Get current chapter title from TOC or chapter info
                const chapterTitle = this.getCurrentChapterTitle();

                // Build book context from book info
                const bookContext = this.bookInfo
                    ? `${this.bookInfo.title} by ${this.bookInfo.author}`
                    : null;

                // Step 3: Fire prepare (fire-and-forget, don't await the 18-min pipeline)
                if (chapterText.length > 100) {
                    // Fire prepare without awaiting — it runs for ~18 minutes
                    this.journey2Session.prepareSession(
                        chapterText.substring(0, 15000),
                        chapterTitle,
                        bookContext
                    ).then(result => {
                        log.info('Journey2 prepare completed:', result);
                    }).catch(err => {
                        log.warn('Journey2 prepare request ended (expected for long pipeline):', err.message);
                    });

                    log.info('Journey2 prepare triggered (fire-and-forget), starting status polling');

                    // Step 4: Poll for session readiness in background
                    this._pollSessionStatus(initResult.sessionId || this.journey2Session.sessionId);
                } else {
                    log.info('Skipping session prepare - chapter content too short');
                }
            }

            return initResult;
        } catch (error) {
            log.error('Failed to initialize Journey2 session:', error);
            throw error;
        }
    }

    /**
     * Poll session status until ready/failed, with exponential backoff
     * Runs in background, doesn't block UI
     */
    async _pollSessionStatus(sessionId) {
        const maxAttempts = 60; // 60 polls
        let interval = 5000;    // Start at 5s, increase to 30s

        for (let i = 0; i < maxAttempts; i++) {
            try {
                await new Promise(resolve => setTimeout(resolve, interval));

                const response = await fetch(
                    `/api/journey2/session?action=status&session_id=${encodeURIComponent(sessionId)}`,
                    {
                        headers: {
                            'Authorization': `Bearer ${this.journey2Session.getAuthToken()}`,
                        },
                    }
                );

                if (!response.ok) continue;

                const data = await response.json();
                const status = data.data?.status;
                const phase = data.data?.preread_phase;
                const sections = data.data?.sections_completed || 0;
                const total = data.data?.sections_total || '?';

                log.info(`Journey2 status poll ${i + 1}: ${status} | ${phase} | ${sections}/${total}`);

                if (status === 'ready') {
                    log.info('Journey2 session is ready');
                    this.journey2Session.sessionStatus = 'ready';
                    // Populate targetDelta from status response so highlight triggers can use it
                    if (data.data?.target_delta) {
                        this.journey2Session.targetDelta = data.data.target_delta;
                        log.info('Journey2 targetDelta loaded from status poll:',
                            (data.data.target_delta.target_concepts || []).length, 'target concepts');
                    }
                    // Dispatch event so other components know session is ready
                    window.dispatchEvent(new CustomEvent('journey2:session-ready', {
                        detail: { sessionId }
                    }));
                    return;
                }

                if (status === 'failed') {
                    log.warn('Journey2 session preparation failed');
                    this.journey2Session.sessionStatus = 'failed';
                    window.dispatchEvent(new CustomEvent('journey2:session-failed', {
                        detail: { sessionId }
                    }));
                    return;
                }

                // Increase interval: 5s → 10s → 15s → ... → 30s max
                interval = Math.min(interval + 5000, 30000);

            } catch (error) {
                log.warn('Journey2 status poll error:', error.message);
                // Continue polling on error
            }
        }

        log.warn('Journey2 status polling timed out after', maxAttempts, 'attempts');
    }

    /**
     * Fetch targetDelta from session status API (for resumed sessions)
     * Fire-and-forget — populates journey2Session.targetDelta for highlight triggers
     */
    async _fetchTargetDelta(sessionId) {
        try {
            const response = await fetch(
                `/api/journey2/session?action=status&session_id=${encodeURIComponent(sessionId)}`,
                {
                    headers: {
                        'Authorization': `Bearer ${this.journey2Session.getAuthToken()}`,
                    },
                }
            );

            if (!response.ok) return;

            const data = await response.json();
            if (data.data?.target_delta) {
                this.journey2Session.targetDelta = data.data.target_delta;
                log.info('Journey2 targetDelta fetched for resumed session:',
                    (data.data.target_delta.target_concepts || []).length, 'target concepts');
            }
        } catch (error) {
            log.warn('Journey2 failed to fetch targetDelta for resumed session:', error.message);
        }
    }

    /**
     * Get the current chapter title from TOC or DOM
     */
    getCurrentChapterTitle() {
        // Try to get from TOC
        const tocItems = document.querySelectorAll('#toc-list .toc-item');
        for (const item of tocItems) {
            const chapterNum = parseInt(item.dataset.chapter, 10);
            if (chapterNum === this.currentChapter) {
                return item.textContent?.trim() || `Chapter ${this.currentChapter}`;
            }
        }

        // Fallback: look for chapter heading in content
        const chapterHeading = document.querySelector('#book-content h1, #book-content h2');
        if (chapterHeading) {
            return chapterHeading.textContent?.trim() || `Chapter ${this.currentChapter}`;
        }

        return `Chapter ${this.currentChapter}`;
    }

    async loadBookInfo() {
        try {
            // Use OpenAPI client for JWT-authenticated API calls
            const readingApi = new PyriAPIClient.ReadingApi(PyriAPIClient.ApiClient.instance);
            const data = await readingApi.readingInterfaceGet('get_book_info', this.bookId);
            
            if (data.success) {
                const bookInfo = data.data;
                
                // Update book information in UI
                const bookTitle = document.getElementById('book-title');
                const bookAuthor = document.getElementById('book-author');
                
                if (bookTitle) {
                    bookTitle.textContent = bookInfo.title;
                    bookTitle.style.display = 'block';
                }
                if (bookAuthor) {
                    bookAuthor.textContent = bookInfo.author;
                    bookAuthor.style.display = 'block';
                }
                
                // Set document title
                document.title = `${bookInfo.title} - Pyri Reading Interface`;
                
                // Store book info for other components
                this.bookInfo = bookInfo;
                this.currentChapter = bookInfo.current_chapter || 1;
                
                // Apply saved theme settings if available
                if (bookInfo.progress && bookInfo.progress.reading_theme_settings) {
                    log.info('Applying saved theme settings:', bookInfo.progress.reading_theme_settings);
                    this.uiManager.applyLoadedSettings(bookInfo.progress.reading_theme_settings);
                }
            }
        } catch (error) {
            log.error('Error loading book info:', error);
            throw error;
        }
    }

    async loadAnchorMap() {
        try {
            // Use OpenAPI client for JWT-authenticated API calls
            const readingApi = new PyriAPIClient.ReadingApi(PyriAPIClient.ApiClient.instance);
            const data = await readingApi.readingInterfaceGet('get_anchor_map', this.bookId);
            
            if (data.success) {
                this.anchorMap = data.data.anchor_map;
            }
        } catch (error) {
            log.error('Error loading anchor map:', error);
            this.anchorMap = {};
        }
    }

    async navigateToContent(options = {}) {
        const {
            chapter = this.currentChapter,
            anchor = null,
            behavior = 'smooth'
        } = options;

        try {
            // If navigating to a specific chapter (not just ensuring current is loaded),
            // use loadSingleChapterWithClear to clear other chapters
            if (options.chapter && options.chapter !== this.currentChapter) {
                await this.chapterManager.loadSingleChapterWithClear(chapter);
            } else {
                // Otherwise use ensureChapterLoaded for current chapter
                await this.chapterManager.ensureChapterLoaded(chapter);
            }

            // Scroll to content
            if (anchor) {
                this.scrollToAnchor(anchor, { behavior });
            } else {
                this.scrollToChapter(chapter, { behavior });
            }

            // Update current chapter
            this.currentChapter = chapter;
            this.updateChapterInfo(chapter);

            // Update TOC active state
            this.tocManager.updateTocActiveStateForChapter(chapter);

        } catch (error) {
            log.error('Error navigating to content:', error);
            throw error;
        }
    }

    async navigateToHighlight(highlightId) {
        try {
            log.info('[ReadingInterface] Navigating to highlight_id:', highlightId);

            // Find the note that has this highlight_id
            const note = this.notesManager.notes.find(n => n.highlight_id == highlightId);
            if (!note) {
                log.error('[ReadingInterface] No note found with highlight_id:', highlightId);
                throw new Error('Highlight not found');
            }

            log.info('[ReadingInterface] Found note_id:', note.id, 'for highlight_id:', highlightId);

            // Navigate to the note using its note_id
            await this.navigateToNoteById(note.id);

            log.info('[ReadingInterface] Successfully navigated to highlight');
        } catch (error) {
            log.error('[ReadingInterface] Error navigating to highlight:', error);
            // Fallback to normal chapter loading if highlight navigation fails
            await this.navigateToContent();
        }
    }

    scrollToChapter(chapterNumber, options = {}) {
        const chapterContainer = document.querySelector(`[data-chapter-number="${chapterNumber}"]`);
        if (chapterContainer) {
            chapterContainer.scrollIntoView({
                behavior: options.behavior || 'smooth',
                block: 'start'
            });
        }
    }

    scrollToAnchor(anchorId, options = {}) {
        const element = document.getElementById(anchorId);
        if (element) {
            element.scrollIntoView({
                behavior: options.behavior || 'smooth',
                block: 'start'
            });
        }
    }

    scrollToElement(element, options = {}) {
        if (typeof element === 'string') {
            element = document.querySelector(element);
        }
        
        if (element) {
            element.scrollIntoView({
                behavior: options.behavior || 'smooth',
                block: options.block || 'start'
            });
        }
    }

    updateChapterInfo(chapterNumber) {
        const chapterInfo = document.getElementById('chapter-info');
        if (!chapterInfo) return;

        const chapterTitle = this.getChapterTitle({
            chapter_number: chapterNumber
        });

        chapterInfo.textContent = chapterTitle || `Chapter ${chapterNumber}`;

        // Update progress bar when chapter changes (WS-3)
        if (this.progressTracker) {
            this.progressTracker.updateProgressBar();
        }

        // Refresh objectives for new chapter (WS-7c)
        if (this.objectivesManager) {
            this.objectivesManager.refreshObjectivesForChapter().catch(err => {
                log.warn('Failed to refresh objectives for chapter change:', err);
            });
        }
    }

    getChapterTitle(item) {
        return this.tocManager.getChapterTitle(item);
    }

    async navigateToNoteById(noteId) {
        // Find the note element in the sidebar
        const noteElement = document.querySelector(`.note-item-minimal[data-note-id="${noteId}"]`);
        if (noteElement) {
            // Call the existing method that handles DOM elements
            await this.navigateToNote(noteElement);
        } else {
            // Fallback: call scrollToNote directly if element not found
            await this.notesManager.scrollToNote(noteId);
        }
    }

    async navigateToNote(noteElement) {
        // Remove active class from all note items
        document.querySelectorAll('.note-item-minimal').forEach(item => {
            item.classList.remove('active');
        });

        // Add active class to clicked note
        noteElement.classList.add('active');

        // Get note data from element attributes
        const noteId = noteElement.dataset.noteId;
        const panelHighlightId = noteElement.dataset.panelHighlightId;
        const chapterNumber = parseInt(noteElement.dataset.chapterNumber);

        // Ensure chapter is loaded
        await this.chapterManager.ensureChapterLoaded(chapterNumber);

        // Find and scroll to the highlight
        if (noteId) {
            await this.notesManager.scrollToNote(noteId);
        } else if (panelHighlightId) {
            // Highlight-only entry (no note record) - scroll directly to the highlight element
            await this.notesManager.scrollToHighlightById(panelHighlightId);
        }
    }

    showInitializationError(error) {
        const bookContent = document.getElementById('book-content');
        if (bookContent) {
            this.uiManager.showError(
                bookContent,
                `Failed to initialize reading interface: ${error.message}`,
                () => window.location.reload()
            );
        }
    }

    // Utility methods for backward compatibility
    flattenTableOfContents(toc) {
        return this.tocManager.flattenTableOfContents(toc);
    }

    findChapterByFileRef(fileRef) {
        // Clean the file reference - remove leading slashes and paths
        const cleanFileRef = fileRef.replace(/^\/+/, '').replace(/^.*\//, '');
        
        // Search through the table of contents to find matching source file
        if (this.tableOfContents && this.tableOfContents.length > 0) {
            const flatToc = this.flattenTableOfContents(this.tableOfContents);
            for (let i = 0; i < flatToc.length; i++) {
                const chapter = flatToc[i];
                
                // Skip volume entries
                if (chapter.type === 'volume') {
                    continue;
                }
                
                // Check if chapter has source_file information
                if (chapter.source_file) {
                    const chapterFile = chapter.source_file.replace(/^\/+/, '').replace(/^.*\//, '');
                    
                    // Extract base filename without anchor for both sides
                    const cleanFileRefBase = cleanFileRef.replace(/#.*$/, '');
                    const chapterFileBase = chapterFile.replace(/#.*$/, '');
                    
                    // Try exact match on base filenames first
                    if (chapterFileBase === cleanFileRefBase) {
                        return chapter.number;
                    }
                }
            }
        }
        
        // Fallback: try to extract chapter number from filename pattern
        const patterns = [
            /(\d+)-h-(\d+)\.htm\.xhtml$/,  // Pattern: 1184-h-6.htm.xhtml
            /chapter(\d+)\.x?html$/,       // Pattern: chapter6.xhtml
            /ch(\d+)\.x?html$/,            // Pattern: ch6.xhtml
            /-(\d+)\.htm\.xhtml$/          // Pattern: book-6.htm.xhtml
        ];
        
        for (const pattern of patterns) {
            const match = cleanFileRef.match(pattern);
            if (match) {
                const chapterNum = parseInt(match[match.length - 1]);
                return chapterNum;
            }
        }
        
        return null;
    }

    /**
     * Wire the shared #pyri-selection-toolbar buttons for PDF mode.
     * Adds capturing-phase click listeners that intercept button clicks
     * and delegate to PdfViewerManager when in PDF mode.
     */
    _wirePdfToolbarButtons() {
        // Initialize handler storage array
        this._pdfToolbarHandlers = this._pdfToolbarHandlers || [];

        const pdfViewer = this.pdfViewer;
        const eventManager = this.eventManager;
        const uiManager = this.uiManager;

        // Delete button — delete the PDF highlight
        const dismissBtn = document.getElementById('dismiss-selection');
        if (dismissBtn) {
            const dismissHandler = async (e) => {
                if (!this.isPdfMode) return;
                e.preventDefault();
                e.stopImmediatePropagation();

                const highlightData = eventManager.currentHighlightData;
                if (highlightData && highlightData.isPdf && highlightData.highlight_id) {
                    await pdfViewer.deletePdfHighlight(highlightData.highlight_id);
                    eventManager.currentHighlightData = null;
                }
                uiManager.hideSelectionToolbar();
            };
            dismissBtn.addEventListener('click', dismissHandler, true);
            this._pdfToolbarHandlers.push({ btn: dismissBtn, handler: dismissHandler });
        }

        // Note button — open note modal for the PDF highlight
        const addNoteBtn = document.getElementById('add-note');
        if (addNoteBtn) {
            const addNoteHandler = (e) => {
                if (!this.isPdfMode) return;
                e.preventDefault();
                e.stopImmediatePropagation();

                const highlightData = eventManager.currentHighlightData;
                if (highlightData && highlightData.isPdf) {
                    // Use prompt for note content (simple approach matching PDF workflow)
                    const noteContent = prompt('Add a note:') || '';
                    if (noteContent) {
                        // Save note content via API
                        const token = localStorage.getItem('auth_token');
                        fetch('/api/reading-interface---?action=save_note', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Authorization': `Bearer ${token}`
                            },
                            body: JSON.stringify({
                                book_id: this.bookId,
                                highlight_id: highlightData.highlight_id,
                                content: noteContent
                            })
                        }).then(resp => resp.json()).then(data => {
                            if (data.success) {
                                console.log('[PdfViewer] Note saved for highlight:', highlightData.highlight_id);
                                // Refresh notes panel
                                if (this.notesManager) {
                                    this.notesManager.loadNotes().then(() => {
                                        this.notesManager.renderNotes();
                                    });
                                }
                            }
                        }).catch(err => {
                            console.error('[PdfViewer] Error saving note:', err);
                        });
                    }
                }
                uiManager.hideSelectionToolbar();
            };
            addNoteBtn.addEventListener('click', addNoteHandler, true);
            this._pdfToolbarHandlers.push({ btn: addNoteBtn, handler: addNoteHandler });
        }

        // Copy button — copy the highlighted text
        const copyBtn = document.getElementById('copy-text');
        if (copyBtn) {
            const copyHandler = (e) => {
                if (!this.isPdfMode) return;
                e.preventDefault();
                e.stopImmediatePropagation();

                const highlightData = eventManager.currentHighlightData;
                if (highlightData && highlightData.isPdf && highlightData.noteData) {
                    const text = highlightData.noteData.selected_text;
                    if (text) {
                        navigator.clipboard.writeText(text).then(() => {
                            // Show success feedback
                            const originalIcon = copyBtn.innerHTML;
                            copyBtn.innerHTML = '<i class="bi bi-check fs-6"></i>';
                            setTimeout(() => {
                                copyBtn.innerHTML = originalIcon;
                            }, 1000);
                        }).catch(err => {
                            console.error('[PdfViewer] Error copying text:', err);
                        });
                    }
                }
            };
            copyBtn.addEventListener('click', copyHandler, true);
            this._pdfToolbarHandlers.push({ btn: copyBtn, handler: copyHandler });
        }

        // Talk to Pyri button — send to Ask Pyri
        const talkBtn = document.getElementById('talk-to-pyri');
        if (talkBtn) {
            const talkHandler = (e) => {
                if (!this.isPdfMode) return;
                e.preventDefault();
                e.stopImmediatePropagation();

                const highlightData = eventManager.currentHighlightData;
                if (highlightData && highlightData.isPdf && highlightData.noteData) {
                    pdfViewer._askPyriWithSelection(highlightData.noteData.selected_text);
                }
                uiManager.hideSelectionToolbar();
            };
            talkBtn.addEventListener('click', talkHandler, true);
            this._pdfToolbarHandlers.push({ btn: talkBtn, handler: talkHandler });
        }
    }

    // Cleanup method
    destroy() {
        // Destroy PDF viewer if it exists
        if (this.pdfViewer) {
            this.pdfViewer.destroy();
        }

        // Remove PDF toolbar capturing-phase listeners
        if (this._pdfToolbarHandlers) {
            for (const { btn, handler } of this._pdfToolbarHandlers) {
                btn.removeEventListener('click', handler, true);
            }
            this._pdfToolbarHandlers = [];
        }

        // Remove PDF window event listeners
        if (this._pdfWindowHandlers) {
            for (const { event, handler } of this._pdfWindowHandlers) {
                window.removeEventListener(event, handler);
            }
            this._pdfWindowHandlers = [];
        }

        this.progressTracker.destroy();
        this.eventManager.destroy();
        this.isInitialized = false;
    }
}

// Global functions for backward compatibility
window.loadChapter = function(chapterNumber) {
    if (window.readingInterface) {
        return window.readingInterface.chapterManager.loadChapter(chapterNumber);
    }
};

window.loadChapterWithAnchor = function(chapterNumber, anchorId) {
    if (window.readingInterface) {
        return window.readingInterface.chapterManager.loadChapter(chapterNumber, anchorId);
    }
};

window.scrollToElement = function(elementId) {
    if (window.readingInterface) {
        return window.readingInterface.scrollToElement(elementId);
    }
};

// Export for ES6 modules
export default ReadingInterface;

// Also expose globally for non-module usage
window.ReadingInterface = ReadingInterface;
