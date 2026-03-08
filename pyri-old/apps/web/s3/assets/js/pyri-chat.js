/**
 * Pyri Chat Module - AI Assistant Chat Interface for Reading Experience
 * 
 * This module provides contextual AI chat functionality integrated into the reading interface.
 * Features include:
 * - Book-specific conversation context
 * - Knowledge graph integration
 * - Real-time messaging with loading states
 * - Breathing orb animations
 * - Message history persistence
 */

class PyriChat {
    constructor(bookId) {
        this.bookId = bookId;
        this.conversationKey = null;
        this.isLoading = false;
        this.messageHistory = [];
        this.currentContext = {};
        
        this.chatEnabled = true;
        this.pendingQuote = null;

        // localStorage config for chat history backup
        this.localStorageKey = `pyri_chat_history_${bookId}`;
        this.LOCAL_STORAGE_MAX_MESSAGES = 100;
        // Pagination: number of messages to load per API call
        this.HISTORY_PAGE_LIMIT = 50;

        // Initialize sub-components
        this.apiClient = new PyriChatAPIClient();
        this.uiManager = new PyriUIManager();
        this.orbAnimator = new PyriOrbAnimator();
        this.knowledgeContext = new PyriKnowledgeContext(bookId);
        
        this.init();
    }
    
    /**
     * Initialize the chat interface
     */
    async init() {
        try {
            
            // Initialize conversation key for this book (backend will handle user from session)
            this.conversationKey = `book_${this.bookId}`;
            
            // Set up UI event listeners
            this.setupEventListeners();
            
            // Load existing conversation history
            await this.loadConversationHistory();
            
        } catch (error) {
            log.error('🤖 Pyri Chat: Failed to initialize:', error);
            this.uiManager.showError('Failed to initialize chat. Please refresh the page.');
        }
    }
    
