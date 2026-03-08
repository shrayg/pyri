/**
 * ThoughtCaptureManager - Handles real-time thought capture prompts via Socket.IO
 *
 * Listens for chat:thought_capture events from the microservice and displays
 * contextual prompts to encourage deeper note-taking.
 */
export class ThoughtCaptureManager {
    constructor(readingInterface) {
        this.readingInterface = readingInterface;
        this.activeIndicators = new Map(); // Track active margin indicators
        this.breathingOrbTimer = null; // Timer for breathing orb timeout
        this.breathingOrbVisible = false;
        this.sceneCheckpoints = []; // Track current scene checkpoints
        this.thinkingTimeouts = new Map(); // Track thinking indicator timeouts (90s auto-hide)

        // Socket.IO has been removed - thought capture now works via HTTP polling
    }

    /**
     * Handle incoming thought capture event (now called via HTTP polling, not Socket.IO)
     * @param {Object} data - Event data
     * @param {string} data.message - The AI's response message
     * @param {string} data.highlightId - ID of the associated highlight
     * @param {Array} data.sceneCheckpoints - Array of scene checkpoint objects
     */
    handleThoughtCaptureEvent(data) {
        log.info('ThoughtCaptureManager: Received thought capture event:', data);

        // Play notification chime to alert user
        this.readingInterface.audioManager?.playChime();

        // Flash chat tab to draw attention
        this.flashChatTab();

        // Append the AI message to the chat pane with highlight animation
        if (data.message) {
            const messageEl = this.appendChatMessage(data.message, 'assistant');
            if (messageEl) {
                messageEl.classList.add('notification-highlight');
                setTimeout(() => messageEl.classList.remove('notification-highlight'), 2000);
            }
        }

        // Update scene checkpoints if provided
        if (data.sceneCheckpoints && Array.isArray(data.sceneCheckpoints)) {
            this.updateSceneCheckpoints(data.sceneCheckpoints);
        }

        // Find the highlight element for positioning
        const highlightElement = document.querySelector(`[data-highlight-id="${data.highlightId}"]`);

        if (!highlightElement) {
            log.warn('ThoughtCaptureManager: Highlight element not found:', data.highlightId);
            // Still open chat pane even if highlight not found
            this.openChatPane();
            return;
        }

        // Note: We no longer scroll to the highlight here - the thinking indicator
        // in the chat pane shows the highlight/note text instead

        // Display the margin indicator
        this.displayMarginIndicator(highlightElement, data);

        // Open the right pane to show chat
        this.openChatPane();
    }

    /**
     * Append a message to the chat pane
     * @param {string} message - The message text
     * @param {string} role - 'user' or 'assistant'
     */
    appendChatMessage(message, role = 'assistant') {
        const chatMessages = document.querySelector('.pyri-chat-messages');
        if (!chatMessages) {
            log.warn('ThoughtCaptureManager: Chat messages container not found');
            return null;
        }

        // Create message element matching existing chat styling
        const messageDiv = document.createElement('div');
        messageDiv.className = `pyri-message ${role === 'assistant' ? 'ai' : 'human'}`;

        const messageBubble = document.createElement('div');
        messageBubble.className = 'pyri-message-bubble';
        messageBubble.textContent = message;

        messageDiv.appendChild(messageBubble);
        chatMessages.appendChild(messageDiv);

        // Scroll to bottom
        chatMessages.scrollTop = chatMessages.scrollHeight;

        log.info('ThoughtCaptureManager: Message appended to chat:', message);
        return messageDiv;
    }

    /**
     * Flash chat tab to draw user attention
     */
    flashChatTab() {
        const chatTab = document.querySelector('.pane-tab[data-target="chat-tab"]');
        if (chatTab) {
            chatTab.classList.add('tab-attention');
            setTimeout(() => chatTab.classList.remove('tab-attention'), 2000);
            log.info('ThoughtCaptureManager: Chat tab flashed');
        }
    }

