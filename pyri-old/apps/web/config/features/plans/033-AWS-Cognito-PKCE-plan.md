# AWS Cognito Integration Plan - SPA Token-to-Session Hybrid

## Overview
Implement AWS Cognito authentication for Pyri using SPA-style frontend token handling with backend session storage. This hybrid approach provides modern frontend auth patterns while maintaining secure server-side session management and preserving existing database architecture.

## Architecture Flow
1. **Frontend**: Cognito SPA login → Store tokens in sessionStorage
2. **API Requests**: Send `Authorization: Bearer ${token}` header
3. **Backend**: Verify token → Map Cognito sub to database user_id → Store in session → Process request
4. **Session Management**: Token verification creates/loads PHP session with familiar user_id

## Step-by-Step Implementation Plan

### Phase 1: AWS Cognito Setup Reconfiguration
- ✅ Created Cognito User Pool
- 🔄 **Reconfigure as SPA Application** (not traditional web app)
- ✅ Enable PKCE flow (required for SPA)
- ✅ Configure redirect URIs for your domain
- ✅ Set token expiration (recommended: 30 minutes access, 30 days refresh)

### Phase 2: Security Foundation

#### Step 1: Install Required Dependencies
```bash
composer require aws/aws-sdk-php
composer require firebase/php-jwt  # For token parsing (optional optimization)
```

#### Step 2: Security Configuration
Create `config/cognito-security.inc.php`:
```php
// Security settings
const TOKEN_CACHE_DURATION = 300; // 5 minutes token verification cache
const MAX_SESSION_DURATION = 86400; // 24 hours max session
const FAILED_TOKEN_LIMIT = 5; // Max failed token verifications per IP
const SESSION_REGENERATE_INTERVAL = 1800; // 30 minutes
```

#### Step 3: Content Security Policy (CSP)
Add to all HTML pages:
```html
<meta http-equiv="Content-Security-Policy" content="
    default-src 'self';
    script-src 'self' https://*.amazonaws.com https://cognito-idp.REGION.amazonaws.com;
    connect-src 'self' https://*.amazonaws.com https://cognito-idp.REGION.amazonaws.com;
    img-src 'self' data: https:;
    style-src 'self' 'unsafe-inline';
">
```

### Phase 3: Backend Implementation

#### Step 1: Create Cognito Configuration
`config/cognito.inc.php`:
```php
return [
    'region' => 'us-east-1',
    'user_pool_id' => 'us-east-1_XXXXXXXXX',
    'client_id' => 'your-client-id',
    'jwks_uri' => 'https://cognito-idp.REGION.amazonaws.com/USER_POOL_ID/.well-known/jwks.json',
    'issuer' => 'https://cognito-idp.REGION.amazonaws.com/USER_POOL_ID',
    'token_cache_dir' => __DIR__ . '/../cache/cognito/'
];
```

#### Step 2: Token Verification Service
`api/shared/cognito-token-verifier.inc.php`:
```php
class CognitoTokenVerifier {
    private $config;
    private $cache = [];
    
    // Verify token with Cognito (with caching)
    public function verifyToken($token) {
        // 1. Check cache first (5-minute cache)
        // 2. Verify JWT signature against JWKS
        // 3. Validate issuer, audience, expiration
        // 4. Extract user claims (sub, email, etc.)
        // 5. Cache results
    }
    
    // Security: Rate limiting for failed verifications
    public function checkRateLimit($ip) {
        // Track failed attempts per IP
        // Block IP after MAX_FAILED_TOKEN_LIMIT
    }
}
```

#### Step 3: Session Management Service
`api/shared/session-manager.inc.php`:
```php
class SessionManager {
    // Map Cognito sub to PHP session
    public function getOrCreateSession($cognitoSub, $userClaims) {
        // 1. Generate session ID from cognito_sub hash
        // 2. Load existing session or create new one
        // 3. Sync user data with Cognito claims
        // 4. Set secure session parameters
        // 5. Regenerate session ID periodically
    }
    
    // Security: Session fixation protection
    public function regenerateSessionId() {
        if (time() - $_SESSION['last_regeneration'] > SESSION_REGENERATE_INTERVAL) {
            session_regenerate_id(true);
            $_SESSION['last_regeneration'] = time();
        }
    }
}
```

#### Step 4: Authentication Middleware
`api/shared/auth-middleware.inc.php`:
```php
class AuthMiddleware {
    public function authenticate() {
        // 1. Extract Bearer token from Authorization header
        // 2. Verify token with CognitoTokenVerifier
        // 3. Check rate limiting
        // 4. Load/create session with SessionManager
        // 5. Log authentication events
        // 6. Set security headers
        
        // Security measures:
        // - Input validation on token format
        // - Timing attack prevention
        // - Audit logging
        // - IP-based rate limiting
    }
}
```

#### Step 5: Secure API Base
`api/shared/secure-api-base.inc.php`:
```php
// Include in all protected API endpoints
require_once 'auth-middleware.inc.php';
require_once 'logging.inc.php';

// Security headers
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-XSS-Protection: 1; mode=block');
header('Referrer-Policy: strict-origin-when-cross-origin');

// CORS with security
$allowed_origins = ['https://yourdomain.com'];
if (in_array($_SERVER['HTTP_ORIGIN'] ?? '', $allowed_origins)) {
    header('Access-Control-Allow-Origin: ' . $_SERVER['HTTP_ORIGIN']);
}
header('Access-Control-Allow-Credentials: true');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Authorization, Content-Type');

// Authenticate all requests
$auth = new AuthMiddleware();
$auth->authenticate();
```

### Phase 4: Frontend Implementation

#### Step 1: Authentication Flow Decision

**Option A: Cognito Hosted UI** (Simpler, Recommended for MVP)
- User clicks "Sign In" → Redirects to `https://your-domain.auth.region.amazoncognito.com/login`
- Amazon handles entire UI (sign in, sign up, forgot password)
- After auth, redirects to `/auth-callback.html` with authorization code
- Exchange code for tokens and redirect to dashboard

