/**
 * PdfViewerManager - Renders PDF documents using Syncfusion EJ2 PDF Viewer (WASM)
 * Replaces ChapterManager when book format is 'pdf'
 */

const log = {
    info: (...a) => console.log('[PdfViewer]', ...a),
    warn: (...a) => console.warn('[PdfViewer]', ...a),
    error: (...a) => console.error('[PdfViewer]', ...a)
};

// Syncfusion Community License key — client-side SDK key, not secret
const SYNCFUSION_LICENSE_KEY = 'Ngo9BigBOggjHTQxAR8/V1JGaF1cXmhLYVF0WmFZfVhgdVVMYVlbRnVPIiBoS35RcEVhWHpccnVQRGNcU0N2VEFf';
ej.base.registerLicense(SYNCFUSION_LICENSE_KEY);

// Color map: our DB names -> Syncfusion hex values
const SYNCFUSION_COLORS = {
    yellow: '#FEF08A',
    green:  '#86EFAC',
    blue:   '#93C5FD',
    purple: '#C084FC',
    pink:   '#FDA4AF'
};

// Convert our DB rect format -> Syncfusion bounds
function toSyncfusionBounds(pdfHighlightRects) {
    return pdfHighlightRects.map(rect => ({
        x: rect.x1,
        y: rect.y1,
        width: rect.x2 - rect.x1,
        height: rect.y2 - rect.y1,
    }));
}

// Convert Syncfusion bounds -> our DB rect format
function fromSyncfusionBounds(bounds, pageNumber) {
    return bounds.map(b => ({
        page: pageNumber,
        x1: b.x,
        y1: b.y,
        x2: b.x + b.width,
        y2: b.y + b.height,
    }));
}

export default class PdfViewerManager {
    constructor(readingInterface) {
        this.readingInterface = readingInterface;
        this.viewer = null;
        this.totalPages = 0;
        this.currentPage = 1;
        this.currentScale = 1.0;

        // Zoom presets
        this.MIN_SCALE = 0.25;
        this.MAX_SCALE = 5.0;
        this.ZOOM_STEP = 0.25;

        // Keyboard handler
        this._boundHandleKeyboard = this._handleKeyboard.bind(this);

        // Progress save debounce
        this._progressSaveTimeout = null;
        this._PROGRESS_SAVE_INTERVAL = 5000;

        // Highlight state
        this.highlights = [];
        this.highlightsByPage = new Map();
        this._currentPdfHighlight = null;
        this._annotationMap = new Map(); // Syncfusion annotationId -> our highlight_id
        this._pendingSelection = null;

        // Mousedown listener for hiding toolbar
        this._boundMouseDown = null;

        // Text View state
        this._textViewPages = null;
        this._textViewPollTimer = null;
        this._isTextView = false;
    }

    _getAuthToken() {
        return (
            localStorage.getItem('pyri_auth_token') ||
            sessionStorage.getItem('pyri_auth_token') ||
            localStorage.getItem('auth_token') ||
            sessionStorage.getItem('auth_token') ||
            ''
        );
    }

    // ─── Initialization ──────────────────────────────────────────────

    async init() {
        try {
            log.info('Initializing PDF viewer for book', this.readingInterface.bookId);

            // Step 1: Mark content area as PDF mode
            const bookContent = document.getElementById('book-content');
            if (bookContent) {
                bookContent.classList.add('pdf-viewer-mode');
            }

            // Step 2: Pre-fetch the PDF with auth headers
            // (Syncfusion standalone mode can't add auth headers to its own fetch)
            const pdfUrl = `/api/reading-interface---?action=serve_pdf&book_id=${this.readingInterface.bookId}`;
            const authToken = this._getAuthToken();
            const response = await fetch(pdfUrl, {
                headers: {
                    'Authorization': `Bearer ${authToken}`
                }
            });
            if (!response.ok) throw new Error(`PDF fetch failed: ${response.status}`);
            const arrayBuffer = await response.arrayBuffer();

            // Convert to base64 in chunks to avoid call stack overflow on large PDFs
            const bytes = new Uint8Array(arrayBuffer);
            let binary = '';
            const chunkSize = 8192;
            for (let i = 0; i < bytes.length; i += chunkSize) {
                binary += String.fromCharCode.apply(null, bytes.subarray(i, i + chunkSize));
            }
            const base64Pdf = btoa(binary);

            // Step 3: Build custom toolbar UI (before viewer so container exists)
            this._buildViewerUI();
            this._injectHeaderControls();

            // Step 4: Inject Syncfusion modules
            ej.pdfviewer.PdfViewer.Inject(
                ej.pdfviewer.Magnification,
                ej.pdfviewer.Navigation,
                ej.pdfviewer.Annotation,
                ej.pdfviewer.TextSelection,
                ej.pdfviewer.TextSearch,
                ej.pdfviewer.LinkAnnotation,
                ej.pdfviewer.BookmarkView
            );

            // Step 5: Create Syncfusion viewer
            this.viewer = new ej.pdfviewer.PdfViewer({
                documentPath: 'data:application/pdf;base64,' + base64Pdf,
                resourceUrl: `${window.location.origin}/s3/assets/lib/syncfusion/ej2-pdfviewer-lib`,
                enableToolbar: false,
                enableNavigationToolbar: false,
                enableTextSelection: true,
                enableTextSearch: true,
                enableAnnotation: true,
                enableHighlightAnnotation: true,
                enableNavigation: true,
                enableMagnification: true,
                enableBookmark: true,
                enablePrint: false,
                enableDownload: false,
                highlightSettings: {
                    color: '#C084FC',
                    opacity: 0.5
                },
                documentLoad: this._onDocumentLoaded.bind(this),
                pageChange: this._onPageChange.bind(this),
                annotationAdd: this._onAnnotationAdd.bind(this),
                annotationRemove: this._onAnnotationRemove.bind(this),
                annotationSelect: this._onAnnotationSelect.bind(this),
                textSelectionEnd: this._onTextSelected.bind(this),
                zoomChange: this._onZoomChange.bind(this),
            });

            this.viewer.appendTo('#pdf-viewer-container');

        } catch (error) {
            log.error('Failed to initialize PDF viewer:', error);
            this._showError(error);
        }
    }

