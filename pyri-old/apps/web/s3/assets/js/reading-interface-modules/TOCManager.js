/**
 * TOCManager - Handles table of contents management and navigation
 */
export class TOCManager {
    constructor(readingInterface, readingApi) {
        this.readingInterface = readingInterface;
        this.readingApi = readingApi;
        this.tableOfContents = [];
        this.tocActiveChapter = 1;
        this.chapterToTocMapping = {};
        this.isNavigating = false; // Flag to prevent TOC reload during navigation
        this.navigationTimeoutId = null; // Track navigation timeout to cancel overlapping ones
    }

    async loadTableOfContents() {
        try {
            // Use ReadingApi to get table of contents
            const data = await this.readingApi.readingInterfaceGet('get_table_of_contents', this.readingInterface.bookId);
            
            if (data.success) {
                // Handle the API returning {chapters: [...]} format
                const rawTOC = (data.data && data.data.chapters) ? data.data.chapters : [];
                
                // Map API structure to expected rendering structure
                this.tableOfContents = rawTOC.map(item => {
                    if (item.type === 'volume' && item.chapters) {
                        // Map volume's "chapters" property to "children" for rendering
                        return {
                            ...item,
                            children: item.chapters
                        };
                    }
                    // Preserve all properties including is_completed from API response
                    return item;
                });
                
                this.renderTableOfContents();
                this.createChapterToTocMapping();
                
                // Set total chapters for infinite scroll
                const flatToc = this.flattenTableOfContents(this.tableOfContents);
                const maxChapter = Math.max(...flatToc.map(item => item.number || 0));
                this.readingInterface.chapterManager.setTotalChapters(maxChapter);
            }
        } catch (error) {
            log.error('Error loading table of contents:', error);
            this.showTOCError();
        }
    }

    flattenTableOfContents(toc) {
        const flattened = [];
        
        function flatten(items, level = 0) {
            items.forEach(item => {
                flattened.push({
                    ...item,
                    level: level
                });
                
                if (item.children && item.children.length > 0) {
                    flatten(item.children, level + 1);
                }
            });
        }
        
        flatten(toc);
        return flattened;
    }

    renderTableOfContents() {
        const tocContainer = document.getElementById('toc-container');
        if (!tocContainer) return;

        if (this.tableOfContents.length === 0) {
            tocContainer.innerHTML = `
                <div class="text-center text-muted py-4">
                    <i class="fas fa-list fa-2x mb-3"></i>
                    <p>No table of contents available</p>
                </div>
            `;
            return;
        }

        // Flatten the table of contents to match the original design
        const flattenedTOC = this.flattenTableOfContentsOriginal(this.tableOfContents);
        const tocHtml = this.renderFlatTOCItems(flattenedTOC);
        
        tocContainer.innerHTML = `
            <div class="toc-content">
                ${tocHtml}
            </div>
        `;

        this.bindTOCEvents();
    }


    async updateTOCCompletionStatus() {
        // Protect search results from being cleared by TOC updates
        const hasSearchResults = document.querySelector('.search-results');
        if (hasSearchResults) {
            return;
        }

        // Skip TOC reload during navigation to prevent breaking scroll positioning
        if (this.isNavigating) {
            return;
        }

        // PERFORMANCE FIX: Instead of reloading entire TOC, just update completion status in DOM
        // Get ALL chapter completion data from the progress tracker (not just current progress)
        const chapterProgressData = this.readingInterface.progressTracker?.getAllChapterCompletionData() || [];
        
        if (chapterProgressData.length === 0) {
            return;
        }

        try {
            // Update completion status for each chapter in the TOC DOM
            const tocContainer = document.getElementById('toc-container');
            if (!tocContainer) return;

            // Create a lookup map for faster access
            const progressMap = {};
            chapterProgressData.forEach(chapter => {
                progressMap[chapter.chapter_number] = chapter.is_completed;
            });

            // Update completion status in existing TOC DOM elements
            tocContainer.querySelectorAll('.toc-item, .toc-sub-item').forEach(item => {
                const chapterNumber = parseInt(item.dataset.chapter);
                if (isNaN(chapterNumber)) return;

                const isCompleted = progressMap[chapterNumber] || false;
                const completionIcon = item.querySelector('.completion-icon');
                
                if (completionIcon) {
                    if (isCompleted) {
                        completionIcon.innerHTML = '<i class="ti ti-check text-success"></i>';
                        item.classList.add('completed');
                    } else {
                        completionIcon.innerHTML = '<i class="ti ti-circle text-muted"></i>';
                        item.classList.remove('completed');
                    }
                }
            });

            
        } catch (error) {
            log.error('Error updating TOC completion status:', error);
        }
    }