**Option B: Custom UI** (More control, complex)
- Create custom `s3/sign-in.html` based on template
- Use Cognito SDK to authenticate directly from our page
- Handle all auth states (sign up, forgot password, MFA) ourselves

For MVP, **we'll use Option A (Hosted UI)** - simpler and faster to implement.

#### Step 2: Create Auth Callback Page
Create `s3/auth-callback.html`:
```html
<!DOCTYPE html>
<html>
<head>
    <title>Authenticating - Pyri</title>
    <link href="assets/css/custom-style.css" rel="stylesheet">
</head>
<body>
    <div class="container d-flex align-items-center justify-content-center vh-100">
        <div class="text-center">
            <img src="assets/images/logos/pyri-logo-dark.png" alt="Pyri" width="140">
            <h3 class="mt-4">Signing you in...</h3>
            <div class="spinner-border text-primary mt-3"></div>
        </div>
    </div>
    <script src="assets/js/cognito-auth-callback.js"></script>
</body>
</html>
```

#### Step 2: Install OIDC Client Library
Install the official OIDC client for modern authentication:
```bash
# In your project root (where package.json will be)
npm install oidc-client-ts --save
```

Or include via CDN in HTML pages:
```html
<script src="https://unpkg.com/oidc-client-ts@2.0.0/dist/browser/oidc-client-ts.min.js"></script>
```

#### Step 3: Configure Cognito App Client Settings
In AWS Console → Cognito → Your User Pool → App Integration:

**Allowed callback URLs**:
```
http://localhost:3000/auth-callback    (development)
https://yourdomain.com/auth-callback   (production)
```

**Allowed sign out URLs**:
```
http://localhost:3000/                 (development)
https://yourdomain.com/                (production)
```

**OAuth 2.0 Grant Types**: ✅ Authorization code grant
**OpenID Connect Scopes**: ✅ openid ✅ email ✅ profile

#### Step 4: Create Cognito Authentication Module
`s3/assets/js/cognito-auth.js`:
```javascript
import { UserManager } from "oidc-client-ts";

// Cognito OIDC Configuration
const cognitoAuthConfig = {
    authority: "https://cognito-idp.REGION.amazonaws.com/USER_POOL_ID",  // Replace with your values
    client_id: "YOUR_CLIENT_ID",                                        // Replace with your client ID
    redirect_uri: window.location.origin + "/auth-callback",            // Callback URL
    post_logout_redirect_uri: window.location.origin + "/",             // Logout redirect
    response_type: "code",
    scope: "openid email profile",                                      // Requested scopes
    automaticSilentRenew: true,                                         // Auto-refresh tokens
    silent_redirect_uri: window.location.origin + "/silent-callback",   // Silent refresh
    loadUserInfo: true                                                  // Load additional user info
};

// Create UserManager instance
export const userManager = new UserManager({
    ...cognitoAuthConfig,
});

// Enhanced sign out that clears everything
export async function signOutRedirect() {
    const clientId = cognitoAuthConfig.client_id;
    const logoutUri = encodeURIComponent(cognitoAuthConfig.post_logout_redirect_uri);
    const cognitoDomain = "https://YOUR_DOMAIN.auth.REGION.amazoncognito.com";  // Replace
    
    // Clear local storage
    await userManager.removeUser();
    
    // Redirect to Cognito logout
    window.location.href = `${cognitoDomain}/logout?client_id=${clientId}&logout_uri=${logoutUri}`;
}

// Get current user and tokens
export async function getCurrentUser() {
    try {
        return await userManager.getUser();
    } catch (error) {
        console.error('Failed to get current user:', error);
        return null;
    }
}

// Check if user is authenticated
export async function isAuthenticated() {
    const user = await getCurrentUser();
    return user && !user.expired;
}

// Get access token for API calls
export async function getAccessToken() {
    const user = await getCurrentUser();
    return user?.access_token || null;
}

// Setup token refresh error handling
userManager.events.addAccessTokenExpired(() => {
    console.log('Access token expired - user needs to re-authenticate');
    signOutRedirect();
});

userManager.events.addSilentRenewError((error) => {
    console.error('Silent token renewal failed:', error);
    signOutRedirect();
});
```

#### Step 5: Update Sign In Button on Homepage
Update the Sign In button on `s3/index.html`:
```html
<!-- Change line 48 from static link to JavaScript handler -->
<a href="#" id="sign-in-btn" class="btn btn-primary btn-pyri my-3 my-md-0">Sign In</a>

<script type="module">
    import { userManager } from "./assets/js/cognito-auth.js";

    document.getElementById("sign-in-btn").addEventListener("click", async (e) => {
        e.preventDefault();
        await userManager.signinRedirect();
    });
</script>
```

#### Step 6: Create Auth Callback Handler
Update `s3/auth-callback.html`:
```html
<!DOCTYPE html>
<html>
<head>
    <title>Authenticating - Pyri</title>
    <link href="assets/css/custom-style.css" rel="stylesheet">
</head>
<body>
    <div class="container d-flex align-items-center justify-content-center vh-100">
        <div class="text-center">
            <img src="assets/images/logos/pyri-logo-dark.png" alt="Pyri" width="140">
            <h3 class="mt-4">Signing you in...</h3>
            <div class="spinner-border text-primary mt-3"></div>
        </div>
    </div>

    <script type="module">
        import { userManager } from "./assets/js/cognito-auth.js";

        userManager.signinCallback().then(function (user) {
            console.log('Sign-in successful:', user.profile?.email);
            
            // Store tokens and redirect to dashboard
            if (user && user.access_token) {
                // Redirect to main app
                window.location.href = '/library';
            }
        }).catch(function (error) {
            console.error('Sign-in callback error:', error);
            
            // Redirect to homepage with error
            window.location.href = '/?error=auth_failed';
        });
    </script>
</body>
</html>
```