    /**
     * Set up event listeners for chat interactions
     */
    setupEventListeners() {
        const messageInput = document.querySelector('.pyri-message-input');
        const voiceButton = document.querySelector('.pyri-input-btn');
        
        if (messageInput) {
            // Handle Enter key press (Enter sends, Shift+Enter inserts newline)
            messageInput.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' && !e.shiftKey) {
                    e.preventDefault();
                    this.handleSendMessage();
                }
            });

            // Auto-resize textarea (up to 6 lines max)
            messageInput.addEventListener('input', () => {
                messageInput.style.height = 'auto';
                const maxHeight = parseInt(getComputedStyle(messageInput).lineHeight) * 6 || 144;
                messageInput.style.height = Math.min(messageInput.scrollHeight, maxHeight) + 'px';
            });

            // Handle input focus/blur for UI states
            messageInput.addEventListener('focus', () => {
                this.uiManager.highlightInputContainer(true);
            });

            messageInput.addEventListener('blur', () => {
                this.uiManager.highlightInputContainer(false);
            });
        }

        // Quote dismiss button
        const quoteDismiss = document.querySelector('.quote-dismiss');
        if (quoteDismiss) {
            quoteDismiss.addEventListener('click', () => {
                this.pendingQuote = null;
                this.hideQuoteContext();
            });
        }
        
        if (voiceButton) {
            voiceButton.addEventListener('click', () => {
                this.handleVoiceInput();
            });
        }
        
        // Listen for reading interface events
        this.setupReadingInterfaceListeners();
    }
    
    /**
     * Set up listeners for reading interface events
     */
    setupReadingInterfaceListeners() {
        // Listen for page changes to update context
        document.addEventListener('pageChanged', (event) => {
            this.handlePageChange(event.detail);
        });
        
        // Listen for note additions to update knowledge context
        document.addEventListener('noteAdded', (event) => {
            this.handleNoteAdded(event.detail);
        });
        
        // Listen for chapter changes
        document.addEventListener('chapterChanged', (event) => {
            this.handleChapterChange(event.detail);
        });
    }
    
    /**
     * Show quoted text context above the chat input
     */
    showQuoteContext(text) {
        this.pendingQuote = text;
        const quoteEl = document.getElementById('pyri-quote-context');
        if (quoteEl) {
            const quoteText = quoteEl.querySelector('.quote-text');
            if (quoteText) {
                // Truncate long quotes for display
                const displayText = text.length > 200 ? text.substring(0, 200) + '...' : text;
                quoteText.textContent = displayText;
            }
            quoteEl.style.display = 'flex';
        }
    }

    /**
     * Hide the quote context div and clear pending quote
     */
    hideQuoteContext() {
        const quoteEl = document.getElementById('pyri-quote-context');
        if (quoteEl) {
            quoteEl.style.display = 'none';
        }
    }

    /**
     * Handle "Talk to Pyri" from selection toolbar - show quote and focus input
     */
    handleTalkToPyri(selectedText) {
        if (!selectedText) return;

        // Show the quote
        this.showQuoteContext(selectedText);

        // Switch to Ask Pyri tab
        const chatTab = document.querySelector('[data-target="chat-tab"]');
        if (chatTab) {
            chatTab.click();
        }

        // Open right sidebar if collapsed
        const rightPane = document.getElementById('right-pane');
        if (rightPane && rightPane.classList.contains('collapsed')) {
            if (window.readingInterface && window.readingInterface.uiManager) {
                window.readingInterface.uiManager.toggleRightPane();
            }
        }

        // Focus the textarea
        const messageInput = document.querySelector('.pyri-message-input');
        if (messageInput) {
            messageInput.focus();
        }
    }

    /**
     * Handle voice input
     */
    async handleVoiceInput() {
        const messageInput = document.querySelector('.pyri-message-input');
        const voiceButton = document.querySelector('.pyri-input-btn');
        const icon = voiceButton?.querySelector('i');
        
        
        // Check if browser supports speech recognition
        if (!('webkitSpeechRecognition' in window) && !('SpeechRecognition' in window)) {
            this.uiManager.showError('Voice input is not supported in your browser. Please use Chrome, Edge, or Safari.');
            return;
        }
        
        // Initialize speech recognition
        const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
        
        if (!this.recognition) {
            this.recognition = new SpeechRecognition();
            this.recognition.continuous = false;
            this.recognition.interimResults = true;
            this.recognition.lang = 'en-US';
            
            this.recognition.onstart = () => {
                if (icon) {
                    icon.classList.remove('bi-mic');
                    icon.classList.add('bi-mic-fill');
                    voiceButton.classList.add('recording');
                }
                this.isRecording = true;
            };
            
            this.recognition.onresult = (event) => {
                let finalTranscript = '';
                let interimTranscript = '';
                
                for (let i = event.resultIndex; i < event.results.length; i++) {
                    const transcript = event.results[i][0].transcript;
                    if (event.results[i].isFinal) {
                        finalTranscript += transcript;
                    } else {
                        interimTranscript += transcript;
                    }
                }
                
                // Update input field with transcript
                if (messageInput) {
                    messageInput.value = finalTranscript || interimTranscript;
                }
                
                // If we have a final result, send the message
                if (finalTranscript && finalTranscript.trim()) {
                    this.handleSendMessage();
                }
            };
            
            this.recognition.onerror = (event) => {
                log.error('🎤 Speech recognition error:', event.error);
                this.stopRecording();
                
                let errorMessage = 'Voice input error. ';
                switch(event.error) {
                    case 'no-speech':
                        errorMessage += 'No speech detected. Please try again.';
                        break;
                    case 'not-allowed':
                        errorMessage += 'Microphone access denied. Please enable microphone permissions.';
                        break;
                    case 'network':
                        errorMessage += 'Network error. Please check your connection.';
                        break;
                    default:
                        errorMessage += 'Please try again.';
                }
                this.uiManager.showError(errorMessage);
            };
            
            this.recognition.onend = () => {
                this.stopRecording();
            };
        }
        
        // Toggle recording
        if (this.isRecording) {
            this.recognition.stop();
        } else {
            try {
                this.recognition.start();
            } catch (error) {
                log.error('🎤 Failed to start speech recognition:', error);
                this.uiManager.showError('Failed to start voice input. Please try again.');
            }
        }
    }
    
    /**
     * Stop recording and reset UI
     */
    stopRecording() {
        const voiceButton = document.querySelector('.pyri-input-btn');
        const icon = voiceButton?.querySelector('i');
        
        if (icon) {
            icon.classList.remove('bi-mic-fill');
            icon.classList.add('bi-mic');
            voiceButton.classList.remove('recording');
        }
        this.isRecording = false;
    }
    
    /**
     * Handle sending a message
     */
    async handleSendMessage() {
        const messageInput = document.querySelector('.pyri-message-input');
        const message = messageInput?.value?.trim();
        
        
        if (!message || this.isLoading || !this.chatEnabled) {
            return;
        }
        
        try {
            // Clear input and reset textarea height
            messageInput.value = '';
            messageInput.style.height = 'auto';
            
            // Add user message to UI first
            this.uiManager.addMessage(message, 'human');
            
            // Show loading state after user message
            this.setLoading(true);
            
            // Send message to API with context including chapter and optional quote
            const requestData = {
                message: message,
                conversation_type: 'book',
                conversation_key: this.conversationKey,
                context: {
                    entity_type: 'book',
                    entity_id: parseInt(this.bookId),
                    chapter_number: this.currentContext?.current_book?.current_chapter || window.readingInterface?.currentChapter || 1,
                    highlighted_text: this.pendingQuote || null
                }
            };

            // Clear pending quote after including it in request
            if (this.pendingQuote) {
                this.pendingQuote = null;
                this.hideQuoteContext();
            }
            
            const response = await this.apiClient.sendMessage(requestData);

            // Add AI response to UI
            this.uiManager.addMessage(response.data.response, 'ai', response.data.citations);

            // Update scene checkpoints if provided and non-empty
            // Don't clear existing checkpoints just because a regular chat response doesn't include them
            if (response.data.scene_checkpoints &&
                Array.isArray(response.data.scene_checkpoints) &&
                response.data.scene_checkpoints.length > 0) {
                // Access ThoughtCaptureManager from readingInterface if available
                if (window.readingInterface && window.readingInterface.thoughtCaptureManager) {
                    window.readingInterface.thoughtCaptureManager.updateSceneCheckpoints(response.data.scene_checkpoints);
                }
            }

            // Capture current objective text BEFORE any reloads (for comparison with new_objective)
            const previousObjectiveText = window.readingInterface?.objectivesManager?.currentObjective?.objective || '';

            // Show scene completed success message if scene is completed
            if (response.data.scene_completed) {
                if (window.readingInterface && window.readingInterface.thoughtCaptureManager) {
                    window.readingInterface.thoughtCaptureManager.showSceneCompletedMessage();
                }
                // Reload objectives after scene completion to sync UI
                if (window.readingInterface && window.readingInterface.objectivesManager) {
                    await window.readingInterface.objectivesManager.loadObjectives();
                }
            }

            // Show objective card if backend sent new_objective AND it differs from previous objective
            if (response.data.new_objective && response.data.new_objective !== previousObjectiveText) {
                this.uiManager.showObjectiveCard(response.data.new_objective, false);
            }

            // Update message history and persist to localStorage
            this.messageHistory.push(
                { role: 'human', content: message, timestamp: new Date().toISOString() },
                { role: 'ai', content: response.data.response, timestamp: new Date().toISOString() }
            );
            this.saveToLocalStorage(this.messageHistory);

        } catch (error) {
            log.error('🤖 Pyri Chat: Failed to send message:', error);
            this.uiManager.showError('Failed to send message. Please try again.');
        } finally {
            this.setLoading(false);
        }
    }
    
    /**
     * Load conversation history with localStorage-first strategy.
     * 1. Show cached localStorage history immediately (instant display)
     * 2. Fetch from API in background (source of truth)
     * 3. Reconcile: if API returns data, replace localStorage cache and re-render
     * 4. If API fails, keep showing localStorage cache (graceful degradation)
     */
    async loadConversationHistory() {
        // Step 1: Show localStorage cache immediately for instant display
        const cachedHistory = this.loadFromLocalStorage();
        let showedCache = false;

        if (cachedHistory && cachedHistory.length > 0) {
            this.messageHistory = cachedHistory;
            this.uiManager.renderConversationHistory(cachedHistory);
            showedCache = true;
        }

        // Step 2: Fetch from API (source of truth) with pagination limit
        try {
            const apiHistory = await this.apiClient.getConversationHistory(
                this.conversationKey,
                this.HISTORY_PAGE_LIMIT
            );

            if (apiHistory && apiHistory.length > 0) {
                // Step 3: API is source of truth - update cache and re-render
                this.messageHistory = apiHistory;
                this.saveToLocalStorage(apiHistory);

                // Only re-render if API data differs from cache
                // (avoid flicker if data is identical)
                if (!showedCache || !this.historyMatches(cachedHistory, apiHistory)) {
                    this.uiManager.renderConversationHistory(apiHistory);
                }
            } else if (!showedCache) {
                // No API data AND no cache - truly new conversation
                this.uiManager.showWelcomeMessage();
            }
            // If API returns empty but cache had data, keep showing cache
            // (API may have transient issues; localStorage preserves UX)
        } catch (error) {
            log.error('Failed to load conversation history from API:', error);
            if (!showedCache) {
                // No cache and API failed - show welcome as last resort
                this.uiManager.showWelcomeMessage();
            }
            // If cache was shown, keep it visible (graceful degradation)
        }
    }

    /**
     * Compare two history arrays to check if they represent the same conversation.
     * Uses length and last message content as a quick heuristic.
     */
    historyMatches(cached, api) {
        if (!cached || !api) return false;
        if (cached.length !== api.length) return false;
        if (cached.length === 0) return true;

        // Compare last message content as quick check
        const lastCached = cached[cached.length - 1];
        const lastApi = api[api.length - 1];
        return lastCached.content === lastApi.content && lastCached.role === lastApi.role;
    }

    /**
     * Save conversation history to localStorage (capped at LOCAL_STORAGE_MAX_MESSAGES).
     * Stores only the most recent messages to avoid storage bloat.
     */
    saveToLocalStorage(messages) {
        try {
            if (!messages || messages.length === 0) return;

            // Keep only the last N messages
            const toStore = messages.slice(-this.LOCAL_STORAGE_MAX_MESSAGES);

            // Normalize to a consistent format for storage
            const normalized = toStore.map(msg => ({
                role: msg.role || (msg.type === 'user' ? 'human' : msg.type) || 'unknown',
                content: msg.content || '',
                timestamp: msg.timestamp || new Date().toISOString()
            }));

            localStorage.setItem(this.localStorageKey, JSON.stringify(normalized));
        } catch (error) {
            // localStorage may be full or unavailable - fail silently
            log.error('Failed to save chat history to localStorage:', error);
        }
    }

    /**
     * Load conversation history from localStorage cache.
     * Returns array of message objects or null if no cache exists.
     */
    loadFromLocalStorage() {
        try {
            const stored = localStorage.getItem(this.localStorageKey);
            if (!stored) return null;

            const parsed = JSON.parse(stored);
            if (!Array.isArray(parsed) || parsed.length === 0) return null;

            return parsed;
        } catch (error) {
            // Corrupted data - clear it
            log.error('Failed to load chat history from localStorage:', error);
            try { localStorage.removeItem(this.localStorageKey); } catch (e) { /* ignore */ }
            return null;
        }
    }
    
    /**
     * Update knowledge context based on current reading state
     */
    async updateKnowledgeContext() {
        try {
            this.currentContext = await this.knowledgeContext.buildContext();
        } catch (error) {
            log.error('Failed to update knowledge context:', error);
            // Use basic context if full context fails
            this.currentContext = {
                current_book: {
                    id: this.bookId,
                    title: document.getElementById('book-title')?.textContent || 'Unknown',
                    current_chapter: window.readingInterface?.currentChapter || 1
                }
            };
        }
    }
    
    /**
     * Handle page change events from reading interface
     */
    async handlePageChange(pageData) {
        // Update context with new page information
        if (this.currentContext.current_book) {
            this.currentContext.current_book.current_page = pageData.pageNumber;
            this.currentContext.current_book.reading_progress = pageData.progressPercentage;
        }
    }
    
    /**
     * Handle note addition events from reading interface
     */
    async handleNoteAdded(noteData) {
        // Update knowledge context to include new note
        await this.updateKnowledgeContext();
    }
    
    /**
     * Handle chapter change events from reading interface
     */
    async handleChapterChange(chapterData) {
        if (this.currentContext.current_book) {
            this.currentContext.current_book.current_chapter = chapterData.chapterNumber;
        }
    }
    
    /**
     * Set loading state for the chat interface
     */
    setLoading(isLoading) {
        this.isLoading = isLoading;
        
        if (isLoading) {
            this.orbAnimator.startBreathing();
            this.uiManager.showTypingIndicator();
        } else {
            this.orbAnimator.stopBreathing();
            this.uiManager.hideTypingIndicator();
        }
    }
    
    /**
     * Clear current conversation
     */
    async clearConversation() {
        try {
            await this.apiClient.deleteConversation(this.conversationKey);
            this.messageHistory = [];
            // Clear localStorage backup as well
            try { localStorage.removeItem(this.localStorageKey); } catch (e) { /* ignore */ }
            this.uiManager.clearMessages();
            this.uiManager.showWelcomeMessage();
        } catch (error) {
            log.error('Failed to clear conversation:', error);
            this.uiManager.showError('Failed to clear conversation.');
        }
    }
    
    /**
     * Get current conversation statistics
     */
    getStats() {
        return {
            messageCount: this.messageHistory.length,
            conversationKey: this.conversationKey,
            isLoading: this.isLoading,
            hasContext: Object.keys(this.currentContext).length > 0
        };
    }
    
}

