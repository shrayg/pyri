/**
 * WritingWorkspaceChat.js - Chat Module for Writing Workspace
 *
 * Handles chat functionality including message display, user input,
 * AI responses via Chat Microservice, and chat history management.
 *
 * Dependencies: EventBus.js, StateManager.js, PyriAPIClient (OpenAPI)
 */

class WritingWorkspaceChat {
    constructor(eventBus, stateManager) {
        this.eventBus = eventBus;
        this.stateManager = stateManager;
        this.chatInput = null;
        this.chatSend = null;
        this.chatMessages = null;
        this.initialized = false;

        // Initialize API client
        this.api = new PyriAPIClient.ChatApi(PyriAPIClient.ApiClient.instance);

        // Conversation key (format: writing_123)
        this.conversationKey = null;

        this.init();
    }
    
    /**
     * Initialize the chat module
     */
    async init() {
        try {
            log.info('[WritingWorkspaceChat] Initializing chat...');

            // Get DOM elements
            this.chatInput = document.querySelector('.pyri-message-input');
            this.chatSend = document.querySelector('.pyri-input-btn');
            this.chatMessages = document.querySelector('.pyri-chat-messages');

            if (!this.chatInput || !this.chatSend || !this.chatMessages) {
                throw new Error('Chat elements not found');
            }

            // Set up event listeners
            this.setupEventListeners();

            // Initialize state
            this.stateManager.setState('chat.initialized', true);
            this.stateManager.setState('chat.connected', true);

            this.initialized = true;

            this.eventBus.emit(window.WritingWorkspaceEvents.CHAT_READY, {
                chat: this,
                timestamp: new Date()
            });

            log.info('[WritingWorkspaceChat] Chat initialized successfully');

        } catch (error) {
            log.error('[WritingWorkspaceChat] Failed to initialize chat:', error);
            throw error;
        }
    }
    
