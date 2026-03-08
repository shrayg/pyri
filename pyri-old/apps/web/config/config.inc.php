<?php
// Load environment configuration first
require_once __DIR__ . '/environment-constants.php';

// Only set HTTP headers when not running in CLI mode
if (php_sapi_name() !== 'cli') {
    header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
    header("Cache-Control: post-check=0, pre-check=0", false);
    header("Pragma: no-cache");
}
define('STARTMILLIS', microtime(true));
date_default_timezone_set('Europe/Prague');

// Enable error reporting for development
if (IS_DEVELOPMENT) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
} else {
    error_reporting(E_ERROR | E_WARNING | E_PARSE);
    ini_set('display_errors', '0');
}

// Initialize Sentry error monitoring (if DSN configured)
$sentryDsn = Environment::get('SENTRY_DSN', '');
if (!empty($sentryDsn) && !defined('TESTING')) {
    $autoloader = __DIR__ . '/../vendor/autoload.php';
    if (file_exists($autoloader)) {
        require_once $autoloader;
        \Sentry\init([
            'dsn' => $sentryDsn,
            'environment' => Environment::get('SENTRY_ENVIRONMENT', APP_ENV),
            'traces_sample_rate' => (float) Environment::get('SENTRY_TRACES_SAMPLE_RATE', 1.0),
            'profiles_sample_rate' => (float) Environment::get('SENTRY_PROFILES_SAMPLE_RATE', 1.0),
            'send_default_pii' => true,
            'enable_logs' => true,
        ]);
    }
}

// Use environment-based configuration
define('WEB_SERVER', 'http://localhost/');
define('MYSQL_SERVER_ADDRESS', DB_HOST . ':' . DB_PORT);
define('MYSQL_USERNAME', DB_USER);
define('MYSQL_PASSWORD', DB_PASSWORD);
define('MYSQL_DATABASE', DB_NAME);
define('MAX_TIME', "30");
define('DEBUG', APP_DEBUG);
define('DEBUG_DB', SQL_QUERY_LOGGING);
define('DEBUG_INSTANCE', '' . round(microtime(true) * 10));

define('LEVEL_DEBUG', 100);
define('LEVEL_INFO', 150);
define('LEVEL_WARNING', 200);
define('LEVEL_ERROR', 300);
define('LEVEL_FATAL', 400);
define('LEVEL_BUSINESS', 999);
define('LOG_LEVEL', IS_DEVELOPMENT ? LEVEL_DEBUG : LEVEL_WARNING);

// Cache busting version - update this when JS/CSS files change
define('ASSET_VERSION', time()); // In development, always bust cache
// For production, use: define('ASSET_VERSION', '1.0.1'); // Update manually when assets change

// Book storage directory constants
define('BOOKS_BASE_DIR', __DIR__ . '/../books');
define('BOOKS_PUBLIC_DIR', BOOKS_BASE_DIR . '/public');
define('BOOKS_USER_UPLOADS_DIR', BOOKS_BASE_DIR . '/user_uploads');

// Profile completion constants
define('PROFILE_COMPLETION_STEPS', 3);
define('PROFILE_STEP_PERSONAL_GOALS', 1);
define('PROFILE_STEP_COGNITIVE_DOMAINS', 2);
define('PROFILE_STEP_FINAL_SETUP', 3);

$GLOBALS['dbQueryNo'] = 0;
define('IP', getClientIp());

