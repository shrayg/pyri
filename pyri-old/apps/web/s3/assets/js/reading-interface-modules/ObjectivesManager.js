/**
 * ObjectivesManager - Manages reading objectives and session summaries
 */
export class ObjectivesManager {
    constructor(readingInterface, readingApi) {
        this.readingInterface = readingInterface;
        this.readingApi = readingApi;
        this.objectives = [];
        this.currentObjective = null;
        this.pendingObjective = null; // Objective waiting for approval
        this.originalPendingObjective = null; // Original text before user edits (for tracking changes)
        this.pendingManualObjective = null; // Manual objective text being created
        this.isCreatingObjective = false; // Track if manual creation form is shown
        this.summaries = [];
        this.isLoading = false;
        this.isGenerating = false; // Track if objective generation is in progress
        this.generateRetryCount = 0; // Track retry attempts
        this.maxGenerateRetries = 0; // Don't auto-retry on failure

        // DOM elements (now in right pane)
        this.objectivesTab = null;
        this.objectivesListContainer = null;
        this.objectivesTabBadge = null;
        this.generateButton = null;
        this.completeSessionButton = null;
        this.viewSummariesButton = null;
        this.summaryModal = null;
    }

    /**
     * Create reusable objective edit form elements
     * @param {string} originalText - The original text to populate the textarea
     * @returns {Object} Object containing textarea, saveBtn, cancelBtn, controlsWrapper, and autoResize function
     */
    createObjectiveEditForm(originalText) {
        // Create textarea
        const textarea = document.createElement('textarea');
        textarea.className = 'form-control mb-2 inline-objective-editor';
        textarea.value = originalText;
        textarea.placeholder = 'Enter your reading objective...';
        textarea.style.cssText = `
            width: 100%;
            max-width: 100%;
            min-height: 80px;
            resize: none;
            overflow: hidden;
            box-sizing: border-box;
            word-wrap: break-word;
            overflow-wrap: break-word;
        `;

        // Auto-resize functionality
        const autoResize = () => {
            textarea.style.height = 'auto';
            const minHeight = 80;
            textarea.style.height = Math.max(textarea.scrollHeight, minHeight) + 'px';
        };

        // Create button container
        const buttonContainer = document.createElement('div');
        buttonContainer.className = 'd-flex gap-2';

        // Create Save button
        const saveBtn = document.createElement('button');
        saveBtn.className = 'btn btn-sm btn-success';
        saveBtn.innerHTML = '<i class="bi bi-check me-1"></i>Save';

        // Create Cancel button
        const cancelBtn = document.createElement('button');
        cancelBtn.className = 'btn btn-sm btn-secondary';
        cancelBtn.innerHTML = '<i class="bi bi-x me-1"></i>Cancel';

        buttonContainer.appendChild(saveBtn);
        buttonContainer.appendChild(cancelBtn);

        // Create help text
        const helpText = document.createElement('small');
        helpText.className = 'text-muted d-block mt-2';
        helpText.textContent = 'Press Ctrl+Enter to save, Escape to cancel';

        // Create wrapper for buttons and help text
        const controlsWrapper = document.createElement('div');
        controlsWrapper.appendChild(buttonContainer);
        controlsWrapper.appendChild(helpText);

        return { textarea, saveBtn, cancelBtn, controlsWrapper, autoResize };
    }

    /**
     * Set up common edit form behaviors (auto-resize, focus, keyboard shortcuts)
     * @param {Object} form - Form elements from createObjectiveEditForm
     * @param {Function} onSave - Callback for save action
     * @param {Function} onCancel - Callback for cancel action
     */
    setupEditFormBehavior(form, onSave, onCancel) {
        const { textarea, saveBtn, cancelBtn, autoResize } = form;

        // Auto-resize initially
        autoResize();

        // Auto-resize on input
        textarea.addEventListener('input', (e) => {
            e.stopPropagation();
            autoResize();
        });

        // Focus and select after a short delay
        setTimeout(() => {
            textarea.focus();
            textarea.select();
        }, 10);

        // Keyboard shortcuts
        textarea.addEventListener('keydown', async (e) => {
            if (e.key === 'Escape') {
                e.preventDefault();
                onCancel();
            } else if (e.key === 'Enter' && e.ctrlKey) {
                e.preventDefault();
                const newText = textarea.value.trim();
                if (newText) {
                    await onSave(newText);
                }
            }
        });

        // Prevent blur on button mousedown
        saveBtn.addEventListener('mousedown', (e) => e.preventDefault());
        cancelBtn.addEventListener('mousedown', (e) => e.preventDefault());

        // Button click handlers
        saveBtn.addEventListener('click', async () => {
            const newText = textarea.value.trim();
            if (newText) {
                await onSave(newText);
            }
        });

        cancelBtn.addEventListener('click', () => onCancel());
    }

    /**
     * Show saving state on form buttons
     * @param {HTMLButtonElement} saveBtn - Save button
     * @param {HTMLButtonElement} cancelBtn - Cancel button
     */
    showFormSaving(saveBtn, cancelBtn) {
        saveBtn.disabled = true;
        cancelBtn.disabled = true;
        saveBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Saving...';
    }

