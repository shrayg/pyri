/**
 * SearchManager - Handles full-text search in the reading interface
 */

export class SearchManager {
    constructor(readingInterface, apiClient) {
        this.readingInterface = readingInterface;
        this.apiClient = apiClient;
        this.searchTimeout = null;
        this.searchResults = [];
        this.isSearching = false;
        this.currentQuery = '';
        
        this.initializeSearch();
    }

    initializeSearch() {
        const searchInput = document.getElementById('chapter-search');
        if (!searchInput) return;

        // Initialize search reset button
        this.initializeSearchReset();

        // Add input handler with debounce
        searchInput.addEventListener('input', (e) => {
            const query = e.target.value.trim();

            // Clear previous timeout
            if (this.searchTimeout) {
                clearTimeout(this.searchTimeout);
            }

            // Keep search results visible even when query is empty
            if (query.length === 0) {
                const hasSearchResults = document.querySelector('.search-results');
                if (hasSearchResults) {
                    this.showSearchResetButton(true);
                } else {
                    this.showSearchResetButton(false);
                }
                return;
            }

            // Show reset button when there's text
            this.showSearchResetButton(true);

            // Throttle search to prevent overloading
            if (this.isSearching) {
                return;
            }

            // Perform search after a delay
            this.searchTimeout = setTimeout(() => {
                if (query.length >= 2) {
                    this.performSearch(query);
                }
            }, 500); // 500ms debounce
        });

        // Handle Enter key
        searchInput.addEventListener('keypress', (e) => {
            if (e.key === 'Enter' && e.target.value.trim().length >= 2) {
                clearTimeout(this.searchTimeout);
                this.performSearch(e.target.value.trim());
            }
        });
    }

    async performSearch(query) {
        if (this.isSearching) return;
        
        try {
            this.isSearching = true;
            this.currentQuery = query;
            this.showSearchLoader();

            // Use OpenAPI client for JWT-authenticated API calls
            const readingApi = new PyriAPIClient.ReadingApi(PyriAPIClient.ApiClient.instance);
            const data = await readingApi.readingInterfaceGet('search_content', this.readingInterface.bookId, {
                q: query,
                searchType: 'mixed'
            });

            if (data.success) {
                this.displaySearchResults(data.data.results, query, data.data.search_time_ms);
                this.showSearchResetButton(true);
            } else {
                log.error('Search failed:', data.message);
                this.showSearchError('Search failed. Please try again.');
            }
        } catch (error) {
            log.error('Search request failed:', error);
            this.showSearchError('Search request failed. Please check your connection.');
        } finally {
            this.isSearching = false;
        }
    }

    showSearchLoader() {
        const tocContainer = document.getElementById('toc-container');
        if (!tocContainer) return;

        tocContainer.innerHTML = `
            <div class="search-results">
                <div class="text-center py-4">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Searching...</span>
                    </div>
                    <p class="mt-2 text-muted">Searching...</p>
                </div>
            </div>
        `;
    }

