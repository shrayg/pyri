/**
 * Import Annotations Modal Component
 * Reusable modal for importing Google Play Books annotations
 */
class ImportAnnotationsModal {
    constructor(options = {}) {
        this.modalId = options.modalId || 'importAnnotationsModal';
        this.onImportComplete = options.onImportComplete || null;
        this.bookId = null;
        this.bookTitle = null;
        this.modal = null;
        this.importApi = null;
        
        this.init();
    }
    
    init() {
        this.createModal();
        this.bindEvents();
    }
    
    createModal() {
        // Check if modal already exists
        const existingModal = document.getElementById(this.modalId);
        if (existingModal) {
            this.modal = new bootstrap.Modal(existingModal);
            return;
        }
        
        // Create modal HTML
        const modalHTML = `
            <div class="modal fade" id="${this.modalId}" tabindex="-1" aria-labelledby="${this.modalId}Label" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="${this.modalId}Label">Import Book Annotations</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <div id="import-step-1-${this.modalId}">
                                <p class="mb-3">Import your annotations from e-reader platforms.</p>
                                <div class="mb-3" id="book-selection-${this.modalId}" style="display: none;">
                                    <label class="form-label">Book:</label>
                                    <div class="alert alert-info mb-3">
                                        <strong id="selected-book-title-${this.modalId}"></strong>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label for="annotationSource-${this.modalId}" class="form-label">Select Source</label>
                                    <select class="form-select" id="annotationSource-${this.modalId}" required>
                                        <option value="">Choose annotation source...</option>
                                        <option value="google_play_books">Google Play Books</option>
                                        <option value="kindle_notebook">Kindle Notebook</option>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label for="annotationsFile-${this.modalId}" class="form-label">Select File</label>
                                    <input type="file" class="form-control" id="annotationsFile-${this.modalId}" accept=".md,.html" required disabled>
                                    <div class="form-text">Maximum file size: 10MB</div>
                                </div>
                                <div class="bg-gray-light p-3 rounded-3" id="exportInstructions-${this.modalId}" style="display: none;">
                                    <strong>How to export from Google Play Books:</strong>
                                    <ol class="mb-0 mt-2">
                                        <li>Open your book in Google Play Books</li>
                                        <li>Go to your notes and highlights</li>
                                        <li>Click "Export" and choose "Markdown" format</li>
                                        <li>Save the .md file to your device</li>
                                    </ol>
                                </div>
                            </div>
                            
                            <div id="import-step-2-${this.modalId}" style="display: none;">
                                <div class="text-center mb-3">
                                    <div class="spinner-border text-primary" role="status">
                                        <span class="visually-hidden">Processing...</span>
                                    </div>
                                </div>
                                <div class="progress mb-3">
                                    <div class="progress-bar" id="importProgress-${this.modalId}" role="progressbar" style="width: 0%" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100"></div>
                                </div>
                                <div id="import-status-${this.modalId}" class="small text-muted text-center"></div>
                            </div>
                            
                            <div id="import-step-3-${this.modalId}" style="display: none;">
                                <h6 class="text-success mb-3 d-flex align-items-center"><i class="ti ti-circle-check fs-4 me-2"></i>Import Complete!</h6>
                                <div id="import-results-${this.modalId}"></div>
                                <div id="import-warnings-${this.modalId}" style="display: none;" class="mt-3">
                                    <h6 class="text-warning mb-2"><i class="ti ti-alert-triangle me-2"></i>Some annotations need review</h6>
                                    <div id="unmatched-annotations-${this.modalId}" class="text-muted small"></div>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary btn-pyri me-3" data-bs-dismiss="modal">Cancel</button>
                            <button type="button" class="btn btn-primary btn-pyri" id="startImportBtn-${this.modalId}">Start Import</button>
                            <button type="button" class="btn btn-success btn-pyri" id="finishImportBtn-${this.modalId}" style="display: none;" data-bs-dismiss="modal">Finish</button>
                        </div>
                    </div>
                </div>
            </div>
        `;
        
        // Append modal to body
        document.body.insertAdjacentHTML('beforeend', modalHTML);
        
        // Initialize Bootstrap modal
        this.modal = new bootstrap.Modal(document.getElementById(this.modalId));
    }
    