    /**
     * Reset form buttons to normal state
     * @param {HTMLButtonElement} saveBtn - Save button
     * @param {HTMLButtonElement} cancelBtn - Cancel button
     */
    resetFormButtons(saveBtn, cancelBtn) {
        saveBtn.disabled = false;
        cancelBtn.disabled = false;
        saveBtn.innerHTML = '<i class="bi bi-check me-1"></i>Save';
    }

    /**
     * Extract error message from various API error structures
     * @param {Error|Object} error - The error object from catch block
     * @returns {string} Human-readable error message
     */
    extractErrorMessage(error) {
        const actualError = error.error || error;

        if (actualError.body && actualError.body.message) {
            return actualError.body.message;
        }
        if (actualError.response && actualError.response.text) {
            try {
                const parsed = JSON.parse(actualError.response.text);
                return parsed.message || actualError.response.text;
            } catch (e) {
                return actualError.response.text;
            }
        }
        if (actualError.response && actualError.response.body && actualError.response.body.message) {
            return actualError.response.body.message;
        }
        if (actualError.message) {
            return actualError.message;
        }
        if (actualError.status) {
            return `HTTP ${actualError.status}: ${actualError.statusText || 'Request failed'}`;
        }
        if (typeof actualError === 'string') {
            return actualError;
        }
        return 'Unknown error';
    }

    /**
     * Show a confirmation modal with customizable content
     * @param {Object} options - Modal configuration
     * @param {string} options.id - Modal ID
     * @param {string} options.title - Modal title
     * @param {string} options.titleIcon - Bootstrap icon class for title
     * @param {string} options.titleIconClass - CSS class for title icon color
     * @param {string} options.body - Modal body HTML
     * @param {string} options.confirmText - Confirm button text
     * @param {string} options.confirmClass - Confirm button CSS class
     * @param {string} options.confirmIcon - Bootstrap icon class for confirm button
     * @param {Function} options.onConfirm - Callback when confirmed
     */
    showConfirmationModal(options) {
        const {
            id,
            title,
            titleIcon = 'bi-question-circle',
            titleIconClass = 'text-primary',
            body,
            confirmText = 'Confirm',
            confirmClass = 'btn-primary',
            confirmIcon = 'bi-check-lg',
            onConfirm
        } = options;

        const modalHTML = `
            <div class="modal fade font-inter" id="${id}" tabindex="-1" aria-labelledby="${id}Label" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="${id}Label">
                                <i class="bi ${titleIcon} ${titleIconClass} me-2"></i>${title}
                            </h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            ${body}
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="button" class="btn ${confirmClass}" id="${id}ConfirmBtn">
                                <i class="bi ${confirmIcon} me-1"></i>${confirmText}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        `;

        // Remove existing modal if present
        const existingModal = document.getElementById(id);
        if (existingModal) {
            existingModal.remove();
        }

        // Add modal to body
        document.body.insertAdjacentHTML('beforeend', modalHTML);

        // Get modal instance and show it
        const modal = document.getElementById(id);
        const bootstrapModal = new bootstrap.Modal(modal);

        // Add event listener for confirmation
        const confirmBtn = modal.querySelector(`#${id}ConfirmBtn`);
        confirmBtn.addEventListener('click', async () => {
            if (onConfirm) {
                await onConfirm(confirmBtn, bootstrapModal);
            }
        });

        // Clean up modal after it's hidden
        modal.addEventListener('hidden.bs.modal', () => {
            modal.remove();
        });

        bootstrapModal.show();
        return { modal, bootstrapModal, confirmBtn };
    }

    /**
     * Initialize objectives UI components
     */
    async initialize() {
        this.createObjectivesUI();
        await this.loadObjectives();
        this.bindEvents();
    }

    /**
     * Initialize objectives UI references (now in right pane)
     */
    createObjectivesUI() {
        // Get references to objectives elements in right pane
        this.objectivesTab = document.querySelector('[data-target="objectives-tab"]');
        this.objectivesListContainer = document.getElementById('objectivesList');
        this.objectivesTabBadge = document.querySelector('.objective-badge');
        this.generateButton = document.getElementById('generateObjectiveBtn');
        this.completeSessionButton = document.getElementById('completeSessionBtn');
        this.viewSummariesButton = document.getElementById('viewSummariesBtn');

        if (!this.objectivesListContainer) {
            log.warn('Objectives UI elements not found in right pane');
            return;
        }

        // Create summary modal
        this.createSummaryModal();
    }

    /**
     * Create modal for viewing summaries
     */
    createSummaryModal() {
        const modalHTML = `
            <div class="modal fade" id="summaryHistoryModal" tabindex="-1">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">Reading Summaries History</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body" id="summaryHistoryContent">
                            <div class="text-center py-3">
                                <div class="spinner-border" role="status">
                                    <span class="visually-hidden">Loading...</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        `;
        document.body.insertAdjacentHTML('beforeend', modalHTML);
        this.summaryModal = new bootstrap.Modal(document.getElementById('summaryHistoryModal'));
    }