    displaySearchResults(results, query, searchTimeMs) {
        const tocContainer = document.getElementById('toc-container');
        if (!tocContainer) return;

        this.searchResults = results;

        if (!results || results.length === 0) {
            tocContainer.innerHTML = `
                <div class="search-results">
                    <div class="text-center py-4">
                        <i class="bi bi-search text-muted fs-1"></i>
                        <p class="text-muted">No results found for "${this.escapeHtml(query)}"</p>
                        <small class="text-muted">Try different search terms</small>
                    </div>
                </div>
            `;
            return;
        }

        // Group results by chapter
        const groupedResults = this.groupResultsByChapter(results);

        // Create container element
        const searchResultsDiv = document.createElement('div');
        searchResultsDiv.className = 'search-results';
        
        // Add search summary
        const summaryDiv = document.createElement('div');
        summaryDiv.className = 'search-summary';
        summaryDiv.innerHTML = `<small class="text-muted">Found ${results.length} result${results.length > 1 ? 's' : ''} in ${(searchTimeMs / 1000).toFixed(2)}s</small>`;
        searchResultsDiv.appendChild(summaryDiv);

        for (const [chapterNumber, chapterResults] of Object.entries(groupedResults)) {
            // Use the chapter title from the search results or fallback to generic title
            const chapterTitle = chapterResults[0]?.chapter_title || `Chapter ${chapterNumber}`;

            // Create chapter group
            const chapterGroupDiv = document.createElement('div');
            chapterGroupDiv.className = 'search-chapter-group';
            
            // Add chapter header
            const chapterHeaderDiv = document.createElement('div');
            chapterHeaderDiv.className = 'search-chapter-header';
            chapterHeaderDiv.textContent = chapterTitle;
            chapterGroupDiv.appendChild(chapterHeaderDiv);

            chapterResults.forEach(result => {
                // Create search result item
                const resultItemDiv = document.createElement('div');
                resultItemDiv.className = 'search-result-item note-item-minimal content-result cursor-pointer';
                resultItemDiv.dataset.chapter = result.chapter_number;
                resultItemDiv.dataset.characterPosition = result.character_position;
                
                // Create content structure
                const flexDiv = document.createElement('div');
                flexDiv.className = 'd-flex align-items-start';
                
                const colorIndicator = document.createElement('div');
                colorIndicator.className = 'note-color-indicator';
                colorIndicator.style.backgroundColor = '#3b82f6';
                flexDiv.appendChild(colorIndicator);
                
                const contentDiv = document.createElement('div');
                contentDiv.className = 'flex-grow-1';
                
                const headerDiv = document.createElement('div');
                headerDiv.className = 'note-header-minimal mb-1';
                const chapterTitleDiv = document.createElement('div');
                chapterTitleDiv.className = 'note-chapter-minimal text-primary fw-medium';
                chapterTitleDiv.textContent = chapterTitle;
                headerDiv.appendChild(chapterTitleDiv);
                contentDiv.appendChild(headerDiv);
                
                const noteContentDiv = document.createElement('div');
                noteContentDiv.className = 'note-content-minimal';
                const snippetDiv = document.createElement('div');
                snippetDiv.className = 'search-result-snippet note-text-minimal';
                
                // API returns clean text in 'context' field, we handle highlighting in frontend
                snippetDiv.innerHTML = this.highlightSearchTerms(result.context, query);
                
                noteContentDiv.appendChild(snippetDiv);
                contentDiv.appendChild(noteContentDiv);
                flexDiv.appendChild(contentDiv);
                resultItemDiv.appendChild(flexDiv);
                chapterGroupDiv.appendChild(resultItemDiv);
            });

            searchResultsDiv.appendChild(chapterGroupDiv);
        }

        tocContainer.innerHTML = '';
        tocContainer.appendChild(searchResultsDiv);

        // Add click handlers to search results
        tocContainer.querySelectorAll('.search-result-item').forEach(item => {
            item.addEventListener('click', () => {
                const chapterNumber = parseInt(item.dataset.chapter);
                const characterPosition = parseInt(item.dataset.characterPosition);

                this.navigateToSearchResult(chapterNumber, characterPosition);
            });
        });
    }

    groupResultsByChapter(results) {
        const grouped = {};
        results.forEach(result => {
            if (!grouped[result.chapter_number]) {
                grouped[result.chapter_number] = [];
            }
            grouped[result.chapter_number].push(result);
        });
        return grouped;
    }


    highlightSearchTerms(text, query) {
        const escaped = this.escapeHtml(text);
        const terms = query.split(/\s+/).filter(t => t.length > 0);
        let highlighted = escaped;

        terms.forEach(term => {
            const regex = new RegExp(`(${this.escapeRegex(term)})`, 'gi');
            highlighted = highlighted.replace(regex, '<mark>$1</mark>');
        });

        return highlighted;
    }

    async navigateToSearchResult(chapterNumber, characterPosition) {
        try {
            // Ensure chapter is loaded
            await this.readingInterface.chapterManager.ensureChapterLoaded(chapterNumber);

            // Wait for content to render
            await new Promise(resolve => setTimeout(resolve, 300));

            // Find and highlight the text
            const chapterContainer = document.getElementById(`chapter-${chapterNumber}`);
            if (chapterContainer) {
                // Get the full text content of the chapter
                const chapterText = chapterContainer.textContent || chapterContainer.innerText;

                // Use character position as a hint, but search for actual query text in a window around it
                // This accounts for differences between database plain text and DOM text content
                const searchWindow = 200; // Look 200 chars before and after
                const windowStart = Math.max(0, characterPosition - searchWindow);
                const windowEnd = Math.min(chapterText.length, characterPosition + searchWindow);
                const searchArea = chapterText.substring(windowStart, windowEnd);

                // Find the actual query text in the search window
                const queryLower = this.currentQuery.toLowerCase();
                const searchAreaLower = searchArea.toLowerCase();
                const relativePos = searchAreaLower.indexOf(queryLower);

                if (relativePos >= 0) {
                    // Calculate the actual position in the full chapter text
                    const actualPosition = windowStart + relativePos;

                    // Now find this position in the DOM text nodes and create a range
                    const range = this.createRangeFromCharacterPosition(
                        chapterContainer,
                        actualPosition,
                        actualPosition + this.currentQuery.length
                    );

                    if (range) {
                        // Scroll to the range
                        const rect = range.getBoundingClientRect();
                        this.readingInterface.scrollToPosition(
                            rect.top + this.readingInterface.getScrollTop() - 100,
                            'smooth'
                        );

                        // Create a temporary highlight span with pulse effect
                        const highlightSpan = this.wrapRangeInSpan(range, 'highlight-yellow pulse-highlight temp-search-highlight');

                        // Remove the highlight span after animation completes
                        if (highlightSpan) {
                            setTimeout(() => {
                                this.removeSearchHighlight(highlightSpan);
                            }, 2000);
                        }
                    }
                }
            }

            // Update current chapter
            this.readingInterface.currentChapter = chapterNumber;
            this.readingInterface.tocManager.updateTocActiveStateForChapter(chapterNumber);

        } catch (error) {
            log.error('Error navigating to search result:', error);
        }
    }