    bindEvents() {
        const startBtn = document.getElementById(`startImportBtn-${this.modalId}`);
        const fileInput = document.getElementById(`annotationsFile-${this.modalId}`);
        const finishBtn = document.getElementById(`finishImportBtn-${this.modalId}`);
        const sourceSelect = document.getElementById(`annotationSource-${this.modalId}`);
        
        // Source selection
        sourceSelect.addEventListener('change', (e) => this.onSourceChange(e));
        
        // File validation
        fileInput.addEventListener('change', (e) => this.validateFile(e));
        
        // Start import
        startBtn.addEventListener('click', () => this.startImport());
        
        
        // Finish import - call callback if provided
        finishBtn.addEventListener('click', () => {
            if (this.onImportComplete) {
                this.onImportComplete();
            }
        });
        
        // Reset modal when hidden
        document.getElementById(this.modalId).addEventListener('hidden.bs.modal', () => {
            this.resetModal();
        });
    }
    
    onSourceChange(event) {
        const source = event.target.value;
        const fileInput = document.getElementById(`annotationsFile-${this.modalId}`);
        const instructionsEl = document.getElementById(`exportInstructions-${this.modalId}`);
        const startBtn = document.getElementById(`startImportBtn-${this.modalId}`);
        
        // Reset file input
        fileInput.value = '';
        startBtn.disabled = true;
        
        if (source === 'google_play_books') {
            fileInput.accept = '.md';
            fileInput.disabled = false;
            instructionsEl.style.display = 'none';
        } else if (source === 'kindle_notebook') {
            fileInput.accept = '.html';
            fileInput.disabled = false;
            instructionsEl.style.display = 'none';
        } else {
            fileInput.disabled = true;
            fileInput.accept = '.md,.html';
            instructionsEl.style.display = 'none';
        }
    }
    
    open(bookId, bookTitle = null, notesCount = 0) {
        this.bookId = bookId;
        this.bookTitle = bookTitle;
        this.notesCount = notesCount || 0;
        
        // Show book selection if title provided (library mode)
        const bookSelection = document.getElementById(`book-selection-${this.modalId}`);
        const bookTitleEl = document.getElementById(`selected-book-title-${this.modalId}`);
        
        if (bookTitle) {
            bookTitleEl.textContent = bookTitle;
            bookSelection.style.display = 'block';
        } else {
            bookSelection.style.display = 'none';
        }
        
        
        this.resetModal();
        this.modal.show();
    }
    
    
    setupModalForMode() {
        const replaceStep = document.getElementById(`replace-step-1-${this.modalId}`);
        const importStep = document.getElementById(`import-step-1-${this.modalId}`);
        const modalTitle = document.getElementById(`${this.modalId}Label`);
        const notesCountEl = document.getElementById(`existing-notes-count-${this.modalId}`);
        const importDescription = document.getElementById(`import-description-${this.modalId}`);
        
        if (this.isReplaceMode) {
            // Show replace mode
            modalTitle.textContent = 'Replace Book Annotations';
            notesCountEl.textContent = this.notesCount;
            replaceStep.style.display = 'block';
            importStep.style.display = 'none';
        } else {
            // Show import mode
            modalTitle.textContent = 'Import Book Annotations';
            replaceStep.style.display = 'none';
            importStep.style.display = 'block';
            importDescription.textContent = 'Import your annotations from e-reader platforms.';
        }
    }
    
    async deleteExistingAnnotations() {
        if (!confirm(`Are you sure you want to delete all ${this.notesCount} existing annotations? This action cannot be undone.`)) {
            return;
        }
        
        try {
            // Initialize API client if needed
            if (!this.importApi) {
                this.importApi = new PyriAPIClient.ReadingApi(PyriAPIClient.ApiClient.instance);
            }
            
            // Call delete API using the same pattern as import
            const result = await this.importApi.pyriBookDetailImportAnnotations('delete_annotations', this.bookId, '', {});
            
            if (!result.success) {
                throw new Error(result.message || 'Delete failed');
            }
            
            // Show success and switch to import mode
            this.showDeleteSuccess();
            
        } catch (error) {
            log.error('Delete error:', error);
            alert('Failed to delete annotations: ' + error.message);
        }
    }
    