    // Flatten TOC to match original design (volumes as headers, chapters as individual items)
    flattenTableOfContentsOriginal(toc) {
        const flattened = [];

        toc.forEach(item => {
            if (item.type === 'volume') {
                // Add volume as a header
                flattened.push({
                    type: 'volume',
                    title: item.title
                });

                // Add all chapters in this volume as individual items
                if (item.children && item.children.length > 0) {
                    item.children.forEach(chapter => {
                        flattened.push({
                            ...chapter,
                            isSubItem: chapter.level > 0 || false
                        });
                    });
                }
            } else {
                // Direct chapter (not in a volume)
                flattened.push({
                    ...item,
                    isSubItem: item.level > 0 || false
                });

                // Add sections as separate navigable items if they exist
                if (item.sections && item.sections.length > 0) {
                    item.sections.forEach(section => {
                        flattened.push({
                            type: 'section',
                            number: section.number,
                            title: section.title,
                            anchor: section.anchor,
                            is_completed: section.is_completed,
                            level: section.level,
                            isSubItem: true,
                            parentChapter: item.number
                        });
                    });
                }
            }
        });

        return flattened;
    }

    // Render flat TOC items to match original hover behavior
    renderFlatTOCItems(flattenedTOC) {
        return flattenedTOC.map((item, index) => {
            if (item.type === 'volume') {
                // Volume headers don't get hover effects
                return `<div class="toc-item volume-header">${this.escapeHtml(item.title)}</div>`;
            } else {
                // Individual chapters get hover effects
                const isSubItem = item.isSubItem || false;
                const isActive = item.number === this.tocActiveChapter;
                const chapterClasses = [
                    isSubItem ? 'toc-sub-item' : 'toc-item',
                    isSubItem ? 'd-flex align-items-center' : '',
                    isActive ? 'active' : '',
                    item.is_completed ? 'completed' : ''
                ].filter(cls => cls).join(' ');

                // Create unique identifier using chapter number, index, and title hash
                const titleHash = item.title ? item.title.toLowerCase().replace(/[^a-z0-9]/g, '').substring(0, 10) : '';
                const uniqueId = `${item.number}-${index}-${titleHash}`;

                // Add completion icon based on current progress status
                const completionIconHtml = item.is_completed ? 
                    '<i class="ti ti-check text-success"></i>' : 
                    '<i class="ti ti-circle text-muted"></i>';

                // Add data attributes for navigation
                const dataAttributes = [];
                if (item.type === 'section') {
                    dataAttributes.push(`data-chapter="${item.parentChapter}"`);
                    dataAttributes.push(`data-anchor="${item.anchor}"`);
                } else {
                    dataAttributes.push(`data-chapter="${item.number}"`);
                    // Use anchor from API response if available
                    if (item.anchor) {
                        dataAttributes.push(`data-anchor="${item.anchor}"`);
                    }
                    // Add all anchors found in this chapter's content
                    if (item.anchors && Array.isArray(item.anchors)) {
                        item.anchors.forEach(anchor => {
                            dataAttributes.push(`data-anchor="${anchor}"`);
                        });
                    }
                }
                dataAttributes.push(`data-unique-id="${uniqueId}"`);
                
                // Add source file attribute for epub-internal-link mapping
                if (item.source_file) {
                    dataAttributes.push(`data-source-file="${item.source_file}"`);
                }

                return `
                    <div class="${chapterClasses}" ${dataAttributes.join(' ')}>
                        <span class="completion-icon">${completionIconHtml}</span>
                        <span class="toc-title" title="${this.escapeHtml(item.title)}">
                            ${this.escapeHtml(item.title)}
                        </span>
                        ${item.page ? `<span class="toc-page">${item.page}</span>` : ''}
                    </div>
                `;
            }
        }).join('');
    }

    renderTOCItems(items, level = 0) {
        return items.map(item => {
            const hasChildren = item.children && item.children.length > 0;
            const isActive = item.number === this.tocActiveChapter;
            
            return `
                <div class="toc-item ${isActive ? 'active' : ''}" 
                     data-chapter="${item.number}" 
                     data-level="${level}">
                    <div class="toc-item-content" style="padding-left: ${level * 20}px">
                        ${hasChildren ? 
                            `<i class="toc-toggle fas fa-chevron-right"></i>` : 
                            '<i class="toc-bullet fas fa-circle"></i>'
                        }
                        <span class="toc-title" title="${this.escapeHtml(item.title)}">
                            ${this.escapeHtml(item.title)}
                        </span>
                        ${item.page ? `<span class="toc-page">${item.page}</span>` : ''}
                    </div>
                    ${hasChildren ? 
                        `<div class="toc-children">${this.renderTOCItems(item.children, level + 1)}</div>` : 
                        ''
                    }
                </div>
            `;
        }).join('');
    }

