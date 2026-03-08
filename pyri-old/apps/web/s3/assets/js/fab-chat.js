/**
 * FAB (Floating Action Button) Chat Component
 * Global chat interface for general conversations with Pyri AI
 *
 * Features:
 * - Non-blocking history preload on page load
 * - Real-time messaging with typing indicators
 * - Markdown-to-HTML rendering for AI responses
 * - Auto-scroll to latest messages
 * - Session persistence
 */

class FABChat {
    constructor() {
        this.conversationKey = null;
        this.isLoading = false;
        this.messageHistory = [];
        this.historyPreloaded = false;

        // API client instance
        this.apiClient = PyriAPIClient.ApiClient.instance;
        this.chatApi = new PyriAPIClient.ChatApi(this.apiClient);

        // DOM elements
        this.modal = null;
        this.messagesContainer = null;
        this.inputField = null;

        this.init();
    }

    /**
     * Initialize the FAB chat component
     */
    init() {
        // Wait for DOM to be ready
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', () => this.setup());
        } else {
            this.setup();
        }
    }

    /**
     * Setup the chat component
     */
    setup() {
        log.info('FAB Chat: setup() called');

        // Get DOM elements
        this.chatWindow = document.getElementById('fabChatWindow');
        this.toggleButton = document.getElementById('fabChatToggle');
        this.closeButton = document.getElementById('fabChatClose');
        this.messagesContainer = document.getElementById('chatModalMessages');
        this.inputField = document.getElementById('chatModalInput');

        log.info('FAB Chat: DOM elements:', {
            chatWindow: !!this.chatWindow,
            toggleButton: !!this.toggleButton,
            closeButton: !!this.closeButton,
            messagesContainer: !!this.messagesContainer,
            inputField: !!this.inputField
        });

        if (!this.chatWindow || !this.toggleButton || !this.closeButton || !this.messagesContainer || !this.inputField) {
            log.error('FAB Chat: Required DOM elements not found');
            return;
        }

        // Set up event listeners
        this.setupEventListeners();

        // Use static conversation key - backend will get user_id from JWT
        // Authentication is handled by PyriAPIClient.ApiClient.instance
        this.conversationKey = 'general';
        log.info('FAB Chat: About to call preloadHistory()');

        // Preload chat history in background (non-blocking)
        this.preloadHistory();
    }

    /**
     * Set up event listeners
     */
    setupEventListeners() {
        // Handle toggle button click
        this.toggleButton.addEventListener('click', () => {
            this.toggleChatWindow();
        });

        // Handle close button click
        this.closeButton.addEventListener('click', () => {
            this.closeChatWindow();
        });

        // Handle Enter key press in input
        this.inputField.addEventListener('keypress', (e) => {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                this.handleSendMessage();
            }
        });

        // Handle suggestion button clicks
        const suggestionButtons = document.querySelectorAll('.suggestion-btn');
        suggestionButtons.forEach(button => {
            button.addEventListener('click', () => {
                const suggestionText = button.textContent.trim();
                // Remove icon text if present
                const cleanText = suggestionText.replace(/Save as thought/i, 'Save my last thought');
                this.inputField.value = cleanText;
                this.handleSendMessage();
            });
        });
    }

    /**
     * Toggle chat window visibility
     */
    toggleChatWindow() {
        const isOpen = this.chatWindow.classList.contains('show');

        if (isOpen) {
            this.closeChatWindow();
        } else {
            this.openChatWindow();
        }
    }

    /**
     * Open chat window
     */
    async openChatWindow() {
        this.chatWindow.classList.add('show');

        // Focus input field
        this.inputField.focus();

        // If history hasn't been preloaded yet, load it now
        if (!this.historyPreloaded) {
            await this.loadHistory();
        } else {
            // Render preloaded history
            this.renderHistory();
        }

        // Scroll to bottom
        this.scrollToBottom();
    }

    /**
     * Close chat window
     */
    closeChatWindow() {
        this.chatWindow.classList.remove('show');

        // Remove typing indicator if present
        this.hideTypingIndicator();
    }

    /**
     * Preload conversation history in background
     */
    async preloadHistory() {
        if (this.historyPreloaded || !this.conversationKey) {
            return;
        }

        try {
            log.info('FAB Chat: Preloading history for conversation key:', this.conversationKey);

            // Use OpenAPI generated client
            const chatApi = new PyriAPIClient.ChatApi(PyriAPIClient.ApiClient.instance);
            const response = await chatApi.getChatHistory('get_history', this.conversationKey);

            if (response && response.success && response.data && response.data.messages) {
                this.messageHistory = response.data.messages;
                this.historyPreloaded = true;
            }
        } catch (error) {
            // For new users or missing history, this is expected - just log debug info
            log.debug('FAB Chat: No existing chat history (expected for new users):', error);
            // Don't show error to user, just continue with empty history
        }
    }

    /**
     * Load conversation history
     */
    async loadHistory() {
        if (!this.conversationKey) {
            return;
        }

        try {
            // Use OpenAPI generated client
            const chatApi = new PyriAPIClient.ChatApi(PyriAPIClient.ApiClient.instance);
            const response = await chatApi.getChatHistory('get_history', this.conversationKey);

            if (response && response.success && response.data && response.data.messages) {
                this.messageHistory = response.data.messages;
                this.renderHistory();
            }
        } catch (error) {
            log.error('FAB Chat: Failed to load history:', error.message);
            this.showError('Failed to load conversation history');
        }
    }

    /**
     * Render conversation history
     */
    renderHistory() {
        // Clear messages except welcome message
        const welcomeMessage = this.messagesContainer.querySelector('.chat-message.ai-message');
        this.messagesContainer.innerHTML = '';

        // Re-add welcome message if no history
        if (this.messageHistory.length === 0 && welcomeMessage) {
            this.messagesContainer.appendChild(welcomeMessage);
            return;
        }

        // Render each message
        this.messageHistory.forEach(message => {
            this.addMessageToDOM(message.content, message.role === 'human' ? 'user' : 'ai', message.timestamp);
        });
    }

    /**
     * Extract JSON-LD Schema.org data from the page
     */
    extractPageSchema() {
        try {
            // Look for JSON-LD script tags with Schema.org data
            const jsonLdScripts = document.querySelectorAll('script[type="application/ld+json"]');

            if (jsonLdScripts.length > 0) {
                // Collect all JSON-LD data
                const schemas = [];
                jsonLdScripts.forEach(script => {
                    try {
                        const data = JSON.parse(script.textContent);
                        schemas.push(data);
                    } catch (e) {
                        log.warn('Failed to parse JSON-LD:', e);
                    }
                });

                // Return as JSON string
                if (schemas.length > 0) {
                    return JSON.stringify(schemas.length === 1 ? schemas[0] : schemas);
                }
            }

            // Fallback: create basic WebPage schema from page metadata
            const schema = {
                "@context": "https://schema.org",
                "@type": "WebPage",
                "name": document.title || '',
                "url": window.location.href
            };

            // Add description if available
            const metaDescription = document.querySelector('meta[name="description"]');
            if (metaDescription && metaDescription.content) {
                schema.description = metaDescription.content;
            }

            return JSON.stringify(schema);
        } catch (error) {
            log.error('Failed to extract page schema:', error);
            // Return minimal schema
            return JSON.stringify({
                "@context": "https://schema.org",
                "@type": "WebPage",
                "name": document.title || 'Pyri'
            });
        }
    }

    /**
     * Handle send message
     */
    async handleSendMessage() {
        const message = this.inputField.value.trim();

        if (!message || this.isLoading) {
            return;
        }

        // Clear input immediately
        this.inputField.value = '';

        // Add user message to DOM
        this.addMessageToDOM(message, 'user');

        // Show typing indicator
        this.showTypingIndicator();

        // Set loading state
        this.isLoading = true;

        try {
            // Get current page context
            const currentUri = window.location.pathname;

            // Extract JSON-LD Schema.org data
            const pageDescription = this.extractPageSchema();

            // Get auth token (use same key as PyriAPIClient)
            const authToken = localStorage.getItem('pyri_auth_token') ||
                              sessionStorage.getItem('pyri_auth_token') ||
                              localStorage.getItem('auth_token') ||
                              sessionStorage.getItem('auth_token');

            // Send message using fetch (OpenAPI client doesn't have POST method generated)
            const fetchResponse = await fetch('/api/_chat?action=send_message', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Authorization': `Bearer ${authToken}`
                },
                body: JSON.stringify({
                    message: message,
                    conversation_type: 'general',
                    conversation_key: this.conversationKey,
                    context: {
                        current_uri: currentUri,
                        page_description: pageDescription
                    }
                })
            });

            if (!fetchResponse.ok) {
                throw new Error(`HTTP ${fetchResponse.status}: ${fetchResponse.statusText}`);
            }

            const response = await fetchResponse.json();

            // Hide typing indicator
            this.hideTypingIndicator();

            if (response && response.success && response.data && response.data.response) {
                // Add AI response to DOM
                this.addMessageToDOM(response.data.response, 'ai');

                // Update conversation key if changed
                if (response.data.conversation_key) {
                    this.conversationKey = response.data.conversation_key;
                }
            } else {
                throw new Error(response.error || 'Unknown error');
            }
        } catch (error) {
            log.error('FAB Chat: Failed to send message:', error.message);
            this.hideTypingIndicator();
            this.showError('Failed to send message. Please try again.');
        } finally {
            this.isLoading = false;
        }
    }

    /**
     * Add message to DOM
     */
    addMessageToDOM(content, sender, timestamp = null) {
        const messageDiv = document.createElement('div');
        messageDiv.className = `chat-message ${sender}-message`;

        // Parse timestamp - handle Date object from OpenAPI client
        let timeString;
        if (timestamp) {
            try {
                // OpenAPI client converts date-time strings to Date objects
                if (timestamp instanceof Date) {
                    timeString = timestamp.toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'});
                } else if (typeof timestamp === 'string') {
                    // Fallback for string format "YYYY-MM-DD HH:MM:SS.mmmmmm"
                    timeString = new Date(timestamp.replace(' ', 'T')).toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'});
                } else {
                    timeString = 'Just now';
                }
            } catch (e) {
                log.warn('Failed to parse timestamp:', timestamp, e);
                timeString = 'Just now';
            }
        } else {
            timeString = 'Just now';
        }

        messageDiv.innerHTML = `
            <div class="message-content">
                <div class="message-bubble">
                    ${content}
                </div>
                <div class="message-time">${timeString}</div>
            </div>
        `;

        this.messagesContainer.appendChild(messageDiv);
        this.scrollToBottom();
    }

    /**
     * Show typing indicator
     */
    showTypingIndicator() {
        const typingDiv = document.createElement('div');
        typingDiv.className = 'chat-message ai-message typing-indicator-message';
        typingDiv.id = 'typingIndicator';

        typingDiv.innerHTML = `
            <div class="message-content">
                <div class="typing-indicator">
                    <div class="typing-dots">
                        <span></span><span></span><span></span>
                    </div>
                </div>
            </div>
        `;

        this.messagesContainer.appendChild(typingDiv);
        this.scrollToBottom();
    }

    /**
     * Hide typing indicator
     */
    hideTypingIndicator() {
        const typingIndicator = document.getElementById('typingIndicator');
        if (typingIndicator) {
            typingIndicator.remove();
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
     * Show error message
     */
    showError(message) {
        this.addMessageToDOM(`<em style="color: #dc3545;">${message}</em>`, 'ai');
    }
}

// Initialize FAB chat when DOM is ready
if (typeof PyriAPIClient !== 'undefined') {
    window.fabChat = new FABChat();
} else {
    log.error('FAB Chat: PyriAPIClient not found. Make sure the API client bundle is loaded.');
}
