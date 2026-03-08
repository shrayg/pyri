/**
 * ChapterManager - Handles chapter loading, navigation, and infinite scroll
 */
export class ChapterManager {
    constructor(readingInterface, readingApi) {
        this.readingInterface = readingInterface;
        this.readingApi = readingApi;
        this.loadedChapters = new Set();
        this.isLoading = false;
        this.totalChapters = 0;
        this.chaptersInView = [];
        this.scrollThreshold = 1000;
        this.lastScrollCheck = 0;
        this.infiniteScrollReady = false;
        this.loadingChapters = new Set(); // Track chapters currently being loaded
        this.chapterLoadQueue = []; // Queue for chapter load requests
        this.currentFetchController = null; // AbortController for current API request
        this.loadingTimeoutId = null; // Track loading timeout to cancel overlapping ones
    }

    async ensureChapterLoaded(chapterNumber) {
        if (this.loadedChapters.has(chapterNumber) || this.isLoading) {
            return;
        }
        
        await this.loadChapter(chapterNumber);
    }

    // Modified loadChapter method to support infinite scroll (copied from original)
    async loadChapterWithInfiniteScroll(chapterNumber, anchorId = null) {
        
        // CRITICAL: Allow switching to different chapters, but prevent duplicate requests to same chapter
        if (this.isLoading && this.currentLoadingChapter === chapterNumber) {
            return;
        }
        
        // If switching to different chapter, that's allowed and we'll cancel the previous request
        
        // CRITICAL: Cancel any existing loading timeout to prevent overlapping timeouts
        if (this.loadingTimeoutId) {
            clearTimeout(this.loadingTimeoutId);
            this.loadingTimeoutId = null;
        }
        
        this.currentLoadingChapter = chapterNumber;
        
        // Clear existing infinite scroll state
        this.loadedChapters.clear();
        this.loadedChapters.add(chapterNumber);
        
        // Set loading flag to block all scroll events
        this.isLoading = true;
        
        // Store the bound function reference if not already stored
        if (!this.boundHandleInfiniteScroll) {
            this.boundHandleInfiniteScroll = this.handleInfiniteScroll.bind(this);
        }
        
        // Load the chapter exactly like the original - clear all content and load single chapter
        await this.loadSingleChapterWithClear(chapterNumber, anchorId);
        
        // Clear loading flag and re-add scroll event listener after a delay
        this.loadingTimeoutId = setTimeout(() => {
            this.isLoading = false;
            this.currentLoadingChapter = null;
            this.loadingTimeoutId = null;
            this.infiniteScrollReady = true; // Enable infinite scroll after initial load
            
            // Scroll listener is already properly managed by EventManager - no need to re-add
        }, 800); // Reduced timeout for faster chapter switching
        
        return Promise.resolve();
    }

