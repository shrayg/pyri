<?php

/**
 * Asset Versioning Helper
 * 
 * Provides server-side cache busting for JS/CSS files
 * Generates versioned URLs to prevent browser caching issues
 */

/**
 * Get version string for cache busting
 * Uses file modification time in development, deployment timestamp in production
 */
function getAssetVersion(): string {
    static $version = null;
    
    if ($version === null) {
        $env = $_ENV['APP_ENV'] ?? 'development';
        
        if ($env === 'production') {
            // In production, use deployment timestamp or git commit
            $deployFile = '/var/www/html/.deploy-timestamp';
            if (file_exists($deployFile)) {
                $version = trim(file_get_contents($deployFile));
            } else {
                // Fallback to git commit hash
                $gitHash = exec('git rev-parse --short HEAD 2>/dev/null');
                $version = $gitHash ?: time();
            }
        } else {
            // In development, use current timestamp for aggressive cache busting
            $version = time();
        }
    }
    
    return $version;
}

/**
 * Generate versioned URL for an asset
 */
function versionedAsset(string $path): string {
    $version = getAssetVersion();
    $separator = strpos($path, '?') !== false ? '&' : '?';
    return $path . $separator . 'v=' . $version;
}

/**
 * Generate versioned script tag
 */
function versionedScript(string $src, array $attributes = []): string {
    $versionedSrc = versionedAsset($src);
    $attrString = '';
    
    foreach ($attributes as $key => $value) {
        $attrString .= " {$key}=\"" . htmlspecialchars($value) . "\"";
    }
    
    return "<script src=\"{$versionedSrc}\"{$attrString}></script>";
}

/**
 * Generate versioned CSS link tag
 */
function versionedCSS(string $href, array $attributes = []): string {
    $versionedHref = versionedAsset($href);
    $attrString = '';
    
    foreach ($attributes as $key => $value) {
        $attrString .= " {$key}=\"" . htmlspecialchars($value) . "\"";
    }
    
    return "<link rel=\"stylesheet\" href=\"{$versionedHref}\"{$attrString}>";
}

/**
 * Output JavaScript variable with current version for client-side use
 */
function outputVersionScript(): void {
    $version = getAssetVersion();
    echo "<script>window.APP_VERSION = '{$version}';</script>\n";
}

/**
 * Update deployment timestamp (called during deployment)
 */
function updateDeploymentTimestamp(): void {
    $timestamp = time();
    file_put_contents('/var/www/html/.deploy-timestamp', $timestamp);
    
    // Also create a readable version
    $readable = date('Y-m-d H:i:s T', $timestamp);
    file_put_contents('/var/www/html/.deploy-info', "Deployed: {$readable}\nTimestamp: {$timestamp}\n");
}