    showDeleteSuccess() {
        // Switch to import mode
        this.isReplaceMode = false;
        this.notesCount = 0;
        
        // Update UI
        const replaceStep = document.getElementById(`replace-step-1-${this.modalId}`);
        const importStep = document.getElementById(`import-step-1-${this.modalId}`);
        const modalTitle = document.getElementById(`${this.modalId}Label`);
        const importDescription = document.getElementById(`import-description-${this.modalId}`);
        
        modalTitle.textContent = 'Import Book Annotations';
        replaceStep.style.display = 'none';
        importStep.style.display = 'block';
        importDescription.innerHTML = `
            <div class="alert alert-success alert-dismissible">
                <i class="ti ti-check me-2"></i>Existing annotations deleted successfully. You can now upload new annotations.
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            Import your annotations from e-reader platforms.
        `;
    }
    
    resetModal() {
        // Helper function to safely get element and execute action
        const safeElementAction = (id, action) => {
            const element = document.getElementById(id);
            if (element && action) {
                action(element);
            }
        };
        
        // Reset to step 1
        safeElementAction(`import-step-1-${this.modalId}`, el => el.style.display = 'block');
        safeElementAction(`import-step-2-${this.modalId}`, el => el.style.display = 'none');
        safeElementAction(`import-step-3-${this.modalId}`, el => el.style.display = 'none');
        
        // Reset file input and source selector
        safeElementAction(`annotationsFile-${this.modalId}`, el => {
            el.value = '';
            el.disabled = true;
        });
        safeElementAction(`annotationSource-${this.modalId}`, el => el.value = '');
        safeElementAction(`exportInstructions-${this.modalId}`, el => el.style.display = 'none');
        
        // Reset buttons
        safeElementAction(`startImportBtn-${this.modalId}`, el => {
            el.style.display = 'inline-block';
            el.disabled = true;
        });
        safeElementAction(`finishImportBtn-${this.modalId}`, el => el.style.display = 'none');
        
        // Reset progress
        safeElementAction(`importProgress-${this.modalId}`, el => el.style.width = '0%');
        safeElementAction(`import-status-${this.modalId}`, el => el.textContent = '');
        
        // Hide warnings
        safeElementAction(`import-warnings-${this.modalId}`, el => el.style.display = 'none');
    }
    
    validateFile(event) {
        const file = event.target.files[0];
        const startBtn = document.getElementById(`startImportBtn-${this.modalId}`);
        const sourceSelect = document.getElementById(`annotationSource-${this.modalId}`);
        const source = sourceSelect.value;
        
        if (!startBtn) {
            log.error('Import modal start button not found');
            return;
        }
        
        if (!file) {
            startBtn.disabled = true;
            return;
        }
        
        // Check file extension based on source
        const fileName = file.name.toLowerCase();
        if (source === 'google_play_books' && !fileName.endsWith('.md')) {
            alert('Please select a .md (Markdown) file for Google Play Books.');
            event.target.value = '';
            startBtn.disabled = true;
            return;
        } else if (source === 'kindle_notebook' && !fileName.endsWith('.html') && !fileName.endsWith('.htm')) {
            alert('Please select an .html file for Kindle Notebook.');
            event.target.value = '';
            startBtn.disabled = true;
            return;
        }
        
        // Check file size (10MB limit)
        const maxSize = 10 * 1024 * 1024; // 10MB in bytes
        if (file.size > maxSize) {
            alert('File size must be less than 10MB.');
            event.target.value = '';
            startBtn.disabled = true;
            return;
        }
        
        startBtn.disabled = false;
    }
    
