# Queue Metrics Monitoring (Phase 3)

## Overview
Comprehensive monitoring and visibility system for the background job queue worker. Provides real-time metrics collection, historical trend analysis, circuit breaker monitoring, and an admin dashboard for observing queue health.

## Related Features
This feature builds on:
- **Phase 1**: Retry Mechanism Improvements (tiered retry limits, exponential backoff, error classification)
- **Phase 2**: Circuit Breaker Protection (prevents cascading failures when microservice is down)

## Requirements

### Database Schema
Create tables for metrics collection and analysis:

1. **`queue_metrics_hourly`** - Hourly aggregated metrics
   - Group by: metric_hour, job_type, priority
   - Metrics: jobs queued/completed/failed/retried/buried/circuit_blocked
   - Performance: avg/max/min processing time, avg retry count
   - Error breakdown: retryable, non_retryable, circuit_breaker counts

2. **`queue_metrics_daily`** - Daily aggregated metrics
   - Same structure as hourly but grouped by date
   - Includes calculated success_rate field
   - For historical trend analysis

3. **`queue_job_events`** - Individual job lifecycle events
   - Track each job state transition (queued, processing, completed, failed, retried, buried, circuit_blocked)
   - Store job_id, job_type, priority, event_type
   - Capture retry_count, processing_time_ms, error details
   - Link to circuit breaker state at time of event

4. **`circuit_breaker_events`** - Circuit breaker state transitions
   - Track state changes (closed→open→half_open→closed)
   - Store service_name, previous_state, new_state, failure_count, reason
   - Timestamp all transitions for historical analysis

### Backend Components

1. **QueueMetrics Component** (`components/QueueMetrics.php`)
   - `recordJobEvent()` - Record job lifecycle events
   - `recordCircuitBreakerEvent()` - Record circuit state transitions
   - `getDashboardSummary()` - Get comprehensive dashboard data
   - `aggregateDailyMetrics()` - Daily rollup (via cron)
   - `cleanupOldMetrics()` - Data retention management

2. **Circuit Breaker Integration**
   - Modify `CircuitBreaker.php` to accept QueueMetrics instance
   - Record events on all state transitions (closed, open, half_open)
   - Track failure counts and reasons for state changes

3. **Queue Worker Integration**
   - Update `embedding-queue-worker.php` to collect metrics
   - Record events at all job lifecycle points:
     - Job completed (with processing time)
     - Job failed (with error classification)
     - Job buried (max retries exceeded)
     - Job retried (with retry count)
     - Circuit blocked (circuit breaker open)

4. **API Endpoint** (`/api/admin-queue-metrics---`)
   - Action: `dashboard` - Comprehensive summary (default)
   - Action: `job_history` - Detailed event history with filtering
   - Action: `circuit_status` - Circuit breaker status
   - Action: `performance_trends` - Hourly performance trends
   - Support period parameter: 1h, 6h, 24h, 7d, 30d

### Frontend Dashboard

Create admin dashboard at `/admin-queue-metrics` with:

1. **Overview Metrics Cards**
   - Total Jobs (with icon)
   - Success Rate % (color-coded badge)
   - Average Processing Time (ms or seconds)
   - Failed Jobs Count (with alert icon)

2. **Circuit Breaker Status Section**
   - Service name
   - Current state (Closed/Open/Half-Open) with color-coded badge
   - Failure count
   - Last failure/success timestamps
   - Visual indicators for health status

3. **Jobs by Type Table**
   - Job type (formatted for display)
   - Total jobs processed
   - Completed count
   - Failed count
   - Success rate % (color-coded: green ≥95%, yellow ≥80%, red <80%)
   - Average processing time

4. **Recent Failures Table**
   - Job ID (monospace)
   - Job type
   - Priority (color-coded badge)
   - Error message (truncated to 60 chars)
   - Timestamp (formatted)
   - Show "No recent failures!" success state when empty

5. **Interactive Controls**
   - Period selector dropdown (1h, 6h, 24h, 7d, 30d)
   - Manual refresh button
   - Auto-refresh every 30 seconds
   - Loading states for all data sections
   - Empty states with appropriate icons

### Design Requirements
- Follow existing admin pages pattern (Bootstrap 5 + Tabler Icons)
- Use shared sidebar navigation (`partials/admin-navigation.html`)
- Add "Queue Metrics" link to admin section of sidebar
- Use database icon (ti-database) for navigation
- Consistent styling with other admin dashboards
- Responsive design for mobile and desktop

### API Requirements
- Create OpenAPI annotations in separate file (`openapi/admin-queue-metrics---.php`)
- Document all actions, parameters, and responses
- Use bearerAuth security scheme
- Tag as "Admin Queue Metrics"
- Return proper error responses (400, 401, 500)

### Performance Considerations
- Use proper database indexes on all metric tables
- Unique index on (metric_hour, job_type, priority) for hourly metrics
- Compound indexes for common query patterns
- Limit event history queries (max 1000 records)
- Keep metrics collection lightweight (1-2ms overhead per job)

### Maintenance Tasks
Implement cron jobs for:
1. **Daily Aggregation** - Run at 1:00 AM daily
   - Aggregate previous day's hourly metrics into daily summary
2. **Cleanup Old Metrics** - Run monthly on 1st at 2:00 AM
   - Remove hourly metrics older than 90 days
   - Keep daily metrics indefinitely for historical analysis

### Testing Requirements
- Verify all database tables created with proper indexes
- Test all API endpoints (dashboard, job_history, circuit_status, performance_trends)
- Test frontend loads without JavaScript errors
- Test empty states display correctly (no data)
- Test circuit breaker status shows "Closed (Normal)"
- Test period selector changes data
- Test auto-refresh functionality
- Verify metrics collection in queue worker