    // Helper method to create a range from character positions (similar to NotesManager)
    createRangeFromCharacterPosition(containerNode, startPos, endPos) {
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

    getTextNodes(element) {
        const textNodes = [];
        const walker = document.createTreeWalker(
            element,
            NodeFilter.SHOW_TEXT,
            {
                acceptNode: (node) => {
                    // Skip empty text nodes and those in script/style tags
                    if (!node.textContent.trim() ||
                        node.parentNode.tagName === 'SCRIPT' ||
                        node.parentNode.tagName === 'STYLE') {
                        return NodeFilter.FILTER_REJECT;
                    }
                    return NodeFilter.FILTER_ACCEPT;
                }
            }
        );

        let node;
        while (node = walker.nextNode()) {
            textNodes.push(node);
        }
        return textNodes;
    }

    // Helper method to wrap a range in a span element (handles multi-node ranges)
    wrapRangeInSpan(range, className) {
        try {
            // Extract the contents of the range
            const fragment = range.extractContents();

            // Create the highlight span
            const span = document.createElement('span');
            span.className = className;
            span.appendChild(fragment);

            // Insert the span at the range position
            range.insertNode(span);

            return span;
        } catch (error) {
            log.error('Error wrapping range in span:', error);
            return null;
        }
    }

    // Helper method to remove search highlight and restore original text
    removeSearchHighlight(highlightSpan) {
        try {
            const parent = highlightSpan.parentNode;
            if (parent) {
                // Move all child nodes out of the span
                while (highlightSpan.firstChild) {
                    parent.insertBefore(highlightSpan.firstChild, highlightSpan);
                }
                // Remove the empty span
                parent.removeChild(highlightSpan);
                // Normalize to merge adjacent text nodes
                parent.normalize();
            }
        } catch (error) {
            log.error('Error removing search highlight:', error);
        }
    }


    initializeSearchReset() {
        const searchWrapper = document.querySelector('.search-wrapper');
        if (searchWrapper && !searchWrapper.querySelector('.search-reset-btn')) {
            const resetBtn = document.createElement('button');
            resetBtn.className = 'search-reset-btn btn position-absolute';
            resetBtn.style.cssText = 'right: 40px; top: 50%; transform: translateY(-50%); z-index: 10; display: none; padding: 2px 8px; font-size: 18px;';
            resetBtn.innerHTML = '<i class="bi bi-x"></i>';
            resetBtn.setAttribute('title', 'Clear search');
            resetBtn.addEventListener('click', () => this.clearSearch());
            searchWrapper.appendChild(resetBtn);
        }
    }

    showSearchResetButton(show) {
        const resetBtn = document.querySelector('.search-reset-btn');
        if (resetBtn) {
            resetBtn.style.display = show ? 'block' : 'none';
        }
    }

    clearSearch() {
        const searchInput = document.getElementById('chapter-search');
        if (searchInput) {
            searchInput.value = '';
        }

        // Reset to table of contents
        this.readingInterface.tocManager.loadTableOfContents();
        this.showSearchResetButton(false);
        this.searchResults = [];
        this.currentQuery = '';
    }

    showSearchError(message) {
        const tocContainer = document.getElementById('toc-container');
        if (!tocContainer) return;

        tocContainer.innerHTML = `
            <div class="search-results">
                <div class="text-center py-4">
                    <i class="bi bi-exclamation-triangle text-warning fs-1"></i>
                    <p class="text-muted">${this.escapeHtml(message)}</p>
                </div>
            </div>
        `;
    }

    escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    escapeRegex(str) {
        return str.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    }
}