    /**
     * Highlight annotation in content using existing pulse-highlight pattern
     * @param {string} highlightId - The highlight ID to highlight
     */
    highlightAnnotation(highlightId) {
        const highlightEl = document.querySelector(`[data-highlight-id="${highlightId}"]`);
        if (highlightEl) {
            // Scroll the annotation into view
            highlightEl.scrollIntoView({ behavior: 'smooth', block: 'center' });

            // Add pulse highlight animation
            highlightEl.classList.add('pulse-highlight');
            setTimeout(() => highlightEl.classList.remove('pulse-highlight'), 2000);

            log.info('ThoughtCaptureManager: Annotation highlighted:', highlightId);
        }
    }

    /**
     * Display margin insight indicator next to the highlight
     * @param {HTMLElement} highlightElement - The highlight element
     * @param {Object} data - Event data
     */
    displayMarginIndicator(highlightElement, data) {
        // Check if indicator already exists for this highlight
        const existingIndicator = document.querySelector(`.margin-insight-indicator[data-highlight-id="${data.highlightId}"]`);
        if (existingIndicator) {
            // Refresh the existing indicator (reset animation)
            existingIndicator.classList.remove('visible');
            setTimeout(() => {
                existingIndicator.classList.add('visible');
            }, 10);
            return;
        }

        // Create new margin indicator
        const indicator = document.createElement('div');
        indicator.className = 'margin-insight-indicator conceptual active visible';
        indicator.dataset.highlightId = data.highlightId;
        indicator.dataset.noteId = data.noteId;

        // Add ripple effect
        const ripple = document.createElement('div');
        ripple.className = 'indicator-ripple';
        ripple.style.cssText = 'position: absolute; left: 50%; top: 50%; transform: translate(-50%, -50%); width: 3px; height: 3px; pointer-events: none;';
        indicator.appendChild(ripple);

        // Position the indicator
        this.positionMarginIndicator(indicator, highlightElement);

        // Add click handler to scroll to note in chat panel
        indicator.addEventListener('click', () => {
            this.handleIndicatorClick(data);
        });

        // Add to DOM
        document.body.appendChild(indicator);

        // Track active indicator
        this.activeIndicators.set(data.highlightId, indicator);

        // Auto-remove after 30 seconds
        setTimeout(() => {
            this.removeMarginIndicator(data.highlightId);
        }, 30000);
    }

    /**
     * Position margin indicator relative to highlight element
     * @param {HTMLElement} indicator - The indicator element
     * @param {HTMLElement} highlightElement - The highlight element
     */
    positionMarginIndicator(indicator, highlightElement) {
        const rect = highlightElement.getBoundingClientRect();
        const scrollTop = window.pageYOffset || document.documentElement.scrollTop;

        // Position indicator in the margin (left side of highlight)
        const top = rect.top + scrollTop + (rect.height / 2);
        const left = rect.left - 20; // 20px to the left of highlight

        indicator.style.position = 'absolute';
        indicator.style.top = `${top}px`;
        indicator.style.left = `${left}px`;
    }

    /**
     * Remove margin indicator
     * @param {string} highlightId - Highlight ID
     */
    removeMarginIndicator(highlightId) {
        const indicator = this.activeIndicators.get(highlightId);
        if (indicator) {
            indicator.classList.add('fade-out');
            setTimeout(() => {
                indicator.remove();
                this.activeIndicators.delete(highlightId);
            }, 500);
        }
    }

    /**
     * Handle indicator click - scroll to chat message
     * @param {Object} data - Event data
     */
    handleIndicatorClick(data) {
        // Open right pane if not already open
        this.openChatPane();

        // Scroll to the relevant chat message if possible
        // (Implementation depends on chat component structure)
        log.info('ThoughtCaptureManager: Indicator clicked, scrolling to chat message');
    }