    async startImport() {
        const fileInput = document.getElementById(`annotationsFile-${this.modalId}`);
        const file = fileInput.files[0];
        const sourceSelect = document.getElementById(`annotationSource-${this.modalId}`);
        const source = sourceSelect.value;
        const replaceHighlights = false;

        if (!file || !this.bookId || !source) {
            alert('Please select a source, file, and ensure book ID is provided.');
            return;
        }


        // Switch to processing view
        document.getElementById(`import-step-1-${this.modalId}`).style.display = 'none';
        document.getElementById(`import-step-2-${this.modalId}`).style.display = 'block';
        document.getElementById(`startImportBtn-${this.modalId}`).style.display = 'none';

        // Update progress status
        this.updateImportProgress(10, 'Reading file...');

        try {
            // Read file content first
            const fileContent = await this.readFileContent(file);
            this.updateImportProgress(20, 'Uploading annotations...');

            // Initialize API client
            if (!this.importApi) {
                this.importApi = new PyriAPIClient.ReadingApi(PyriAPIClient.ApiClient.instance);
            }

            // Debug: Log what we're actually sending
            log.info('ImportAnnotationsModal: About to send API request with sourceType:', source, 'replaceHighlights:', replaceHighlights);
            log.info('ImportAnnotationsModal: Full parameters:', { fileName: file.name, sourceType: source, replaceHighlights: replaceHighlights });

            // Use OpenAPI client with source type and replace flag
            const result = await this.importApi.pyriBookDetailImportAnnotations('import_annotations', this.bookId, fileContent, {
                fileName: file.name,
                sourceType: source,
                replaceHighlights: replaceHighlights
            });

            if (!result.success) {
                throw new Error(result.message || 'Import failed');
            }

            // Check if this is a background job
            if (result.data && result.data.import_id && result.data.status === 'pending') {
                // Start monitoring the import status while keeping modal open
                this.updateImportProgress(30, 'Processing annotations...');
                this.monitorImportStatus(result.data.import_id);
            } else {
                // Immediate import (backwards compatibility)
                this.updateImportProgress(100, 'Import complete!');
                this.showImportResults(result.data);
            }

        } catch (error) {
            log.error('Import error:', error);
            const errorMessage = error.message || error.error || error.toString() || 'Import failed. Please try again.';
            this.showImportErrorInModal(errorMessage);
        }
    }
    
    readFileContent(file) {
        return new Promise((resolve, reject) => {
            const reader = new FileReader();
            reader.onload = (e) => resolve(e.target.result);
            reader.onerror = (e) => reject(new Error('Failed to read file'));
            reader.readAsText(file);
        });
    }
    
    updateImportProgress(percent, statusText) {
        const progressBar = document.getElementById(`importProgress-${this.modalId}`);
        const statusEl = document.getElementById(`import-status-${this.modalId}`);
        
        progressBar.style.width = percent + '%';
        progressBar.setAttribute('aria-valuenow', percent);
        statusEl.textContent = statusText;
    }
    
    showImportResults(data) {
        // This method is now only used for immediate/completed imports
        // Background jobs are handled in startImport method

        // Hide all previous steps and show success within modal body
        document.getElementById(`import-step-1-${this.modalId}`).style.display = 'none';
        document.getElementById(`import-step-2-${this.modalId}`).style.display = 'none';
        document.getElementById(`import-step-3-${this.modalId}`).style.display = 'block';

        // Show finish button, hide start button
        document.getElementById(`startImportBtn-${this.modalId}`).style.display = 'none';
        document.getElementById(`finishImportBtn-${this.modalId}`).style.display = 'inline-block';

        // Show results within the modal
        const resultsEl = document.getElementById(`import-results-${this.modalId}`);
        let resultsHTML = `
            <p><strong>Successfully imported:</strong> ${data.imported_count || 0} annotations</p>
            <p><strong>Total processed:</strong> ${data.total_count || 0} annotations</p>
        `;

        // Add skipped duplicates information if present
        if (data.skipped_duplicates && data.skipped_duplicates > 0) {
            resultsHTML += `<p><strong>Skipped duplicates:</strong> ${data.skipped_duplicates} annotations already exist</p>`;
        }

        // Add unmatched count information if present
        if (data.unmatched_count && data.unmatched_count > 0) {
            resultsHTML += `<p><strong>Could not match:</strong> ${data.unmatched_count} annotations (different edition or text variations)</p>`;
        }

        resultsEl.innerHTML = resultsHTML;

        // Show warnings if any unmatched
        if (data.unmatched_count && data.unmatched_count > 0) {
            const warningsEl = document.getElementById(`import-warnings-${this.modalId}`);
            const unmatchedEl = document.getElementById(`unmatched-annotations-${this.modalId}`);

            warningsEl.style.display = 'block';
            unmatchedEl.innerHTML = `
                <p>${data.unmatched_count} annotations could not be automatically matched to text in this book.</p>
                <p>These may be from a different edition or contain text variations.</p>
            `;
        }
    }
    
