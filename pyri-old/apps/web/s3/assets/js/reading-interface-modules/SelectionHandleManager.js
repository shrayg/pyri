/**
 * SelectionHandleManager
 * Manages draggable highlight handles for adjusting selection boundaries.
 */

export class SelectionHandleManager {
    constructor(readingInterface) {
        this.readingInterface = readingInterface;
        this.notesManager = readingInterface.notesManager;
        this.uiManager = readingInterface.uiManager;

        this.handleLayer = null;
        this.startHandle = null;
        this.endHandle = null;

        this.activeHighlightId = null;
        this.activeNoteData = null;
        this.isDragging = false;
        this.activeHandle = null;
        this.isSticky = false;

        this.dragState = null;
        this.pendingPoint = null;
        this.rafId = null;

        this.wordBoundaryCache = new Map();

        this.boundHandlers = new Map();
    }

    init() {
        this.createHandles();
        this.attachEvents();
    }

    createHandles() {
        this.handleLayer = document.createElement('div');
        this.handleLayer.id = 'pyri-highlight-handle-layer';
        this.handleLayer.className = 'pyri-highlight-handle-layer';
        document.body.appendChild(this.handleLayer);

        this.startHandle = this.createHandle('start');
        this.endHandle = this.createHandle('end');

        this.handleLayer.appendChild(this.startHandle);
        this.handleLayer.appendChild(this.endHandle);

        this.hideHandles();
    }

    createHandle(type) {
        const handle = document.createElement('div');
        handle.className = `pyri-highlight-handle pyri-highlight-handle--${type}`;
        handle.setAttribute('role', 'slider');
        handle.setAttribute('tabindex', '0');
        handle.setAttribute('aria-label', type === 'start' ? 'Adjust selection start' : 'Adjust selection end');

        const inner = document.createElement('span');
        inner.className = 'pyri-highlight-handle__inner';
        handle.appendChild(inner);

        handle.addEventListener('mousedown', (event) => {
            this.onDragStart(event, type);
        });
        handle.addEventListener('keydown', (event) => {
            this.onHandleKeyDown(event, type);
        });

        return handle;
    }

    attachEvents() {
        const onMouseOver = (event) => {
            if (this.isDragging) return;
            const highlight = event.target.closest('[data-highlight-id]');
            if (!highlight || !this.isHighlightElement(highlight)) return;
            const highlightId = highlight.dataset.highlightId;
            if (!highlightId) return;
            this.showForHighlight(parseInt(highlightId, 10), { sticky: false });
        };

        const onMouseOut = (event) => {
            if (this.isDragging) return;
            const relatedTarget = event.relatedTarget;
            if (this.isHandleElement(relatedTarget)) {
                return;
            }
            const highlight = event.target.closest('[data-highlight-id]');
            if (!highlight || !this.isHighlightElement(highlight)) return;
            if (!this.isSticky) {
                this.hideHandles();
            }
        };

        const onDocumentClick = (event) => {
            if (this.isDragging) return;
            if (this.isHandleElement(event.target)) return;
            const highlight = event.target.closest('[data-highlight-id]');
            if (highlight && this.isHighlightElement(highlight)) return;
            this.hideHandles();
        };

        const onScrollOrResize = () => {
            if (!this.activeHighlightId) return;
            this.positionHandlesForHighlight(this.activeHighlightId);
        };

        document.addEventListener('mouseover', onMouseOver);
        document.addEventListener('mouseout', onMouseOut);
        document.addEventListener('click', onDocumentClick);
        window.addEventListener('resize', onScrollOrResize);

        const scrollContainer = this.readingInterface.getScrollContainer();
        if (scrollContainer && scrollContainer !== document.documentElement) {
            scrollContainer.addEventListener('scroll', onScrollOrResize);
        } else {
            window.addEventListener('scroll', onScrollOrResize);
        }

        this.boundHandlers.set('mouseover', onMouseOver);
        this.boundHandlers.set('mouseout', onMouseOut);
        this.boundHandlers.set('click', onDocumentClick);
        this.boundHandlers.set('resize', onScrollOrResize);
        this.boundHandlers.set('scroll', onScrollOrResize);

        const onMouseMove = (event) => this.onDragMove(event);
        const onMouseUp = (event) => this.onDragEnd(event);
        document.addEventListener('mousemove', onMouseMove);
        document.addEventListener('mouseup', onMouseUp);
        this.boundHandlers.set('mousemove', onMouseMove);
        this.boundHandlers.set('mouseup', onMouseUp);
    }

