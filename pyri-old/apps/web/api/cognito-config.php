<?php
/**
 * Cognito Configuration API Endpoint
 * 
 * Provides frontend with environment-specific Cognito configuration
 * Avoids hardcoding URLs in JavaScript
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../config/cognito.inc.php';
require_once __DIR__ . '/../config/config.inc.php';

// Check if test mode is enabled
$testUserEnabled = $_ENV['TEST_USER_ENABLED'] ?? getenv('TEST_USER_ENABLED') ?: false;
$testUserEnabled = filter_var($testUserEnabled, FILTER_VALIDATE_BOOLEAN);

try {
    // Use Cognito-specific URLs based on environment
    $base_url = COGNITO_DOMAIN;
    
    // Determine environment name for frontend
    $environment = 'production';
    if (strpos(COGNITO_DOMAIN, 'localhost:8080') !== false) {
        $environment = 'development';
    } elseif (strpos(COGNITO_DOMAIN, 'localhost') !== false) {
        $environment = 'local';
    }
    
    // Build configuration response
    $config = [
        'success' => true,
        'data' => [
            'authority' => COGNITO_ISSUER,
            'client_id' => COGNITO_CLIENT_ID,
            'redirect_uri' => COGNITO_REDIRECT_URI,
            'post_logout_redirect_uri' => COGNITO_LOGOUT_URI,
            'silent_redirect_uri' => COGNITO_SILENT_REFRESH_URI,
            'response_type' => 'code',
            'scope' => 'openid email',
            'response_mode' => 'query',
            'hosted_ui_domain' => COGNITO_HOSTED_UI_DOMAIN,
            'base_url' => $base_url,
            'environment' => $environment,
            'test_mode' => $testUserEnabled
        ]
    ];
    
    echo json_encode($config, JSON_PRETTY_PRINT);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Configuration error',
        'message' => 'Failed to load Cognito configuration'
    ], JSON_PRETTY_PRINT);
}