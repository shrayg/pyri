<?php
/**
 * Build version for cache busting
 * Update this value when deploying new JS/CSS changes
 * 
 * In development: Uses current timestamp for immediate cache busting
 * In production: Should be updated with each deployment (e.g., git commit hash or version number)
 */

// Check if we're in development or production
$isDevelopment = getenv('APP_ENV') === 'development' || 
                 getenv('APP_ENV') === 'dev' || 
                 (defined('IS_DEVELOPMENT') && IS_DEVELOPMENT);

if ($isDevelopment) {
    // In development, use timestamp for immediate updates
    define('BUILD_VERSION', time());
} else {
    // In production, use a fixed version that should be updated with deployments
    // This could be automated by your deployment script
    define('BUILD_VERSION', '1.0.0'); // Update this with each deployment
}