    /**
     * Load objectives from API
     */
    async loadObjectives() {
        try {
            this.isLoading = true;
            const data = await this.readingApi.readingInterfaceGet('list_objectives', this.readingInterface.bookId);

            if (data.success && data.data) {
                this.objectives = data.data.objectives || [];
                this.currentObjective = this.objectives.find(obj => !obj.is_completed) || null;
                this.renderObjectives();

                // If no objectives or all are complete, auto-generate first one
                // Don't await to avoid blocking page load
                if (this.objectives.length === 0 || this.objectives.every(obj => obj.is_completed)) {
                    this.generateObjective().catch(err => {
                        log.info('Auto-generation failed, user can manually generate', err);
                        // Silent fail for auto-generation - user can manually trigger
                    });
                }
            }
        } catch (error) {
            log.error('Failed to load objectives:', error);
            // Render empty state on error
            this.renderObjectives();
        } finally {
            this.isLoading = false;
        }
    }

    /**
     * Refresh objectives when chapter changes (WS-7c)
     * Called from reading-interface-modular.js when user navigates to a new chapter
     */
    async refreshObjectivesForChapter() {
        // Only refresh if there's an active (non-completed) objective
        if (!this.currentObjective || this.currentObjective.is_completed) {
            log.info('No active objective to refresh for chapter change');
            return;
        }

        log.info('Chapter changed - refreshing objectives for new chapter');

        // Generate new chapter-scoped objective
        await this.generateObjective().catch(err => {
            log.warn('Failed to refresh objective for new chapter:', err);
            // Silent fail - user can manually generate if needed
        });
    }

    /**
     * Render objectives list
     */
    renderObjectives() {
        const listContainer = document.getElementById('objectivesList');
        if (!listContainer) return;

        // Show create objective input if in creation mode
        if (this.isCreatingObjective) {
            listContainer.innerHTML = `
                <div class="objective-item mb-3 p-3 border border-primary bg-light rounded">
                    <div class="d-flex align-items-start">
                        <div class="flex-grow-1">
                            <div class="d-flex align-items-center mb-2">
                                <i class="bi bi-plus-circle text-primary me-2"></i>
                                <small class="text-muted">Create New Objective</small>
                            </div>
                            <textarea class="form-control mb-2 create-objective-input"
                                      placeholder="Enter your reading objective..."
                                      rows="3"
                                      style="resize: none;"></textarea>
                            <div class="d-flex gap-2">
                                <button class="btn btn-sm btn-success" id="saveNewObjectiveBtn">
                                    <i class="bi bi-check me-1"></i>Save
                                </button>
                                <button class="btn btn-sm btn-secondary" id="cancelCreateObjectiveBtn">
                                    <i class="bi bi-x me-1"></i>Cancel
                                </button>
                            </div>
                            <small class="text-muted d-block mt-2">Press Ctrl+Enter to save, Escape to cancel</small>
                        </div>
                    </div>
                </div>
            `;

            // Bind save/cancel buttons and keyboard shortcuts
            const textarea = listContainer.querySelector('.create-objective-input');
            const saveBtn = document.getElementById('saveNewObjectiveBtn');
            const cancelBtn = document.getElementById('cancelCreateObjectiveBtn');

            // Focus textarea
            setTimeout(() => textarea?.focus(), 10);

            // Keyboard shortcuts
            textarea?.addEventListener('keydown', async (e) => {
                if (e.key === 'Escape') {
                    e.preventDefault();
                    this.cancelCreateObjective();
                } else if (e.key === 'Enter' && e.ctrlKey) {
                    e.preventDefault();
                    const text = textarea.value.trim();
                    if (text) {
                        this.pendingManualObjective = text;
                        await this.createObjective();
                    }
                }
            });

            saveBtn?.addEventListener('click', async () => {
                const text = textarea.value.trim();
                if (text) {
                    this.pendingManualObjective = text;
                    saveBtn.disabled = true;
                    cancelBtn.disabled = true;
                    saveBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Saving...';
                    await this.createObjective();
                } else {
                    this.showError('Please enter an objective');
                }
            });

            cancelBtn?.addEventListener('click', () => this.cancelCreateObjective());
            return;
        }

        // Show pending objective if exists
        if (this.pendingObjective) {
            listContainer.innerHTML = `
                <div class="objective-item mb-3 p-3 border border-warning bg-light rounded" id="pendingObjectiveItem">
                    <div class="d-flex align-items-start">
                        <div class="flex-grow-1">
                            <div class="d-flex align-items-center mb-2">
                                <i class="bi bi-circle text-warning me-2"></i>
                                <small class="text-muted">Pending Approval</small>
                            </div>
                            <p class="mb-3 pending-objective-text">${this.escapeHtml(this.pendingObjective)}</p>
                            <div class="d-flex gap-2 pending-objective-actions">
                                <button class="btn btn-sm btn-success" id="approveObjectiveBtn">
                                    <i class="bi bi-check-circle me-1"></i>Approve
                                </button>
                                <button class="btn btn-sm btn-secondary" id="adjustObjectiveBtn">
                                    <i class="bi bi-pencil me-1"></i>Adjust
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            `;

            // Bind approve/adjust buttons
            document.getElementById('approveObjectiveBtn')?.addEventListener('click', () => this.handleApprove());
            document.getElementById('adjustObjectiveBtn')?.addEventListener('click', () => this.adjustPendingObjective());
            return;
        }

        if (this.objectives.length === 0) {
            listContainer.innerHTML = `
                <div class="text-center text-muted py-3">
                    <i class="bi bi-bullseye fs-1 d-block mb-2"></i>
                    <p>No reading objectives yet</p>
                    <small>Generate one to start your focused reading session</small>
                </div>
            `;
            return;
        }

        const completedCount = this.objectives.filter(obj => obj.is_completed).length;
        // Update tab badge
        if (this.objectivesTabBadge) {
            const activeCount = this.objectives.length - completedCount;
            this.objectivesTabBadge.textContent = activeCount;
            this.objectivesTabBadge.classList.toggle('d-none', activeCount === 0);
        }

        listContainer.innerHTML = this.objectives.map(objective => {
            const isActive = !objective.is_completed && this.currentObjective?.id === objective.id;

            // Parse date safely
            let dateStr = 'Today';
            if (objective.created_at) {
                try {
                    const date = new Date(objective.created_at);
                    if (!isNaN(date.getTime())) {
                        dateStr = date.toLocaleDateString();
                    }
                } catch (e) {
                    log.warn('Invalid date format:', objective.created_at);
                }
            }

            return `
                <div class="objective-item mb-3 p-3 border rounded ${isActive ? 'border-primary bg-light' : ''}"
                     data-objective-id="${objective.id}">
                    <div class="d-flex align-items-start">
                        <div class="flex-grow-1">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <div class="d-flex align-items-center">
                                    ${objective.is_completed
                                        ? '<i class="bi bi-check-circle-fill text-success me-2"></i>'
                                        : isActive
                                            ? '<i class="bi bi-circle-fill text-primary me-2"></i>'
                                            : '<i class="bi bi-circle text-muted me-2"></i>'
                                    }
                                    <small class="text-muted">
                                        ${dateStr}
                                    </small>
                                </div>
                                <button class="btn btn-sm btn-link text-muted delete-objective-btn p-0"
                                        data-objective-id="${objective.id}"
                                        title="Delete objective">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </div>
                            <p class="mb-0">${this.escapeHtml(objective.objective)}</p>
                            ${isActive ? `
                                <div class="mt-2">
                                    <button class="btn btn-sm btn-secondary adjust-objective-btn" data-objective-id="${objective.id}">
                                        <i class="bi bi-pencil me-1"></i>Adjust
                                    </button>
                                </div>
                            ` : ''}
                        </div>
                    </div>
                </div>
            `;
        }).join('');

        // Bind adjust button click events
        listContainer.querySelectorAll('.adjust-objective-btn').forEach(btn => {
            btn.addEventListener('click', (e) => {
                e.stopPropagation(); // Prevent event bubbling
                const objectiveItem = e.target.closest('.objective-item');
                this.adjustObjective(objectiveItem);
            });
        });

        // Bind delete button click events
        listContainer.querySelectorAll('.delete-objective-btn').forEach(btn => {
            btn.addEventListener('click', (e) => {
                e.stopPropagation(); // Prevent event bubbling
                const objectiveId = btn.dataset.objectiveId;
                this.deleteObjective(objectiveId);
            });
        });
    }

