/**
 * Centralized Authentication Configuration
 * 
 * This module provides the correct Cognito URLs and configuration
 * for the Pyri application authentication flow
 */

class AuthConfig {
    constructor() {
        // These will be set from environment config
        this.baseUrl = null;
        this.isInitialized = false;
        
        // Static Cognito configuration - these will be overridden by backend config
        this.userPoolId = 'eu-north-1_av8nmlbuI';
        this.clientId = '4cn16qdh7ov5hcu98mhfpricqe';
        this.region = 'eu-north-1';
        this.authDomain = null; // Will be set from backend
        this.authority = `https://cognito-idp.${this.region}.amazonaws.com/${this.userPoolId}`;
        
        // Initialize from environment config
        this.initializeFromEnvironment();
    }
    
    async initializeFromEnvironment() {
        // Load both environment config and cognito config
        const [envResponse, cognitoResponse] = await Promise.all([
            fetch('/api/environment-config'),
            fetch('/api/cognito-config')
        ]);
        
        const envConfig = await envResponse.json();
        const cognitoConfig = await cognitoResponse.json();
        
        if (!envConfig.success || !envConfig.data) {
            throw new Error('Failed to load environment config');
        }
        
        if (!cognitoConfig.success || !cognitoConfig.data) {
            throw new Error('Failed to load cognito config');
        }
        
        // Use the web server URL from environment config, with fallback logic
        if (envConfig.data.web_server) {
            this.baseUrl = envConfig.data.web_server;
        } else {
            // Extract base URL from Cognito redirect URI to ensure consistency
            const redirectUri = cognitoConfig.data.redirect_uri || cognitoConfig.data.post_logout_redirect_uri;
            if (redirectUri) {
                // Parse the redirect URI to get the base URL (e.g., http://localhost:8080 from http://localhost:8080/auth-callback)
                const url = new URL(redirectUri);
                this.baseUrl = `${url.protocol}//${url.host}`;
            } else {
                this.baseUrl = window.location.origin;
            }
        }
        
        // Use the hosted UI domain from cognito config
        this.authDomain = cognitoConfig.data.hosted_ui_domain;
        
        if (!this.authDomain) {
            throw new Error('Hosted UI domain not found in cognito config');
        }
        
        this.isInitialized = true;
    }
    
    async waitForInitialization() {
        while (!this.isInitialized) {
            await new Promise(resolve => setTimeout(resolve, 100));
        }
    }
    
    /**
     * Get OIDC configuration for UserManager
     */
    async getOidcConfig() {
        await this.waitForInitialization();
        return {
            authority: this.authority,
            client_id: this.clientId,
            redirect_uri: `${this.baseUrl}/auth-callback`,
            post_logout_redirect_uri: `${this.baseUrl}/`,
            response_type: 'code',
            scope: 'email openid',
            response_mode: 'query',
            filterProtocolClaims: true,
            loadUserInfo: false, // Not needed when attribute mapping is configured
            clockSkew: 300,
            automaticSilentRenew: true
        };
    }
    
    /**
     * Build the Cognito hosted UI sign-in URL
     */
    async buildSignInUrl(state = null) {
        await this.waitForInitialization();
        const params = new URLSearchParams({
            client_id: this.clientId,
            response_type: 'code',
            scope: 'email openid',
            redirect_uri: `${this.baseUrl}/auth-callback`,
            response_mode: 'query',
            state: state || this.generateRandomString(32)
        });
        
        return `${this.authDomain}/oauth2/authorize?${params.toString()}`;
    }
    
    /**
     * Build the Cognito hosted UI sign-out URL
     */
    async buildSignOutUrl() {
        await this.waitForInitialization();
        const params = new URLSearchParams({
            client_id: this.clientId,
            logout_uri: `${this.baseUrl}/`,
            redirect_uri: `${this.baseUrl}/`  // Some Cognito configs expect this parameter name
        });
        
        return `${this.authDomain}/logout?${params.toString()}`;
    }
    
    /**
     * Generate random string for state parameter
     */
    generateRandomString(length = 32) {
        const array = new Uint32Array(length);
        crypto.getRandomValues(array);
        return Array.from(array, dec => ('0' + dec.toString(16)).substr(-2)).join('');
    }
    
    /**
     * Get configuration for API responses
     */
    async getApiConfig() {
        await this.waitForInitialization();
        return {
            authority: this.authority,
            client_id: this.clientId,
            redirect_uri: `${this.baseUrl}/auth-callback`,
            post_logout_redirect_uri: `${this.baseUrl}/`,
            response_type: 'code',
            scope: 'email openid',
            response_mode: 'query',
            environment: this.baseUrl.includes('localhost') ? 'development' : 'production'
        };
    }
}

// Create global instance
window.authConfig = new AuthConfig();

// Export for module usage
if (typeof module !== 'undefined' && module.exports) {
    module.exports = AuthConfig;
}