    bindTOCEvents() {
        const tocContainer = document.getElementById('toc-container');
        if (!tocContainer) return;

        // CRITICAL FIX: Remove existing event listeners to prevent duplicates
        if (this.tocClickHandler) {
            tocContainer.removeEventListener('click', this.tocClickHandler);
        }

        // Create the click handler function
        this.tocClickHandler = (e) => {
            // CRITICAL DEBUG: Log every click to see what's being triggered
            
            // Check for both toc-item and toc-sub-item clicks
            const tocItem = e.target.closest('.toc-item, .toc-sub-item');
            if (!tocItem) {
                return;
            }

            // Ignore volume header clicks
            if (tocItem.classList.contains('volume-header')) {
                return;
            }

            const chapterNumber = parseInt(tocItem.dataset.chapter);
            const sectionAnchor = tocItem.dataset.anchor;
            const uniqueId = tocItem.dataset.uniqueId;
            
            // CRITICAL: Only prevent rapid duplicate clicks to same chapter, allow different chapters
            if (this.isNavigating && this.currentNavigatingChapter === chapterNumber) {
                e.preventDefault();
                e.stopPropagation();
                return;
            }
            
            // Clear all active states during navigation - active state will be set when navigation completes
            const allTocItems = document.querySelectorAll('.toc-item, .toc-sub-item');
            allTocItems.forEach(item => item.classList.remove('active'));
            
            // Prevent event bubbling that could cause duplicate navigation
            e.preventDefault();
            e.stopPropagation();
            
            if (sectionAnchor) {
                // Navigate to section within chapter
                this.navigateToSection(chapterNumber, sectionAnchor);
            } else if (chapterNumber) {
                // Navigate to chapter
                this.navigateToChapter(chapterNumber);
            } else {
            }
        };

        // Bind the event handler
        tocContainer.addEventListener('click', this.tocClickHandler);
    }

    // Set only the specific clicked TOC item as active (for sections)
    setOnlyThisTocItemActive(tocItem) {
        // Remove ALL active states from all TOC items
        const allTocItems = document.querySelectorAll('.toc-item, .toc-sub-item');
        allTocItems.forEach(item => {
            item.classList.remove('active');
        });
        
        // Add active class only to the clicked item
        tocItem.classList.add('active');
        
        // Scroll TOC item into view if needed
        this.scrollTOCItemIntoView(tocItem);
    }

    toggleTOCItem(tocItem) {
        const toggle = tocItem.querySelector('.toc-toggle');
        const children = tocItem.querySelector('.toc-children');
        
        if (!toggle || !children) return;

        const isExpanded = toggle.classList.contains('fa-chevron-down');
        
        if (isExpanded) {
            // Collapse
            toggle.classList.remove('fa-chevron-down');
            toggle.classList.add('fa-chevron-right');
            this.readingInterface.uiManager.slideUp(children, 200);
        } else {
            // Expand
            toggle.classList.remove('fa-chevron-right');
            toggle.classList.add('fa-chevron-down');
            this.readingInterface.uiManager.slideDown(children, 200);
        }
    }

