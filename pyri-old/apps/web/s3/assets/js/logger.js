/**
 * Logger - Environment-aware logging utility
 * Uses loglevel library with automatic environment detection from backend API
 *
 * Usage:
 *   import log from './logger.js';  // In ES modules
 *   // OR use window.log globally    // In regular scripts
 *
 *   log.debug('Debug message');     // Development only
 *   log.info('Info message');       // Development only
 *   log.warn('Warning message');    // Development only
 *   log.error('Error message');     // Always visible (production + development)
 *
 * Override log level via localStorage:
 *   localStorage.setItem('loglevel', 'debug');  // Enable all logs
 *   localStorage.setItem('loglevel', 'silent'); // Disable all logs
 */

import log from 'loglevel';

/**
 * Get log level based on environment
 * @param {boolean} isProduction - Whether we're in production
 * @returns {string} Log level name
 */
const getLogLevel = (isProduction) => {
    // Check for localStorage override first (useful for debugging production)
    if (typeof localStorage !== 'undefined') {
        const storedLevel = localStorage.getItem('loglevel');
        if (storedLevel) {
            return storedLevel;
        }
    }

    // In development: show all logs (debug level)
    // In production: show only errors (error level)
    return isProduction ? 'error' : 'debug';
};

/**
 * Initialize logger with default settings
 * Uses hostname check for initial fast setup
 */
const initLogger = () => {
    // Quick initial check based on hostname (fast, no network)
    const isLocalhost = typeof window !== 'undefined' && (
        window.location.hostname === 'localhost' ||
        window.location.hostname === '127.0.0.1'
    );

    // Set initial level (may be updated by backend config)
    const initialLevel = getLogLevel(!isLocalhost);
    log.setLevel(initialLevel);

    log.debug(`[Logger] Initial level: ${initialLevel} (localhost: ${isLocalhost})`);
};

/**
 * Update logger from backend environment config
 * Called after fetching /api/environment-config
 */
const updateLoggerFromConfig = async () => {
    try {
        const response = await fetch('/api/environment-config');
        if (!response.ok) {
            log.warn('[Logger] Failed to fetch environment config:', response.status);
            return;
        }

        const data = await response.json();
        if (!data.success || !data.data) {
            log.warn('[Logger] Invalid environment config response');
            return;
        }

        const isProduction = data.data.computed?.isProduction ?? false;
        const level = getLogLevel(isProduction);

        log.setLevel(level);
        log.debug(`[Logger] Updated from backend - level: ${level} (production: ${isProduction})`);

        // Store environment info globally for other scripts
        if (typeof window !== 'undefined') {
            window.pyriEnvironment = {
                isProduction: isProduction,
                isDevelopment: data.data.computed?.isDevelopment ?? !isProduction,
                isDebug: data.data.computed?.isDebug ?? false,
                appEnv: data.data.APP_ENV || 'unknown'
            };
        }
    } catch (error) {
        log.warn('[Logger] Error fetching environment config:', error.message);
    }
};

// Initialize immediately with hostname-based detection
initLogger();

// Update from backend config (async, non-blocking)
if (typeof window !== 'undefined') {
    updateLoggerFromConfig();
}

// Export for ES modules
export default log;
export { log, initLogger, updateLoggerFromConfig };

// Expose globally for non-module scripts
if (typeof window !== 'undefined') {
    window.log = log;
}
