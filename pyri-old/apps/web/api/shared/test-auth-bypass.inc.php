<?php
/**
 * Test Authentication Bypass for Automated Testing
 * 
 * CRITICAL: Only works in development/test environments
 * Provides bypass mechanism for Puppeteer/Playwright automated testing
 */

require_once __DIR__ . '/../../config/environment-constants.php';
require_once __DIR__ . '/logging.inc.php';
require_once __DIR__ . '/db.inc.php';
require_once __DIR__ . '/jwt-auth.inc.php';

class TestAuthBypass {
    
    /**
     * Get test user ID from header or environment variable
     * Header X-Test-User-Id takes precedence over TEST_USER_ID env var
     * 
     * @return int
     */
    public static function getTestUserId() {
        // Check for X-Test-User-Id header first
        $headerUserId = null;
        if (function_exists('getallheaders')) {
            $headers = getallheaders();
            $headerUserId = $headers['X-Test-User-Id'] ?? $headers['x-test-user-id'] ?? null;
        } else {
            $headerUserId = $_SERVER['HTTP_X_TEST_USER_ID'] ?? null;
        }
        
        if ($headerUserId !== null && is_numeric($headerUserId)) {
            $userId = (int)$headerUserId;
            // Validate user ID is positive
            if ($userId > 0) {
                flog(LEVEL_DEBUG, "Using test user ID from X-Test-User-Id header: {$userId}", 'test');
                return $userId;
            }
        }
        
        // Fallback to environment variable
        return defined('TEST_USER_ID') ? TEST_USER_ID : 1;
    }
    
    /**
     * Check if test authentication bypass is enabled
     * 
     * @return bool
     */
    public static function isEnabled() {
        // Get authorization header using same logic as authenticate()
        $authHeader = '';
        if (function_exists('getallheaders')) {
            $headers = getallheaders();
            $authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? '';
        } else {
            $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        }
        
        // Multiple safety checks to prevent production usage
        // CRITICAL: Test bypass only activates when TEST_USER_ENABLED=true in .env
        $conditions = [
            // Environment must NOT be production
            defined('APP_ENV') && APP_ENV !== 'production',

            // Test user must be explicitly enabled via TEST_USER_ENABLED=true
            defined('TEST_USER_ENABLED') && TEST_USER_ENABLED === true
        ];
        
        $enabled = !in_array(false, $conditions, true);
        
        if ($enabled) {
            flog(LEVEL_DEBUG, 'Test authentication bypass is enabled', 'test');
        } else {
            // Debug why bypass is not enabled
            $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'none';
            $host = $_SERVER['HTTP_HOST'] ?? 'none';
            $appEnv = defined('APP_ENV') ? APP_ENV : 'undefined';
            $testUserEnabled = defined('TEST_USER_ENABLED') ? (TEST_USER_ENABLED ? 'true' : 'false') : 'undefined';
            
            flog(LEVEL_DEBUG, "Test bypass DISABLED - User-Agent: {$userAgent}, Host: {$host}, APP_ENV: {$appEnv}, TEST_USER_ENABLED: {$testUserEnabled}", 'test');
        }
        
        return $enabled;
    }
    