    /**
     * Generate new objective
     */
    async generateObjective(message = '') {
        // Prevent multiple simultaneous generation requests
        if (this.isGenerating) {
            log.info('Objective generation already in progress, ignoring request');
            return;
        }

        try {
            this.isGenerating = true;
            this.disableGenerateButton();
            this.showLoading('Generating objective...');

            // Prepare request data with book_id and current chapter
            const requestData = {
                book_id: this.readingInterface.bookId,
                chapter_number: this.readingInterface.currentChapter || 1
            };

            // Add message if provided (for adjustments)
            if (message) {
                requestData.message = message;
            }

            const data = await this.readingApi.readingInterfacePost(
                'generate_objective',
                requestData
            );

            if (data.success && data.data) {
                // Store the pending objective for approval
                this.pendingObjective = data.data.objective;
                this.originalPendingObjective = data.data.objective; // Track original for edit detection
                this.renderObjectives(); // Re-render to show pending objective with approve/adjust buttons
                this.showObjectiveRetrievedMessage(); // Show inline message instead of alert
                this.generateRetryCount = 0; // Reset retry count on success
            } else {
                this.showError('Failed to generate objective');
            }
        } catch (error) {
            log.error('Failed to generate objective:', error);
            const errorMsg = this.extractErrorMessage(error);

            // Show user-friendly error message
            const userMessage = errorMsg.includes('timeout') || errorMsg.includes('timed out')
                ? 'Objective generation timed out. The server may be busy. Please try again in a moment.'
                : errorMsg.includes('500') || errorMsg.includes('Internal Server Error')
                    ? 'The objective generation service is temporarily unavailable. Please try again later.'
                    : `Failed to generate objective: ${errorMsg}`;

            this.showError(userMessage);
        } finally {
            this.isGenerating = false;
            this.enableGenerateButton();
            this.hideLoading();
        }
    }

    /**
     * Show the create objective input form
     */
    showCreateObjectiveInput() {
        this.isCreatingObjective = true;
        this.renderObjectives();
    }

    /**
     * Cancel creating a new objective
     */
    cancelCreateObjective() {
        this.isCreatingObjective = false;
        this.pendingManualObjective = null;
        this.renderObjectives();
    }

