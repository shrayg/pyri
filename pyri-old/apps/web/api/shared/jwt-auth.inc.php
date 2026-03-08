<?php
/**
 * JWT Authentication Utility
 * 
 * Handles JWT token generation, validation, and user extraction
 * Replaces PHP session-based authentication for REST API
 */

require_once __DIR__ . '/../../config/environment-constants.php';
require_once __DIR__ . '/logging.inc.php';
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/test-auth-bypass.inc.php';

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\SignatureInvalidException;

class JWTAuth {
    
    private static $secret_key;
    private static $algorithm = 'HS256';
    private static $expiration_time = 604800; // 7 days in seconds
    
    /**
     * Initialize JWT configuration
     */
    private static function init() {
        if (!self::$secret_key) {
            // Use JWT_SECRET from environment, or generate a secure fallback
            self::$secret_key = defined('JWT_SECRET') ? JWT_SECRET : 
                (defined('APP_KEY') ? APP_KEY : 'fallback-secret-key-change-in-production');
            
            if (self::$secret_key === 'fallback-secret-key-change-in-production') {
                flog(LEVEL_WARNING, 'Using fallback JWT secret key - set JWT_SECRET in environment for production', 'auth');
            }
        }
    }
    
    /**
     * Generate JWT token for user
     * 
     * @param int $userId User ID
     * @param string $email User email
     * @param string $cognitoSub Cognito subject ID
     * @param string $authMethod Authentication method (e.g., 'cognito', 'test')
     * @param array $additionalClaims Additional claims to include
     * @return string JWT token
     */
    public static function generateToken($userId, $email, $cognitoSub = null, $authMethod = 'cognito', $additionalClaims = []) {
        self::init();
        
        $issuedAt = time();
        $expirationTime = $issuedAt + self::$expiration_time;
        
        $payload = array_merge([
            'user_id' => (int)$userId,
            'email' => $email,
            'cognito_sub' => $cognitoSub,
            'auth_method' => $authMethod,
            'iat' => $issuedAt,
            'exp' => $expirationTime,
            'iss' => defined('WEB_SERVER') ? WEB_SERVER : 'pyri-app'
        ], $additionalClaims);
        
        $token = JWT::encode($payload, self::$secret_key, self::$algorithm);
        
        flog(LEVEL_DEBUG, "JWT token generated for user_id: {$userId}, expires: " . date('Y-m-d H:i:s', $expirationTime), 'auth');
        
        return $token;
    }
    
    /**
     * Validate and decode JWT token
     * 
     * @param string $token JWT token
     * @return object|null Decoded token payload or null if invalid
     */
    public static function validateToken($token) {
        self::init();
        
        try {
            $decoded = JWT::decode($token, new Key(self::$secret_key, self::$algorithm));
            
            flog(LEVEL_DEBUG, "JWT token validated for user_id: {$decoded->user_id}", 'auth');
            
            return $decoded;
            
        } catch (ExpiredException $e) {
            flog(LEVEL_INFO, 'JWT token expired: ' . $e->getMessage(), 'auth');
            return null;
        } catch (SignatureInvalidException $e) {
            flog(LEVEL_WARNING, 'JWT token signature invalid: ' . $e->getMessage(), 'auth');
            return null;
        } catch (Exception $e) {
            flog(LEVEL_ERROR, 'JWT token validation error: ' . $e->getMessage(), 'auth');
            return null;
        }
    }
    
    /**
     * Extract user ID from Authorization header
     * 
     * @return int|null User ID or null if not authenticated
     */
    public static function getCurrentUserId() {
        // Check for test authentication first
        if (TestAuthBypass::authenticate()) {
            $testUserId = isset($GLOBALS['test_auth']) ? $GLOBALS['test_auth']['user_id'] : null;
            flog(LEVEL_DEBUG, "Test auth successful, user_id: " . ($testUserId ?: 'null'), 'test');
            return $testUserId;
        } else {
            flog(LEVEL_DEBUG, "Test auth failed, checking JWT token", 'test');
        }
        
        $token = self::getBearerToken();
        if (!$token) {
            flog(LEVEL_INFO, 'Invalid or expired session', 'auth');
            return null;
        }
        
        $decoded = self::validateToken($token);
        return $decoded ? $decoded->user_id : null;
    }
    
    /**
     * Extract full user data from Authorization header
     * 
     * @return object|null User data or null if not authenticated
     */
    public static function getCurrentUser() {
        // Check for test authentication first
        if (TestAuthBypass::authenticate()) {
            return isset($GLOBALS['test_auth']) ? (object) $GLOBALS['test_auth'] : null;
        }
        
        $token = self::getBearerToken();
        if (!$token) {
            return null;
        }
        
        return self::validateToken($token);
    }
    
    /**
     * Get Bearer token from Authorization header
     * 
     * @return string|null Token or null if not present
     */
    private static function getBearerToken() {
        $headers = null;
        
        if (isset($_SERVER['Authorization'])) {
            $headers = trim($_SERVER['Authorization']);
        } elseif (isset($_SERVER['HTTP_AUTHORIZATION'])) {
            $headers = trim($_SERVER['HTTP_AUTHORIZATION']);
        } elseif (function_exists('apache_request_headers')) {
            $requestHeaders = apache_request_headers();
            $requestHeaders = array_combine(array_map('ucwords', array_keys($requestHeaders)), array_values($requestHeaders));
            
            if (isset($requestHeaders['Authorization'])) {
                $headers = trim($requestHeaders['Authorization']);
            }
        }
        
        if (!empty($headers)) {
            if (preg_match('/Bearer\s(\S+)/', $headers, $matches)) {
                return $matches[1];
            }
        }
        
        return null;
    }
    
    /**
     * Check if current request is authenticated
     * 
     * @return bool True if authenticated
     */
    public static function isAuthenticated() {
        return self::getCurrentUserId() !== null;
    }
    
    /**
     * Generate test token for development/testing
     * 
     * @param int $userId Test user ID (default: 1)
     * @return string JWT token
     */
    public static function generateTestToken($userId = 1) {
        return self::generateToken(
            $userId,
            'puppeteer@test.local',
            'test-sub-12345',
            'test',
            ['is_test_user' => true]
        );
    }
    
    /**
     * Require authentication - send 401 if not authenticated
     * 
     * @return int User ID if authenticated
     */
    public static function requireAuth() {
        $userId = self::getCurrentUserId();
        
        if (!$userId) {
            flog(LEVEL_WARNING, 'Unauthorized API access attempt', 'auth');
            http_response_code(401);
            header('Content-Type: application/json');
            echo json_encode([
                'error' => 'Unauthorized',
                'message' => 'Valid JWT token required'
            ]);
            exit;
        }
        
        flog(LEVEL_DEBUG, "API access authorized for user_id: {$userId}", 'auth');
        return $userId;
    }
}