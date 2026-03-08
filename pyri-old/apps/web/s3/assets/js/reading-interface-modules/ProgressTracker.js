/**
 * ProgressTracker - Handles reading progress tracking and statistics
 */
export class ProgressTracker {
    constructor(readingInterface, readingApi) {
        this.readingInterface = readingInterface;
        this.readingApi = readingApi;
        this.progressData = {};
        this.startReadingTime = Date.now();
        this.totalWordsRead = 0;
        this.lastScrollPosition = 0;
        this.progressUpdateInterval = null;
        this.readingSessionActive = false;
        this.sessionRestartTimeout = null;

        // Word counting properties
        this.visibleWords = new Set();
        this.readWords = new Set();
        this.currentChapterWords = 0;
        this.bookWordCounts = new Map();
        this.chapterWordOffsets = new Map();
        this.totalBookWords = 0;
        this.chapterProgressData = new Map();
        this.progressMetaLoaded = false;

        // Reading speed throttling properties (from original)
        this.lastWordTrackingUpdate = null;

        // Scroll direction tracking (from original reading-interface.js)
        this.isScrollingUp = false;
        this.scrollDirection = 'down';
        this.lastScrollY = 0;
        this.scrollDirectionBuffer = [];

        // Position saving/restoration properties
        this.lastPositionSave = 0;
        this.positionRestorationComplete = false; // Flag to prevent saving before restoration

        // Initialize AppleRingsComponent
        this.appleRingsComponent = null;

        // Score calculation throttling (comprehension requires Persona API call)
        this.lastScoreUpdate = 0;
        this.SCORE_UPDATE_FREQUENCY = 30000; // Update scores every 30 seconds
        this.scoreUpdatePending = false;

        this.initProgressTracking();
    }

    initProgressTracking() {
        // Initialize AppleRingsComponent
        if (typeof AppleRingsComponent !== 'undefined') {
            this.appleRingsComponent = new AppleRingsComponent('appleRings', {
                size: 32,
                showTooltips: true,
                animated: true,
                mode: 'reading',
                colors: {
                    book: '#3B82F6',
                    chapter: '#F59E0B'
                }
            });
        }

        // Initialize progress bar UI elements
        this.progressBarElement = document.getElementById('reading-progress-bar');
        this.progressChapterText = document.getElementById('progress-chapter-text');
        this.progressTimeText = document.getElementById('progress-time-text');
        this.bookProgressLine = document.getElementById('book-progress-line');

        // Start progress tracking when user interacts with content
        this.startProgressSession();

        // Track scroll direction for progress calculation
        // NOTE: This is handled by EventManager's scroll handler which calls updateScrollDirection()
        // Removed duplicate scroll listener to prevent performance issues

        // Update progress bar on scroll (debounced)
        this.lastProgressBarUpdate = 0;
        this.progressBarUpdateInterval = null;

        // Preload word counts for initially loaded chapters
        setTimeout(() => {
            this.preloadChapterWordCounts();
        }, 1000); // Give chapters time to load

        // Pause progress tracking when tab is hidden to prevent memory/resource accumulation
        this.handleVisibilityChange = () => {
            if (document.hidden) {
                log.debug('[ProgressTracker] Tab hidden - pausing progress session');
                this.stopProgressSession();
            } else {
                log.debug('[ProgressTracker] Tab visible - resuming progress session');
                this.startProgressSession();
            }
        };
        document.addEventListener('visibilitychange', this.handleVisibilityChange);

        // Also clear performance buffer periodically to prevent memory accumulation
        this.performanceCleanupInterval = setInterval(() => {
            if (performance.getEntries().length > 500) {
                performance.clearResourceTimings();
                log.debug('[ProgressTracker] Cleared performance buffer');
            }
        }, 60000); // Check every minute
    }

    async loadProgressData() {
        try {
            // Use ReadingApi to get book info with progress data (includes comprehension_score and engagement_score)
            const data = await this.readingApi.readingInterfaceGet('get_book_info', this.readingInterface.bookId);
            
            if (data.success) {
                // Extract progress data from the book info response
                this.progressData = data.data.progress || {};
                await this.loadProgressMeta();
                this.updateProgressRings();
                this.preloadChapterProgress();
            }
        } catch (error) {
            log.warn('Could not load progress data:', error);
        }
    }

    async loadProgressMeta() {
        if (this.progressMetaLoaded) return;
        try {
            const data = await this.readingApi.readingInterfaceGet('get_progress_meta', this.readingInterface.bookId);
            if (data.success && data.data) {
                const chapterWordCounts = data.data.chapter_word_counts || [];
                this.bookWordCounts.clear();
                chapterWordCounts.forEach(item => {
                    if (item.chapter_number != null && item.word_count != null) {
                        this.bookWordCounts.set(parseInt(item.chapter_number, 10), parseInt(item.word_count, 10));
                    }
                });
                this.totalBookWords = parseInt(data.data.total_words || 0, 10);
                this.rebuildChapterOffsets();
                this.progressMetaLoaded = true;
                return;
            }
        } catch (error) {
            log.warn('Could not load progress meta:', error);
        }
        this.progressMetaLoaded = false;
    }