    async navigateToChapter(chapterNumber) {
        try {
            
            // CRITICAL: Cancel any existing navigation timeout to prevent overlapping timeouts
            if (this.navigationTimeoutId) {
                clearTimeout(this.navigationTimeoutId);
                this.navigationTimeoutId = null;
            }
            
            // Set navigation flag and track current chapter to prevent duplicates
            this.isNavigating = true;
            this.currentNavigatingChapter = chapterNumber;
            this.navigationStartTime = Date.now(); // Track when navigation started
            
            // DON'T set active state immediately - wait for navigation to complete
            
            // Load chapter with infinite scroll context (like V1) to ensure proper adjacent chapter preloading
            await this.readingInterface.chapterManager.loadChapterWithInfiniteScroll(chapterNumber);
            
            // Use fast and robust scrolling strategies (similar to epub-internal-link fix)
            const scrollToChapter = () => {
                // Strategy 1: Look for chapter container with data-chapter-number
                let chapterContainer = document.querySelector(`[data-chapter-number="${chapterNumber}"]`);

                if (chapterContainer) {
                    const rect = chapterContainer.getBoundingClientRect();
                    const scrollTop = this.readingInterface.getScrollTop();
                    const targetPosition = rect.top + scrollTop - 60; // 60px offset for header

                    this.readingInterface.scrollToPosition(targetPosition, 'smooth');
                    return true;
                }

                // Strategy 2: Look for chapter anchor with ID
                chapterContainer = document.querySelector(`#chapter-${chapterNumber}`);
                if (chapterContainer) {
                    chapterContainer.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    return true;
                }

                // Strategy 3: Look for any element with chapter class that contains the chapter number
                chapterContainer = document.querySelector(`.chapter[data-chapter="${chapterNumber}"]`);
                if (chapterContainer) {
                    chapterContainer.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    return true;
                }

                log.warn('TOC NAVIGATION: Chapter container not found with any strategy for chapter:', chapterNumber);
                return false;
            };
            
            // Try to scroll immediately after DOM update
            setTimeout(() => {
                if (scrollToChapter()) {
                    // Update current chapter on successful scroll
                    this.readingInterface.currentChapter = chapterNumber;
                    this.readingInterface.updateChapterInfo(chapterNumber);
                } else {
                    // Fallback: try again after a longer delay
                    setTimeout(() => {
                        if (!scrollToChapter()) {
                            log.warn('TOC NAVIGATION: Final fallback - scrolling to top of content');
                            this.readingInterface.scrollToPosition(0, 'smooth');
                        }
                        this.readingInterface.currentChapter = chapterNumber;
                        this.readingInterface.updateChapterInfo(chapterNumber);
                    }, 300);
                }
            }, 100); // Reduced timeout for faster response
            
            // Clear navigation flag after scroll animation completes (much shorter delay)
            this.navigationTimeoutId = setTimeout(() => {
                
                // NOW set the active state after navigation actually completes
                this.updateTocActiveStateForChapter(chapterNumber);
                
                this.isNavigating = false;
                this.currentNavigatingChapter = null;
                this.navigationTimeoutId = null;

                // Clear the TOC navigation flag to re-enable previous chapter loading
                this.readingInterface.chapterManager.isTocNavigating = false;

                // Load chapters sequentially: next first, then previous
                this.loadChaptersSequentiallyForToc(chapterNumber);
            }, 1000); // Reduced to 1 second for better UX
            
        } catch (error) {
            log.error('Error navigating to chapter:', error);
            this.isNavigating = false; // Clear flag on error
        }
    }

    async navigateToChapterWithDebug(chapterNumber) {
        return this.navigateToChapter(chapterNumber);
    }

