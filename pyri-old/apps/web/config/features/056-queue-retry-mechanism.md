# Queue Retry Mechanism Improvements (Phase 1)

## Overview
Intelligent retry mechanism for the background job queue worker with tiered retry limits, exponential backoff with jitter, and error classification. Replaces the existing simple 3-retry approach with a priority-based system.

## Problem Statement
The current retry mechanism in `embedding-queue-worker.php` has limitations:
- Fixed 3 retries for all jobs regardless of priority
- Mixed retry strategies (some exponential, some linear)
- Maximum retry window of ~15 minutes
- No circuit breaker pattern for cascading failures
- Limited error classification

## Requirements

### Error Classification System
Create centralized error classifier to determine retry strategy:

**File**: `api/shared/error_classifier.php`

**Error Categories**:
1. **Retryable** - Temporary failures (network timeouts, rate limits, 503 errors)
2. **Non-Retryable** - Permanent failures (400 Bad Request, invalid data, missing resources)
3. **Circuit Breaker** - Service unavailable (500/502/503 errors, connection failures)

**Classification Logic**:
- HTTP 400 → Non-retryable (invalid request data)
- HTTP 401/403 → Non-retryable (authentication/authorization errors)
- HTTP 404 → Non-retryable (resource not found)
- HTTP 408 → Retryable (request timeout)
- HTTP 429 → Retryable (rate limit - high backoff multiplier)
- HTTP 500/502/503 → Circuit breaker (service issues)
- Network timeout → Circuit breaker
- Connection refused → Circuit breaker
- DNS failures → Non-retryable

### Retry Helper Functions
Create centralized retry logic:

**File**: `api/shared/retry_helpers.php`

**Functions**:
1. `calculateRetryDelay($retryCount, $baseDelay, $maxDelay, $useJitter)`
   - Exponential backoff: `baseDelay * 2^retryCount`
   - Cap at max delay (default: 1800s / 30 minutes)
   - Optional jitter: ±20% variance to prevent thundering herd
   - Return delay in seconds

2. `getRetryLimitForPriority($priority)`
   - Critical: 10 retries
   - High: 7 retries
   - Normal: 5 retries
   - Low: 3 retries

3. `shouldRetry($errorClassification, $retryCount, $maxRetries)`
   - Check if job should be retried based on classification and count
   - Non-retryable errors always return false
   - Circuit breaker errors check threshold

### Configuration Constants
Add to `config/environment-constants.php`:

```php
// Queue Worker Retry Configuration
define('QUEUE_RETRY_MAX_CRITICAL', 10);
define('QUEUE_RETRY_MAX_HIGH', 7);
define('QUEUE_RETRY_MAX_NORMAL', 5);
define('QUEUE_RETRY_MAX_LOW', 3);

// Exponential backoff configuration
define('QUEUE_BACKOFF_BASE_SECONDS', 10);
define('QUEUE_BACKOFF_MAX_SECONDS', 1800); // 30 minutes
define('QUEUE_BACKOFF_JITTER_ENABLED', true);
```

### BackgroundJobQueue Integration
Update `components/BackgroundJobQueue.php`:

**Changes**:
1. Add tiered retry limit configuration
2. Update `enqueue()` to accept priority parameter
3. Store priority in job payload
4. Use priority-based max retries when scheduling

**Priority Mapping**:
- `BackgroundJobQueue::PRIORITY_CRITICAL` → 'critical'
- `BackgroundJobQueue::PRIORITY_HIGH` → 'high'
- `BackgroundJobQueue::PRIORITY_NORMAL` → 'normal'
- `BackgroundJobQueue::PRIORITY_LOW` → 'low'

### Queue Worker Integration
Update `console/embedding-queue-worker.php`:

**Changes**:
1. Import error classifier and retry helpers
2. For each job type, classify errors using `ErrorClassifier::classify()`
3. Use `calculateRetryDelay()` for backoff calculation
4. Use `getRetryLimitForPriority()` for max retries
5. Check `shouldRetry()` before requeueing
6. Log retry attempts with classification and delay

**Job Types to Update**:
- `microservice_embedding` - Book embedding generation
- `highlight_processing` - Individual highlight processing
- `batch_highlight_import` - Batch highlight imports

### HighlightsProcessing Component
Update `components/HighlightsProcessing.php`:

**Changes**:
1. Import error classifier
2. Classify errors in `processHighlightJob()`
3. Return error classification in result array
4. Use tiered retry logic

### Testing Requirements
1. Test error classification for all HTTP status codes
2. Test exponential backoff calculation (with and without jitter)
3. Test retry limit enforcement by priority
4. Test that non-retryable errors don't retry
5. Verify queue worker uses new retry logic
6. Test job is buried after max retries exceeded

## Implementation Notes

### Backward Compatibility
- Existing jobs without priority default to 'normal' priority (5 retries)
- Existing error handling remains functional during transition
- Gradual rollout: classify errors but don't enforce initially

### Performance Impact
- Error classification adds ~1ms overhead per job failure
- Retry delay calculation is negligible (<0.1ms)
- No impact on successful job processing

### Logging
- Log error classification for each failure
- Log calculated retry delay
- Log retry count vs max retries
- Log when jobs are buried (max retries exceeded)

## Future Enhancements (Phase 2)
- Circuit breaker pattern to detect and handle service outages
- Automatic circuit opening after threshold failures
- Half-open state for testing service recovery
- Circuit state persistence across worker restarts