#### Step 7: Create Silent Refresh Handler
Create `s3/silent-callback.html`:
```html
<!DOCTYPE html>
<html>
<head>
    <title>Refreshing - Pyri</title>
</head>
<body>
    <script type="module">
        import { userManager } from "./assets/js/cognito-auth.js";
        
        // Handle silent token refresh
        userManager.signinSilentCallback()
            .catch((error) => {
                console.error('Silent refresh failed:', error);
            });
    </script>
</body>
</html>
```

#### Step 8: Add Sign Out to Profile Menu
Update profile dropdown on authenticated pages:
```javascript
// Add to existing profile dropdown menu
const profileMenu = document.querySelector('.profile-dropdown');
profileMenu.innerHTML += `
    <div class="dropdown-divider"></div>
    <a href="#" class="dropdown-item" id="sign-out-btn">
        <i class="bi bi-box-arrow-right"></i> Sign Out
    </a>
`;

// Handle sign out
import { signOutRedirect } from './assets/js/cognito-auth.js';

document.getElementById('sign-out-btn').addEventListener('click', async (e) => {
    e.preventDefault();
    await signOutRedirect();
});
```

#### Step 4: Secure API Client
`s3/assets/js/secure-api-client.js`:
```javascript
class SecureApiClient {
    async makeRequest(url, options = {}) {
        const token = cognitoAuth.getValidToken();
        if (!token) {
            cognitoAuth.redirectToLogin();
            return;
        }
        
        const defaultHeaders = {
            'Authorization': `Bearer ${token}`,
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest' // CSRF protection
        };
        
        const config = {
            ...options,
            headers: { ...defaultHeaders, ...(options.headers || {}) }
        };
        
        try {
            const response = await fetch(url, config);
            
            // Security: Handle authentication failures
            if (response.status === 401) {
                // Try token refresh once
                if (await cognitoAuth.refreshToken()) {
                    return this.makeRequest(url, options); // Retry once
                } else {
                    cognitoAuth.logout();
                    return;
                }
            }
            
            // Security: Validate response headers
            this.validateSecurityHeaders(response);
            
            return response;
        } catch (error) {
            console.error('API request failed:', error);
            throw error;
        }
    }
    
    // Security: Validate expected security headers
    validateSecurityHeaders(response) {
        const requiredHeaders = [
            'x-content-type-options',
            'x-frame-options',
            'x-xss-protection'
        ];
        
        requiredHeaders.forEach(header => {
            if (!response.headers.get(header)) {
                console.warn(`Missing security header: ${header}`);
            }
        });
    }
}
```

### Phase 5: Database Integration with Security

#### Step 1: Secure User Sync Migration
`migrations/AddSecureCognitoUserSync.php`:
```sql
CREATE TABLE user_sessions (
    session_id VARCHAR(128) PRIMARY KEY,
    cognito_sub VARCHAR(255) UNIQUE NOT NULL,
    user_data JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_active TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    ip_address VARCHAR(45),
    user_agent_hash VARCHAR(64), -- Hashed user agent for session validation
    is_active BOOLEAN DEFAULT TRUE,
    
    INDEX idx_cognito_sub (cognito_sub),
    INDEX idx_last_active (last_active),
    INDEX idx_ip_address (ip_address)
);

CREATE TABLE auth_audit_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    cognito_sub VARCHAR(255),
    event_type ENUM('login', 'logout', 'token_refresh', 'failed_auth', 'suspicious_activity'),
    ip_address VARCHAR(45),
    user_agent_hash VARCHAR(64),
    timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    details JSON,
    
    INDEX idx_cognito_sub (cognito_sub),
    INDEX idx_event_type (event_type),
    INDEX idx_timestamp (timestamp),
    INDEX idx_ip_address (ip_address)
);
```

#### Step 2: Secure Session Storage
`api/shared/secure-user-sync.inc.php`:
```php
class SecureUserSync {
    // Security: Hash sensitive session data
    public function syncUser($cognitoSub, $userClaims, $ipAddress, $userAgent) {
        // 1. Validate cognito_sub format
        // 2. Sanitize user claims
        // 3. Hash user agent for session validation
        // 4. Log authentication event
        // 5. Clean up old sessions
        // 6. Sync with local user database
    }
    
    // Security: Session validation
    public function validateSession($sessionId, $ipAddress, $userAgent) {
        // 1. Check session exists and is active
        // 2. Validate IP address (optional: allow IP changes)
        // 3. Validate user agent hash
        // 4. Check session age
        // 5. Update last_active timestamp
    }
    
    // Security: Cleanup old sessions
    public function cleanupSessions() {
        // Remove sessions older than MAX_SESSION_DURATION
        // Remove inactive sessions
        // Log cleanup activity
    }
}
```

### Phase 6: Security Monitoring & Audit

#### Step 1: Security Event Logging
`api/shared/security-logger.inc.php`:
```php
class SecurityLogger {
    public function logAuthEvent($event, $cognitoSub, $ipAddress, $userAgent, $details = []) {
        // Log to database
        // Log to files (with rotation)
        // Alert on suspicious patterns
        // Integration with monitoring systems
    }
    
    // Security: Detect suspicious patterns
    public function detectAnomalies($cognitoSub, $ipAddress) {
        // Multiple IPs for same user
        // Rapid token refresh attempts
        // Unusual access patterns
        // Geographic anomalies (optional)
    }
}
```

#### Step 2: Rate Limiting Service
`api/shared/rate-limiter.inc.php`:
```php
class RateLimiter {
    // IP-based rate limiting
    public function checkIPLimit($ipAddress, $action, $limit, $window) {
        // Track requests per IP per time window
        // Block excessive requests
        // Exponential backoff for repeated violations
    }
    
    // User-based rate limiting
    public function checkUserLimit($cognitoSub, $action, $limit, $window) {
        // Track requests per user per time window
        // Prevent account-specific abuse
    }
    
    // Security: Implement CAPTCHA after threshold
    public function requireCaptcha($identifier) {
        // Return captcha requirement
        // Track captcha completion
    }
}
```