    async navigateToSection(chapterNumber, sectionAnchor) {
        try {
            // Set navigation flag to prevent TOC reload during navigation
            this.isNavigating = true;
            this.navigationStartTime = Date.now(); // Track when navigation started

            // Set flag to prevent previous chapter loading during navigation
            this.readingInterface.chapterManager.isTocNavigating = true;

            // Load chapter first if not already loaded
            await this.readingInterface.chapterManager.loadChapterWithInfiniteScroll(chapterNumber);
            
            // Use fast and robust anchor finding strategies (same as epub-internal-link fix)
            const scrollToAnchor = () => {
                // Strategy 1: Try to find the anchor element by ID
                let anchorElement = document.getElementById(sectionAnchor);
                
                if (anchorElement) {
                    // Universal solution: Force anchor to appear at absolute top for all books
                    const rect = anchorElement.getBoundingClientRect();
                    const scrollTop = this.readingInterface.getScrollTop();
                    const elementAbsoluteTop = rect.top + scrollTop;

                    // Calculate dynamic offset based on viewport and header
                    const headerHeight = 80; // Standard header height
                    const topMargin = 20; // Small margin below header
                    const totalOffset = headerHeight + topMargin;

                    // Position element at top of viewport (just below header)
                    const targetPosition = elementAbsoluteTop - totalOffset;

                    this.readingInterface.scrollToPosition(Math.max(0, targetPosition), 'smooth');
                    return true;
                }

                // Strategy 2: Try to find anchor with data-chapter-anchor attribute
                anchorElement = document.querySelector(`[data-chapter-anchor*="${sectionAnchor}"]`);
                if (anchorElement) {
                    const rect = anchorElement.getBoundingClientRect();
                    const scrollTop = this.readingInterface.getScrollTop();
                    const elementAbsoluteTop = rect.top + scrollTop;
                    const totalOffset = 100; // Header + margin
                    const targetPosition = elementAbsoluteTop - totalOffset;

                    this.readingInterface.scrollToPosition(Math.max(0, targetPosition), 'smooth');
                    return true;
                }

                // Strategy 3: Try to find anchor by name attribute
                anchorElement = document.querySelector(`a[name="${sectionAnchor}"]`);
                if (anchorElement) {
                    const rect = anchorElement.getBoundingClientRect();
                    const scrollTop = this.readingInterface.getScrollTop();
                    const elementAbsoluteTop = rect.top + scrollTop;
                    const totalOffset = 100; // Header + margin
                    const targetPosition = elementAbsoluteTop - totalOffset;

                    this.readingInterface.scrollToPosition(Math.max(0, targetPosition), 'smooth');
                    return true;
                }
                
                log.warn('TOC SECTION NAVIGATION: Anchor element not found with any strategy:', sectionAnchor);
                return false;
            };
            
            // Try to scroll immediately after DOM update
            setTimeout(() => {
                if (scrollToAnchor()) {
                    // Update current chapter on successful scroll
                    this.readingInterface.currentChapter = chapterNumber;
                    this.readingInterface.updateChapterInfo(chapterNumber);

                    // Store the target anchor position for re-positioning after preloads
                    this.targetAnchorId = sectionAnchor;
                    this.targetChapter = chapterNumber;

                    // Check if we need to load more content to fill the screen
                    setTimeout(() => {
                        this.readingInterface.chapterManager.checkAndPreloadIfContentTooShort();

                        // Re-position anchor after any adjacent chapter loading
                        setTimeout(() => {
                            this.repositionTargetAnchor();
                        }, 1000);
                    }, 500);
                } else {
                    // Fallback: try again after a longer delay or fallback to chapter navigation
                    setTimeout(() => {
                        if (!scrollToAnchor()) {
                            log.warn(`TOC SECTION NAVIGATION: Final fallback - navigating to chapter ${chapterNumber} instead`);
                            this.navigateToChapter(chapterNumber);
                            return;
                        }
                        this.readingInterface.currentChapter = chapterNumber;
                        this.readingInterface.updateChapterInfo(chapterNumber);

                        // Store the target anchor position for re-positioning after preloads
                        this.targetAnchorId = sectionAnchor;
                        this.targetChapter = chapterNumber;

                        // Check if we need to load more content to fill the screen (fallback scenario)
                        setTimeout(() => {
                            this.readingInterface.chapterManager.checkAndPreloadIfContentTooShort();

                            // Re-position anchor after any adjacent chapter loading
                            setTimeout(() => {
                                this.repositionTargetAnchor();
                            }, 1000);
                        }, 500);
                    }, 300);
                }
            }, 100); // Reduced timeout for faster response
            
            // Clear navigation flag after scroll animation completes (much shorter delay)
            this.navigationTimeoutId = setTimeout(() => {
                
                // NOW set the active state after navigation actually completes
                this.updateTocActiveStateForChapter(chapterNumber);
                
                this.isNavigating = false;
                this.currentNavigatingChapter = null;
                this.navigationTimeoutId = null;

                // Clear the TOC navigation flag to re-enable previous chapter loading
                this.readingInterface.chapterManager.isTocNavigating = false;

                // Load chapters sequentially: next first, then previous
                this.loadChaptersSequentiallyForToc(chapterNumber);
            }, 1000); // Reduced to 1 second for better UX
            
        } catch (error) {
            log.error('Error navigating to section:', error);
            this.isNavigating = false; // Clear flag on error

            // Clear the TOC navigation flag on error too
            this.readingInterface.chapterManager.isTocNavigating = false;
        }
    }

    // Force load next chapters if the current chapter is too short to fill the screen
    async forceLoadNextChaptersIfNeeded(chapterNumber) {
        try {
            const bookContent = document.getElementById('book-content');
            if (!bookContent) return;

            const windowHeight = window.innerHeight;
            const documentHeight = document.documentElement.scrollHeight;

            // If document height is less than 1.5x window height, aggressively load next chapters
            if (documentHeight < windowHeight * 1.5) {
                const chapterManager = this.readingInterface.chapterManager;
                let nextChapter = chapterNumber + 1;

                // Load up to 3 next chapters to ensure screen is filled
                for (let i = 0; i < 3 && nextChapter <= chapterManager.totalChapters; i++) {
                    if (!chapterManager.loadedChapters.has(nextChapter) &&
                        !chapterManager.loadingChapters.has(nextChapter)) {

                        log.info(`Force loading chapter ${nextChapter} to fill screen after TOC navigation`);
                        await chapterManager.loadAdjacentChapter(nextChapter, 'next');

                        // Check if we have enough content now
                        const newDocumentHeight = document.documentElement.scrollHeight;
                        if (newDocumentHeight >= windowHeight * 1.2) {
                            break; // We have enough content now
                        }
                    }
                    nextChapter++;
                }
            }
        } catch (error) {
            log.error('Error force loading next chapters:', error);
        }
    }