    rebuildChapterOffsets() {
        this.chapterWordOffsets.clear();
        let runningTotal = 0;
        const sortedChapters = Array.from(this.bookWordCounts.keys()).sort((a, b) => a - b);
        sortedChapters.forEach(chapterNumber => {
            this.chapterWordOffsets.set(chapterNumber, runningTotal);
            runningTotal += this.bookWordCounts.get(chapterNumber) || 0;
        });
        this.totalBookWords = runningTotal || this.totalBookWords || 0;
    }

    startProgressSession() {
        if (this.readingSessionActive) return;

        this.readingSessionActive = true;
        this.startReadingTime = Date.now();
        
        // Clear any existing restart timeout
        if (this.sessionRestartTimeout) {
            clearTimeout(this.sessionRestartTimeout);
            this.sessionRestartTimeout = null;
        }

        // Start periodic progress updates
        this.progressUpdateInterval = setInterval(() => {
            if (this.readingSessionActive) {
                this.updateReadingProgress();
            } else {
                // Session was stopped externally, clear the interval
                clearInterval(this.progressUpdateInterval);
                this.progressUpdateInterval = null;
            }
        }, 5000); // Update every 5 seconds

    }

    stopProgressSession() {
        if (!this.readingSessionActive) return;

        this.readingSessionActive = false;
        
        if (this.progressUpdateInterval) {
            clearInterval(this.progressUpdateInterval);
            this.progressUpdateInterval = null;
        }

        // Save final progress update
        this.updateReadingProgress();
        
    }

    restartProgressSession() {
        // Debounce session restart
        if (this.sessionRestartTimeout) {
            clearTimeout(this.sessionRestartTimeout);
        }

        this.sessionRestartTimeout = setTimeout(() => {
            if (!this.readingSessionActive) {
                this.startProgressSession();
            }
        }, 2000); // 2 second delay
    }

    updateScrollDirection() {
        const currentScrollY = this.readingInterface.getScrollTop();

        // Calculate scroll direction (from original reading-interface.js)
        const scrollDelta = currentScrollY - this.lastScrollY;

        // Add to direction buffer (keep last 3 scroll events to smooth out direction detection)
        this.scrollDirectionBuffer.push(scrollDelta);
        if (this.scrollDirectionBuffer.length > 3) {
            this.scrollDirectionBuffer.shift();
        }

        // Determine overall direction from buffer (sum of deltas)
        const totalDelta = this.scrollDirectionBuffer.reduce((sum, delta) => sum + delta, 0);

        // Only update direction if there's significant movement (>5px) to avoid noise from small scrolls
        if (Math.abs(totalDelta) > 5) {
            const newDirection = totalDelta > 0 ? 'down' : 'up';

            // Update direction properties
            if (newDirection !== this.scrollDirection) {
                this.scrollDirection = newDirection;
                this.isScrollingUp = (newDirection === 'up');
            }
        }

        this.lastScrollY = currentScrollY;

        // Restart session if user scrolls (indicates active reading)
        if (Math.abs(currentScrollY - this.lastScrollPosition) > 50) {
            this.restartProgressSession();
            this.lastScrollPosition = currentScrollY;
        }

        // Update progress bar (debounced to every 500ms)
        const now = Date.now();
        if (now - this.lastProgressBarUpdate > 500) {
            this.updateProgressBar();
            this.lastProgressBarUpdate = now;
        }
    }

    async updateReadingProgress() {
        if (!this.readingSessionActive) {
            return;
        }

        try {
            // Calculate reading time
            const currentTime = Date.now();
            const readingTimeSeconds = Math.floor((currentTime - this.startReadingTime) / 1000);

            // Ensure word counts are loaded (try again if not)
            if (this.bookWordCounts.size === 0) {
                this.preloadChapterWordCounts();
            }

            // Get chapter progress data for all visible chapters
            const chapterProgressData = this.getChapterProgressData();
            
            
            if (chapterProgressData.length === 0) {
                return;
            }

            // Calculate total words read across all chapters (like V1)
            const totalWordsRead = chapterProgressData.reduce((sum, chapter) => sum + chapter.words_read, 0);
            
            // Update cumulative total like V1 does - only increase if new total is higher
            const previousTotal = this.totalWordsRead || 0;
            if (totalWordsRead > previousTotal) {
                this.totalWordsRead = totalWordsRead;
            } else {
            }

            // Update progress data - send cumulative total like V1 (not individual chapter totals)
            const progressUpdate = {
                book_id: this.readingInterface.bookId,
                chapter_number: this.readingInterface.currentChapter,
                words_read: this.totalWordsRead, // Send cumulative total like V1
                scroll_position: this.readingInterface.getScrollTop(),
                reading_time_seconds: readingTimeSeconds,
                chapter_progress: chapterProgressData
            };

            // Check for new completions BEFORE server call (like V1)
            let hasNewCompletion = false;
            chapterProgressData.forEach(progressData => {
                const isNowCompleted = progressData.progress_percentage >= 80;
                const wasCompleted = this.chapterProgressData.get(progressData.chapter_number)?.is_completed || false;
                
                // Track if any chapter just became completed
                if (isNowCompleted && !wasCompleted) {
                    hasNewCompletion = true;
                }
            });

            // Send to server using original API format (includes completion data)
            await this.saveProgressToServer(progressUpdate, hasNewCompletion);
            
            // Also refresh progress data from authoritative source (get_book_info)
            await this.loadProgressData();
            
            // Update local progress data - only update reading time and words read, keep server progress_percentage
            this.progressData.reading_time_minutes = Math.floor(readingTimeSeconds / 60);
            this.progressData.words_read = this.totalWordsRead;
            
            // Update local chapter progress data with the latest values (like original)
            chapterProgressData.forEach(progressData => {
                const isNowCompleted = progressData.progress_percentage >= 80;
                
                this.chapterProgressData.set(progressData.chapter_number, {
                    words_read: progressData.words_read,
                    progress_percentage: progressData.progress_percentage,
                    reading_time_minutes: (this.chapterProgressData.get(progressData.chapter_number)?.reading_time_minutes || 0) + progressData.reading_time_minutes,
                    is_completed: isNowCompleted
                });
            });
            
            this.updateProgressRings();

        } catch (error) {
            log.error('Error updating reading progress:', error);
        }
    }

