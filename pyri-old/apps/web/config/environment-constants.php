<?php
/**
 * Environment-based Constants
 * Centralizes all environment-specific constants for easy access
 */

require_once __DIR__ . '/environment.php';

/**
 * Safe error reporting level parser - replaces dangerous eval()
 * @param string $levelString Pipe-separated error level names
 * @return int Combined error reporting level
 */
function parseErrorReportingLevel($levelString) {
    $validLevels = [
        'E_ERROR' => E_ERROR,
        'E_WARNING' => E_WARNING,
        'E_PARSE' => E_PARSE,
        'E_NOTICE' => E_NOTICE,
        'E_CORE_ERROR' => E_CORE_ERROR,
        'E_CORE_WARNING' => E_CORE_WARNING,
        'E_COMPILE_ERROR' => E_COMPILE_ERROR,
        'E_COMPILE_WARNING' => E_COMPILE_WARNING,
        'E_USER_ERROR' => E_USER_ERROR,
        'E_USER_WARNING' => E_USER_WARNING,
        'E_USER_NOTICE' => E_USER_NOTICE,
        'E_STRICT' => E_STRICT,
        'E_RECOVERABLE_ERROR' => E_RECOVERABLE_ERROR,
        'E_DEPRECATED' => E_DEPRECATED,
        'E_USER_DEPRECATED' => E_USER_DEPRECATED,
        'E_ALL' => E_ALL
    ];
    
    $levels = array_map('trim', explode('|', $levelString));
    $result = 0;
    
    foreach ($levels as $level) {
        if (isset($validLevels[$level])) {
            $result |= $validLevels[$level];
        }
    }
    
    return $result ?: E_ERROR | E_WARNING | E_PARSE; // Default fallback
}

// Application Constants
define('APP_ENV', Environment::get('APP_ENV', 'development'));
define('APP_DEBUG', Environment::get('APP_DEBUG', false));
define('IS_DEVELOPMENT', Environment::isDevelopment());
define('IS_LOCAL', Environment::isLocal());
define('IS_PRODUCTION', Environment::isProduction());

// Database Constants
define('DB_HOST', Environment::get('DB_HOST', 'localhost'));
define('DB_PORT', Environment::get('DB_PORT', 3306));
define('DB_NAME', Environment::get('DB_NAME', 'pyri'));
define('DB_USER', Environment::get('DB_USER', 'root'));
define('DB_PASSWORD', Environment::get('DB_PASSWORD', ''));

// API Constants
define('API_BASE_URL', Environment::get('API_BASE_URL', 'http://localhost/api/'));
define('API_RATE_LIMIT_MULTIPLIER', Environment::get('API_RATE_LIMIT_MULTIPLIER', 1));
define('API_TIMEOUT', Environment::get('API_TIMEOUT', 10000));

// Reading Analytics Constants
define('READING_THROTTLE_MULTIPLIER', Environment::get('READING_THROTTLE_MULTIPLIER', 1));
define('READING_ANALYTICS_DEBUG', Environment::get('READING_ANALYTICS_DEBUG', false));
define('READING_PROGRESS_INTERVAL', Environment::get('READING_PROGRESS_INTERVAL', 5000));

// AI/ML Constants
// NeuronAI uses provider-specific API keys (OpenAI, Anthropic, etc.)
// No separate NEURON_AI_API_KEY service exists
define('NEURON_AI_CHAT_MODEL', Environment::get('NEURON_AI_CHAT_MODEL', 'gpt-4o-mini'));
define('NEURON_AI_EMBEDDING_MODEL', Environment::get('NEURON_AI_EMBEDDING_MODEL', 'text-embedding-3-small'));

// Journey 2 DSPy Microservice Constants
define('DSPY_SERVICE_URL', Environment::get('DSPY_SERVICE_URL', 'http://ai-2026-claude:8001'));

// Gutendex API Constants (Project Gutenberg integration)
define('GUTENDEX_API_URL', Environment::get('GUTENDEX_API_URL', 'http://gutendex-service:8000/books'));

// Socket.IO Server Constants (DEPRECATED - Socket.IO removed from Pyri)
// For local/Docker: http://localhost:3005
// For production: wss://yourdomain.com (proxied through Apache)
define('SOCKET_SERVER_URL', Environment::get('SOCKET_SERVER_URL', null));
define('SOCKETIO_ENABLED', Environment::get('SOCKETIO_ENABLED', false));

// UI Constants
define('CONSOLE_LOGGING_ENABLED', Environment::get('CONSOLE_LOGGING_ENABLED', false));
define('DEBUG_PANELS_ENABLED', Environment::get('DEBUG_PANELS_ENABLED', false));
define('SHOW_TEST_DATA', Environment::get('SHOW_TEST_DATA', false));

// Security Constants
define('CORS_ALLOW_ALL', Environment::get('CORS_ALLOW_ALL', false));
define('AUTH_BYPASS_ENABLED', Environment::get('AUTH_BYPASS_ENABLED', false));
define('SESSION_LIFETIME', Environment::get('SESSION_LIFETIME', 3600));

