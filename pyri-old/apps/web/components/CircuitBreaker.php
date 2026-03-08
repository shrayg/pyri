<?php
/**
 * Circuit Breaker Pattern Implementation
 *
 * Protects the system from cascading failures when microservice is down.
 *
 * States:
 * - CLOSED: Normal operation, all calls allowed
 * - OPEN: Service down, reject all calls immediately
 * - HALF_OPEN: Testing recovery, allow limited test calls
 *
 * Usage:
 *   $cb = new CircuitBreaker($pdo, 'chat_microservice');
 *
 *   if (!$cb->isCallAllowed()) {
 *       // Circuit is open - don't make the call
 *       return ['success' => false, 'circuit_open' => true];
 *   }
 *
 *   try {
 *       $response = $api->call();
 *       $cb->recordSuccess();
 *   } catch (Exception $e) {
 *       $cb->recordFailure($e->getMessage());
 *       throw $e;
 *   }
 */

require_once __DIR__ . '/../config/config.inc.php';
require_once __DIR__ . '/../api/shared/logging.inc.php';

class CircuitBreaker
{
    // Circuit states
    const STATE_CLOSED = 'closed';      // Normal operation
    const STATE_OPEN = 'open';          // Service down, reject all calls
    const STATE_HALF_OPEN = 'half_open'; // Testing if service recovered

    private $pdo;
    private $serviceName;
    private $failureThreshold;
    private $timeout;
    private $halfOpenMaxCalls;
    private $queueMetrics;

    /**
     * Constructor
     *
     * @param PDO $pdo Database connection
     * @param string $serviceName Service identifier (e.g., 'chat_microservice')
     * @param int|null $failureThreshold Number of consecutive failures to open circuit
     * @param int|null $timeout Seconds to wait before attempting half-open
     * @param int|null $halfOpenMaxCalls Max test calls in half-open state
     * @param QueueMetrics|null $queueMetrics Metrics collector (optional, for event tracking)
     */
    public function __construct($pdo, $serviceName, $failureThreshold = null, $timeout = null, $halfOpenMaxCalls = null, $queueMetrics = null)
    {
        $this->pdo = $pdo;
        $this->serviceName = $serviceName;
        $this->queueMetrics = $queueMetrics;

        // Use configured defaults if not provided
        $this->failureThreshold = $failureThreshold ?? (defined('CIRCUIT_BREAKER_FAILURE_THRESHOLD') ? CIRCUIT_BREAKER_FAILURE_THRESHOLD : 5);
        $this->timeout = $timeout ?? (defined('CIRCUIT_BREAKER_TIMEOUT_SECONDS') ? CIRCUIT_BREAKER_TIMEOUT_SECONDS : 300);
        $this->halfOpenMaxCalls = $halfOpenMaxCalls ?? (defined('CIRCUIT_BREAKER_HALF_OPEN_MAX_CALLS') ? CIRCUIT_BREAKER_HALF_OPEN_MAX_CALLS : 3);

        // Ensure service record exists
        $this->ensureServiceRecord();
    }

    /**
     * Check if circuit allows call to proceed
     *
     * @return bool True if call is allowed, false if circuit is open
     */
    public function isCallAllowed()
    {
        // Check if circuit breaker is enabled
        if (defined('CIRCUIT_BREAKER_ENABLED') && !CIRCUIT_BREAKER_ENABLED) {
            return true; // Circuit breaker disabled, allow all calls
        }

        $state = $this->getState();

        switch ($state['state']) {
            case self::STATE_CLOSED:
                // Normal operation - allow call
                return true;

            case self::STATE_OPEN:
                // Check if timeout has elapsed
                if ($this->shouldAttemptReset($state)) {
                    flog(LEVEL_INFO, "Circuit breaker timeout elapsed for {$this->serviceName} - transitioning to HALF_OPEN", 'circuit_breaker');
                    $this->transitionToHalfOpen();
                    return true; // Allow test call
                }

                // Circuit still open - reject call
                flog(LEVEL_WARNING, "Circuit breaker OPEN for {$this->serviceName} - rejecting call", 'circuit_breaker');
                return false;

            case self::STATE_HALF_OPEN:
                // Allow limited test calls
                if ($this->canMakeTestCall($state)) {
                    flog(LEVEL_DEBUG, "Circuit breaker HALF_OPEN for {$this->serviceName} - allowing test call", 'circuit_breaker');
                    return true;
                }

                flog(LEVEL_WARNING, "Circuit breaker HALF_OPEN for {$this->serviceName} - max test calls reached, rejecting", 'circuit_breaker');
                return false;

            default:
                // Unknown state - allow call but log warning
                flog(LEVEL_WARNING, "Circuit breaker unknown state '{$state['state']}' for {$this->serviceName}", 'circuit_breaker');
                return true;
        }
    }

