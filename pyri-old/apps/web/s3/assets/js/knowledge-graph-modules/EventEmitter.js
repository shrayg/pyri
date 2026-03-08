/**
 * Event Emitter Module
 * Simple event emitter for graph-wide events
 * VERSION: es6-modules-20251113
 */

// Get logger from global scope (exposed by logger-bundle.js)
const log = window.log;

export class EventEmitter {
    constructor() {
        this.events = {};
    }

    /**
     * Subscribe to an event
     * @param {string} eventName - Name of the event
     * @param {Function} callback - Function to call when event is emitted
     * @returns {Function} Unsubscribe function
     */
    on(eventName, callback) {
        if (!this.events[eventName]) {
            this.events[eventName] = [];
        }
        this.events[eventName].push(callback);

        // Return unsubscribe function
        return () => {
            this.events[eventName] = this.events[eventName].filter(cb => cb !== callback);
        };
    }

    /**
     * Subscribe to an event (fires only once)
     * @param {string} eventName - Name of the event
     * @param {Function} callback - Function to call when event is emitted
     */
    once(eventName, callback) {
        const onceWrapper = (...args) => {
            callback(...args);
            this.off(eventName, onceWrapper);
        };
        this.on(eventName, onceWrapper);
    }

    /**
     * Unsubscribe from an event
     * @param {string} eventName - Name of the event
     * @param {Function} callback - Function to remove
     */
    off(eventName, callback) {
        if (!this.events[eventName]) return;
        this.events[eventName] = this.events[eventName].filter(cb => cb !== callback);
    }

    /**
     * Emit an event
     * @param {string} eventName - Name of the event
     * @param {...any} args - Arguments to pass to callbacks
     */
    emit(eventName, ...args) {
        if (!this.events[eventName]) return;
        this.events[eventName].forEach(callback => {
            try {
                callback(...args);
            } catch (error) {
                log.error(`[EventEmitter] Error in ${eventName} handler:`, error);
            }
        });
    }

    /**
     * Remove all listeners for an event (or all events if no name provided)
     * @param {string} [eventName] - Name of the event (optional)
     */
    removeAllListeners(eventName) {
        if (eventName) {
            delete this.events[eventName];
        } else {
            this.events = {};
        }
    }
}

// Create global singleton instance
export const graphEvents = new EventEmitter();

// Event names as constants
export const GRAPH_EVENTS = {
    FILTER_CHANGED: 'filter:changed',
    BLOOM_FILTER_CHANGED: 'filter:bloom:changed',
    TOPIC_FILTER_CHANGED: 'filter:topic:changed',
    SOURCE_FILTER_CHANGED: 'filter:source:changed',
    INSIGHT_FILTER_CHANGED: 'filter:insight:changed',
    NODE_TYPE_FILTER_CHANGED: 'filter:nodetype:changed',
    NODE_SELECTED: 'node:selected',
    NODE_DESELECTED: 'node:deselected',
    GRAPH_RENDERED: 'graph:rendered',
    VISIBLE_NODES_CHANGED: 'graph:visiblenodes:changed'
};