    calculateVisibleWords() {
        const visibleWords = new Set();
        const chapterContainers = document.querySelectorAll('.chapter-container');
        
        chapterContainers.forEach(container => {
            const rect = container.getBoundingClientRect();
            const windowHeight = window.innerHeight;
            
            // Check if container is in viewport
            if (rect.top < windowHeight && rect.bottom > 0) {
                const chapterNumber = parseInt(container.dataset.chapterNumber);
                const words = this.getWordsInContainer(container, chapterNumber);
                words.forEach(word => visibleWords.add(word));
            }
        });

        return visibleWords;
    }

    getWordsInContainer(container, chapterNumber) {
        const words = new Set();
        const textContent = container.textContent || container.innerText || '';
        // Use Unicode-aware word matching to handle Cyrillic and other non-English text
        const wordArray = textContent.match(/[\p{L}\p{N}]+/gu) || [];
        
        wordArray.forEach((word, index) => {
            const wordKey = `${chapterNumber}-${index}-${word.toLowerCase()}`;
            words.add(wordKey);
        });

        return words;
    }

    getNewlyReadWords(currentVisibleWords) {
        const newWords = new Set();
        
        currentVisibleWords.forEach(word => {
            if (!this.readWords.has(word)) {
                newWords.add(word);
            }
        });

        return newWords;
    }