    /**
     * Adjust pending objective using inline editing
     */
    adjustPendingObjective() {
        const pendingItem = document.getElementById('pendingObjectiveItem');
        if (!pendingItem) return;

        const textElement = pendingItem.querySelector('.pending-objective-text');
        const actionsElement = pendingItem.querySelector('.pending-objective-actions');
        if (!textElement || !actionsElement) return;

        const originalText = this.pendingObjective;

        // Create form elements using helper
        const form = this.createObjectiveEditForm(originalText);
        const { textarea, saveBtn, cancelBtn, controlsWrapper } = form;

        // Replace text and actions with textarea and controls
        textElement.replaceWith(textarea);
        actionsElement.replaceWith(controlsWrapper);

        // Save handler for pending objective
        const onSave = async (newText) => {
            this.showFormSaving(saveBtn, cancelBtn);

            try {
                const requestData = {
                    book_id: this.readingInterface.bookId,
                    objective: newText
                };

                const data = await this.readingApi.readingInterfacePost(
                    'create_objective',
                    requestData
                );

                if (data.success) {
                    this.pendingObjective = newText;
                    this.originalPendingObjective = newText;
                    this.renderObjectives();
                    this.showSuccess('Objective updated');
                } else {
                    this.showError('Failed to save objective');
                    this.resetFormButtons(saveBtn, cancelBtn);
                }
            } catch (error) {
                log.error('Failed to save objective:', error);
                this.showError('Failed to save objective');
                this.resetFormButtons(saveBtn, cancelBtn);
            }
        };

        // Cancel handler
        const onCancel = () => this.renderObjectives();

        // Set up form behavior
        this.setupEditFormBehavior(form, onSave, onCancel);
    }

    /**
     * Create a new objective manually
     */
    async createObjective() {
        // Disable buttons to prevent double-click
        const genBtn = document.getElementById('generateObjectiveBtn');
        const createBtn = document.getElementById('createObjectiveBtn');
        if (genBtn) genBtn.disabled = true;
        if (createBtn) {
            createBtn.disabled = true;
            createBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Creating...';
        }

        try {
            this.showLoading('Creating objective...');

            const requestData = {
                book_id: this.readingInterface.bookId,
                objective: this.pendingManualObjective
            };

            const data = await this.readingApi.readingInterfacePost(
                'create_objective',
                requestData
            );

            if (data.success) {
                // Store as pending objective for approval
                this.pendingObjective = this.pendingManualObjective;
                this.originalPendingObjective = this.pendingManualObjective; // Track original
                this.pendingManualObjective = null;
                this.isCreatingObjective = false;
                this.renderObjectives();
                this.showSuccess('Reading objective created!');
            } else {
                this.showError('Failed to create objective');
            }
        } catch (error) {
            log.error('Failed to create objective:', error);
            this.showError('Failed to create objective: ' + this.extractErrorMessage(error));
        } finally {
            this.hideLoading();
            // Re-enable buttons
            const genBtn = document.getElementById('generateObjectiveBtn');
            const createBtn = document.getElementById('createObjectiveBtn');
            if (genBtn) genBtn.disabled = false;
            if (createBtn) {
                createBtn.disabled = false;
                createBtn.innerHTML = '<i class="bi bi-pencil-square me-1"></i>Create';
            }
        }
    }

    /**
     * Handle approve button click
     */
    async handleApprove() {
        try {
            // Disable buttons to prevent double-click
            const approveBtn = document.getElementById('approveObjectiveBtn');
            const adjustBtn = document.getElementById('adjustObjectiveBtn');
            if (approveBtn) {
                approveBtn.disabled = true;
                approveBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Approving...';
            }
            if (adjustBtn) {
                adjustBtn.disabled = true;
            }

            this.showLoading('Approving objective...');

            const requestData = {
                book_id: this.readingInterface.bookId
            };

            // If user edited the pending objective, include the edited text
            // so the server saves the edited version before approving
            if (this.pendingObjective && this.originalPendingObjective &&
                this.pendingObjective !== this.originalPendingObjective) {
                requestData.objective_text = this.pendingObjective;
            }

            const data = await this.readingApi.readingInterfacePost(
                'approve_objective',
                requestData
            );

            if (data.success) {
                this.pendingObjective = null; // Clear pending
                this.originalPendingObjective = null; // Clear original tracker
                await this.loadObjectives(); // Reload to get the approved objective in the list
                this.showSuccess('Objective approved!');
            } else {
                this.showError('Failed to approve objective');
            }
        } catch (error) {
            log.error('Failed to approve objective:', error);
            this.showError('Failed to approve objective: ' + this.extractErrorMessage(error));
        } finally {
            this.hideLoading();
        }
    }

    /**
     * Adjust an active objective using inline editing
     * @param {HTMLElement} objectiveItem - The objective item element
     */
    async adjustObjective(objectiveItem) {
        if (!objectiveItem) {
            log.warn('adjustObjective called without objectiveItem - use adjustPendingObjective for pending objectives');
            return;
        }

        // Get objective ID and validate it's not completed
        const objectiveId = objectiveItem.dataset.objectiveId;
        const objective = this.objectives.find(obj => obj.id == objectiveId);

        if (!objective) {
            this.showError('Objective not found');
            return;
        }

        if (objective.is_completed) {
            this.showError('Cannot edit completed objectives');
            return;
        }

        // Get the objective text element
        const textElement = objectiveItem.querySelector('p');
        if (!textElement) return;

        // Get original text
        const originalText = textElement.textContent;

        // Create form elements using helper
        const form = this.createObjectiveEditForm(originalText);
        const { textarea, saveBtn, cancelBtn, controlsWrapper } = form;

        // Store original text for cancel functionality
        textarea.dataset.originalText = originalText;

        // Replace text element with textarea and controls
        textElement.replaceWith(textarea);
        const adjustButton = objectiveItem.querySelector('.adjust-objective-btn');
        if (adjustButton) {
            adjustButton.parentElement.replaceWith(controlsWrapper);
        }

        // Save handler for active objective
        const onSave = async (newText) => {
            this.showFormSaving(saveBtn, cancelBtn);
            await this.saveObjectiveEdit(objectiveId, newText, objectiveItem);
        };

        // Cancel handler
        const onCancel = () => this.cancelObjectiveEdit(objectiveItem);

        // Set up form behavior
        this.setupEditFormBehavior(form, onSave, onCancel);
    }

