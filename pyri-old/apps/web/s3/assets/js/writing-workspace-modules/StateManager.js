/**
 * StateManager.js - Central State Management for Writing Workspace
 * 
 * Manages all application state including project data, UI state, and user preferences.
 * Provides reactive state updates with automatic change detection and persistence.
 * 
 * File size: ~400 lines (within modular limits)
 * Dependencies: EventBus.js
 */

class StateManager {
    constructor(eventBus) {
        this.eventBus = eventBus;
        this.state = this.getInitialState();
        this.previousState = {};
        this.watchers = new Map();
        this.middleware = [];
        this.history = [];
        this.maxHistorySize = 25; // Reduced from 50 to prevent memory buildup
        this.debounceTimers = new Map();
        
        // Initialize state management
        this.init();
    }
    
    /**
     * Initialize the state manager
     */
    init() {
        this.setupReactivity();
        this.loadPersistedState();
        log.info('[StateManager] Initialized successfully');
    }
    
    /**
     * Get initial application state
     * 
     * @returns {object} Initial state object
     */
    getInitialState() {
        return {
            // Project state
            project: {
                id: null,
                title: '',
                description: '',
                category: 'article',
                status: 'draft',
                content: '',
                content_plain: '',
                word_count: 0,
                last_modified: null,
                sections: [],
                annotations: [],
                metadata: {}
            },
            
            // Editor state
            editor: {
                initialized: false,
                focused: false,
                selection: null,
                cursor_position: 0,
                scroll_position: 0,
                auto_save_enabled: true,
                auto_save_interval: 30000,
                last_auto_save: null,
                dirty: false,
                conflicts: false
            },
            
            // UI state
            ui: {
                theme: 'light',
                layout: {
                    left_panel_width: 300,
                    right_panel_width: 350,
                    left_panel_collapsed: false,
                    right_panel_collapsed: true,
                    fullscreen: false
                },
                active_view: 'writing',
                loading: false,
                errors: [],
                notifications: []
            },
            
            // Outline state
            outline: {
                items: [],
                selected_item: null,
                expanded_items: new Set(),
                filter: '',
                auto_generate: true
            },
            
            // Chat state
            chat: {
                initialized: false,
                messages: [],
                typing: false,
                connected: false,
                context_mode: 'writing',
                ai_suggestions: []
            },
            
            // Settings state
            settings: {
                auto_save: true,
                spell_check: true,
                grammar_check: false,
                citation_format: 'apa',
                word_count_target: 0,
                reading_mode: 'comfortable',
                font_size: 16,
                line_height: 1.6,
                max_width: 800
            },
            
            // Performance state
            performance: {
                load_time: null,
                save_time: null,
                api_response_times: [],
                memory_usage: null,
                render_time: null
            }
        };
    }
    
    /**
     * Get current state or specific path
     * 
     * @param {string} path - Optional dot-notation path to specific state
     * @returns {*} State value
     */
    getState(path = null) {
        if (path === null) {
            return this.state;
        }
        
        return this.getNestedValue(this.state, path);
    }
    
    /**
     * Set state value at specific path
     * 
     * @param {string} path - Dot-notation path to state property
     * @param {*} value - New value to set
     * @param {object} options - Optional configuration
     */
    setState(path, value, options = {}) {
        const oldValue = this.getNestedValue(this.state, path);
        
        // Apply middleware
        const middlewareResult = this.applyMiddleware('SET_STATE', { path, value, oldValue, options });
        if (middlewareResult.cancelled) {
            return;
        }
        
        // Store previous state for history
        this.storePreviousState();
        
        // Set the new value
        this.setNestedValue(this.state, path, middlewareResult.value || value);
        
        // Add to history
        this.addToHistory('SET', path, oldValue, value);
        
        // Trigger change detection
        this.handleStateChange(path, value, oldValue, options);
        
        // Persist if needed
        if (options.persist !== false) {
            this.persistState(path, value);
        }
    }
    
    /**
     * Update state by merging with existing value
     * 
     * @param {string} path - Dot-notation path to state property
     * @param {object} updates - Object to merge with existing state
     * @param {object} options - Optional configuration
     */
    updateState(path, updates, options = {}) {
        const currentValue = this.getNestedValue(this.state, path);
        const newValue = { ...currentValue, ...updates };
        this.setState(path, newValue, options);
    }
    
    /**
     * Reset state to initial values
     * 
     * @param {string} section - Optional specific section to reset
     */
    resetState(section = null) {
        const initialState = this.getInitialState();
        
        if (section) {
            this.setState(section, initialState[section]);
        } else {
            this.storePreviousState();
            this.state = initialState;
            this.handleStateChange('*', this.state, this.previousState);
        }
        
        this.addToHistory('RESET', section || 'all', this.previousState, this.state);
    }
    