    getChapterProgressData() {
        const chapterProgressData = [];
        const chapterContainers = document.querySelectorAll('.chapter-container[id^="chapter-"]');
        
        
        // Reading speed throttling (from original reading-interface.js)
        const currentTime = Date.now();
        if (!this.lastWordTrackingUpdate) {
            this.lastWordTrackingUpdate = currentTime;
        }
        
        // Calculate maximum words that could be read since last update
        const timeSinceLastUpdate = (currentTime - this.lastWordTrackingUpdate) / 1000 / 60; // minutes
        const userReadingSpeed = this.getUserReadingSpeedWPM();
        
        // Use environment-based throttle multiplier (from original)
        const throttleMultiplier = (typeof Environment !== 'undefined') ? 
            Environment.get('READING_THROTTLE_MULTIPLIER', 1) : 10; // Default 10x for testing like original
        const maxWordsIncrease = Math.floor(userReadingSpeed * timeSinceLastUpdate * throttleMultiplier);
        
        // Console logging for testing - show throttle multiplier and progress calculation
        

        chapterContainers.forEach(container => {
            const chapterMatch = container.id.match(/chapter-(\d+)/);
            if (!chapterMatch) return;

            const chapterNumber = parseInt(chapterMatch[1]);
            const chapterWordCount = this.bookWordCounts.get(chapterNumber) || 0;
            

            if (chapterWordCount > 0) {
                // Calculate how much of this chapter has been read based on scroll position
                const rect = container.getBoundingClientRect();
                const scrollTop = this.readingInterface.getScrollTop();
                const viewportHeight = window.innerHeight;
                const containerTop = rect.top + scrollTop;
                const containerBottom = containerTop + rect.height;

                // Calculate read progress based on viewport position
                let progressPercentage = 0;
                if (scrollTop + viewportHeight > containerTop) {
                    const readHeight = Math.max(0, Math.min(
                        scrollTop + viewportHeight - containerTop,
                        rect.height
                    ));
                    progressPercentage = Math.min(100, (readHeight / rect.height) * 100);
                }

                // Get existing progress for this chapter
                const existingProgress = this.chapterProgressData.get(chapterNumber) || {
                    words_read: 0,
                    progress_percentage: 0,
                    reading_time_minutes: 0
                };

                // Calculate new words read based on current scroll position
                const newWordsFromScroll = Math.floor((progressPercentage / 100) * chapterWordCount);

                // Scroll direction tracking (from original reading interface)
                let chapterWordsRead, chapterProgressPercentage;

                if (this.isScrollingUp) {
                    // When scrolling up, don't increase progress - maintain existing progress
                    chapterWordsRead = existingProgress.words_read;
                    chapterProgressPercentage = existingProgress.progress_percentage;
                } else {
                    // When scrolling down or initial load, allow progress to increase
                    chapterWordsRead = Math.max(existingProgress.words_read, newWordsFromScroll);
                    chapterProgressPercentage = Math.max(existingProgress.progress_percentage, progressPercentage);
                }

                // Include this chapter if there's progress to report OR if it has existing progress that needs to be maintained
                const hasProgressIncrease = chapterWordsRead > existingProgress.words_read || chapterProgressPercentage > existingProgress.progress_percentage;
                const hasExistingProgress = existingProgress.words_read > 0 || existingProgress.progress_percentage > 0;
                const isCurrentChapter = chapterNumber === this.readingInterface.currentChapter;
                
                if (hasProgressIncrease || (hasExistingProgress && isCurrentChapter)) {
                    // Estimate reading time for this session (incremental)
                    const totalReadingTime = Math.floor((Date.now() - this.startReadingTime) / 1000 / 60); // minutes
                    const sessionTimeForThisChapter = Math.max(0, Math.floor((chapterWordsRead - existingProgress.words_read) / (this.getUserReadingSpeedWPM() || 250) * 60));

                    chapterProgressData.push({
                        chapter_number: chapterNumber,
                        words_read: chapterWordsRead,
                        progress_percentage: Math.round(chapterProgressPercentage * 100) / 100, // Round to 2 decimal places
                        reading_time_minutes: Math.max(0, sessionTimeForThisChapter), // Only incremental time
                        is_completed: chapterProgressPercentage >= 80 // Add completion status for TOC updates
                    });
                }
            }
        });

        // Apply reading speed throttling (from original reading-interface.js)
        const totalWordsFromCurrentCalculation = chapterProgressData.reduce((sum, chapter) => sum + chapter.words_read, 0);
        const currentTotalWordsRead = this.totalWordsRead || 0;
        
        // Console logging for testing - show words read calculation
        
        if (totalWordsFromCurrentCalculation > currentTotalWordsRead) {
            const potentialIncrease = totalWordsFromCurrentCalculation - currentTotalWordsRead;
            
            if (maxWordsIncrease > 0) {
                // Limit the increase to realistic reading speed
                const actualIncrease = Math.min(potentialIncrease, maxWordsIncrease);
                const throttleRatio = actualIncrease / potentialIncrease;
                
                if (throttleRatio < 1) {
                    // Apply throttling by reducing each chapter's word count proportionally
                    
                    chapterProgressData.forEach(chapterData => {
                        const existingProgress = this.chapterProgressData.get(chapterData.chapter_number) || { words_read: 0 };
                        const wordIncrease = chapterData.words_read - existingProgress.words_read;
                        const throttledIncrease = Math.floor(wordIncrease * throttleRatio);
                        const throttledWordsRead = existingProgress.words_read + throttledIncrease;
                        
                        // Recalculate progress percentage based on throttled words
                        const chapterWordCount = this.bookWordCounts.get(chapterData.chapter_number) || 1;
                        const throttledProgressPercentage = Math.min(100, (throttledWordsRead / chapterWordCount) * 100);
                        
                        chapterData.words_read = throttledWordsRead;
                        chapterData.progress_percentage = Math.round(throttledProgressPercentage * 100) / 100;
                        chapterData.reading_time_minutes = Math.max(0, Math.floor(throttledIncrease / (userReadingSpeed || 250) * 60));
                    });
                }
                
                // Update the tracking timestamp
                this.lastWordTrackingUpdate = currentTime;
            } else {
                // If maxWordsIncrease is 0 (very fast scrolling), don't allow any progress increase
                
                // Reset all progress to existing values (no increase allowed)
                chapterProgressData.forEach(chapterData => {
                    const existingProgress = this.chapterProgressData.get(chapterData.chapter_number) || { 
                        words_read: 0, 
                        progress_percentage: 0, 
                        reading_time_minutes: 0 
                    };
                    chapterData.words_read = existingProgress.words_read;
                    chapterData.progress_percentage = existingProgress.progress_percentage;
                    chapterData.reading_time_minutes = 0; // No time increase for this update
                });
            }
        }

        return chapterProgressData;
    }

    calculateProgressPercentage(wordsRead) {
        // Get total words from all chapters
        const totalWords = Array.from(this.bookWordCounts.values()).reduce((sum, count) => sum + count, 0);
        
        if (totalWords === 0) return 0;
        
        return Math.min(100, Math.round((wordsRead / totalWords) * 100));
    }

