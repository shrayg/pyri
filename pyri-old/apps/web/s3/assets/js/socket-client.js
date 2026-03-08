/**
 * Socket.IO Client Module (DEPRECATED)
 *
 * Socket.IO has been removed from Pyri. This file is kept as a stub
 * to prevent breaking existing references.
 */

class SocketClient {
    constructor() {
        this.socket = null;
        this.isConnected = false;
        this.isConnecting = false;
        this.eventHandlers = new Map();
    }

    async connect() {
        if (window.SOCKET_CONFIG && !window.SOCKET_CONFIG.enabled) {
            if (window.log) {
                window.log.info('Socket.IO is disabled');
            }
            return null;
        }
        return null;
    }

    async getSocket() {
        return null;
    }

    on(event, handler) {
        // No-op
    }

    off(event, handler) {
        // No-op
    }

    emit(event, data, callback) {
        // No-op
    }

    disconnect() {
        // No-op
    }

    get connected() {
        return false;
    }
}

// Create global singleton instance for backward compatibility
if (typeof window !== 'undefined') {
    window.socketClient = new SocketClient();
    window.SocketClient = SocketClient;
}

// Export for module usage
if (typeof module !== 'undefined' && module.exports) {
    module.exports = SocketClient;
}