### Phase 7: Protected Routes Implementation

#### Step 1: Frontend Route Protection
`s3/assets/js/route-guard.js`:
```javascript
class RouteGuard {
    constructor() {
        this.protectedPaths = [
            '/reading-interface',
            '/library',
            '/user-profile',
            '/admin'
        ];
        this.init();
    }
    
    init() {
        // Check authentication on page load
        if (this.isProtectedRoute() && !cognitoAuth.isAuthenticated()) {
            cognitoAuth.redirectToLogin();
            return;
        }
        
        // Set up navigation guards
        this.setupNavigationGuards();
    }
    
    // Security: Prevent unauthorized navigation
    setupNavigationGuards() {
        // Intercept navigation attempts
        // Check authentication before allowing navigation
        // Handle deep linking with authentication
    }
}
```

#### Step 2: API Endpoint Protection
Update all protected API endpoints to include:
```php
require_once 'shared/secure-api-base.inc.php';
// All authentication and security headers are now handled
```

### Phase 8: Testing & Security Validation

#### Step 0: Automated Testing Strategy for Puppeteer/Playwright

##### **Option A: Test User with Environment Variables (Main Implementation)**
Create a bypass mechanism for automated testing that works only in development/test environments:

**1. Environment-Based Test User Configuration**
Create `.env.local` (add to .gitignore):
```bash
# Test user for automated testing (development only)
TEST_USER_ENABLED=true
TEST_USER_EMAIL=puppeteer@test.local
TEST_USER_PASSWORD=PuppeteerTest123!
TEST_USER_COGNITO_SUB=test-sub-12345
TEST_USER_SESSION_TOKEN=test-jwt-token-for-puppeteer
```

**2. Database Migration for Test User**
Create migration `migrations/UpdateExistingTestUser.php`:
```php
<?php
use Phinx\Migration\AbstractMigration;

class UpdateExistingTestUser extends AbstractMigration
{
    public function up()
    {
        // Update existing user ID 1 to be the test user in development/test environments only
        if (getenv('APP_ENV') !== 'production') {
            // Add cognito_sub column if it doesn't exist
            $this->execute("
                ALTER TABLE users 
                ADD COLUMN IF NOT EXISTS cognito_sub VARCHAR(255) UNIQUE,
                ADD COLUMN IF NOT EXISTS is_test_user BOOLEAN DEFAULT FALSE
            ");
            
            // Update existing user ID 1 to be the test user
            $this->execute("
                UPDATE users 
                SET 
                    email = 'puppeteer@test.local',
                    cognito_sub = 'test-sub-12345',
                    full_name = 'Puppeteer Test User',
                    is_test_user = 1,
                    updated_at = NOW()
                WHERE id = 1
            ");
            
            // Create test user session data
            $this->execute("
                INSERT IGNORE INTO user_sessions (
                    session_id,
                    cognito_sub,
                    user_data,
                    ip_address,
                    user_agent_hash,
                    is_active
                ) VALUES (
                    'test-session-puppeteer',
                    'test-sub-12345',
                    JSON_OBJECT('user_id', 1, 'email', 'puppeteer@test.local'),
                    '127.0.0.1',
                    SHA2('Puppeteer', 256),
                    1
                )
            ");
        }
    }
    
    public function down()
    {
        $this->execute("DELETE FROM user_sessions WHERE cognito_sub = 'test-sub-12345'");
        // Reset user 1 to original state (optional - could keep as test user)
        $this->execute("
            UPDATE users 
            SET 
                cognito_sub = NULL,
                is_test_user = 0
            WHERE id = 1 AND cognito_sub = 'test-sub-12345'
        ");
    }
}
```

**3. Test Authentication Bypass Middleware**
`api/shared/test-auth-bypass.inc.php`:
```php
<?php
// CRITICAL: Only works in development/test environments
class TestAuthBypass {
    public static function isEnabled() {
        // Multiple safety checks
        return $_ENV['APP_ENV'] !== 'production' 
            && $_ENV['TEST_USER_ENABLED'] === 'true'
            && ($_SERVER['HTTP_USER_AGENT'] ?? '') === 'Puppeteer';
    }
    
    public static function authenticate() {
        if (!self::isEnabled()) {
            return false;
        }
        
        // Check for test token in Authorization header
        $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if ($authHeader === 'Bearer ' . $_ENV['TEST_USER_SESSION_TOKEN']) {
            // Create test session
            $_SESSION['user_id'] = 1; // Use existing test user ID
            $_SESSION['cognito_sub'] = $_ENV['TEST_USER_COGNITO_SUB'];
            $_SESSION['email'] = $_ENV['TEST_USER_EMAIL'];
            $_SESSION['is_test_user'] = true;
            
            // Log test authentication
            flog(LEVEL_INFO, 'Test user authenticated via Puppeteer', 'test');
            return true;
        }
        
        return false;
    }
}
```

**4. Integrate with AuthMiddleware**
Update `api/shared/auth-middleware.inc.php`:
```php
class AuthMiddleware {
    public function authenticate() {
        // Check test bypass first (dev/test only)
        if ($_ENV['APP_ENV'] !== 'production') {
            require_once 'test-auth-bypass.inc.php';
            if (TestAuthBypass::authenticate()) {
                return $_SESSION['user_id'];
            }
        }
        
        // Normal Cognito authentication flow...
    }
}
```