/**
 * API Client for Pyri Chat communication
 */
class PyriChatAPIClient {
    constructor() {
        this.baseUrl = '/api';
    }
    
    /**
     * Send a chat message to the backend
     */
    async sendMessage(messageData) {
        const response = await fetch(`${this.baseUrl}/_chat?action=send_message`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Authorization': `Bearer ${this.getAuthToken()}`
            },
            body: JSON.stringify(messageData)
        });

        if (!response.ok) {
            throw new Error(`Chat API error: ${response.status} ${response.statusText}`);
        }

        return await response.json();
    }

    /**
     * Get authentication token from session storage
     */
    getAuthToken() {
        return sessionStorage.getItem('auth_token') || localStorage.getItem('auth_token') || '';
    }
    
    /**
     * Get conversation history with optional limit for pagination.
     * @param {string} conversationKey - The conversation key (e.g. "book_123")
     * @param {number|null} limit - Max messages to return (most recent). Null for all.
     */
    async getConversationHistory(conversationKey, limit = null) {
        try {
            let url = `/api/_chat?action=get_history&key=${encodeURIComponent(conversationKey)}`;
            if (limit) {
                url += `&limit=${limit}`;
            }

            const response = await fetch(url, {
                method: 'GET',
                headers: {
                    'Authorization': `Bearer ${this.getAuthToken()}`,
                    'Content-Type': 'application/json'
                }
            });

            if (!response.ok) {
                if (response.status === 404) {
                    // 404: No conversation history yet - this is expected for new books
                    return [];
                }
                // Don't silently swallow 500 errors - let them propagate
                // so the caller can fall back to localStorage cache
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }

            const data = await response.json();
            if (!data.success) {
                throw new Error(data.error || 'Failed to get conversation history');
            }

            return data.data?.messages || [];
        } catch (error) {
            if (error.message.includes('404')) {
                return []; // No conversation history yet
            }
            throw new Error(`Conversation API error: ${error.message}`);
        }
    }
    
    /**
     * Delete conversation history
     */
    async deleteConversation(conversationKey) {
        try {
            const chatApi = new PyriAPIClient.ChatApi(PyriAPIClient.ApiClient.instance);
            return await chatApi.chatConversationDelete(conversationKey);
        } catch (error) {
            throw new Error(`Delete conversation error: ${error.message}`);
        }
    }
}