    isHighlightElement(element) {
        if (!element) return false;
        return element.classList.contains('highlight-yellow') ||
            element.classList.contains('highlight-green') ||
            element.classList.contains('highlight-blue') ||
            element.classList.contains('highlight-purple');
    }

    isHandleElement(element) {
        if (!element) return false;
        return element.classList?.contains('pyri-highlight-handle') ||
            element.closest?.('.pyri-highlight-handle');
    }

    showForHighlight(highlightId, { sticky = false } = {}) {
        if (!highlightId) return;
        const noteData = this.findNoteData(highlightId);
        if (!noteData) return;

        this.activeHighlightId = highlightId;
        this.activeNoteData = noteData;
        this.isSticky = sticky;

        this.applyHandleColor(noteData);
        this.positionHandlesForHighlight(highlightId);
        this.startHandle.classList.add('pyri-highlight-handle--visible');
        this.endHandle.classList.add('pyri-highlight-handle--visible');
    }

    hideHandles() {
        this.activeHighlightId = null;
        this.activeNoteData = null;
        this.isSticky = false;
        this.startHandle.classList.remove('pyri-highlight-handle--visible');
        this.endHandle.classList.remove('pyri-highlight-handle--visible');
    }

    applyHandleColor(noteData) {
        const color = noteData.highlight_color || 'yellow';
        const colorClass = `pyri-highlight-handle--${color}`;
        const classesToRemove = ['yellow', 'green', 'blue', 'purple'].map(c => `pyri-highlight-handle--${c}`);

        [this.startHandle, this.endHandle].forEach(handle => {
            handle.classList.remove(...classesToRemove);
            handle.classList.add(colorClass);
        });
    }

    positionHandlesForHighlight(highlightId) {
        const range = this.getHighlightRange(highlightId);
        if (!range) {
            this.hideHandles();
            return;
        }

        const rects = range.getClientRects();
        if (!rects.length) {
            this.hideHandles();
            return;
        }

        const firstRect = rects[0];
        const lastRect = rects[rects.length - 1];

        this.positionHandle(this.startHandle, firstRect.left, firstRect.top, firstRect.height);
        this.positionHandle(this.endHandle, lastRect.right, lastRect.top, lastRect.height);
    }

    positionHandle(handle, left, top, height) {
        handle.style.left = `${left - 2}px`;
        handle.style.top = `${top}px`;
        handle.style.height = `${height}px`;
    }

    getHighlightRange(highlightId) {
        const highlightElements = document.querySelectorAll(`[data-highlight-id="${highlightId}"]`);
        if (!highlightElements.length) return null;

        const first = highlightElements[0];
        const last = highlightElements[highlightElements.length - 1];
        const startNode = this.getFirstTextNode(first);
        const endNode = this.getLastTextNode(last);
        if (!startNode || !endNode) return null;

        const range = document.createRange();
        range.setStart(startNode, 0);
        range.setEnd(endNode, endNode.textContent.length);
        return range;
    }

