<?php
/**
 * Error Classification Utility for Queue Worker Retry Logic
 *
 * Classifies exceptions from microservice calls to determine:
 * - Whether to retry the operation
 * - Whether the error affects circuit breaker state
 * - What backoff multiplier to apply
 *
 * Usage:
 *   $classification = ErrorClassifier::classify($exception);
 *   if ($classification['should_retry']) {
 *       $delay = calculateRetryDelay($retryCount) * $classification['backoff_multiplier'];
 *       // Schedule retry...
 *   }
 */

class ErrorClassifier
{
    // Error categories
    const RETRYABLE = 'retryable';           // Retry with backoff
    const NON_RETRYABLE = 'non_retryable';   // Don't retry (permanent failure)
    const CIRCUIT_BREAKER = 'circuit_breaker'; // Count towards circuit breaker

    /**
     * Classify error and determine retry strategy
     *
     * @param Exception $e Exception thrown by microservice call
     * @return array Classification result with keys:
     *   - category: string (retryable|non_retryable|circuit_breaker)
     *   - should_retry: bool
     *   - affects_circuit: bool
     *   - reason: string
     *   - backoff_multiplier: float
     */
    public static function classify($e)
    {
        $statusCode = null;
        $message = $e->getMessage();

        // Extract HTTP status code from Guzzle exceptions
        if ($e instanceof GuzzleHttp\Exception\RequestException && $e->hasResponse()) {
            $statusCode = $e->getResponse()->getStatusCode();
        }

        // Connection errors - retryable, affects circuit breaker
        if ($e instanceof GuzzleHttp\Exception\ConnectException) {
            return [
                'category' => self::CIRCUIT_BREAKER,
                'should_retry' => true,
                'affects_circuit' => true,
                'reason' => 'Connection timeout or network error',
                'backoff_multiplier' => 1.0 // Normal backoff
            ];
        }

        // Timeout errors - retryable, affects circuit breaker
        if (stripos($message, 'timeout') !== false || stripos($message, 'timed out') !== false) {
            return [
                'category' => self::CIRCUIT_BREAKER,
                'should_retry' => true,
                'affects_circuit' => true,
                'reason' => 'Request timeout',
                'backoff_multiplier' => 1.0
            ];
        }

        // HTTP status code classification
        if ($statusCode !== null) {
            return self::classifyHttpStatus($statusCode, $message);
        }

        // Default: retryable with normal backoff
        return [
            'category' => self::RETRYABLE,
            'should_retry' => true,
            'affects_circuit' => false,
            'reason' => 'Unknown error: ' . substr($message, 0, 100),
            'backoff_multiplier' => 1.0
        ];
    }