    showImportError(message) {
        // Hide step 2, show step 1 with error
        document.getElementById(`import-step-2-${this.modalId}`).style.display = 'none';
        document.getElementById(`import-step-1-${this.modalId}`).style.display = 'block';
        document.getElementById(`startImportBtn-${this.modalId}`).style.display = 'inline-block';

        // Show error message
        alert('Import failed: ' + message);
    }

    showImportErrorInModal(message) {
        // Ensure message is never undefined
        const safeMessage = message || 'Import failed. Please try again.';

        // Convert newlines to <br> for HTML display
        const formattedMessage = safeMessage.replace(/\n/g, '<br>');

        // Show error in step 2 with retry option
        const step2El = document.getElementById(`import-step-2-${this.modalId}`);
        step2El.innerHTML = `
            <div class="text-center mb-3">
                <i class="ti ti-alert-circle text-danger" style="font-size: 3rem;"></i>
            </div>
            <div class="alert alert-danger">
                <h6 class="alert-heading">Import Failed</h6>
                <p class="mb-0">${formattedMessage}</p>
            </div>
            <div class="text-center mt-3">
                <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Close</button>
            </div>
        `;

        // Update cancel button text
        const cancelBtn = document.querySelector(`#${this.modalId} .btn-secondary[data-bs-dismiss="modal"]`);
        if (cancelBtn) {
            cancelBtn.style.display = 'none'; // Hide the original cancel button
        }
    }

    async monitorImportStatus(importId) {
        const initialTimeout = 60; // 5 minutes initial timeout (60 attempts * 5 seconds)
        const extendedTimeout = 180; // 15 minutes total (3x initial timeout for background processing)
        let attempts = 0;
        let progressPercent = 30;
        let timeoutMessageShown = false;

        const pollStatus = async () => {
            try {
                attempts++;

                // Update progress incrementally (but slow down after initial timeout)
                if (progressPercent < 90 && attempts < initialTimeout) {
                    progressPercent += 2;
                    this.updateImportProgress(progressPercent, 'Processing annotations...');
                }

                // Check import status via OpenAPI client
                const result = await this.importApi.pyriBookDetailGet(this.bookId, {
                    action: 'get_import_status',
                    importId: importId
                });

                if (!result.success) {
                    throw new Error(result.message || 'Failed to check status');
                }

                const status = result.data.status;
                const processedCount = result.data.processed_count || 0;
                const totalCount = result.data.total_count || 0;

                // Update progress based on actual processing
                if (totalCount > 0 && attempts < initialTimeout) {
                    const actualProgress = 30 + Math.floor((processedCount / totalCount) * 60);
                    if (actualProgress > progressPercent) {
                        progressPercent = actualProgress;
                    }
                    this.updateImportProgress(
                        progressPercent,
                        `Processing ${processedCount} of ${totalCount} annotations...`
                    );
                }

                if (status === 'completed') {
                    // Import completed successfully
                    this.updateImportProgress(100, 'Import complete!');

                    // Check if any annotations were actually imported
                    const importedCount = result.data.imported_count || 0;
                    const totalCount = result.data.total_count || 0;

                    if (totalCount > 0 && importedCount === 0) {
                        // All annotations failed to match - show helpful error
                        this.showImportErrorInModal(
                            'No annotations could be matched to this book. This usually happens when:\n' +
                            '• The annotations are from a different edition of the book\n' +
                            '• The annotation file is for a different book\n' +
                            '• The book text format differs significantly from your file\n\n' +
                            'Please verify you selected the correct book and annotation file.'
                        );
                    } else {
                        this.showImportResults(result.data);
                    }
                    return;
                } else if (status === 'failed') {
                    // Import failed - show error message from database
                    const errorMessage = result.data.error_message || result.data.message || 'Import failed. Please check your file format and try again.';
                    this.showImportErrorInModal(errorMessage);
                    return;
                } else if (status === 'processing' || status === 'pending') {
                    // Show special message after initial timeout
                    if (attempts >= initialTimeout && !timeoutMessageShown) {
                        timeoutMessageShown = true;
                        this.showBackgroundProcessingMessage(importId);
                    }

                    // Continue polling up to extended timeout
                    if (attempts < extendedTimeout) {
                        // Increase polling interval after initial timeout (every 10 seconds instead of 5)
                        const pollInterval = attempts < initialTimeout ? 5000 : 10000;
                        setTimeout(pollStatus, pollInterval);
                    } else {
                        // Final timeout - show background message with refresh option
                        this.showBackgroundProcessingMessage(importId, true);
                    }
                }

            } catch (error) {
                log.error('Status monitoring error:', error);
                this.showImportErrorInModal('Failed to check import status: ' + error.message);
            }
        };

        // Start polling after a short delay
        setTimeout(pollStatus, 3000);
    }

