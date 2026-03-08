# Circuit Breaker Protection (Phase 2)

## Overview
Implement circuit breaker pattern to protect the queue worker system from cascading failures when the chat microservice is unavailable. Automatically detect service outages, stop making failing requests, and test for recovery.

## Related Features
This feature builds on:
- **Phase 1** (Feature 053): Retry Mechanism Improvements - provides error classification and tiered retry logic

## Problem Statement
When the chat microservice is down or experiencing issues:
- Queue worker continues making failing requests
- Resources wasted on doomed attempts
- Jobs retry until max attempts exhausted
- No system-wide awareness of service health
- Cascading failures across the system

## Circuit Breaker Pattern

### Three States

#### 1. CLOSED (Normal Operation)
- All requests allowed through
- Monitor for failures
- Increment failure counter on errors
- Reset counter on successes
- Transition to OPEN after threshold failures

#### 2. OPEN (Service Down)
- Reject all requests immediately
- Return failure without making actual call
- Set timeout for recovery attempt
- Transition to HALF_OPEN after timeout

#### 3. HALF_OPEN (Testing Recovery)
- Allow limited test requests (e.g., 3 calls)
- Monitor test call results
- If successful: Transition to CLOSED
- If failed: Transition back to OPEN

### State Transitions

```
CLOSED --[threshold failures]--> OPEN
OPEN --[timeout elapsed]--> HALF_OPEN
HALF_OPEN --[success]--> CLOSED
HALF_OPEN --[failure]--> OPEN
```

## Requirements

### Database Schema
Create table for circuit breaker state persistence:

**Table**: `circuit_breaker_state`

**Columns**:
- `id` (int, auto-increment, primary key)
- `service_name` (varchar 100, unique) - Service identifier
- `state` (enum: closed, open, half_open) - Current circuit state
- `failure_count` (int, default 0) - Consecutive failures
- `success_count` (int, default 0) - Successes in half-open state
- `last_failure_time` (datetime, nullable) - Last failure timestamp
- `last_success_time` (datetime, nullable) - Last success timestamp
- `circuit_opened_at` (datetime, nullable) - When circuit opened
- `next_retry_at` (datetime, nullable) - When to attempt recovery
- `updated_at` (datetime, auto-update) - Last state change

**Indexes**:
- Unique index on `service_name`

**Initial Data**:
- Insert default record for 'chat_microservice' with state='closed'

### Configuration Constants
Add to `config/environment-constants.php`:

```php
// Circuit Breaker Configuration
define('CIRCUIT_BREAKER_ENABLED', true);
define('CIRCUIT_BREAKER_FAILURE_THRESHOLD', 5); // Open after 5 consecutive failures
define('CIRCUIT_BREAKER_TIMEOUT_SECONDS', 300); // Wait 5 minutes before retry
define('CIRCUIT_BREAKER_HALF_OPEN_MAX_CALLS', 3); // Test with 3 calls
```

### CircuitBreaker Component
Create new component:

**File**: `components/CircuitBreaker.php`

**Class**: `CircuitBreaker`

**Constructor Parameters**:
- `$pdo` - Database connection
- `$serviceName` - Service identifier (e.g., 'chat_microservice')
- `$failureThreshold` - Number of failures to open circuit (optional, uses constant)
- `$timeout` - Seconds to wait before retry (optional, uses constant)
- `$halfOpenMaxCalls` - Test calls in half-open state (optional, uses constant)

**Public Methods**:

1. `isCallAllowed(): bool`
   - Check if request should be allowed
   - Returns false if circuit is OPEN
   - Returns true if circuit is CLOSED or HALF_OPEN (within limit)
   - Automatically transitions OPEN→HALF_OPEN if timeout elapsed

2. `recordSuccess(): void`
   - Record successful call
   - Reset failure counter in CLOSED state
   - Increment success counter in HALF_OPEN state
   - Transition HALF_OPEN→CLOSED after threshold successes

3. `recordFailure($errorMessage): void`
   - Record failed call
   - Increment failure counter
   - Transition CLOSED→OPEN after threshold failures
   - Transition HALF_OPEN→OPEN immediately on any failure

4. `getStatus(): array`
   - Return current circuit state for monitoring
   - Include failure count, success count, timestamps

5. `forceClose(): void`
   - Manually close circuit (admin tool)
   - Reset all counters