/**
 * UI Manager for chat interface
 */
class PyriUIManager {
    constructor() {
        this.messagesContainer = document.querySelector('.pyri-chat-messages');
        this.inputContainer = document.querySelector('.pyri-input-container');
    }
    
    /**
     * Add a message to the chat interface
     */
    addMessage(content, type, citations = null) {
        if (!this.messagesContainer) return;
        
        const messageElement = document.createElement('div');
        messageElement.className = `pyri-message ${type}`;
        
        const bubbleElement = document.createElement('div');
        bubbleElement.className = 'pyri-message-bubble';
        
        // Process content for citations if present
        let processedContent = this.processMessageContent(content, citations);
        bubbleElement.innerHTML = processedContent;
        
        messageElement.appendChild(bubbleElement);
        this.messagesContainer.appendChild(messageElement);
        
        // Scroll to bottom
        this.scrollToBottom();
    }
    
    /**
     * Process message content to include citations (content is already HTML from server)
     */
    processMessageContent(content, citations) {
        // Content is already converted from Markdown to HTML by the server
        let processedContent = content;
        
        // Add citations at the end if present
        if (citations && citations.length > 0) {
            const citationList = citations.map((citation, index) => {
                return `<a href="#" class="citation-link" data-citation-id="${citation.id}">[${index + 1}]</a>`;
            }).join(' ');
            
            processedContent += '<br><small class="text-muted">Sources: ' + citationList + '</small>';
        }
        
        return processedContent;
    }
    
    
    /**
     * Render complete conversation history
     */
    renderConversationHistory(history) {
        if (!this.messagesContainer) return;
        
        this.clearMessages();
        
        history.forEach(message => {
            // Map role to type (assistant -> ai)
            const messageType = message.role === 'assistant' ? 'ai' : message.role;
            this.addMessage(message.content, messageType, message.metadata?.sources_used);
        });
    }
    