    /**
     * Attempt test authentication
     * 
     * @return bool True if test authentication successful
     */
    public static function authenticate() {
        if (!self::isEnabled()) {
            return false;
        }
        
        // Check for test token in Authorization header
        // Use getallheaders() if available (Apache), otherwise fall back to $_SERVER
        $authHeader = '';
        if (function_exists('getallheaders')) {
            $headers = getallheaders();
            $authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? '';
        } else {
            // Fallback for CLI or non-Apache environments
            $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        }
        
        $expectedToken = defined('TEST_USER_SESSION_TOKEN') ? TEST_USER_SESSION_TOKEN : 'test-jwt-token-for-puppeteer';
        
        // Check for test token OR allow no token in test environment
        $validTestAuth = false;
        
        if ($authHeader === 'Bearer ' . $expectedToken) {
            // Explicit test token provided
            $validTestAuth = true;
        } elseif ((empty($authHeader) || $authHeader === 'Bearer null' || $authHeader === 'Bearer undefined') && self::isEnabled()) {
            // No auth header or null/undefined token but test environment is enabled - allow access
            $validTestAuth = true;
        }
        
        if ($validTestAuth) {
            // JWT-based test authentication - no sessions needed
            $testUserId = self::getTestUserId();
            $email = defined('TEST_USER_EMAIL') ? TEST_USER_EMAIL : 'puppeteer@test.local';
            $cognitoSub = defined('TEST_USER_COGNITO_SUB') ? TEST_USER_COGNITO_SUB : 'test-sub-12345';
            
            // Store test auth in globals for immediate access
            $GLOBALS['test_auth'] = [
                'user_id' => $testUserId,
                'cognito_sub' => $cognitoSub,
                'email' => $email,
                'auth_method' => 'test',
                'is_test_user' => true
            ];
            
            // Log test authentication
            flog(LEVEL_INFO, 'Test user authenticated via test bypass', 'test');
            flog(LEVEL_DEBUG, "Test authentication bypass activated for user_id: {$testUserId}, email: {$email}", 'test');
            
            return true;
        } else {
            // Debug why authentication failed
            flog(LEVEL_DEBUG, "Test auth failed - authHeader: '{$authHeader}', expected: 'Bearer {$expectedToken}', validTestAuth: " . ($validTestAuth ? 'true' : 'false'), 'test');
        }
        
        return false;
    }
    
    /**
     * Get test user credentials for documentation
     * 
     * @return array
     */
    public static function getTestCredentials() {
        return [
            'user_id' => self::getTestUserId(),
            'email' => defined('TEST_USER_EMAIL') ? TEST_USER_EMAIL : 'puppeteer@test.local',
            'cognito_sub' => defined('TEST_USER_COGNITO_SUB') ? TEST_USER_COGNITO_SUB : 'test-sub-12345',
            'token' => defined('TEST_USER_SESSION_TOKEN') ? TEST_USER_SESSION_TOKEN : 'test-jwt-token-for-puppeteer',
            'user_agent' => 'Puppeteer'
        ];
    }
    
    /**
     * Check if current request is using test authentication
     * 
     * @return bool
     */
    public static function isTestAuthenticated() {
        return isset($GLOBALS['test_auth']) && $GLOBALS['test_auth']['is_test_user'] === true;
    }
    
    /**
     * Generate curl example for documentation
     * 
     * @param string $endpoint API endpoint
     * @param int|null $testUserId Optional test user ID to include in example
     * @return string
     */
    public static function generateCurlExample($endpoint = '/api/library', $testUserId = null) {
        $credentials = self::getTestCredentials();
        $baseUrl = defined('WEB_SERVER') ? rtrim(WEB_SERVER, '/') : 'http://localhost';
        
        $curlCmd = sprintf(
            'curl -X GET "%s%s" \\' . "\n" .
            '     -H "Authorization: Bearer %s" \\' . "\n" .
            '     -H "User-Agent: %s"',
            $baseUrl,
            $endpoint,
            $credentials['token'],
            $credentials['user_agent']
        );
        
        // Add X-Test-User-Id header if specified
        if ($testUserId !== null && $testUserId > 0) {
            $curlCmd .= ' \\' . "\n" . '     -H "X-Test-User-Id: ' . $testUserId . '"';
        }
        
        return $curlCmd;
    }
    
    /**
     * Generate Puppeteer example for documentation
     * 
     * @param int|null $testUserId Optional test user ID to include in example
     * @return string
     */
    public static function generatePuppeteerExample($testUserId = null) {
        $credentials = self::getTestCredentials();
        
        $headers = "{\n    'Authorization': 'Bearer {$credentials['token']}'";
        
        // Add X-Test-User-Id header if specified
        if ($testUserId !== null && $testUserId > 0) {
            $headers .= ",\n    'X-Test-User-Id': '{$testUserId}'";
        }
        
        $headers .= "\n}";
        
        return sprintf(
            '// Set test headers before API calls' . "\n" .
            'await page.setExtraHTTPHeaders(%s);' . "\n" .
            'await page.setUserAgent(\'%s\');',
            $headers,
            $credentials['user_agent']
        );
    }
}