// Test Authentication Constants (Development/Test Only)
// CRITICAL: Must be explicitly enabled in .env with TEST_USER_ENABLED=true
define('TEST_USER_ENABLED', Environment::get('TEST_USER_ENABLED', false));
define('TEST_USER_ID', Environment::get('TEST_USER_ID', 1));
define('TEST_USER_EMAIL', Environment::get('TEST_USER_EMAIL', 'puppeteer@test.local'));
define('TEST_USER_COGNITO_SUB', Environment::get('TEST_USER_COGNITO_SUB', 'test-sub-12345'));
define('TEST_USER_SESSION_TOKEN', Environment::get('TEST_USER_SESSION_TOKEN', 'test-jwt-token-for-puppeteer'));

// Queue Worker Retry Configuration
// Tiered retry limits based on job priority
define('QUEUE_RETRY_MAX_CRITICAL', Environment::get('QUEUE_RETRY_MAX_CRITICAL', 10));  // Book embeddings (must succeed)
define('QUEUE_RETRY_MAX_HIGH', Environment::get('QUEUE_RETRY_MAX_HIGH', 7));           // Delete/restore operations
define('QUEUE_RETRY_MAX_NORMAL', Environment::get('QUEUE_RETRY_MAX_NORMAL', 5));       // Batch imports, writing projects
define('QUEUE_RETRY_MAX_LOW', Environment::get('QUEUE_RETRY_MAX_LOW', 3));             // Individual highlights

// Exponential backoff configuration
define('QUEUE_BACKOFF_BASE_SECONDS', Environment::get('QUEUE_BACKOFF_BASE_SECONDS', 10));      // Base delay: 10 seconds
define('QUEUE_BACKOFF_MAX_SECONDS', Environment::get('QUEUE_BACKOFF_MAX_SECONDS', 1800));      // Max delay: 30 minutes
define('QUEUE_BACKOFF_JITTER_ENABLED', Environment::get('QUEUE_BACKOFF_JITTER_ENABLED', true)); // Add random jitter to prevent thundering herd

// Circuit Breaker Configuration
define('CIRCUIT_BREAKER_ENABLED', Environment::get('CIRCUIT_BREAKER_ENABLED', true));                        // Enable circuit breaker pattern
define('CIRCUIT_BREAKER_FAILURE_THRESHOLD', Environment::get('CIRCUIT_BREAKER_FAILURE_THRESHOLD', 5));       // Failures before opening circuit
define('CIRCUIT_BREAKER_TIMEOUT_SECONDS', Environment::get('CIRCUIT_BREAKER_TIMEOUT_SECONDS', 300));         // Timeout before half-open (5 minutes)
define('CIRCUIT_BREAKER_HALF_OPEN_MAX_CALLS', Environment::get('CIRCUIT_BREAKER_HALF_OPEN_MAX_CALLS', 3));  // Test calls in half-open state

// Feature Flags
define('FEATURE_READING_ANALYTICS', Environment::get('FEATURE_READING_ANALYTICS', true));
define('FEATURE_AI_NOTES', Environment::get('FEATURE_AI_NOTES', true));
define('FEATURE_READING_GOALS', Environment::get('FEATURE_READING_GOALS', true));
define('FEATURE_SPACED_REPETITION', Environment::get('FEATURE_SPACED_REPETITION', true));

// Development Tools Constants
define('SQL_QUERY_LOGGING', Environment::get('SQL_QUERY_LOGGING', false));
define('API_ACCESS_LOGGING', Environment::get('API_ACCESS_LOGGING', true));
define('ERROR_DISPLAY', Environment::get('ERROR_DISPLAY', false));
// Convert string error reporting level to integer constant
$errorReportingValue = Environment::get('ERROR_REPORTING', E_ERROR | E_WARNING | E_PARSE);
if (is_string($errorReportingValue)) {
    // Convert string constants to actual PHP constants
    switch ($errorReportingValue) {
        case 'E_ALL':
            $errorReportingValue = E_ALL;
            break;
        case 'E_ERROR':
            $errorReportingValue = E_ERROR;
            break;
        case 'E_WARNING':
            $errorReportingValue = E_WARNING;
            break;
        case 'E_PARSE':
            $errorReportingValue = E_PARSE;
            break;
        case 'E_NOTICE':
            $errorReportingValue = E_NOTICE;
            break;
        default:
            // Safe error reporting level mapping for pipe-separated values
            if (strpos($errorReportingValue, '|') !== false) {
                $errorReportingValue = parseErrorReportingLevel($errorReportingValue);
            } else {
                // Default fallback
                $errorReportingValue = E_ERROR | E_WARNING | E_PARSE;
            }
            break;
    }
}
define('ERROR_REPORTING_LEVEL', $errorReportingValue);

// Apply PHP configuration based on environment
if (ERROR_DISPLAY) {
    ini_set('display_errors', 1);
} else {
    ini_set('display_errors', 0);
}

error_reporting(ERROR_REPORTING_LEVEL);

// Helper functions for environment checks
function isDevEnvironment() {
    return IS_DEVELOPMENT;
}

function isProdEnvironment() {
    return IS_PRODUCTION;
}

function isDebugMode() {
    return APP_DEBUG;
}

function getEnvVar($key, $default = null) {
    return Environment::get($key, $default);
}