    /**
     * Watch for changes to specific state path
     * 
     * @param {string} path - Dot-notation path to watch
     * @param {function} callback - Function to call on change
     * @param {object} options - Optional configuration
     * @returns {function} Unwatch function
     */
    watch(path, callback, options = {}) {
        const watcherId = this.generateWatcherId();
        
        if (!this.watchers.has(path)) {
            this.watchers.set(path, new Map());
        }
        
        this.watchers.get(path).set(watcherId, {
            callback,
            immediate: options.immediate || false,
            deep: options.deep || false
        });
        
        // Call immediately if requested
        if (options.immediate) {
            callback(this.getNestedValue(this.state, path), undefined, path);
        }
        
        // Return unwatch function
        return () => {
            if (this.watchers.has(path)) {
                this.watchers.get(path).delete(watcherId);
                if (this.watchers.get(path).size === 0) {
                    this.watchers.delete(path);
                }
            }
        };
    }
    
    /**
     * Add middleware for state changes
     * 
     * @param {function} middleware - Middleware function
     */
    addMiddleware(middleware) {
        this.middleware.push(middleware);
    }
    
    /**
     * Apply middleware to state change
     * 
     * @param {string} action - Action type
     * @param {object} payload - Action payload
     * @returns {object} Modified payload
     */
    applyMiddleware(action, payload) {
        let result = { ...payload, cancelled: false };
        
        for (const middleware of this.middleware) {
            result = middleware(action, result) || result;
            if (result.cancelled) {
                break;
            }
        }
        
        return result;
    }
    
    /**
     * Handle state changes and notify watchers
     * 
     * @param {string} path - Changed path
     * @param {*} newValue - New value
     * @param {*} oldValue - Previous value
     * @param {object} options - Change options
     */
    handleStateChange(path, newValue, oldValue, options = {}) {
        // Prevent circular event emissions
        if (options._internal) {
            return;
        }
        
        // Debounce rapid changes if specified
        if (options.debounce) {
            this.debounceStateChange(path, newValue, oldValue, options);
            return;
        }
        
        // Notify specific path watchers
        this.notifyWatchers(path, newValue, oldValue);
        
        // Notify parent path watchers for nested changes
        this.notifyParentWatchers(path, newValue, oldValue);
        
        // Emit global state change event with internal flag to prevent loops
        this.eventBus.emit('state:changed', {
            path,
            newValue,
            oldValue,
            timestamp: new Date(),
            _internal: true
        });
        
        // Update UI dirty state (with internal flag to prevent loops)
        if (path.startsWith('project.') || path.startsWith('editor.')) {
            if (path !== 'editor.dirty') {
                this.setState('editor.dirty', true, { persist: false, _internal: true });
            }
        }
    }
    
    /**
     * Debounce state changes
     * 
     * @param {string} path - Changed path
     * @param {*} newValue - New value
     * @param {*} oldValue - Previous value
     * @param {object} options - Change options
     */
    debounceStateChange(path, newValue, oldValue, options) {
        if (this.debounceTimers.has(path)) {
            clearTimeout(this.debounceTimers.get(path));
        }
        
        const timer = setTimeout(() => {
            this.handleStateChange(path, newValue, oldValue, { ...options, debounce: false });
            this.debounceTimers.delete(path);
        }, options.debounce);
        
        this.debounceTimers.set(path, timer);
    }
    
    /**
     * Notify watchers of state changes
     * 
     * @param {string} path - Changed path
     * @param {*} newValue - New value
     * @param {*} oldValue - Previous value
     */
    notifyWatchers(path, newValue, oldValue) {
        if (this.watchers.has(path)) {
            this.watchers.get(path).forEach(watcher => {
                try {
                    // Check if watcher is an object with callback or just a function
                    const callback = watcher.callback || watcher;
                    if (typeof callback === 'function') {
                        callback(newValue, oldValue, path);
                    }
                } catch (error) {
                    log.error(`Error in state watcher for ${path}:`, error);
                }
            });
        }
    }
    
    /**
     * Notify parent watchers for nested path changes
     * 
     * @param {string} path - Changed path
     * @param {*} newValue - New value
     * @param {*} oldValue - Previous value
     */
    notifyParentWatchers(path, newValue, oldValue) {
        const pathParts = path.split('.');
        
        for (let i = pathParts.length - 1; i > 0; i--) {
            const parentPath = pathParts.slice(0, i).join('.');
            if (this.watchers.has(parentPath)) {
                const parentValue = this.getNestedValue(this.state, parentPath);
                this.notifyWatchers(parentPath, parentValue, undefined);
            }
        }
    }
    
    /**
     * Persist state to localStorage
     * 
     * @param {string} path - State path to persist
     * @param {*} value - Value to persist
     */
    persistState(path, value) {
        try {
            const persistKey = `writing_workspace_state_${path.replace(/\./g, '_')}`;
            localStorage.setItem(persistKey, JSON.stringify(value));
        } catch (error) {
            log.warn('Failed to persist state:', error);
        }
    }
    