**5. Puppeteer Test Helper**
`test/helpers/cognito-test-auth.js`:
```javascript
class CognitoTestAuth {
    constructor() {
        this.testToken = process.env.TEST_USER_SESSION_TOKEN || 'test-jwt-token-for-puppeteer';
        this.testEmail = process.env.TEST_USER_EMAIL || 'puppeteer@test.local';
    }
    
    // Inject test authentication for Puppeteer
    async authenticateTest(page) {
        // Set custom user agent to identify Puppeteer
        await page.setUserAgent('Puppeteer');
        
        // Inject test token into requests
        await page.setExtraHTTPHeaders({
            'Authorization': `Bearer ${this.testToken}`
        });
        
        // Or inject into sessionStorage for frontend
        await page.evaluateOnNewDocument((token) => {
            window.localStorage.setItem('test_mode', 'true');
            window.sessionStorage.setItem('access_token', token);
        }, this.testToken);
    }
    
    // Skip Cognito login flow entirely
    async bypassLogin(page) {
        await this.authenticateTest(page);
        
        // Navigate directly to authenticated page
        await page.goto('http://localhost/library');
        
        // Verify authentication worked
        const isAuthenticated = await page.evaluate(() => {
            return window.sessionStorage.getItem('access_token') !== null;
        });
        
        return isAuthenticated;
    }
}

module.exports = CognitoTestAuth;
```

##### **Option B: Real Cognito Integration Tests (Code Review Agent Task)**

**CRITICAL REQUIREMENT**: The code-quality-engineer agent MUST implement Option B as part of test coverage validation for each commit. This ensures that:

1. **Real Cognito Authentication Testing**: Every commit that touches authentication code must be validated against actual Cognito services
2. **Login Flow Validation**: Automated tests must verify the complete user journey from sign-in to authenticated API calls
3. **Token Handling Verification**: Tests must validate token refresh, expiration, and error handling scenarios

**Code Review Agent Implementation Requirements**:
- **Trigger**: After any changes to authentication middleware, Cognito configuration, or auth-related frontend code
- **Test Suite**: Create `test/cognito-integration/real-auth-tests.js` that performs:
  - Real Cognito Hosted UI login flow automation
  - Token exchange and validation testing
  - API authentication with real tokens
  - Error scenario testing (expired tokens, invalid credentials)
- **Environment Setup**: Agent must validate that test Cognito user pool and test credentials are properly configured
- **Reporting**: Integration test results must be included in code review reports with pass/fail status for each auth scenario

**Implementation Priority**: Code review agent should implement this during the first authentication-related code review after Option A is deployed.

##### **Documentation Requirements**

**CLAUDE.md Integration**: Add the following rule to the project's CLAUDE.md file:

```markdown
## Test Authentication for API Testing

**MANDATORY**: When using curl, Puppeteer, Playwright, or any backend API calls for testing purposes, ALWAYS use the test user authentication:

### Test User Credentials (Development/Test Only)
- **User ID**: 1 (existing test user)
- **Email**: puppeteer@test.local
- **Cognito Sub**: test-sub-12345
- **Test Token**: test-jwt-token-for-puppeteer

### Usage Examples

#### Curl Commands
```bash
# Always include test authentication header
curl -X GET "http://localhost/api/library" \
     -H "Authorization: Bearer test-jwt-token-for-puppeteer" \
     -H "User-Agent: Puppeteer"
```

#### Puppeteer/Playwright Tests
```javascript
// Set test headers before API calls
await page.setExtraHTTPHeaders({
    'Authorization': 'Bearer test-jwt-token-for-puppeteer'
});
await page.setUserAgent('Puppeteer');
```

#### MCP Tool Usage
When using MCP tools for API testing, include the test authentication:
```bash
# Example with mcp__curl
Authorization: Bearer test-jwt-token-for-puppeteer
User-Agent: Puppeteer
```

**CRITICAL**: These credentials only work in development/test environments where `APP_ENV !== 'production'` and `TEST_USER_ENABLED=true`.
```


#### **Recommended Testing Approach**

For optimal testing with Puppeteer/Playwright MCP:

1. **Use Option A (Test User Bypass)** for:
   - Fast, repeatable tests
   - CI/CD pipeline integration
   - Local development testing
   - No AWS costs or rate limits

2. **Use Option B (Code Review Agent Integration)** for:
   - Complete end-to-end validation on commits
   - Real authentication service testing
   - Production readiness verification
   - Comprehensive error scenario coverage

3. **Implementation in Puppeteer Tests**:
```javascript
// Example Puppeteer test with authentication
const CognitoTestAuth = require('./helpers/cognito-test-auth');

describe('Authenticated Pages', () => {
    let page;
    let auth;
    
    beforeEach(async () => {
        page = await browser.newPage();
        auth = new CognitoTestAuth();
        
        // Bypass authentication for test
        await auth.authenticateTest(page);
    });
    
    test('Library page loads for authenticated user', async () => {
        await page.goto('http://localhost/library');
        
        // Test authenticated functionality
        const userMenu = await page.$('.user-profile-menu');
        expect(userMenu).toBeTruthy();
    });
});
```

4. **Security Safeguards**:
   - Test bypass ONLY works when ALL conditions are met:
     - APP_ENV is 'development' or 'test' (never 'production')
     - TEST_USER_ENABLED is explicitly set to 'true'
     - User-Agent header is 'Puppeteer'
     - Correct test token is provided
   - Test user has limited permissions
   - All test authentications are logged
   - Test user data is isolated from production data

#### Step 1: Comprehensive Security Testing
```bash
# Security testing checklist:

# 1. Authentication Flow Testing
- [ ] SPA login with PKCE flow
- [ ] Token refresh mechanism
- [ ] Automatic logout on token expiration
- [ ] Session timeout handling
- [ ] Cross-tab synchronization

# 2. Security Header Testing
- [ ] CSP headers prevent XSS
- [ ] CORS configuration is restrictive
- [ ] Security headers present on all responses
- [ ] No sensitive data in client-side storage

# 3. Rate Limiting Testing
- [ ] IP-based rate limiting works
- [ ] User-based rate limiting works
- [ ] Exponential backoff implemented
- [ ] CAPTCHA integration functional

# 4. Token Security Testing
- [ ] Token validation against Cognito JWKS
- [ ] Expired token rejection
- [ ] Malformed token rejection
- [ ] Token signature verification

# 5. Session Security Testing
- [ ] Session fixation protection
- [ ] Session regeneration on privilege change
- [ ] Session cleanup on logout
- [ ] Concurrent session handling
```

