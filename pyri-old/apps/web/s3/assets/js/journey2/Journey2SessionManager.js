/**
 * Journey2 Session Manager
 *
 * Centralized session management for Journey 2 components.
 * Handles session lifecycle and provides configuration to all components.
 *
 * @see PYR-37 Frontend-Backend Integration
 */

export class Journey2SessionManager {
    constructor(readingInterface, options = {}) {
        this.readingInterface = readingInterface;

        // Endpoint configuration - can be overridden via options
        this.config = {
            // Use mock endpoints by default, switch to real for production
            useMockEndpoints: options.useMockEndpoints ?? true,

            // Real API endpoints (Phase 2A orchestration)
            endpoints: {
                session: options.sessionEndpoint || '/api/journey2/session',
                response: options.responseEndpoint || '/api/journey2/response',
                summary: options.summaryEndpoint || '/api/journey2/summary',
                transcript: options.transcriptEndpoint || '/api/journey2/transcript',
                sketch: options.sketchEndpoint || '/api/journey2/sketch',
            },

            // Mock API endpoints (Phase 1B testing)
            mockEndpoints: {
                response: '/api/journey2/mock/response',
                summary: '/api/journey2/mock/summary',
            },
        };

        // Session state
        this.sessionId = null;
        this.sessionStatus = null;
        this.bookId = null;
        this.chapterId = null;
        this.sessionStartTime = null;

        // Pre-read and target delta data
        this.chapterPreread = null;
        this.targetDelta = null;

        // Initialized flag
        this.initialized = false;
    }

    /**
     * Get the appropriate endpoint based on configuration
     */
    getEndpoint(name) {
        if (this.config.useMockEndpoints && this.config.mockEndpoints[name]) {
            return this.config.mockEndpoints[name];
        }
        return this.config.endpoints[name];
    }

    /**
     * Initialize session for current book/chapter
     * Call this when the reader opens a chapter
     */
    async initSession(bookId, chapterId) {
        this.bookId = bookId;
        this.chapterId = chapterId;

        if (this.config.useMockEndpoints) {
            // For mock mode, generate a local session ID
            this.sessionId = `j2-mock-${Date.now()}`;
            this.sessionStatus = 'ready';
            this.sessionStartTime = Date.now();
            this.initialized = true;
            return { sessionId: this.sessionId, status: 'ready' };
        }

        try {
            // Call real session API to start session
            const startResponse = await fetch(`${this.config.endpoints.session}?action=start`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Authorization': `Bearer ${this.getAuthToken()}`,
                },
                body: JSON.stringify({
                    book_id: bookId,
                    chapter_id: chapterId,
                }),
            });

            if (!startResponse.ok) {
                throw new Error(`Session start API error: ${startResponse.status}`);
            }

            const startData = await startResponse.json();
            this.sessionId = startData.data?.session_id || startData.session_id;
            this.sessionStatus = startData.data?.status || startData.status;
            this.sessionStartTime = Date.now();

            // Check if session was resumed (already has data)
            const resumed = startData.data?.resumed || false;

            // Note: Don't activate here - let prepareSession() set status to 'ready'
            // The calling code should call prepareSession() after initSession()
            // which will analyze chapter content and set status to 'ready'

            this.initialized = true;