6. `forceOpen(): void`
   - Manually open circuit (planned maintenance)

**Private Methods**:
- `getState()` - Fetch current state from database
- `transitionToClosed()` - Change state to CLOSED
- `transitionToOpen($failureCount)` - Change state to OPEN
- `transitionToHalfOpen()` - Change state to HALF_OPEN
- `shouldAttemptReset($state)` - Check if timeout elapsed
- `canMakeTestCall($state)` - Check if test call allowed
- `incrementFailureCount()`, `resetFailureCount()`, etc.

### Integration with Queue Worker
Update `console/embedding-queue-worker.php`:

**For Each Job Type**:

```php
// Before making microservice call
$circuitBreaker = new CircuitBreaker($pdo, 'chat_microservice');

if (!$circuitBreaker->isCallAllowed()) {
    // Circuit is open - don't make call
    flog(LEVEL_WARNING, "Circuit breaker OPEN - skipping call");
    return [
        'success' => false,
        'circuit_open' => true,
        'should_retry' => true // Will retry when circuit closes
    ];
}

try {
    // Make microservice call
    $response = $api->call();

    // Record success
    $circuitBreaker->recordSuccess();

    return ['success' => true, 'data' => $response];

} catch (Exception $e) {
    // Classify error
    $errorInfo = ErrorClassifier::classify($e);

    // Record failure if affects circuit
    if ($errorInfo['affects_circuit']) {
        $circuitBreaker->recordFailure($e->getMessage());
    }

    throw $e; // Continue with retry logic
}
```

**Integration Points**:
- `processEmbeddingGenerationJob()` - Before embeddings API call
- `processBatchHighlightImportJob()` - Before batch import API call
- `processHighlightJob()` (in HighlightsProcessing.php) - Before highlight API call

### Integration with HighlightsProcessing
Update `components/HighlightsProcessing.php`:

Same pattern as queue worker - wrap microservice calls with circuit breaker checks.

### Migration File
Create Phinx migration:

**File**: `migrations/YYYYMMDDHHMMSS_create_circuit_breaker_table.php`

**Contents**:
- Create `circuit_breaker_state` table
- Add unique index on `service_name`
- Insert initial record for 'chat_microservice'

### Testing Requirements

1. **State Transition Tests**:
   - Test CLOSED→OPEN after threshold failures
   - Test OPEN→HALF_OPEN after timeout
   - Test HALF_OPEN→CLOSED after successful calls
   - Test HALF_OPEN→OPEN on failure

2. **Call Blocking Tests**:
   - Verify calls blocked when circuit OPEN
   - Verify calls allowed when circuit CLOSED
   - Verify limited calls allowed in HALF_OPEN

3. **Database Persistence Tests**:
   - Verify state persists across worker restarts
   - Verify timestamps recorded correctly
   - Verify counters incremented correctly

4. **Integration Tests**:
   - Test with actual microservice failures
   - Verify circuit opens automatically
   - Verify circuit recovers when service returns
   - Test with queue worker processing jobs

5. **Manual Control Tests**:
   - Test `forceClose()` for admin recovery
   - Test `forceOpen()` for planned maintenance

## Implementation Notes

### Logging
Add comprehensive logging for circuit state changes:
- Log when circuit opens (with failure count)
- Log when circuit transitions to half-open (with timeout)
- Log when circuit closes (with success count)
- Log when calls are blocked by open circuit
- Include service name and reason in all logs

### Performance
- State check adds ~1ms overhead per job
- Database query cached by service name
- Minimal impact on successful operations
- Significant savings when service is down (avoid doomed calls)

### Error Classification Integration
Use Phase 1 error classification to determine if error affects circuit:
- Circuit breaker errors: Increment failure counter
- Retryable errors: May increment counter (configurable)
- Non-retryable errors: Don't increment counter (client-side issue)

### Monitoring (Phase 3)
Circuit breaker state should be visible in admin dashboard:
- Current state (closed/open/half_open)
- Failure count
- Last failure/success timestamps
- Time until next retry attempt

## Future Enhancements (Phase 3)
- Admin dashboard showing circuit breaker status
- Historical circuit state transitions
- Metrics on circuit breaker activations
- Alerts when circuit opens
- Per-endpoint circuit breakers (separate for embeddings, highlights, etc.)
