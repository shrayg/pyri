/**
 * Cache Buster Utility
 * 
 * Provides client-side cache busting for dynamic JS/CSS loading
 * Automatically appends version parameters to prevent browser caching issues
 */

class CacheBuster {
    constructor() {
        // Use timestamp as version for development
        this.version = Date.now();
        
        // In production, this should be deployment timestamp or git commit hash
        if (window.APP_VERSION) {
            this.version = window.APP_VERSION;
        }
    }
    
    /**
     * Get versioned URL for a resource
     */
    getVersionedUrl(url) {
        const separator = url.includes('?') ? '&' : '?';
        return `${url}${separator}v=${this.version}`;
    }
    
    /**
     * Load JS file with cache busting
     */
    loadScript(src) {
        return new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = this.getVersionedUrl(src);
            script.onload = resolve;
            script.onerror = reject;
            document.head.appendChild(script);
        });
    }
    
    /**
     * Load CSS file with cache busting
     */
    loadCSS(href) {
        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = this.getVersionedUrl(href);
        document.head.appendChild(link);
        return link;
    }
    
    /**
     * Reload all JS/CSS files with new version (for development)
     */
    reloadAssets() {
        const links = document.querySelectorAll('link[rel="stylesheet"]');
        const scripts = document.querySelectorAll('script[src]');
        
        // Update CSS links
        links.forEach(link => {
            if (link.href.includes('/assets/')) {
                const baseUrl = link.href.split('?')[0];
                link.href = this.getVersionedUrl(baseUrl);
            }
        });
        
        log.info('🔄 Cache buster: Assets reloaded with version', this.version);
    }
}

// Global cache buster instance
window.cacheBuster = new CacheBuster();

// For development: Add keyboard shortcut to reload assets
if (window.location.hostname === 'localhost') {
    document.addEventListener('keydown', (e) => {
        // Ctrl+Shift+R to reload assets without full page refresh
        if (e.ctrlKey && e.shiftKey && e.key === 'R') {
            e.preventDefault();
            window.cacheBuster.reloadAssets();
        }
    });
    
    log.info('🔧 Development mode: Press Ctrl+Shift+R to reload assets without page refresh');
}