    /**
     * Record successful call
     */
    public function recordSuccess()
    {
        $state = $this->getState();

        if ($state['state'] === self::STATE_HALF_OPEN) {
            // Success in half-open state
            $successCount = $state['success_count'] + 1;

            if ($successCount >= $this->halfOpenMaxCalls) {
                // Enough successful test calls - close circuit
                flog(LEVEL_INFO, "Circuit breaker closing for {$this->serviceName} after {$successCount} successful test calls", 'circuit_breaker');
                $this->transitionToClosed();
            } else {
                // Increment success count
                $this->incrementSuccessCount($successCount);
            }
        } elseif ($state['state'] === self::STATE_CLOSED) {
            // Reset failure count on success
            if ($state['failure_count'] > 0) {
                $this->resetFailureCount();
            }

            // Update last success time
            $this->updateLastSuccessTime();
        }
    }

    /**
     * Record failed call
     *
     * @param string $errorMessage Error message from the failed call
     */
    public function recordFailure($errorMessage)
    {
        $state = $this->getState();
        $newFailureCount = $state['failure_count'] + 1;

        flog(LEVEL_WARNING, "Circuit breaker recording failure for {$this->serviceName} (count: {$newFailureCount}/{$this->failureThreshold}): {$errorMessage}", 'circuit_breaker');

        if ($state['state'] === self::STATE_HALF_OPEN) {
            // Failure in half-open - reopen circuit immediately
            flog(LEVEL_ERROR, "Circuit breaker reopening for {$this->serviceName} after half-open failure", 'circuit_breaker');
            $this->transitionToOpen($newFailureCount);
        } elseif ($newFailureCount >= $this->failureThreshold) {
            // Threshold exceeded - open circuit
            flog(LEVEL_ERROR, "Circuit breaker opening for {$this->serviceName} after {$newFailureCount} consecutive failures", 'circuit_breaker');
            $this->transitionToOpen($newFailureCount);
        } else {
            // Increment failure count
            $this->incrementFailureCount($newFailureCount);
        }
    }