    async saveProgressToServer(progressData, hasNewCompletion = false) {
        try {
            // Use URL query parameter format for update_reading_position
            const requestData = {
                book_id: progressData.book_id,
                chapter_number: progressData.chapter_number,
                words_read: progressData.words_read,
                scroll_position: progressData.scroll_position,
                reading_time_seconds: progressData.reading_time_seconds,
                chapter_progress: progressData.chapter_progress
            };
            
            // Use ReadingApi to update reading position
            const data = await this.readingApi.readingInterfacePost('update_reading_position', requestData);
            
            if (data.success) {
                // Don't update progress_percentage from update_reading_position - keep the original from get_book_info
                // The update_reading_position calculates progress differently and gives incorrect values
                
                // Update local completion status based on server response
                if (data.data && data.data.completed_chapters && Array.isArray(data.data.completed_chapters)) {
                    
                    // Update local chapter progress data with server completion decisions
                    data.data.completed_chapters.forEach(completedChapterNum => {
                        const existingData = this.chapterProgressData.get(completedChapterNum);
                        if (existingData) {
                            // Update completion status based on server response (not 80% threshold)
                            existingData.is_completed = true;
                            this.chapterProgressData.set(completedChapterNum, existingData);
                        }
                    });
                }
                
                // Update TOC completion status after successful progress update (like V1)
                if (this.readingInterface.tocManager) {
                    if (hasNewCompletion) {
                    }
                    this.readingInterface.tocManager.updateTOCCompletionStatus();
                }
                
            } else {
                log.warn('Failed to save progress:', data.message);
            }
        } catch (error) {
            // Extract meaningful error message from API client error structure
            const errorMessage = error?.error?.message || error?.message || 'Unknown error';
            const statusCode = error?.status;
            const responseBody = error?.body;

            if (statusCode) {
                log.warn(`Error saving progress to server (HTTP ${statusCode}):`, errorMessage);
            } else {
                log.warn('Error saving progress to server:', errorMessage);
            }

            if (responseBody) {
                log.error('Server response:', responseBody);
            }
        }
    }

    preloadChapterWordCounts() {
        if (this.progressMetaLoaded) {
            return;
        }
        // Calculate word counts for all currently loaded chapters
        const chapterContainers = document.querySelectorAll('.chapter-container[id^="chapter-"]');
        
        chapterContainers.forEach(container => {
            const chapterMatch = container.id.match(/chapter-(\d+)/);
            if (chapterMatch) {
                const chapterNumber = parseInt(chapterMatch[1]);
                const textContent = container.textContent || container.innerText || '';
                // Use Unicode-aware word counting to handle Cyrillic and other non-English text
                const wordCount = (textContent.match(/[\p{L}\p{N}]+/gu) || []).length;
                
                this.bookWordCounts.set(chapterNumber, wordCount);
            }
        });

        // Also try to get word counts from TOC if available (from reading interface)
        if (this.readingInterface.tableOfContents) {
            
            // Flatten the TOC structure to handle volumes and direct chapters
            const flattenTOC = (items) => {
                const flattened = [];
                items.forEach(item => {
                    if (item.type === 'volume' && item.children) {
                        // Add all chapters from this volume
                        flattened.push(...item.children);
                    } else if (item.number) {
                        // Direct chapter
                        flattened.push(item);
                    }
                });
                return flattened;
            };
            
            const flatTOC = flattenTOC(this.readingInterface.tableOfContents);
            flatTOC.forEach(chapter => {
                if (chapter.word_count && chapter.number && !this.bookWordCounts.has(chapter.number)) {
                    this.bookWordCounts.set(chapter.number, parseInt(chapter.word_count));
                }
            });
        } else {
        }
        
    }

    async preloadChapterProgress() {
        try {
            // Use ReadingApi to get chapter progress
            const data = await this.readingApi.readingInterfaceGet('get_chapter_progress', this.readingInterface.bookId);
            
            if (data.success && data.data) {
                // Handle both array and object responses - correct property is chapter_progress
                const progressArray = Array.isArray(data.data) ? data.data : (data.data.chapter_progress || []);
                if (Array.isArray(progressArray)) {
                    progressArray.forEach(chapterProgress => {
                        // Convert string percentages to numbers and ensure proper data types
                        const progressData = {
                            ...chapterProgress,
                            words_read: parseInt(chapterProgress.words_read) || 0,
                            progress_percentage: parseFloat(chapterProgress.progress_percentage) || 0,
                            reading_time_minutes: parseInt(chapterProgress.reading_time_minutes) || 0,
                            is_completed: Boolean(parseInt(chapterProgress.is_completed))
                        };
                        this.chapterProgressData.set(chapterProgress.chapter_number, progressData);
                    });
                } else {
                    log.warn('Progress data is not an array:', progressArray);
                }
            } else {
                log.warn('No progress data received from server');
            }
        } catch (error) {
            log.warn('Error preloading chapter progress:', error);
        }
    }

    getChapterProgress(chapterNumber) {
        return this.chapterProgressData.get(chapterNumber) || {
            chapter_number: chapterNumber,
            words_read: 0,
            progress_percentage: 0,
            reading_time_minutes: 0
        };
    }

    updateProgressRings() {
        if (!this.appleRingsComponent) return;

        const chapterProgress = this.getCurrentChapterScrollRatio();
        const bookProgress = this.getCurrentBookProgress(chapterProgress);

        this.appleRingsComponent.updateReadingProgress(
            bookProgress,
            chapterProgress * 100
        );

        // Also update progress bar
        this.updateProgressBar();
    }

