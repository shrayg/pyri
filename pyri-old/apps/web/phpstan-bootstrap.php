<?php
/**
 * PHPStan bootstrap file.
 * Loads config so PHPStan can discover global constants and functions.
 */

// Load environment constants
require_once __DIR__ . '/config/environment-constants.php';

// Define constants that PHPStan needs to know about
if (!defined('LEVEL_DEBUG')) {
    define('LEVEL_DEBUG', 100);
    define('LEVEL_INFO', 150);
    define('LEVEL_WARNING', 200);
    define('LEVEL_ERROR', 300);
    define('LEVEL_FATAL', 400);
    define('LEVEL_BUSINESS', 999);
    define('LOG_LEVEL', LEVEL_DEBUG);
}

if (!defined('STARTMILLIS')) {
    define('STARTMILLIS', microtime(true));
}

if (!defined('WEB_SERVER')) {
    define('WEB_SERVER', 'http://localhost/');
}

if (!defined('MAX_TIME')) {
    define('MAX_TIME', '30');
}

if (!defined('DEBUG')) {
    define('DEBUG', true);
}

if (!defined('DEBUG_DB')) {
    define('DEBUG_DB', false);
}

if (!defined('BOOKS_BASE_DIR')) {
    define('BOOKS_BASE_DIR', __DIR__ . '/books');
    define('BOOKS_PUBLIC_DIR', BOOKS_BASE_DIR . '/public');
    define('BOOKS_USER_UPLOADS_DIR', BOOKS_BASE_DIR . '/user_uploads');
}

if (!defined('ASSET_VERSION')) {
    define('ASSET_VERSION', '1.0.0');
}

if (!defined('IP')) {
    define('IP', '127.0.0.1');
}

if (!defined('DEBUG_INSTANCE')) {
    define('DEBUG_INSTANCE', '0');
}

// Stub for global functions that PHPStan needs
if (!function_exists('flog')) {
    function flog($level, $message, $type = 'general') {}
}

if (!function_exists('flog_structured')) {
    function flog_structured($level, $message, $type, $context = []) {}
}

if (!function_exists('getClientIp')) {
    function getClientIp(): string { return '127.0.0.1'; }
}

if (!function_exists('rotateLogFile')) {
    function rotateLogFile(string $logFile): void {}
}