    /**
     * Get current circuit breaker state
     *
     * @return array State record from database
     */
    private function getState()
    {
        $stmt = $this->pdo->prepare("
            SELECT * FROM circuit_breaker_state
            WHERE service_name = ?
        ");
        $stmt->execute([$this->serviceName]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Check if timeout has elapsed and circuit should attempt reset
     *
     * @param array $state Current state
     * @return bool True if should attempt reset
     */
    private function shouldAttemptReset($state)
    {
        if (empty($state['next_retry_at'])) {
            return false;
        }

        $nextRetry = strtotime($state['next_retry_at']);
        $now = time();

        return $now >= $nextRetry;
    }

    /**
     * Check if test call is allowed in half-open state
     *
     * @param array $state Current state
     * @return bool True if test call is allowed
     */
    private function canMakeTestCall($state)
    {
        // Allow test calls up to the configured maximum
        return $state['success_count'] < $this->halfOpenMaxCalls;
    }

    /**
     * Transition to CLOSED state
     */
    private function transitionToClosed()
    {
        $previousState = $this->getState()['state'];

        $stmt = $this->pdo->prepare("
            UPDATE circuit_breaker_state
            SET state = ?,
                failure_count = 0,
                success_count = 0,
                circuit_opened_at = NULL,
                next_retry_at = NULL,
                last_success_time = NOW(),
                updated_at = NOW()
            WHERE service_name = ?
        ");
        $stmt->execute([self::STATE_CLOSED, $this->serviceName]);

        flog(LEVEL_INFO, "Circuit breaker CLOSED for {$this->serviceName} - normal operation resumed", 'circuit_breaker');

        // Record circuit breaker event
        if ($this->queueMetrics) {
            $this->queueMetrics->recordCircuitBreakerEvent(
                $this->serviceName,
                $previousState,
                self::STATE_CLOSED,
                0, // failure count reset to 0
                "Service recovered - normal operation resumed"
            );
        }
    }

    /**
     * Transition to OPEN state
     *
     * @param int $failureCount Current failure count
     */
    private function transitionToOpen($failureCount)
    {
        $previousState = $this->getState()['state'];
        $nextRetry = date('Y-m-d H:i:s', time() + $this->timeout);

        $stmt = $this->pdo->prepare("
            UPDATE circuit_breaker_state
            SET state = ?,
                failure_count = ?,
                success_count = 0,
                circuit_opened_at = NOW(),
                next_retry_at = ?,
                last_failure_time = NOW(),
                updated_at = NOW()
            WHERE service_name = ?
        ");
        $stmt->execute([self::STATE_OPEN, $failureCount, $nextRetry, $this->serviceName]);

        flog(LEVEL_ERROR, "Circuit breaker OPEN for {$this->serviceName} - will retry at {$nextRetry}", 'circuit_breaker');

        // Record circuit breaker event
        if ($this->queueMetrics) {
            $reason = ($previousState === self::STATE_HALF_OPEN)
                ? "Service recovery failed - reopening circuit"
                : "Failure threshold exceeded after {$failureCount} consecutive failures";

            $this->queueMetrics->recordCircuitBreakerEvent(
                $this->serviceName,
                $previousState,
                self::STATE_OPEN,
                $failureCount,
                $reason
            );
        }
    }

    /**
     * Transition to HALF_OPEN state
     */
    private function transitionToHalfOpen()
    {
        $previousState = $this->getState();

        $stmt = $this->pdo->prepare("
            UPDATE circuit_breaker_state
            SET state = ?,
                success_count = 0,
                updated_at = NOW()
            WHERE service_name = ?
        ");
        $stmt->execute([self::STATE_HALF_OPEN, $this->serviceName]);

        flog(LEVEL_INFO, "Circuit breaker HALF_OPEN for {$this->serviceName} - testing recovery", 'circuit_breaker');

        // Record circuit breaker event
        if ($this->queueMetrics) {
            $this->queueMetrics->recordCircuitBreakerEvent(
                $this->serviceName,
                $previousState['state'],
                self::STATE_HALF_OPEN,
                $previousState['failure_count'],
                "Timeout elapsed - attempting recovery"
            );
        }
    }

    /**
     * Increment failure count
     *
     * @param int $newCount New failure count
     */
    private function incrementFailureCount($newCount)
    {
        $stmt = $this->pdo->prepare("
            UPDATE circuit_breaker_state
            SET failure_count = ?,
                last_failure_time = NOW(),
                updated_at = NOW()
            WHERE service_name = ?
        ");
        $stmt->execute([$newCount, $this->serviceName]);
    }

    /**
     * Reset failure count to zero
     */
    private function resetFailureCount()
    {
        $stmt = $this->pdo->prepare("
            UPDATE circuit_breaker_state
            SET failure_count = 0,
                updated_at = NOW()
            WHERE service_name = ?
        ");
        $stmt->execute([$this->serviceName]);
    }

    /**
     * Increment success count in half-open state
     *
     * @param int $newCount New success count
     */
    private function incrementSuccessCount($newCount)
    {
        $stmt = $this->pdo->prepare("
            UPDATE circuit_breaker_state
            SET success_count = ?,
                last_success_time = NOW(),
                updated_at = NOW()
            WHERE service_name = ?
        ");
        $stmt->execute([$newCount, $this->serviceName]);
    }

    /**
     * Update last success time
     */
    private function updateLastSuccessTime()
    {
        $stmt = $this->pdo->prepare("
            UPDATE circuit_breaker_state
            SET last_success_time = NOW(),
                updated_at = NOW()
            WHERE service_name = ?
        ");
        $stmt->execute([$this->serviceName]);
    }

    /**
     * Ensure service record exists in database
     */
    private function ensureServiceRecord()
    {
        $stmt = $this->pdo->prepare("
            INSERT IGNORE INTO circuit_breaker_state (service_name, state, failure_count, updated_at)
            VALUES (?, ?, 0, NOW())
        ");
        $stmt->execute([$this->serviceName, self::STATE_CLOSED]);
    }

    /**
     * Get circuit breaker status for monitoring
     *
     * @return array Status information
     */
    public function getStatus()
    {
        $state = $this->getState();

        return [
            'service_name' => $this->serviceName,
            'state' => $state['state'],
            'failure_count' => $state['failure_count'],
            'success_count' => $state['success_count'],
            'threshold' => $this->failureThreshold,
            'timeout_seconds' => $this->timeout,
            'last_failure' => $state['last_failure_time'],
            'last_success' => $state['last_success_time'],
            'circuit_opened_at' => $state['circuit_opened_at'],
            'next_retry_at' => $state['next_retry_at']
        ];
    }

    /**
     * Manually reset circuit breaker to closed state
     * Useful for admin tools or emergency recovery
     */
    public function forceClose()
    {
        flog(LEVEL_WARNING, "Circuit breaker manually forced closed for {$this->serviceName}", 'circuit_breaker');
        $this->transitionToClosed();
    }

    /**
     * Manually open circuit breaker
     * Useful for planned maintenance
     */
    public function forceOpen()
    {
        flog(LEVEL_WARNING, "Circuit breaker manually forced open for {$this->serviceName}", 'circuit_breaker');
        $this->transitionToOpen(0);
    }
}
