/**
 * AskPyriTab - Chat interface for Pyri reading companion
 *
 * Uses the agentic chat endpoint that intelligently routes queries
 * to appropriate tools (vector search, web search, lattice search).
 *
 * @see pyri-chat-requirements-v2.md
 */
export class AskPyriTab {
    constructor(readingInterface, options = {}) {
        this.readingInterface = readingInterface;
        // Use new chat endpoint by default, with fallback for legacy
        this.endpoint = options.endpoint || '/api/journey2/chat';
        // Session ID should be provided by Journey2SessionManager
        // Fallback generates a local ID for backwards compatibility
        this.sessionId = options.sessionId || null;
        this._fallbackSessionId = `j2-local-${Date.now()}`;

        this.messagesContainer = document.querySelector('.pyri-chat-messages');
        this.input = document.querySelector('.pyri-message-input');
        this.sendButton = document.querySelector('.pyri-input-btn');

        // Conversation history for context
        this.conversationHistory = [];

        // Show tool usage transparency (per requirements)
        this.showToolUsage = options.showToolUsage !== false;

        if (!this.messagesContainer || !this.input || !this.sendButton) {
            return;
        }

        this.bindEvents();
        this.showWelcomeMessage();
        this.pendingQuote = null;
        window.pyriChat = this;
    }

    bindEvents() {
        this.input.addEventListener('keypress', (e) => {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                this.sendMessage();
            }
        });

        this.sendButton.addEventListener('click', (e) => {
            e.preventDefault();
            this.sendMessage();
        });

        this.sendButton.setAttribute('aria-label', 'Send message');
        this.sendButton.title = 'Send message';

        // Auto-resize textarea input listener
        this.input.addEventListener('input', () => {
            this.input.style.height = 'auto';
            this.input.style.height = Math.min(this.input.scrollHeight, 144) + 'px';
            this.input.style.overflowY = this.input.scrollHeight > 144 ? 'auto' : 'hidden';
        });
        // Start with hidden overflow
        this.input.style.overflowY = 'hidden';

