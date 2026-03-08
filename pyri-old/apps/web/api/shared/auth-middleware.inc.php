<?php
/**
 * Authentication Middleware
 * 
 * Provides authentication functions for API endpoints
 * Replaces session-based authentication with JWT
 */

require_once __DIR__ . '/jwt-auth.inc.php';
require_once __DIR__ . '/logging.inc.php';

/**
 * Get current authenticated user ID
 * Replaces $_SESSION['user_id'] usage
 * 
 * @return int|null User ID or null if not authenticated
 */
function getCurrentUserId() {
    return JWTAuth::getCurrentUserId();
}

/**
 * Get current authenticated user data
 * 
 * @return object|null User data or null if not authenticated  
 */
function getCurrentUser() {
    return JWTAuth::getCurrentUser();
}

/**
 * Check if user is authenticated
 * 
 * @return bool True if authenticated
 */
function isAuthenticated() {
    return JWTAuth::isAuthenticated();
}

/**
 * Require authentication - return user ID or exit with 401
 * Use this to replace session checks in API endpoints
 * 
 * @return int User ID
 */
function requireAuthentication() {
    return JWTAuth::requireAuth();
}

/**
 * Check if current user is a test user
 * 
 * @return bool True if test user
 */
function isTestUser() {
    $user = getCurrentUser();
    return $user && isset($user->is_test_user) && $user->is_test_user;
}

/**
 * Get user's email from JWT
 * 
 * @return string|null Email or null if not authenticated
 */
function getCurrentUserEmail() {
    $user = getCurrentUser();
    return $user ? $user->email : null;
}

/**
 * Get user's Cognito sub from JWT
 * 
 * @return string|null Cognito sub or null if not authenticated
 */
function getCurrentUserCognitoSub() {
    $user = getCurrentUser();
    return $user ? $user->cognito_sub : null;
}

/**
 * Legacy session compatibility function
 * For backward compatibility during transition
 * 
 * @deprecated Use getCurrentUserId() instead
 * @return int|null User ID or null if not authenticated
 */
function getSessionUserId() {
    return getCurrentUserId();
}

/**
 * AuthMiddleware class for static method compatibility
 */
class AuthMiddleware {
    /**
     * Require authentication - return user ID or exit with 401
     * 
     * @return int User ID
     */
    public static function requireAuth() {
        return requireAuthentication();
    }
    
    /**
     * Get current authenticated user ID
     * 
     * @return int|null User ID or null if not authenticated
     */
    public static function getCurrentUserId() {
        return getCurrentUserId();
    }
    
    /**
     * Check if user is authenticated
     * 
     * @return bool True if authenticated
     */
    public static function isAuthenticated() {
        return isAuthenticated();
    }
}