    // Re-position the target anchor after adjacent chapters have been loaded
    repositionTargetAnchor() {
        if (!this.targetAnchorId || !this.targetChapter) {
            return;
        }

        try {
            // Find the target anchor element
            let anchorElement = document.getElementById(this.targetAnchorId);
            if (!anchorElement) {
                anchorElement = document.querySelector(`[data-chapter-anchor*="${this.targetAnchorId}"]`);
            }
            if (!anchorElement) {
                anchorElement = document.querySelector(`a[name="${this.targetAnchorId}"]`);
            }

            if (anchorElement) {
                log.info(`Re-positioning anchor ${this.targetAnchorId} to top after adjacent chapter loading`);

                // Use the same positioning logic as TOC navigation
                const rect = anchorElement.getBoundingClientRect();
                const scrollTop = this.readingInterface.getScrollTop();
                const elementAbsoluteTop = rect.top + scrollTop;
                const totalOffset = 100; // Header + margin
                const targetPosition = elementAbsoluteTop - totalOffset;

                this.readingInterface.scrollToPosition(Math.max(0, targetPosition), 'smooth');

                // Clear the stored target after repositioning
                this.targetAnchorId = null;
                this.targetChapter = null;
            } else {
                log.warn(`Could not find anchor ${this.targetAnchorId} for repositioning`);
            }
        } catch (error) {
            log.error('Error repositioning target anchor:', error);
        }
    }

    // Load adjacent chapters sequentially: next first (preserves anchor position), then previous
    async loadChaptersSequentiallyForToc(chapterNumber) {
        try {
            const chapterManager = this.readingInterface.chapterManager;

            // Step 1: Load next chapter first (won't affect anchor position)
            const nextChapter = chapterNumber + 1;
            if (nextChapter <= chapterManager.totalChapters &&
                !chapterManager.loadedChapters.has(nextChapter)) {

                log.info(`Loading next chapter ${nextChapter} for TOC navigation`);
                await chapterManager.loadAdjacentChapter(nextChapter, 'next');

                // Wait a bit for next chapter to settle
                await new Promise(resolve => setTimeout(resolve, 300));
            }

            // Step 2: Load previous chapter after next chapter is loaded
            const previousChapter = chapterNumber - 1;
            if (previousChapter >= 1 &&
                !chapterManager.loadedChapters.has(previousChapter)) {

                log.info(`Loading previous chapter ${previousChapter} after next chapter for TOC navigation`);
                await chapterManager.loadAdjacentChapter(previousChapter, 'previous');
            }

        } catch (error) {
            log.error('Error loading adjacent chapters sequentially:', error);
        }
    }

    updateTocActiveStateForChapter(chapterNumber) {
        if (this.tocActiveChapter === chapterNumber) return;

        // Remove ALL previous active states (querySelectorAll for multiple matches)
        const prevActiveItems = document.querySelectorAll('.toc-item.active, .toc-sub-item.active');
        prevActiveItems.forEach(item => {
            item.classList.remove('active');
        });

        // Find all TOC items for this chapter
        const chapterItems = document.querySelectorAll(`[data-chapter="${chapterNumber}"]`);
        let targetItem = null;
        
        // FLEXIBLE CHAPTER DETECTION: Handle different title formats across books
        // Prioritize items that look like main content chapters vs auxiliary content
        for (let item of chapterItems) {
            if (item.classList.contains('volume-header')) {
                continue; // Skip volume headers
            }
            
            const title = item.querySelector('.toc-title')?.textContent || item.textContent || '';
            
            // Pattern 1: "Chapter X." format (e.g., "Chapter 1. Title")
            if (title.match(/^Chapter\s+\d+\./)) {
                targetItem = item;
                break; // Found explicit chapter, stop looking
            }
            
            // Pattern 2: Numbered section format (e.g., "1. Title", "2. Title")
            if (title.match(/^\d+\.\s+/)) {
                targetItem = item;
                // Don't break here - keep looking for explicit "Chapter X." format
            }
            
            // Pattern 3: Part/section headers (e.g., "Part I:", "Introduction")
            // These are lower priority, only use if no numbered content found
            if (!targetItem && !title.match(/^(Notes|Index|Copyright|Acknowledgments|Bibliography|Appendix|About|Also by)/i)) {
                targetItem = item;
            }
        }
        
        // Only activate if we found an actual chapter (not sections)
        if (targetItem) {
            targetItem.classList.add('active');
            
            // Scroll TOC item into view if needed
            this.scrollTOCItemIntoView(targetItem);
            
            // Expand parent items if needed
            this.expandTOCParents(targetItem);
        }

        this.tocActiveChapter = chapterNumber;
    }

