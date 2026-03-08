/**
 * Study Plan - Renders hierarchical study plan with progress tracking
 */
(function() {
    const PLAN_ID = 'comp-cogsci-2026';
    let planItems = [];

    async function loadPlan() {
        try {
            const token = localStorage.getItem('auth_token');
            const response = await fetch(`/api/study-plan---?action=get_plan&plan_id=${PLAN_ID}`, {
                headers: {
                    'Authorization': `Bearer ${token}`,
                    'User-Agent': 'Puppeteer'
                }
            });
            const data = await response.json();

            document.getElementById('loading-indicator').classList.add('d-none');

            if (data.success && data.data.items.length > 0) {
                planItems = data.data.items;
                renderPlan();
                updateProgressSummary();
                document.getElementById('plan-tree').classList.remove('d-none');
                document.getElementById('plan-subtitle').textContent =
                    `${planItems.length} items · ${PLAN_ID}`;
            } else {
                document.getElementById('empty-state').classList.remove('d-none');
            }
        } catch (err) {
            console.error('Failed to load study plan:', err);
            document.getElementById('loading-indicator').innerHTML =
                '<p class="text-danger">Failed to load study plan</p>';
        }
    }

    function renderPlan() {
        const container = document.getElementById('plan-tree');
        container.innerHTML = '';

        // Separate phases (parent_id = null) from items
        const phases = planItems.filter(item => !item.parent_id);

        phases.forEach(phase => {
            const children = planItems.filter(item => item.parent_id === phase.id)
                .sort((a, b) => a.sort_order - b.sort_order);

            const phaseEl = createPhaseElement(phase, children);
            container.appendChild(phaseEl);
        });

        // Render orphan items (no parent) that aren't phases (content_type !== 'concept')
        const orphans = planItems.filter(item => !item.parent_id && item.content_type !== 'concept');
        orphans.forEach(item => {
            const itemEl = createItemElement(item);
            container.appendChild(itemEl);
        });
    }

    function createPhaseElement(phase, children) {
        const phaseDiv = document.createElement('div');
        phaseDiv.className = 'study-phase mb-4';

        // Phase progress
        const completedCount = children.filter(c => c.status === 'completed').length;
        const totalCount = children.length;
        const progressPct = totalCount > 0 ? Math.round((completedCount / totalCount) * 100) : 0;

        phaseDiv.innerHTML = `
            <div class="phase-header card shadow-sm mb-2">
                <div class="card-body py-3">
                    <div class="d-flex align-items-center justify-content-between">
                        <div class="d-flex align-items-center gap-3">
                            <button class="btn btn-sm btn-link p-0 phase-toggle" data-phase-id="${phase.id}">
                                <i class="ti ti-chevron-down fs-5"></i>
                            </button>
                            <div>
                                <h5 class="mb-0 fw-bold">${escapeHtml(phase.title)}</h5>
                                ${phase.description ? `<small class="text-muted">${escapeHtml(phase.description)}</small>` : ''}
                            </div>
                        </div>
                        <div class="d-flex align-items-center gap-3">
                            <span class="badge ${getStatusBadgeClass(phase.status)}">${formatStatus(phase.status)}</span>
                            <div class="phase-progress" style="width: 120px;">
                                <div class="progress" style="height: 6px;">
                                    <div class="progress-bar" role="progressbar" style="width: ${progressPct}%"></div>
                                </div>
                                <small class="text-muted">${completedCount}/${totalCount}</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="phase-items ms-4" id="phase-items-${phase.id}">
                ${children.map(item => createItemHTML(item)).join('')}
            </div>
        `;

        // Toggle handler
        const toggleBtn = phaseDiv.querySelector('.phase-toggle');
        const itemsDiv = phaseDiv.querySelector('.phase-items');
        toggleBtn.addEventListener('click', () => {
            itemsDiv.classList.toggle('collapsed');
            const icon = toggleBtn.querySelector('i');
            icon.className = itemsDiv.classList.contains('collapsed')
                ? 'ti ti-chevron-right fs-5'
                : 'ti ti-chevron-down fs-5';
        });

        // Item click handlers
        phaseDiv.querySelectorAll('.study-item').forEach(itemEl => {
            setupItemHandlers(itemEl);
        });

        return phaseDiv;
    }

    function createItemHTML(item) {
        const hasBookRef = item.content_ref && item.content_ref.book_id;
        const timeEstimate = item.estimated_time_minutes
            ? `<span class="text-muted small"><i class="ti ti-clock me-1"></i>${formatTime(item.estimated_time_minutes)}</span>`
            : '';
        const priorityIcon = getPriorityIcon(item.priority);
        const contentIcon = getContentTypeIcon(item.content_type);

        return `
            <div class="study-item card mb-2 ${item.status === 'completed' ? 'item-completed' : ''} ${item.status === 'in_progress' ? 'item-active' : ''}"
                 data-item-id="${item.id}" data-book-id="${hasBookRef ? item.content_ref.book_id : ''}">
                <div class="card-body py-2 px-3">
                    <div class="d-flex align-items-center justify-content-between">
                        <div class="d-flex align-items-center gap-2 flex-grow-1">
                            <button class="btn btn-sm p-0 status-toggle" data-item-id="${item.id}" title="Toggle status">
                                ${getStatusIcon(item.status)}
                            </button>
                            <i class="${contentIcon} text-muted"></i>
                            <div class="flex-grow-1">
                                <span class="item-title ${item.status === 'completed' ? 'text-decoration-line-through text-muted' : ''}">${escapeHtml(item.title)}</span>
                                ${item.description ? `<br><small class="text-muted">${escapeHtml(item.description.substring(0, 100))}</small>` : ''}
                            </div>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            ${timeEstimate}
                            ${priorityIcon}
                            <span class="badge ${getStatusBadgeClass(item.status)} badge-sm">${formatStatus(item.status)}</span>
                            ${hasBookRef ? `<a href="/reading-interface?book_id=${item.content_ref.book_id}" class="btn btn-sm btn-outline-primary py-0 px-2" title="Open in reader"><i class="ti ti-book"></i></a>` : ''}
                        </div>
                    </div>
                </div>
            </div>
        `;
    }

    function createItemElement(item) {
        const div = document.createElement('div');
        div.innerHTML = createItemHTML(item);
        const el = div.firstElementChild;
        setupItemHandlers(el);
        return el;
    }

    function setupItemHandlers(itemEl) {
        // Status toggle
        const statusBtn = itemEl.querySelector('.status-toggle');
        if (statusBtn) {
            statusBtn.addEventListener('click', async (e) => {
                e.stopPropagation();
                const itemId = parseInt(statusBtn.dataset.itemId);
                await cycleStatus(itemId);
            });
        }

        // Click to navigate (if has book_id)
        const bookId = itemEl.dataset.bookId;
        if (bookId) {
            itemEl.style.cursor = 'pointer';
            itemEl.addEventListener('click', (e) => {
                if (!e.target.closest('.status-toggle') && !e.target.closest('a')) {
                    window.location.href = `/reading-interface?book_id=${bookId}`;
                }
            });
        }
    }

    async function cycleStatus(itemId) {
        const item = planItems.find(i => i.id === itemId);
        if (!item) return;

        const statusOrder = ['not_started', 'in_progress', 'completed', 'skipped'];
        const currentIndex = statusOrder.indexOf(item.status);
        const newStatus = statusOrder[(currentIndex + 1) % statusOrder.length];

        try {
            const token = localStorage.getItem('auth_token');
            const response = await fetch('/api/study-plan---?action=update_item', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Authorization': `Bearer ${token}`,
                    'User-Agent': 'Puppeteer'
                },
                body: JSON.stringify({ id: itemId, status: newStatus })
            });
            const data = await response.json();
            if (data.success) {
                item.status = newStatus;
                renderPlan();
                updateProgressSummary();
            }
        } catch (err) {
            console.error('Failed to update status:', err);
        }
    }

    function updateProgressSummary() {
        const items = planItems.filter(i => i.content_type !== 'concept'); // Exclude phases
        const completed = items.filter(i => i.status === 'completed').length;
        const inProgress = items.filter(i => i.status === 'in_progress').length;
        const total = items.length;
        const pct = total > 0 ? Math.round((completed / total) * 100) : 0;

        const totalMinutes = items.reduce((sum, i) => sum + (i.estimated_time_minutes || 0), 0);
        const completedMinutes = items.filter(i => i.status === 'completed')
            .reduce((sum, i) => sum + (i.estimated_time_minutes || 0), 0);

        document.getElementById('progress-summary').innerHTML = `
            <div class="d-flex align-items-center gap-3">
                <div class="text-end">
                    <div class="fw-bold fs-4">${pct}%</div>
                    <small class="text-muted">${completed}/${total} items</small>
                </div>
                <div style="width: 60px; height: 60px;" class="position-relative">
                    <svg viewBox="0 0 36 36" class="circular-progress">
                        <path class="circle-bg" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"
                              fill="none" stroke="#e9ecef" stroke-width="3"/>
                        <path class="circle-fg" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"
                              fill="none" stroke="#0d6efd" stroke-width="3" stroke-dasharray="${pct}, 100"/>
                    </svg>
                </div>
                ${totalMinutes > 0 ? `<div class="text-muted small"><i class="ti ti-clock"></i> ${formatTime(completedMinutes)}/${formatTime(totalMinutes)}</div>` : ''}
            </div>
        `;
    }

    // Helper functions
    function getStatusIcon(status) {
        switch (status) {
            case 'completed': return '<i class="bi bi-check-circle-fill text-success fs-5"></i>';
            case 'in_progress': return '<i class="bi bi-play-circle-fill text-primary fs-5"></i>';
            case 'skipped': return '<i class="bi bi-skip-forward-circle text-muted fs-5"></i>';
            default: return '<i class="bi bi-circle text-muted fs-5"></i>';
        }
    }

    function getStatusBadgeClass(status) {
        switch (status) {
            case 'completed': return 'bg-success-subtle text-success';
            case 'in_progress': return 'bg-primary-subtle text-primary';
            case 'skipped': return 'bg-secondary-subtle text-secondary';
            default: return 'bg-light text-muted';
        }
    }

    function formatStatus(status) {
        return status.replace('_', ' ').replace(/\b\w/g, c => c.toUpperCase());
    }

    function getContentTypeIcon(type) {
        switch (type) {
            case 'book_chapter': return 'ti ti-book';
            case 'paper': return 'ti ti-file-text';
            case 'lecture': return 'ti ti-device-tv';
            case 'podcast': return 'ti ti-headphones';
            case 'concept': return 'ti ti-bulb';
            default: return 'ti ti-file';
        }
    }

    function getPriorityIcon(priority) {
        switch (priority) {
            case 'critical': return '<span class="badge bg-danger-subtle text-danger badge-sm">Critical</span>';
            case 'high': return '<span class="badge bg-warning-subtle text-warning badge-sm">High</span>';
            default: return '';
        }
    }

    function formatTime(minutes) {
        if (!minutes) return '';
        const hours = Math.floor(minutes / 60);
        const mins = minutes % 60;
        if (hours > 0) return `${hours}h ${mins > 0 ? mins + 'm' : ''}`;
        return `${mins}m`;
    }

    function escapeHtml(text) {
        if (!text) return '';
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    // Initialize on DOMContentLoaded
    document.addEventListener('DOMContentLoaded', loadPlan);
})();