    /**
     * Open chat pane in right sidebar and scroll to bottom
     */
    openChatPane() {
        const rightPane = document.getElementById('right-pane');
        const wasCollapsed = rightPane && rightPane.classList.contains('collapsed');

        if (wasCollapsed) {
            // Click the chat tab to open it
            const chatTab = document.querySelector('.pane-tab[data-target="chat-tab"]');
            if (chatTab) {
                chatTab.click();
            }
        } else {
            // Pane is already open, make sure chat tab is active
            const chatTab = document.querySelector('.pane-tab[data-target="chat-tab"]');
            if (chatTab && !chatTab.classList.contains('active')) {
                chatTab.click();
            }
        }

        // Scroll chat to bottom after a small delay to ensure DOM is updated
        setTimeout(() => {
            this.scrollChatToBottom();
        }, wasCollapsed ? 150 : 50);
    }

    /**
     * Scroll chat messages container to the bottom
     */
    scrollChatToBottom() {
        const chatMessages = document.querySelector('.pyri-chat-messages');
        if (chatMessages) {
            chatMessages.scrollTop = chatMessages.scrollHeight;
        }
    }

    /**
     * Show breathing orb in selection toolbar
     * Called after creating a highlight/note
     * @param {number} duration - Duration in milliseconds (default: 10000ms = 10s)
     */
    showBreathingOrb(duration = 10000) {
        const toolbar = document.getElementById('pyri-selection-toolbar');
        if (!toolbar) return;

        // Find or create breathing orb element
        let orb = toolbar.querySelector('.pyri-breathing-orb');
        if (!orb) {
            // Create orb if it doesn't exist
            orb = document.createElement('div');
            orb.className = 'pyri-breathing-orb ms-0';
            toolbar.appendChild(orb);
        }

        // Show the orb
        orb.style.display = 'block';
        orb.classList.add('active');
        this.breathingOrbVisible = true;

        // Clear existing timer if any (debounce)
        if (this.breathingOrbTimer) {
            clearTimeout(this.breathingOrbTimer);
        }

        // Set new timer to hide after duration
        this.breathingOrbTimer = setTimeout(() => {
            this.hideBreathingOrb();
        }, duration);

        log.info(`ThoughtCaptureManager: Breathing orb shown for ${duration}ms`);
    }

    /**
     * Hide breathing orb in selection toolbar
     */
    hideBreathingOrb() {
        const toolbar = document.getElementById('pyri-selection-toolbar');
        if (!toolbar) return;

        const orb = toolbar.querySelector('.pyri-breathing-orb');
        if (orb) {
            orb.style.display = 'none';
            orb.classList.remove('active');
        }

        this.breathingOrbVisible = false;
        this.breathingOrbTimer = null;

        log.info('ThoughtCaptureManager: Breathing orb hidden');
    }

    /**
     * Reset breathing orb timer (debounce)
     * Called when user creates another highlight/note within the timeout period
     */
    resetBreathingOrbTimer() {
        if (this.breathingOrbVisible) {
            this.showBreathingOrb(); // Reset to 10 seconds
        }
    }

    /**
     * Update scene checkpoints and refresh UI
     * @param {Array} checkpoints - Array of checkpoint objects {objective, status}
     */
    updateSceneCheckpoints(checkpoints) {
        log.info('ThoughtCaptureManager: Updating scene checkpoints:', checkpoints);

        // Validate checkpoints array
        if (!Array.isArray(checkpoints)) {
            log.warn('ThoughtCaptureManager: Invalid checkpoints array');
            return;
        }

        // Store checkpoints
        this.sceneCheckpoints = checkpoints;

        // Render the checkpoints UI
        this.renderSceneCheckpoints();

        // Show the checkpoints container if we have checkpoints
        const container = document.getElementById('scene-checkpoints-container');
        if (container) {
            container.style.display = this.sceneCheckpoints.length > 0 ? 'block' : 'none';
        }
    }