    getFirstTextNode(element) {
        if (!element) return null;
        const walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT, null, false);
        return walker.nextNode();
    }

    getLastTextNode(element) {
        if (!element) return null;
        const walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT, null, false);
        let node = null;
        let last = null;
        while ((node = walker.nextNode())) {
            last = node;
        }
        return last;
    }

    onDragStart(event, handleType) {
        event.preventDefault();
        event.stopPropagation();
        if (!this.activeHighlightId || !this.activeNoteData) return;

        const highlightElement = document.querySelector(`[data-highlight-id="${this.activeHighlightId}"]`);
        if (!highlightElement) return;

        const chapterContainer = highlightElement.closest('.chapter-container');
        if (!chapterContainer) return;

        this.isDragging = true;
        this.activeHandle = handleType;
        this.isSticky = true;

        this.startHandle.classList.add('pyri-highlight-handle--dragging');
        this.endHandle.classList.add('pyri-highlight-handle--dragging');

        const paragraphElement = highlightElement.closest('p, li, blockquote, h1, h2, h3, h4, h5, h6') || chapterContainer;
        const paragraphBounds = this.notesManager.getParagraphBounds(paragraphElement, chapterContainer);

        this.dragState = {
            highlightId: this.activeHighlightId,
            noteData: { ...this.activeNoteData },
            chapterContainer,
            chapterNumber: this.activeNoteData.chapter_number,
            originalStart: this.activeNoteData.character_start,
            originalEnd: this.activeNoteData.character_end,
            previewStart: this.activeNoteData.character_start,
            previewEnd: this.activeNoteData.character_end,
            paragraphBounds,
            chapterText: chapterContainer.textContent || ''
        };
    }

    onDragMove(event) {
        if (!this.isDragging || !this.dragState) return;
        this.pendingPoint = { x: event.clientX, y: event.clientY };
        if (!this.rafId) {
            this.rafId = requestAnimationFrame(() => {
                this.rafId = null;
                this.processDragMove();
            });
        }
    }

    processDragMove() {
        if (!this.pendingPoint || !this.dragState) return;

        const { chapterContainer, paragraphBounds, chapterText } = this.dragState;
        const previousPointerEvents = this.handleLayer?.style.pointerEvents;
        const previousStartPointerEvents = this.startHandle?.style.pointerEvents;
        const previousEndPointerEvents = this.endHandle?.style.pointerEvents;
        if (this.handleLayer) {
            this.handleLayer.style.pointerEvents = 'none';
        }
        if (this.startHandle) {
            this.startHandle.style.pointerEvents = 'none';
        }
        if (this.endHandle) {
            this.endHandle.style.pointerEvents = 'none';
        }
        const range = this.getRangeFromPoint(this.pendingPoint);
        if (this.handleLayer) {
            this.handleLayer.style.pointerEvents = previousPointerEvents || 'none';
        }
        if (this.startHandle) {
            this.startHandle.style.pointerEvents = previousStartPointerEvents || '';
        }
        if (this.endHandle) {
            this.endHandle.style.pointerEvents = previousEndPointerEvents || '';
        }
        if (!range) return;

        if (!chapterContainer.contains(range.startContainer)) {
            return;
        }

        const { startPos } = this.notesManager.getSelectionCharacterPositions(range, chapterContainer);
        const snappedOffset = this.snapOffset(chapterText, startPos, this.activeHandle);
        const clampedOffset = this.clampToBounds(snappedOffset, paragraphBounds);
        const boundaries = this.getWordBoundaries(chapterText);

        let newStart = this.dragState.originalStart;
        let newEnd = this.dragState.originalEnd;

        if (this.activeHandle === 'start') {
            newStart = clampedOffset;
        } else {
            newEnd = clampedOffset;
        }

        ({ newStart, newEnd } = this.ensureMinimumSelection(newStart, newEnd, boundaries, paragraphBounds));

        this.dragState.previewStart = newStart;
        this.dragState.previewEnd = newEnd;

        this.notesManager.previewHighlightRange(
            this.dragState.highlightId,
            newStart,
            newEnd,
            chapterContainer,
            this.dragState.noteData
        );

        this.positionHandlesForHighlight(this.dragState.highlightId);
    }

    onDragEnd() {
        if (!this.isDragging || !this.dragState) return;
        this.isDragging = false;

        this.startHandle.classList.remove('pyri-highlight-handle--dragging');
        this.endHandle.classList.remove('pyri-highlight-handle--dragging');

        const { previewStart, previewEnd, originalStart, originalEnd } = this.dragState;
        const hasChanged = previewStart !== originalStart || previewEnd !== originalEnd;

        if (hasChanged) {
            this.commitHighlightUpdate();
        }

        this.dragState = null;
        this.activeHandle = null;
    }

    commitHighlightUpdate() {
        const { highlightId, noteData, chapterContainer, previewStart, previewEnd } = this.dragState;
        const overlaps = this.findOverlaps(highlightId, previewStart, previewEnd, noteData.chapter_number);

        if (overlaps.length > 0) {
            const originals = overlaps.map(note => ({ ...note }));
            const originalCurrent = { ...noteData };
            const mergedStart = Math.min(previewStart, ...overlaps.map(note => note.character_start));
            const mergedEnd = Math.max(previewEnd, ...overlaps.map(note => note.character_end));

            Promise.all(overlaps.map(note => this.notesManager.deleteHighlight(note.highlight_id)))
                .then(() => this.notesManager.updateHighlightBoundaries(noteData, mergedStart, mergedEnd, chapterContainer))
                .then(() => {
                    this.showMergeUndoToast(noteData, [originalCurrent, ...originals], chapterContainer);
                    this.positionHandlesForHighlight(noteData.highlight_id);
                })
                .catch(async error => {
                    log.error('Error merging highlights:', error);
                    this.notesManager.previewHighlightRange(
                        noteData.highlight_id,
                        originalCurrent.character_start,
                        originalCurrent.character_end,
                        chapterContainer,
                        originalCurrent
                    );
                    for (const note of originals) {
                        await this.notesManager.createHighlightFromData(note, chapterContainer);
                    }
                });
        } else {
            this.notesManager.updateHighlightBoundaries(noteData, previewStart, previewEnd, chapterContainer)
                .then(() => this.positionHandlesForHighlight(noteData.highlight_id))
                .catch(error => {
                    log.error('Error updating highlight boundaries:', error);
                    this.notesManager.previewHighlightRange(
                        noteData.highlight_id,
                        this.dragState.originalStart,
                        this.dragState.originalEnd,
                        chapterContainer,
                        noteData
                    );
                });
        }
    }

    showMergeUndoToast(mergedNoteData, originals, chapterContainer) {
        const toastContainer = this.ensureToastContainer();
        const toastId = `reading-toast-${Date.now()}`;

        const toastHtml = `
            <div class="toast bg-info text-white" id="${toastId}" role="alert">
                <div class="toast-body d-flex align-items-center">
                    <i class="bi bi-info-circle me-2"></i>
                    <span>Highlights merged</span>
                    <button class="btn btn-sm btn-light ms-3">Undo</button>
                </div>
            </div>
        `;

        toastContainer.insertAdjacentHTML('afterbegin', toastHtml);
        const toastElement = document.getElementById(toastId);
        const undoButton = toastElement.querySelector('button');

        const toast = new bootstrap.Toast(toastElement, { autohide: true, delay: 5000 });
        toast.show();

        undoButton.addEventListener('click', async () => {
            toast.hide();
            await this.notesManager.deleteHighlight(mergedNoteData.highlight_id);
            for (const note of originals) {
                await this.notesManager.createHighlightFromData(note, chapterContainer);
            }
        });

        toastElement.addEventListener('hidden.bs.toast', () => toastElement.remove());
    }

    ensureToastContainer() {
        let toastContainer = document.getElementById('reading-toast-container');
        if (!toastContainer) {
            toastContainer = document.createElement('div');
            toastContainer.id = 'reading-toast-container';
            toastContainer.className = 'position-fixed top-0 end-0 p-3';
            toastContainer.style.zIndex = '1055';
            document.body.appendChild(toastContainer);
        }
        return toastContainer;
    }

    findOverlaps(currentHighlightId, startPos, endPos, chapterNumber) {
        return this.notesManager.notes.filter(note => {
            if (!note.highlight_id || note.highlight_id === currentHighlightId) return false;
            if (note.chapter_number !== chapterNumber) return false;
            if (note.character_start == null || note.character_end == null) return false;
            return note.character_start < endPos && note.character_end > startPos;
        });
    }

    findNoteData(highlightId) {
        return this.notesManager.notes.find(note => note.highlight_id == highlightId);
    }

    getRangeFromPoint(point) {
        let range = null;
        if (document.caretRangeFromPoint) {
            range = document.caretRangeFromPoint(point.x, point.y);
        }
        if (document.caretPositionFromPoint) {
            const position = document.caretPositionFromPoint(point.x, point.y);
            if (position) {
                if (!range || range.startContainer.nodeType !== Node.TEXT_NODE) {
                    range = document.createRange();
                    range.setStart(position.offsetNode, position.offset);
                    range.setEnd(position.offsetNode, position.offset);
                }
            } else if (!range) {
                return null;
            }
        }
        return range;
    }

    snapOffset(text, offset, direction) {
        if (!text) return offset;
        const boundaries = this.getWordBoundaries(text);
        if (direction === 'start') {
            for (let i = boundaries.length - 1; i >= 0; i--) {
                if (boundaries[i].start <= offset) {
                    return boundaries[i].start;
                }
            }
            return 0;
        }
        for (const boundary of boundaries) {
            if (boundary.end >= offset) {
                return this.extendBoundaryEnd(text, boundary.end);
            }
        }
        return text.length;
    }

    getWordBoundaries(text) {
        const cached = this.wordBoundaryCache.get(text);
        if (cached) return cached;

        let boundaries = [];
        if (typeof Intl !== 'undefined' && Intl.Segmenter) {
            const segmenter = new Intl.Segmenter('en', { granularity: 'word' });
            boundaries = [...segmenter.segment(text)]
                .filter(segment => segment.isWordLike)
                .map(segment => ({
                    start: segment.index,
                    end: segment.index + segment.segment.length
                }));
        } else {
            const regex = /[\w]+(?:['-][\w]+)*/g;
            let match;
            while ((match = regex.exec(text)) !== null) {
                boundaries.push({ start: match.index, end: match.index + match[0].length });
            }
        }

        this.wordBoundaryCache.set(text, boundaries);
        return boundaries;
    }

    extendBoundaryEnd(text, endOffset) {
        let offset = endOffset;
        while (offset < text.length && /[)\]}",.!?;:’”]/.test(text[offset])) {
            offset += 1;
        }
        return offset;
    }

    clampToBounds(offset, bounds) {
        if (!bounds) return offset;
        return Math.min(Math.max(offset, bounds.startPos), bounds.endPos);
    }

    ensureMinimumSelection(startPos, endPos, boundaries, bounds) {
        const safeBounds = bounds || { startPos: 0, endPos: Number.MAX_SAFE_INTEGER };
        let newStart = startPos;
        let newEnd = endPos;
        if (newEnd <= newStart) {
            if (this.activeHandle === 'start') {
                const prevStart = this.getPreviousBoundaryStart(boundaries, newEnd);
                newStart = Math.max(safeBounds.startPos, prevStart);
                if (newStart >= newEnd) {
                    newStart = Math.max(safeBounds.startPos, newEnd - 1);
                }
            } else {
                const nextEnd = this.getNextBoundaryEnd(boundaries, newStart);
                newEnd = Math.min(safeBounds.endPos, nextEnd);
                if (newEnd <= newStart) {
                    newEnd = Math.min(safeBounds.endPos, newStart + 1);
                }
            }
        }
        return { newStart, newEnd };
    }

    getPreviousBoundaryStart(boundaries, offset) {
        for (let i = boundaries.length - 1; i >= 0; i--) {
            if (boundaries[i].start < offset) {
                return boundaries[i].start;
            }
        }
        return 0;
    }

    getNextBoundaryEnd(boundaries, offset) {
        for (const boundary of boundaries) {
            if (boundary.end > offset) {
                return boundary.end;
            }
        }
        return boundaries.length ? boundaries[boundaries.length - 1].end : offset;
    }

    getPreviousBoundaryEnd(boundaries, offset) {
        for (let i = boundaries.length - 1; i >= 0; i--) {
            if (boundaries[i].end < offset) {
                return boundaries[i].end;
            }
        }
        return 0;
    }

    getNextBoundaryStart(boundaries, offset) {
        for (const boundary of boundaries) {
            if (boundary.start > offset) {
                return boundary.start;
            }
        }
        return boundaries.length ? boundaries[boundaries.length - 1].start : offset;
    }

    onHandleKeyDown(event, handleType) {
        if (!this.activeHighlightId) return;
        if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
        event.preventDefault();
        this.isSticky = true;

        const noteData = this.findNoteData(this.activeHighlightId);
        if (!noteData) return;

        const highlightElement = document.querySelector(`[data-highlight-id="${this.activeHighlightId}"]`);
        if (!highlightElement) return;

        const chapterContainer = highlightElement.closest('.chapter-container');
        if (!chapterContainer) return;

        const paragraphElement = highlightElement.closest('p, li, blockquote, h1, h2, h3, h4, h5, h6') || chapterContainer;
        const paragraphBounds = this.notesManager.getParagraphBounds(paragraphElement, chapterContainer);
        const chapterText = chapterContainer.textContent || '';
        const boundaries = this.getWordBoundaries(chapterText);

        let newStart = noteData.character_start;
        let newEnd = noteData.character_end;

        const moveForward = event.key === 'ArrowRight';
        if (handleType === 'start') {
            newStart = moveForward
                ? this.getNextBoundaryStart(boundaries, newStart)
                : this.getPreviousBoundaryStart(boundaries, newStart);
        } else {
            newEnd = moveForward
                ? this.getNextBoundaryEnd(boundaries, newEnd)
                : this.getPreviousBoundaryEnd(boundaries, newEnd);
        }

        newStart = this.clampToBounds(newStart, paragraphBounds);
        newEnd = this.clampToBounds(newEnd, paragraphBounds);
        ({ newStart, newEnd } = this.ensureMinimumSelection(newStart, newEnd, boundaries, paragraphBounds));

        this.notesManager.previewHighlightRange(noteData.highlight_id, newStart, newEnd, chapterContainer, noteData);
        this.notesManager.updateHighlightBoundaries(noteData, newStart, newEnd, chapterContainer)
            .then(() => this.positionHandlesForHighlight(noteData.highlight_id))
            .catch(error => log.error('Error updating highlight via keyboard:', error));
    }
}
