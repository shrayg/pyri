/**
 * Admin Queue Metrics Dashboard
 *
 * Displays queue performance metrics, job statistics, and circuit breaker status
 */

class AdminQueueMetrics {
    constructor() {
        this.refreshInterval = null;
        this.currentPeriod = '24h';
        this.adminQueueMetricsApi = new PyriAPIClient.AdminQueueMetricsApi(PyriAPIClient.ApiClient.instance);
        this.init();
    }

    init() {
        this.bindEvents();
        this.loadDashboardData();
        this.startAutoRefresh();
    }

    bindEvents() {
        // Refresh button
        document.getElementById('refreshBtn').addEventListener('click', () => {
            this.loadDashboardData();
        });

        // Period selector
        document.getElementById('periodSelector').addEventListener('change', (e) => {
            this.currentPeriod = e.target.value;
            this.loadDashboardData();
        });
    }

    async loadDashboardData() {
        try {
            // Show loading state
            this.showLoadingState();

            // Fetch dashboard data using OpenAPI client
            const result = await this.adminQueueMetricsApi.adminQueueMetricsGet({
                action: 'dashboard',
                period: this.currentPeriod
            });

            if (!result.success) {
                throw new Error(result.error || 'Failed to load dashboard data');
            }

            const data = result.data;

            // Update overview metrics
            this.updateOverviewMetrics(data.overview);

            // Update circuit breaker status
            this.updateCircuitBreakerStatus(data.circuit_breaker_status);

            // Update jobs by type table
            this.updateJobsByTypeTable(data.by_job_type);

            // Update recent failures table
            this.updateRecentFailuresTable(data.recent_failures);

        } catch (error) {
            log.error('Error loading dashboard data:', error);
            this.showErrorState(error.message || 'Failed to load dashboard data');
        }
    }

    showLoadingState() {
        // Overview metrics
        document.getElementById('metricTotalJobs').textContent = '-';
        document.getElementById('metricSuccessRate').textContent = '-';
        document.getElementById('metricAvgProcessing').textContent = '-';
        document.getElementById('metricFailedJobs').textContent = '-';
    }

    showErrorState(message) {
        // Show error in tables
        const errorHtml = `
            <tr>
                <td colspan="6" class="text-center py-4 text-danger">
                    <i class="ti ti-alert-circle fs-1"></i>
                    <p class="mb-0 mt-2">${message}</p>
                </td>
            </tr>
        `;

        document.getElementById('jobsByTypeTable').innerHTML = errorHtml;
        document.getElementById('recentFailuresTable').innerHTML = errorHtml.replace('colspan="6"', 'colspan="5"');
    }

    updateOverviewMetrics(overview) {
        // Total jobs
        const totalJobs = overview.total_queued || 0;
        document.getElementById('metricTotalJobs').textContent = totalJobs.toLocaleString();

        // Success rate
        const successRate = overview.success_rate || 0;
        document.getElementById('metricSuccessRate').textContent = `${successRate.toFixed(1)}%`;

        // Average processing time
        const avgProcessing = overview.avg_processing_time_ms || 0;
        const avgProcessingDisplay = avgProcessing >= 1000
            ? `${(avgProcessing / 1000).toFixed(1)}s`
            : `${avgProcessing}ms`;
        document.getElementById('metricAvgProcessing').textContent = avgProcessingDisplay;

        // Failed jobs
        const failedJobs = overview.total_failed || 0;
        document.getElementById('metricFailedJobs').textContent = failedJobs.toLocaleString();
    }

    updateCircuitBreakerStatus(circuitBreakerStatus) {
        if (!circuitBreakerStatus || circuitBreakerStatus.length === 0) {
            document.getElementById('circuitBreakerContent').innerHTML = `
                <div class="text-center py-4 text-muted">
                    <i class="ti ti-inbox fs-1"></i>
                    <p class="mb-0">No circuit breaker data available</p>
                </div>
            `;
            return;
        }

        const status = circuitBreakerStatus[0];
        const state = status.state || 'unknown';

        // Update badge
        const badge = document.getElementById('circuitBreakerBadge');
        badge.className = 'badge';

        switch (state) {
            case 'closed':
                badge.classList.add('bg-success');
                badge.textContent = 'Closed (Normal)';
                break;
            case 'open':
                badge.classList.add('bg-danger');
                badge.textContent = 'Open (Service Down)';
                break;
            case 'half_open':
                badge.classList.add('bg-warning');
                badge.textContent = 'Half-Open (Testing)';
                break;
            default:
                badge.classList.add('bg-secondary');
                badge.textContent = 'Unknown';
        }

        // Update content
        const lastFailure = status.last_failure_time ? new Date(status.last_failure_time).toLocaleString() : 'Never';
        const lastSuccess = status.last_success_time ? new Date(status.last_success_time).toLocaleString() : 'Never';

        document.getElementById('circuitBreakerContent').innerHTML = `
            <div class="row">
                <div class="col-md-6">
                    <p class="mb-2"><strong>Service:</strong> ${status.service_name}</p>
                    <p class="mb-2"><strong>State:</strong> ${state}</p>
                    <p class="mb-0"><strong>Failure Count:</strong> ${status.failure_count || 0}</p>
                </div>
                <div class="col-md-6">
                    <p class="mb-2"><strong>Last Failure:</strong> ${lastFailure}</p>
                    <p class="mb-0"><strong>Last Success:</strong> ${lastSuccess}</p>
                </div>
            </div>
        `;
    }