    /**
     * Show a success message when a scene is completed
     * Displays in the scene-checkpoints-container and auto-hides after 10 seconds
     */
    showSceneCompletedMessage() {
        log.info('ThoughtCaptureManager: Scene completed!');

        const container = document.getElementById('scene-checkpoints-container');
        if (!container) {
            log.warn('ThoughtCaptureManager: Scene checkpoints container not found');
            return;
        }

        // Make sure container is visible
        container.style.display = 'block';

        // Find or create the list container
        let listContainer = container.querySelector('.scene-checkpoints-list');
        if (!listContainer) {
            listContainer = document.createElement('div');
            listContainer.className = 'scene-checkpoints-list';
            container.appendChild(listContainer);
        }

        // Show success message
        listContainer.innerHTML = `
            <div class="scene-completed-success" style="text-align: center; padding: 20px;">
                <i class="bi bi-check-circle-fill" style="font-size: 2rem; color: #28a745;"></i>
                <p class="mb-0 mt-2" style="color: #28a745; font-weight: 500;">Scene Completed!</p>
                <p class="text-muted small mb-0">Great job capturing your thoughts.</p>
            </div>
        `;

        // Clear checkpoints since scene is done
        this.sceneCheckpoints = [];

        // Auto-hide after 10 seconds
        setTimeout(() => {
            if (container) {
                container.style.display = 'none';
                // Reset to empty state
                if (listContainer) {
                    listContainer.innerHTML = `
                        <div class="scene-checkpoints-empty">
                            <i class="bi bi-clipboard-check"></i>
                            <p class="mb-0">No active checkpoints</p>
                        </div>
                    `;
                }
            }
        }, 10000);
    }

    /**
     * Render scene checkpoints in the UI
     */
    renderSceneCheckpoints() {
        const listContainer = document.querySelector('.scene-checkpoints-list');
        if (!listContainer) {
            log.warn('ThoughtCaptureManager: Scene checkpoints list container not found');
            return;
        }

        // Clear existing content
        listContainer.innerHTML = '';

        // If no checkpoints, show empty state
        if (this.sceneCheckpoints.length === 0) {
            listContainer.innerHTML = `
                <div class="scene-checkpoints-empty">
                    <i class="bi bi-clipboard-check"></i>
                    <p class="mb-0">No active checkpoints</p>
                </div>
            `;
            return;
        }

        // Render each checkpoint
        this.sceneCheckpoints.forEach((checkpoint, index) => {
            const checkpointItem = this.createCheckpointElement(checkpoint, index);
            listContainer.appendChild(checkpointItem);
        });

        log.info(`ThoughtCaptureManager: Rendered ${this.sceneCheckpoints.length} checkpoints`);
    }

    /**
     * Create a single checkpoint DOM element
     * @param {Object} checkpoint - Checkpoint object {objective, status}
     * @param {number} index - Checkpoint index
     * @returns {HTMLElement} The checkpoint element
     */
    createCheckpointElement(checkpoint, index) {
        const div = document.createElement('div');
        div.className = `checkpoint-item status-${checkpoint.status}`;
        div.dataset.checkpointIndex = index;

        // Determine icon based on status
        let iconClass = 'bi-circle';
        if (checkpoint.status === 'in_progress') {
            iconClass = 'bi-circle-fill';
        } else if (checkpoint.status === 'completed') {
            iconClass = 'bi-check-circle-fill';
        }

        // Create icon
        const icon = document.createElement('i');
        icon.className = `bi ${iconClass} checkpoint-icon`;

        // Create text
        const text = document.createElement('span');
        text.className = 'checkpoint-text';
        text.textContent = checkpoint.objective;

        // Assemble
        div.appendChild(icon);
        div.appendChild(text);

        return div;
    }

    /**
     * Handle thinking state changes for a highlight
     * Shows/hides subtle thinking indicators next to the highlight and in the notes panel
     * @param {number} highlightId - The highlight ID
     * @param {boolean} thinking - Whether AI is currently thinking
     */
    handleThinkingState(highlightId, thinking) {
        log.info(`ThoughtCaptureManager: Thinking state for highlight ${highlightId}: ${thinking}`);

        if (thinking) {
            this.showThinkingIndicators(highlightId);
        } else {
            this.hideThinkingIndicators(highlightId);
        }
    }

