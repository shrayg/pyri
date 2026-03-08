export class SessionSummaryModal {
    constructor(readingInterface, options = {}) {
        this.readingInterface = readingInterface;
        this.endpoint = options.endpoint || '/api/journey2/mock/summary';
        // Session ID should be provided by Journey2SessionManager
        this.sessionId = options.sessionId || null;
        this._fallbackSessionId = `j2-local-${Date.now()}`;

        this.completeSessionBtn = document.getElementById('completeSessionBtn');
        this.viewSummariesBtn = document.getElementById('viewSummariesBtn');

        if (!this.completeSessionBtn) return;

        this.ensureModal();
        this.bindEvents();
    }

    bindEvents() {
        this.completeSessionBtn.addEventListener('click', (e) => {
            e.preventDefault();
            this.loadAndShowSummary();
        });

        if (this.viewSummariesBtn) {
            this.viewSummariesBtn.addEventListener('click', (e) => {
                e.preventDefault();
                this.loadAndShowSummary();
            });
        }
    }

    ensureModal() {
        if (document.getElementById('journey2-summary-modal')) return;

        const modal = document.createElement('div');
        modal.className = 'modal fade';
        modal.id = 'journey2-summary-modal';
        modal.tabIndex = -1;
        modal.setAttribute('aria-hidden', 'true');
        modal.innerHTML = `
            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Session Summary</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="summary-section" data-section="mirror">
                            <h6>Mirror</h6>
                            <div class="summary-content"></div>
                        </div>
                        <hr>
                        <div class="summary-section" data-section="targetDelta">
                            <h6>Target Delta</h6>
                            <div class="summary-content"></div>
                        </div>
                        <hr>
                        <div class="summary-section" data-section="latticeGrowth">
                            <h6>Lattice Growth</h6>
                            <div class="summary-content"></div>
                        </div>
                        <hr>
                        <div class="summary-section" data-section="sketchUpdates">
                            <h6>Sketch Updates</h6>
                            <div class="summary-content"></div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        `;

        document.body.appendChild(modal);
    }

    async loadAndShowSummary() {
        const payload = this.buildRequest();
        const modalEl = document.getElementById('journey2-summary-modal');
        const modal = new bootstrap.Modal(modalEl);

        this.setSectionContent('mirror', 'Loading...');
        this.setSectionContent('targetDelta', 'Loading...');
        this.setSectionContent('latticeGrowth', 'Loading...');
        this.setSectionContent('sketchUpdates', 'Loading...');

        modal.show();

        try {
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
                throw new Error(errorData.error || `Summary API error: ${response.status}`);
            }

            const data = await response.json();
            // Handle different response formats:
            // - Mock API: { summary: {...}, progress: {...}, recommendations: {...} }
            // - Real API: { data: { summary: {...}, progress: {...}, ... } }
            // - Direct: { summary: {...}, progress: {...}, ... }
            const output = data.data || data;

            this.renderSummary(output);
        } catch (error) {
            this.setSectionContent('mirror', 'Unable to load summary yet.');
            this.setSectionContent('targetDelta', '');
            this.setSectionContent('latticeGrowth', '');
            this.setSectionContent('sketchUpdates', '');
        }
    }

    renderSummary(output) {
        const summary = output.summary || {};
        const progress = output.progress || {};
        const recommendations = output.recommendations || {};

        const mirrorLines = [
            ...(summary.keyTakeaways || []),
            ...(summary.questionsRaised || []),
        ];
        const mirrorText = mirrorLines.length ? mirrorLines.join('\n') : 'No highlights captured yet.';

        const targetDeltaText = `Target concepts covered: ${progress.targetConceptsCovered ?? 'N/A'}%\n` +
            `Target connections made: ${progress.targetConnectionsMade ?? 'N/A'}%\n` +
            `Overall engagement: ${progress.overallEngagement ?? 'N/A'}`;

        const latticeLines = [
            ...(summary.conceptsExplored || []),
            ...(summary.connectionsFormed || []),
        ];
        const latticeText = latticeLines.length ? latticeLines.join('\n') : 'No new lattice changes captured.';

        const sketchLines = [
            ...(recommendations.reviewConcepts || []),
            ...(recommendations.nextSteps || []),
        ];
        const sketchText = sketchLines.length ? sketchLines.join('\n') : 'No next steps yet.';

        this.setSectionContent('mirror', mirrorText);
        this.setSectionContent('targetDelta', targetDeltaText);
        this.setSectionContent('latticeGrowth', latticeText);
        this.setSectionContent('sketchUpdates', sketchText);
    }

    setSectionContent(sectionKey, text) {
        const section = document.querySelector(`.summary-section[data-section="${sectionKey}"] .summary-content`);
        if (!section) return;
        section.innerHTML = text
            .split('\n')
            .map(line => `<div class="summary-line">${this.escape(line)}</div>`)
            .join('');
    }

    buildRequest() {
        // Use managed session ID, or fallback for backwards compatibility
        const sessionId = this.sessionId ||
            this.readingInterface?.journey2Session?.getSessionId() ||
            this._fallbackSessionId;

        // Get conversation history from AskPyriTab if available
        const conversationHistory = this.readingInterface?.askPyriTab?.conversationHistory || [];

        // Calculate approximate session duration
        const sessionStart = this.readingInterface?.journey2Session?.sessionStartTime || Date.now();
        const durationMinutes = Math.round((Date.now() - sessionStart) / 60000);

        // PHP API uses snake_case
        return {
            session_id: sessionId,
            transcript: conversationHistory.map(turn => ({
                role: turn.role,
                content: turn.content,
                timestamp: turn.timestamp
            })),
            lattice_after: [],
            duration_minutes: durationMinutes || 10
        };
    }

    escape(value) {
        return String(value).replace(/[&<>"']/g, (char) => {
            const map = {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;'
            };
            return map[char] || char;
        });
    }
}