    /**
     * Update the bottom progress bar UI (WS-3)
     */
    updateProgressBar() {
        if (!this.progressBarElement || !this.progressChapterText || !this.progressTimeText) {
            return;
        }

        const chapterNumber = this.readingInterface.currentChapter;
        const totalChapters = this.bookWordCounts.size || 1;

        // Get chapter progress percentage
        const chapterProgress = this.getCurrentChapterScrollRatio() * 100;

        // Calculate time remaining for current chapter
        const chapterWords = this.bookWordCounts.get(chapterNumber) || 0;
        const wordsRead = Math.floor((chapterProgress / 100) * chapterWords);
        const wordsRemaining = chapterWords - wordsRead;
        const readingSpeed = this.getUserReadingSpeedWPM() || 250;
        const minutesRemaining = Math.ceil(wordsRemaining / readingSpeed);

        // Format time remaining
        let timeText = '';
        if (minutesRemaining < 1) {
            timeText = '~1 min left';
        } else if (minutesRemaining < 60) {
            timeText = `~${minutesRemaining} min left`;
        } else {
            const hours = Math.floor(minutesRemaining / 60);
            const mins = minutesRemaining % 60;
            timeText = `~${hours}h ${mins}m left`;
        }

        // Update chapter progress text - use chapter title from TOC instead of EPUB sequence number
        const chapterTitle = this.readingInterface.getChapterTitle({ chapter_number: chapterNumber }) || `Chapter ${chapterNumber}`;
        this.progressChapterText.textContent = `${chapterTitle} · ${Math.round(chapterProgress)}%`;
        this.progressTimeText.textContent = timeText;

        // Update book-level progress line
        if (this.bookProgressLine) {
            const bookProgress = this.getCurrentBookProgress(chapterProgress / 100);
            this.bookProgressLine.style.width = `${bookProgress}%`;
        }
    }

    getCurrentChapterScrollRatio() {
        const chapterNumber = this.readingInterface.currentChapter;
        const chapterContainer = document.getElementById(`chapter-${chapterNumber}`);
        if (chapterContainer) {
            const containerRect = chapterContainer.getBoundingClientRect();
            const scrollTop = this.readingInterface.getScrollTop();
            const containerTop = containerRect.top + scrollTop;
            const chapterHeight = chapterContainer.offsetHeight;
            const positionInChapter = Math.max(0, scrollTop - containerTop);
            return chapterHeight > 0 ? Math.min(1, Math.max(0, positionInChapter / chapterHeight)) : 0;
        }

        const savedPosition = this.progressData.reading_position;
        if (savedPosition && savedPosition.chapter === chapterNumber && savedPosition.relativePosition != null) {
            return Math.min(1, Math.max(0, savedPosition.relativePosition));
        }

        return 0;
    }

    getCurrentBookProgress(chapterRatio) {
        if (!this.progressMetaLoaded || !this.totalBookWords) {
            return 0;
        }

        const chapterNumber = this.readingInterface.currentChapter;
        const chapterWords = this.bookWordCounts.get(chapterNumber) || 0;
        const wordsBefore = this.chapterWordOffsets.get(chapterNumber) || 0;
        const currentWords = wordsBefore + (chapterWords * chapterRatio);
        return Math.min(100, Math.max(0, (currentWords / this.totalBookWords) * 100));
    }

    /**
     * Trigger a background score calculation update (throttled to every 30 seconds)
     */
    triggerScoreUpdate() {
        const now = Date.now();

        // Don't trigger if already pending or within throttle window
        if (this.scoreUpdatePending) return;
        if (now - this.lastScoreUpdate < this.SCORE_UPDATE_FREQUENCY) return;

        this.scoreUpdatePending = true;

        // Fetch scores in background
        this.fetchComprehensionEngagementScores()
            .then(scores => {
                if (scores) {
                    // Update local cache with new scores (already in 0-100 format from API)
                    this.progressData.comprehension_score = scores.comprehension / 100; // Store as 0-1
                    this.progressData.engagement_score = scores.engagement / 100;

                    // Update rings immediately with new scores
                    if (this.appleRingsComponent) {
                        const progressPercentage = this.progressData.progress_percentage || 0;
                        this.appleRingsComponent.updateProgress(
                            progressPercentage,
                            scores.comprehension,
                            scores.engagement
                        );
                    }

                    log.debug('[ProgressTracker] Scores updated:', scores);
                }
            })
            .catch(error => {
                log.warn('[ProgressTracker] Could not fetch scores:', error);
            })
            .finally(() => {
                this.scoreUpdatePending = false;
                this.lastScoreUpdate = Date.now();
            });
    }

    /**
     * Fetch comprehension and engagement scores from the server
     * @returns {Promise<{comprehension: number, engagement: number}|null>}
     */
    async fetchComprehensionEngagementScores() {
        try {
            const data = await this.readingApi.readingInterfaceGet(
                'calculate_scores',
                this.readingInterface.bookId
            );

            if (data.success) {
                return {
                    comprehension: data.data.comprehension_score || 0,
                    engagement: data.data.engagement_score || 0,
                    metrics: data.data.metrics || null
                };
            }
        } catch (error) {
            log.warn('[ProgressTracker] Could not fetch scores:', error);
        }

        return null;
    }

