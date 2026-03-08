<?php
/**
 * Retry Helpers for Queue Worker Backoff Logic
 *
 * Provides exponential backoff calculation with jitter to prevent thundering herd.
 *
 * Usage:
 *   $delaySeconds = calculateRetryDelay($retryCount);
 *   $delaySeconds = calculateRetryDelay($retryCount, 10, 1800, true); // Custom params
 */

/**
 * Calculate retry delay with exponential backoff and optional jitter
 *
 * Formula: min(maxDelay, baseDelay * 2^retryCount) ± 20% jitter
 *
 * Examples with default params (base=10, max=1800):
 *   Retry 0: ~10 seconds (8-12s with jitter)
 *   Retry 1: ~20 seconds (16-24s)
 *   Retry 2: ~40 seconds (32-48s)
 *   Retry 3: ~80 seconds (64-96s)
 *   Retry 4: ~160 seconds (128-192s)
 *   Retry 5: ~320 seconds (256-384s)
 *   Retry 6: ~640 seconds (512-768s)
 *   Retry 7: ~1280 seconds (1024-1536s)
 *   Retry 8+: ~1800 seconds (1440-2160s, capped at 30 minutes)
 *
 * @param int $retryCount Current retry attempt (0-based: 0 = first retry, 1 = second retry, etc.)
 * @param int $baseDelay Base delay in seconds (default: 10)
 * @param int $maxDelay Maximum delay in seconds (default: 1800 = 30 minutes)
 * @param bool $useJitter Add random jitter to prevent thundering herd (default: true)
 * @return int Delay in seconds (always >= 1)
 */
function calculateRetryDelay($retryCount, $baseDelay = null, $maxDelay = null, $useJitter = null)
{
    // Use configured defaults if not provided
    if ($baseDelay === null) {
        $baseDelay = defined('QUEUE_BACKOFF_BASE_SECONDS')
            ? QUEUE_BACKOFF_BASE_SECONDS
            : 10;
    }

    if ($maxDelay === null) {
        $maxDelay = defined('QUEUE_BACKOFF_MAX_SECONDS')
            ? QUEUE_BACKOFF_MAX_SECONDS
            : 1800;
    }

    if ($useJitter === null) {
        $useJitter = defined('QUEUE_BACKOFF_JITTER_ENABLED')
            ? QUEUE_BACKOFF_JITTER_ENABLED
            : true;
    }

    // Exponential backoff: baseDelay * 2^retryCount
    $delay = min($maxDelay, $baseDelay * pow(2, $retryCount));

    // Add jitter (random ±20% variance) to prevent thundering herd
    if ($useJitter && $delay > 0) {
        $jitterRange = $delay * 0.2; // ±20%
        $jitter = mt_rand(-$jitterRange * 100, $jitterRange * 100) / 100; // Use mt_rand for better distribution
        $delay = max(1, $delay + $jitter);
    }

    return (int)round($delay);
}

/**
 * Get retry limit based on job priority
 *
 * Priority levels:
 *   - CRITICAL: Book embeddings (must succeed) - 10 retries
 *   - HIGH: Delete/restore operations - 7 retries
 *   - NORMAL: Batch imports, writing projects - 5 retries
 *   - LOW: Individual highlights - 3 retries
 *
 * @param string $priority Priority level (critical|high|normal|low)
 * @return int Maximum retry count
 */
function getRetryLimitForPriority($priority)
{
    $priority = strtolower($priority);

    switch ($priority) {
        case 'critical':
            return defined('QUEUE_RETRY_MAX_CRITICAL') ? QUEUE_RETRY_MAX_CRITICAL : 10;

        case 'high':
            return defined('QUEUE_RETRY_MAX_HIGH') ? QUEUE_RETRY_MAX_HIGH : 7;

        case 'normal':
            return defined('QUEUE_RETRY_MAX_NORMAL') ? QUEUE_RETRY_MAX_NORMAL : 5;

        case 'low':
            return defined('QUEUE_RETRY_MAX_LOW') ? QUEUE_RETRY_MAX_LOW : 3;

        default:
            // Default to normal priority
            return defined('QUEUE_RETRY_MAX_NORMAL') ? QUEUE_RETRY_MAX_NORMAL : 5;
    }
}

/**
 * Get priority level for job type
 *
 * Maps job types to priority levels for determining retry limits
 *
 * @param string $jobType Job type (e.g., 'microservice_embedding', 'highlight_processing')
 * @return string Priority level (critical|high|normal|low)
 */
function getPriorityForJobType($jobType)
{
    // Job type to priority mapping
    $priorityMap = [
        // Critical: Book embeddings (highlights fail without them)
        'microservice_embedding' => 'critical',

        // High: Data consistency operations
        'delete_user_book' => 'high',
        'restore_user_book' => 'high',
        'delete_all_highlights' => 'high',

        // Normal: Batch operations and writing projects
        'batch_highlight_import' => 'normal',
        'save_writing_project' => 'normal',

        // Low: Individual operations
        'highlight_processing' => 'low',
        'delete_highlight' => 'low',
        'delete_writing_project' => 'low',
    ];

    return $priorityMap[$jobType] ?? 'normal';
}

/**
 * Calculate total retry window duration in hours
 *
 * Estimates how long all retries will take based on retry count and backoff settings.
 * Useful for logging and monitoring.
 *
 * @param int $maxRetries Maximum number of retries
 * @param int $baseDelay Base delay in seconds (default: 10)
 * @param int $maxDelay Maximum delay in seconds (default: 1800)
 * @return float Total retry window in hours
 */
function calculateRetryWindow($maxRetries, $baseDelay = 10, $maxDelay = 1800)
{
    $totalSeconds = 0;

    for ($i = 0; $i < $maxRetries; $i++) {
        $delay = calculateRetryDelay($i, $baseDelay, $maxDelay, false); // No jitter for calculation
        $totalSeconds += $delay;
    }

    return round($totalSeconds / 3600, 2); // Convert to hours
}

/**
 * Format retry delay as human-readable duration
 *
 * @param int $seconds Delay in seconds
 * @return string Formatted duration (e.g., "2 minutes", "1.5 hours")
 */
function formatRetryDelay($seconds)
{
    if ($seconds < 60) {
        return $seconds . ' second' . ($seconds !== 1 ? 's' : '');
    } elseif ($seconds < 3600) {
        $minutes = round($seconds / 60, 1);
        return $minutes . ' minute' . ($minutes != 1 ? 's' : '');
    } else {
        $hours = round($seconds / 3600, 1);
        return $hours . ' hour' . ($hours != 1 ? 's' : '');
    }
}

/**
 * Get retry statistics for job type
 *
 * Returns comprehensive retry configuration info for a job type
 *
 * @param string $jobType Job type
 * @return array Statistics with keys: priority, max_retries, retry_window_hours, example_delays
 */
function getRetryStats($jobType)
{
    $priority = getPriorityForJobType($jobType);
    $maxRetries = getRetryLimitForPriority($priority);
    $retryWindow = calculateRetryWindow($maxRetries);

    // Generate example delays for first few retries
    $exampleDelays = [];
    for ($i = 0; $i < min($maxRetries, 5); $i++) {
        $delay = calculateRetryDelay($i, null, null, false); // No jitter for examples
        $exampleDelays[] = [
            'retry_number' => $i + 1,
            'delay_seconds' => $delay,
            'delay_formatted' => formatRetryDelay($delay)
        ];
    }

    return [
        'job_type' => $jobType,
        'priority' => $priority,
        'max_retries' => $maxRetries,
        'retry_window_hours' => $retryWindow,
        'example_delays' => $exampleDelays
    ];
}