// Logging function with rotation
function flog($level, $message, $type = 'general')
{
    if ($level < LOG_LEVEL) return;

    // Check if logging is enabled for this type
    switch ($type) {
        case 'sql':
        case 'SQL':
            if (!SQL_QUERY_LOGGING) return;
            $logFile = __DIR__ . '/../log/sql.log';
            break;
        case 'api':
        case 'API':
            if (!API_ACCESS_LOGGING) return;
            $logFile = __DIR__ . '/../log/api-access.log';
            break;
        case 'performance':
            $logFile = __DIR__ . '/../log/performance.log';
            break;
        case 'pkg':
            $logFile = __DIR__ . '/../log/pkg.log';
            break;
        case 'queue':
            $logFile = __DIR__ . '/../log/queue.log';
            break;
        case 'embedding':
            $logFile = __DIR__ . '/../log/embedding.log';
            break;
        case 'auth':
            $logFile = __DIR__ . '/../log/auth.log';
            break;
        case 'security':
            $logFile = __DIR__ . '/../log/security.log';
            break;
        case 'general':
        default:
            // Only actual errors go to api-error.log
            if ($level >= LEVEL_ERROR) {
                $logFile = __DIR__ . '/../log/api-error.log';
            } else {
                $logFile = __DIR__ . '/../log/general.log';
            }
    }

    $timestamp = date('Y-m-d H:i:s');
    $logMessage = "[{$timestamp}] [{$type}] {$message}" . PHP_EOL;

    // Ensure log directory exists with proper permissions
    $logDir = dirname($logFile);
    if (!is_dir($logDir)) {
        if (!mkdir($logDir, 0777, true)) {
            error_log("Failed to create log directory: $logDir");
            return;
        }
    }

    if (!file_exists($logFile)) {
        if (!touch($logFile)) {
            error_log("Failed to create log file: $logFile");
            return;
        }
        chmod($logFile, 0777);
    }

    // Check for log rotation (10MB max file size)
    if (file_exists($logFile) && filesize($logFile) > 10 * 1024 * 1024) {
        rotateLogFile($logFile);
    }

    // Write log message with error handling
    if (file_put_contents($logFile, $logMessage, FILE_APPEND | LOCK_EX) === false) {
        error_log("Failed to write to log file: $logFile - Message: $message");
    }

    // Also write structured JSON log for machine parsing
    flog_structured($level, $message, $type);

    // Send errors and fatals to Sentry
    if ($level >= LEVEL_ERROR && function_exists('\Sentry\captureMessage')) {
        try {
            $sentryLevel = $level >= LEVEL_FATAL
                ? \Sentry\Severity::fatal()
                : \Sentry\Severity::error();
            \Sentry\captureMessage("[{$type}] {$message}", $sentryLevel);
        } catch (\Throwable $e) {
            // Never let Sentry failure break logging
        }
    }
}

/**
 * Write a structured JSON log entry alongside text logs.
 * Enables request tracing via request_id across all log types.
 */
function flog_structured($level, $message, $type, $context = [])
{
    static $requestId = null;
    if ($requestId === null) {
        $requestId = $_SERVER['HTTP_X_REQUEST_ID'] ?? uniqid('req_');
    }

    $levelNames = [
        LEVEL_DEBUG => 'DEBUG',
        LEVEL_INFO => 'INFO',
        LEVEL_WARNING => 'WARNING',
        LEVEL_ERROR => 'ERROR',
        LEVEL_FATAL => 'FATAL',
        LEVEL_BUSINESS => 'BUSINESS',
    ];

    $entry = [
        'timestamp' => date('c'),
        'level' => $levelNames[$level] ?? 'UNKNOWN',
        'level_code' => $level,
        'type' => $type,
        'message' => $message,
        'request_id' => $requestId,
    ];
    if (!empty($context)) {
        $entry['context'] = $context;
    }
    if (isset($_SERVER['REQUEST_URI'])) {
        $entry['uri'] = $_SERVER['REQUEST_URI'];
    }

    $structuredLogFile = __DIR__ . '/../log/structured.jsonl';
    $logDir = dirname($structuredLogFile);
    if (!is_dir($logDir)) {
        mkdir($logDir, 0777, true);
    }

    // Rotate at 10MB
    if (file_exists($structuredLogFile) && filesize($structuredLogFile) > 10 * 1024 * 1024) {
        rotateLogFile($structuredLogFile);
    }

    file_put_contents($structuredLogFile, json_encode($entry) . "\n", FILE_APPEND | LOCK_EX);
}

