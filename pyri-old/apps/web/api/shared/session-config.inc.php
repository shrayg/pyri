<?php
/**
 * Session Configuration
 * 
 * Centralized session configuration for the application
 * Sets appropriate session lifetime and security settings
 */

// Session lifetime configuration
// 7 days (604800 seconds) - standard for modern web applications
if (!defined('SESSION_LIFETIME')) {
    define('SESSION_LIFETIME', 604800);
}

// Cookie lifetime - same as session
if (!defined('SESSION_COOKIE_LIFETIME')) {
    define('SESSION_COOKIE_LIFETIME', SESSION_LIFETIME);
}

/**
 * Initialize session with proper configuration
 */
function initializeSession() {
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        // Set session cookie parameters before starting session
        // Determine appropriate domain for cookie
        $cookieDomain = '';
        if (isset($_SERVER['HTTP_HOST'])) {
            $host = $_SERVER['HTTP_HOST'];
            // For pyri.app, set domain to .pyri.app to work across subdomains/ports
            if (strpos($host, 'pyri.app') !== false) {
                $cookieDomain = '.pyri.app';
            }
            // For localhost development (Docker or direct), always leave empty for maximum compatibility
            // This allows cookies to work across different ports (8080 -> 80 mapping)
            elseif (strpos($host, 'localhost') !== false || strpos($host, '127.0.0.1') !== false) {
                $cookieDomain = '';
            }
        }
        
        session_set_cookie_params([
            'lifetime' => SESSION_COOKIE_LIFETIME,
            'path' => '/',
            'domain' => $cookieDomain,
            'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
            'httponly' => true,
            'samesite' => 'Lax'
        ]);
        
        // Set session configuration
        @ini_set('session.gc_maxlifetime', SESSION_LIFETIME);
        @ini_set('session.cookie_lifetime', SESSION_COOKIE_LIFETIME);
        
        // Start the session
        session_start();
        
        // Regenerate session ID periodically for security (every 30 minutes)
        if (!isset($_SESSION['last_regeneration'])) {
            $_SESSION['last_regeneration'] = time();
        } elseif (time() - $_SESSION['last_regeneration'] > 1800) {
            session_regenerate_id(true);
            $_SESSION['last_regeneration'] = time();
        }
    }
}

/**
 * Check if user session is valid
 * 
 * @return bool True if session is valid, false otherwise
 */
function isSessionValid() {
    initializeSession();
    
    // Check if user is logged in
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['email'])) {
        return false;
    }
    
    // Check session timeout (7 days from login)
    if (isset($_SESSION['login_time'])) {
        if (time() - $_SESSION['login_time'] > SESSION_LIFETIME) {
            // Session expired
            session_destroy();
            return false;
        }
    }
    
    // Update last activity time
    $_SESSION['last_activity'] = time();
    
    return true;
}

/**
 * Destroy user session
 */
function destroySession() {
    if (session_status() !== PHP_SESSION_NONE) {
        $_SESSION = array();
        
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        
        session_destroy();
    }
}