    /**
     * Load persisted state from localStorage
     */
    loadPersistedState() {
        const persistablePaths = [
            'ui.theme',
            'ui.layout',
            'settings',
            'outline.expanded_items'
        ];
        
        persistablePaths.forEach(path => {
            try {
                const persistKey = `writing_workspace_state_${path.replace(/\./g, '_')}`;
                const stored = localStorage.getItem(persistKey);
                if (stored) {
                    const value = JSON.parse(stored);
                    this.setNestedValue(this.state, path, value);
                }
            } catch (error) {
                log.warn(`Failed to load persisted state for ${path}:`, error);
            }
        });
    }
    
    /**
     * Set up reactive state system
     */
    setupReactivity() {
        // Watch for auto-save triggers
        this.watch('editor.dirty', (dirty) => {
            if (dirty && this.getState('settings.auto_save')) {
                this.triggerAutoSave();
            }
        });
        
        // Watch for content changes
        this.watch('project.content', (content, oldContent) => {
            if (content !== oldContent) {
                this.updateWordCount();
                this.eventBus.emit(window.WritingWorkspaceEvents.CONTENT_CHANGED, { content });
            }
        });
        
        // Watch for project changes
        this.watch('project', (project, oldProject) => {
            if (project !== oldProject) {
                this.eventBus.emit(window.WritingWorkspaceEvents.PROJECT_CHANGED, { project });
            }
        }, { deep: true });
    }
    
    /**
     * Trigger auto-save functionality
     */
    triggerAutoSave() {
        const lastAutoSave = this.getState('editor.last_auto_save');
        const interval = this.getState('editor.auto_save_interval');
        const now = Date.now();
        
        if (!lastAutoSave || (now - lastAutoSave) >= interval) {
            this.setState('editor.last_auto_save', now);
            this.eventBus.emit(window.WritingWorkspaceEvents.AUTOSAVE_TRIGGERED);
        }
    }
    
    /**
     * Update word count based on content
     */
    updateWordCount() {
        const content = this.getState('project.content_plain') || '';
        const wordCount = content.trim() ? content.trim().split(/\s+/).length : 0;
        this.setState('project.word_count', wordCount, { persist: false });
    }
    
    /**
     * Store previous state for history
     */
    storePreviousState() {
        this.previousState = JSON.parse(JSON.stringify(this.state));
    }
    
    /**
     * Add action to history
     * 
     * @param {string} action - Action type
     * @param {string} path - State path
     * @param {*} oldValue - Previous value
     * @param {*} newValue - New value
     */
    addToHistory(action, path, oldValue, newValue) {
        // Safely clone values for history, handling non-serializable data
        const safeClone = (value) => {
            try {
                const serialized = JSON.stringify(value);
                if (serialized === undefined) {
                    return null; // Handle undefined result from JSON.stringify
                }
                return JSON.parse(serialized);
            } catch (error) {
                // If JSON serialization fails, store a safe representation
                if (value === undefined) return undefined;
                if (value === null) return null;
                if (typeof value === 'function') return '[Function]';
                if (typeof value === 'object') return '[Object]';
                return String(value); // Convert to string as fallback
            }
        };

        this.history.push({
            action,
            path,
            oldValue: safeClone(oldValue),
            newValue: safeClone(newValue),
            timestamp: new Date()
        });
        
        // Maintain max history size - remove oldest entries
        if (this.history.length > this.maxHistorySize) {
            this.history = this.history.slice(-this.maxHistorySize);
        }
    }
    
    /**
     * Get state history
     * 
     * @param {number} limit - Number of recent entries to return
     * @returns {array} History entries
     */
    getHistory(limit = 10) {
        return this.history.slice(-limit);
    }
    
    /**
     * Generate unique watcher ID
     * 
     * @returns {string} Unique ID
     */
    generateWatcherId() {
        return `watcher_${Date.now()}_${Math.random().toString(36).substr(2, 9)}`;
    }
    
    /**
     * Get nested value from object using dot notation
     * 
     * @param {object} obj - Object to search
     * @param {string} path - Dot-notation path
     * @returns {*} Value at path
     */
    getNestedValue(obj, path) {
        return path.split('.').reduce((current, key) => current && current[key], obj);
    }
    
    /**
     * Set nested value in object using dot notation
     * 
     * @param {object} obj - Object to modify
     * @param {string} path - Dot-notation path
     * @param {*} value - Value to set
     */
    setNestedValue(obj, path, value) {
        const keys = path.split('.');
        const lastKey = keys.pop();
        const target = keys.reduce((current, key) => {
            if (!current[key] || typeof current[key] !== 'object') {
                current[key] = {};
            }
            return current[key];
        }, obj);
        
        target[lastKey] = value;
    }
    
    /**
     * Clean up state manager
     */
    destroy() {
        this.watchers.clear();
        this.middleware = [];
        this.history = [];
        this.debounceTimers.forEach(timer => clearTimeout(timer));
        this.debounceTimers.clear();
    }
}

// Export for use in other modules
if (typeof module !== 'undefined' && module.exports) {
    module.exports = StateManager;
} else {
    window.WritingWorkspaceStateManager = StateManager;
}