/**
 * Socket.IO Configuration Module (DEPRECATED)
 *
 * Socket.IO has been removed from Pyri. This file is kept as a stub
 * to prevent breaking existing references.
 */

const SOCKET_CONFIG = {
    enabled: false
};

// Export for legacy compatibility
if (typeof window !== 'undefined') {
    window.SOCKET_CONFIG = SOCKET_CONFIG;
}

if (typeof module !== 'undefined' && module.exports) {
    module.exports = SOCKET_CONFIG;
}