    /**
     * Classify HTTP status codes
     *
     * @param int $statusCode HTTP status code
     * @param string $message Error message
     * @return array Classification result
     */
    private static function classifyHttpStatus($statusCode, $message)
    {
        // 400 Bad Request - validation error, don't retry
        if ($statusCode === 400) {
            return [
                'category' => self::NON_RETRYABLE,
                'should_retry' => false,
                'affects_circuit' => false,
                'reason' => 'Invalid request data (400)',
                'backoff_multiplier' => 0
            ];
        }

        // 401 Unauthorized - auth error, don't retry
        if ($statusCode === 401) {
            return [
                'category' => self::NON_RETRYABLE,
                'should_retry' => false,
                'affects_circuit' => false,
                'reason' => 'Authentication failed (401)',
                'backoff_multiplier' => 0
            ];
        }

        // 403 Forbidden - permission error, don't retry
        if ($statusCode === 403) {
            return [
                'category' => self::NON_RETRYABLE,
                'should_retry' => false,
                'affects_circuit' => false,
                'reason' => 'Permission denied (403)',
                'backoff_multiplier' => 0
            ];
        }

        // 404 Not Found - check if it's "book not found" (timing issue)
        if ($statusCode === 404) {
            if (self::isBookNotFoundError($message)) {
                // Book not uploaded yet - retryable with longer delay
                return [
                    'category' => self::RETRYABLE,
                    'should_retry' => true,
                    'affects_circuit' => false,
                    'reason' => 'Book not yet uploaded to microservice',
                    'backoff_multiplier' => 2.0 // Double the backoff delay
                ];
            } else {
                // Other 404 - permanent failure
                return [
                    'category' => self::NON_RETRYABLE,
                    'should_retry' => false,
                    'affects_circuit' => false,
                    'reason' => 'Resource not found (404)',
                    'backoff_multiplier' => 0
                ];
            }
        }

        // 422 Unprocessable Entity - validation error, don't retry
        if ($statusCode === 422) {
            return [
                'category' => self::NON_RETRYABLE,
                'should_retry' => false,
                'affects_circuit' => false,
                'reason' => 'Validation failed (422)',
                'backoff_multiplier' => 0
            ];
        }

        // 429 Too Many Requests - retryable with longer backoff
        if ($statusCode === 429) {
            return [
                'category' => self::RETRYABLE,
                'should_retry' => true,
                'affects_circuit' => false,
                'reason' => 'Rate limit exceeded (429)',
                'backoff_multiplier' => 3.0 // Triple the backoff delay
            ];
        }

        // 500 Internal Server Error - retryable, affects circuit
        if ($statusCode === 500) {
            return [
                'category' => self::CIRCUIT_BREAKER,
                'should_retry' => true,
                'affects_circuit' => true,
                'reason' => 'Server error (500)',
                'backoff_multiplier' => 1.0
            ];
        }

        // 502 Bad Gateway - retryable, affects circuit
        if ($statusCode === 502) {
            return [
                'category' => self::CIRCUIT_BREAKER,
                'should_retry' => true,
                'affects_circuit' => true,
                'reason' => 'Bad gateway (502)',
                'backoff_multiplier' => 1.0
            ];
        }

        // 503 Service Unavailable - retryable, affects circuit strongly
        if ($statusCode === 503) {
            return [
                'category' => self::CIRCUIT_BREAKER,
                'should_retry' => true,
                'affects_circuit' => true,
                'reason' => 'Service unavailable (503)',
                'backoff_multiplier' => 1.5 // Longer backoff for service issues
            ];
        }

        // 504 Gateway Timeout - retryable, affects circuit
        if ($statusCode === 504) {
            return [
                'category' => self::CIRCUIT_BREAKER,
                'should_retry' => true,
                'affects_circuit' => true,
                'reason' => 'Gateway timeout (504)',
                'backoff_multiplier' => 1.0
            ];
        }

        // 5xx Server Errors (catch-all) - retryable, affects circuit
        if ($statusCode >= 500 && $statusCode < 600) {
            return [
                'category' => self::CIRCUIT_BREAKER,
                'should_retry' => true,
                'affects_circuit' => true,
                'reason' => "Server error ({$statusCode})",
                'backoff_multiplier' => 1.0
            ];
        }

        // 4xx Client Errors (catch-all) - generally non-retryable
        if ($statusCode >= 400 && $statusCode < 500) {
            return [
                'category' => self::NON_RETRYABLE,
                'should_retry' => false,
                'affects_circuit' => false,
                'reason' => "Client error ({$statusCode})",
                'backoff_multiplier' => 0
            ];
        }

        // Unknown status code - default to retryable
        return [
            'category' => self::RETRYABLE,
            'should_retry' => true,
            'affects_circuit' => false,
            'reason' => "HTTP {$statusCode}",
            'backoff_multiplier' => 1.0
        ];
    }

    /**
     * Check if error is a "book not found" timing issue
     *
     * @param string $message Error message
     * @return bool True if error is book not found
     */
    private static function isBookNotFoundError($message)
    {
        $lowerMessage = strtolower($message);

        // Check for common "book not found" patterns
        $patterns = [
            'book not found',
            'book does not exist',
            'book' . '.*' . 'not found',
            'no book with id',
            'could not find book'
        ];

        foreach ($patterns as $pattern) {
            if (preg_match('/' . $pattern . '/i', $lowerMessage)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Format classification result for logging
     *
     * @param array $classification Classification result from classify()
     * @return string Formatted log message
     */
    public static function formatForLog($classification)
    {
        $retryStatus = $classification['should_retry'] ? 'WILL RETRY' : 'NO RETRY';
        $circuitStatus = $classification['affects_circuit'] ? '(affects circuit)' : '';

        return sprintf(
            "[%s] %s %s - backoff: %.1fx",
            strtoupper($classification['category']),
            $retryStatus,
            $circuitStatus,
            $classification['backoff_multiplier']
        );
    }
}