            return {
                sessionId: this.sessionId,
                status: this.sessionStatus,
                resumed,
            };
        } catch (error) {
            console.error('Failed to initialize Journey2 session:', error);
            // Fallback to mock session ID
            this.sessionId = `j2-fallback-${Date.now()}`;
            this.sessionStatus = 'fallback';
            this.sessionStartTime = Date.now();
            this.initialized = true;
            return { sessionId: this.sessionId, status: 'fallback', error: error.message };
        }
    }

    /**
     * Prepare session with chapter pre-read and target delta
     * This analyzes the chapter content and creates personalized learning targets
     *
     * @param {string} chapterText - The chapter text content
     * @param {string} chapterTitle - The chapter title
     * @param {string|null} bookContext - Optional book context (title, author, description)
     * @returns {Promise<{status: string, chapter_preread?: object, target_delta?: object}>}
     */
    async prepareSession(chapterText, chapterTitle, bookContext = null) {
        if (!this.sessionId) {
            throw new Error('No session to prepare');
        }

        if (this.config.useMockEndpoints) {
            // Mock pre-read data for development
            this.chapterPreread = {
                chapter_id: String(this.chapterId),
                key_concepts: [
                    { name: 'Mock Concept 1', description: 'A key concept from this chapter', importance: 'critical' },
                    { name: 'Mock Concept 2', description: 'Another important concept', importance: 'important' },
                ],
                main_arguments: [],
                examples: [],
                estimated_read_time_minutes: 15,
                difficulty_level: 'intermediate',
                prerequisite_concepts: [],
            };
            this.targetDelta = null;
            return { status: 'ready', chapter_preread: this.chapterPreread };
        }

        try {
            const response = await fetch(`${this.config.endpoints.session}?action=prepare`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Authorization': `Bearer ${this.getAuthToken()}`,
                },
                body: JSON.stringify({
                    session_id: this.sessionId,
                    chapter_text: chapterText,
                    chapter_title: chapterTitle,
                    book_context: bookContext,
                }),
            });

            if (!response.ok) {
                const errorData = await response.json().catch(() => ({}));
                throw new Error(errorData.error || `Session prepare API error: ${response.status}`);
            }

            const data = await response.json();

            // Store pre-read and target delta data
            this.chapterPreread = data.data?.chapter_preread || null;
            this.targetDelta = data.data?.target_delta || null;
            this.sessionStatus = data.data?.status || 'ready';

            return {
                status: this.sessionStatus,
                chapter_preread: this.chapterPreread,
                target_delta: this.targetDelta,
            };
        } catch (error) {
            console.error('Failed to prepare Journey2 session:', error);
            // Don't throw - preparation failure should not block reading
            return { status: 'prepare_failed', error: error.message };
        }
    }

    /**
     * Activate a session so it can accept interactions
     * Called automatically after session start
     */
    async activateSession() {
        if (!this.sessionId) {
            throw new Error('No session to activate');
        }

        const response = await fetch(`${this.config.endpoints.session}?action=activate`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Authorization': `Bearer ${this.getAuthToken()}`,
            },
            body: JSON.stringify({
                session_id: this.sessionId,
            }),
        });

        if (!response.ok) {
            const errorData = await response.json().catch(() => ({}));
            throw new Error(errorData.error || `Session activate API error: ${response.status}`);
        }

        const data = await response.json();
        this.sessionStatus = data.data?.status || data.status || 'active';
        return data;
    }

    /**
     * Get current session ID
     * Returns null if session not initialized
     */
    getSessionId() {
        return this.sessionId;
    }

    /**
     * Get configuration for AskPyriTab component
     */
    getAskPyriConfig() {
        return {
            endpoint: this.getEndpoint('chat'),
            sessionId: this.sessionId,
        };
    }

    /**
     * Get configuration for SessionSummaryModal component
     */
    getSummaryConfig() {
        return {
            endpoint: this.getEndpoint('summary'),
            sessionId: this.sessionId,
        };
    }

    /**
     * Get configuration for transcript operations
     */
    getTranscriptConfig() {
        return {
            endpoint: this.getEndpoint('transcript'),
            sessionId: this.sessionId,
        };
    }

    /**
     * Get the chapter pre-read data
     * @returns {object|null} Pre-read analysis or null if not prepared
     */
    getChapterPreread() {
        return this.chapterPreread;
    }

    /**
     * Get the target delta data
     * @returns {object|null} Target delta or null if not prepared
     */
    getTargetDelta() {
        return this.targetDelta;
    }

    /**
     * Check if session has been prepared with pre-read
     * @returns {boolean}
     */
    isPrepared() {
        return this.chapterPreread !== null;
    }

    /**
     * End the current session
     */
    async endSession(transcript = [], latticeAfter = [], durationMinutes = 0) {
        if (!this.sessionId || this.config.useMockEndpoints) {
            this.sessionId = null;
            this.sessionStatus = 'ended';
            return { status: 'ended' };
        }

        try {
            const response = await fetch(`${this.config.endpoints.session}?action=end`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Authorization': `Bearer ${this.getAuthToken()}`,
                },
                body: JSON.stringify({
                    session_id: this.sessionId,
                    transcript,
                    lattice_after: latticeAfter,
                    duration_minutes: durationMinutes,
                }),
            });

            const data = await response.json();
            this.sessionStatus = 'ended';

            return data;
        } catch (error) {
            console.error('Failed to end Journey2 session:', error);
            return { status: 'error', error: error.message };
        }
    }

    /**
     * Get auth token from storage
     */
    getAuthToken() {
        return localStorage.getItem('auth_token') || sessionStorage.getItem('auth_token') || '';
    }

    /**
     * Check if session is active
     */
    isActive() {
        return this.initialized && this.sessionId &&
               !['ended', 'completed', 'failed'].includes(this.sessionStatus);
    }
}