    /**
     * Clear all messages
     */
    clearMessages() {
        if (this.messagesContainer) {
            this.messagesContainer.innerHTML = '';
        }
    }
    
    /**
     * Show welcome message for new conversations
     */
    showWelcomeMessage() {
        this.addMessage(
            'Hello! I\'m Pyri, your reading companion. I can help you understand concepts, answer questions, and make connections across your reading material. What would you like to explore?',
            'ai'
        );
    }
    
    /**
     * Show typing indicator with time-based status messages
     */
    showTypingIndicator() {
        if (!this.messagesContainer) return;

        const typingElement = document.createElement('div');
        typingElement.className = 'pyri-message ai typing-indicator';
        typingElement.innerHTML = `
            <div class="pyri-message-bubble">
                <div class="typing-dots">
                    <span></span><span></span><span></span>
                </div>
                <span class="typing-status"></span>
            </div>
        `;

        this.messagesContainer.appendChild(typingElement);
        this.scrollToBottom();

        // Start status rotation timer
        this.typingStartTime = Date.now();
        this.statusRotationInterval = setInterval(() => {
            this.updateTypingStatus();
        }, 1000);
    }

    /**
     * Hide typing indicator and clear timer
     */
    hideTypingIndicator() {
        // Clear status rotation timer
        if (this.statusRotationInterval) {
            clearInterval(this.statusRotationInterval);
            this.statusRotationInterval = null;
        }
        this.typingStartTime = null;

        const typingIndicator = this.messagesContainer?.querySelector('.typing-indicator');
        if (typingIndicator) {
            typingIndicator.remove();
        }
    }

