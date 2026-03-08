<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateQueueMetricsTables extends AbstractMigration
{
    /**
     * Create queue metrics tables for monitoring and analytics
     *
     * Tables:
     * - queue_metrics_hourly: Hourly aggregated metrics for detailed analysis
     * - queue_metrics_daily: Daily aggregated metrics for historical trends
     * - queue_job_events: Individual job events for detailed tracking
     */
    public function change(): void
    {
        // Hourly metrics aggregation table
        $hourlyTable = $this->table('queue_metrics_hourly');
        $hourlyTable
            ->addColumn('metric_hour', 'datetime', ['comment' => 'Start of the hour for this metric'])
            ->addColumn('job_type', 'string', ['limit' => 100, 'comment' => 'Type of job (e.g., microservice_embedding, highlight_processing)'])
            ->addColumn('priority', 'string', ['limit' => 20, 'comment' => 'Job priority (critical, high, normal, low)'])
            ->addColumn('jobs_queued', 'integer', ['default' => 0, 'comment' => 'Total jobs queued in this hour'])
            ->addColumn('jobs_completed', 'integer', ['default' => 0, 'comment' => 'Total jobs completed successfully'])
            ->addColumn('jobs_failed', 'integer', ['default' => 0, 'comment' => 'Total jobs failed permanently'])
            ->addColumn('jobs_retried', 'integer', ['default' => 0, 'comment' => 'Total jobs that required retry'])
            ->addColumn('jobs_buried', 'integer', ['default' => 0, 'comment' => 'Total jobs buried (exceeded max retries)'])
            ->addColumn('jobs_circuit_blocked', 'integer', ['default' => 0, 'comment' => 'Total jobs blocked by circuit breaker'])
            ->addColumn('total_retry_attempts', 'integer', ['default' => 0, 'comment' => 'Total retry attempts across all jobs'])
            ->addColumn('avg_retry_count', 'decimal', ['precision' => 5, 'scale' => 2, 'null' => true, 'comment' => 'Average retries per job'])
            ->addColumn('avg_processing_time_ms', 'integer', ['null' => true, 'comment' => 'Average processing time in milliseconds'])
            ->addColumn('max_processing_time_ms', 'integer', ['null' => true, 'comment' => 'Maximum processing time in milliseconds'])
            ->addColumn('min_processing_time_ms', 'integer', ['null' => true, 'comment' => 'Minimum processing time in milliseconds'])
            ->addColumn('error_retryable', 'integer', ['default' => 0, 'comment' => 'Count of retryable errors'])
            ->addColumn('error_non_retryable', 'integer', ['default' => 0, 'comment' => 'Count of non-retryable errors'])
            ->addColumn('error_circuit_breaker', 'integer', ['default' => 0, 'comment' => 'Count of circuit breaker errors'])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP', 'update' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['metric_hour', 'job_type', 'priority'], ['unique' => true, 'name' => 'idx_hour_jobtype_priority'])
            ->addIndex(['metric_hour'], ['name' => 'idx_metric_hour'])
            ->addIndex(['job_type'], ['name' => 'idx_job_type'])
            ->addIndex(['priority'], ['name' => 'idx_priority'])
            ->create();

        // Daily metrics aggregation table
        $dailyTable = $this->table('queue_metrics_daily');
        $dailyTable
            ->addColumn('metric_date', 'date', ['comment' => 'Date for this metric'])
            ->addColumn('job_type', 'string', ['limit' => 100, 'comment' => 'Type of job'])
            ->addColumn('priority', 'string', ['limit' => 20, 'comment' => 'Job priority'])
            ->addColumn('jobs_queued', 'integer', ['default' => 0])
            ->addColumn('jobs_completed', 'integer', ['default' => 0])
            ->addColumn('jobs_failed', 'integer', ['default' => 0])
            ->addColumn('jobs_retried', 'integer', ['default' => 0])
            ->addColumn('jobs_buried', 'integer', ['default' => 0])
            ->addColumn('jobs_circuit_blocked', 'integer', ['default' => 0])
            ->addColumn('total_retry_attempts', 'integer', ['default' => 0])
            ->addColumn('avg_retry_count', 'decimal', ['precision' => 5, 'scale' => 2, 'null' => true])
            ->addColumn('avg_processing_time_ms', 'integer', ['null' => true])
            ->addColumn('max_processing_time_ms', 'integer', ['null' => true])
            ->addColumn('min_processing_time_ms', 'integer', ['null' => true])
            ->addColumn('error_retryable', 'integer', ['default' => 0])
            ->addColumn('error_non_retryable', 'integer', ['default' => 0])
            ->addColumn('error_circuit_breaker', 'integer', ['default' => 0])
            ->addColumn('success_rate', 'decimal', ['precision' => 5, 'scale' => 2, 'null' => true, 'comment' => 'Success rate percentage'])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP', 'update' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['metric_date', 'job_type', 'priority'], ['unique' => true, 'name' => 'idx_date_jobtype_priority'])
            ->addIndex(['metric_date'], ['name' => 'idx_metric_date'])
            ->addIndex(['job_type'], ['name' => 'idx_job_type_daily'])
            ->create();

        // Individual job events table (for detailed tracking and debugging)
        $eventsTable = $this->table('queue_job_events');
        $eventsTable
            ->addColumn('job_id', 'integer', ['comment' => 'Job queue ID from job_queue_jobs table'])
            ->addColumn('job_type', 'string', ['limit' => 100, 'comment' => 'Type of job'])
            ->addColumn('priority', 'string', ['limit' => 20, 'comment' => 'Job priority'])
            ->addColumn('event_type', 'enum', [
                'values' => ['queued', 'processing', 'completed', 'failed', 'retried', 'buried', 'circuit_blocked'],
                'comment' => 'Type of event'
            ])
            ->addColumn('retry_count', 'integer', ['default' => 0, 'comment' => 'Current retry count'])
            ->addColumn('max_retries', 'integer', ['null' => true, 'comment' => 'Maximum retries allowed'])
            ->addColumn('processing_time_ms', 'integer', ['null' => true, 'comment' => 'Processing time in milliseconds'])
            ->addColumn('error_classification', 'string', ['limit' => 50, 'null' => true, 'comment' => 'Error category (retryable, non_retryable, circuit_breaker)'])
            ->addColumn('error_message', 'text', ['null' => true, 'comment' => 'Error message if failed'])
            ->addColumn('circuit_breaker_state', 'string', ['limit' => 20, 'null' => true, 'comment' => 'Circuit breaker state at time of event'])
            ->addColumn('payload_size_bytes', 'integer', ['null' => true, 'comment' => 'Size of job payload in bytes'])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['job_id'], ['name' => 'idx_job_id'])
            ->addIndex(['job_type'], ['name' => 'idx_job_type_events'])
            ->addIndex(['event_type'], ['name' => 'idx_event_type'])
            ->addIndex(['created_at'], ['name' => 'idx_created_at'])
            ->addIndex(['job_type', 'event_type', 'created_at'], ['name' => 'idx_job_event_time'])
            ->create();

        // Circuit breaker events table (for tracking circuit state changes)
        $circuitEventsTable = $this->table('circuit_breaker_events');
        $circuitEventsTable
            ->addColumn('service_name', 'string', ['limit' => 100, 'comment' => 'Name of the service'])
            ->addColumn('previous_state', 'string', ['limit' => 20, 'null' => true, 'comment' => 'Previous circuit state'])
            ->addColumn('new_state', 'string', ['limit' => 20, 'comment' => 'New circuit state'])
            ->addColumn('failure_count', 'integer', ['default' => 0, 'comment' => 'Failure count at time of transition'])
            ->addColumn('reason', 'text', ['null' => true, 'comment' => 'Reason for state change'])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['service_name'], ['name' => 'idx_service_name_events'])
            ->addIndex(['created_at'], ['name' => 'idx_created_at_circuit'])
            ->addIndex(['service_name', 'created_at'], ['name' => 'idx_service_time'])
            ->create();
    }
}