    // ─── Viewer UI ────────────────────────────────────────────────────

    _buildViewerUI() {
        const bookContent = document.getElementById('book-content');
        if (!bookContent) return;

        bookContent.innerHTML = `
            <div class="pdf-viewer-wrapper">
                <div id="pdf-viewer-container" style="width:100%;height:100%"></div>
            </div>
        `;

        this._hideEpubTextStyleControls();
    }

    /**
     * Inject PDF-specific controls into the shared header bar.
     * These controls appear BEFORE the Aa dropdown in #progressBar.
     */
    _injectHeaderControls() {
        const headerControls = document.getElementById('progressBar');
        if (!headerControls) return;

        const pdfControls = document.createElement('div');
        pdfControls.className = 'pdf-header-controls d-flex align-items-center';
        pdfControls.id = 'pdf-header-controls';
        pdfControls.innerHTML = `
            <button class="btn btn-sm btn-light border-0 pdf-prev-page" title="Previous page (↑)">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="18 15 12 9 6 15"/></svg>
            </button>
            <button class="btn btn-sm btn-light border-0 pdf-next-page" title="Next page (↓)">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
            </button>
            <div class="d-flex align-items-center mx-2">
                <input type="number" class="pdf-page-input form-control form-control-sm" value="1" min="1" max="${this.totalPages}" style="width: 50px; text-align: center;">
                <span class="pdf-page-total text-muted small ms-1">of ${this.totalPages}</span>
            </div>
            <div class="pdf-zoom-wrapper position-relative">
                <button class="btn btn-sm btn-light border-0 pdf-zoom-trigger" title="Zoom">
                    <span class="pdf-zoom-level">${Math.round(this.currentScale * 100)}%</span>
                    <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                </button>
                <div class="pdf-zoom-dropdown" style="display: none;">
                    <div class="pdf-zoom-value-control">
                        <button class="pdf-zoom-decrease" title="Decrease zoom">-</button>
                        <span class="pdf-zoom-value">${Math.round(this.currentScale * 100)}</span>
                        <span class="pdf-zoom-percent">%</span>
                        <button class="pdf-zoom-increase" title="Increase zoom">+</button>
                    </div>
                    <div class="pdf-zoom-dropdown-divider"></div>
                    <button class="pdf-zoom-dropdown-item" data-action="zoom-fit">
                        <span>Fit to width</span>
                        <span class="pdf-zoom-shortcut">${navigator.platform.includes('Mac') ? '⌘' : 'Ctrl'} 0</span>
                    </button>
                </div>
            </div>
            <div class="btn-group btn-group-sm pdf-view-toggle ms-2" role="group">
                <button type="button" class="btn btn-sm btn-light active" data-view="original">Original</button>
                <button type="button" class="btn btn-sm btn-light" data-view="text" disabled title="Converting...">Text View</button>
            </div>
            <div class="vr mx-2"></div>
        `;

        headerControls.insertBefore(pdfControls, headerControls.firstChild);
    }

    /**
     * Hide EPUB-specific text style controls that don't apply to PDFs.
     */
    _hideEpubTextStyleControls() {
        const dropdown = document.getElementById('dropdownMenuButton');
        if (!dropdown) return;

        const dropdownMenu = dropdown.nextElementSibling;
        if (!dropdownMenu || !dropdownMenu.classList.contains('dropdown-menu')) return;

        const textStylesLabel = Array.from(dropdownMenu.querySelectorAll('.small'))
            .find(el => el.textContent.trim() === 'Text styles');

        if (textStylesLabel) {
            textStylesLabel.style.display = 'none';
            const textStyleCard = textStylesLabel.nextElementSibling;
            if (textStyleCard && textStyleCard.classList.contains('text-style-card')) {
                textStyleCard.style.display = 'none';
            }
        }
    }

    // ─── Toolbar Event Wiring ─────────────────────────────────────────

