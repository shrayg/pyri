<?php
/**
 * Helper functions for asset loading with cache busting
 */

require_once __DIR__ . '/../../config/config.inc.php';

/**
 * Get asset URL with version parameter for cache busting
 * 
 * @param string $assetPath The path to the asset (e.g., 'assets/js/reading-interface.js')
 * @return string The asset path with version parameter
 */
function asset_url($assetPath) {
    // Remove leading slash if present
    $assetPath = ltrim($assetPath, '/');
    
    // Add version parameter
    $separator = strpos($assetPath, '?') !== false ? '&' : '?';
    return $assetPath . $separator . 'v=' . ASSET_VERSION;
}

/**
 * Output a script tag with cache busting
 * 
 * @param string $src The script source path
 * @param array $attributes Additional attributes for the script tag
 */
function script_tag($src, $attributes = []) {
    $attrString = '';
    foreach ($attributes as $key => $value) {
        $attrString .= ' ' . htmlspecialchars($key) . '="' . htmlspecialchars($value) . '"';
    }
    echo '<script src="' . htmlspecialchars(asset_url($src)) . '"' . $attrString . '></script>' . "\n";
}

/**
 * Output a link tag for CSS with cache busting
 * 
 * @param string $href The stylesheet source path
 * @param array $attributes Additional attributes for the link tag
 */
function style_tag($href, $attributes = []) {
    $attributes['rel'] = $attributes['rel'] ?? 'stylesheet';
    $attrString = '';
    foreach ($attributes as $key => $value) {
        $attrString .= ' ' . htmlspecialchars($key) . '="' . htmlspecialchars($value) . '"';
    }
    echo '<link href="' . htmlspecialchars(asset_url($href)) . '"' . $attrString . '>' . "\n";
}