    /**
     * Show thinking indicators for a highlight
     * @param {number} highlightId - The highlight ID
     */
    showThinkingIndicators(highlightId) {
        // Clear any existing timeout for this highlight
        if (this.thinkingTimeouts.has(highlightId)) {
            clearTimeout(this.thinkingTimeouts.get(highlightId));
        }

        // Start breathing orb animation
        this.startBreathingOrb();

        // Get highlight text and note text from the DOM
        const highlightEl = document.querySelector(`[data-highlight-id="${highlightId}"]`);
        const highlightText = highlightEl?.dataset.selectedText || highlightEl?.textContent || '';

        // Try to get note text from the note element or floating note
        let noteText = '';
        const noteEl = document.querySelector(`.note-item[data-highlight-id="${highlightId}"] .note-text`);
        if (noteEl) {
            noteText = noteEl.textContent || '';
        } else {
            // Try floating note
            const floatingNote = document.querySelector(`.floating-note[data-highlight-id="${highlightId}"] .note-text-content`);
            if (floatingNote) {
                noteText = floatingNote.textContent || '';
            }
        }

        // Show indicator next to the highlight in the text
        this.showHighlightThinkingIndicator(highlightId);

        // Show indicator in the chat tab with highlight/note context
        this.showChatThinkingIndicator(highlightId, highlightText, noteText);

        // Set 90-second timeout to auto-hide indicators (in case we never get thinking:false)
        const timeout = setTimeout(() => {
            log.info(`ThoughtCaptureManager: Auto-hiding thinking indicators for highlight ${highlightId} (90s timeout)`);
            this.removeThinkingIndicators(highlightId);
        }, 90000);
        this.thinkingTimeouts.set(highlightId, timeout);
    }

    /**
     * Hide thinking indicators for a highlight (with 10s delay to keep showing context)
     * @param {number} highlightId - The highlight ID
     */
    hideThinkingIndicators(highlightId) {
        // Clear the 90s safety timeout if it exists
        if (this.thinkingTimeouts.has(highlightId)) {
            clearTimeout(this.thinkingTimeouts.get(highlightId));
        }

        // Keep showing for 10 more seconds before actually removing
        const delayedTimeout = setTimeout(() => {
            this.removeThinkingIndicators(highlightId);
        }, 10000);
        this.thinkingTimeouts.set(highlightId, delayedTimeout);
    }

    /**
     * Actually remove thinking indicators from DOM
     * @param {number} highlightId - The highlight ID
     */
    removeThinkingIndicators(highlightId) {
        // Clear the timeout
        if (this.thinkingTimeouts.has(highlightId)) {
            clearTimeout(this.thinkingTimeouts.get(highlightId));
            this.thinkingTimeouts.delete(highlightId);
        }

        // Remove indicator from highlight
        const highlightIndicator = document.querySelector(`.thinking-indicator-highlight[data-highlight-id="${highlightId}"]`);
        if (highlightIndicator) {
            highlightIndicator.classList.add('fade-out');
            setTimeout(() => highlightIndicator.remove(), 300);
        }

        // Remove indicator from chat pane
        const chatIndicator = document.querySelector(`.thinking-indicator-chat[data-highlight-id="${highlightId}"]`);
        if (chatIndicator) {
            chatIndicator.classList.add('fade-out');
            setTimeout(() => chatIndicator.remove(), 300);
        }

        // Stop breathing orb if no more active thinking indicators
        if (this.thinkingTimeouts.size === 0) {
            this.stopBreathingOrb();
        }
    }

    /**
     * Start the breathing orb animation (all orbs including external)
     */
    startBreathingOrb() {
        document.querySelectorAll('.pyri-breathing-orb').forEach(orb => {
            orb.classList.add('active');
        });
    }

    /**
     * Stop the breathing orb animation (all orbs including external)
     */
    stopBreathingOrb() {
        document.querySelectorAll('.pyri-breathing-orb').forEach(orb => {
            orb.classList.remove('active');
        });
    }