    showBackgroundProcessingMessage(importId, finalTimeout = false) {
        // Hide progress step, show custom background message
        document.getElementById(`import-step-2-${this.modalId}`).style.display = 'none';

        // Create or update background processing message
        let messageStep = document.getElementById(`import-background-${this.modalId}`);
        if (!messageStep) {
            messageStep = document.createElement('div');
            messageStep.id = `import-background-${this.modalId}`;
            const modalBody = document.querySelector(`#${this.modalId} .modal-body`);
            modalBody.appendChild(messageStep);
        }

        messageStep.style.display = 'block';

        if (finalTimeout) {
            // After extended timeout - still processing
            messageStep.innerHTML = `
                <div class="alert alert-info">
                    <h6 class="mb-3"><i class="ti ti-hourglass me-2"></i>Import is taking longer than expected</h6>
                    <p class="mb-3">Your annotations are still being processed in the background. This can take time for large files.</p>
                    <p class="mb-3">You can safely close this dialog and check back later. The import will continue running.</p>
                    <button type="button" class="btn btn-sm btn-primary" onclick="window.location.reload();">
                        <i class="ti ti-refresh me-1"></i>Refresh Page to Check Status
                    </button>
                </div>
            `;

            // Show close button
            document.getElementById(`startImportBtn-${this.modalId}`).style.display = 'none';
            document.getElementById(`finishImportBtn-${this.modalId}`).style.display = 'inline-block';
            document.getElementById(`finishImportBtn-${this.modalId}`).textContent = 'Close';
        } else {
            // Initial timeout message - continue checking
            messageStep.innerHTML = `
                <div class="alert alert-warning">
                    <h6 class="mb-3"><i class="ti ti-clock me-2"></i>This is taking longer than usual</h6>
                    <p class="mb-2">Processing will continue in the background. We'll keep checking for completion.</p>
                    <div class="text-center mt-3">
                        <div class="spinner-border spinner-border-sm text-warning" role="status">
                            <span class="visually-hidden">Checking status...</span>
                        </div>
                        <div class="small text-muted mt-2">Checking import status...</div>
                    </div>
                </div>
            `;
        }
    }
    
    // Legacy method - kept for backwards compatibility
    async startStatusPolling(importId) {
        // Redirect to modal monitoring instead
        this.monitorImportStatus(importId);
    }
    
    destroy() {
        // Clear any active background monitoring
        this.activeImportId = null;
        
        const modalEl = document.getElementById(this.modalId);
        if (modalEl) {
            modalEl.remove();
        }
    }
}

// Make it available globally
window.ImportAnnotationsModal = ImportAnnotationsModal;