    formatReadingTime(minutes) {
        if (minutes < 60) {
            return `${minutes}m`;
        } else {
            const hours = Math.floor(minutes / 60);
            const remainingMinutes = minutes % 60;
            return `${hours}h ${remainingMinutes}m`;
        }
    }

    getUserReadingSpeedWPM() {
        // Return current session reading speed or default
        return this.progressData.reading_speed_wpm || 200; // Default 200 WPM
    }

    getEstimatedReadingTime(wordCount) {
        const readingSpeed = this.getUserReadingSpeedWPM();
        const minutes = Math.ceil(wordCount / readingSpeed);
        return this.formatReadingTime(minutes);
    }

    // Chapter-specific progress methods
    updateChapterProgress(chapterNumber) {
        const chapterContainer = document.querySelector(`[data-chapter-number="${chapterNumber}"]`);
        if (!chapterContainer) return;

        const rect = chapterContainer.getBoundingClientRect();
        const windowHeight = window.innerHeight;
        
        // Calculate how much of the chapter is visible/read
        let visibilityRatio = 0;
        
        if (rect.top < 0 && rect.bottom > windowHeight) {
            // Chapter spans entire viewport
            visibilityRatio = 1;
        } else if (rect.top >= 0 && rect.bottom <= windowHeight) {
            // Chapter fully visible
            visibilityRatio = 1;
        } else if (rect.top < windowHeight && rect.bottom > 0) {
            // Chapter partially visible
            const visibleHeight = Math.min(rect.bottom, windowHeight) - Math.max(rect.top, 0);
            visibilityRatio = Math.max(0, visibleHeight / rect.height);
        }

        // Update chapter progress data
        const chapterProgress = this.getChapterProgress(chapterNumber);
        chapterProgress.visibility_ratio = visibilityRatio;
        chapterProgress.last_viewed = new Date().toISOString();
        
        this.chapterProgressData.set(chapterNumber, chapterProgress);
    }

    getBookStatistics() {
        const totalWords = Array.from(this.bookWordCounts.values()).reduce((sum, count) => sum + count, 0);
        const totalChapters = this.bookWordCounts.size;
        const completedChapters = Array.from(this.chapterProgressData.values())
            .filter(chapter => chapter.progress_percentage >= 80).length;

        return {
            total_words: totalWords,
            total_chapters: totalChapters,
            completed_chapters: completedChapters,
            words_read: this.progressData.words_read || 0,
            progress_percentage: this.progressData.progress_percentage || 0,
            reading_speed_wpm: this.progressData.reading_speed_wpm || 0,
            reading_time_minutes: this.progressData.reading_time_minutes || 0,
            estimated_time_remaining: this.getEstimatedReadingTime(totalWords - (this.progressData.words_read || 0))
        };
    }

    // Get all chapter completion data for TOC updates (includes all chapters, not just current progress)
    getAllChapterCompletionData() {
        const allChapterData = [];
        
        // Add data for all chapters that have progress stored
        for (const [chapterNumber, progressData] of this.chapterProgressData.entries()) {
            allChapterData.push({
                chapter_number: chapterNumber,
                words_read: progressData.words_read || 0,
                progress_percentage: progressData.progress_percentage || 0,
                reading_time_minutes: progressData.reading_time_minutes || 0,
                is_completed: progressData.is_completed || false
            });
        }
        
        return allChapterData;
    }

    // Called when new chapters are loaded (from ChapterManager)
    onChapterLoaded(chapterNumber) {
        // Update word counts for the newly loaded chapter
        const chapterContainer = document.querySelector(`#chapter-${chapterNumber}`);
        if (chapterContainer) {
            const textContent = chapterContainer.textContent || chapterContainer.innerText || '';
            // Use Unicode-aware word counting to handle Cyrillic and other non-English text
            const wordCount = (textContent.match(/[\p{L}\p{N}]+/gu) || []).length;
            
            this.bookWordCounts.set(chapterNumber, wordCount);
        }
    }

