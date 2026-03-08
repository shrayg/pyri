<?php
/**
 * Queue Metrics Component
 *
 * Handles metrics collection, aggregation, and retrieval for the queue system.
 * Tracks job performance, retry statistics, circuit breaker events, and error classifications.
 *
 * Usage:
 *   $metrics = new QueueMetrics($pdo);
 *
 *   // Record job event
 *   $metrics->recordJobEvent($jobId, 'microservice_embedding', 'critical', 'queued');
 *
 *   // Record job completion
 *   $metrics->recordJobEvent($jobId, 'microservice_embedding', 'critical', 'completed', [
 *       'processing_time_ms' => 1500,
 *       'retry_count' => 2
 *   ]);
 *
 *   // Get dashboard summary
 *   $summary = $metrics->getDashboardSummary('24h');
 */

require_once __DIR__ . '/../config/config.inc.php';
require_once __DIR__ . '/../api/shared/logging.inc.php';
require_once __DIR__ . '/../api/shared/retry_helpers.php';

class QueueMetrics
{
    private $pdo;

    /**
     * Constructor
     *
     * @param PDO $pdo Database connection
     */
    public function __construct($pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Record a job event
     *
     * @param int $jobId Job queue ID
     * @param string $jobType Type of job
     * @param string $priority Job priority
     * @param string $eventType Event type (queued, processing, completed, failed, retried, buried, circuit_blocked)
     * @param array $metadata Additional metadata (processing_time_ms, retry_count, error_classification, etc.)
     * @return bool Success status
     */
    public function recordJobEvent($jobId, $jobType, $priority, $eventType, $metadata = [])
    {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO queue_job_events (
                    job_id, job_type, priority, event_type,
                    retry_count, max_retries, processing_time_ms,
                    error_classification, error_message,
                    circuit_breaker_state, payload_size_bytes
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $jobId,
                $jobType,
                $priority,
                $eventType,
                $metadata['retry_count'] ?? 0,
                $metadata['max_retries'] ?? null,
                $metadata['processing_time_ms'] ?? null,
                $metadata['error_classification'] ?? null,
                $metadata['error_message'] ?? null,
                $metadata['circuit_breaker_state'] ?? null,
                $metadata['payload_size_bytes'] ?? null
            ]);

            // Update hourly aggregates asynchronously (in background)
            $this->updateHourlyMetrics($jobType, $priority, $eventType, $metadata);

            return true;
        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Failed to record job event: " . $e->getMessage(), 'metrics');
            return false;
        }
    }

    /**
     * Update hourly metrics aggregation
     *
     * @param string $jobType Job type
     * @param string $priority Job priority
     * @param string $eventType Event type
     * @param array $metadata Event metadata
     */
    private function updateHourlyMetrics($jobType, $priority, $eventType, $metadata)
    {
        try {
            $metricHour = date('Y-m-d H:00:00');

            // Determine which columns to INSERT and UPDATE based on event type
            // Strategy: Include updatable columns in INSERT with initial values,
            // then use ON DUPLICATE KEY UPDATE with VALUES() to get INSERT values
            $insertColumns = ['metric_hour', 'job_type', 'priority'];
            $insertValues = [$metricHour, $jobType, $priority];
            $updates = [];

            switch ($eventType) {
                case 'queued':
                    $insertColumns[] = 'jobs_queued';
                    $insertValues[] = 1;
                    $updates[] = 'jobs_queued = jobs_queued + 1';
                    break;

                case 'completed':
                    // Include jobs_completed in INSERT with value 1
                    $insertColumns[] = 'jobs_completed';
                    $insertValues[] = 1;

                    if (isset($metadata['processing_time_ms'])) {
                        // Include processing time metrics in INSERT with initial values
                        $insertColumns[] = 'avg_processing_time_ms';
                        $insertColumns[] = 'max_processing_time_ms';
                        $insertColumns[] = 'min_processing_time_ms';
                        $insertValues[] = $metadata['processing_time_ms'];
                        $insertValues[] = $metadata['processing_time_ms'];
                        $insertValues[] = $metadata['processing_time_ms'];

                        // Calculate rolling average using VALUES() to get INSERT values
                        // Formula: new_avg = (old_avg * old_count + new_value) / (old_count + 1)
                        $updates[] = 'avg_processing_time_ms = (
                            (avg_processing_time_ms * jobs_completed) + VALUES(avg_processing_time_ms)
                        ) / (jobs_completed + 1)';
                        $updates[] = 'max_processing_time_ms = GREATEST(max_processing_time_ms, VALUES(max_processing_time_ms))';
                        $updates[] = 'min_processing_time_ms = LEAST(min_processing_time_ms, VALUES(min_processing_time_ms))';
                    }
                    // Increment count AFTER calculating average (order matters)
                    $updates[] = 'jobs_completed = jobs_completed + 1';
                    break;

                case 'failed':
                    $insertColumns[] = 'jobs_failed';
                    $insertValues[] = 1;
                    $updates[] = 'jobs_failed = jobs_failed + 1';

                    if (isset($metadata['error_classification'])) {
                        $errorClass = $metadata['error_classification'];
                        switch ($errorClass) {
                            case 'retryable':
                                $insertColumns[] = 'error_retryable';
                                $insertValues[] = 1;
                                $updates[] = 'error_retryable = error_retryable + 1';
                                break;
                            case 'non_retryable':
                                $insertColumns[] = 'error_non_retryable';
                                $insertValues[] = 1;
                                $updates[] = 'error_non_retryable = error_non_retryable + 1';
                                break;
                            case 'circuit_breaker':
                                $insertColumns[] = 'error_circuit_breaker';
                                $insertValues[] = 1;
                                $updates[] = 'error_circuit_breaker = error_circuit_breaker + 1';
                                break;
                        }
                    }
                    break;

                case 'retried':
                    // Include retry metrics in INSERT
                    $insertColumns[] = 'jobs_retried';
                    $insertColumns[] = 'total_retry_attempts';
                    $insertColumns[] = 'avg_retry_count';
                    $retryCount = $metadata['retry_count'] ?? 1;
                    $insertValues[] = 1;
                    $insertValues[] = 1;
                    $insertValues[] = $retryCount;

                    // Calculate rolling average using VALUES()
                    $updates[] = 'total_retry_attempts = total_retry_attempts + 1';
                    $updates[] = 'avg_retry_count = (
                        (avg_retry_count * jobs_retried) + VALUES(avg_retry_count)
                    ) / (jobs_retried + 1)';
                    $updates[] = 'jobs_retried = jobs_retried + 1';
                    break;

                case 'buried':
                    $insertColumns[] = 'jobs_buried';
                    $insertValues[] = 1;
                    $updates[] = 'jobs_buried = jobs_buried + 1';
                    break;

                case 'circuit_blocked':
                    $insertColumns[] = 'jobs_circuit_blocked';
                    $insertValues[] = 1;
                    $updates[] = 'jobs_circuit_blocked = jobs_circuit_blocked + 1';
                    break;
            }

            if (empty($updates)) {
                return;
            }

            // Build dynamic INSERT statement with all necessary columns
            $placeholders = implode(', ', array_fill(0, count($insertColumns), '?'));
            $sql = "
                INSERT INTO queue_metrics_hourly (" . implode(', ', $insertColumns) . ")
                VALUES ($placeholders)
                ON DUPLICATE KEY UPDATE " . implode(', ', $updates);

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($insertValues);
        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Failed to update hourly metrics: " . $e->getMessage(), 'metrics');
        }
    }

    /**
     * Record circuit breaker state change
     *
     * @param string $serviceName Service name
     * @param string $previousState Previous state (or null for initial)
     * @param string $newState New state
     * @param int $failureCount Failure count at transition
     * @param string $reason Reason for state change
     * @return bool Success status
     */
    public function recordCircuitBreakerEvent($serviceName, $previousState, $newState, $failureCount, $reason)
    {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO circuit_breaker_events (
                    service_name, previous_state, new_state,
                    failure_count, reason
                ) VALUES (?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $serviceName,
                $previousState,
                $newState,
                $failureCount,
                $reason
            ]);

            return true;
        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Failed to record circuit breaker event: " . $e->getMessage(), 'metrics');
            return false;
        }
    }

    /**
     * Get dashboard summary for a time period
     *
     * @param string $period Time period ('1h', '24h', '7d', '30d')
     * @return array Dashboard summary data
     */
    public function getDashboardSummary($period = '24h')
    {
        $cutoffTime = $this->getCutoffTime($period);

        return [
            'overview' => $this->getOverviewMetrics($cutoffTime),
            'by_job_type' => $this->getMetricsByJobType($cutoffTime),
            'by_priority' => $this->getMetricsByPriority($cutoffTime),
            'error_distribution' => $this->getErrorDistribution($cutoffTime),
            'circuit_breaker_status' => $this->getCircuitBreakerStatus(),
            'recent_failures' => $this->getRecentFailures($cutoffTime, 10),
            'performance_trends' => $this->getPerformanceTrends($cutoffTime)
        ];
    }

    /**
     * Get overview metrics (totals across all job types)
     *
     * @param string $cutoffTime Cutoff time for filtering
     * @return array Overview metrics
     */
    private function getOverviewMetrics($cutoffTime)
    {
        $stmt = $this->pdo->prepare("
            SELECT
                SUM(jobs_queued) as total_queued,
                SUM(jobs_completed) as total_completed,
                SUM(jobs_failed) as total_failed,
                SUM(jobs_retried) as total_retried,
                SUM(jobs_buried) as total_buried,
                SUM(jobs_circuit_blocked) as total_circuit_blocked,
                SUM(total_retry_attempts) as total_retry_attempts,
                AVG(avg_retry_count) as avg_retry_count,
                AVG(avg_processing_time_ms) as avg_processing_time_ms,
                SUM(error_retryable) as error_retryable,
                SUM(error_non_retryable) as error_non_retryable,
                SUM(error_circuit_breaker) as error_circuit_breaker
            FROM queue_metrics_hourly
            WHERE metric_hour >= ?
        ");
        $stmt->execute([$cutoffTime]);
        $metrics = $stmt->fetch(PDO::FETCH_ASSOC);

        // Calculate success rate
        $totalProcessed = ($metrics['total_completed'] ?? 0) + ($metrics['total_failed'] ?? 0);
        $successRate = $totalProcessed > 0
            ? round(($metrics['total_completed'] ?? 0) / $totalProcessed * 100, 2)
            : 0;

        return [
            'total_queued' => (int)($metrics['total_queued'] ?? 0),
            'total_completed' => (int)($metrics['total_completed'] ?? 0),
            'total_failed' => (int)($metrics['total_failed'] ?? 0),
            'total_retried' => (int)($metrics['total_retried'] ?? 0),
            'total_buried' => (int)($metrics['total_buried'] ?? 0),
            'total_circuit_blocked' => (int)($metrics['total_circuit_blocked'] ?? 0),
            'total_retry_attempts' => (int)($metrics['total_retry_attempts'] ?? 0),
            'avg_retry_count' => round($metrics['avg_retry_count'] ?? 0, 2),
            'avg_processing_time_ms' => (int)($metrics['avg_processing_time_ms'] ?? 0),
            'success_rate' => $successRate,
            'error_retryable' => (int)($metrics['error_retryable'] ?? 0),
            'error_non_retryable' => (int)($metrics['error_non_retryable'] ?? 0),
            'error_circuit_breaker' => (int)($metrics['error_circuit_breaker'] ?? 0)
        ];
    }

    /**
     * Get metrics grouped by job type
     *
     * @param string $cutoffTime Cutoff time
     * @return array Metrics by job type
     */
    private function getMetricsByJobType($cutoffTime)
    {
        $stmt = $this->pdo->prepare("
            SELECT
                job_type,
                SUM(jobs_queued) as jobs_queued,
                SUM(jobs_completed) as jobs_completed,
                SUM(jobs_failed) as jobs_failed,
                SUM(jobs_retried) as jobs_retried,
                SUM(jobs_buried) as jobs_buried,
                AVG(avg_retry_count) as avg_retry_count,
                AVG(avg_processing_time_ms) as avg_processing_time_ms
            FROM queue_metrics_hourly
            WHERE metric_hour >= ?
            GROUP BY job_type
            ORDER BY jobs_queued DESC
        ");
        $stmt->execute([$cutoffTime]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get metrics grouped by priority
     *
     * @param string $cutoffTime Cutoff time
     * @return array Metrics by priority
     */
    private function getMetricsByPriority($cutoffTime)
    {
        $stmt = $this->pdo->prepare("
            SELECT
                priority,
                SUM(jobs_queued) as jobs_queued,
                SUM(jobs_completed) as jobs_completed,
                SUM(jobs_failed) as jobs_failed,
                SUM(jobs_buried) as jobs_buried
            FROM queue_metrics_hourly
            WHERE metric_hour >= ?
            GROUP BY priority
            ORDER BY FIELD(priority, 'critical', 'high', 'normal', 'low')
        ");
        $stmt->execute([$cutoffTime]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get error distribution
     *
     * @param string $cutoffTime Cutoff time
     * @return array Error distribution
     */
    private function getErrorDistribution($cutoffTime)
    {
        $stmt = $this->pdo->prepare("
            SELECT
                SUM(error_retryable) as retryable,
                SUM(error_non_retryable) as non_retryable,
                SUM(error_circuit_breaker) as circuit_breaker
            FROM queue_metrics_hourly
            WHERE metric_hour >= ?
        ");
        $stmt->execute([$cutoffTime]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Get circuit breaker status for all services
     *
     * @return array Circuit breaker status
     */
    private function getCircuitBreakerStatus()
    {
        $stmt = $this->pdo->query("
            SELECT
                service_name,
                state,
                failure_count,
                success_count,
                last_failure_time,
                last_success_time,
                circuit_opened_at,
                next_retry_at
            FROM circuit_breaker_state
        ");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get recent failures
     *
     * @param string $cutoffTime Cutoff time
     * @param int $limit Number of failures to return
     * @return array Recent failures
     */
    private function getRecentFailures($cutoffTime, $limit = 10)
    {
        $stmt = $this->pdo->prepare("
            SELECT
                job_id,
                job_type,
                priority,
                event_type,
                retry_count,
                max_retries,
                error_classification,
                error_message,
                created_at
            FROM queue_job_events
            WHERE event_type IN ('failed', 'buried')
                AND created_at >= ?
            ORDER BY created_at DESC
            LIMIT ?
        ");
        $stmt->execute([$cutoffTime, $limit]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get performance trends over time
     *
     * @param string $cutoffTime Cutoff time
     * @return array Performance trends
     */
    private function getPerformanceTrends($cutoffTime)
    {
        $stmt = $this->pdo->prepare("
            SELECT
                metric_hour,
                SUM(jobs_queued) as jobs_queued,
                SUM(jobs_completed) as jobs_completed,
                SUM(jobs_failed) as jobs_failed,
                AVG(avg_processing_time_ms) as avg_processing_time_ms
            FROM queue_metrics_hourly
            WHERE metric_hour >= ?
            GROUP BY metric_hour
            ORDER BY metric_hour ASC
        ");
        $stmt->execute([$cutoffTime]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get cutoff time for period
     *
     * @param string $period Period string ('1h', '24h', '7d', '30d')
     * @return string Cutoff datetime
     */
    private function getCutoffTime($period)
    {
        switch ($period) {
            case '1h':
                return date('Y-m-d H:i:s', strtotime('-1 hour'));
            case '24h':
                return date('Y-m-d H:i:s', strtotime('-24 hours'));
            case '7d':
                return date('Y-m-d H:i:s', strtotime('-7 days'));
            case '30d':
                return date('Y-m-d H:i:s', strtotime('-30 days'));
            default:
                return date('Y-m-d H:i:s', strtotime('-24 hours'));
        }
    }

    /**
     * Aggregate daily metrics from hourly data
     * Should be run once per day via cron
     *
     * @param string $date Date to aggregate (Y-m-d format, defaults to yesterday)
     * @return bool Success status
     */
    public function aggregateDailyMetrics($date = null)
    {
        if ($date === null) {
            $date = date('Y-m-d', strtotime('-1 day'));
        }

        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO queue_metrics_daily (
                    metric_date, job_type, priority,
                    jobs_queued, jobs_completed, jobs_failed,
                    jobs_retried, jobs_buried, jobs_circuit_blocked,
                    total_retry_attempts, avg_retry_count,
                    avg_processing_time_ms, max_processing_time_ms, min_processing_time_ms,
                    error_retryable, error_non_retryable, error_circuit_breaker,
                    success_rate
                )
                SELECT
                    DATE(metric_hour) as metric_date,
                    job_type,
                    priority,
                    SUM(jobs_queued) as jobs_queued,
                    SUM(jobs_completed) as jobs_completed,
                    SUM(jobs_failed) as jobs_failed,
                    SUM(jobs_retried) as jobs_retried,
                    SUM(jobs_buried) as jobs_buried,
                    SUM(jobs_circuit_blocked) as jobs_circuit_blocked,
                    SUM(total_retry_attempts) as total_retry_attempts,
                    AVG(avg_retry_count) as avg_retry_count,
                    AVG(avg_processing_time_ms) as avg_processing_time_ms,
                    MAX(max_processing_time_ms) as max_processing_time_ms,
                    MIN(min_processing_time_ms) as min_processing_time_ms,
                    SUM(error_retryable) as error_retryable,
                    SUM(error_non_retryable) as error_non_retryable,
                    SUM(error_circuit_breaker) as error_circuit_breaker,
                    ROUND(SUM(jobs_completed) / NULLIF(SUM(jobs_completed) + SUM(jobs_failed), 0) * 100, 2) as success_rate
                FROM queue_metrics_hourly
                WHERE DATE(metric_hour) = ?
                GROUP BY DATE(metric_hour), job_type, priority
                ON DUPLICATE KEY UPDATE
                    jobs_queued = VALUES(jobs_queued),
                    jobs_completed = VALUES(jobs_completed),
                    jobs_failed = VALUES(jobs_failed),
                    jobs_retried = VALUES(jobs_retried),
                    jobs_buried = VALUES(jobs_buried),
                    jobs_circuit_blocked = VALUES(jobs_circuit_blocked),
                    total_retry_attempts = VALUES(total_retry_attempts),
                    avg_retry_count = VALUES(avg_retry_count),
                    avg_processing_time_ms = VALUES(avg_processing_time_ms),
                    max_processing_time_ms = VALUES(max_processing_time_ms),
                    min_processing_time_ms = VALUES(min_processing_time_ms),
                    error_retryable = VALUES(error_retryable),
                    error_non_retryable = VALUES(error_non_retryable),
                    error_circuit_breaker = VALUES(error_circuit_breaker),
                    success_rate = VALUES(success_rate)
            ");

            $stmt->execute([$date]);

            flog(LEVEL_INFO, "Successfully aggregated daily metrics for {$date}", 'metrics');
            return true;
        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Failed to aggregate daily metrics: " . $e->getMessage(), 'metrics');
            return false;
        }
    }

    /**
     * Clean up old metrics data
     * Removes events older than retention period
     *
     * @param int $retentionDays Number of days to retain (default: 90)
     * @return array Cleanup statistics
     */
    public function cleanupOldMetrics($retentionDays = 90)
    {
        $cutoffDate = date('Y-m-d H:i:s', strtotime("-{$retentionDays} days"));
        $stats = ['events_deleted' => 0, 'hourly_deleted' => 0, 'circuit_events_deleted' => 0];

        try {
            // Delete old job events
            $stmt = $this->pdo->prepare("DELETE FROM queue_job_events WHERE created_at < ?");
            $stmt->execute([$cutoffDate]);
            $stats['events_deleted'] = $stmt->rowCount();

            // Delete old hourly metrics (keep daily)
            $stmt = $this->pdo->prepare("DELETE FROM queue_metrics_hourly WHERE metric_hour < ?");
            $stmt->execute([$cutoffDate]);
            $stats['hourly_deleted'] = $stmt->rowCount();

            // Delete old circuit breaker events
            $stmt = $this->pdo->prepare("DELETE FROM circuit_breaker_events WHERE created_at < ?");
            $stmt->execute([$cutoffDate]);
            $stats['circuit_events_deleted'] = $stmt->rowCount();

            flog(LEVEL_INFO, "Cleaned up old metrics: " . json_encode($stats), 'metrics');
            return $stats;
        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Failed to cleanup old metrics: " . $e->getMessage(), 'metrics');
            return $stats;
        }
    }
}