// Log rotation function
function rotateLogFile($logFile)
{
    $logDir = dirname($logFile);
    $logName = basename($logFile);
    $timestamp = date('Y-m-d_H-i-s');
    
    // Move current log to archive
    $archiveFile = $logDir . '/' . pathinfo($logName, PATHINFO_FILENAME) . '_' . $timestamp . '.log';
    
    if (rename($logFile, $archiveFile)) {
        // Compress the archived log file if gzip is available
        if (function_exists('gzencode') && extension_loaded('zlib')) {
            $compressed = gzencode(file_get_contents($archiveFile));
            if ($compressed !== false) {
                file_put_contents($archiveFile . '.gz', $compressed);
                unlink($archiveFile); // Remove uncompressed version
            }
        }
        
        // Clean up old log files (keep only last 30 days)
        cleanupOldLogs($logDir, pathinfo($logName, PATHINFO_FILENAME));
        
        // Create new log file
        touch($logFile);
        chmod($logFile, 0777);
    }
}

// Clean up old log files
function cleanupOldLogs($logDir, $logPrefix)
{
    $cutoffTime = time() - (30 * 24 * 3600); // 30 days ago
    
    if ($handle = opendir($logDir)) {
        while (false !== ($entry = readdir($handle))) {
            if (strpos($entry, $logPrefix . '_') === 0 && 
                (substr($entry, -4) === '.log' || substr($entry, -7) === '.log.gz')) {
                
                $filePath = $logDir . '/' . $entry;
                if (filemtime($filePath) < $cutoffTime) {
                    unlink($filePath);
                }
            }
        }
        closedir($handle);
    }
}

// Get client IP function
function getClientIp()
{
    $ipKeys = ['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CLIENT_IP', 'REMOTE_ADDR'];
    foreach ($ipKeys as $key) {
        if (!empty($_SERVER[$key])) {
            $ips = explode(',', $_SERVER[$key]);
            return trim($ips[0]);
        }
    }
    return '0.0.0.0';
}

// Function to get stack trace for debugging
function txtTrace()
{
    $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 5);
    $result = '';
    foreach ($trace as $item) {
        if (isset($item['file']) && isset($item['line'])) {
            $result .= basename($item['file']) . ':' . $item['line'] . ';';
        }
    }
    return $result;
}

// Function to calculate profile completion percentage
function calculateProfileCompletionPercentage($completedSteps)
{
    if ($completedSteps <= 0) return 0;
    if ($completedSteps >= PROFILE_COMPLETION_STEPS) return 100;

    return round(($completedSteps / PROFILE_COMPLETION_STEPS) * 100);
}

// Function to create user upload directory with proper permissions
function createUserUploadDirectory($userId)
{
    $userDir = BOOKS_USER_UPLOADS_DIR . "/user{$userId}/";

    if (!is_dir($userDir)) {
        if (!mkdir($userDir, 0777, true)) {
            throw new Exception("Failed to create user upload directory for user {$userId}");
        }
        chmod($userDir, 0777); // Ensure proper permissions
    }

    return $userDir;
}

// Function to create any directory with proper permissions
function createDirectoryWithPermissions($path, $permissions = 0777)
{
    if (!is_dir($path)) {
        if (!mkdir($path, $permissions, true)) {
            throw new Exception("Failed to create directory: {$path}");
        }
        chmod($path, $permissions); // Ensure proper permissions
    }

    return $path;
}

// Function to update user profile completion
function updateUserProfileCompletion($userId, $step)
{
    require_once(__DIR__ . '/../api/shared/db.inc.php');

    // Calculate the percentage for this step
    $newPercentage = calculateProfileCompletionPercentage($step);

    // Get current completion percentage
    $currentCompletion = sqlSelect1("SELECT profile_completion FROM users WHERE id = ?", 'i', [$userId]);
    $currentPercentage = $currentCompletion ? (int)$currentCompletion['profile_completion'] : 0;

    // Only update if this step represents higher completion
    if ($newPercentage > $currentPercentage) {
        sqlQuery("UPDATE users SET profile_completion = ? WHERE id = ?", 'ii', [$newPercentage, $userId]);
        return $newPercentage;
    }

    return $currentPercentage;
}