    // Save reading position to localStorage and database for cross-device sync
    saveReadingPosition() {
        // Skip saving until position restoration is complete to prevent overwriting saved position
        if (!this.positionRestorationComplete) {
            return;
        }
        
        // Calculate position relative to current chapter for infinite scroll compatibility
        const chapterContainer = document.getElementById(`chapter-${this.readingInterface.currentChapter}`);
        let relativePosition = 0;
        
        if (chapterContainer) {
            const containerRect = chapterContainer.getBoundingClientRect();
            const scrollTop = this.readingInterface.getScrollTop();
            const containerTop = containerRect.top + scrollTop;

            // Calculate how far into the chapter we are (0 = start, 1 = end)
            const chapterHeight = chapterContainer.offsetHeight;
            const positionInChapter = Math.max(0, scrollTop - containerTop);
            relativePosition = chapterHeight > 0 ? positionInChapter / chapterHeight : 0;
        }

        const readingData = {
            chapter: this.readingInterface.currentChapter,
            scrollY: this.readingInterface.getScrollTop(),
            relativePosition: relativePosition,
            loadedChapters: Array.from(this.readingInterface.chapterManager.loadedChapters || []),
            viewportHeight: window.innerHeight,
            chapterHeight: chapterContainer ? chapterContainer.offsetHeight : 0
        };
        
        // Save to localStorage as immediate fallback
        localStorage.setItem(`reading_position_${this.readingInterface.bookId}`, JSON.stringify({
            ...readingData,
            bookId: this.readingInterface.bookId,
            timestamp: Date.now()
        }));
        
        // Save to database via progress update (debounced)
        if (this.savePositionTimeout) {
            clearTimeout(this.savePositionTimeout);
        }
        
        this.savePositionTimeout = setTimeout(async () => {
            try {
                // Use OpenAPI client to update progress with position data
                const readingApi = new window.PyriAPIClient.ReadingApi(window.PyriAPIClient.ApiClient.instance);
                
                const progressData = {
                    book_id: this.readingInterface.bookId,
                    current_page: this.readingInterface.currentChapter,
                    progress_percentage: this.progressData.progress_percentage || 0,
                    current_chapter_id: this.readingInterface.currentChapter,
                    current_chapter_title: this.readingInterface.getChapterTitle({ chapter_number: this.readingInterface.currentChapter }),
                    session_time_minutes: Math.floor(this.sessionTimeSeconds / 60),
                    reading_position: readingData
                };
                
                await readingApi.readingInterfacePost('update_progress', progressData);
            } catch (error) {
                log.warn('Failed to save position to server:', error);
            }
        }, 3000); // Debounce 3 seconds
    }

    // Restore reading position from database first, fallback to localStorage
    async restoreReadingPosition() {
        try {
            // Try to get position from API first
            let readingData = null;
            let fromServer = false;
            
            try {
                // Use OpenAPI client to get book info
                const readingApi = new window.PyriAPIClient.ReadingApi(window.PyriAPIClient.ApiClient.instance);
                const response = await readingApi.readingInterfaceGet('get_book_info', this.readingInterface.bookId);
                
                if (response.data?.progress?.reading_position) {
                    readingData = {
                        ...response.data.progress.reading_position,
                        bookId: this.readingInterface.bookId,
                        timestamp: response.data.progress.last_position_update ? 
                            new Date(response.data.progress.last_position_update).getTime() : Date.now()
                    };
                    fromServer = true;
                }
            } catch (apiError) {
                log.warn('Failed to get position from server:', apiError);
            }
            
            // Fallback to localStorage if API fails or no server data
            if (!readingData) {
                const savedData = localStorage.getItem(`reading_position_${this.readingInterface.bookId}`);
                if (savedData) {
                    readingData = JSON.parse(savedData);
                }
            }
            
            if (!readingData) {
                this.positionRestorationComplete = true;
                return;
            }
            
            // Check if position is recent (within 7 days for server data, 24 hours for local)
            const maxAge = fromServer ? 7 * 24 * 60 * 60 * 1000 : 24 * 60 * 60 * 1000;
            const isRecent = Date.now() - readingData.timestamp < maxAge;
            
            if (!isRecent) {
                this.positionRestorationComplete = true;
                return;
            }
            
            // Restore position
            if (readingData.chapter !== this.readingInterface.currentChapter) {
                await this.readingInterface.chapterManager.loadChapterWithInfiniteScroll(readingData.chapter);
                this.readingInterface.currentChapter = readingData.chapter;
            }
            
            await new Promise(resolve => setTimeout(resolve, 500));
            
            const chapterContainer = document.getElementById(`chapter-${readingData.chapter}`);
            if (chapterContainer && readingData.relativePosition !== undefined) {
                const containerRect = chapterContainer.getBoundingClientRect();
                const scrollTop = this.readingInterface.getScrollTop();
                const containerTop = containerRect.top + scrollTop;

                const chapterHeight = chapterContainer.offsetHeight;
                const targetScrollPosition = containerTop + (chapterHeight * readingData.relativePosition);

                this.readingInterface.scrollToPosition(targetScrollPosition);
            } else if (readingData.scrollY) {
                // Fallback to absolute position
                this.readingInterface.scrollToPosition(readingData.scrollY);
            }
            
        } catch (error) {
            log.error('Error restoring reading position:', error);
        } finally {
            this.positionRestorationComplete = true;
        }
    }

    // Cleanup method
    destroy() {
        this.stopProgressSession();

        if (this.sessionRestartTimeout) {
            clearTimeout(this.sessionRestartTimeout);
        }

        // Clean up visibility change listener
        if (this.handleVisibilityChange) {
            document.removeEventListener('visibilitychange', this.handleVisibilityChange);
        }

        // Clean up performance cleanup interval
        if (this.performanceCleanupInterval) {
            clearInterval(this.performanceCleanupInterval);
        }

        // Clear any pending save timeout
        if (this.savePositionTimeout) {
            clearTimeout(this.savePositionTimeout);
        }
    }
}