    /**
     * Update typing status message based on elapsed time
     */
    updateTypingStatus() {
        if (!this.typingStartTime) return;

        const elapsed = (Date.now() - this.typingStartTime) / 1000;
        const statusEl = this.messagesContainer?.querySelector('.typing-status');
        if (!statusEl) return;

        let status = '';
        if (elapsed < 5) status = '';
        else if (elapsed < 10) status = 'Thinking...';
        else if (elapsed < 18) status = 'Analyzing your thoughts...';
        else if (elapsed < 25) status = 'Connecting ideas...';
        else if (elapsed < 35) status = 'Taking a deeper look...';
        else if (elapsed < 45) status = 'Processing insights...';
        else status = 'Almost there...';

        statusEl.textContent = status;
        statusEl.classList.toggle('visible', status !== '');
    }
    
    /**
     * Show error message
     */
    showError(message) {
        this.addMessage(`Error: ${message}`, 'system');
    }
    
    /**
     * Highlight input container
     */
    highlightInputContainer(highlight) {
        if (this.inputContainer) {
            this.inputContainer.classList.toggle('focused', highlight);
        }
    }
    
    /**
     * Scroll to bottom of messages
     */
    scrollToBottom() {
        if (this.messagesContainer) {
            this.messagesContainer.scrollTop = this.messagesContainer.scrollHeight;
        }
    }
    