    updateJobsByTypeTable(jobsByType) {
        const tbody = document.getElementById('jobsByTypeTable');

        if (!jobsByType || jobsByType.length === 0) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="6" class="text-center py-4 text-muted">
                        <i class="ti ti-inbox fs-1"></i>
                        <p class="mb-0">No job data available for selected period</p>
                    </td>
                </tr>
            `;
            return;
        }

        tbody.innerHTML = jobsByType.map(job => {
            // Calculate totals and success rate from backend fields
            const completed = parseInt(job.jobs_completed) || 0;
            const failed = parseInt(job.jobs_failed) || 0;
            const totalJobs = completed + failed;
            const successRate = totalJobs > 0 ? (completed / totalJobs * 100) : 0;
            const avgProcessing = parseFloat(job.avg_processing_time_ms) || 0;

            const avgProcessingDisplay = avgProcessing >= 1000
                ? `${(avgProcessing / 1000).toFixed(1)}s`
                : `${Math.round(avgProcessing)}ms`;

            // Format job type for display
            const jobTypeDisplay = this.formatJobType(job.job_type);

            return `
                <tr>
                    <td>${jobTypeDisplay}</td>
                    <td class="text-end">${totalJobs.toLocaleString()}</td>
                    <td class="text-end">${completed.toLocaleString()}</td>
                    <td class="text-end">${failed.toLocaleString()}</td>
                    <td class="text-end">
                        <span class="badge ${successRate >= 95 ? 'bg-success' : successRate >= 80 ? 'bg-warning' : 'bg-danger'}">
                            ${successRate.toFixed(1)}%
                        </span>
                    </td>
                    <td class="text-end">${avgProcessingDisplay}</td>
                </tr>
            `;
        }).join('');
    }

    updateRecentFailuresTable(recentFailures) {
        const tbody = document.getElementById('recentFailuresTable');

        if (!recentFailures || recentFailures.length === 0) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="5" class="text-center py-4 text-muted">
                        <i class="ti ti-check-circle fs-1 text-success"></i>
                        <p class="mb-0">No recent failures!</p>
                    </td>
                </tr>
            `;
            return;
        }

        tbody.innerHTML = recentFailures.map(failure => {
            const jobId = failure.job_id || 'N/A';
            const jobType = this.formatJobType(failure.job_type);
            const priority = failure.priority || 'normal';
            const errorMessage = failure.error_message ? this.truncateText(failure.error_message, 60) : 'Unknown error';
            const createdAt = failure.created_at ? new Date(failure.created_at).toLocaleString() : 'Unknown';

            // Priority badge
            const priorityBadge = this.getPriorityBadge(priority);

            return `
                <tr>
                    <td><code>${jobId}</code></td>
                    <td>${jobType}</td>
                    <td>${priorityBadge}</td>
                    <td><small>${errorMessage}</small></td>
                    <td><small>${createdAt}</small></td>
                </tr>
            `;
        }).join('');
    }

    formatJobType(jobType) {
        if (!jobType) return 'Unknown';

        // Convert snake_case to Title Case
        return jobType
            .split('_')
            .map(word => word.charAt(0).toUpperCase() + word.slice(1))
            .join(' ');
    }

    getPriorityBadge(priority) {
        const badges = {
            'critical': '<span class="badge bg-danger">Critical</span>',
            'high': '<span class="badge bg-warning">High</span>',
            'normal': '<span class="badge bg-info">Normal</span>',
            'low': '<span class="badge bg-secondary">Low</span>'
        };
        return badges[priority] || badges['normal'];
    }

    truncateText(text, maxLength) {
        if (text.length <= maxLength) return text;
        return text.substring(0, maxLength) + '...';
    }

    startAutoRefresh() {
        // Auto-refresh every 30 seconds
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

// Initialize when DOM is ready
document.addEventListener('DOMContentLoaded', () => {
    new AdminQueueMetrics();
});
