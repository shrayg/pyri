/**
 * Socket.IO Client Usage Examples
 *
 * This file demonstrates how to use the Socket.IO client with JWT authentication
 * in various scenarios like EventManager, NotesManager, Chat, etc.
 */

// ==============================================
// Example 1: Basic Connection
// ==============================================
async function basicConnectionExample() {
    try {
        // Connect to socket server (JWT token is automatically included)
        const socket = await window.socketClient.connect();
        log.info('Connected to socket server:', socket.id);

        // Now you can use the socket
        socket.emit('hello', { message: 'Hello from client!' });

    } catch (error) {
        log.error('Failed to connect:', error);
    }
}

// ==============================================
// Example 2: Listen for Chat Events
// ==============================================
async function chatEventsExample() {
    // Get socket instance
    const socket = await window.socketClient.getSocket();

    // Listen for thought capture events
    socket.on('chat:thought_capture', async (data) => {
        log.info('Thought capture event received:', data);

        // Display inline prompt
        showInlineChatPrompt(data);

        // Make API request to fetch updated chat history
        const chatApi = new PyriAPIClient.ChatApi(PyriAPIClient.ApiClient.instance);
        try {
            const response = await chatApi.getChatHistory('get_history', data.conversationKey);
            log.info('Updated chat history:', response);
        } catch (error) {
            log.error('Failed to fetch chat history:', error);
        }
    });

    // Listen for AI response events
    socket.on('chat:ai_response', (data) => {
        log.info('AI response:', data.message);
        displayAIMessage(data);
    });
}

// ==============================================
// Example 3: EventManager Integration
// ==============================================
class EventManager {
    constructor() {
        this.socket = null;
        this.initializeSocket();
    }

    async initializeSocket() {
        try {
            this.socket = await window.socketClient.getSocket();

            // Register event listeners
            this.socket.on('event:new_highlight', (data) => {
                this.handleNewHighlight(data);
            });

            this.socket.on('event:note_updated', (data) => {
                this.handleNoteUpdate(data);
            });

            this.socket.on('event:collaboration', (data) => {
                this.handleCollaborationEvent(data);
            });

        } catch (error) {
            log.error('EventManager socket initialization failed:', error);
        }
    }

    handleNewHighlight(data) {
        log.info('New highlight event:', data);
        // Update UI with new highlight
    }

    handleNoteUpdate(data) {
        log.info('Note updated:', data);
        // Refresh notes in UI
    }

    handleCollaborationEvent(data) {
        log.info('Collaboration event:', data);
        // Update collaborative session
    }

    // Send event to server
    async sendEvent(eventType, eventData) {
        if (!this.socket || !window.socketClient.connected) {
            log.warn('Socket not connected, attempting to connect...');
            this.socket = await window.socketClient.getSocket();
        }

        this.socket.emit(eventType, eventData, (acknowledgement) => {
            log.info('Event acknowledged:', acknowledgement);
        });
    }
}

// ==============================================
// Example 4: NotesManager Integration
// ==============================================
class NotesManager {
    constructor(bookId) {
        this.bookId = bookId;
        this.socket = null;
        this.initializeSocket();
    }

    async initializeSocket() {
        this.socket = await window.socketClient.getSocket();

        // Join book-specific room for targeted events
        this.socket.emit('join:book_room', { bookId: this.bookId });

        // Listen for notes events specific to this book
        this.socket.on(`notes:${this.bookId}:created`, (data) => {
            this.onNoteCreated(data);
        });

        this.socket.on(`notes:${this.bookId}:updated`, (data) => {
            this.onNoteUpdated(data);
        });

        this.socket.on(`notes:${this.bookId}:deleted`, (data) => {
            this.onNoteDeleted(data);
        });
    }

    onNoteCreated(data) {
        log.info('Note created:', data);
        // Add note to UI
    }

    onNoteUpdated(data) {
        log.info('Note updated:', data);
        // Update note in UI
    }

    onNoteDeleted(data) {
        log.info('Note deleted:', data);
        // Remove note from UI
    }

    // Create note and notify via socket
    async createNote(noteData) {
        // First, save via API
        const notesApi = new PyriAPIClient.NotesApi(PyriAPIClient.ApiClient.instance);
        const savedNote = await notesApi.createNote(noteData);

        // Then notify other clients via socket
        this.socket.emit('notes:create', {
            bookId: this.bookId,
            note: savedNote
        });

        return savedNote;
    }

    cleanup() {
        // Leave book room when done
        if (this.socket) {
            this.socket.emit('leave:book_room', { bookId: this.bookId });
        }
    }
}

// ==============================================
// Example 5: Real-time Collaboration
// ==============================================
async function collaborationExample() {
    const socket = await window.socketClient.getSocket();

    // Join collaboration session
    socket.emit('collaboration:join', {
        documentId: 'doc_123',
        userId: localStorage.getItem('pyri_user_id')
    });

    // Listen for cursor positions from other users
    socket.on('collaboration:cursor_move', (data) => {
        log.info('User cursor moved:', data.userId, data.position);
        updateOtherUserCursor(data);
    });

    // Send cursor position updates
    function sendCursorUpdate(position) {
        socket.emit('collaboration:cursor_move', {
            documentId: 'doc_123',
            position: position
        });
    }

    // Listen for content changes
    socket.on('collaboration:content_change', (data) => {
        log.info('Content changed by:', data.userId);
        applyRemoteChanges(data.changes);
    });
}

// ==============================================
// Example 6: Error Handling and Reconnection
// ==============================================
async function errorHandlingExample() {
    const socket = await window.socketClient.getSocket();

    // Handle disconnection
    socket.on('disconnect', (reason) => {
        log.warn('Socket disconnected:', reason);

        if (reason === 'io server disconnect') {
            // Server disconnected us, need to reconnect manually
            window.socketClient.connect();
        }
        // Other disconnection reasons will auto-reconnect
    });

    // Handle reconnection
    socket.on('reconnect', (attemptNumber) => {
        log.info('Socket reconnected after', attemptNumber, 'attempts');
        // Re-join rooms, re-subscribe to events if needed
        rejoinRooms();
    });

    // Handle connection errors
    socket.on('connect_error', (error) => {
        log.error('Connection error:', error.message);

        if (error.message.includes('authentication')) {
            log.warn('JWT token might be expired, refreshing...');
            // Handle token refresh logic
        }
    });
}

// ==============================================
// Example 7: Cleanup on Page Unload
// ==============================================
window.addEventListener('beforeunload', () => {
    // Disconnect socket gracefully
    if (window.socketClient && window.socketClient.connected) {
        window.socketClient.disconnect();
    }
});

// ==============================================
// Helper Functions (implement as needed)
// ==============================================
function showInlineChatPrompt(data) {
    // Implement UI logic to show chat prompt
}

function displayAIMessage(data) {
    // Implement UI logic to display AI message
}

function updateOtherUserCursor(data) {
    // Implement logic to show other user's cursor
}

function applyRemoteChanges(changes) {
    // Implement logic to apply remote content changes
}

function rejoinRooms() {
    // Re-join any rooms after reconnection
}

// Export for use in other modules
if (typeof window !== 'undefined') {
    window.SocketClientExamples = {
        basicConnectionExample,
        chatEventsExample,
        collaborationExample,
        errorHandlingExample,
        EventManager,
        NotesManager
    };
}
