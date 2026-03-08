/**
 * JWT Authentication Interceptor
 * 
 * Provides automatic JWT token injection and 401 response handling
 * - Automatically adds JWT tokens to all API requests
 * - Redirects to login on 401 responses
 * - Preserves current URL for post-login redirect
 * - Works with both fetch() and XMLHttpRequest
 */

class JWTAuthInterceptor {
    constructor() {
        this.isRedirecting = false;
        this.init();
    }
    
    init() {
        
        // Create and inject the loading overlay
        this.createAuthOverlay();
        
        // Intercept fetch API
        this.interceptFetch();
        
        // Intercept XMLHttpRequest
        this.interceptXMLHttpRequest();
        
    }
    
    /**
     * Create authentication verification overlay
     */
    createAuthOverlay() {
        // Check if token exists - if not, we'll redirect immediately so no need for overlay
                
        const overlayHTML = `
            <div id="auth-check-overlay" class="auth-check-overlay">
                <div class="auth-check-content">
                    <img src="/assets/images/logos/pyri-logo-dark.png" alt="Pyri" height="50" class="auth-check-logo">
                    <div class="auth-check-spinner"></div>
                    <h4 class="auth-check-title">Verifying authentication...</h4>
                    <p class="auth-check-subtitle">Please wait a moment</p>
                </div>
            </div>
        `;
        
        // Inject overlay at the beginning of body
        document.body.insertAdjacentHTML('afterbegin', overlayHTML);
        this.overlay = document.getElementById('auth-check-overlay');
    }
    
    /**
     * Hide authentication overlay
     */
    hideAuthOverlay() {
        if (this.overlay && this.overlay.style.display !== 'none') {
            this.overlay.style.display = 'none';
        }
    }
    
    /**
     * Get JWT token from localStorage (persistent across browser sessions)
     * Includes migration from sessionStorage for existing users
     */
    getToken() {
        let token = localStorage.getItem('pyri_auth_token');
        
        // Migration: if no token in localStorage but exists in sessionStorage, migrate it
        if (!token) {
            const sessionToken = sessionStorage.getItem('pyri_auth_token');
            if (sessionToken) {
                localStorage.setItem('pyri_auth_token', sessionToken);
                
                // Also migrate user data
                const userId = sessionStorage.getItem('pyri_user_id');
                const userEmail = sessionStorage.getItem('pyri_user_email');
                if (userId) localStorage.setItem('pyri_user_id', userId);
                if (userEmail) localStorage.setItem('pyri_user_email', userEmail);
                
                token = sessionToken;
            }
        }
        
        return token;
    }
    
    /**
     * Check if URL is an API endpoint that requires authentication
     */
    isApiUrl(url) {
        if (typeof url !== 'string') return false;
        
        const isApi = url.includes('/api/') || 
                     url.startsWith('/api/') || 
                     (url.startsWith('http') && new URL(url).pathname.includes('/api/'));
        
        if (!isApi) return false;
        
        // Exclude auth-related endpoints to prevent initialization loops
        const authEndpoints = ['/api/environment-config', '/api/cognito-config'];
        const urlPath = url.includes('://') ? new URL(url).pathname : url;
        
        return !authEndpoints.some(endpoint => urlPath.includes(endpoint));
    }
    
    /**
     * Add JWT token to request headers
     */
    addAuthHeader(headers, token) {
        if (token) {
            if (headers instanceof Headers) {
                headers.set('Authorization', `Bearer ${token}`);
                const userId = localStorage.getItem('user_id');
                if (userId) {
                    headers.set('X-Test-User-Id', userId);
                }
            } else if (typeof headers === 'object') {
                headers['Authorization'] = `Bearer ${token}`;
                const userId = localStorage.getItem('user_id');
                if (userId) {
                    headers['X-Test-User-Id'] = userId;
                }
            }
            return true;
        }
        return false;
    }
    
    /**
     * Handle 401 responses - redirect to login
     */
    async handle401Response(response) {
        if (response.status === 401 && !this.isRedirecting) {
            log.info('401 Unauthorized - JWT token expired or invalid');
            await this.redirectToLogin();
        }
    }
    
    /**
     * Redirect to login page with current URL saved
     */
    async redirectToLogin() {
        if (this.isRedirecting) {
            return;
        }
        
        this.isRedirecting = true;
        
        log.info('Redirecting to login due to authentication failure');
        
        // Clear invalid token and user data from localStorage and sessionStorage
        localStorage.removeItem('pyri_auth_token');
        localStorage.removeItem('pyri_user_id');
        localStorage.removeItem('pyri_user_email');
        sessionStorage.removeItem('pyri_auth_token');
        sessionStorage.removeItem('pyri_user_id');
        sessionStorage.removeItem('pyri_user_email');
        
        // Save current URL for post-login redirect
        const currentUrl = window.location.href;
        sessionStorage.setItem('pyri_redirect_after_login', currentUrl);
        
        // Check if we have auth config for OIDC redirect
        if (typeof window.authConfig !== 'undefined') {
            try {
                // Use OIDC client for proper authentication flow
                const { UserManager, WebStorageStateStore } = await import('https://cdn.skypack.dev/oidc-client-ts');
                
                await window.authConfig.waitForInitialization();
                const oidcConfig = await window.authConfig.getOidcConfig();
                oidcConfig.userStore = new WebStorageStateStore({ store: window.sessionStorage });
                
                const userManager = new UserManager(oidcConfig);
                await userManager.signinRedirect();
                
            } catch (error) {
                log.error('OIDC redirect failed, falling back to index:', error);
                window.location.href = '/';
            }
        } else {
            // Fallback to homepage
            window.location.href = '/';
        }
    }
    