    scrollTOCItemIntoView(tocItem) {
        const tocContainer = document.getElementById('toc-container');
        if (!tocContainer) return;

        const containerRect = tocContainer.getBoundingClientRect();
        const itemRect = tocItem.getBoundingClientRect();

        if (itemRect.top < containerRect.top || itemRect.bottom > containerRect.bottom) {
            
            // CRITICAL: Use instant scroll during navigation to avoid triggering additional scroll events
            tocItem.scrollIntoView({ 
                behavior: this.isNavigating ? 'instant' : 'smooth', 
                block: 'nearest' 
            });
        }
    }

    expandTOCParents(tocItem) {
        let parent = tocItem.parentElement;
        
        while (parent && parent !== document.getElementById('toc-container')) {
            if (parent.classList.contains('toc-children')) {
                const parentItem = parent.previousElementSibling;
                if (parentItem) {
                    const toggle = parentItem.querySelector('.toc-toggle');
                    if (toggle && toggle.classList.contains('fa-chevron-right')) {
                        toggle.classList.remove('fa-chevron-right');
                        toggle.classList.add('fa-chevron-down');
                        parent.style.display = 'block';
                    }
                }
            }
            parent = parent.parentElement;
        }
    }

    createChapterToTocMapping() {
        const containerNumbers = Array.from(this.readingInterface.chapterManager.loadedChapters);
        const flatToc = this.flattenTableOfContents(this.tableOfContents);
        const chapterTocItems = flatToc
            .map(item => item.number)
            .filter(num => num !== undefined)
            .sort((a, b) => a - b);

        const mapping = {};

        // Create mapping if containers and TOC chapters have same length
        if (containerNumbers.length === chapterTocItems.length) {
            for (let i = 0; i < containerNumbers.length; i++) {
                mapping[containerNumbers[i]] = chapterTocItems[i];
            }
        } else {
            // Try different mapping strategies
            if (chapterTocItems.includes(1) && containerNumbers.includes(2)) {
                // Handle case where TOC starts at 1 but containers start at 2
                mapping[2] = 1;
                for (let i = 1; i < chapterTocItems.length && containerNumbers.includes(i + 2); i++) {
                    mapping[i + 2] = chapterTocItems[i];
                }
            } else {
                // Fallback: assume direct mapping
                return {};
            }
        }

        this.chapterToTocMapping = mapping;
        return mapping;
    }

    updateTOCActiveChapterFromScroll() {
        // CRITICAL FIX: Don't update TOC during navigation to prevent jumping
        if (this.isNavigating) {
            return;
        }
        
        const visibleChapters = this.readingInterface.chapterManager.getVisibleChapters();
        if (visibleChapters.length === 0) return;

        this.updateTocActiveStateForVisibleChapters(visibleChapters);
    }

    updateTocActiveStateForVisibleChapters(visibleChapters) {
        if (visibleChapters.length === 0) return;

        // Find the most prominent chapter (closest to viewport center)
        const scrollTop = this.readingInterface.getScrollTop();
        const windowHeight = window.innerHeight;
        const viewportCenter = scrollTop + windowHeight / 2;

        let targetChapter = visibleChapters[0];
        let closestDistance = Infinity;

        // Find chapter closest to viewport center
        visibleChapters.forEach(chapterNumber => {
            const chapterContainer = document.querySelector(`[data-chapter-number="${chapterNumber}"]`);
            if (!chapterContainer) return;

            const rect = chapterContainer.getBoundingClientRect();
            const containerTop = rect.top + scrollTop;
            const containerBottom = containerTop + rect.height;
            const containerCenter = (containerTop + containerBottom) / 2;
            
            const distance = Math.abs(containerCenter - viewportCenter);
            
            if (distance < closestDistance) {
                closestDistance = distance;
                targetChapter = chapterNumber;
            }
        });

        // PROPER FIX: Find which specific section is actually visible at scroll position
        this.activateVisibleSectionInTOC(targetChapter, viewportCenter);
    }