#### Step 2: Penetration Testing Scenarios
```bash
# Common attack vectors to test:

# 1. XSS Protection
- Test script injection in user inputs
- Test token extraction attempts
- Validate CSP effectiveness

# 2. CSRF Protection
- Test cross-origin requests
- Validate X-Requested-With headers
- Test state parameter validation

# 3. Token Manipulation
- Test with modified JWT tokens
- Test with expired tokens
- Test token replay attacks

# 4. Session Attacks
- Test session fixation
- Test concurrent session handling
- Test session hijacking scenarios
```

### Phase 9: Production Deployment & Monitoring

#### Step 1: Environment Configuration
```php
// Production security settings
return [
    'cognito' => [
        'region' => $_ENV['AWS_COGNITO_REGION'],
        'user_pool_id' => $_ENV['AWS_COGNITO_USER_POOL_ID'],
        'client_id' => $_ENV['AWS_COGNITO_CLIENT_ID'],
    ],
    'security' => [
        'token_cache_duration' => 300,
        'max_session_duration' => 86400,
        'session_regenerate_interval' => 1800,
        'rate_limit_window' => 3600,
        'max_failed_attempts' => 5,
        'require_https' => true,
        'secure_cookies' => true,
        'samesite_cookies' => 'strict'
    ],
    'monitoring' => [
        'log_auth_events' => true,
        'alert_on_anomalies' => true,
        'cloudwatch_integration' => true
    ]
];
```

#### Step 2: Monitoring & Alerting
```yaml
# CloudWatch Alarms (example configuration)
auth_failure_rate:
  metric: failed_auth_events_per_minute
  threshold: 10
  action: sns_notification

suspicious_activity:
  metric: anomaly_detection_score
  threshold: 0.8
  action: security_team_alert

token_refresh_failures:
  metric: token_refresh_failures_per_hour
  threshold: 50
  action: investigate_cognito_issues

session_cleanup_failures:
  metric: failed_session_cleanups
  threshold: 5
  action: database_health_check
```

#### Step 3: Security Compliance
```bash
# Compliance checklist:

# OWASP Top 10 Protection
- [ ] Injection prevention (parameterized queries)
- [ ] Broken authentication protection (secure tokens)
- [ ] Sensitive data exposure prevention (no tokens in logs)
- [ ] XML external entities prevention (not applicable)
- [ ] Broken access control prevention (token validation)
- [ ] Security misconfiguration prevention (security headers)
- [ ] Cross-site scripting prevention (CSP, input validation)
- [ ] Insecure deserialization prevention (token validation)
- [ ] Known vulnerabilities prevention (dependency updates)
- [ ] Insufficient logging prevention (comprehensive audit logs)

# Additional Security Measures
- [ ] HTTPS enforcement
- [ ] Security headers implementation
- [ ] Input validation and sanitization
- [ ] Rate limiting implementation
- [ ] Audit logging
- [ ] Regular security updates
```

## File Structure
```
/var/www/html/
├── api/
│   └── shared/
│       ├── secure-api-base.inc.php          # Security headers & auth middleware
│       ├── cognito-token-verifier.inc.php   # Token validation with caching
│       ├── session-manager.inc.php          # Session mapping & management
│       ├── auth-middleware.inc.php          # Request authentication
│       ├── security-logger.inc.php          # Audit logging & monitoring
│       ├── rate-limiter.inc.php             # Rate limiting & abuse prevention
│       └── secure-user-sync.inc.php         # User synchronization
├── config/
│   ├── cognito.inc.php                      # Cognito configuration
│   └── cognito-security.inc.php             # Security settings
├── s3/
│   └── assets/
│       └── js/
│           ├── cognito-auth.js              # SPA authentication module
│           ├── secure-api-client.js         # Secure API client
│           └── route-guard.js               # Frontend route protection
├── migrations/
│   └── AddSecureCognitoUserSync.php         # Database schema for sessions
└── cache/
    └── cognito/                             # Token verification cache
```

## Security Architecture Summary

### 🔐 **Multi-Layer Security Approach**

1. **Frontend Security (SPA)**:
   - PKCE flow for authorization
   - SessionStorage (not localStorage)
   - Automatic token refresh
   - CSP headers prevent XSS
   - Route guards protect navigation

2. **Backend Security (API)**:
   - JWT signature verification
   - Token caching (5-minute windows)
   - Rate limiting (IP + user-based)
   - Session mapping & validation
   - Comprehensive audit logging

3. **Transport Security**:
   - HTTPS enforcement
   - Secure CORS configuration
   - Security headers (CSP, XSS, etc.)
   - SameSite cookie attributes

4. **Monitoring & Compliance**:
   - Real-time anomaly detection
   - OWASP Top 10 protection
   - CloudWatch integration
   - Security event alerting

### 🎯 **Key Security Benefits**

✅ **Token Security**: Verified against Cognito JWKS with caching
✅ **Session Security**: Server-side storage with fixation protection  
✅ **Rate Limiting**: Prevents brute force and abuse attacks
✅ **Audit Trail**: Complete logging of authentication events
✅ **XSS Protection**: CSP headers and input validation
✅ **CSRF Protection**: Custom headers and origin validation
✅ **Anomaly Detection**: Automated suspicious activity alerts

### 🚀 **Implementation Priority**

1. **Phase 1-3**: Core authentication infrastructure
2. **Phase 4-5**: Frontend integration & database sync
3. **Phase 6-7**: Security monitoring & route protection  
4. **Phase 8-9**: Testing, validation & production deployment