    /**
     * Save edited objective via API
     * @param {string} objectiveId - Objective ID
     * @param {string} newText - Updated objective text
     * @param {HTMLElement} objectiveItem - The objective item element
     */
    async saveObjectiveEdit(objectiveId, newText, objectiveItem) {
        if (!newText) {
            this.showError('Objective text cannot be empty');
            return;
        }

        try {
            this.showLoading('Saving objective...');

            const requestData = {
                objective_id: objectiveId,
                objective: newText
            };

            const data = await this.readingApi.readingInterfacePost(
                'update_objective',
                requestData
            );

            if (data.success) {
                // Update the objective in memory
                const objective = this.objectives.find(obj => obj.id == objectiveId);
                if (objective) {
                    objective.objective = newText;
                }

                // Re-render the objectives list
                this.renderObjectives();
                this.showSuccess('Objective updated!');
            } else {
                this.showError('Failed to update objective');
                this.cancelObjectiveEdit(objectiveItem, newText);
            }
        } catch (error) {
            log.error('Failed to update objective:', error);
            this.showError('Failed to update objective: ' + this.extractErrorMessage(error));
            this.renderObjectives(); // Restore original view
        } finally {
            this.hideLoading();
        }
    }

    /**
     * Cancel objective edit and restore original text
     * @param {HTMLElement} objectiveItem - The objective item element
     */
    cancelObjectiveEdit(objectiveItem) {
        // Mark as canceling to prevent blur handler
        const textarea = objectiveItem.querySelector('textarea');
        if (textarea) {
            textarea.setAttribute('data-canceling', 'true');
        }

        // Re-render to restore original view
        this.renderObjectives();
    }

    /**
     * Delete an objective
     * @param {string|number} objectiveId - The ID of the objective to delete
     */
    async deleteObjective(objectiveId) {
        // Show confirmation dialog
        const objective = this.objectives.find(obj => obj.id == objectiveId);
        if (!objective) {
            this.showError('Objective not found');
            return;
        }

        this.showConfirmationModal({
            id: 'deleteObjectiveModal',
            title: 'Delete Objective',
            titleIcon: 'bi-trash',
            titleIconClass: 'text-danger',
            body: `
                <p>Are you sure you want to delete this objective?</p>
                <div class="alert alert-secondary">
                    <small>${this.escapeHtml(objective.objective)}</small>
                </div>
                <p class="text-muted small mb-0">This action cannot be undone.</p>
            `,
            confirmText: 'Delete',
            confirmClass: 'btn-danger',
            confirmIcon: 'bi-trash',
            onConfirm: async (confirmBtn, bootstrapModal) => {
                confirmBtn.disabled = true;
                confirmBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Deleting...';
                await this.executeDeleteObjective(objectiveId);
                bootstrapModal.hide();
            }
        });
    }

    /**
     * Execute the actual delete operation
     * @param {string|number} objectiveId - The ID of the objective to delete
     */
    async executeDeleteObjective(objectiveId) {
        try {
            this.showLoading('Deleting objective...');

            const requestData = {
                objective_id: objectiveId
            };

            const data = await this.readingApi.readingInterfacePost(
                'delete_objective',
                requestData
            );

            if (data.success) {
                // Remove from local array
                this.objectives = this.objectives.filter(obj => obj.id != objectiveId);

                // Update current objective if we deleted it
                if (this.currentObjective && this.currentObjective.id == objectiveId) {
                    this.currentObjective = this.objectives.find(obj => !obj.is_completed) || null;
                }

                // Re-render the objectives list
                this.renderObjectives();
                this.showSuccess('Objective deleted successfully');
            } else {
                this.showError('Failed to delete objective');
            }
        } catch (error) {
            log.error('Failed to delete objective:', error);
            this.showError('Failed to delete objective: ' + this.extractErrorMessage(error));
        } finally {
            this.hideLoading();
        }
    }

    /**
     * Complete reading session - shows confirmation modal
     */
    async completeSession() {
        this.showConfirmationModal({
            id: 'completeSessionModal',
            title: 'Complete Session',
            titleIcon: 'bi-check-circle',
            titleIconClass: 'text-success',
            body: `
                <p>Complete this reading session and generate a summary?</p>
                <p class="text-muted small mb-0">This will mark your current reading objective as complete and create an AI-generated summary of your progress.</p>
            `,
            confirmText: 'Complete Session',
            confirmClass: 'btn-success',
            confirmIcon: 'bi-check-lg',
            onConfirm: (_confirmBtn, bootstrapModal) => {
                bootstrapModal.hide();
                this.executeCompleteSession();
            }
        });
    }

