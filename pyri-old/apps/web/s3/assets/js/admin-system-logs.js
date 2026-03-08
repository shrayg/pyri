class AdminSystemLogs {
    constructor() {
        this.refreshInterval = null;
        this.currentPeriod = '24h';
        this.init();
    }

    init() {
        this.loadUserProfile();
        this.bindEvents();
        this.loadDashboardData();
        this.startAutoRefresh();
    }

    bindEvents() {
        // Period filter change
        document.getElementById('periodFilter').addEventListener('change', (e) => {
            this.currentPeriod = e.target.value;
            this.loadDashboardData();
        });

        // Refresh button
        document.getElementById('refreshLogs').addEventListener('click', () => {
            this.loadDashboardData();
        });

        // Run all jobs button
        document.getElementById('runAllJobs').addEventListener('click', () => {
            this.runAllJobs();
        });

        // Modal events
        const logContextModal = document.getElementById('logContextModal');
        logContextModal.addEventListener('hidden.bs.modal', () => {
            document.getElementById('logContextContent').innerHTML = `
                <div class="d-flex justify-content-center py-4">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                </div>
            `;
        });
    }

    async loadUserProfile() {
        try {
            const response = await fetch('/api/_user-profile');
            if (response.ok) {
                const data = await response.json();
                if (data.success && data.data) {
                    this.updateUserProfileUI(data.data);
                }
            }
        } catch (error) {
            log.error('Error loading user profile:', error);
        }
    }

    updateUserProfileUI(profileData) {
        const userName = document.getElementById('userName');
        const userEmail = document.getElementById('userEmail');
        const profileCompleteness = document.getElementById('profileCompleteness');
        const userProfileImage = document.getElementById('userProfileImage');
        const userAvatarImage = document.getElementById('userAvatarImage');

        if (userName && profileData.name) {
            userName.textContent = profileData.name;
        }

        if (userEmail && profileData.email) {
            userEmail.textContent = profileData.email;
        }

        if (profileCompleteness) {
            const completeness = profileData.profile_completeness || 0;
            profileCompleteness.textContent = `Profile ${completeness}% complete`;
        }

        if (profileData.avatar_url) {
            if (userProfileImage) {
                userProfileImage.src = profileData.avatar_url;
            }
            if (userAvatarImage) {
                userAvatarImage.src = profileData.avatar_url;
            }
        }
    }

    async loadDashboardData() {
        try {
            const response = await fetch(`/api/admin-system-logs---?action=dashboard&period=${this.currentPeriod}`);
            if (response.ok) {
                const data = await response.json();
                if (data.success) {
                    this.updateErrorLogs(data.data.error_logs || []);
                    this.updatePerformanceStats(data.data.system_load || {}, data.data.response_times || {});
                    this.updateJobHealth(data.data.job_health || []);
                }
            } else {
                log.error('Failed to load dashboard data:', response.statusText);
            }
        } catch (error) {
            log.error('Error loading dashboard data:', error);
        }
    }

    updateErrorLogs(logs) {
        const container = document.getElementById('errorLogsContainer');
        
        if (logs.length === 0) {
            container.innerHTML = `
                <div class="text-center py-4">
                    <p class="text-muted">No errors found for the selected period.</p>
                </div>
            `;
            return;
        }

        const table = `
            <table class="table table-hover mb-0">
                <thead class="table-light">
                    <tr>
                        <th scope="col">Timestamp</th>
                        <th scope="col">Error Type</th>
                        <th scope="col">Affected Module</th>
                        <th scope="col">Severity</th>
                        <th scope="col" class="text-end">View</th>
                    </tr>
                </thead>
                <tbody>
                    ${logs.map(log => this.renderLogRow(log)).join('')}
                </tbody>
            </table>
        `;
        
        container.innerHTML = table;
    }

    renderLogRow(log) {
        const severityClass = this.getSeverityClass(log.severity);
        return `
            <tr>
                <td>${log.timestamp}</td>
                <td class="fw-medium">${log.error_type}</td>
                <td>${log.affected_module}</td>
                <td><span class="badge badge-light ${severityClass}">${this.capitalizeFirst(log.severity)}</span></td>
                <td class="text-end">
                    <button class="btn btn-sm btn-outline-secondary btn-pyri" 
                            onclick="adminSystemLogs.viewLogContext('${log.error_type}', ${log.line_number})" 
                            title="View">
                        <i class="ti ti-eye"></i>
                    </button>
                </td>
            </tr>
        `;
    }

    getSeverityClass(severity) {
        switch (severity.toLowerCase()) {
            case 'critical':
                return 'bg-red-light';
            case 'warning':
                return 'bg-orange-light';
            case 'info':
                return 'bg-blue-light';
            default:
                return 'bg-gray-light';
        }
    }

    capitalizeFirst(str) {
        return str.charAt(0).toUpperCase() + str.slice(1);
    }

    updatePerformanceStats(systemLoad, responseTimes) {
        // Update response times
        const responseContainer = document.getElementById('responseTimesContainer');
        responseContainer.innerHTML = `
            <div class="col">
                <p class="mb-1 fw-medium">Read API</p>
                <p class="mb-0">${responseTimes.read_api || '---'}</p>
            </div>
            <div class="col">
                <p class="mb-1 fw-medium">Search API</p>
                <p class="mb-0">${responseTimes.search_api || '---'}</p>
            </div>
            <div class="col">
                <p class="mb-1 fw-medium">AI API</p>
                <p class="mb-0">${responseTimes.ai_api || '---'}</p>
            </div>
            <div class="col">
                <p class="mb-1 fw-medium">Auth API</p>
                <p class="mb-0">${responseTimes.auth_api || '---'}</p>
            </div>
        `;

        // Update system load
        const loadContainer = document.getElementById('systemLoadContainer');
        loadContainer.innerHTML = `
            <div class="col">
                <p class="mb-1 fw-medium">CPU Utilization</p>
                <p class="mb-0">${systemLoad.cpu_utilization || 0}%</p>
            </div>
            <div class="col">
                <p class="mb-1 fw-medium">Memory Usage</p>
                <p class="mb-0">${systemLoad.memory_usage || 0}%</p>
            </div>
            <div class="col">
                <p class="mb-1 fw-medium">Database Load</p>
                <p class="mb-0">${systemLoad.database_load || 0}%</p>
            </div>
        `;
    }

    updateJobHealth(jobs) {
        const container = document.getElementById('jobHealthContainer');
        
        if (jobs.length === 0) {
            container.innerHTML = `
                <div class="text-center py-4">
                    <p class="text-muted">No jobs configured.</p>
                </div>
            `;
            return;
        }

        const jobsList = `
            <ul class="list-group list-group-flush">
                ${jobs.map(job => this.renderJobItem(job)).join('')}
            </ul>
        `;
        
        container.innerHTML = jobsList;
    }

    renderJobItem(job) {
        const statusClass = this.getStatusClass(job.status);
        const statusText = this.capitalizeFirst(job.status);
        const lastRun = job.last_run_at ? new Date(job.last_run_at).toLocaleString() : 'Never';
        
        const errorSection = job.status === 'failed' || job.status === 'partial' ? `
            <div class="mt-2 text-end text-${job.status === 'failed' ? 'red' : 'orange'}">
                ${job.error_message || 'Unknown error'}
            </div>
        ` : '';

        return `
            <li class="list-group-item py-4">
                <div class="row align-items-center${errorSection ? ' mb-3' : ''}">
                    <div class="col-md-5">
                        <h3 class="h6 fw-semibold mb-1">${job.script_name.replace('.php', '')}</h3>
                        <div class="small text-muted mb-2">${job.description || 'No description'}</div>
                    </div>
                    <div class="col-md-3 text-center">
                        <div class="small text-muted">Last Run</div>
                        <div class="fw-medium">${lastRun}</div>
                    </div>
                    <div class="col-md-2 text-center">
                        <span class="badge badge-light ${statusClass}">${statusText}</span>
                    </div>
                    <div class="col-md-2 text-end">
                        <button class="btn btn-sm btn-outline-primary btn-pyri" 
                                onclick="adminSystemLogs.runJob('${job.script_name}')"
                                title="Run Job">
                            <i class="ti ti-player-play"></i>
                        </button>
                    </div>
                </div>
                ${errorSection}
            </li>
        `;
    }

    getStatusClass(status) {
        switch (status.toLowerCase()) {
            case 'success':
                return 'bg-green-light';
            case 'failed':
                return 'bg-red-light';
            case 'partial':
                return 'bg-orange-light';
            case 'running':
                return 'bg-blue-light';
            default:
                return 'bg-gray-light';
        }
    }

    async viewLogContext(errorType, lineNumber) {
        const modal = new bootstrap.Modal(document.getElementById('logContextModal'));
        modal.show();

        try {
            // Determine log type from error type
            const logType = errorType.toLowerCase().includes('sql') ? 'sql' : 'api-error';
            
            const response = await fetch(`/api/admin-system-logs---?action=log_context&log_type=${logType}&line_number=${lineNumber}`);
            if (response.ok) {
                const data = await response.json();
                if (data.success) {
                    this.displayLogContext(data.data.context || []);
                } else {
                    this.displayLogContextError('Failed to load log context');
                }
            } else {
                this.displayLogContextError('Failed to load log context');
            }
        } catch (error) {
            log.error('Error loading log context:', error);
            this.displayLogContextError('Error loading log context');
        }
    }

    displayLogContext(context) {
        const container = document.getElementById('logContextContent');
        
        if (context.length === 0) {
            container.innerHTML = '<p class="text-muted">No context available.</p>';
            return;
        }

        const contextHtml = `
            <pre class="bg-light p-3 rounded" style="max-height: 400px; overflow-y: auto;">
${context.map(line => {
    const highlightClass = line.highlight ? ' bg-warning' : '';
    return `<span class="d-block${highlightClass}">${line.line_number}: ${this.escapeHtml(line.content)}</span>`;
}).join('')}
            </pre>
        `;
        
        container.innerHTML = contextHtml;
    }

    displayLogContextError(message) {
        const container = document.getElementById('logContextContent');
        container.innerHTML = `<p class="text-danger">${message}</p>`;
    }

    escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    async runJob(scriptName) {
        try {
            const response = await fetch('/api/admin-system-logs---', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    action: 'run_script',
                    script_name: scriptName
                })
            });

            if (response.ok) {
                const data = await response.json();
                if (data.success) {
                    // Refresh the job health data
                    this.loadDashboardData();
                    // Show success message
                    this.showAlert('Job started successfully', 'success');
                } else {
                    this.showAlert(data.error || 'Failed to start job', 'danger');
                }
            } else {
                this.showAlert('Failed to start job', 'danger');
            }
        } catch (error) {
            log.error('Error running job:', error);
            this.showAlert('Error starting job', 'danger');
        }
    }

    async runAllJobs() {
        try {
            const response = await fetch('/api/admin-system-logs---', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    action: 'run_all_scripts'
                })
            });

            if (response.ok) {
                const data = await response.json();
                if (data.success) {
                    // Refresh the job health data
                    this.loadDashboardData();
                    // Show success message
                    this.showAlert('All jobs started successfully', 'success');
                } else {
                    this.showAlert('Failed to start some jobs', 'warning');
                }
            } else {
                this.showAlert('Failed to start jobs', 'danger');
            }
        } catch (error) {
            log.error('Error running all jobs:', error);
            this.showAlert('Error starting jobs', 'danger');
        }
    }

    showAlert(message, type = 'info') {
        // Create alert element
        const alertDiv = document.createElement('div');
        alertDiv.className = `alert alert-${type} alert-dismissible fade show position-fixed`;
        alertDiv.style.cssText = 'top: 20px; right: 20px; z-index: 9999; min-width: 300px;';
        alertDiv.innerHTML = `
            ${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        `;

        // Add to body
        document.body.appendChild(alertDiv);

        // Auto-remove after 5 seconds
        setTimeout(() => {
            if (alertDiv.parentNode) {
                alertDiv.parentNode.removeChild(alertDiv);
            }
        }, 5000);
    }

    startAutoRefresh() {
        // Refresh every 30 seconds
        this.refreshInterval = setInterval(() => {
            this.loadDashboardData();
        }, 30000);
    }

    stopAutoRefresh() {
        if (this.refreshInterval) {
            clearInterval(this.refreshInterval);
            this.refreshInterval = null;
        }
    }
}

// Initialize when DOM is loaded
document.addEventListener('DOMContentLoaded', () => {
    window.adminSystemLogs = new AdminSystemLogs();
});

// Clean up on page unload
window.addEventListener('beforeunload', () => {
    if (window.adminSystemLogs) {
        window.adminSystemLogs.stopAutoRefresh();
    }
});