    /**
     * Set up event listeners
     */
    setupEventListeners() {
        // Send button click
        this.chatSend.addEventListener('click', () => {
            this.sendMessage();
        });
        
        // Enter key press
        this.chatInput.addEventListener('keypress', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                this.sendMessage();
            }
        });
        
        // Listen for content changes to provide context
        this.eventBus.on(window.WritingWorkspaceEvents.CONTENT_CHANGED, (event) => {
            this.updateContext(event.data.content);
        });
        
        // Listen for project changes
        this.eventBus.on(window.WritingWorkspaceEvents.PROJECT_LOADED, (event) => {
            this.handleProjectLoaded(event.data);
        });
        
        // Listen for external chat messages
        this.eventBus.on(window.WritingWorkspaceEvents.CHAT_MESSAGE_RECEIVED, (event) => {
            this.addMessage(event.data.message, 'ai');
        });
    }
    
    /**
     * Send a message
     */
    async sendMessage() {
        const message = this.chatInput.value.trim();
        if (!message) return;

        // Add user message
        this.addMessage(message, 'human');

        // Clear input
        this.chatInput.value = '';

        // Update state
        const messages = this.stateManager.getState('chat.messages') || [];
        messages.push({
            type: 'human',
            message: message,
            timestamp: new Date()
        });
        this.stateManager.setState('chat.messages', messages);

        // Emit message sent event
        this.eventBus.emit(window.WritingWorkspaceEvents.CHAT_MESSAGE_SENT, {
            message: message,
            timestamp: new Date()
        });

        // Show typing indicator
        this.showTypingIndicator();

        // Send to Chat Microservice via API
        await this.sendToAPI(message);
    }
    
    /**
     * Add a message to the chat
     */
    addMessage(message, role) {
        const messageDiv = document.createElement('div');

        // Normalize role: 'human' or 'user' -> human, 'ai' or 'assistant' -> ai
        const normalizedRole = (role === 'human' || role === 'user') ? 'human' : 'ai';
        messageDiv.className = `pyri-message ${normalizedRole}`;

        const bubbleDiv = document.createElement('div');
        bubbleDiv.className = `pyri-message-bubble`;

        if (normalizedRole === 'ai') {
            // AI messages may contain HTML from markdown conversion
            bubbleDiv.innerHTML = message;
        } else {
            // User messages are plain text
            bubbleDiv.textContent = message;
        }

        messageDiv.appendChild(bubbleDiv);
        this.chatMessages.appendChild(messageDiv);

        // Scroll to bottom
        this.scrollToBottom();

        // Update message count in state
        const messageCount = this.chatMessages.children.length;
        this.stateManager.setState('chat.message_count', messageCount);
    }
    
    /**
     * Show typing indicator
     */
    showTypingIndicator() {
        this.stateManager.setState('chat.typing', true);

        const typingDiv = document.createElement('div');
        typingDiv.className = 'pyri-message ai typing-indicator';
        typingDiv.innerHTML = `
            <div class="pyri-message-bubble">
                <div class="typing-dots">
                    <span></span>
                    <span></span>
                    <span></span>
                </div>
            </div>
        `;

        this.chatMessages.appendChild(typingDiv);
        this.scrollToBottom();
    }
    
    /**
     * Hide typing indicator
     */
    hideTypingIndicator() {
        this.stateManager.setState('chat.typing', false);
        
        const typingIndicator = this.chatMessages.querySelector('.typing-indicator');
        if (typingIndicator) {
            typingIndicator.remove();
        }
    }
    
    /**
     * Send message to Chat API
     */
    async sendToAPI(message) {
        try {
            if (!this.conversationKey) {
                throw new Error('Conversation key not set. Please load a writing project first.');
            }

            // Get current cursor position from editor
            const cursorPosition = this.stateManager.getState('editor.cursor_position') || 0;

            // Extract writing ID from conversation key (writing_123 -> 123)
            const writingId = parseInt(this.conversationKey.replace('writing_', ''));

            // Prepare request data
            const requestData = {
                message: message,
                conversation_key: this.conversationKey,
                conversation_type: 'writing',
                context: {
                    entity_type: 'writing',
                    entity_id: writingId,
                    cursor_position: cursorPosition
                }
            };

            log.info('[WritingWorkspaceChat] Sending message to API:', requestData);

            // Send to API using fetch since OpenAPI client doesn't have POST method
            const authToken = sessionStorage.getItem('auth_token') || localStorage.getItem('auth_token');
            const fetchResponse = await fetch('/api/_chat?action=send_message', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Authorization': `Bearer ${authToken}`
                },
                body: JSON.stringify(requestData)
            });

            if (!fetchResponse.ok) {
                throw new Error(`HTTP error! status: ${fetchResponse.status}`);
            }

            const response = await fetchResponse.json();

            log.info('[WritingWorkspaceChat] Received response:', response);

            // Hide typing indicator
            this.hideTypingIndicator();

            // Extract AI response
            if (response && response.data && response.data.response) {
                const aiResponse = response.data.response;

                // Add AI message
                this.addMessage(aiResponse, 'ai');

                // Update state
                const messages = this.stateManager.getState('chat.messages') || [];
                messages.push({
                    type: 'ai',
                    message: aiResponse,
                    timestamp: new Date()
                });
                this.stateManager.setState('chat.messages', messages);

                // Note: Not emitting CHAT_MESSAGE_RECEIVED event here since we already added the message
                // Event emission would cause duplicate messages due to event listener in setupEventListeners
            } else {
                throw new Error('Invalid response format from API');
            }

        } catch (error) {
            log.error('[WritingWorkspaceChat] Failed to send message:', error);

            this.hideTypingIndicator();

            // Show error message
            const errorMessage = error.message || 'Failed to send message. Please try again.';
            this.addMessage(`Error: ${errorMessage}`, 'ai');
        }
    }

    /**
     * Load chat history from API
     */
    async loadChatHistory() {
        try {
            if (!this.conversationKey) {
                log.warn('[WritingWorkspaceChat] No conversation key set');
                return;
            }

            log.info('[WritingWorkspaceChat] Loading chat history for:', this.conversationKey);

            // Get history from API using fetch (OpenAPI client doesn't have chatGet method)
            const authToken = sessionStorage.getItem('auth_token') || localStorage.getItem('auth_token');
            const fetchResponse = await fetch(`/api/_chat?action=get_history&key=${encodeURIComponent(this.conversationKey)}`, {
                method: 'GET',
                headers: {
                    'Authorization': `Bearer ${authToken}`
                }
            });

            if (!fetchResponse.ok) {
                // 404 is expected for new conversations with no history
                if (fetchResponse.status === 404) {
                    log.info('[WritingWorkspaceChat] No chat history found (new conversation)');
                    const projectData = this.stateManager.getState('project');
                    const welcomeMessage = `Welcome to "${projectData?.title || 'your project'}"! I'm ready to help you with your writing.`;
                    this.addMessage(welcomeMessage, 'ai');
                    return;
                }
                throw new Error(`HTTP error! status: ${fetchResponse.status}`);
            }

            const response = await fetchResponse.json();

            log.info('[WritingWorkspaceChat] Chat history response:', response);

            // Clear existing messages
            this.chatMessages.innerHTML = '';

            // Display messages
            if (response && response.data && response.data.messages && response.data.messages.length > 0) {
                // Deduplicate messages based on content and role to prevent duplicate rendering
                const seen = new Set();
                const uniqueMessages = response.data.messages.filter(msg => {
                    const key = `${msg.role}:${msg.content}`;
                    if (seen.has(key)) {
                        return false;
                    }
                    seen.add(key);
                    return true;
                });

                uniqueMessages.forEach(msg => {
                    this.addMessage(msg.content, msg.role);
                });

                // Update state with deduplicated messages
                this.stateManager.setState('chat.messages', uniqueMessages);
            } else {
                // Add welcome message if no history
                const projectData = this.stateManager.getState('project');
                const welcomeMessage = `Welcome to "${projectData?.title || 'your project'}"! I'm ready to help you with your writing.`;
                this.addMessage(welcomeMessage, 'ai');
            }

        } catch (error) {
            log.error('[WritingWorkspaceChat] Failed to load chat history:', error);

            // Add welcome message on error
            const welcomeMessage = "I'm ready to help you with your writing!";
            this.addMessage(welcomeMessage, 'ai');
        }
    }
    
    /**
     * Update context from content changes
     */
    updateContext(content) {
        // Store content context for generating better responses
        this.stateManager.setState('chat.context_mode', 'writing');
        this.stateManager.setState('chat.last_content_update', Date.now());
    }
    
    /**
     * Handle project loaded
     */
    async handleProjectLoaded(projectData) {
        // Set conversation key based on writing ID
        if (projectData.project && projectData.project.id) {
            this.conversationKey = `writing_${projectData.project.id}`;
            log.info('[WritingWorkspaceChat] Conversation key set:', this.conversationKey);

            // Load chat history
            await this.loadChatHistory();
        }
    }
    
    /**
     * Scroll chat to bottom
     */
    scrollToBottom() {
        this.chatMessages.scrollTop = this.chatMessages.scrollHeight;
    }
    
    /**
     * Clear chat messages
     */
    clearChat() {
        this.chatMessages.innerHTML = '';
        this.stateManager.setState('chat.messages', []);
        
        // Add initial message
        this.addMessage("Chat cleared. How can I help you with your writing?", 'ai');
    }
    
    /**
     * Get chat history
     */
    getChatHistory() {
        return this.stateManager.getState('chat.messages') || [];
    }
    
    /**
     * Set chat context mode
     */
    setContextMode(mode) {
        this.stateManager.setState('chat.context_mode', mode);
    }
    
    /**
     * Handle resize events
     */
    handleResize() {
        // Ensure chat messages are scrolled to bottom after resize
        setTimeout(() => {
            this.scrollToBottom();
        }, 100);
    }
    
    /**
     * Destroy chat and cleanup
     */
    destroy() {
        this.initialized = false;
        this.stateManager.setState('chat.initialized', false);
        this.stateManager.setState('chat.connected', false);
        
        log.info('[WritingWorkspaceChat] Chat destroyed');
    }
}

// Export for use in other modules
if (typeof module !== 'undefined' && module.exports) {
    module.exports = WritingWorkspaceChat;
} else {
    window.WritingWorkspaceChat = WritingWorkspaceChat;
}