    /**
     * Execute the actual session completion logic
     */
    async executeCompleteSession() {
        // Disable buttons to prevent double-click
        const completeBtn = document.getElementById('completeSessionBtn');
        const closeBookBtn = document.getElementById('closeBookBtn');

        if (completeBtn) {
            completeBtn.disabled = true;
            completeBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Completing...';
        }
        if (closeBookBtn) {
            closeBookBtn.disabled = true;
            closeBookBtn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
            closeBookBtn.classList.add('completing');
        }

        try {
            this.showLoading('Generating session summary...');

            const requestData = {
                book_id: this.readingInterface.bookId
            };

            const data = await this.readingApi.readingInterfacePost(
                'complete_session',
                requestData
            );

            if (data.success && data.data) {
                await this.loadObjectives(); // Reload to mark objective as completed
                this.showSessionSummary(data.data.summary);
            } else {
                this.showError('Failed to complete session');
            }
        } catch (error) {
            log.error('Failed to complete session:', error);
            this.showError('Failed to complete session: ' + this.extractErrorMessage(error));
        } finally {
            this.hideLoading();
            // Re-enable buttons
            const completeBtn = document.getElementById('completeSessionBtn');
            const closeBookBtn = document.getElementById('closeBookBtn');

            if (completeBtn) {
                completeBtn.disabled = false;
                completeBtn.innerHTML = '<i class="bi bi-check-circle me-1"></i>Complete Session';
            }
            if (closeBookBtn) {
                closeBookBtn.disabled = false;
                closeBookBtn.innerHTML = '<i class="bi bi-bookmark-check"></i>';
                closeBookBtn.classList.remove('completing');
            }
        }
    }

    /**
     * Show session summary in modal
     */
    showSessionSummary(summary) {
        const modalContent = `
            <div class="alert alert-success">
                <h5 class="alert-heading">
                    <i class="bi bi-check-circle-fill me-2"></i>
                    Reading Session Completed!
                </h5>
                <hr>
                <div class="summary-content">
                    ${this.escapeHtml(summary)}
                </div>
            </div>
        `;

        const content = document.getElementById('summaryHistoryContent');
        if (content) {
            content.innerHTML = modalContent;
            this.summaryModal.show();
        }
    }

    /**
     * View summary history
     */
    async viewSummaryHistory() {
        try {
            this.summaryModal.show();
            const content = document.getElementById('summaryHistoryContent');
            content.innerHTML = `
                <div class="text-center py-3">
                    <div class="spinner-border" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                </div>
            `;

            const data = await this.readingApi.readingInterfaceGet(
                'get_summary_history',
                this.readingInterface.bookId,
                { limit: 10 }
            );

            if (data.success && data.data && data.data.summaries && data.data.summaries.length > 0) {
                content.innerHTML = data.data.summaries.map(summary => {
                    // Format date safely
                    let dateStr = 'Recent';
                    if (summary.date) {
                        const date = new Date(summary.date);
                        if (!isNaN(date.getTime())) {
                            dateStr = date.toLocaleString();
                        }
                    }

                    // Handle summary that might be an object
                    let summaryText = summary.summary;
                    if (typeof summaryText === 'object') {
                        summaryText = summaryText.summary || JSON.stringify(summaryText);
                    }

                    return `
                        <div class="card mb-3">
                            <div class="card-header">
                                <small class="text-muted">
                                    ${dateStr}
                                </small>
                            </div>
                            <div class="card-body">
                                <p>${this.escapeHtml(summaryText)}</p>
                                ${summary.chapters && summary.chapters.length > 0 ? `
                                    <small class="text-muted">
                                        Chapters: ${summary.chapters.join(', ')}
                                    </small>
                                ` : ''}
                            </div>
                        </div>
                    `;
                }).join('');
            } else {
                content.innerHTML = `
                    <div class="text-center text-muted py-5">
                        <i class="bi bi-clock-history fs-1 d-block mb-3"></i>
                        <p>No reading summaries yet</p>
                        <small>Complete a reading session to generate summaries</small>
                    </div>
                `;
            }
        } catch (error) {
            log.error('Failed to load summary history:', error);
            this.showError('Failed to load summary history');
        }
    }

    /**
     * Bind event listeners
     */
    bindEvents() {
        // Generate objective button
        document.getElementById('generateObjectiveBtn')?.addEventListener('click',
            () => this.generateObjective());

        // Create objective button (manual creation)
        document.getElementById('createObjectiveBtn')?.addEventListener('click',
            () => this.showCreateObjectiveInput());

        // Complete session button (in objectives tab)
        this.completeSessionButton?.addEventListener('click',
            () => this.completeSession());

        // Close book button (in header - prominent access)
        document.getElementById('closeBookBtn')?.addEventListener('click',
            () => this.completeSession());

        // View summaries button
        document.getElementById('viewSummariesBtn')?.addEventListener('click',
            () => this.viewSummaryHistory());
    }

