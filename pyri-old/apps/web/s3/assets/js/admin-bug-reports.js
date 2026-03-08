class AdminBugReports {
    constructor() {
        this.currentPage = 1;
        this.itemsPerPage = 25;
        this.currentSort = 'created_at';
        this.currentSortDir = 'DESC';
        this.currentSearch = '';
        this.currentStatus = '';
        this.currentBugId = null;
        this.init();
    }

    init() {
        this.loadPartials();
        this.bindEvents();
        this.loadStats();
        this.loadBugReports();
    }

    async loadPartials() {
        // Load sidebar navigation
        try {
            const sidebarResponse = await fetch('/partials/sidebar-navigation-partial.html');
            if (sidebarResponse.ok) {
                const sidebarHtml = await sidebarResponse.text();
                document.getElementById('sidebar-navigation-container').innerHTML = sidebarHtml;

                // Initialize sidebar toggle functionality
                this.initializeSidebarToggle();
            }
        } catch (error) {
            log.error('Error loading sidebar:', error);
        }

        // Load profile menu
        try {
            const profileResponse = await fetch('/partials/profile-menu-partial.html');
            if (profileResponse.ok) {
                const profileHtml = await profileResponse.text();
                document.getElementById('profile-menu-container').innerHTML = profileHtml;
            }
        } catch (error) {
            log.error('Error loading profile menu:', error);
        }
    }

    initializeSidebarToggle() {
        const sidebarToggle = document.getElementById('headerSidebarToggle');
        const sidebar = document.querySelector('.app-sidebar');
        const overlay = document.getElementById('sidebarOverlay');

        if (sidebarToggle && sidebar) {
            sidebarToggle.addEventListener('click', () => {
                sidebar.classList.toggle('show');
                overlay.classList.toggle('show');
            });

            overlay.addEventListener('click', () => {
                sidebar.classList.remove('show');
                overlay.classList.remove('show');
            });
        }
    }

    bindEvents() {
        // Search input
        const searchInput = document.getElementById('searchInput');
        if (searchInput) {
            let searchTimeout;
            searchInput.addEventListener('input', (e) => {
                clearTimeout(searchTimeout);
                searchTimeout = setTimeout(() => {
                    this.currentSearch = e.target.value;
                    this.currentPage = 1;
                    this.loadBugReports();
                }, 500);
            });
        }

        // Status filter
        const statusFilter = document.getElementById('statusFilter');
        if (statusFilter) {
            statusFilter.addEventListener('change', (e) => {
                this.currentStatus = e.target.value;
                this.currentPage = 1;
                this.loadBugReports();
            });
        }

        // Sortable columns
        document.querySelectorAll('.sortable').forEach(header => {
            header.addEventListener('click', () => {
                const sortColumn = header.dataset.sort;
                if (this.currentSort === sortColumn) {
                    this.currentSortDir = this.currentSortDir === 'ASC' ? 'DESC' : 'ASC';
                } else {
                    this.currentSort = sortColumn;
                    this.currentSortDir = 'DESC';
                }
                this.updateSortIcons();
                this.loadBugReports();
            });
        });

        // Edit button in modal
        const editBugBtn = document.getElementById('editBugBtn');
        if (editBugBtn) {
            editBugBtn.addEventListener('click', () => {
                const viewModal = bootstrap.Modal.getInstance(document.getElementById('viewBugModal'));
                viewModal.hide();
                this.showEditModal(this.currentBugId);
            });
        }

        // Save button in edit modal
        const saveBugBtn = document.getElementById('saveBugBtn');
        if (saveBugBtn) {
            saveBugBtn.addEventListener('click', () => {
                this.saveBugReport();
            });
        }
    }

    updateSortIcons() {
        // Reset all sort icons
        document.querySelectorAll('.sort-icon').forEach(icon => {
            icon.className = 'ti ti-chevron-down sort-icon';
        });

        // Update active sort icon
        const activeIcon = document.getElementById(`sort-${this.currentSort}`);
        if (activeIcon) {
            activeIcon.className = this.currentSortDir === 'ASC'
                ? 'ti ti-chevron-up sort-icon'
                : 'ti ti-chevron-down sort-icon';
        }
    }

    async loadStats() {
        try {
            const response = await fetch('/api/admin-bug-reports---?action=stats');
            if (response.ok) {
                const data = await response.json();
                if (data.success) {
                    document.getElementById('stat-total').textContent = data.data.total || 0;
                    document.getElementById('stat-unchecked').textContent = data.data.unchecked || 0;
                    document.getElementById('stat-unresolved').textContent = data.data.unresolved || 0;
                    document.getElementById('stat-resolved').textContent = data.data.resolved || 0;
                }
            }
        } catch (error) {
            log.error('Error loading stats:', error);
        }
    }

    async loadBugReports() {
        const tbody = document.getElementById('bugReportsTableBody');
        tbody.innerHTML = `
            <tr>
                <td colspan="6" class="text-center py-4">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                </td>
            </tr>
        `;

        try {
            const params = new URLSearchParams({
                action: 'list',
                page: this.currentPage,
                limit: this.itemsPerPage,
                sort: this.currentSort,
                dir: this.currentSortDir
            });

            if (this.currentSearch) params.append('search', this.currentSearch);
            if (this.currentStatus) params.append('status', this.currentStatus);

            const response = await fetch(`/api/admin-bug-reports---?${params}`);
            if (response.ok) {
                const data = await response.json();
                if (data.success) {
                    this.renderBugReports(data.data.bug_reports || []);
                    this.renderPagination(data.data.pagination);
                } else {
                    tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-danger">Error loading bug reports</td></tr>';
                }
            } else {
                tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-danger">Failed to load bug reports</td></tr>';
            }
        } catch (error) {
            log.error('Error loading bug reports:', error);
            tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-danger">Error loading bug reports</td></tr>';
        }
    }

    renderBugReports(reports) {
        const tbody = document.getElementById('bugReportsTableBody');

        if (reports.length === 0) {
            tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-muted">No bug reports found</td></tr>';
            return;
        }

        tbody.innerHTML = reports.map(report => `
            <tr>
                <td>${report.id}</td>
                <td>
                    <div class="fw-semibold">${this.escapeHtml(report.name)}</div>
                </td>
                <td>
                    <div class="text-truncate" style="max-width: 300px;">
                        ${report.short_summary ? this.escapeHtml(report.short_summary) : '<span class="text-muted">No summary</span>'}
                    </div>
                </td>
                <td>
                    <span class="badge ${this.getStatusBadgeClass(report.bug_status)}">
                        ${this.formatStatus(report.bug_status)}
                    </span>
                </td>
                <td>
                    <small>${this.formatDate(report.created_at)}</small>
                </td>
                <td>
                    <button class="btn btn-sm btn-outline-primary me-1" onclick="window.bugReportsApp.viewBugReport(${report.id})">
                        <i class="ti ti-eye"></i> View
                    </button>
                    <button class="btn btn-sm btn-outline-danger" onclick="window.bugReportsApp.deleteBugReport(${report.id})">
                        <i class="ti ti-trash"></i>
                    </button>
                </td>
            </tr>
        `).join('');
    }

    getStatusBadgeClass(status) {
        const classes = {
            'unchecked': 'bg-warning',
            'unresolved': 'bg-danger',
            'active': 'bg-info',
            'resolved': 'bg-success'
        };
        return classes[status] || 'bg-secondary';
    }

    formatStatus(status) {
        return status.charAt(0).toUpperCase() + status.slice(1);
    }

    formatDate(dateString) {
        if (!dateString) return 'N/A';
        const date = new Date(dateString);
        return date.toLocaleDateString() + ' ' + date.toLocaleTimeString();
    }

    renderPagination(pagination) {
        const info = document.getElementById('paginationInfo');
        const nav = document.getElementById('paginationNav');

        if (!pagination) return;

        const start = ((pagination.current_page - 1) * pagination.per_page) + 1;
        const end = Math.min(start + pagination.per_page - 1, pagination.total);
        info.textContent = `Showing ${start}-${end} of ${pagination.total} reports`;

        if (pagination.total_pages <= 1) {
            nav.innerHTML = '';
            return;
        }

        const pages = [];
        const maxVisible = 5;
        let startPage = Math.max(1, pagination.current_page - Math.floor(maxVisible / 2));
        let endPage = Math.min(pagination.total_pages, startPage + maxVisible - 1);

        if (endPage - startPage < maxVisible - 1) {
            startPage = Math.max(1, endPage - maxVisible + 1);
        }

        let paginationHtml = '<ul class="pagination mb-0">';

        // Previous button
        paginationHtml += `
            <li class="page-item ${pagination.current_page === 1 ? 'disabled' : ''}">
                <a class="page-link" href="#" onclick="window.bugReportsApp.goToPage(${pagination.current_page - 1}); return false;">
                    Previous
                </a>
            </li>
        `;

        // Page numbers
        for (let i = startPage; i <= endPage; i++) {
            paginationHtml += `
                <li class="page-item ${i === pagination.current_page ? 'active' : ''}">
                    <a class="page-link" href="#" onclick="window.bugReportsApp.goToPage(${i}); return false;">
                        ${i}
                    </a>
                </li>
            `;
        }

        // Next button
        paginationHtml += `
            <li class="page-item ${pagination.current_page === pagination.total_pages ? 'disabled' : ''}">
                <a class="page-link" href="#" onclick="window.bugReportsApp.goToPage(${pagination.current_page + 1}); return false;">
                    Next
                </a>
            </li>
        `;

        paginationHtml += '</ul>';
        nav.innerHTML = paginationHtml;
    }

    goToPage(page) {
        this.currentPage = page;
        this.loadBugReports();
    }

    async viewBugReport(id) {
        this.currentBugId = id;
        const modal = new bootstrap.Modal(document.getElementById('viewBugModal'));
        const content = document.getElementById('bugDetailsContent');

        content.innerHTML = `
            <div class="d-flex justify-content-center py-4">
                <div class="spinner-border text-primary" role="status">
                    <span class="visually-hidden">Loading...</span>
                </div>
            </div>
        `;

        modal.show();

        try {
            const response = await fetch(`/api/admin-bug-reports---?action=get&id=${id}`);
            if (response.ok) {
                const data = await response.json();
                if (data.success) {
                    this.renderBugDetails(data.data);
                } else {
                    content.innerHTML = '<p class="text-danger">Failed to load bug report</p>';
                }
            }
        } catch (error) {
            log.error('Error loading bug report:', error);
            content.innerHTML = '<p class="text-danger">Error loading bug report</p>';
        }
    }

    renderBugDetails(bug) {
        const content = document.getElementById('bugDetailsContent');
        const metadata = bug.metadata || {};

        content.innerHTML = `
            <div class="mb-3">
                <h6 class="text-muted mb-1">Name</h6>
                <p>${this.escapeHtml(bug.name)}</p>
            </div>

            <div class="mb-3">
                <h6 class="text-muted mb-1">Status</h6>
                <span class="badge ${this.getStatusBadgeClass(bug.bug_status)}">
                    ${this.formatStatus(bug.bug_status)}
                </span>
            </div>

            ${bug.short_summary ? `
            <div class="mb-3">
                <h6 class="text-muted mb-1">Short Summary</h6>
                <p>${this.escapeHtml(bug.short_summary)}</p>
            </div>
            ` : ''}

            ${bug.full_description ? `
            <div class="mb-3">
                <h6 class="text-muted mb-1">Full Description</h6>
                <div class="border rounded p-3 bg-light">
                    <pre class="mb-0" style="white-space: pre-wrap;">${this.escapeHtml(bug.full_description)}</pre>
                </div>
            </div>
            ` : ''}

            ${bug.screenshot_path ? `
            <div class="mb-3">
                <h6 class="text-muted mb-1">Screenshot</h6>
                <img src="${this.escapeHtml(bug.screenshot_path)}" class="img-fluid border rounded" alt="Bug screenshot">
            </div>
            ` : ''}

            ${bug.url ? `
            <div class="mb-3">
                <h6 class="text-muted mb-1">URL</h6>
                <a href="${this.escapeHtml(bug.url)}" target="_blank">${this.escapeHtml(bug.url)}</a>
            </div>
            ` : ''}

            ${Object.keys(metadata).length > 0 ? `
            <div class="mb-3">
                <h6 class="text-muted mb-1">Metadata</h6>
                <div class="border rounded p-3 bg-light">
                    <pre class="mb-0">${JSON.stringify(metadata, null, 2)}</pre>
                </div>
            </div>
            ` : ''}

            ${bug.resolution_summary ? `
            <div class="mb-3">
                <h6 class="text-muted mb-1">Resolution Summary</h6>
                <div class="border rounded p-3 bg-light">
                    <pre class="mb-0" style="white-space: pre-wrap;">${this.escapeHtml(bug.resolution_summary)}</pre>
                </div>
            </div>
            ` : ''}

            <div class="row">
                <div class="col-6">
                    <h6 class="text-muted mb-1">Created At</h6>
                    <p><small>${this.formatDate(bug.created_at)}</small></p>
                </div>
                <div class="col-6">
                    <h6 class="text-muted mb-1">Updated At</h6>
                    <p><small>${this.formatDate(bug.updated_at)}</small></p>
                </div>
            </div>
        `;
    }

    async showEditModal(id) {
        const modal = new bootstrap.Modal(document.getElementById('editBugModal'));

        try {
            const response = await fetch(`/api/admin-bug-reports---?action=get&id=${id}`);
            if (response.ok) {
                const data = await response.json();
                if (data.success) {
                    const bug = data.data;
                    document.getElementById('edit-bug-id').value = bug.id;
                    document.getElementById('edit-name').value = bug.name || '';
                    document.getElementById('edit-short-summary').value = bug.short_summary || '';
                    document.getElementById('edit-full-description').value = bug.full_description || '';
                    document.getElementById('edit-bug-status').value = bug.bug_status || 'unchecked';
                    document.getElementById('edit-resolution-summary').value = bug.resolution_summary || '';
                    document.getElementById('edit-url').value = bug.url || '';

                    modal.show();
                }
            }
        } catch (error) {
            log.error('Error loading bug for edit:', error);
            alert('Failed to load bug report');
        }
    }

    async saveBugReport() {
        const id = parseInt(document.getElementById('edit-bug-id').value);
        const name = document.getElementById('edit-name').value;
        const shortSummary = document.getElementById('edit-short-summary').value;
        const fullDescription = document.getElementById('edit-full-description').value;
        const bugStatus = document.getElementById('edit-bug-status').value;
        const resolutionSummary = document.getElementById('edit-resolution-summary').value;
        const url = document.getElementById('edit-url').value;

        if (!name) {
            alert('Name is required');
            return;
        }

        try {
            const response = await fetch('/api/admin-bug-reports---?action=update', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    id,
                    name,
                    short_summary: shortSummary || null,
                    full_description: fullDescription || null,
                    bug_status: bugStatus,
                    resolution_summary: resolutionSummary || null,
                    url: url || null
                })
            });

            if (response.ok) {
                const data = await response.json();
                if (data.success) {
                    const modal = bootstrap.Modal.getInstance(document.getElementById('editBugModal'));
                    modal.hide();
                    this.loadBugReports();
                    this.loadStats();
                    alert('Bug report updated successfully');
                } else {
                    alert('Failed to update bug report: ' + data.message);
                }
            } else {
                alert('Failed to update bug report');
            }
        } catch (error) {
            log.error('Error saving bug report:', error);
            alert('Error saving bug report');
        }
    }

    async deleteBugReport(id) {
        if (!confirm('Are you sure you want to delete this bug report?')) {
            return;
        }

        try {
            const response = await fetch('/api/admin-bug-reports---?action=delete', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({id})
            });

            if (response.ok) {
                const data = await response.json();
                if (data.success) {
                    this.loadBugReports();
                    this.loadStats();
                    alert('Bug report deleted successfully');
                } else {
                    alert('Failed to delete bug report: ' + data.message);
                }
            } else {
                alert('Failed to delete bug report');
            }
        } catch (error) {
            log.error('Error deleting bug report:', error);
            alert('Error deleting bug report');
        }
    }

    escapeHtml(text) {
        if (!text) return '';
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
}

// Initialize the app when DOM is loaded
document.addEventListener('DOMContentLoaded', () => {
    window.bugReportsApp = new AdminBugReports();
});