    // Unified chapter loading method with configurable behavior
    async loadChapterContent(chapterNumber, options = {}) {
        const {
            anchorId = null,
            clearContent = false,
            useAbortController = false,
            debugLogging = false
        } = options;

        const bookContent = document.getElementById('book-content');
        let loadingIndicator = null;
        
        try {
            if (debugLogging) {
            }
            
            // Handle abort controller for clearing content scenarios
            if (useAbortController) {
                if (this.currentFetchController) {
                    this.currentFetchController.abort();
                }
                this.currentFetchController = new AbortController();
            }
            
            // Show appropriate loading indicator
            if (clearContent) {
                // Replace entire content with loading spinner
                bookContent.innerHTML = `
                    <div class="text-center py-5">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <p class="mt-2 text-muted">Loading chapter ${chapterNumber}...</p>
                    </div>
                `;
            } else {
                // Append loading indicator for infinite scroll
                loadingIndicator = document.createElement('div');
                loadingIndicator.className = 'chapter-loading-indicator';
                loadingIndicator.innerHTML = `
                    <div class="text-center p-4">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Loading chapter...</span>
                        </div>
                        <p class="mt-2 text-muted">Loading chapter ${chapterNumber}...</p>
                    </div>
                `;
                bookContent.appendChild(loadingIndicator);
            }
            
            // Fetch chapter content
            
            // Use ReadingApi client to get chapter content
            const data = await this.readingApi.readingInterfaceGet('get_chapter_content', this.readingInterface.bookId, {
                chapter: chapterNumber
            });
            
            if (!data.success) {
                throw new Error(data.message || 'Failed to load chapter');
            }

            
            // Process chapter content
            const chapter = data.data;
            const contentHtml = chapter.content_type === 'html' ? chapter.content : this.escapeHtml(chapter.content);
            
            // Update current chapter reference
            this.readingInterface.currentChapter = chapterNumber;
            
            // Handle content insertion based on mode
            // CONSISTENCY FIX: Use the same DOM creation method for both initial load and infinite scroll
            const chapterContainer = document.createElement('div');
            chapterContainer.className = 'chapter-container';
            chapterContainer.id = `chapter-${chapterNumber}`;
            chapterContainer.dataset.chapterNumber = chapterNumber;
            chapterContainer.innerHTML = contentHtml;
            
            if (clearContent) {
                // Replace entire content (single chapter mode)
                bookContent.innerHTML = ''; // Clear first
                bookContent.appendChild(chapterContainer);
            } else {
                // Remove loading indicator and insert chapter in order (infinite scroll mode)
                if (loadingIndicator) loadingIndicator.remove();
                
                this.insertChapterInOrder(chapterContainer, chapterNumber, options.scrollPositionData);
            }
            
            // Track loaded chapter
            this.loadedChapters.add(chapterNumber);
            
            // Apply post-load operations
            this.readingInterface.uiManager.applyContentStyles();
            
            if (this.readingInterface.progressTracker) {
                this.readingInterface.progressTracker.onChapterLoaded(chapterNumber);
            }
            
            await this.readingInterface.notesManager.restoreHighlightsForChapter(chapterNumber);

            // Handle anchor scrolling
            if (anchorId) {
                setTimeout(() => {
                    this.readingInterface.scrollToAnchor(anchorId);
                }, 100);
            }

            // Check if content height is less than window height and auto-preload next chapter
            // This applies to both single chapter and infinite scroll modes
            setTimeout(() => {
                this.checkAndPreloadIfContentTooShort();
            }, 200);

        } catch (error) {
            // Handle specific error types
            if (error.name === 'AbortError') {
                return; // Don't show error UI for canceled requests
            }
            
            // API client will automatically handle session expiration errors
            
            log.error('Error loading chapter:', error);
            
            // Clean up loading indicators
            if (loadingIndicator && loadingIndicator.parentNode) {
                loadingIndicator.remove();
            }
            
            // Show appropriate error UI
            if (clearContent) {
                bookContent.innerHTML = `
                    <div class="text-center py-5">
                        <i class="ti ti-alert-triangle text-warning fs-1"></i>
                        <p class="text-muted">Error loading chapter</p>
                        <button class="btn btn-primary" onclick="window.readingInterface.chapterManager.loadSingleChapterWithClear(${chapterNumber})">
                            Try Again
                        </button>
                    </div>
                `;
            } else {
                this.showChapterError(chapterNumber, error.message);
            }
        }
    }

    // Legacy method for single chapter loading with content clearing
    async loadSingleChapterWithClear(chapterNumber, anchorId = null) {
        return this.loadChapterContent(chapterNumber, {
            anchorId,
            clearContent: true,
            useAbortController: true,
            debugLogging: true
        });
    }

    // Legacy method for infinite scroll chapter loading
    async loadChapter(chapterNumber, anchorId = null) {
        if (this.loadedChapters.has(chapterNumber) || this.isLoading) {
            return;
        }

        this.isLoading = true;
        
        try {
            await this.loadChapterContent(chapterNumber, {
                anchorId,
                clearContent: false,
                useAbortController: false,
                debugLogging: false
            });
        } finally {
            this.isLoading = false;
        }
    }