    /**
     * Intercept fetch API
     */
    interceptFetch() {
        const originalFetch = window.fetch;
        const self = this;
        
        window.fetch = function(url, options = {}) {
            // Add JWT token to API requests
            if (self.isApiUrl(url)) {
                const token = self.getToken();
                if (token) {
                    if (!options.headers) {
                        options.headers = {};
                    }
                    
                    if (self.addAuthHeader(options.headers, token)) {
                    }
                }
            }
            
            // Execute original fetch
            return originalFetch.apply(this, arguments)
                .then(async response => {
                    // Hide overlay on successful API response
                    if (response.status === 200 && self.isApiUrl(url)) {
                        self.hideAuthOverlay();
                    }
                    
                    // Handle 401 responses
                    if (response.status === 401 && self.isApiUrl(url)) {
                        log.warn('401 Unauthorized response from:', url);
                        log.warn('Token in localStorage:', localStorage.getItem('pyri_auth_token') ? 'Present' : 'NOT FOUND');
                        
                        // Redirect to login on authentication failure
                        await self.handle401Response(response);
                        return Promise.reject(new Error('Authentication expired - redirecting to login'));
                    }
                    
                    return response;
                })
                .catch(error => {
                    // Re-throw the error
                    throw error;
                });
        };
    }
    
    /**
     * Intercept XMLHttpRequest
     */
    interceptXMLHttpRequest() {
        const originalXHROpen = XMLHttpRequest.prototype.open;
        const originalXHRSend = XMLHttpRequest.prototype.send;
        const originalXHRSetRequestHeader = XMLHttpRequest.prototype.setRequestHeader;
        const self = this;
        
        XMLHttpRequest.prototype.open = function(method, url, _async, _user, _password) {
            this._url = url;
            this._method = method;
            this._authHeaderAdded = false;
            return originalXHROpen.apply(this, arguments);
        };
        
        XMLHttpRequest.prototype.setRequestHeader = function(header, _value) {
            if (header.toLowerCase() === 'authorization') {
                this._authHeaderAdded = true;
            }
            return originalXHRSetRequestHeader.apply(this, arguments);
        };
        
        XMLHttpRequest.prototype.send = function(_data) {
            const xhr = this;
            
            // Add JWT token to API requests if not already added
            if (self.isApiUrl(xhr._url) && !xhr._authHeaderAdded) {
                const token = self.getToken();
                if (token) {
                    xhr.setRequestHeader('Authorization', `Bearer ${token}`);
                    log.debug('JWT token added to XMLHttpRequest:', xhr._url);
                }
            }
            
            // Add event listener to handle responses
            xhr.addEventListener('readystatechange', function() {
                if (xhr.readyState === 4) {
                    // Hide overlay on successful API response
                    if (xhr.status === 200 && self.isApiUrl(xhr._url)) {
                        self.hideAuthOverlay();
                    }
                    
                    if (xhr.status === 401 && self.isApiUrl(xhr._url)) {
                        log.warn('401 Unauthorized XMLHttpRequest from:', xhr._url);
                        log.warn('Token in localStorage:', localStorage.getItem('pyri_auth_token') ? 'Present' : 'NOT FOUND');
                        
                        // Redirect to login on authentication failure
                        self.handle401Response({ status: xhr.status });
                    }
                }
            });
            
            return originalXHRSend.apply(this, arguments);
        };
    }
    
    /**
     * Manually trigger token refresh (for testing)
     */
    refreshToken() {
        log.info('Manual token refresh triggered');
        // For now, just redirect to login
        this.redirectToLogin();
    }
    
    /**
     * Check if user is authenticated
     */
    isAuthenticated() {
        return !!this.getToken();
    }
    
    /**
     * Get current user ID from localStorage (persistent across browser sessions)
     */
    getCurrentUserId() {
        return localStorage.getItem('pyri_user_id');
    }
    
    /**
     * Get current user email from localStorage (persistent across browser sessions)
     */
    getCurrentUserEmail() {
        return localStorage.getItem('pyri_user_email');
    }
}

// Initialize interceptor automatically when module loads
// Skip initialization on auth pages to prevent redirect loops
const currentPath = window.location.pathname;
const authPages = ['auth-callback', 'silent-refresh', 'index', 'login', 'cognito-config'];
const isAuthPage = authPages.some(page => currentPath.includes(page));

let jwtInterceptor = null;

if (!isAuthPage) {
    // Create overlay immediately for non-auth pages
    if (document.readyState === 'loading') {
        // DOM not ready yet, wait for it
        document.addEventListener('DOMContentLoaded', function() {
            jwtInterceptor = new JWTAuthInterceptor();
            window.jwtAuth = jwtInterceptor;
        });
    } else {
        // DOM is ready, create immediately
        jwtInterceptor = new JWTAuthInterceptor();
        window.jwtAuth = jwtInterceptor;
        log.info('JWT Authentication Interceptor is active');
    }
} else {
    log.info('JWT Authentication Interceptor skipped on auth page:', currentPath);
}

// Export for module usage
if (typeof module !== 'undefined' && module.exports) {
    module.exports = JWTAuthInterceptor;
}

// Export for ES6 modules
if (typeof window !== 'undefined') {
    window.JWTAuthInterceptor = JWTAuthInterceptor;
}