/**
 * EventBus.js - Central Event Management System for Writing Workspace
 * 
 * Handles all inter-module communication and events within the writing workspace.
 * Provides a centralized pub/sub system for modular component communication.
 * 
 * File size: ~200 lines (within modular limits)
 * Dependencies: None (standalone module)
 */

class EventBus {
    constructor() {
        this.events = new Map();
        this.onceEvents = new Map();
        this.debugging = false;
        this.eventHistory = [];
        this.maxHistorySize = 100;
        this.eventStack = [];
        this.maxEventDepth = 50;
        this.eventCounts = new Map();
        this.maxEventFrequency = 100;
        
        // Initialize event bus
        this.init();
    }
    
    /**
     * Initialize the event bus system
     */
    init() {
        this.log('EventBus initialized');
        
        // Set up error handling for unhandled events
        this.setupErrorHandling();
        
        // Optional: Enable debugging in development
        if (window.location.hostname === 'localhost' || window.location.hostname.includes('dev')) {
            this.enableDebugging();
        }
    }
    
    /**
     * Subscribe to an event
     * 
     * @param {string} eventName - Name of the event to listen for
     * @param {function} callback - Function to call when event is triggered
     * @param {object} options - Optional configuration
     * @returns {function} Unsubscribe function
     */
    on(eventName, callback, options = {}) {
        if (typeof eventName !== 'string' || typeof callback !== 'function') {
            throw new Error('EventBus.on() requires eventName (string) and callback (function)');
        }
        
        if (!this.events.has(eventName)) {
            this.events.set(eventName, []);
        }
        
        const subscription = {
            callback,
            priority: options.priority || 0,
            context: options.context || null,
            once: false,
            id: this.generateSubscriptionId()
        };
        
        this.events.get(eventName).push(subscription);
        
        // Sort by priority (higher priority first)
        this.events.get(eventName).sort((a, b) => b.priority - a.priority);
        
        this.log(`Subscribed to event: ${eventName}`, { subscription });
        
        // Return unsubscribe function
        return () => this.off(eventName, subscription.id);
    }
    
    /**
     * Subscribe to an event that will only fire once
     * 
     * @param {string} eventName - Name of the event to listen for
     * @param {function} callback - Function to call when event is triggered
     * @param {object} options - Optional configuration
     * @returns {function} Unsubscribe function
     */
    once(eventName, callback, options = {}) {
        const unsubscribe = this.on(eventName, (...args) => {
            unsubscribe();
            callback(...args);
        }, options);
        
        return unsubscribe;
    }
    
    /**
     * Unsubscribe from an event
     * 
     * @param {string} eventName - Name of the event
     * @param {string|function} callbackOrId - Callback function or subscription ID
     */
    off(eventName, callbackOrId) {
        if (!this.events.has(eventName)) {
            return;
        }
        
        const subscriptions = this.events.get(eventName);
        const index = subscriptions.findIndex(sub => 
            sub.id === callbackOrId || sub.callback === callbackOrId
        );
        
        if (index !== -1) {
            subscriptions.splice(index, 1);
            this.log(`Unsubscribed from event: ${eventName}`);
            
            if (subscriptions.length === 0) {
                this.events.delete(eventName);
            }
        }
    }
    
    /**
     * Emit an event to all subscribers
     * 
     * @param {string} eventName - Name of the event to emit
     * @param {*} data - Data to pass to event handlers
     * @param {object} options - Optional configuration
     */
    emit(eventName, data = null, options = {}) {
        // Check for recursive event depth
        if (this.eventStack.length >= this.maxEventDepth) {
            log.error(`EventBus: Maximum event depth (${this.maxEventDepth}) exceeded. Possible infinite loop detected.`);
            log.error('Event stack:', this.eventStack);
            return null;
        }
        
        // Check for rapid repeated events
        const now = Date.now();
        const eventKey = `${eventName}_${now}`;
        const eventCount = this.eventCounts.get(eventKey) || 0;
        
        if (eventCount >= this.maxEventFrequency) {
            log.error(`EventBus: Event '${eventName}' fired ${eventCount} times in same millisecond. Possible infinite loop.`);
            return null;
        }
        
        this.eventCounts.set(eventKey, eventCount + 1);
        
        // Clean up old event counts every 1000ms
        if (eventCount === 0) {
            setTimeout(() => {
                this.eventCounts.delete(eventKey);
            }, 1000);
        }
        
        // Add to event stack
        this.eventStack.push(eventName);
        
        const event = {
            name: eventName,
            data,
            timestamp: new Date(),
            options,
            cancelled: false,
            preventDefault: function() { this.cancelled = true; }
        };
        
        this.addToHistory(event);
        this.log(`Emitting event: ${eventName}`, { event });
        
        if (!this.events.has(eventName)) {
            this.log(`No subscribers for event: ${eventName}`);
            this.eventStack.pop();
            return event;
        }
        
        const subscriptions = this.events.get(eventName);
        
        // Execute callbacks in priority order
        for (const subscription of subscriptions) {
            if (event.cancelled && !options.ignoreCancel) {
                this.log(`Event cancelled: ${eventName}`);
                break;
            }
            
            try {
                if (subscription.context) {
                    subscription.callback.call(subscription.context, event);
                } else {
                    subscription.callback(event);
                }
            } catch (error) {
                log.error(`Error in event handler for ${eventName}:`, error);
                // Don't emit error events if we're already handling an error
                if (eventName !== 'error') {
                    this.emit('error', { 
                        originalEvent: eventName, 
                        error, 
                        subscription 
                    });
                }
            }
        }
        
        // Remove from event stack
        this.eventStack.pop();
        
        return event;
    }
    