## Next Steps
1. **Reconfigure Cognito**: Change from traditional to SPA application
2. **Install Dependencies**: AWS SDK and JWT library
3. **Create Security Configuration**: Set up security constants and CSP
4. **Implement Token Verification**: Build JWT validation with caching
5. **Build Session Management**: Map tokens to PHP sessions securely

This architecture provides **enterprise-grade security** while maintaining the simplicity of SPA authentication patterns with your existing PHP backend infrastructure.

## Migration from Hardcoded User ID to Cognito Authentication

### Current State Analysis

**CRITICAL FINDING**: The codebase currently has **no real authentication system**. Analysis of 40+ API endpoints reveals a consistent pattern where all operations default to `user_id = 1`:

#### Common Hardcoded Patterns Found:
```php
// Pattern 1: Session fallback to user ID 1 (most common)
$userId = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 1;

// Pattern 2: Nested array access with fallback
$userId = $_SESSION['user']['id'] ?? 1;

// Pattern 3: Direct hardcoding for testing
$userId = 1; // Test user ID for now

// Pattern 4: GET parameter with fallback
$userId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 1;
```

#### Affected API Endpoints (40+ files):
- `/api/onboarding---.php` - User onboarding data
- `/api/_user-avatar.php` - User profile pictures  
- `/api/library---.php` - Personal library access
- `/api/_chat.php` - Chat conversations
- `/api/_chat_conversation.php` - Chat history
- `/api/reading-interface---.php` - Reading progress
- `/api/_writing-categories.php` - Writing workspace
- `/api/_user-profile.php` - User profile data
- `/api/admin-ai-performance-metrics---.php` - Admin metrics
- **All other API endpoints** follow similar patterns

### Migration Strategy: Phased Rollout

#### **Phase A: Infrastructure Preparation (Safe)**
*No user impact - backend preparation only*

1. **Install Dependencies**:
   ```bash
   composer require aws/aws-sdk-php firebase/php-jwt
   ```

2. **Create Authentication Infrastructure**:
   - Deploy all token verification services
   - Create session management system
   - Set up database tables for user sessions
   - Configure Cognito integration (no frontend changes yet)

3. **Create Migration Helper**:
   ```php
   // api/shared/auth-migration.inc.php
   class AuthMigration {
       // Detect if request has Cognito token
       public static function hasToken() {
           $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
           return strpos($authHeader, 'Bearer ') === 0;
       }
       
       // Get user ID - NEW authenticated method or fallback to old
       public static function getUserId() {
           if (self::hasToken()) {
               // New Cognito authentication
               $auth = new AuthMiddleware();
               return $auth->authenticate(); // Returns user_id from session
           } else {
               // Legacy fallback during migration
               return $_SESSION['user_id'] ?? 1;
           }
       }
   }
   ```

#### **Phase B: Gradual API Migration (Backward Compatible)**
*Each endpoint migrated individually with fallback support*

1. **Update Each API Endpoint Pattern**:
   ```php
   // BEFORE (40+ files):
   $userId = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 1;
   
   // AFTER (migration-ready):
   require_once 'shared/auth-migration.inc.php';
   $userId = AuthMigration::getUserId();
   ```

2. **Migration Order Priority**:
   ```bash
   # High Priority (user-facing functionality)
   1. api/_user-profile.php
   2. api/library---.php  
   3. api/reading-interface---.php
   4. api/_chat.php
   5. api/_chat_conversation.php
   
   # Medium Priority (features)
   6. api/onboarding---.php
   7. api/_writing-categories.php
   8. api/_user-avatar.php
   
   # Low Priority (admin/metrics)
   9. api/admin-*.php files
   10. api/environment-config.php
   ```

3. **Migration Testing Per Endpoint**:
   ```bash
   # Test each endpoint individually
   # WITHOUT token (legacy mode)
   curl -X GET "http://localhost/api/library" 
   # Should work with user_id = 1
   
   # WITH token (Cognito mode) 
   curl -X GET "http://localhost/api/library" \
        -H "Authorization: Bearer eyJ..."
   # Should work with actual user data
   ```

#### **Phase C: Frontend Integration (User-Facing)**
*Deploy login screens and token handling*

1. **Deploy Login Interface (Using Cognito Hosted UI)**:
   - **Sign In Entry Point**: Update "Sign In" button on `/index.html` (line 48)
   - Change from `<a href="sign-in">` to JavaScript that redirects to Cognito:
     ```javascript
     document.querySelector('.btn-primary').addEventListener('click', (e) => {
         e.preventDefault();
         window.location.href = cognitoAuth.getLoginUrl();
         // Returns: https://your-domain.auth.region.amazoncognito.com/login?...
     });
     ```
   - Amazon's Hosted UI handles sign in, sign up, forgot password
   - After auth, redirects to `/auth-callback.html` with authorization code
   - Callback page exchanges code for tokens and redirects to dashboard
   - **Sign Out Button**: Add to profile dropdown menu on all authenticated pages
   - Sign out redirects to Cognito logout URL, then back to homepage

2. **Gradual Page Migration**:
   ```javascript
   // Per-page rollout strategy
   const PAGES_WITH_AUTH = [
       '/user-profile',     // Start here - low risk
       '/library',          // Core functionality  
       '/reading-interface', // Main app feature
       '/homepage',         // Last - highest traffic
   ];
   ```

3. **Frontend Fallback Support**:
   ```javascript
   // Allow both authenticated and fallback modes during migration
   class ApiClient {
       makeRequest(url, options = {}) {
           const token = this.getStoredToken();
           if (token) {
               // Use Cognito authentication
               options.headers = {
                   'Authorization': `Bearer ${token}`,
                   ...options.headers
               };
           }
           // If no token, API will use legacy user_id = 1 fallback
           return fetch(url, options);
       }
   }
   ```

#### **Phase D: Migration Validation & Cleanup**
*Remove fallbacks and enforce authentication*