    /**
     * Enable chat input
     */
    enableChat() {
        if (this.inputContainer) {
            this.inputContainer.classList.remove('disabled');
            
            const messageInput = this.inputContainer.querySelector('.pyri-message-input');
            if (messageInput) {
                messageInput.disabled = false;
                messageInput.placeholder = 'Type a message...';
            }
        }
        
    }
    
    /**
     * Disable chat input
     */
    disableChat() {
        if (this.inputContainer) {
            this.inputContainer.classList.add('disabled');

            const messageInput = this.inputContainer.querySelector('.pyri-message-input');
            if (messageInput) {
                messageInput.disabled = true;
                messageInput.placeholder = 'Chat is being prepared...';
            }
        }
    }

    /**
     * Show objective card in chat container
     * @param {string} objectiveText - The new/updated objective text
     * @param {boolean} isNew - Whether this is a new objective (true) or an update (false)
     */
    showObjectiveCard(objectiveText, isNew = true) {
        if (!this.messagesContainer || !objectiveText) return;

        // Remove any existing objective card
        const existingCard = this.messagesContainer.querySelector('.objective-change-card');
        if (existingCard) {
            existingCard.remove();
        }

        // Create the objective card
        const card = document.createElement('div');
        card.className = 'objective-change-card';
        card.innerHTML = `
            <div class="objective-card-header">
                <span class="objective-card-icon">
                    <i class="bi bi-bullseye"></i>
                </span>
                <span class="objective-card-title">${isNew ? 'New Reading Objective' : 'Objective Updated'}</span>
            </div>
            <div class="objective-card-content">
                <p class="objective-card-text">${this.escapeHtml(objectiveText)}</p>
            </div>
            <div class="objective-card-actions">
                <button class="btn btn-sm btn-success objective-card-approve">
                    <i class="bi bi-check-lg me-1"></i>Approve
                </button>
                <button class="btn btn-sm btn-outline-secondary objective-card-view">
                    <i class="bi bi-arrow-right me-1"></i>View in Objectives
                </button>
            </div>
        `;

        // Add to chat container
        this.messagesContainer.appendChild(card);

        // Scroll to show the card
        this.scrollToBottom();

        // Bind button events
        const approveBtn = card.querySelector('.objective-card-approve');
        const viewBtn = card.querySelector('.objective-card-view');

        approveBtn?.addEventListener('click', async () => {
            approveBtn.disabled = true;
            approveBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Approving...';

            if (window.readingInterface && window.readingInterface.objectivesManager) {
                await window.readingInterface.objectivesManager.handleApprove();
                // Fade out the card after approval
                card.classList.add('fade-out');
                setTimeout(() => card.remove(), 300);
            }
        });

        viewBtn?.addEventListener('click', () => {
            // Switch to objectives tab
            if (window.readingInterface && window.readingInterface.objectivesManager) {
                const objectivesTab = document.querySelector('[data-target="objectives-tab"]');
                if (objectivesTab) {
                    objectivesTab.click();
                }
            }
        });

        // Play notification chime
        if (window.readingInterface && window.readingInterface.audioManager) {
            window.readingInterface.audioManager.playChime();
        }
    }

    /**
     * Escape HTML special characters
     */
    escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

}

/**
 * Breathing orb animator for loading states
 */
class PyriOrbAnimator {
    constructor() {
        this.isBreathing = false;
    }

    /**
     * Start breathing animation (all orbs including external)
     */
    startBreathing() {
        if (!this.isBreathing) {
            this.isBreathing = true;
            document.querySelectorAll('.pyri-breathing-orb').forEach(orb => {
                orb.classList.add('active');
            });
        }
    }

    /**
     * Stop breathing animation (all orbs including external)
     */
    stopBreathing() {
        if (this.isBreathing) {
            this.isBreathing = false;
            document.querySelectorAll('.pyri-breathing-orb').forEach(orb => {
                orb.classList.remove('active');
            });
        }
    }