    /**
     * Remove all subscribers for an event or all events
     * 
     * @param {string} eventName - Optional specific event to clear
     */
    clear(eventName = null) {
        if (eventName) {
            this.events.delete(eventName);
            this.log(`Cleared all subscribers for event: ${eventName}`);
        } else {
            this.events.clear();
            this.onceEvents.clear();
            this.log('Cleared all event subscribers');
        }
    }
    
    /**
     * Get list of all registered events
     * 
     * @returns {string[]} Array of event names
     */
    getEvents() {
        return Array.from(this.events.keys());
    }
    
    /**
     * Get number of subscribers for an event
     * 
     * @param {string} eventName - Name of the event
     * @returns {number} Number of subscribers
     */
    getSubscriberCount(eventName) {
        return this.events.has(eventName) ? this.events.get(eventName).length : 0;
    }
    
    /**
     * Enable debugging mode
     */
    enableDebugging() {
        this.debugging = true;
        this.log('EventBus debugging enabled');
    }
    
    /**
     * Disable debugging mode
     */
    disableDebugging() {
        this.debugging = false;
    }
    
    /**
     * Get event history for debugging
     * 
     * @param {number} limit - Number of recent events to return
     * @returns {array} Recent events
     */
    getHistory(limit = 10) {
        return this.eventHistory.slice(-limit);
    }
    
    /**
     * Clear event history
     */
    clearHistory() {
        this.eventHistory = [];
        this.log('Event history cleared');
    }
    
    /**
     * Generate unique subscription ID
     * 
     * @returns {string} Unique ID
     */
    generateSubscriptionId() {
        return `sub_${Date.now()}_${Math.random().toString(36).substr(2, 9)}`;
    }
    
    /**
     * Add event to history for debugging
     * 
     * @param {object} event - Event object
     */
    addToHistory(event) {
        this.eventHistory.push({
            name: event.name,
            timestamp: event.timestamp,
            dataType: typeof event.data,
            hasData: event.data !== null && event.data !== undefined
        });
        
        // Maintain max history size
        if (this.eventHistory.length > this.maxHistorySize) {
            this.eventHistory.shift();
        }
    }
    
    /**
     * Set up global error handling
     */
    setupErrorHandling() {
        // Handle unhandled promise rejections in event handlers
        window.addEventListener('unhandledrejection', (event) => {
            this.emit('unhandledRejection', {
                reason: event.reason,
                promise: event.promise
            });
        });
        
        // Handle global errors in event handlers
        window.addEventListener('error', (event) => {
            this.emit('globalError', {
                message: event.message,
                filename: event.filename,
                lineno: event.lineno,
                colno: event.colno,
                error: event.error
            });
        });
    }
    
    /**
     * Log debug information
     * 
     * @param {string} message - Log message
     * @param {object} data - Optional data to log
     */
    log(message, data = null) {
        if (this.debugging) {
            if (data) {
                log.info(`[EventBus] ${message}`, data);
            } else {
                log.info(`[EventBus] ${message}`);
            }
        }
    }
    
    /**
     * Destroy the event bus and clean up
     */
    destroy() {
        this.clear();
        this.clearHistory();
        this.log('EventBus destroyed');
    }
}

/**
 * Commonly used event names for the Writing Workspace
 * Helps maintain consistency across modules
 */
window.WritingWorkspaceEvents = {
    // Content events
    CONTENT_CHANGED: 'content:changed',
    CONTENT_SAVED: 'content:saved',
    CONTENT_LOADED: 'content:loaded',
    AUTOSAVE_TRIGGERED: 'content:autosave',
    
    // UI events
    UI_READY: 'ui:ready',
    UI_RESIZE: 'ui:resize',
    UI_THEME_CHANGED: 'ui:theme:changed',
    TAB_CHANGED: 'ui:tab:changed',
    
    // Editor events
    EDITOR_INITIALIZED: 'editor:initialized',
    EDITOR_FOCUS: 'editor:focus',
    EDITOR_BLUR: 'editor:blur',
    EDITOR_SELECTION_CHANGED: 'editor:selection:changed',
    
    // Project events
    PROJECT_LOADED: 'project:loaded',
    PROJECT_SAVED: 'project:saved',
    PROJECT_CHANGED: 'project:changed',
    
    // Outline events
    OUTLINE_UPDATED: 'outline:updated',
    OUTLINE_ITEM_SELECTED: 'outline:item:selected',
    OUTLINE_LOADED: 'outline:loaded',
    OUTLINE_SAVED: 'outline:saved',
    OUTLINE_SYNC_ERROR: 'outline:sync:error',
    
    // Chat events
    CHAT_MESSAGE_SENT: 'chat:message:sent',
    CHAT_MESSAGE_RECEIVED: 'chat:message:received',
    CHAT_READY: 'chat:ready',
    
    // Error events
    ERROR_OCCURRED: 'error:occurred',
    API_ERROR: 'error:api',
    VALIDATION_ERROR: 'error:validation'
};

// Create a single global instance
const globalEventBus = new EventBus();

// Export for use in other modules
if (typeof module !== 'undefined' && module.exports) {
    module.exports = { EventBus, WritingWorkspaceEvents, globalEventBus };
} else {
    // Browser environment - make available globally
    window.EventBus = EventBus;
    window.WritingWorkspaceEvents = WritingWorkspaceEvents;
    window.WritingWorkspaceEventBus = globalEventBus;
}