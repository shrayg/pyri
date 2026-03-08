<?php
require_once __DIR__ . '/../config/environment.php';
require_once __DIR__ . '/shared/http-methods.inc.php';

// Set headers
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle CORS preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit();
}

// Only allow GET requests for retrieving environment config (RESTful)
requireGetMethod();

// Start output buffering
ob_start();

try {
    // Get safe configuration for frontend
    $safeConfig = Environment::getSafeConfig();
    
    // Add computed values
    $safeConfig['computed'] = [
        'isDevelopment' => Environment::isDevelopment(),
        'isProduction' => Environment::isProduction(),
        'isDebug' => Environment::isDebug()
    ];
    
    // Log API access
    if (Environment::get('API_ACCESS_LOGGING', true)) {
        $logEntry = sprintf(
            "[%s] %s %s - Environment: %s\n",
            date('Y-m-d H:i:s'),
            $_SERVER['REQUEST_METHOD'] ?? 'CLI',
            $_SERVER['REQUEST_URI'] ?? '/api/environment-config',
            Environment::get('APP_ENV', 'unknown')
        );
        file_put_contents(__DIR__ . '/../log/api-access.log', $logEntry, FILE_APPEND);
    }
    
    // Send response
    header('Content-Type: application/json');
    echo json_encode([
        'success' => true,
        'data' => $safeConfig,
        'timestamp' => time()
    ]);
    
} catch (Exception $e) {
    // Log error
    if (Environment::get('API_ACCESS_LOGGING', true)) {
        $errorLog = sprintf(
            "[%s] ERROR in environment-config.php: %s\n",
            date('Y-m-d H:i:s'),
            $e->getMessage()
        );
        file_put_contents(__DIR__ . '/../log/api-error.log', $errorLog, FILE_APPEND);
    }
    
    // Send error response
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode([
        'success' => false,
        'error' => Environment::isDevelopment() ? $e->getMessage() : 'Failed to load configuration',
        'timestamp' => time()
    ]);
}

// End output buffering and send output
ob_end_flush();