    /**
     * Pulse animation for new messages
     */
    pulseOnMessage() {
        const orb = document.querySelector('.pyri-breathing-orb');
        if (orb) {
            orb.style.animation = 'none';
            setTimeout(() => {
                orb.style.animation = 'breathe 2s ease-in-out infinite';
            }, 10);
        }
    }
}

/**
 * Knowledge context builder for enhanced responses
 */
class PyriKnowledgeContext {
    constructor(bookId) {
        this.bookId = bookId;
    }
    
    /**
     * Build comprehensive knowledge context for the chat
     */
    async buildContext() {
        const context = {};
        
        try {
            // Current book context
            context.current_book = this.getCurrentBookContext();
            
            // Reading progress context
            context.reading_progress = this.getReadingProgressContext();
            
            // User notes and highlights
            context.user_annotations = await this.getUserAnnotations();
            
            // Related books (placeholder for future implementation)
            context.related_books = [];
            
            // User preferences (placeholder for future implementation)
            context.user_preferences = {};
            
        } catch (error) {
            log.error('Error building knowledge context:', error);
        }
        
        return context;
    }
    
    /**
     * Get current book context
     */
    getCurrentBookContext() {
        const bookContext = {
            id: this.bookId,
            title: document.getElementById('book-title')?.textContent || 'Unknown',
            author: document.getElementById('book-author')?.textContent || 'Unknown',
            current_chapter: window.readingInterface?.currentChapter || 1,
            current_page: window.readingInterface?.currentPage || 1,
            reading_progress: window.readingInterface?.getReadingProgress?.() || 0
        };
        
        // Add book statistics if available
        if (window.readingInterface?.bookMetadata) {
            const metadata = window.readingInterface.bookMetadata;
            bookContext.total_words = metadata.total_words || 0;
            bookContext.total_chapters = metadata.total_chapters || 0;
            bookContext.total_pages = metadata.total_pages || 0;
            bookContext.chapters_completed = metadata.chapters_completed || 0;
            bookContext.words_read = metadata.words_read || 0;
            bookContext.reading_speed_wpm = metadata.reading_speed_wpm || 0;
            bookContext.total_reading_time_minutes = metadata.total_reading_time_minutes || 0;
        }
        
        return bookContext;
    }
    
    /**
     * Get reading progress context
     */
    getReadingProgressContext() {
        const progressRings = document.getElementById('appleRings');
        
        return {
            session_duration: Date.now() - (window.readingInterface?.startReadingTime || Date.now()),
            words_read: window.readingInterface?.totalWordsRead || 0,
            chapters_completed: window.readingInterface?.loadedChapters?.size || 0
        };
    }
    
    /**
     * Get user annotations (notes and highlights)
     */
    async getUserAnnotations() {
        // This would typically fetch from the notes API
        // For now, return any notes visible in the interface
        const notesContainer = document.getElementById('notes-list');
        const notes = [];
        
        if (notesContainer) {
            const noteElements = notesContainer.querySelectorAll('.note-item-minimal');
            noteElements.forEach(noteElement => {
                const noteText = noteElement.querySelector('.note-text-minimal')?.textContent;
                if (noteText) {
                    notes.push({
                        content: noteText,
                        book_id: this.bookId,
                        timestamp: new Date().toISOString()
                    });
                }
            });
        }
        
        return notes;
    }
}

// Export for module usage
if (typeof module !== 'undefined' && module.exports) {
    module.exports = {
        PyriChat,
        PyriChatAPIClient,
        PyriUIManager,
        PyriOrbAnimator,
        PyriKnowledgeContext
    };
}

// Also attach to window for browser global access (classic script -> ESM interop)
if (typeof window !== 'undefined') {
    window.PyriChat = window.PyriChat || PyriChat;
    window.PyriChatAPIClient = window.PyriChatAPIClient || PyriChatAPIClient;
    window.PyriUIManager = window.PyriUIManager || PyriUIManager;
    window.PyriOrbAnimator = window.PyriOrbAnimator || PyriOrbAnimator;
    window.PyriKnowledgeContext = window.PyriKnowledgeContext || PyriKnowledgeContext;
}