        // Quote dismiss button listener
        const quoteDismiss = document.querySelector('#pyri-quote-context .quote-dismiss');
        if (quoteDismiss) {
            quoteDismiss.addEventListener('click', () => this.hideQuoteContext());
        }
    }

    async sendMessage() {
        const text = this.input.value.trim();
        if (!text) return;

        this.input.value = '';
        this.appendMessage(text, 'user');
        this.addHistory('user', text);

        const typingIndicator = this.showTypingIndicator();

        try {
            const payload = this.buildRequest(text);
            const authToken = localStorage.getItem('auth_token') || sessionStorage.getItem('auth_token') || '';

            const response = await fetch(this.endpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Authorization': `Bearer ${authToken}`
                },
                body: JSON.stringify(payload),
            });

            if (!response.ok) {
                const errorData = await response.json().catch(() => ({}));
                throw new Error(errorData.error || `API error: ${response.status}`);
            }

            const data = await response.json();

            // Handle new chat format (data.data.message) and legacy format
            const replyText = data.data?.message ||
                              data.message ||
                              data.response ||
                              data.data?.response ||
                              'Thanks for sharing. Want to go deeper on that?';

            // Extract tool usage info for transparency
            const toolsUsed = data.data?.tools_used || data.tools_used || [];
            const routing = data.data?.routing || data.routing || null;

            // Show tool usage if enabled and tools were used
            if (this.showToolUsage && toolsUsed.length > 0) {
                this.showToolUsageIndicator(toolsUsed, routing);
            }

            this.appendMessage(replyText, 'ai');
            this.addHistory('assistant', replyText);
        } catch (error) {
            console.error('AskPyri API error:', error);
            this.appendMessage(`Sorry, I encountered an issue: ${error.message}`, 'ai');
        } finally {
            this.hideTypingIndicator(typingIndicator);
        }
    }

    appendMessage(text, type) {
        const messageElement = document.createElement('div');
        messageElement.className = `pyri-message ${type}`;

        const bubble = document.createElement('div');
        bubble.className = 'pyri-message-bubble';
        bubble.textContent = text;

        messageElement.appendChild(bubble);
        this.messagesContainer.appendChild(messageElement);
        this.scrollToBottom();
    }

    showToolUsageIndicator(toolsUsed, routing) {
        // Map tool names to user-friendly labels
        const toolLabels = {
            'vector_search': 'Searched book',
            'web_search': 'Searched web',
            'lattice_search': 'Checked your notes',
        };

        const labels = toolsUsed.map(tool => toolLabels[tool] || tool);

        const indicator = document.createElement('div');
        indicator.className = 'pyri-tool-usage';
        indicator.innerHTML = `
            <span class="tool-icon">&#128269;</span>
            <span class="tool-text">${labels.join(' · ')}</span>
        `;

        this.messagesContainer.appendChild(indicator);
    }

    showWelcomeMessage() {
        if (this.messagesContainer.children.length > 0) return;

        this.appendMessage(
            'Hello! I\'m Pyri, your reading companion. Ask me anything about the book, and I\'ll search for relevant passages, check your notes, or look things up online.',
            'ai'
        );
        this.addHistory('assistant', 'Hello! I\'m Pyri, your reading companion.');
    }

    showTypingIndicator() {
        const typingElement = document.createElement('div');
        typingElement.className = 'pyri-message ai typing-indicator';
        typingElement.innerHTML = `
            <div class="pyri-message-bubble">
                <div class="typing-dots">
                    <span></span><span></span><span></span>
                </div>
            </div>
        `;

        this.messagesContainer.appendChild(typingElement);
        this.scrollToBottom();
        return typingElement;
    }

    hideTypingIndicator(typingElement) {
        if (typingElement && typingElement.parentNode) {
            typingElement.parentNode.removeChild(typingElement);
        }
    }

    scrollToBottom() {
        this.messagesContainer.scrollTop = this.messagesContainer.scrollHeight;
    }

    addHistory(role, content) {
        // Use 'user' and 'assistant' roles for Claude API compatibility
        this.conversationHistory.push({
            role: role === 'assistant' || role === 'pyri' ? 'assistant' : 'user',
            content,
        });
    }

    buildRequest(userInput) {
        // Use managed session ID, or fallback for backwards compatibility
        const sessionId = this.sessionId ||
            this.readingInterface?.journey2Session?.getSessionId() ||
            this._fallbackSessionId;

        // Build conversation history in expected format (last 10 turns)
        const conversationHistory = this.conversationHistory.slice(-10).map(turn => ({
            role: turn.role,
            content: turn.content,
        }));

        // Include pending quote if present
        const query = this.pendingQuote
            ? `[Regarding: "${this.pendingQuote.substring(0, 300)}"]\n\n${userInput}`
            : userInput;

        // Clear pending quote after building request
        this.pendingQuote = null;
        this.hideQuoteContext();

        // New chat API uses simpler format
        return {
            query: query,
            session_id: sessionId,
            conversation_history: conversationHistory
        };
    }

    /**
     * Update the session ID (called by Journey2SessionManager)
     */
    setSessionId(sessionId) {
        this.sessionId = sessionId;
    }

    /**
     * Get the current session ID
     */
    getSessionId() {
        return this.sessionId ||
            this.readingInterface?.journey2Session?.getSessionId() ||
            this._fallbackSessionId;
    }

    /**
     * Handle "Talk to Pyri" from selection toolbar — show quote and focus input.
     * Called via window.pyriChat.handleTalkToPyri() from EventManager.
     */
    handleTalkToPyri(selectedText) {
        if (!selectedText) return;

        this.showQuoteContext(selectedText);

        // Switch to Ask Pyri tab
        const chatTab = document.querySelector('[data-target="chat-tab"]');
        if (chatTab) chatTab.click();

        // Open right sidebar if collapsed
        const rightPane = document.getElementById('right-pane');
        if (rightPane && rightPane.classList.contains('collapsed')) {
            if (window.readingInterface && window.readingInterface.uiManager) {
                window.readingInterface.uiManager.toggleRightPane();
            }
        }

        // Focus the textarea
        if (this.input) this.input.focus();
    }

    /**
     * Show quoted text context above the chat input.
     */
    showQuoteContext(text) {
        this.pendingQuote = text;
        const quoteEl = document.getElementById('pyri-quote-context');
        if (quoteEl) {
            const quoteText = quoteEl.querySelector('.quote-text');
            if (quoteText) {
                const displayText = text.length > 150 ? text.substring(0, 150) + '...' : text;
                quoteText.textContent = displayText;
            }
            quoteEl.style.display = 'flex';
        }
    }

    /**
     * Hide the quote context div and clear pending quote.
     */
    hideQuoteContext() {
        this.pendingQuote = null;
        const quoteEl = document.getElementById('pyri-quote-context');
        if (quoteEl) {
            quoteEl.style.display = 'none';
        }
    }
}