    // Find and activate the specific section that's actually visible at the current scroll position
    activateVisibleSectionInTOC(chapterNumber, viewportCenter) {
        // Remove ALL active states from all TOC items
        const allTocItems = document.querySelectorAll('.toc-item, .toc-sub-item');
        allTocItems.forEach(item => {
            item.classList.remove('active');
        });

        // Get all TOC items for this chapter
        const chapterItems = Array.from(document.querySelectorAll(`[data-chapter="${chapterNumber}"]`));
        if (chapterItems.length === 0) return;

        let bestMatch = null;
        let bestDistance = Infinity;

        // For each TOC item, find the corresponding section in the content and check its position
        chapterItems.forEach(tocItem => {
            if (tocItem.classList.contains('volume-header')) return;

            const anchor = tocItem.dataset.anchor;
            if (anchor) {
                // Find the section in the content by anchor ID
                const sectionElement = document.getElementById(anchor);
                if (sectionElement) {
                    const rect = sectionElement.getBoundingClientRect();
                    const sectionTop = rect.top + this.readingInterface.getScrollTop();
                    const distance = Math.abs(sectionTop - viewportCenter);
                    
                    // Find the section closest to the viewport center
                    if (distance < bestDistance) {
                        bestDistance = distance;
                        bestMatch = tocItem;
                    }
                }
            }
        });

        // If no anchor-based match found, use the same flexible pattern matching as updateTocActiveStateForChapter
        if (!bestMatch) {
            for (let item of chapterItems) {
                if (item.classList.contains('volume-header')) {
                    continue; // Skip volume headers
                }
                
                const title = item.querySelector('.toc-title')?.textContent || item.textContent || '';
                
                // Pattern 1: "Chapter X." format (e.g., "Chapter 1. Title")
                if (title.match(/^Chapter\s+\d+\./)) {
                    bestMatch = item;
                    break; // Found explicit chapter, stop looking
                }
                
                // Pattern 2: Numbered section format (e.g., "1. Title", "2. Title")
                if (title.match(/^\d+\.\s+/)) {
                    bestMatch = item;
                    // Don't break here - keep looking for explicit "Chapter X." format
                }
                
                // Pattern 3: Any main content chapter (skip only auxiliary content)
                // This covers books with non-standard chapter titles (like fairy tale titles)
                if (!bestMatch && !title.match(/^(Notes|Index|Copyright|Acknowledgments|Bibliography|Appendix|About|Also by|Contents|Table of Contents)/i)) {
                    bestMatch = item;
                }
            }
            
            // FALLBACK: If no bestMatch found with patterns above, use first available item
            // This ensures TOC active state works even with unusual chapter structures
            if (!bestMatch && chapterItems.length > 0) {
                for (let item of chapterItems) {
                    if (!item.classList.contains('volume-header')) {
                        bestMatch = item;
                        break;
                    }
                }
            }
        }

        // Activate the best matching TOC item
        if (bestMatch) {
            bestMatch.classList.add('active');
            this.scrollTOCItemIntoView(bestMatch);
        }
    }

    searchChapters(searchTerm) {
        const tocItems = document.querySelectorAll('.toc-item');
        
        if (!searchTerm.trim()) {
            // Show all items
            tocItems.forEach(item => {
                item.style.display = 'block';
            });
            return;
        }

        const searchLower = searchTerm.toLowerCase();
        
        tocItems.forEach(item => {
            const titleElement = item.querySelector('.toc-title');
            if (!titleElement) return;

            const title = titleElement.textContent.toLowerCase();
            const matches = title.includes(searchLower);
            
            item.style.display = matches ? 'block' : 'none';
            
            // Show parent items if child matches
            if (matches) {
                let parent = item.parentElement;
                while (parent && parent !== document.getElementById('toc-container')) {
                    if (parent.classList.contains('toc-item')) {
                        parent.style.display = 'block';
                    }
                    parent = parent.parentElement;
                }
            }
        });
    }

    getChapterTitle(chapterInfo) {
        if (chapterInfo.chapter_title) {
            return chapterInfo.chapter_title;
        } else if (chapterInfo.chapter_number && this.tableOfContents.length > 0) {
            const flatToc = this.flattenTableOfContents(this.tableOfContents);
            const tocItem = flatToc.find(item => item.number === chapterInfo.chapter_number);
            return tocItem && tocItem.title ? tocItem.title : `Chapter ${chapterInfo.chapter_number}`;
        } else if (chapterInfo.chapter_number) {
            return `Chapter ${chapterInfo.chapter_number}`;
        }
        return '';
    }

    showTOCError() {
        const tocContainer = document.getElementById('toc-container');
        if (!tocContainer) return;

        tocContainer.innerHTML = `
            <div class="alert alert-warning text-center">
                <i class="fas fa-exclamation-triangle fa-2x mb-3"></i>
                <h5>TOC Unavailable</h5>
                <p>Could not load table of contents</p>
                <button class="btn btn-primary" onclick="readingInterface.tocManager.loadTableOfContents()">
                    Try Again
                </button>
            </div>
        `;
    }

    escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
}