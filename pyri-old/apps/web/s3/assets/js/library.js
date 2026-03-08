// Library functionality - Updated for carousel with OpenAPI client
class LibraryManager {
    constructor() {
        this.currentView = 'grid';
        this.currentSort = 'upload_date';
        this.currentSortDir = 'DESC';
        this.currentFilters = {
            type: 'all',
            types: [], // Array for multiple type filters
            genre: [], // Initialize as empty array to handle multiple genres
            author: '',
            rating: '',
            format: '',
            search: ''
        };
        this.genres = [];
        this.isUploading = false; // Track upload state
        this.isInitialLoad = true; // Track if this is the first load
        
        // Initialize OpenAPI client
        this.initialize();
    }

    async initialize() {
        await this.initializeApiClient();
        this.init();
    }

    async initializeApiClient() {
        if (typeof PyriAPIClient !== 'undefined') {
            // Use the configured singleton instance with JWT authentication
            const apiClient = PyriAPIClient.ApiClient.instance;
            this.libraryApi = new PyriAPIClient.LibraryApi(apiClient);
            this.searchApi = new PyriAPIClient.SearchApi(apiClient);
            } else {
            throw new Error('PyriAPIClient is required but not available');
        }
    }

    /**
     * Load cover image with authenticated fetch and return blob URL
     */
    async loadCoverImage(bookId) {
        try {
            // Use OpenAPI client for book cover retrieval with proper blob handling
            const libraryApi = new PyriAPIClient.LibraryApi(PyriAPIClient.ApiClient.instance);
            
            try {
                const httpResponse = await libraryApi.getBookInfoWithHttpInfo('cover', bookId);
                const blob = await httpResponse.response.blob();
                return URL.createObjectURL(blob);
            } catch (apiError) {
                // If OpenAPI client fails, fallback to direct fetch for binary data
                const token = localStorage.getItem('pyri_auth_token')
                    || sessionStorage.getItem('pyri_auth_token')
                    || localStorage.getItem('auth_token')
                    || sessionStorage.getItem('auth_token');
                const headers = token ? { 'Authorization': `Bearer ${token}` } : undefined;
                const response = await fetch(`/api/_book-info?action=cover&id=${bookId}`, headers ? { headers } : undefined);
                
                if (response.ok) {
                    const blob = await response.blob();
                    return URL.createObjectURL(blob);
                } else {
                    return '/assets/images/default-book-cover.png';
                }
            }
        } catch (error) {
            log.error('Error loading cover image for book', bookId, error);
            return '/assets/images/default-book-cover.png';
        }
    }

    async init() {
        // Clear any existing saved state
        localStorage.removeItem('libraryFilters');

        // Setup event listeners immediately (doesn't require async)
        this.setupEventListeners();

        // Load genres, books, and completed books in parallel for faster initialization
        await Promise.all([
            this.loadGenres(),
            this.loadBooks(),
            this.loadCompletedBooks()
        ]);
    }

