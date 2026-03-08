<?php
/**
 * AWS Cognito Configuration
 * 
 * Configuration for AWS Cognito authentication integration
 * Used by Token-to-Session hybrid authentication system
 */

// Load environment configuration
require_once __DIR__ . '/environment.php';
Environment::load();

// Cognito User Pool Configuration
define('COGNITO_REGION', 'eu-north-1');
// Get environment variables - NO FALLBACKS for security
$userPoolId = $_ENV['COGNITO_USER_POOL_ID'] ?? getenv('COGNITO_USER_POOL_ID') ?: null;
$clientId = $_ENV['COGNITO_CLIENT_ID'] ?? getenv('COGNITO_CLIENT_ID') ?: null;

// Check if test mode is enabled (for local development without Cognito)
$testUserEnabled = $_ENV['TEST_USER_ENABLED'] ?? getenv('TEST_USER_ENABLED') ?: false;
$testUserEnabled = filter_var($testUserEnabled, FILTER_VALIDATE_BOOLEAN);
$appEnv = $_ENV['APP_ENV'] ?? getenv('APP_ENV') ?: 'production';

// Allow missing Cognito credentials in development with test mode enabled
if ((!$userPoolId || !$clientId) && (!$testUserEnabled || $appEnv === 'production')) {
    throw new Exception('COGNITO_USER_POOL_ID and COGNITO_CLIENT_ID environment variables must be set');
}

// Use test credentials if Cognito credentials not provided and test mode is enabled
if ((!$userPoolId || !$clientId) && $testUserEnabled && $appEnv !== 'production') {
    $userPoolId = 'test-pool-id';
    $clientId = 'test-client-id';
}

define('COGNITO_USER_POOL_ID', $userPoolId);
define('COGNITO_CLIENT_ID', $clientId);

// OIDC Endpoints
define('COGNITO_ISSUER', 'https://cognito-idp.' . COGNITO_REGION . '.amazonaws.com/' . COGNITO_USER_POOL_ID);
define('COGNITO_JWKS_URI', COGNITO_ISSUER . '/.well-known/jwks.json');
define('COGNITO_TOKEN_ENDPOINT', COGNITO_ISSUER . '/oauth2/token');

// Get base URL from environment variable with fallback
$base_url = $_ENV['BASE_URL'] ?? getenv('BASE_URL');

// Fallback to dynamic detection if BASE_URL is not set
if (!$base_url) {
    $http_host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
    
    // Determine base URL from the current request
    if (strpos($http_host, 'pyri.app') !== false) {
        // Production
        $base_url = 'https://pyri.app';
    } elseif (strpos($http_host, ':8080') !== false) {
        // Host access via Docker port mapping
        $base_url = 'http://localhost:8080';
    } else {
        // Direct container access or MCP/Puppeteer access
        $base_url = 'http://localhost';
    }
}

// Set environment-specific constants
define('COGNITO_DOMAIN', $base_url);
define('COGNITO_REDIRECT_URI', $base_url . '/auth-callback');
define('COGNITO_LOGOUT_URI', $base_url . '/');
define('COGNITO_SILENT_REFRESH_URI', $base_url . '/silent-refresh.html');

// Cognito Hosted UI Configuration
// This should match your Cognito domain prefix configured in AWS Console
define('COGNITO_HOSTED_UI_DOMAIN', 'https://eu-north-1av8nmlbui.auth.eu-north-1.amazoncognito.com');

// JWT Token Configuration
define('JWT_ACCESS_TOKEN_EXPIRY', 86400); // 24 hours
define('JWT_REFRESH_TOKEN_EXPIRY', 2592000); // 30 days

// Security Configuration
define('COGNITO_ALLOWED_ALGORITHMS', ['RS256']);
define('COGNITO_CACHE_JWKS_TTL', 300); // Cache JWKS for 5 minutes

/**
 * Get Cognito Login URL
 * 
 * @param string $state Optional state parameter for CSRF protection
 * @param string $nonce Optional nonce parameter
 * @return string
 */
function getCognitoLoginUrl($state = null, $nonce = null) {
    $params = [
        'client_id' => COGNITO_CLIENT_ID,
        'response_type' => 'code',
        'scope' => 'openid email',
        'redirect_uri' => COGNITO_REDIRECT_URI
    ];
    
    if ($state) {
        $params['state'] = $state;
    }
    
    if ($nonce) {
        $params['nonce'] = $nonce;
    }
    
    return COGNITO_HOSTED_UI_DOMAIN . '/login?' . http_build_query($params);
}

/**
 * Get Cognito Logout URL
 * 
 * @return string
 */
function getCognitoLogoutUrl() {
    $params = [
        'client_id' => COGNITO_CLIENT_ID,
        'logout_uri' => COGNITO_LOGOUT_URI
    ];
    
    return COGNITO_HOSTED_UI_DOMAIN . '/logout?' . http_build_query($params);
}