    /**
     * Show "New Objective Ready" message inline (similar to scene completed)
     * Auto-hides after 10 seconds
     */
    showObjectiveRetrievedMessage() {
        // Play notification chime to alert user
        this.readingInterface.audioManager?.playChime();

        // Show toast notification (visible regardless of pane state)
        this.readingInterface.uiManager.showNotification('New reading objective ready for review!', 'success');

        // Open right pane if it's closed
        const rightPane = document.getElementById('right-pane');
        if (rightPane && rightPane.classList.contains('collapsed')) {
            this.readingInterface.uiManager.toggleRightPane();
        }

        // Switch to objectives tab
        const objectivesTab = document.querySelector('[data-target="objectives-tab"]');
        if (objectivesTab && !objectivesTab.classList.contains('active')) {
            objectivesTab.click();
        }

        // Flash objectives tab to draw attention
        this.flashObjectivesTab();

        const listContainer = document.getElementById('objectivesList');
        if (!listContainer) return;

        // Create success banner above the pending objective
        const successBanner = document.createElement('div');
        successBanner.className = 'objective-retrieved-banner highlight-pulse';
        successBanner.id = 'objectiveRetrievedBanner';
        successBanner.innerHTML = `
            <div class="alert alert-success d-flex align-items-center mb-3" role="alert" style="animation: fadeIn 0.3s ease-in;">
                <i class="bi bi-lightbulb-fill me-2" style="font-size: 1.2rem;"></i>
                <div>
                    <strong>New Objective Ready!</strong>
                    <span class="d-block small">Review and approve to start your focused reading.</span>
                </div>
            </div>
        `;

        // Insert at the top of the list
        listContainer.insertBefore(successBanner, listContainer.firstChild);

        // Auto-hide after 10 seconds
        setTimeout(() => {
            const banner = document.getElementById('objectiveRetrievedBanner');
            if (banner) {
                banner.style.transition = 'opacity 0.3s ease-out';
                banner.style.opacity = '0';
                setTimeout(() => banner.remove(), 300);
            }
        }, 10000);
    }

    /**
     * Flash objectives tab to draw user attention
     */
    flashObjectivesTab() {
        const objectivesTab = document.querySelector('[data-target="objectives-tab"]');
        if (objectivesTab) {
            objectivesTab.classList.add('tab-attention');
            setTimeout(() => objectivesTab.classList.remove('tab-attention'), 2000);
            log.info('ObjectivesManager: Objectives tab flashed');
        }
    }

    /**
     * Update the current objective's text without requiring page refresh
     * Used when objective_shift or integration_failure scenes update the objective via chat
     * @param {string} newText - The updated objective text
     */
    updateCurrentObjectiveText(newText) {
        if (!newText) return;

        // Update in memory
        if (this.currentObjective) {
            this.currentObjective.objective = newText;
            // Also update in the objectives array
            const idx = this.objectives.findIndex(obj => obj.id === this.currentObjective.id);
            if (idx !== -1) {
                this.objectives[idx].objective = newText;
            }
        }

        // If there's a pending objective, update it too
        if (this.pendingObjective) {
            this.pendingObjective = newText;
            this.originalPendingObjective = newText;
        }

        // Re-render to show updated text
        this.renderObjectives();

        // Show notification and focus objectives tab
        this.showSuccess('Objective updated');
        this.flashObjectivesTab();

        // Open right pane and switch to objectives tab
        const rightPane = document.getElementById('right-pane');
        if (rightPane && rightPane.classList.contains('collapsed')) {
            this.readingInterface.uiManager.toggleRightPane();
        }
        const objectivesTab = document.querySelector('[data-target="objectives-tab"]');
        if (objectivesTab && !objectivesTab.classList.contains('active')) {
            objectivesTab.click();
        }
    }

    /**
     * Show loading indicator
     */
    showLoading(message = 'Loading...') {
        // Use reading interface's loading indicator if available
        if (this.readingInterface.uiManager && this.readingInterface.uiManager.showLoadingIndicator) {
            this.readingInterface.uiManager.showLoadingIndicator(message);
        } else {
            log.info(message);
        }
    }

    /**
     * Hide loading indicator
     */
    hideLoading() {
        if (this.readingInterface.uiManager && this.readingInterface.uiManager.hideLoadingIndicator) {
            this.readingInterface.uiManager.hideLoadingIndicator();
        }
    }

    /**
     * Show success notification
     */
    showSuccess(message) {
        this.readingInterface.uiManager.showNotification(message, 'success');
    }

    /**
     * Show error notification
     */
    showError(message) {
        this.readingInterface.uiManager.showNotification(message, 'error');
    }

    /**
     * Disable generate objective button (and create button)
     */
    disableGenerateButton() {
        const genBtn = document.getElementById('generateObjectiveBtn');
        const createBtn = document.getElementById('createObjectiveBtn');
        if (genBtn) {
            genBtn.disabled = true;
            genBtn.classList.add('disabled');
            genBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Generating...';
        }
        if (createBtn) {
            createBtn.disabled = true;
        }
    }

    /**
     * Enable generate objective button (and create button)
     */
    enableGenerateButton() {
        const genBtn = document.getElementById('generateObjectiveBtn');
        const createBtn = document.getElementById('createObjectiveBtn');
        if (genBtn) {
            genBtn.disabled = false;
            genBtn.classList.remove('disabled');
            genBtn.innerHTML = '<i class="bi bi-stars me-1"></i>Generate';
        }
        if (createBtn) {
            createBtn.disabled = false;
        }
    }

    /**
     * Escape HTML to prevent XSS
     */
    escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
}