    setupEventListeners() {
        // View toggle buttons
        document.getElementById('grid-view-btn').addEventListener('click', async () => await this.switchView('grid'));
        document.getElementById('list-view-btn').addEventListener('click', async () => await this.switchView('list'));

        // Filter buttons
        document.querySelectorAll('.filter-btn').forEach(btn => {
            btn.addEventListener('click', (e) => {
                this.applyTypeFilter(e.target.dataset.filter);
            });
        });

        // Type filter checkboxes
        document.getElementById('filterBooks').addEventListener('change', () => this.updateTypeFilters());
        document.getElementById('filterArticles').addEventListener('change', () => this.updateTypeFilters());
        document.getElementById('filterPDFs').addEventListener('change', () => this.updateTypeFilters());

        // Search functionality
        const searchInput = document.getElementById('searchInput');
        const searchButton = document.getElementById('searchButton');
        
        if (searchInput) {
            searchInput.addEventListener('input', () => {
                const indicator = document.getElementById('searchIndicator');
                if (searchInput.value.trim()) {
                    indicator.style.display = 'block';
                    if (searchButton) {
                        searchButton.classList.remove('d-none');
                        searchButton.classList.add('btn-primary', 'btn-pyri');
                        searchInput.classList.add('border-end-0');
                    }
                } else {
                    indicator.style.display = 'none';
                    if (searchButton) {
                        searchButton.classList.add('d-none');
                        searchButton.classList.remove('btn-primary', 'btn-pyri');
                        searchInput.classList.remove('border-end-0');
                    }
                }
            });
            
            searchInput.addEventListener('keypress', (e) => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    this.performSearch();
                }
            });
        }

        if (searchButton) {
            searchButton.addEventListener('click', () => this.performSearch());
        }

        // Sort options
        document.querySelectorAll('.sort-option').forEach(option => {
            option.addEventListener('click', (e) => {
                e.preventDefault();
                this.applySorting(e.target.dataset.sort, e.target.dataset.dir, e.target.textContent);
            });
        });

        // File upload
        const fileUpload = document.getElementById('file-upload');
        if (fileUpload) {
            // Remove any existing event listeners to prevent duplicates
            fileUpload.removeEventListener('change', this.handleFileUploadBound);
            
            // Bind the method to preserve 'this' context
            this.handleFileUploadBound = (e) => {
                this.handleFileUpload(e.target.files);
            };
            
            fileUpload.addEventListener('change', this.handleFileUploadBound);
        }

        // Prevent form submission on enter for filters
        const filterInputs = document.querySelectorAll('#authorInput, #genreInput, #formatInput');
        filterInputs.forEach(input => {
            input?.addEventListener('keypress', (e) => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                }
            });
        });

        // Rating range slider
        const ratingRange = document.getElementById('ratingRange');
        const ratingValue = document.getElementById('ratingValue');
        
        if (ratingRange && ratingValue) {
            ratingRange.addEventListener('input', (e) => {
                ratingValue.textContent = e.target.value;
            });
        }

        // Dropdown menu options (using event delegation since books are dynamically generated)
        document.addEventListener('click', (e) => {
            // Import Annotations option
            if (e.target.classList.contains('import-annotations-option') || e.target.closest('.import-annotations-option')) {
                e.preventDefault();
                e.stopPropagation();
                const option = e.target.classList.contains('import-annotations-option') ? e.target : e.target.closest('.import-annotations-option');
                const bookId = option.getAttribute('data-book-id');
                const bookTitle = option.getAttribute('data-book-title');
                this.openImportModal(bookId, bookTitle);
            }

            // Delete All Notes option
            if (e.target.classList.contains('delete-notes-option') || e.target.closest('.delete-notes-option')) {
                e.preventDefault();
                e.stopPropagation();
                const option = e.target.classList.contains('delete-notes-option') ? e.target : e.target.closest('.delete-notes-option');
                const bookId = option.getAttribute('data-book-id');
                const bookTitle = option.getAttribute('data-book-title');
                this.confirmDeleteAllNotes(bookId, bookTitle);
            }

            // Delete Chat History option
            if (e.target.classList.contains('delete-chat-history-option') || e.target.closest('.delete-chat-history-option')) {
                e.preventDefault();
                e.stopPropagation();
                const option = e.target.classList.contains('delete-chat-history-option') ? e.target : e.target.closest('.delete-chat-history-option');
                const bookId = option.getAttribute('data-book-id');
                const bookTitle = option.getAttribute('data-book-title');
                this.confirmDeleteChatHistory(bookId, bookTitle);
            }

            // Delete Book option
            if (e.target.classList.contains('delete-book-option') || e.target.closest('.delete-book-option')) {
                e.preventDefault();
                e.stopPropagation();
                this.handleDeleteBook(e);
            }
        });
    }

    async loadGenres() {
        try {
            // Use OpenAPI client for genres endpoint
            const response = await this.libraryApi.libraryGenresGet();
            if (response.success) {
                this.genres = response.data;
                this.populateGenreFilter();
            } else {
                log.error('Genres API returned error:', response);
            }
        } catch (error) {
            log.error('Error loading genres:', error);
        }
    }

    populateGenreFilter() {
        const genreCheckboxList = document.getElementById('genreCheckboxList');
        if (genreCheckboxList && this.genres.length > 0) {
            genreCheckboxList.innerHTML = '';
            this.genres.forEach(genre => {
                try {
                    // Skip genres with invalid names
                    if (!genre || !genre.name || typeof genre.name !== 'string') return;
                    
                    const safeName = genre.name.replace(/\s+/g, '_');
                    const checkboxDiv = document.createElement('div');
                    checkboxDiv.className = 'form-check';
                    checkboxDiv.innerHTML = `
                        <input class="form-check-input" type="checkbox" value="${genre.name}" id="genre_${safeName}">
                        <label class="form-check-label" for="genre_${safeName}">
                            ${genre.name} (${genre.count || 0})
                        </label>
                    `;
                    genreCheckboxList.appendChild(checkboxDiv);
                } catch (error) {
                    log.warn('Error processing genre:', genre, error);
                }
            });
        }
    }

    async loadBooks() {
        this.showLoading();
        try {
            const filters = {...this.currentFilters};
            
            // Convert genre array to comma-separated string for URL
            if (Array.isArray(filters.genre)) {
                filters.genre = filters.genre.join(',');
            }
            
            // Convert arrays to comma-separated strings for URL
            const urlFilters = {...filters};
            if (Array.isArray(urlFilters.types)) {
                urlFilters.types = urlFilters.types.join(',');
            }
            if (Array.isArray(urlFilters.genre)) {
                urlFilters.genre = urlFilters.genre.join(',');
            }
            
            // Use search API if there's a search term, otherwise use library API
            let data;
            if (filters.search && filters.search.trim()) {
                // Use OpenAPI client for search
                const searchOptions = {
                    type: 'mixed',
                    page: 1,
                    limit: 999,
                    genre: urlFilters.genre,
                    language: 'en'
                };
                data = await this.searchApi.librarySearch({ q: filters.search, ...searchOptions });
            } else {
                // Use OpenAPI client for library listing
                const listOptions = {
                    page: 1,
                    limit: 999,
                    type: urlFilters.type !== 'all' ? urlFilters.type : undefined,
                    types: urlFilters.types,
                    genre: urlFilters.genre,
                    author: urlFilters.author,
                    rating: urlFilters.rating,
                    sort: this.currentSort,
                    order: this.currentSortDir  // Changed from 'dir' to 'order' to match API spec
                };
                data = await this.libraryApi.libraryGet('list', listOptions);
            }

            if (data.success) {
                // Handle both library API and search API response formats
                const bookIds = data.data ? data.data.book_ids : data.book_ids;
                const noteIds = data.data ? data.data.note_ids : data.note_ids;

                if (!bookIds || bookIds.length === 0) {
                    if (this.isInitialLoad) {
                        this.showEmptyLibrary();
                        this.isInitialLoad = false;
                    } else {
                        this.showNoSearchResults();
                    }
                    return;
                }

                await this.loadBookDetails(bookIds);

                // Display notes if we have search results with note_ids
                if (noteIds && noteIds.length > 0 && filters.search && filters.search.trim()) {
                    await this.displayNotes(noteIds);
                } else {
                    this.hideNotes();
                }

                this.hideLoading();

                // Mark initial load as complete
                this.isInitialLoad = false;
            } else {
                throw new Error(data.message || data.error);
            }
        } catch (error) {
            log.error('Error loading books:', error);
            this.hideLoading();
        }
    }

    async loadBookDetails(bookIds) {
        // Load all books in parallel for better performance
        const libraryApi = new PyriAPIClient.LibraryApi(PyriAPIClient.ApiClient.instance);

        const bookPromises = bookIds.map(async (bookId) => {
            try {
                const data = await libraryApi.getBookInfo('get', bookId);
                if (data.success) {
                    return data.data;
                }
                return null;
            } catch (error) {
                log.error(`Error loading book ${bookId}:`, error);
                return null;
            }
        });

        // Wait for all book details to load in parallel
        const bookResults = await Promise.all(bookPromises);

        // Filter out null results and completed books (100% progress)
        const books = bookResults.filter(book => {
            if (!book) return false;
            const progress = book.progress_percentage || 0;
            return progress < 100;
        });

        await this.renderBooks(books);
    }

    async renderBooks(books) {
        // Update filter visibility based on book count
        this.updateFilterVisibility(books.length);
        
        if (this.currentView === 'grid') {
            await this.renderGridView(books);
        } else {
            await this.renderListView(books);
        }
    }

    updateFilterVisibility(bookCount) {
        // Show/hide filters based on book count
        // This method can be customized to show/hide filter sections when needed
    }

    async loadCompletedBooks() {
        try {
            const data = await this.libraryApi.libraryGet('completed', {});
            
            if (data.success && data.data && data.data.book_ids) {
                await this.loadCompletedBookDetails(data.data.book_ids);
            } else {
                // If no completed books, just show empty section
                await this.renderCompletedBooks([]);
            }
        } catch (error) {
            log.error('Error loading completed books:', error);
            // Show empty completed section on error
            this.renderCompletedBooks([]);
        }
    }

    async loadCompletedBookDetails(bookIds) {
        // Load all completed books in parallel for better performance
        const libraryApi = new PyriAPIClient.LibraryApi(PyriAPIClient.ApiClient.instance);

        const bookPromises = bookIds.map(async (bookId) => {
            try {
                const data = await libraryApi.getBookInfo('get', bookId);
                if (data.success) {
                    return data.data;
                }
                return null;
            } catch (error) {
                log.error(`Error loading completed book ${bookId}:`, error);
                return null;
            }
        });

        // Wait for all completed book details to load in parallel
        const bookResults = await Promise.all(bookPromises);

        // Filter out null results
        const books = bookResults.filter(book => book !== null);

        await this.renderCompletedBooks(books);
    }

    async renderCompletedBooks(books) {
        const container = document.getElementById('completed-books');
        if (!container) return;

        // Get the completed books section elements
        const completedHeader = document.getElementById('completed-books-header');
        const completedCarousel = document.querySelector('.books-carousel-container.completed-books-carousel');

        container.innerHTML = '';

        // Hide/show the entire completed books section based on whether we have books
        if (!books || books.length === 0) {
            // Hide both the header and carousel when no completed books
            if (completedHeader) {
                completedHeader.style.display = 'none';
            }
            if (completedCarousel) {
                completedCarousel.style.display = 'none';
            }
            return;
        }

        // Show the sections when we have completed books
        if (completedHeader) {
            completedHeader.style.display = 'block';
        }
        if (completedCarousel) {
            completedCarousel.style.display = 'block';
        }

        // Create all completed book cards in parallel for faster rendering
        const bookCardPromises = books.map(book => this.createBookCard(book));
        const bookCards = await Promise.all(bookCardPromises);

        // Append all cards to the container
        bookCards.forEach(bookCard => {
            // Update for carousel
            if (window.updateBookCardForCarousel) {
                const carouselItem = window.updateBookCardForCarousel(bookCard);
                container.appendChild(carouselItem);
            } else {
                container.appendChild(bookCard);
            }
        });

        // Reinitialize carousel if exists
        if (window.completedCarousel) {
            setTimeout(() => window.completedCarousel.checkScrollPosition(), 100);
        }
    }

    async renderGridView(books) {
        const gridContainer = document.getElementById('books-grid');
        if (!gridContainer) return;

        gridContainer.innerHTML = '';

        // Create all book cards in parallel for faster rendering
        const bookCardPromises = books.map(book => this.createBookCard(book));
        const bookCards = await Promise.all(bookCardPromises);

        // Append all cards to the container
        bookCards.forEach(bookCard => {
            // Update for carousel
            if (window.updateBookCardForCarousel) {
                const carouselItem = window.updateBookCardForCarousel(bookCard);
                gridContainer.appendChild(carouselItem);
            } else {
                gridContainer.appendChild(bookCard);
            }
        });

        // Reinitialize carousel if exists
        if (window.booksCarousel) {
            setTimeout(() => window.booksCarousel.checkScrollPosition(), 100);
        }
    }

    async renderListView(books) {
        const listContainer = document.getElementById('list-container');
        listContainer.innerHTML = '';

        // Create all book list items in parallel for faster rendering
        const bookItemPromises = books.map((book, index) =>
            this.createBookListItem(book, index === books.length - 1)
        );
        const bookItems = await Promise.all(bookItemPromises);

        // Append all items to the container
        bookItems.forEach(bookItem => {
            listContainer.appendChild(bookItem);
        });
    }

    async createBookCard(book) {
        const col = document.createElement('div');
        col.className = 'col-sm-6 col-lg-4 col-xl-3';

        const progressPercentage = book.progress_percentage || 0;
        const badges = this.createBadges(book);
        
        // Load cover image with authentication
        const coverImage = book.cover_image ? await this.loadCoverImage(book.id) : '/assets/images/default-book-cover.png';

        // Determine the link based on completion status
        const isCompleted = progressPercentage >= 100;
        const bookLink = isCompleted ? `/pyri-book-detail?book_id=${book.id}` : `/reading-interface?book_id=${book.id}`;

        col.innerHTML = `
            <div class="position-relative">
                <a href="${bookLink}" class="text-decoration-none">
                    <div class="card book-card h-100 shadow-sm">
                        <div class="book-wrapper">
                            <img src="${coverImage}" alt="Book cover" onerror="this.src='/assets/images/default-book-cover.png'">
                            ${badges}
                        </div>
                        <div class="card-body d-flex flex-column">
                            <h6 class="card-title text-truncate-2-lines">${book.title}</h6>
                            <p class="card-text text-muted small">${book.author || 'Unknown Author'}</p>
                            <div class="mt-auto mb-2">
                                <small class="text-muted">${Math.round(progressPercentage)}% Complete</small>
                                <div class="progress mt-1">
                                    <div class="progress-bar ${this.getProgressBarClass(progressPercentage)}" style="width: ${progressPercentage}%"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </a>
                <!-- Three-dot menu -->
                <div class="position-absolute top-0 end-0 m-2">
                    <div class="dropdown">
                        <button class="btn btn-sm btn-light rounded-circle d-flex align-items-center justify-content-center" type="button" data-bs-toggle="dropdown" aria-expanded="false" style="width: 28px; height: 28px; background: rgba(255,255,255,0.9);" onclick="event.stopPropagation(); event.preventDefault();">
                            <i class="ti ti-dots fs-6"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li>
                                <a class="dropdown-item small" href="/pyri-book-detail?book_id=${book.id}">
                                    <i class="ti ti-book me-2"></i>View Book Details
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item import-annotations-option small" href="#" data-book-id="${book.id}" data-book-title="${this.escapeQuotes(book.title)}">
                                    <i class="ti ti-file-import me-2"></i>Import Annotations
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item delete-notes-option small" href="#" data-book-id="${book.id}" data-book-title="${this.escapeQuotes(book.title)}">
                                    <i class="ti ti-notes-off me-2"></i>Delete All Notes
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item delete-chat-history-option small" href="#" data-book-id="${book.id}" data-book-title="${this.escapeQuotes(book.title)}">
                                    <i class="ti ti-message-off me-2"></i>Delete Chat History
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item text-danger delete-book-option small" href="#" data-book-id="${book.id}">
                                    <i class="ti ti-trash me-2"></i>Delete Book
                                </a>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        `;

        return col;
    }
    
    escapeQuotes(str) {
        return str ? str.replace(/'/g, "\\'").replace(/"/g, '\\"') : '';
    }
    
    openImportModal(bookId, bookTitle) {
        // Initialize import modal if not already done
        if (!this.importModal) {
            this.importModal = new ImportAnnotationsModal({
                modalId: 'libraryImportModal',
                onImportComplete: () => {
                    // Note: No need to reload library - importing annotations doesn't change book list
                    // Only book metadata (like note counts) changes, which doesn't require full reload
                }
            });
        }

        // Open modal with selected book
        this.importModal.open(bookId, bookTitle);
    }

    confirmDeleteAllNotes(bookId, bookTitle) {
        // Create a confirmation modal for deleting all notes
        const modalHTML = `
            <div class="modal fade" id="deleteNotesModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">
                                <i class="ti ti-alert-triangle text-warning me-2"></i>Delete All Notes
                            </h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p>Are you sure you want to delete all notes for <strong>"${bookTitle}"</strong>?</p>
                            <p class="text-danger mb-0">
                                <i class="ti ti-alert-circle me-1"></i>
                                This will permanently remove all highlights, annotations, and notes for this book. This action cannot be undone.
                            </p>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary btn-pyri me-3" data-bs-dismiss="modal">Cancel</button>
                            <button type="button" class="btn btn-danger btn-pyri" id="confirmDeleteNotesBtn">
                                <i class="ti ti-trash me-1"></i>Delete All Notes
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        `;

        // Remove existing modal if any
        const existingModal = document.getElementById('deleteNotesModal');
        if (existingModal) {
            existingModal.remove();
        }

        // Add modal to body
        document.body.insertAdjacentHTML('beforeend', modalHTML);

        // Initialize and show modal
        const modal = new bootstrap.Modal(document.getElementById('deleteNotesModal'));

        // Handle confirm button
        document.getElementById('confirmDeleteNotesBtn').addEventListener('click', async () => {
            await this.deleteAllNotes(bookId, bookTitle);
            modal.hide();
        });

        // Clean up modal after hiding
        document.getElementById('deleteNotesModal').addEventListener('hidden.bs.modal', () => {
            document.getElementById('deleteNotesModal').remove();
        });

        modal.show();
    }

    async deleteAllNotes(bookId, bookTitle) {
        try {
            // Show loading message
            showAlert('Deleting all notes...', 'info', false);

            // Initialize API client if not already done
            if (!this.importApi) {
                this.importApi = new PyriAPIClient.ReadingApi(PyriAPIClient.ApiClient.instance);
            }

            // Call the import annotations API with empty content and replaceHighlights=true
            // This effectively deletes all existing notes
            const emptyContent = '';
            const result = await this.importApi.pyriBookDetailImportAnnotations(
                'import_annotations',
                bookId,
                emptyContent,
                {
                    fileName: 'delete_all_notes.md',
                    sourceType: 'google_play_books',
                    replaceHighlights: true
                }
            );

            if (result.success) {
                // Close any existing info alerts
                const alerts = document.querySelectorAll('.alert-info');
                alerts.forEach(alert => {
                    const bsAlert = new bootstrap.Alert(alert);
                    bsAlert.close();
                });

                showAlert(`All notes for "${bookTitle}" have been deleted successfully.`, 'success');

                // Note: No need to reload library - deleting notes doesn't change the book list
                // Only note metadata changes, which doesn't require full library reload
            } else {
                throw new Error(result.message || 'Failed to delete notes');
            }
        } catch (error) {
            log.error('Error deleting notes:', error);
            // Close any existing info alerts
            const alerts = document.querySelectorAll('.alert-info');
            alerts.forEach(alert => {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
            showAlert(`Failed to delete notes: ${error.message}`, 'danger');
        }
    }

    confirmDeleteChatHistory(bookId, bookTitle) {
        // Create a confirmation modal for deleting chat history
        const modalHTML = `
            <div class="modal fade" id="deleteChatHistoryModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">
                                <i class="ti ti-alert-triangle text-warning me-2"></i>Delete Chat History
                            </h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p>Are you sure you want to delete all chat history for <strong>"${bookTitle}"</strong>?</p>
                            <p class="text-danger mb-0">
                                <i class="ti ti-alert-circle me-1"></i>
                                This will permanently remove all conversations you've had with the AI about this book. This action cannot be undone.
                            </p>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary btn-pyri me-3" data-bs-dismiss="modal">Cancel</button>
                            <button type="button" class="btn btn-danger btn-pyri" id="confirmDeleteChatHistoryBtn">
                                <i class="ti ti-trash me-1"></i>Delete Chat History
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        `;

        // Remove existing modal if any
        const existingModal = document.getElementById('deleteChatHistoryModal');
        if (existingModal) {
            existingModal.remove();
        }

        // Add modal to body
        document.body.insertAdjacentHTML('beforeend', modalHTML);

        // Initialize and show modal
        const modal = new bootstrap.Modal(document.getElementById('deleteChatHistoryModal'));

        // Handle confirm button
        document.getElementById('confirmDeleteChatHistoryBtn').addEventListener('click', async () => {
            await this.deleteChatHistory(bookId, bookTitle);
            modal.hide();
        });

        // Clean up modal after hiding
        document.getElementById('deleteChatHistoryModal').addEventListener('hidden.bs.modal', () => {
            document.getElementById('deleteChatHistoryModal').remove();
        });

        modal.show();
    }

    async deleteChatHistory(bookId, bookTitle) {
        try {
            // Show loading message
            showAlert('Deleting chat history...', 'info', false);

            // Call the chat API to delete book chat history
            const token = localStorage.getItem('auth_token') || sessionStorage.getItem('auth_token');
            const response = await fetch(`/api/_chat?action=delete_book_chat_history&book_id=${bookId}`, {
                method: 'DELETE',
                headers: {
                    'Authorization': `Bearer ${token}`,
                    'Content-Type': 'application/json'
                }
            });

            const result = await response.json();

            if (result.success) {
                // Close any existing info alerts
                const alerts = document.querySelectorAll('.alert-info');
                alerts.forEach(alert => {
                    const bsAlert = new bootstrap.Alert(alert);
                    bsAlert.close();
                });

                showAlert(`Chat history for "${bookTitle}" has been deleted successfully.`, 'success');
            } else {
                throw new Error(result.error || 'Failed to delete chat history');
            }
        } catch (error) {
            log.error('Error deleting chat history:', error);
            // Close any existing info alerts
            const alerts = document.querySelectorAll('.alert-info');
            alerts.forEach(alert => {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
            showAlert(`Failed to delete chat history: ${error.message}`, 'danger');
        }
    }

    async handleDeleteBook(e) {
        const deleteButton = e.target.closest('.delete-book-option');
        if (!deleteButton) return;

        const bookId = parseInt(deleteButton.getAttribute('data-book-id'));
        if (!bookId) {
            log.error('Book ID not found');
            return;
        }

        // Get book title for confirmation
        const bookElement = e.target.closest('.book-card');
        let bookTitle = 'this book';
        if (bookElement) {
            const titleElement = bookElement.querySelector('.card-title, .book-title');
            if (titleElement) {
                bookTitle = `"${titleElement.textContent.trim()}"`;
            }
        }

        // Show Bootstrap confirmation modal
        const confirmed = await this.showDeleteConfirmation(bookTitle);
        if (!confirmed) return;

        try {
            // Call the soft delete API
            const response = await fetch(`/api/library---?action=soft_delete&book_id=${bookId}`, {
                method: 'DELETE',
                headers: {
                    'Authorization': `Bearer ${sessionStorage.getItem('auth_token')}`,
                    'Content-Type': 'application/json'
                }
            });

            const result = await response.json();

            if (result.success) {
                // Show success message
                this.showToast(result.message, 'success');

                // Remove the book from ALL views immediately
                this.removeBookFromUI(bookId);
            } else {
                this.showToast(result.message || 'Failed to delete book', 'error');
            }
        } catch (error) {
            log.error('Error deleting book:', error);
            this.showToast('Failed to delete book. Please try again.', 'error');
        }
    }

    removeBookFromUI(bookId) {
        // Find all elements with this book ID and remove their parent containers
        const dropdownOptions = document.querySelectorAll(`[data-book-id="${bookId}"]`);
        const removedElements = [];

        dropdownOptions.forEach(option => {
            // Find the closest book container - check carousel-book-item first for carousel views
            const bookContainer = option.closest('.carousel-book-item') ||  // Carousel items
                                 option.closest('.col-sm-6') ||              // Grid view columns
                                 option.closest('.col-lg-4') ||
                                 option.closest('.col-xl-3') ||
                                 option.closest('.p-3');                      // List view items

            if (bookContainer && !removedElements.includes(bookContainer)) {
                removedElements.push(bookContainer);
                bookContainer.style.transition = 'opacity 0.5s ease';
                bookContainer.style.opacity = '0.3';

                setTimeout(() => {
                    if (bookContainer.parentNode) {
                        bookContainer.remove();
                    }
                }, 500);
            }
        });

        // Update counters and check for empty sections
        setTimeout(() => {
            this.updateBookCount();
            this.checkEmptySections();
        }, 600);
    }

    checkEmptySections() {
        // Check if completed books section is now empty and hide it
        const completedBooksContainer = document.getElementById('completed-books');
        const completedHeader = document.getElementById('completed-books-header');
        const completedCarousel = document.querySelector('.books-carousel-container.completed-books-carousel');

        if (completedBooksContainer && completedBooksContainer.children.length === 0) {
            if (completedHeader) {
                completedHeader.style.display = 'none';
            }
            if (completedCarousel) {
                completedCarousel.style.display = 'none';
            }
        }

        // Check if main library is empty
        const booksGrid = document.getElementById('books-grid');
        const listContainer = document.getElementById('list-container');

        if (booksGrid && booksGrid.children.length === 0 &&
            listContainer && listContainer.children.length === 0) {
            this.showEmptyLibrary();
        }
    }

    async showDeleteConfirmation(bookTitle) {
        return new Promise((resolve) => {
            const modalHtml = `
                <div class="modal fade" id="deleteBookModal" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title">Remove Book from Pyri</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <div class="d-flex align-items-center mb-3">
                                    <i class="ti ti-trash text-warning me-3" style="font-size: 2rem;"></i>
                                    <div>
                                        <p class="mb-1">The book ${bookTitle} will be permanently deleted from your account, including all highlights.</p>
                                        <small class="text-muted">To access it again, you’ll need to re-upload the file.</small>
                                    </div>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary btn-pyri me-3" data-bs-dismiss="modal">Cancel</button>
                                <button type="button" class="btn btn-danger btn-pyri" id="confirmDeleteBtn">Remove Book</button>
                            </div>
                        </div>
                    </div>
                </div>
            `;

            // Remove existing modal if any
            const existingModal = document.getElementById('deleteBookModal');
            if (existingModal) existingModal.remove();

            // Add modal to DOM
            document.body.insertAdjacentHTML('beforeend', modalHtml);

            const modal = new bootstrap.Modal(document.getElementById('deleteBookModal'));
            const confirmBtn = document.getElementById('confirmDeleteBtn');

            confirmBtn.addEventListener('click', () => {
                resolve(true);
                modal.hide();
            });

            document.getElementById('deleteBookModal').addEventListener('hidden.bs.modal', () => {
                document.getElementById('deleteBookModal').remove();
                resolve(false);
            });

            modal.show();
        });
    }

    showToast(message, type = 'info') {
        // Create toast container if it doesn't exist
        let toastContainer = document.getElementById('toast-container');
        if (!toastContainer) {
            toastContainer = document.createElement('div');
            toastContainer.id = 'toast-container';
            toastContainer.className = 'position-fixed top-0 end-0 p-3';
            toastContainer.style.zIndex = '1055';
            document.body.appendChild(toastContainer);
        }

        const toastId = 'toast-' + Date.now();
        const bgClass = type === 'success' ? 'bg-success' : type === 'error' ? 'bg-danger' : 'bg-info';
        const iconClass = type === 'success' ? 'ti-check' : type === 'error' ? 'ti-x' : 'ti-info-circle';

        const toastHtml = `
            <div class="toast ${bgClass} text-white" id="${toastId}" role="alert">
                <div class="toast-body d-flex align-items-center">
                    <i class="ti ${iconClass} me-2"></i>
                    ${message}
                </div>
            </div>
        `;

        toastContainer.insertAdjacentHTML('afterbegin', toastHtml);

        const toastElement = document.getElementById(toastId);
        const toast = new bootstrap.Toast(toastElement, { autohide: true, delay: 4000 });

        toast.show();
        toastElement.addEventListener('hidden.bs.toast', () => toastElement.remove());
    }

    updateBookCount() {
        // Update the book count display if it exists
        const bookCountElement = document.querySelector('.book-count');
        if (bookCountElement) {
            const currentCount = parseInt(bookCountElement.textContent) || 0;
            if (currentCount > 0) {
                bookCountElement.textContent = (currentCount - 1).toString();
            }
        }
    }

    async createBookListItem(book, isLast) {
        const div = document.createElement('div');
        div.className = `p-3 ${!isLast ? 'border-bottom' : ''}`;

        const progressPercentage = book.progress_percentage || 0;
        const badges = this.createListBadges(book);
        
        // Load cover image with authentication
        const coverImage = book.cover_image ? await this.loadCoverImage(book.id) : '/assets/images/default-book-cover.png';
        const lastRead = book.last_read_at ? this.formatDate(book.last_read_at) : 'Not started';
        const addedDate = this.formatDate(book.upload_date);

        // Determine the link based on completion status
        const isCompleted = progressPercentage >= 100;
        const bookLink = isCompleted ? `/pyri-book-detail?book_id=${book.id}` : `/reading-interface?book_id=${book.id}`;

        div.innerHTML = `
            <!-- Desktop layout -->
            <div class="d-none d-md-flex">
                <a href="${bookLink}" class="flex-shrink-0 me-3 text-decoration-none">
                    <img src="${coverImage}" class="rounded book-cover" alt="Book cover" onerror="this.src='/assets/images/default-book-cover.png'">
                </a>
                <div class="flex-grow-1">
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <a href="${bookLink}" class="text-decoration-none text-dark">
                            <div class="d-flex mb-1">
                                <h6 class="mb-0 me-3">${book.title}</h6>
                                ${badges}
                            </div>
                            <small class="text-muted">${book.author || 'Unknown Author'}</small>
                        </a>
                        <a href="/reading-interface?book_id=${book.id}" class="btn btn-sm ${progressPercentage > 0 ? 'btn-outline-primary' : 'btn-primary'} btn-pyri">
                            ${progressPercentage > 0 ? 'Continue Reading' : 'Start Reading'}
                        </a>
                    </div>
                    <!-- Desktop metadata -->
                    <div class="d-flex align-items-center gap-4 text-muted small mb-3">
                        <span class="d-flex align-items-center">
                            <i class="ti ti-star-filled text-warning me-1"></i>
                            ${book.rating || 'N/A'}
                        </span>
                        <span class="d-flex align-items-center">
                            <i class="ti ti-file-text me-1"></i>
                            ${book.format.toUpperCase()}
                        </span>
                        <span class="d-flex align-items-center">
                            <i class="ti ti-calendar me-1"></i>
                            ${addedDate}
                        </span>
                    </div>
                    <!-- Desktop progress -->
                    <div class="row align-items-center">
                        <div class="col-sm-6">
                            <div class="text-muted small">
                                <i class="ti ti-clock me-1"></i>
                                Last read: ${lastRead}
                            </div>
                        </div>
                        <div class="col-sm-5 offset-sm-1">
                            <small class="text-muted">${Math.round(progressPercentage)}% Complete</small>
                            <div class="progress">
                                <div class="progress-bar ${this.getProgressBarClass(progressPercentage)}" style="width: ${progressPercentage}%"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <!-- Mobile layout -->
            <a href="${bookLink}" class="text-decoration-none d-md-none">
                <div class="d-flex">
                    <div class="flex-shrink-0 me-3">
                        <img src="${coverImage}" class="rounded book-cover-mobile" alt="Book cover" onerror="this.src='/assets/images/default-book-cover.png'">
                    </div>
                    <div class="flex-grow-1">
                        <div class="d-flex mb-1">
                            <h6 class="mb-0 flex-grow-1">${book.title}</h6>
                            ${badges}
                        </div>
                        <small class="text-muted d-block mb-2">${book.author || 'Unknown Author'}</small>
                        <small class="text-muted">${Math.round(progressPercentage)}% Complete</small>
                        <div class="progress mt-1">
                            <div class="progress-bar ${this.getProgressBarClass(progressPercentage)}" style="width: ${progressPercentage}%"></div>
                        </div>
                    </div>
                </div>
            </a>
        `;

        return div;
    }

    createBadges(book) {
        let badges = '';
        if (book.is_new) {
            badges += '<span class="badge bg-success position-absolute top-0 start-0 m-2">New</span>';
        }
        return badges;
    }

    createListBadges(book) {
        let badges = '';
        if (book.is_new) {
            badges += '<span class="badge bg-success me-1">New</span>';
        }
        return badges;
    }

    getProgressBarClass(percentage) {
        if (percentage === 100) return 'bg-green';
        if (percentage >= 75) return 'bg-purple';
        if (percentage >= 26) return 'bg-primary-blue';
        if (percentage >= 1) return 'bg-warning';
        return '';
    }

    formatDate(dateString) {
        if (!dateString) return 'N/A';
        const date = new Date(dateString);
        const now = new Date();
        const diffTime = Math.abs(now - date);
        const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));
        
        if (diffDays === 0) return 'Today';
        if (diffDays === 1) return 'Yesterday';
        if (diffDays < 7) return `${diffDays} days ago`;
        if (diffDays < 30) return `${Math.floor(diffDays / 7)} weeks ago`;
        
        return date.toLocaleDateString();
    }

    formatNumber(num) {
        if (num >= 1000000) {
            return (num / 1000000).toFixed(1) + 'M';
        }
        if (num >= 1000) {
            return (num / 1000).toFixed(1) + 'K';
        }
        return num.toString();
    }

    showLoading() {
        const loadingIndicator = document.getElementById('loading-indicator');
        const booksGrid = document.getElementById('books-grid');
        const listContainer = document.getElementById('list-container');
        const noSearchResults = document.getElementById('no-search-results');
        const noBooksMessage = document.getElementById('no-books-message');
        
        if (loadingIndicator) loadingIndicator.classList.remove('d-none');
        if (booksGrid) booksGrid.innerHTML = '';
        if (listContainer) listContainer.innerHTML = '';
        if (noSearchResults) noSearchResults.classList.add('d-none');
        if (noBooksMessage) noBooksMessage.classList.add('d-none');
    }

    hideLoading() {
        const loadingIndicator = document.getElementById('loading-indicator');
        if (loadingIndicator) loadingIndicator.classList.add('d-none');
    }

    showEmptyLibrary() {
        const noBooksMessage = document.getElementById('no-books-message');
        if (noBooksMessage) {
            noBooksMessage.classList.remove('d-none');
            this.hideLoading();
        }
    }

    showNoSearchResults() {
        const booksGrid = document.getElementById('books-grid');
        if (booksGrid) booksGrid.innerHTML = '';
        
        const completedBooks = document.getElementById('completed-books');
        if (completedBooks) completedBooks.innerHTML = '';
        
        const listContainer = document.getElementById('list-container');
        if (listContainer) listContainer.innerHTML = '';
        
        this.hideLoading();
        
        // Show no results message
        const searchTerm = this.currentFilters.search;
        const noResultsHtml = `
            <div class="col-12">
                <div class="text-center py-5">
                    <i class="ti ti-search-off fs-1 text-muted mb-3"></i>
                    <h5 class="text-muted">No results found for "${searchTerm}"</h5>
                    <p class="text-muted">Try adjusting your search or filters</p>
                    <button class="btn btn-primary btn-sm mt-3" onclick="libraryManager.clearAllFilters()">
                        Clear all filters
                    </button>
                </div>
            </div>
        `;
        
        if (booksGrid) {
            booksGrid.innerHTML = noResultsHtml;
        }
    }

    clearAllFilters() {
        // Reset all filters
        this.currentFilters = {
            type: 'all',
            types: [],
            genre: [],
            author: '',
            rating: '',
            format: '',
            search: ''
        };
        
        // Clear UI elements
        document.getElementById('searchInput').value = '';
        
        // Reset search button appearance
        const searchButton = document.getElementById('searchButton');
        if (searchButton) {
            searchButton.classList.add('d-none');
            searchButton.classList.remove('btn-primary', 'btn-pyri');
        }
        
        this.clearTypeFilters();
        
        // Clear genre checkboxes
        const genreCheckboxes = document.querySelectorAll('#genreCheckboxList input[type="checkbox"]');
        genreCheckboxes.forEach(checkbox => checkbox.checked = false);
        
        // Clear other filter inputs
        const authorInput = document.getElementById('authorInput');
        if (authorInput) authorInput.value = '';
        
        const ratingRange = document.getElementById('ratingRange');
        if (ratingRange) {
            ratingRange.value = '1';
            const ratingValue = document.getElementById('ratingValue');
            if (ratingValue) ratingValue.textContent = '1';
        }
        
        // Clear completed books
        const completedBooks = document.getElementById('completed-books');
        if (completedBooks) completedBooks.innerHTML = '';
        
        // Clear list view content
        const listContainer = document.getElementById('list-container');
        if (listContainer) listContainer.innerHTML = '';
        
        // Reset filter button
        const allItemsBtn = document.querySelector('[data-filter="all"]');
        if (allItemsBtn) {
            allItemsBtn.click(); // This will call loadBooks() via applyTypeFilter('all')
        } else {
            // Fallback if button not found
            this.loadBooks();
        }
        
        // Hide notes results
        this.hideNotes();
        
        this.updateFilterStates();
    }

    updateTypeFilters() {
        const types = [];
        if (document.getElementById('filterBooks').checked) types.push('book');
        if (document.getElementById('filterArticles').checked) types.push('article');
        if (document.getElementById('filterPDFs').checked) types.push('pdf');
        
        this.currentFilters.types = types;
        this.loadBooks();
        this.updateFilterStates();
    }

    clearTypeFilters() {
        document.getElementById('filterBooks').checked = false;
        document.getElementById('filterArticles').checked = false;
        document.getElementById('filterPDFs').checked = false;
        this.currentFilters.types = [];
        // Don't call loadBooks() here - let the caller handle it
    }

    async performSearch() {
        const searchInput = document.getElementById('searchInput');
        const searchTerm = searchInput ? searchInput.value.trim() : '';
        
        if (!searchTerm) {
            this.clearAllFilters();
            return;
        }
        
        this.currentFilters.search = searchTerm;
        
        // Hide search indicator
        const indicator = document.getElementById('searchIndicator');
        if (indicator) indicator.style.display = 'none';
        
        // Use unified API for both search and regular library loading
        await this.loadBooks();
        
        this.updateFilterStates();
    }


    updateFilterStates() {
        // Show/hide meta filter indicators
        const metaFilterIndicator = document.getElementById('meta-filter-indicator');
        const authorIndicator = document.getElementById('author-filter-indicator');
        const genreIndicator = document.getElementById('genre-filter-indicator');
        const ratingIndicator = document.getElementById('rating-filter-indicator');
        
        let activeMetaFilters = 0;
        
        // Update author filter indicator
        if (this.currentFilters.author) {
            activeMetaFilters++;
            if (authorIndicator) authorIndicator.textContent = `(${this.currentFilters.author})`;
        } else {
            if (authorIndicator) authorIndicator.textContent = '';
        }
        
        // Update genre filter indicator
        if (this.currentFilters.genre && this.currentFilters.genre.length > 0) {
            activeMetaFilters++;
            if (genreIndicator) genreIndicator.textContent = `(${this.currentFilters.genre.length})`;
        } else {
            if (genreIndicator) genreIndicator.textContent = '';
        }
        
        // Update rating filter indicator
        if (this.currentFilters.rating) {
            activeMetaFilters++;
            if (ratingIndicator) ratingIndicator.textContent = `(≥${this.currentFilters.rating})`;
        } else {
            if (ratingIndicator) ratingIndicator.textContent = '';
        }
        
        // Update meta filter badge
        if (metaFilterIndicator) {
            if (activeMetaFilters > 0) {
                metaFilterIndicator.textContent = activeMetaFilters;
                metaFilterIndicator.classList.remove('d-none');
            } else {
                metaFilterIndicator.classList.add('d-none');
            }
        }
        
        // Show/hide "Filter by Type" and "Filter by Meta" buttons when searching
        const shouldHideFilters = this.currentFilters.search !== '';
        const typeFilterBtn = document.querySelector('.dropdown-toggle[data-bs-toggle="dropdown"]');
        const metaFilterBtn = document.getElementById('more-filters-btn');
        
        if (typeFilterBtn) {
            typeFilterBtn.closest('.btn-group').style.display = shouldHideFilters ? 'none' : '';
        }
        if (metaFilterBtn) {
            metaFilterBtn.closest('.btn-group').style.display = shouldHideFilters ? 'none' : '';
        }
    }

    async switchView(view) {
        this.currentView = view;
        
        // Update button states
        const gridBtn = document.getElementById('grid-view-btn');
        const listBtn = document.getElementById('list-view-btn');
        
        if (view === 'grid') {
            gridBtn.classList.add('btn-primary');
            gridBtn.classList.remove('btn-outline-secondary');
            listBtn.classList.remove('btn-primary');
            listBtn.classList.add('btn-outline-secondary');
        } else {
            listBtn.classList.add('btn-primary');
            listBtn.classList.remove('btn-outline-secondary');
            gridBtn.classList.remove('btn-primary');
            gridBtn.classList.add('btn-outline-secondary');
        }
        
        // Show/hide views
        document.getElementById('grid-view').classList.toggle('d-none', view !== 'grid');
        document.getElementById('list-view').classList.toggle('d-none', view !== 'list');
        
        // Re-render books in the new view format
        await this.loadBooks();
    }

    async applyTypeFilter(type) {
        if (type === 'all') {
            // Clear all filters when All Items is clicked (including meta filters)
            this.currentFilters = {
                type: 'all',
                types: [],
                genre: [],
                author: '',
                rating: '',
                format: '',
                search: ''
            };
            this.clearTypeFilters();
            
            // Clear meta filter UI elements
            document.getElementById('searchInput').value = '';
            
            // Reset search button appearance
            const searchButton = document.getElementById('searchButton');
            if (searchButton) {
                searchButton.classList.add('d-none');
                searchButton.classList.remove('btn-primary', 'btn-pyri');
            }
            
            // Clear genre checkboxes
            const genreCheckboxes = document.querySelectorAll('#genreCheckboxList input[type="checkbox"]');
            genreCheckboxes.forEach(checkbox => checkbox.checked = false);
            
            // Clear other filter inputs
            const authorInput = document.getElementById('authorInput');
            if (authorInput) authorInput.value = '';
            
            const ratingRange = document.getElementById('ratingRange');
            if (ratingRange) {
                ratingRange.value = '1';
                const ratingValue = document.getElementById('ratingValue');
                if (ratingValue) ratingValue.textContent = '1';
            }
        } else {
            // Convert the old single type filter to multi-type
            if (type === 'books') this.currentFilters.types = ['book'];
            else if (type === 'articles') this.currentFilters.types = ['article'];
            else if (type === 'pdfs') this.currentFilters.types = ['pdf'];
        }
        
        // Update button states
        document.querySelectorAll('.filter-btn').forEach(btn => {
            btn.classList.remove('btn-primary');
            btn.classList.add('btn-outline-secondary');
        });
        document.querySelector(`[data-filter="${type}"]`).classList.add('btn-primary');
        document.querySelector(`[data-filter="${type}"]`).classList.remove('btn-outline-secondary');
        
        await this.loadBooks();
        this.updateFilterStates();
    }

    async applySorting(sort, dir, label) {
        this.currentSort = sort;
        this.currentSortDir = dir;
        document.getElementById('sortButton').textContent = label;
        await this.loadBooks();
    }

    async handleFileUpload(files) {
        if (!files || files.length === 0) return;

        // Prevent multiple uploads
        if (this.isUploading) {
            showAlert('Please wait for the current upload to complete', 'warning');
            return;
        }

        // Upload all files in parallel for faster multi-file uploads
        const uploadPromises = Array.from(files).map(file => this.uploadSingleFile(file));
        await Promise.all(uploadPromises);

        // Clear the input for future uploads
        const fileInput = document.getElementById('file-upload');
        if (fileInput) fileInput.value = '';
    }

    async uploadSingleFile(file) {
        // Validate file type
        const allowedTypes = ['.epub', '.pdf', '.txt', '.mobi', '.azw3'];
        const fileExtension = '.' + file.name.split('.').pop().toLowerCase();
        
        if (!allowedTypes.includes(fileExtension)) {
            showAlert(`File type not supported: ${file.name}. Allowed types: ${allowedTypes.join(', ')}`, 'danger');
            return;
        }
        
        // Validate file size (512MB limit)
        const maxSize = 512 * 1024 * 1024; // 50MB in bytes
        if (file.size > maxSize) {
            showAlert(`File too large: ${file.name}. Maximum size is 512MB.`, 'danger');
            return;
        }
        
        this.isUploading = true;
        
        // Show progress modal
        this.showUploadProgress(file.name);
        
        const formData = new FormData();
        formData.append('book_file', file);
        formData.append('title', file.name.replace(/\.[^/.]+$/, ""));
        formData.append('author', '');
        formData.append('genre', '');
        formData.append('description', '');
        
        try {
            // Note: File upload still uses fetch as OpenAPI client expects JSON, not FormData
            // This is acceptable as it's a specific use case requiring multipart/form-data
            const response = await fetch('/api/library---?action=upload', {
                method: 'POST',
                body: formData
            });
            const data = await response.json();
            
            if (data.success) {
                // Update progress to complete
                this.updateUploadProgress(100, 'Upload complete! Processing book...');
                
                // Wait a moment to show completion
                await new Promise(resolve => setTimeout(resolve, 1000));
                
                // Hide progress modal
                this.hideUploadProgress();
                
                // Show completion message
                const message = 'Book uploaded successfully! Content processing will continue in the background and your book will be available for reading shortly.';
                this.showUploadSuccess(message);

                // Switch to Library tab after successful upload
                const libraryTab = document.getElementById('library-tab');
                const addingTab = document.getElementById('adding-tab');
                const libraryContent = document.getElementById('library');
                const addingContent = document.getElementById('adding');

                if (libraryTab && addingTab && libraryContent && addingContent) {
                    // Update tab states
                    libraryTab.classList.add('active');
                    libraryTab.setAttribute('aria-selected', 'true');
                    addingTab.classList.remove('active');
                    addingTab.setAttribute('aria-selected', 'false');

                    // Update content states
                    libraryContent.classList.add('show', 'active');
                    addingContent.classList.remove('show', 'active');

                    // Use Bootstrap's tab API to properly switch tabs
                    const bsTab = new bootstrap.Tab(libraryTab);
                    bsTab.show();
                }

                // Reload books after successful upload
                await this.loadBooks();
                
            } else {
                throw new Error(data.message || data.error || 'Upload failed');
            }
        } catch (error) {
            log.error(`Error uploading ${file.name}:`, error);
            
            // Show error in progress modal
            this.showUploadError(error.message);
            
            // Hide progress modal after delay
            setTimeout(() => this.hideUploadProgress(), 3000);
        } finally {
            this.isUploading = false;
        }
    }

    showUploadProgress(fileName) {
        const modalHtml = `
            <div class="modal fade" id="uploadProgressModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-body p-4">
                            <h5 class="mb-3">Uploading Book</h5>
                            <p class="text-muted mb-3">${fileName}</p>
                            <div class="progress mb-3" style="height: 20px;">
                                <div class="progress-bar progress-bar-striped progress-bar-animated" 
                                     role="progressbar" style="width: 0%">0%</div>
                            </div>
                            <p class="text-muted small mb-0" id="uploadStatusText">Preparing upload...</p>
                        </div>
                    </div>
                </div>
            </div>
        `;
        
        // Remove any existing modal
        const existingModal = document.getElementById('uploadProgressModal');
        if (existingModal) existingModal.remove();
        
        // Add new modal
        document.body.insertAdjacentHTML('beforeend', modalHtml);
        
        // Show modal
        this.uploadModal = new bootstrap.Modal(document.getElementById('uploadProgressModal'));
        this.uploadModal.show();
        
        // Simulate progress
        this.simulateUploadProgress();
    }

    simulateUploadProgress() {
        let progress = 0;
        const progressBar = document.querySelector('#uploadProgressModal .progress-bar');
        const statusText = document.getElementById('uploadStatusText');
        
        this.uploadInterval = setInterval(() => {
            if (progress < 90) {
                progress += Math.random() * 15;
                progress = Math.min(progress, 90);
                
                if (progressBar) {
                    progressBar.style.width = progress + '%';
                    progressBar.textContent = Math.round(progress) + '%';
                }
                
                if (statusText) {
                    if (progress < 30) statusText.textContent = 'Uploading file...';
                    else if (progress < 60) statusText.textContent = 'Processing book content...';
                    else statusText.textContent = 'Finalizing upload...';
                }
            }
        }, 500);
    }

    updateUploadProgress(percentage, status) {
        const progressBar = document.querySelector('#uploadProgressModal .progress-bar');
        const statusText = document.getElementById('uploadStatusText');
        
        if (progressBar) {
            progressBar.style.width = percentage + '%';
            progressBar.textContent = percentage + '%';
            
            if (percentage === 100) {
                progressBar.classList.remove('progress-bar-striped', 'progress-bar-animated');
                progressBar.classList.add('bg-success');
            }
        }
        
        if (statusText && status) {
            statusText.textContent = status;
        }
    }

    showUploadError(errorMessage) {
        const progressBar = document.querySelector('#uploadProgressModal .progress-bar');
        const statusText = document.getElementById('uploadStatusText');
        
        if (progressBar) {
            progressBar.classList.remove('progress-bar-striped', 'progress-bar-animated');
            progressBar.classList.add('bg-danger');
            progressBar.textContent = 'Error';
        }
        
        if (statusText) {
            statusText.textContent = errorMessage;
            statusText.classList.add('text-danger');
        }
    }

    hideUploadProgress() {
        if (this.uploadInterval) {
            clearInterval(this.uploadInterval);
            this.uploadInterval = null;
        }
        
        if (this.uploadModal) {
            this.uploadModal.hide();
            
            // Remove modal from DOM after animation
            setTimeout(() => {
                const modal = document.getElementById('uploadProgressModal');
                if (modal) modal.remove();
            }, 300);
        }
    }

    async displayNotes(noteIds) {
        if (!noteIds || noteIds.length === 0) {
            this.hideNotes();
            return;
        }

        const notesResults = document.getElementById('notes-results');
        const notesGrid = document.getElementById('notes-grid');

        if (!notesResults || !notesGrid) return;

        // Show notes section
        notesResults.classList.remove('d-none');

        // Load note details from API (we'll need to create an endpoint for this)
        // For now, show a placeholder
        notesGrid.innerHTML = `
            <div class="col-12">
                <div class="card border-0 shadow-sm">
                    <div class="card-body">
                        <div class="d-flex align-items-start gap-3">
                            <div class="flex-shrink-0">
                                <i class="ti ti-note text-primary fs-4"></i>
                            </div>
                            <div class="flex-grow-1">
                                <h6 class="mb-1 fw-semibold">Found ${noteIds.length} matching notes</h6>
                                <p class="text-muted mb-2 small">Search results include notes and highlights from your books</p>
                                <div class="d-flex gap-2">
                                    <span class="badge bg-light text-dark small">${noteIds.length} notes</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        `;
    }

    hideNotes() {
        const notesResults = document.getElementById('notes-results');
        if (notesResults) {
            notesResults.classList.add('d-none');
        }
    }

    showUploadSuccess(message) {
        showAlert(message, 'success');
    }
}

// Initialize library when DOM is ready
let libraryManager;
document.addEventListener('DOMContentLoaded', () => {
    libraryManager = new LibraryManager();
    // Export for global access after initialization
    window.libraryManager = libraryManager;
});

// Filter functions for modals
function showAuthorFilter() {
    const modal = new bootstrap.Modal(document.getElementById('authorFilterModal'));
    const input = document.getElementById('authorInput');
    if (input && libraryManager.currentFilters.author) {
        input.value = libraryManager.currentFilters.author;
    }
    modal.show();
}

async function showGenreFilter() {
    // Ensure genres are loaded
    if (libraryManager.genres.length === 0) {
        await libraryManager.loadGenres();
    }
    
    // Pre-select current genre filters
    const currentGenres = libraryManager.currentFilters.genre || [];
    currentGenres.forEach(genre => {
        const checkbox = document.querySelector(`#genreCheckboxList input[value="${genre}"]`);
        if (checkbox) checkbox.checked = true;
    });
    
    const modal = new bootstrap.Modal(document.getElementById('genreFilterModal'));
    modal.show();
}

function showRatingFilter() {
    const modal = new bootstrap.Modal(document.getElementById('ratingFilterModal'));
    const range = document.getElementById('ratingRange');
    const value = document.getElementById('ratingValue');
    
    if (range && libraryManager.currentFilters.rating) {
        range.value = libraryManager.currentFilters.rating;
        if (value) value.textContent = libraryManager.currentFilters.rating;
    }
    
    modal.show();
}

async function applyAuthorFilter() {
    const author = document.getElementById('authorInput').value.trim();
    libraryManager.currentFilters.author = author;
    await libraryManager.loadBooks();
    libraryManager.updateFilterStates();
    // Modal will close automatically due to data-bs-dismiss="modal" attribute
}

async function applyGenreFilter() {
    const checkboxes = document.querySelectorAll('#genreCheckboxList input[type="checkbox"]:checked');
    const selectedGenres = Array.from(checkboxes).map(checkbox => checkbox.value);
    libraryManager.currentFilters.genre = selectedGenres;
    await libraryManager.loadBooks();
    libraryManager.updateFilterStates();
    // Modal will close automatically due to data-bs-dismiss="modal" attribute
}

async function applyRatingFilter() {
    const rating = document.getElementById('ratingRange').value;
    libraryManager.currentFilters.rating = rating;
    await libraryManager.loadBooks();
    libraryManager.updateFilterStates();
    // Modal will close automatically due to data-bs-dismiss="modal" attribute
}

// Clear all filters function
function clearAllFilters() {
    if (libraryManager) {
        libraryManager.clearAllFilters();
    }
}

// Show all completed books
function showAllCompleted() {
    // This could open a modal or navigate to a dedicated page
    showAlert('Show all completed books feature coming soon!', 'info');
}

// Export other functions for global access
window.showAuthorFilter = showAuthorFilter;
window.showGenreFilter = showGenreFilter;
window.showRatingFilter = showRatingFilter;
window.applyAuthorFilter = applyAuthorFilter;
window.applyGenreFilter = applyGenreFilter;
window.applyRatingFilter = applyRatingFilter;
window.clearAllFilters = clearAllFilters;
window.showAllCompleted = showAllCompleted;

// Initialize profile menu on page load
document.addEventListener('DOMContentLoaded', function() {
    initializeProfileMenu('profile-menu-container');

    // Check if we should activate a specific tab based on URL hash
    const hash = window.location.hash;
    if (hash === '#adding') {
        // Activate the "Add New Item" tab
        const addingTab = document.getElementById('adding-tab');
        const addingContent = document.getElementById('adding');
        const libraryTab = document.getElementById('library-tab');
        const libraryContent = document.getElementById('library');

        if (addingTab && addingContent && libraryTab && libraryContent) {
            // Remove active class from library tab
            libraryTab.classList.remove('active');
            libraryTab.setAttribute('aria-selected', 'false');
            libraryContent.classList.remove('show', 'active');

            // Add active class to adding tab
            addingTab.classList.add('active');
            addingTab.setAttribute('aria-selected', 'true');
            addingContent.classList.add('show', 'active');
        }
    }

    // Check URL parameters for tab activation
    const urlParams = new URLSearchParams(window.location.search);
    const tab = urlParams.get('tab');

    if (tab === 'add-new-item') {
        // Activate the "Add New Item" tab
        const addingTab = document.getElementById('adding-tab');
        const addingContent = document.getElementById('adding');
        const libraryTab = document.getElementById('library-tab');
        const libraryContent = document.getElementById('library');

        if (addingTab && addingContent && libraryTab && libraryContent) {
            // Remove active class from library tab
            libraryTab.classList.remove('active');
            libraryTab.setAttribute('aria-selected', 'false');
            libraryContent.classList.remove('show', 'active');

            // Add active class to adding tab
            addingTab.classList.add('active');
            addingTab.setAttribute('aria-selected', 'true');
            addingContent.classList.add('show', 'active');
        }
    }
});

// Book Request Email
function sendBookRequest() {
    const subject = encodeURIComponent('Book Request');
    const body = encodeURIComponent('Hi,\n\nI would like to request the following book for the Pyri library:\n\nBook title: \nAuthor: \nISBN (if available): \n\nThank you!');
    
    window.location.href = `mailto:admin@pyri.com?subject=${subject}&body=${body}`;
}

async function submitBookRequest() {
    const form = document.getElementById('bookRequestForm');
    const formData = new FormData(form);
    const submitBtn = document.getElementById('bookRequestSubmitBtn');
    
    // Validate required fields
    const title = formData.get('title').trim();
    const author = formData.get('author').trim();
    
    if (!title || !author) {
        showAlert('Please fill in both title and author fields', 'warning');
        return;
    }

    // Show loading state
    submitBtn.disabled = true;
    submitBtn.textContent = 'Submitting...';

    try {
        // Use OpenAPI client for book request submission
        const libraryApi = new PyriAPIClient.LibraryApi(PyriAPIClient.ApiClient.instance);
        const data = await libraryApi.libraryBookRequestPost(
            formData.get('title'),
            formData.get('author'),
            {
                genre: formData.get('genre'),
                isbn: formData.get('isbn'),
                notes: formData.get('notes'),
                reason: formData.get('reason')
            }
        );
        
        if (data.success) {
            // Show success message
            showAlert('Your book request has been submitted successfully! An admin will review your request.', 'success');
            
            // Clear form
            form.reset();
            
            // Close modal
            const modal = bootstrap.Modal.getInstance(document.getElementById('bookRequestModal'));
            modal.hide();
        } else {
            throw new Error(data.message || 'Request failed');
        }
    } catch (error) {
        log.error('Book request error:', error);
        showAlert(`Failed to submit request: ${error.message}`, 'danger');
    } finally {
        submitBtn.disabled = false;
        submitBtn.textContent = 'Submit Request';
    }
}

// Alert/Notification functions using design template patterns
function showAlert(message, type = 'info', autoClose = true) {
    const alertTypes = {
        'success': 'alert-success',
        'danger': 'alert-danger', 
        'warning': 'alert-warning',
        'info': 'alert-info'
    };

    const iconTypes = {
        'success': 'ti-check-circle',
        'danger': 'ti-x-circle',
        'warning': 'ti-alert-triangle',
        'info': 'ti-info-circle'
    };

    const alertId = 'alert-' + Date.now();
    const alertHTML = `
        <div class="alert ${alertTypes[type]} alert-dismissible fade show" role="alert" id="${alertId}">
            <div class="d-flex align-items-center">
                <i class="ti ${iconTypes[type]} fs-4 me-2"></i>
                <div>${message}</div>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    `;
    
    const notificationsContainer = document.getElementById('notifications');
    notificationsContainer.insertAdjacentHTML('afterbegin', alertHTML);

    // Auto close after 5 seconds if enabled
    if (autoClose) {
        setTimeout(() => {
            const alertElement = document.getElementById(alertId);
            if (alertElement) {
                const bsAlert = new bootstrap.Alert(alertElement);
                bsAlert.close();
            }
        }, 5000);
    }
}

function showConfirmDialog(title, message, onConfirm, onCancel) {
    const confirmModalId = 'confirmModal-' + Date.now();
    const modalHTML = `
        <div class="modal fade" id="${confirmModalId}" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">
                            <i class="ti ti-alert-triangle text-warning me-2"></i>${title}
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="mb-0">${message}</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn bg-secondary-subtle text-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn btn-primary" id="confirmBtn-${confirmModalId}">Confirm</button>
                    </div>
                </div>
            </div>
        </div>
    `;

    document.body.insertAdjacentHTML('beforeend', modalHTML);
    const modal = new bootstrap.Modal(document.getElementById(confirmModalId));
    
    // Handle confirm button
    document.getElementById(`confirmBtn-${confirmModalId}`).addEventListener('click', () => {
        modal.hide();
        if (onConfirm) onConfirm();
    });

    // Handle modal cleanup
    document.getElementById(confirmModalId).addEventListener('hidden.bs.modal', () => {
        document.getElementById(confirmModalId).remove();
        if (onCancel) onCancel();
    });

    modal.show();
}

// Make functions available globally
window.sendBookRequest = sendBookRequest;
window.submitBookRequest = submitBookRequest;
window.showAlert = showAlert;
window.showConfirmDialog = showConfirmDialog;