1. **Remove Legacy Fallbacks**:
   ```php
   // BEFORE (migration phase):
   $userId = AuthMigration::getUserId(); // Has fallback to user_id = 1
   
   // AFTER (production):
   require_once 'shared/secure-api-base.inc.php'; 
   // Authentication is required - no fallbacks
   $userId = $_SESSION['user_id']; // Guaranteed to exist after auth
   ```

2. **Database Migration**: 
   ```sql
   -- Update any existing data tied to user_id = 1
   -- Split into actual user accounts based on usage patterns
   UPDATE user_library SET user_id = ? WHERE user_id = 1 AND created_date > ?;
   UPDATE chat_conversations SET user_id = ? WHERE user_id = 1 AND ip_address = ?;
   ```

3. **Remove Test User Data**:
   ```sql
   -- Clean up test data after migration
   DELETE FROM users WHERE id = 1 AND email = 'test@example.com';
   ```

### Migration File Changes Required

#### **Step 1: Create Migration Helper** 
`api/shared/auth-migration.inc.php`:
```php
<?php
require_once 'auth-middleware.inc.php';

class AuthMigration {
    public static function getUserId() {
        // Check if we have Cognito authentication
        $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if (strpos($authHeader, 'Bearer ') === 0) {
            try {
                $auth = new AuthMiddleware();
                $auth->authenticate(); // Sets up session
                return $_SESSION['user_id'];
            } catch (Exception $e) {
                // Log authentication failure but don't break existing functionality
                flog(LEVEL_WARNING, 'Migration auth failed: ' . $e->getMessage(), 'auth');
                return 1; // Fallback during migration
            }
        }
        
        // Legacy behavior during migration phase
        return $_SESSION['user_id'] ?? 1;
    }
}
?>
```

#### **Step 2: Bulk Update API Endpoints**
*Update all 40+ files with single pattern replacement:*

```bash
# Find and replace across all API files
find /var/www/html/api -name "*.php" -type f -exec grep -l "\$userId.*=.*1" {} \; | while read file; do
    echo "Updating: $file"
    
    # Replace common patterns
    sed -i 's/\$userId = isset(\$_SESSION\[\x27user_id\x27\]) ? \$_SESSION\[\x27user_id\x27\] : 1;/require_once \x27shared\/auth-migration.inc.php\x27;\n\$userId = AuthMigration::getUserId();/g' "$file"
    
    sed -i 's/\$userId = \$_SESSION\[\x27user\x27\]\[\x27id\x27\] ?? 1;/require_once \x27shared\/auth-migration.inc.php\x27;\n\$userId = AuthMigration::getUserId();/g' "$file"
    
    sed -i 's/\$userId = 1; \/\/ Test user ID/require_once \x27shared\/auth-migration.inc.php\x27;\n\$userId = AuthMigration::getUserId();/g' "$file"
done
```

#### **Step 3: Database User Session Management**
*Handle the transition from single user to multi-user:*

```sql
-- Migration to handle existing user_id = 1 data
CREATE TABLE user_migration_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    old_user_id INT,
    new_cognito_sub VARCHAR(255),
    migration_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    data_migrated JSON -- What data was migrated
);

-- Identify unique usage patterns for user_id = 1 data
SELECT 
    ip_address,
    COUNT(*) as usage_count,
    MIN(created_at) as first_used,
    MAX(updated_at) as last_used
FROM user_activity 
WHERE user_id = 1 
GROUP BY ip_address
ORDER BY usage_count DESC;
```

### Migration Timeline & Rollback Plan

#### **Week 1: Infrastructure (Zero Risk)**
- ✅ Deploy authentication infrastructure
- ✅ Create migration helper
- ✅ Test token verification in isolation
- ✅ Database schema updates

#### **Week 2: Backend Migration (Low Risk)**  
- 🔄 Update 5-10 API endpoints per day
- ✅ Test each endpoint individually
- ✅ Maintain legacy fallback support
- ✅ Monitor error rates

#### **Week 3: Frontend Integration (Medium Risk)**
- 🔄 Deploy login screens on low-traffic pages first
- ✅ Test user flows with both auth methods
- ✅ Gradual rollout to higher-traffic pages
- ✅ Monitor user adoption rates

#### **Week 4: Production Hardening (High Risk)**
- 🔄 Remove fallbacks on migrated endpoints
- ✅ Enforce authentication requirements  
- ✅ Data migration for user_id = 1 records
- ✅ Performance monitoring and optimization

### Rollback Strategy

#### **Immediate Rollback (Emergency)**
```bash
# Revert to legacy authentication
git checkout HEAD~1 -- api/shared/auth-migration.inc.php
git checkout HEAD~1 -- api/shared/secure-api-base.inc.php

# Disable Cognito authentication in frontend
echo "window.DISABLE_COGNITO = true;" > s3/assets/js/auth-override.js
```

#### **Gradual Rollback (Controlled)**
```php
// Add to auth-migration.inc.php
class AuthMigration {
    public static function getUserId() {
        // Emergency fallback flag
        if (defined('DISABLE_COGNITO_AUTH') && DISABLE_COGNITO_AUTH) {
            return $_SESSION['user_id'] ?? 1;
        }
        
        // Normal migration logic...
    }
}
```

### Migration Success Metrics

#### **Technical Metrics**
- ✅ 0% increase in API error rates during migration
- ✅ < 200ms average response time impact
- ✅ 100% of endpoints support both auth methods
- ✅ Zero security incidents during transition

#### **User Experience Metrics**  
- ✅ < 5% user drop-off during login transition
- ✅ > 80% successful first-time login rate
- ✅ < 24 hour average time to migrate existing users
- ✅ Zero data loss or corruption incidents

#### **Security Metrics**
- ✅ 100% token validation success rate
- ✅ Zero unauthorized access attempts succeed
- ✅ Complete audit trail for all authentication events
- ✅ All OWASP security requirements met

This migration strategy ensures **zero downtime** and **zero data loss** while transitioning from the current hardcoded system to enterprise-grade Cognito authentication.