    _wireToolbarEvents() {
        // Page navigation
        const prevBtn = document.querySelector('.pdf-prev-page');
        const nextBtn = document.querySelector('.pdf-next-page');
        if (prevBtn) prevBtn.addEventListener('click', () => this.prevPage());
        if (nextBtn) nextBtn.addEventListener('click', () => this.nextPage());

        // Page input (go to specific page on Enter)
        const pageInput = document.querySelector('.pdf-page-input');
        if (pageInput) {
            pageInput.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    const page = parseInt(pageInput.value, 10);
                    if (page >= 1 && page <= this.totalPages) {
                        this.goToPage(page);
                    } else {
                        pageInput.value = this.currentPage;
                    }
                    pageInput.blur();
                }
            });
            pageInput.addEventListener('blur', () => {
                pageInput.value = this.currentPage;
            });
        }

        // Zoom trigger (toggle dropdown)
        const zoomTrigger = document.querySelector('.pdf-zoom-trigger');
        const zoomDropdown = document.querySelector('.pdf-zoom-dropdown');
        if (zoomTrigger && zoomDropdown) {
            zoomTrigger.addEventListener('click', (e) => {
                e.stopPropagation();
                zoomDropdown.style.display = zoomDropdown.style.display === 'none' ? 'block' : 'none';
            });
            document.addEventListener('click', (e) => {
                if (!e.target.closest('.pdf-zoom-wrapper')) {
                    zoomDropdown.style.display = 'none';
                }
            });
        }

        // Zoom +/- buttons
        const zoomDecrease = document.querySelector('.pdf-zoom-decrease');
        const zoomIncrease = document.querySelector('.pdf-zoom-increase');
        if (zoomDecrease) zoomDecrease.addEventListener('click', () => this.zoomOut());
        if (zoomIncrease) zoomIncrease.addEventListener('click', () => this.zoomIn());

        // Fit to width
        const fitBtn = document.querySelector('[data-action="zoom-fit"]');
        if (fitBtn) fitBtn.addEventListener('click', () => this.fitToWidth());

        // Text View toggle
        const viewToggle = document.querySelector('.pdf-view-toggle');
        if (viewToggle) {
            viewToggle.addEventListener('click', (e) => {
                const btn = e.target.closest('[data-view]');
                if (!btn || btn.disabled) return;
                const view = btn.dataset.view;
                if (view === 'text' && !this._isTextView) {
                    this._switchToTextView();
                } else if (view === 'original' && this._isTextView) {
                    this._switchToOriginalView();
                }
            });
        }

        // Mousedown handler: hide shared toolbar when clicking outside
        this._boundMouseDown = (e) => {
            const sharedToolbar = document.getElementById('pyri-selection-toolbar');
            if (sharedToolbar && !sharedToolbar.contains(e.target)) {
                this.readingInterface.uiManager.hideSelectionToolbar();
                this._currentPdfHighlight = null;
            }
        };
        document.addEventListener('mousedown', this._boundMouseDown);
    }

    // ─── Syncfusion Event Handlers ────────────────────────────────────

    async _onDocumentLoaded() {
        this.totalPages = this.viewer.pageCount;
        log.info(`PDF loaded: ${this.totalPages} pages`);

        // Update toolbar page display
        const totalDisplay = document.querySelector('.pdf-page-total');
        if (totalDisplay) totalDisplay.textContent = `of ${this.totalPages}`;
        const pageInput = document.querySelector('.pdf-page-input');
        if (pageInput) pageInput.max = this.totalPages;

        // Wire toolbar events now that we have page count
        this._wireToolbarEvents();

        // Attach keyboard handler
        document.addEventListener('keydown', this._boundHandleKeyboard);

        // Restore reading position
        this._restoreReadingPosition();

        // Load TOC/outline
        await this._initOutline();

        // Extract initial text for Journey 2
        // Delay to let Syncfusion fully render text layers for initial pages
        setTimeout(() => this._extractInitialText(), 5000);

        // Patch missing metadata
        this._patchMissingMetadata();

        // Load existing highlights from API
        await this._loadHighlights();

        // Check text view status (OCR fallback)
        this._checkTextViewStatus();
    }

    _onPageChange(args) {
        this.currentPage = args.currentPageNumber;
        this._updatePageDisplay();
        this._scheduleProgressSave();
        this._updateTocActiveState();
    }

    _onZoomChange(args) {
        this.currentScale = args.zoomValue / 100;
        const zoomLevel = document.querySelector('.pdf-zoom-level');
        if (zoomLevel) zoomLevel.textContent = `${Math.round(this.currentScale * 100)}%`;
        const zoomValue = document.querySelector('.pdf-zoom-value');
        if (zoomValue) zoomValue.textContent = Math.round(this.currentScale * 100);
    }

    _onAnnotationAdd(args) {
        // Map Syncfusion annotation ID to our DB highlight ID via customData
        if (args.annotationSettings?.customData?.highlightId) {
            this._annotationMap.set(args.annotationId, args.annotationSettings.customData.highlightId);
        }
    }

    _onAnnotationRemove(args) {
        if (args.annotationId) {
            this._annotationMap.delete(args.annotationId);
        }
    }

    _onAnnotationSelect(args) {
        if (!args.annotationId) return;
        const highlightId = this._annotationMap.get(args.annotationId);
        if (!highlightId) return;

        const highlight = this.highlights.find(h => h.highlight_id === highlightId);
        if (!highlight) return;

        this._currentPdfHighlight = highlight;

        // Dispatch event for notes panel
        window.dispatchEvent(new CustomEvent('pdfviewer:highlight-click', {
            detail: {
                highlightId: highlight.highlight_id,
                pageNum: this.currentPage,
                selectedText: highlight.selected_text,
                color: highlight.highlight_color,
                content: highlight.content
            }
        }));

        // Show selection toolbar (position near the annotation)
        // Use a central screen position as fallback since Syncfusion doesn't expose click coords reliably
        const viewerEl = document.getElementById('pdf-viewer-container');
        if (viewerEl) {
            const rect = viewerEl.getBoundingClientRect();
            this.readingInterface.uiManager.showSelectionToolbar(
                rect.left + rect.width / 2,
                rect.top + 100
            );
        }
    }

    _onTextSelected(args) {
        const selectedText = (args.text || '').trim();
        if (!selectedText) return;

        // Store selection state
        this._pendingSelection = {
            text: selectedText,
            pageNumber: args.pageNumber || this.currentPage,
            bounds: args.bounds
        };

        // Auto-create purple highlight (matching current PDF.js behavior)
        this._createHighlightFromSelection('purple');
    }

    // ─── Navigation ──────────────────────────────────────────────────

    async goToPage(pageNum) {
        pageNum = Math.max(1, Math.min(pageNum, this.totalPages));
        if (this.viewer) {
            this.viewer.navigation.goToPage(pageNum);
        }
    }

    nextPage() {
        if (this.currentPage < this.totalPages) {
            this.goToPage(this.currentPage + 1);
        }
    }

    prevPage() {
        if (this.currentPage > 1) {
            this.goToPage(this.currentPage - 1);
        }
    }

    // ─── Zoom ─────────────────────────────────────────────────────────

    setZoom(scale) {
        scale = Math.max(this.MIN_SCALE, Math.min(scale, this.MAX_SCALE));
        if (this.viewer) {
            this.viewer.magnification.zoomTo(Math.round(scale * 100));
        }
        this.currentScale = scale;
        const zoomLevel = document.querySelector('.pdf-zoom-level');
        if (zoomLevel) zoomLevel.textContent = `${Math.round(scale * 100)}%`;
        const zoomValue = document.querySelector('.pdf-zoom-value');
        if (zoomValue) zoomValue.textContent = Math.round(scale * 100);
    }

    zoomIn() {
        this.setZoom(this.currentScale + this.ZOOM_STEP);
    }

    zoomOut() {
        this.setZoom(this.currentScale - this.ZOOM_STEP);
    }

    fitToWidth() {
        if (this.viewer) {
            this.viewer.magnification.fitToWidth();
        }
    }

    // ─── Outline / TOC ────────────────────────────────────────────────

    async loadOutline() {
        // Try to get bookmarks from the Syncfusion viewer
        if (!this.viewer) return [];

        try {
            // Syncfusion exposes bookmarks after document load
            // Access the bookmark data from the viewer's internal bookmark module
            const bookmarkModule = this.viewer.bookmarkViewModule;
            if (!bookmarkModule) return [];

            // Try to access bookmark data
            const bookmarks = bookmarkModule.bookmarks || bookmarkModule.bookmarkList || [];
            return this._flattenBookmarks(bookmarks);
        } catch (err) {
            log.warn('Failed to load outline:', err);
            return [];
        }
    }

    _flattenBookmarks(bookmarks, level = 1) {
        const items = [];
        for (const bm of bookmarks) {
            items.push({
                title: bm.title || bm.Title || '',
                page: bm.pageIndex != null ? bm.pageIndex + 1 : (bm.pageNumber || 0),
                level
            });
            if (bm.children || bm.child) {
                items.push(...this._flattenBookmarks(bm.children || bm.child, level + 1));
            }
        }
        return items;
    }

    async _initOutline() {
        const tocItems = await this.loadOutline();
        if (!tocItems || tocItems.length === 0) return;

        const tocContainer = document.getElementById('toc-container');
        if (!tocContainer) return;

        let tocHtml = '';
        for (const item of tocItems) {
            const indent = (item.level - 1) * 16;
            tocHtml += `<div class="pdf-toc-item" data-page="${item.page}" style="padding-left:${indent}px;">
                <span class="toc-title">${this._escapeHtml(item.title)}</span>
            </div>`;
        }
        tocContainer.innerHTML = tocHtml;

        // Click handlers
        tocContainer.querySelectorAll('.pdf-toc-item').forEach(item => {
            item.addEventListener('click', () => {
                const page = parseInt(item.dataset.page, 10);
                if (page > 0) this.goToPage(page);

                // Update active state
                tocContainer.querySelectorAll('.pdf-toc-item').forEach(el => el.classList.remove('active'));
                item.classList.add('active');
            });
        });
    }

    // ─── Progress Tracking ───────────────────────────────────────────

    getCurrentPage() {
        return this.currentPage;
    }

    getTotalPages() {
        return this.totalPages;
    }

    getProgress() {
        if (this.totalPages === 0) return 0;
        return this.currentPage / this.totalPages;
    }

    _updatePageDisplay() {
        const pageInput = document.querySelector('.pdf-page-input');
        if (pageInput && document.activeElement !== pageInput) {
            pageInput.value = this.currentPage;
        }
    }

    _updateTocActiveState() {
        const tocContainer = document.getElementById('toc-container');
        if (!tocContainer) return;

        const tocItems = tocContainer.querySelectorAll('.pdf-toc-item[data-page]');
        let activeItem = null;

        for (const item of tocItems) {
            const page = parseInt(item.dataset.page, 10);
            item.classList.remove('active');
            if (page <= this.currentPage) {
                activeItem = item;
            }
        }

        if (activeItem) {
            activeItem.classList.add('active');
        }
    }

    _scheduleProgressSave() {
        if (this._progressSaveTimeout) return;

        this._progressSaveTimeout = setTimeout(() => {
            this._progressSaveTimeout = null;
            this._saveProgress();
        }, this._PROGRESS_SAVE_INTERVAL);
    }

    async _saveProgress() {
        try {
            if (this.readingInterface.progressTracker) {
                const positionKey = `pdf_page_${this.readingInterface.bookId}`;
                try {
                    localStorage.setItem(positionKey, JSON.stringify({
                        page: this.currentPage,
                        totalPages: this.totalPages,
                        timestamp: Date.now()
                    }));
                } catch {
                    // localStorage quota exceeded - non-critical
                }
            }

            const token = this._getAuthToken();
            await fetch('/api/reading-interface---?action=update_progress', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Authorization': `Bearer ${token}`
                },
                body: JSON.stringify({
                    book_id: this.readingInterface.bookId,
                    current_page: this.currentPage,
                    progress_percentage: Math.round(this.getProgress() * 100)
                })
            });
        } catch (error) {
            log.warn('Failed to save progress:', error.message);
        }
    }

    _restoreReadingPosition() {
        try {
            const positionKey = `pdf_page_${this.readingInterface.bookId}`;
            const savedData = localStorage.getItem(positionKey);

            if (savedData) {
                const position = JSON.parse(savedData);
                const savedPage = position.page;

                if (savedPage && savedPage > 1) {
                    this.goToPage(savedPage);
                    log.info(`Restored reading position to page ${savedPage}`);
                }
            }
        } catch (error) {
            log.warn('Failed to restore reading position:', error.message);
        }
    }

    // ─── Text Extraction ─────────────────────────────────────────────

    async getPageText(pageNum) {
        if (!this.viewer || pageNum < 1 || pageNum > this.totalPages) return '';

        try {
            const containerId = this.viewer.element?.id || 'pdf-viewer-container';
            const pageIndex = pageNum - 1;

            // Syncfusion page divs: {containerId}_pageDiv_{0-based-page}
            // These contain the text layer with .e-pv-text spans
            const pageDiv = document.getElementById(`${containerId}_pageDiv_${pageIndex}`);
            if (pageDiv) {
                // Collect text from individual .e-pv-text spans within the page
                const textSpans = pageDiv.querySelectorAll('.e-pv-text');
                if (textSpans.length > 0) {
                    return Array.from(textSpans).map(s => s.textContent).join(' ').trim();
                }
                // Fallback to the page div's textContent (excludes canvas elements)
                const text = pageDiv.textContent.trim();
                if (text.length > 0) return text;
            }

            // Fallback: try Syncfusion's built-in extractText API (if available)
            if (typeof this.viewer.extractText === 'function') {
                const result = this.viewer.extractText(pageIndex, 'TextOnly');
                if (result && result.length > 0) return result;
            }

            // Page may not be rendered yet — Syncfusion only creates page divs
            // for visible/nearby pages. Return empty.
            return '';
        } catch (error) {
            log.error(`Failed to extract text from page ${pageNum}:`, error);
            return '';
        }
    }

    async getCurrentPageText() {
        return this.getPageText(this.currentPage);
    }

    async _extractInitialText() {
        try {
            // Try first few pages — page 1 may be a cover image with no text
            let text = '';
            const maxPagesToTry = Math.min(5, this.totalPages);
            for (let p = 1; p <= maxPagesToTry; p++) {
                const pageText = await this.getPageText(p);
                if (pageText && pageText.length > 50) {
                    text += (text ? '\n\n' : '') + pageText;
                    if (text.length > 1000) break; // Enough for initial analysis
                }
            }

            if (text && text.length > 100) {
                window.dispatchEvent(new CustomEvent('pdfviewer:initial-text', {
                    detail: {
                        text: text.substring(0, 15000),
                        bookId: this.readingInterface.bookId,
                        totalPages: this.totalPages
                    }
                }));
            }
        } catch (error) {
            log.warn('Failed to extract initial text:', error.message);
        }
    }

    // ─── Metadata Patching ────────────────────────────────────────────

    async _patchMissingMetadata() {
        try {
            const bookAuthorEl = document.getElementById('book-author');
            const bookTitleEl = document.getElementById('book-title');

            // Syncfusion doesn't expose PDF metadata directly in standalone mode
            // Check if we need to patch anything by looking at current UI values
            const hasAuthor = bookAuthorEl && bookAuthorEl.textContent && bookAuthorEl.textContent.trim() !== '';
            const titleLooksLikeFile = bookTitleEl &&
                (bookTitleEl.textContent.endsWith('.pdf') || bookTitleEl.textContent.includes('_'));

            if (hasAuthor && !titleLooksLikeFile) return; // Already has good metadata

            // Try to extract metadata from the first page text as a heuristic
            // (Syncfusion standalone doesn't expose getMetadata like PDF.js)
            log.info('Metadata patching skipped — Syncfusion standalone mode');
        } catch (err) {
            // Silently fail — metadata patching is optional
        }
    }

    async _saveMetadataPatch(fields) {
        try {
            const bookId = this.readingInterface?.bookId;
            if (!bookId) return;

            await fetch(`/api/library---?action=update_metadata&book_id=${bookId}`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Authorization': `Bearer ${localStorage.getItem('auth_token')}`
                },
                body: JSON.stringify(fields)
            });
        } catch {
            // Silently fail
        }
    }

    // ─── Keyboard Handling ────────────────────────────────────────────

    _handleKeyboard(e) {
        if (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA' || e.target.isContentEditable) {
            return;
        }

        switch (e.key) {
            case 'ArrowDown':
            case 'PageDown':
                e.preventDefault();
                this.nextPage();
                break;
            case 'ArrowUp':
            case 'PageUp':
                e.preventDefault();
                this.prevPage();
                break;
            case '+':
            case '=':
                if (e.ctrlKey || e.metaKey) {
                    e.preventDefault();
                    this.zoomIn();
                }
                break;
            case '-':
                if (e.ctrlKey || e.metaKey) {
                    e.preventDefault();
                    this.zoomOut();
                }
                break;
            case '0':
                if (e.ctrlKey || e.metaKey) {
                    e.preventDefault();
                    this.fitToWidth();
                }
                break;
        }
    }

    // ─── Highlight Constants ─────────────────────────────────────────

    static get HIGHLIGHT_COLORS() {
        return {
            yellow: 'rgba(254, 240, 138, 0.5)',
            green: 'rgba(134, 239, 172, 0.5)',
            blue: 'rgba(147, 197, 253, 0.5)',
            purple: 'rgba(156, 39, 176, 0.45)',
            pink: 'rgba(253, 164, 175, 0.5)'
        };
    }

    // ─── Highlight Loading ────────────────────────────────────────────

    async _loadHighlights() {
        try {
            const token = this._getAuthToken();
            const resp = await fetch(
                `/api/reading-interface---?action=get_notes&book_id=${this.readingInterface.bookId}`,
                { headers: { 'Authorization': `Bearer ${token}` } }
            );
            const data = await resp.json();

            this.highlights = (data.data && data.data.notes) ? data.data.notes : (data.notes || []);
            this.highlightsByPage = new Map();
            this._annotationMap = new Map();

            for (const h of this.highlights) {
                if (!h.pdf_highlight_rects) continue;

                let rects = h.pdf_highlight_rects;
                if (typeof rects === 'string') {
                    try { rects = JSON.parse(rects); } catch { continue; }
                }
                if (!Array.isArray(rects) || rects.length === 0) continue;

                // Store in highlightsByPage for local state
                for (const rect of rects) {
                    const page = rect.page;
                    if (!this.highlightsByPage.has(page)) this.highlightsByPage.set(page, []);
                    this.highlightsByPage.get(page).push({ ...h, rect, pdf_highlight_rects: rects });
                }

                // Group rects by page for Syncfusion annotation
                const rectsByPage = new Map();
                for (const rect of rects) {
                    if (!rectsByPage.has(rect.page)) rectsByPage.set(rect.page, []);
                    rectsByPage.get(rect.page).push(rect);
                }

                for (const [pageNum, pageRects] of rectsByPage) {
                    try {
                        this.viewer.annotation.addAnnotation('Highlight', {
                            pageNumber: pageNum,
                            bounds: toSyncfusionBounds(pageRects),
                            color: SYNCFUSION_COLORS[h.highlight_color] || SYNCFUSION_COLORS.purple,
                            opacity: 0.5,
                            customData: { highlightId: h.highlight_id }
                        });
                    } catch (err) {
                        log.warn(`Failed to add annotation for highlight ${h.highlight_id} on page ${pageNum}:`, err);
                    }
                }
            }

            log.info(`Loaded ${this.highlights.length} highlights, across ${this.highlightsByPage.size} pages`);
        } catch (err) {
            log.warn('Failed to load highlights:', err);
        }
    }

    // ─── Highlight Creation ───────────────────────────────────────────

    async _createHighlightFromSelection(color = 'purple') {
        if (!this._pendingSelection) return;
        const { text, pageNumber, bounds } = this._pendingSelection;

        // Add visual annotation via Syncfusion
        if (bounds && bounds.length > 0) {
            try {
                this.viewer.annotation.addAnnotation('Highlight', {
                    pageNumber: pageNumber,
                    bounds: bounds,
                    color: SYNCFUSION_COLORS[color] || SYNCFUSION_COLORS.purple,
                    opacity: 0.5
                });
            } catch (err) {
                log.warn('Failed to add Syncfusion annotation:', err);
            }
        }

        // Save to API
        const rects = bounds && bounds.length > 0
            ? fromSyncfusionBounds(bounds, pageNumber)
            : [{ page: pageNumber, x1: 0, y1: 0, x2: 0, y2: 0 }];

        try {
            const token = this._getAuthToken();
            const resp = await fetch('/api/reading-interface---?action=save_note', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Authorization': `Bearer ${token}`
                },
                body: JSON.stringify({
                    book_id: this.readingInterface.bookId,
                    selected_text: text,
                    highlight_color: color,
                    page_number: pageNumber,
                    pdf_highlight_rects: rects,
                    content: ''
                })
            });

            const data = await resp.json();
            const responseData = data.data || data;
            if (data.success || responseData.highlight_id) {
                const highlight = {
                    highlight_id: responseData.highlight_id || responseData.id,
                    note_id: responseData.note_id || null,
                    selected_text: text,
                    highlight_color: color,
                    page_number: pageNumber,
                    pdf_highlight_rects: rects,
                    content: ''
                };

                // Add to local state
                this.highlights.push(highlight);
                for (const rect of rects) {
                    const p = rect.page;
                    if (!this.highlightsByPage.has(p)) this.highlightsByPage.set(p, []);
                    this.highlightsByPage.get(p).push({ ...highlight, rect });
                }

                // Store as current highlight for toolbar actions
                this._currentPdfHighlight = highlight;

                // Dispatch event with exact flat payload shape
                window.dispatchEvent(new CustomEvent('pdfviewer:highlight-created', {
                    detail: {
                        highlight_id: highlight.highlight_id,
                        note_id: highlight.note_id,
                        selected_text: text,
                        highlight_color: color,
                        page_number: pageNumber
                    }
                }));

                log.info(`Highlight saved: ${text.substring(0, 40)}... (${color})`);

                // Show selection toolbar
                const viewerEl = document.getElementById('pdf-viewer-container');
                if (viewerEl) {
                    const rect = viewerEl.getBoundingClientRect();
                    this.readingInterface.uiManager.showSelectionToolbar(
                        rect.left + rect.width / 2,
                        rect.top + 100
                    );
                }
            } else {
                log.error('Failed to save highlight:', data);
            }
        } catch (err) {
            log.error('Error saving highlight:', err);
        }

        this._pendingSelection = null;
    }

    // ─── Highlight Management ─────────────────────────────────────────

    getCurrentPdfHighlight() {
        return this._currentPdfHighlight;
    }

    async deletePdfHighlight(highlightId) {
        if (!highlightId) return;

        try {
            const token = this._getAuthToken();
            const resp = await fetch('/api/reading-interface---?action=delete_highlight', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Authorization': `Bearer ${token}`
                },
                body: JSON.stringify({
                    book_id: this.readingInterface.bookId,
                    highlight_id: highlightId
                })
            });

            const data = await resp.json();
            if (data.success) {
                // Remove Syncfusion annotation
                for (const [annotId, hlId] of this._annotationMap) {
                    if (hlId === highlightId) {
                        try {
                            this.viewer.annotation.deleteAnnotationById(annotId);
                        } catch {
                            // Annotation may already be removed
                        }
                        this._annotationMap.delete(annotId);
                        break;
                    }
                }

                // Remove from local state
                this.highlights = this.highlights.filter(h => h.highlight_id !== highlightId);

                for (const [page, entries] of this.highlightsByPage) {
                    const filtered = entries.filter(e => e.highlight_id !== highlightId);
                    if (filtered.length === 0) {
                        this.highlightsByPage.delete(page);
                    } else {
                        this.highlightsByPage.set(page, filtered);
                    }
                }

                log.info(`Deleted PDF highlight: ${highlightId}`);

                // Refresh notes panel
                if (this.readingInterface.notesManager) {
                    await this.readingInterface.notesManager.loadNotes();
                    this.readingInterface.notesManager.renderNotes();
                }
            } else {
                log.error('Failed to delete PDF highlight:', data);
            }
        } catch (err) {
            log.error('Error deleting PDF highlight:', err);
        }

        this._currentPdfHighlight = null;
    }

    // ─── Ask Pyri Integration ─────────────────────────────────────────

    async _askPyriWithSelection(selectedText) {
        if (!selectedText && this._currentPdfHighlight) {
            selectedText = this._currentPdfHighlight.selected_text;
        }
        if (!selectedText) return;

        let pageText = '';
        try {
            pageText = await this.getPageText(this.currentPage);
        } catch {
            // Non-critical
        }

        window.dispatchEvent(new CustomEvent('pdfviewer:ask-pyri', {
            detail: {
                selectedText,
                pageText,
                pageNum: this.currentPage,
                bookId: this.readingInterface.bookId
            }
        }));

        this.readingInterface.uiManager.hideSelectionToolbar();
        log.info(`Ask Pyri dispatched with selection: "${selectedText.substring(0, 50)}..."`);
    }

    // ─── Search ───────────────────────────────────────────────────────

    async searchText(query) {
        if (!query || !query.trim()) {
            if (this.viewer) {
                this.viewer.textSearch.cancelTextSearch();
            }
            return [];
        }

        // Use Syncfusion's built-in search (highlights results visually)
        if (this.viewer) {
            this.viewer.textSearch.searchText(query.trim(), false); // false = case-insensitive
        }

        // Return empty array for backward compatibility
        // (Syncfusion handles visual highlighting internally)
        return [];
    }

    searchNext() {
        if (this.viewer) this.viewer.textSearch.searchNext();
    }

    searchPrevious() {
        if (this.viewer) this.viewer.textSearch.searchPrevious();
    }

    clearSearch() {
        if (this.viewer) this.viewer.textSearch.cancelTextSearch();
    }

    // ─── Text View (OCR Fallback) ─────────────────────────────────────

    async _checkTextViewStatus() {
        try {
            const token = this._getAuthToken();
            const resp = await fetch(
                `/api/reading-interface---?action=get_pdf_html&book_id=${this.readingInterface.bookId}`,
                { headers: { 'Authorization': `Bearer ${token}` } }
            );
            const raw = await resp.json();
            const data = raw.data || raw;

            const textViewBtn = document.querySelector('.pdf-view-toggle [data-view="text"]');
            if (!textViewBtn) return;

            if (data.status === 'complete') {
                textViewBtn.disabled = false;
                textViewBtn.title = 'Switch to Text View';
                textViewBtn.classList.remove('pulsing');
                this._textViewPages = data.pages;
            } else if (data.status === 'processing') {
                const pagesDone = data.pages_done || 0;
                textViewBtn.title = `Converting: ${pagesDone} pages done`;

                if (data.pages && data.pages.length > 0) {
                    textViewBtn.disabled = false;
                    textViewBtn.classList.add('pulsing');
                    this._textViewPages = data.pages;

                    if (this._isTextView) {
                        this._updateTextViewPages(data.pages);
                    }
                }

                this._textViewPollTimer = setTimeout(() => this._checkTextViewStatus(), 5000);
            } else if (data.status === 'not_available' || !data.status) {
                const toggle = document.querySelector('.pdf-view-toggle');
                if (toggle) toggle.style.display = 'none';
            }
        } catch (err) {
            log.warn('Failed to check Text View status:', err.message);
        }
    }

    async _switchToTextView() {
        if (!this._textViewPages || this._textViewPages.length === 0) {
            log.warn('No Text View pages available');
            return;
        }

        const bookContent = document.getElementById('book-content');
        if (!bookContent) return;

        // Hide PDF viewer wrapper
        const pdfWrapper = bookContent.querySelector('.pdf-viewer-wrapper');
        if (pdfWrapper) pdfWrapper.style.display = 'none';

        // Hide PDF-specific header controls
        const pdfControls = document.getElementById('pdf-header-controls');
        if (pdfControls) pdfControls.style.display = 'none';

        // Create or show text view container
        let textView = bookContent.querySelector('.pdf-text-view');
        if (!textView) {
            textView = document.createElement('div');
            textView.className = 'pdf-text-view';
            bookContent.appendChild(textView);
        }

        await this._renderTextViewPages(textView, this._textViewPages);

        textView.style.display = 'block';

        // Update toggle buttons
        document.querySelector('.pdf-view-toggle [data-view="original"]')?.classList.remove('active');
        document.querySelector('.pdf-view-toggle [data-view="text"]')?.classList.add('active');

        this._isTextView = true;

        // Scroll to top
        const scrollContainer = this._getScrollContainer();
        if (scrollContainer) scrollContainer.scrollTop = 0;

        this._loadOcrToc();
    }

    async _renderTextViewPages(container, pages) {
        const textViewBtn = document.querySelector('.pdf-view-toggle [data-view="text"]');
        const isProcessing = textViewBtn && textViewBtn.classList.contains('pulsing');

        let html = '';
        if (isProcessing) {
            html += '<div class="pdf-text-view-banner">Conversion in progress — new pages will appear automatically.</div>';
        }

        for (const page of pages) {
            const pageNum = page.page_number;
            const htmlPath = page.html_content_path;
            let content = '';

            if (htmlPath) {
                try {
                    const resp = await fetch(htmlPath);
                    if (resp.ok) {
                        content = await resp.text();
                    }
                } catch (e) {
                    log.warn(`Failed to load HTML for page ${pageNum}:`, e.message);
                }
            }

            if (!content) {
                content = page.content_text || '';
            }

            const correctionBadge = page.correction_method
                ? ` <span class="badge bg-info-subtle text-info-emphasis" style="font-size:0.6rem">AI-corrected</span>`
                : '';

            html += `<section class="pdf-text-page" data-page="${pageNum}">
                <div class="pdf-text-page-header">Page ${pageNum}${correctionBadge}</div>
                <div class="pdf-text-page-content">${content}</div>
            </section>`;
        }
        container.innerHTML = html;
    }

    _updateTextViewPages(pages) {
        const bookContent = document.getElementById('book-content');
        if (!bookContent) return;
        const textView = bookContent.querySelector('.pdf-text-view');
        if (!textView) return;
        this._renderTextViewPages(textView, pages);
    }

    async _loadOcrToc() {
        try {
            const token = this._getAuthToken();
            const resp = await fetch(
                `/api/reading-interface---?action=get_table_of_contents&book_id=${this.readingInterface.bookId}`,
                { headers: { 'Authorization': `Bearer ${token}` } }
            );
            const raw = await resp.json();
            const data = raw.data || raw;

            const chapters = (data && data.chapters) ? data.chapters : [];
            if (!chapters.length) return;

            const hasPageToc = chapters.some(ch => ch.page !== undefined);
            if (!hasPageToc) return;

            const tocContainer = document.getElementById('toc-container');
            if (!tocContainer) return;

            let tocHtml = '';
            for (const entry of chapters) {
                const level = entry.level || 1;
                const indent = (level - 1) * 16;
                const pageNum = entry.page || '';
                const title = entry.title || entry.number || '';
                tocHtml += `<div class="toc-item" style="padding-left:${indent}px;cursor:pointer;" data-toc-page="${pageNum}">`;
                tocHtml += `<span class="toc-title">${title}</span>`;
                if (pageNum) tocHtml += ` <span class="toc-page" style="color:#999;font-size:0.85em;">p.${pageNum}</span>`;
                tocHtml += '</div>';
            }
            tocContainer.innerHTML = tocHtml;

            tocContainer.querySelectorAll('[data-toc-page]').forEach(item => {
                item.addEventListener('click', () => {
                    const page = item.dataset.tocPage;
                    if (!page) return;
                    const section = document.querySelector(`.pdf-text-view section[data-page="${page}"]`);
                    if (section) section.scrollIntoView({ behavior: 'smooth', block: 'start' });
                });
            });
        } catch (err) {
            log.warn('Failed to load OCR TOC:', err.message);
        }
    }

    _switchToOriginalView() {
        const bookContent = document.getElementById('book-content');
        if (!bookContent) return;

        // Show PDF viewer wrapper
        const pdfWrapper = bookContent.querySelector('.pdf-viewer-wrapper');
        if (pdfWrapper) pdfWrapper.style.display = '';

        // Show PDF-specific header controls
        const pdfControls = document.getElementById('pdf-header-controls');
        if (pdfControls) pdfControls.style.display = '';

        // Hide text view
        const textView = bookContent.querySelector('.pdf-text-view');
        if (textView) textView.style.display = 'none';

        // Update toggle buttons
        document.querySelector('.pdf-view-toggle [data-view="original"]')?.classList.add('active');
        document.querySelector('.pdf-view-toggle [data-view="text"]')?.classList.remove('active');

        this._isTextView = false;

        // Restore original TOC
        if (this.readingInterface.tocManager) {
            this.readingInterface.tocManager.loadTableOfContents();
        }
    }

    // ─── Helpers ─────────────────────────────────────────────────────

    _getPagesContainer() {
        return document.getElementById('pdf-viewer-container');
    }

    _getScrollContainer() {
        return document.querySelector('.center-pane') || document.getElementById('book-content');
    }

    _escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    _showError(error) {
        const bookContent = document.getElementById('book-content');
        if (!bookContent) return;

        bookContent.innerHTML = `
            <div class="d-flex flex-column align-items-center justify-content-center py-5 text-center">
                <i class="ti ti-file-alert" style="font-size: 3rem; color: var(--bs-danger);"></i>
                <h5 class="mt-3">Failed to load PDF</h5>
                <p class="text-muted">${this._escapeHtml(error.message || 'An unknown error occurred.')}</p>
                <button class="btn btn-outline-primary btn-sm mt-2" onclick="location.reload()">
                    Retry
                </button>
            </div>
        `;
    }

    // ─── Cleanup ─────────────────────────────────────────────────────

    destroy() {
        log.info('Destroying PDF viewer');

        // Clear Text View poll timer
        if (this._textViewPollTimer) {
            clearTimeout(this._textViewPollTimer);
            this._textViewPollTimer = null;
        }

        // Remove keyboard listener
        document.removeEventListener('keydown', this._boundHandleKeyboard);

        // Remove mousedown listener
        if (this._boundMouseDown) {
            document.removeEventListener('mousedown', this._boundMouseDown);
            this._boundMouseDown = null;
        }

        // Clear current highlight reference
        this._currentPdfHighlight = null;

        // Remove injected PDF header controls
        const pdfHeaderControls = document.getElementById('pdf-header-controls');
        if (pdfHeaderControls && pdfHeaderControls.parentNode) {
            pdfHeaderControls.parentNode.removeChild(pdfHeaderControls);
        }

        // Restore EPUB text style controls visibility
        const dropdown = document.getElementById('dropdownMenuButton');
        if (dropdown) {
            const dropdownMenu = dropdown.nextElementSibling;
            if (dropdownMenu && dropdownMenu.classList.contains('dropdown-menu')) {
                const textStylesLabel = Array.from(dropdownMenu.querySelectorAll('.small'))
                    .find(el => el.textContent.trim() === 'Text styles');
                if (textStylesLabel) {
                    textStylesLabel.style.display = '';
                    const textStyleCard = textStylesLabel.nextElementSibling;
                    if (textStyleCard && textStyleCard.classList.contains('text-style-card')) {
                        textStyleCard.style.display = '';
                    }
                }
            }
        }

        // Clear progress save timeout
        if (this._progressSaveTimeout) {
            clearTimeout(this._progressSaveTimeout);
            this._progressSaveTimeout = null;
        }

        // Destroy Syncfusion viewer
        if (this.viewer) {
            try {
                this.viewer.destroy();
            } catch (err) {
                log.warn('Error destroying Syncfusion viewer:', err);
            }
            this.viewer = null;
        }

        // Clear state
        this.highlights = [];
        this.highlightsByPage.clear();
        this._annotationMap.clear();
        this.totalPages = 0;
        this.currentPage = 1;

        // Clear DOM
        const bookContent = document.getElementById('book-content');
        if (bookContent) {
            bookContent.classList.remove('pdf-viewer-mode');
            bookContent.innerHTML = '';
        }
    }
}