    /**
     * Show thinking indicator next to a highlight in the text
     * @param {number} highlightId - The highlight ID
     */
    showHighlightThinkingIndicator(highlightId) {
        // Remove existing indicator if any
        const existing = document.querySelector(`.thinking-indicator-highlight[data-highlight-id="${highlightId}"]`);
        if (existing) return;

        // Find the highlight element
        const highlightEl = document.querySelector(`[data-highlight-id="${highlightId}"]`);
        if (!highlightEl) {
            log.warn('ThoughtCaptureManager: Highlight element not found for thinking indicator:', highlightId);
            return;
        }

        // Create the thinking indicator
        const indicator = document.createElement('span');
        indicator.className = 'thinking-indicator-highlight';
        indicator.dataset.highlightId = highlightId;
        indicator.innerHTML = '<span class="thinking-dot"></span><span class="thinking-dot"></span><span class="thinking-dot"></span>';
        indicator.title = 'Pyri is thinking...';

        // Insert after the highlight
        highlightEl.parentNode.insertBefore(indicator, highlightEl.nextSibling);
    }

    /**
     * Show thinking indicator in the Ask Pyri chat tab with highlight/note context
     * @param {number} highlightId - The highlight ID
     * @param {string} highlightText - The highlighted text
     * @param {string} noteText - The note text (if any)
     */
    showChatThinkingIndicator(highlightId, highlightText, noteText) {
        // Remove existing indicator if any
        const existing = document.querySelector(`.thinking-indicator-chat[data-highlight-id="${highlightId}"]`);
        if (existing) return;

        // Open the right pane and focus on the Ask Pyri tab
        this.openChatPane();

        const chatMessages = document.querySelector('.pyri-chat-messages');
        if (!chatMessages) return;

        // Truncate text if too long
        const maxLength = 150;
        const truncatedHighlight = highlightText.length > maxLength
            ? highlightText.substring(0, maxLength) + '...'
            : highlightText;
        const truncatedNote = noteText && noteText.length > maxLength
            ? noteText.substring(0, maxLength) + '...'
            : noteText;

        // Create the thinking indicator with context
        const indicator = document.createElement('div');
        indicator.className = 'thinking-indicator-chat';
        indicator.dataset.highlightId = highlightId;
        indicator.innerHTML = `
            <div class="thinking-indicator-header">
                <span class="thinking-dots">
                    <span class="thinking-dot"></span>
                    <span class="thinking-dot"></span>
                    <span class="thinking-dot"></span>
                </span>
                <span class="thinking-label">Pyri is reflecting...</span>
            </div>
            <div class="thinking-context">
                <div class="thinking-context-item">
                    <span class="thinking-context-label">Highlight:</span>
                    <span class="thinking-context-text">"${this.escapeHtml(truncatedHighlight)}"</span>
                </div>
                ${truncatedNote ? `
                <div class="thinking-context-item">
                    <span class="thinking-context-label">Your note:</span>
                    <span class="thinking-context-text">"${this.escapeHtml(truncatedNote)}"</span>
                </div>
                ` : ''}
            </div>
        `;

        // Insert at the bottom of chat messages
        chatMessages.appendChild(indicator);

        // Scroll to show the indicator
        chatMessages.scrollTop = chatMessages.scrollHeight;
    }

    /**
     * Escape HTML special characters
     * @param {string} text - Text to escape
     * @returns {string} Escaped text
     */
    escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    /**
     * Cleanup method - remove all indicators and listeners
     */
    cleanup() {
        // Clear all thinking indicator timeouts
        this.thinkingTimeouts.forEach((timeout) => clearTimeout(timeout));
        this.thinkingTimeouts.clear();

        // Remove all thinking indicators
        document.querySelectorAll('.thinking-indicator-highlight, .thinking-indicator-chat').forEach(el => el.remove());

        // Remove all margin indicators
        this.activeIndicators.forEach((indicator, highlightId) => {
            indicator.remove();
        });
        this.activeIndicators.clear();

        // Clear breathing orb timer
        if (this.breathingOrbTimer) {
            clearTimeout(this.breathingOrbTimer);
        }

        // Clear scene checkpoints
        this.sceneCheckpoints = [];
    }
}