    // Helper method for HTML escaping
    escapeHtml(text) {
        const map = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        };
        return text.replace(/[&<>"']/g, m => map[m]);
    }

    insertChapterInOrder(chapterContainer, chapterNumber, scrollPositionData = null) {
        const bookContent = document.getElementById('book-content');
        const existingChapters = bookContent.querySelectorAll('.chapter-container');
        
        // Remove loading spinner on first chapter load
        if (existingChapters.length === 0) {
            // Clear any existing loading content
            const loadingSpinner = bookContent.querySelector('.spinner-border');
            if (loadingSpinner) {
                bookContent.innerHTML = '';
            }
            bookContent.appendChild(chapterContainer);
            return;
        }

        // Find correct insertion point
        let insertBefore = null;
        for (const existing of existingChapters) {
            const existingNumber = parseInt(existing.dataset.chapterNumber);
            if (existingNumber > chapterNumber) {
                insertBefore = existing;
                break;
            }
        }

        // For previous chapters, preserve scroll position during insertion to prevent jumping
        if (scrollPositionData && chapterNumber < parseInt(existingChapters[0].dataset.chapterNumber)) {
            // Store current scroll position
            const currentScrollTop = this.readingInterface.getScrollTop();

            // Insert the chapter
            if (insertBefore) {
                bookContent.insertBefore(chapterContainer, insertBefore);
            } else {
                bookContent.appendChild(chapterContainer);
            }

            // Immediately adjust scroll position to compensate for the new content height
            const scrollContainer = this.readingInterface.getScrollContainer();
            const newContentHeight = scrollContainer.scrollHeight;
            const heightAdded = newContentHeight - scrollPositionData.contentHeight;

            if (heightAdded > 0) {
                // Use instant scrolling without animation to prevent jarring jumps
                this.readingInterface.scrollToPosition(currentScrollTop + heightAdded, 'instant');
            }
        } else {
            // Normal insertion for next chapters or single chapters
            if (insertBefore) {
                bookContent.insertBefore(chapterContainer, insertBefore);
            } else {
                bookContent.appendChild(chapterContainer);
            }
        }
    }

    showChapterError(chapterNumber, errorMessage) {
        const bookContent = document.getElementById('book-content');
        const errorContainer = document.createElement('div');
        errorContainer.className = 'chapter-container chapter-error';
        errorContainer.dataset.chapterNumber = chapterNumber;
        errorContainer.innerHTML = `
            <div class="alert alert-danger text-center">
                <h5>Error Loading Chapter ${chapterNumber}</h5>
                <p>${errorMessage}</p>
                <button class="btn btn-primary" onclick="this.closest('.chapter-container').remove(); readingInterface.chapterManager.loadChapter(${chapterNumber})">
                    Try Again
                </button>
            </div>
        `;
        
        this.insertChapterInOrder(errorContainer, chapterNumber);
    }

    handleInfiniteScroll() {
        if (!this.infiniteScrollReady) return;

        const now = Date.now();
        if (now - this.lastScrollCheck < 50) return; // Reduced throttle for better responsiveness
        this.lastScrollCheck = now;

        const scrollTop = this.readingInterface.getScrollTop();
        const windowHeight = window.innerHeight;
        const scrollContainer = this.readingInterface.getScrollContainer();
        const documentHeight = scrollContainer.scrollHeight;

        // CRITICAL FIX: Use current chapter context instead of min/max loaded chapters
        // This handles cases where chapters are loaded out of sequence (e.g., [14, 2, 1])
        const currentChapter = this.readingInterface.currentChapter;

        // Load next chapter when near bottom
        if (documentHeight - scrollTop - windowHeight < this.scrollThreshold) {
            const nextChapter = currentChapter + 1;
            if (nextChapter <= this.totalChapters &&
                !this.loadedChapters.has(nextChapter) &&
                !this.loadingChapters.has(nextChapter)) {
                this.loadAdjacentChapter(nextChapter, 'next');
            }
        }

        // Load previous chapter when near top
        if (scrollTop < this.scrollThreshold) {
            const previousChapter = currentChapter - 1;
            if (previousChapter >= 1 &&
                !this.loadedChapters.has(previousChapter) &&
                !this.loadingChapters.has(previousChapter)) {
                this.loadAdjacentChapter(previousChapter, 'previous');
            }
        }
    }

    async loadAdjacentChapter(chapterNumberOrDirection, direction = null) {
        let chapterNumber;
        
        if (typeof chapterNumberOrDirection === 'number') {
            chapterNumber = chapterNumberOrDirection;
        } else {
            direction = chapterNumberOrDirection;
            const currentChapter = this.readingInterface.currentChapter;
            chapterNumber = direction === 'next' ? currentChapter + 1 : currentChapter - 1;
        }

        if (chapterNumber < 1 || chapterNumber > this.totalChapters) {
            return;
        }

        // Skip if already loaded or currently loading
        if (this.loadedChapters.has(chapterNumber) || this.loadingChapters.has(chapterNumber)) {
            return;
        }

        // Skip loading previous chapters during TOC navigation
        if (direction === 'previous' && this.isTocNavigating) {
            log.info(`Skipping previous chapter ${chapterNumber} load during TOC navigation`);
            return;
        }

        // Mark as loading to prevent duplicate loads
        this.loadingChapters.add(chapterNumber);

        // For previous chapters, store scroll position before loading
        let scrollPositionData = null;
        if (direction === 'previous') {
            const bookContent = document.getElementById('book-content');
            scrollPositionData = {
                scrollTop: this.readingInterface.getScrollTop(),
                contentHeight: this.readingInterface.getScrollContainer().scrollHeight
            };
        }

        // Show loading indicator
        if (direction) {
            this.showLoadingIndicator(direction);
        }

        try {
            // For adjacent chapters, pass scroll position data to prevent jumping
            if (direction === 'previous' && scrollPositionData) {
                await this.loadChapterContent(chapterNumber, {
                    anchorId: null,
                    clearContent: false,
                    useAbortController: false,
                    debugLogging: false,
                    scrollPositionData: scrollPositionData
                });
            } else {
                await this.loadChapter(chapterNumber);
            }
        } finally {
            this.loadingChapters.delete(chapterNumber);
            this.hideLoadingIndicator(direction);
        }
    }

    showLoadingIndicator(direction) {
        // Remove any existing loader for this direction to prevent duplicates
        this.hideLoadingIndicator(direction);
        
        const bookContent = document.getElementById('book-content');
        const loader = document.createElement('div');
        loader.className = `chapter-loader chapter-loader-${direction}`;
        loader.dataset.direction = direction;
        loader.innerHTML = `
            <div class="text-center p-4">
                <div class="spinner-border text-primary" role="status">
                    <span class="visually-hidden">Loading chapter...</span>
                </div>
                <p class="mt-2">Loading ${direction} chapter...</p>
            </div>
        `;

        if (direction === 'next') {
            bookContent.appendChild(loader);
        } else {
            bookContent.insertBefore(loader, bookContent.firstChild);
        }

        // Store direction-specific loader references
        if (!this.chapterLoaders) {
            this.chapterLoaders = {};
        }
        this.chapterLoaders[direction] = loader;
    }

    hideLoadingIndicator(direction = null) {
        if (!this.chapterLoaders) {
            this.chapterLoaders = {};
        }
        
        if (direction) {
            // Hide specific direction loader
            if (this.chapterLoaders[direction]) {
                this.chapterLoaders[direction].remove();
                delete this.chapterLoaders[direction];
            }
        } else {
            // Hide all loaders (backward compatibility)
            Object.values(this.chapterLoaders).forEach(loader => {
                if (loader && loader.parentNode) {
                    loader.remove();
                }
            });
            this.chapterLoaders = {};
            
            // Also handle legacy single loader
            if (this.chapterLoader) {
                this.chapterLoader.remove();
                this.chapterLoader = null;
            }
        }
    }

    async preloadAdjacentChapters() {
        const currentChapter = this.readingInterface.currentChapter;
        const promises = [];

        // Preload next chapter
        if (currentChapter < this.totalChapters && !this.loadedChapters.has(currentChapter + 1)) {
            promises.push(this.loadChapter(currentChapter + 1));
        }

        // Preload previous chapter
        if (currentChapter > 1 && !this.loadedChapters.has(currentChapter - 1)) {
            promises.push(this.loadChapter(currentChapter - 1));
        }

        try {
            await Promise.all(promises);
        } catch (error) {
            log.warn('Error preloading adjacent chapters:', error);
        }
    }

    updateCurrentChapterFromScroll() {
        try {
            // Prevent recursive calls
            if (this.isUpdatingFromScroll) {
                return;
            }
            
            // CRITICAL FIX: Don't update during navigation to prevent jumping
            if (this.readingInterface.tocManager.isNavigating) {
                return;
            }
            
            this.isUpdatingFromScroll = true;

            const scrollTop = this.readingInterface.getScrollTop();
            const windowHeight = window.innerHeight;
            const viewportMiddle = scrollTop + windowHeight / 2;

            // Find which chapter is currently in the middle of the viewport
            const chapterContainers = document.querySelectorAll('.chapter-container');
            let currentChapter = this.readingInterface.currentChapter;

            chapterContainers.forEach((container) => {
                try {
                    const rect = container.getBoundingClientRect();
                    const containerTop = rect.top + scrollTop;
                    const containerBottom = containerTop + rect.height;

                    if (viewportMiddle >= containerTop && viewportMiddle <= containerBottom) {
                        const chapterId = container.id;
                        if (chapterId && chapterId.startsWith('chapter-')) {
                            const chapterNumber = parseInt(chapterId.replace('chapter-', ''));
                            if (!isNaN(chapterNumber)) {
                                currentChapter = chapterNumber;
                            }
                        }
                    }
                } catch (containerError) {
                    log.warn('Error processing container in updateCurrentChapterFromScroll:', containerError);
                }
            });

            // Only update if chapter has changed
            if (currentChapter !== this.readingInterface.currentChapter) {
                this.readingInterface.currentChapter = currentChapter;
                // Don't call updateTocActiveState here - let updateTOCActiveChapterFromScroll handle it
                if (this.readingInterface.updateNavigationButtons) this.readingInterface.updateNavigationButtons();
                if (this.readingInterface.chapterInfo) this.readingInterface.chapterInfo.textContent = `Chapter ${currentChapter}`;
                // Save position immediately when chapter changes via infinite scroll
                this.readingInterface.progressTracker.saveReadingPosition();
                // Skip updateProgress to avoid potential scroll triggers
            }
        } catch (error) {
            log.error('Error updating current chapter from scroll:', error);
        } finally {
            this.isUpdatingFromScroll = false;
        }
    }

    getVisibleChapters() {
        const chapterContainers = document.querySelectorAll('.chapter-container');
        const visibleChapters = [];
        const scrollTop = this.readingInterface.getScrollTop();
        const windowHeight = window.innerHeight;

        chapterContainers.forEach(container => {
            const rect = container.getBoundingClientRect();
            const isVisible = rect.top < windowHeight && rect.bottom > 0;
            
            if (isVisible && rect.height > 0) {
                visibleChapters.push(parseInt(container.dataset.chapterNumber));
            }
        });

        return visibleChapters.sort((a, b) => a - b);
    }

    setTotalChapters(total) {
        this.totalChapters = total;
    }

    enableInfiniteScroll() {
        this.infiniteScrollReady = true;
        
        // Don't add duplicate scroll listeners - the main scroll handler in EventManager already calls these methods
        // The EventManager scroll handler calls handleScrollOperations() which calls:
        // - this.readingInterface.chapterManager.handleInfiniteScroll()
        // - this.readingInterface.chapterManager.updateCurrentChapterFromScroll()
    }

    disableInfiniteScroll() {
        this.infiniteScrollReady = false;
    }

    /**
     * Check if content height is less than window height and auto-preload next chapter
     * This fixes the issue when chapters are too short to trigger scroll-based infinite scroll
     */
    checkAndPreloadIfContentTooShort() {
        try {
            const bookContent = document.getElementById('book-content');
            if (!bookContent) return;

            const windowHeight = window.innerHeight;
            const documentHeight = document.documentElement.scrollHeight;
            const contentHeight = bookContent.scrollHeight;

            // If the content is shorter than the window height, we need to preload the next chapter
            if (contentHeight < windowHeight && documentHeight <= windowHeight * 1.2) {
                
                const maxLoadedChapter = Math.max(...this.loadedChapters);
                const nextChapter = maxLoadedChapter + 1;
                
                // Check if there's a next chapter to load and we haven't already loaded it
                if (nextChapter <= this.totalChapters && !this.loadedChapters.has(nextChapter) && !this.loadingChapters.has(nextChapter)) {
                    this.loadAdjacentChapter(nextChapter, 'next');
                    
                    // After loading next chapter, check again in case that's also too short
                    setTimeout(() => {
                        this.checkAndPreloadIfContentTooShort();
                    }, 1000);
                }
            }
        } catch (error) {
            log.error('Error checking content height for preload:', error);
        }
    }
}