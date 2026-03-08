/**
 * Chat Manager Module
 * VERSION: es6-modules-20251112
 * Handles chat interface and AI interactions
 */

import { escapeHtml } from './Utils.js';

// Get logger from global scope (exposed by logger-bundle.js)
const log = window.log;

export class ChatManager {
    constructor(stateManager) {
        this.stateManager = stateManager;
        this._domCache = {};
    }

    getCachedElement(id) {
        if (!this._domCache[id]) {
            this._domCache[id] = document.getElementById(id);
        }
        return this._domCache[id];
    }

    // Load chat history from the API
    async loadChatHistory() {
        const conversationKey = 'general';

        try {
            log.info('[ChatManager] Loading history for conversation key:', conversationKey);

            // Direct fetch to AI service endpoint (no OpenAPI client)
            const response = await fetch(`/api/_chat?action=get_history&conversation_key=${conversationKey}`, {
                method: 'GET',
                headers: {
                    'Content-Type': 'application/json'
                }
            });

            const data = await response.json();

            if (data && data.success && data.data && data.data.messages) {
                const chatMessages = this.getCachedElement('chat-messages');
                if (!chatMessages) return;

                // Clear existing messages
                chatMessages.innerHTML = '';

                // Render each message
                data.data.messages.forEach(message => {
                    const sender = message.role === 'human' ? 'user' : 'ai';
                    this.addChatMessage(message.content, sender);
                });

                log.info('[ChatManager] Loaded', data.data.messages.length, 'messages from general conversation');
            } else {
                log.info('[ChatManager] No chat history found or empty conversation');
            }
        } catch (error) {
            // For new users or missing history, this is expected - just log debug info
            log.debug('[ChatManager] No existing chat history (expected for new users):', error);
            // Don't show error to user, just continue with empty history
        }
    }

    // Extracted from lines 3738-3756
    async sendChatMessage() {
        const chatInput = document.getElementById('chat-input');
        const chatMessages = this.getCachedElement('chat-messages');

        if (!chatInput || !chatMessages) return;

        const message = chatInput.value.trim();
        if (!message) return;

        // Add user message to chat
        this.addChatMessage(message, 'user');
        chatInput.value = '';

        // Show typing indicator while waiting for response
        this.showTypingIndicator();

        // TODO: Send message to Pyri chat API
        // For now, show a placeholder response
        setTimeout(() => {
            this.hideTypingIndicator();
            this.addChatMessage('I\'m analyzing your knowledge graph. This feature is coming soon!', 'ai');
        }, 1000);
    }

    // Extracted from lines 3761-3775
    addChatMessage(text, sender) {
        const chatMessages = this.getCachedElement('chat-messages');
        if (!chatMessages) return;

        const messageDiv = document.createElement('div');
        messageDiv.className = `pyri-message ${sender}`;
        messageDiv.innerHTML = `
            <div class="pyri-message-bubble">
                ${escapeHtml(text)}
            </div>
        `;

        chatMessages.appendChild(messageDiv);
        chatMessages.scrollTop = chatMessages.scrollHeight;
    }

    /**
     * Show typing indicator (thinking bubble)
     */
    showTypingIndicator() {
        const chatMessages = this.getCachedElement('chat-messages');
        if (!chatMessages) return;

        const typingElement = document.createElement('div');
        typingElement.className = 'pyri-message ai typing-indicator';
        typingElement.innerHTML = `
            <div class="pyri-message-bubble">
                <div class="typing-dots">
                    <span></span><span></span><span></span>
                </div>
            </div>
        `;

        chatMessages.appendChild(typingElement);
        chatMessages.scrollTop = chatMessages.scrollHeight;
    }

    /**
     * Hide typing indicator
     */
    hideTypingIndicator() {
        const chatMessages = this.getCachedElement('chat-messages');
        if (!chatMessages) return;

        const typingIndicator = chatMessages.querySelector('.typing-indicator');
        if (typingIndicator) {
            typingIndicator.remove();
        }
    }
}
