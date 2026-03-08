/**
 * Frontend Tests for Cognito Authentication
 * 
 * Tests the Cognito authentication flow including:
 * - Configuration loading
 * - Sign-in button functionality  
 * - Authentication state management
 * - Error handling
 * - API integration
 */

const puppeteer = require('puppeteer');

class CognitoAuthTest {
    constructor() {
        this.browser = null;
        this.page = null;
        this.baseUrl = 'http://localhost/';
        this.errors = [];
        this.testResults = {
            total: 0,
            passed: 0,
            failed: 0,
            details: []
        };
    }

    async init() {
        try {
            this.browser = await puppeteer.launch({
                headless: true,
                args: ['--no-sandbox', '--disable-setuid-sandbox']
            });
            this.page = await this.browser.newPage();
            
            // Set up console monitoring
            this.page.on('console', msg => {
                const type = msg.type();
                const text = msg.text();
                
                if (type === 'error') {
                    this.errors.push(`Console Error: ${text}`);
                } else if (type === 'warning') {
                    this.errors.push(`Console Warning: ${text}`);
                }
                
                console.log(`[${type.toUpperCase()}] ${text}`);
            });
            
            // Monitor network failures
            this.page.on('requestfailed', request => {
                this.errors.push(`Network Error: ${request.url()} - ${request.failure().errorText}`);
            });
            
            console.log('Cognito Authentication Test initialized');
        } catch (error) {
            console.error('Failed to initialize test:', error);
            throw error;
        }
    }

    async runTests() {
        console.log('\n🧪 Running Cognito Authentication Tests...\n');

        const tests = [
            'testPageLoad',
            'testCognitoConfigAPI',
            'testSignInButtonExists', 
            'testCognitoAuthInitialization',
            'testSignInButtonClick',
            'testAuthCallbackPage',
            'testSilentRefreshPage',
            'testErrorHandling'
        ];

        for (const testName of tests) {
            await this.runTest(testName);
        }

        await this.generateReport();
    }

    async runTest(testName) {
        this.testResults.total++;
        
        try {
            console.log(`\n▶️  Running ${testName}...`);
            await this[testName]();
            
            this.testResults.passed++;
            this.testResults.details.push({
                name: testName,
                status: 'PASSED',
                error: null
            });
            
            console.log(`✅ ${testName} PASSED`);
            
        } catch (error) {
            this.testResults.failed++;
            this.testResults.details.push({
                name: testName,
                status: 'FAILED',
                error: error.message
            });
            
            console.error(`❌ ${testName} FAILED: ${error.message}`);
        }
    }

    async testPageLoad() {
        await this.page.goto(this.baseUrl, { waitUntil: 'networkidle0' });
        
        // Check page loaded successfully
        const title = await this.page.title();
        if (!title.includes('Pyri')) {
            throw new Error(`Unexpected page title: ${title}`);
        }
        
        // Check for basic page structure
        const mainContent = await this.page.$('body');
        if (!mainContent) {
            throw new Error('Page body not found');
        }
    }

    async testCognitoConfigAPI() {
        // Test the cognito-config API endpoint
        const response = await this.page.evaluate(async () => {
            try {
                const response = await fetch('/api/cognito-config');
                const data = await response.json();
                return { success: response.ok, data };
            } catch (error) {
                return { success: false, error: error.message };
            }
        });

        if (!response.success) {
            throw new Error(`Cognito config API failed: ${response.error}`);
        }

        if (!response.data.success) {
            throw new Error('Cognito config API returned error');
        }

        // Validate required config fields
        const requiredFields = ['authority', 'client_id', 'redirect_uri', 'base_url'];
        for (const field of requiredFields) {
            if (!response.data.data[field]) {
                throw new Error(`Missing required config field: ${field}`);
            }
        }
    }

    async testSignInButtonExists() {
        await this.page.goto(this.baseUrl, { waitUntil: 'networkidle0' });
        
        // Check sign-in button exists
        const signInButton = await this.page.$('a.signin-btn');
        if (!signInButton) {
            throw new Error('Sign-in button not found');
        }
        
        // Check button has correct onclick handler
        const onclick = await this.page.$eval('a.signin-btn', el => el.getAttribute('onclick'));
        if (!onclick || !onclick.includes('handleSignIn')) {
            throw new Error('Sign-in button missing handleSignIn onclick handler');
        }
    }

    async testCognitoAuthInitialization() {
        await this.page.goto(this.baseUrl, { waitUntil: 'networkidle0' });
        
        // Wait for Cognito auth initialization
        await this.page.waitForFunction(() => window.cognitoAuth !== undefined, { timeout: 10000 });
        
        // Test Cognito auth object exists and has required methods
        const authMethods = await this.page.evaluate(() => {
            const auth = window.cognitoAuth;
            return {
                exists: !!auth,
                hasSignIn: typeof auth.signIn === 'function',
                hasSignOut: typeof auth.signOut === 'function',
                hasGetUser: typeof auth.getUser === 'function',
                hasIsAuthenticated: typeof auth.isAuthenticated === 'function',
                isInitialized: !!auth.isInitialized
            };
        });

        if (!authMethods.exists) {
            throw new Error('window.cognitoAuth not initialized');
        }

        if (!authMethods.hasSignIn) {
            throw new Error('cognitoAuth.signIn method not found');
        }

        if (!authMethods.hasSignOut) {
            throw new Error('cognitoAuth.signOut method not found');
        }
    }

    async testSignInButtonClick() {
        await this.page.goto(this.baseUrl, { waitUntil: 'networkidle0' });
        
        // Wait for Cognito auth initialization
        await this.page.waitForFunction(() => window.cognitoAuth !== undefined, { timeout: 10000 });
        
        // Mock the signIn method to test button interaction
        await this.page.evaluate(() => {
            window.cognitoAuth.signIn = async () => {
                window.testSignInCalled = true;
                // Simulate redirect (we can't actually redirect in test)
                return Promise.resolve();
            };
        });
        
        // Click the sign-in button
        await this.page.click('a.signin-btn');
        
        // Check if signIn was called
        const signInCalled = await this.page.evaluate(() => window.testSignInCalled);
        if (!signInCalled) {
            throw new Error('Sign-in method not called when button clicked');
        }
    }

    async testAuthCallbackPage() {
        // Test the auth callback page
        await this.page.goto(this.baseUrl + 'auth-callback', { waitUntil: 'networkidle0' });
        
        // Check page loaded
        const title = await this.page.title();
        if (!title.includes('Authenticating')) {
            throw new Error(`Unexpected callback page title: ${title}`);
        }
        
        // Check for required page elements
        const loadingState = await this.page.$('#loading-state');
        const errorState = await this.page.$('#error-state');
        const successState = await this.page.$('#success-state');
        
        if (!loadingState || !errorState || !successState) {
            throw new Error('Auth callback page missing required state elements');
        }
        
        // Check OpenAPI client is loaded
        const hasApiClient = await this.page.evaluate(() => {
            return typeof PyriApiClient !== 'undefined';
        });
        
        if (!hasApiClient) {
            throw new Error('PyriApiClient not loaded on auth callback page');
        }
    }

    async testSilentRefreshPage() {
        // Test the silent refresh page
        await this.page.goto(this.baseUrl + 'silent-refresh.html', { waitUntil: 'networkidle0' });
        
        // Check page loaded (should be minimal)
        const bodyText = await this.page.evaluate(() => document.body.textContent);
        if (bodyText.trim().length > 100) {
            // Silent refresh should be minimal
            console.warn('Silent refresh page contains unexpected content');
        }
        
        // Check OpenAPI client is loaded
        const hasApiClient = await this.page.evaluate(() => {
            return typeof PyriApiClient !== 'undefined';
        });
        
        if (!hasApiClient) {
            throw new Error('PyriApiClient not loaded on silent refresh page');
        }
    }

    async testErrorHandling() {
        await this.page.goto(this.baseUrl, { waitUntil: 'networkidle0' });
        
        // Wait for initialization
        await this.page.waitForFunction(() => window.cognitoAuth !== undefined, { timeout: 10000 });
        
        // Test error handling in sign-in
        const errorHandled = await this.page.evaluate(async () => {
            try {
                // Mock the signIn method to throw error
                const originalSignIn = window.cognitoAuth.signIn;
                window.cognitoAuth.signIn = async () => {
                    throw new Error('Test error');
                };
                
                // Test the handleSignIn function
                await window.handleSignIn({ preventDefault: () => {} });
                
                // Restore original method
                window.cognitoAuth.signIn = originalSignIn;
                
                return true;
            } catch (error) {
                return false;
            }
        });
        
        if (!errorHandled) {
            throw new Error('Error handling in sign-in not working properly');
        }
    }

    async generateReport() {
        console.log('\n📊 Test Results Summary:');
        console.log('========================');
        console.log(`Total Tests: ${this.testResults.total}`);
        console.log(`Passed: ${this.testResults.passed}`);
        console.log(`Failed: ${this.testResults.failed}`);
        console.log(`Success Rate: ${((this.testResults.passed / this.testResults.total) * 100).toFixed(1)}%`);
        
        if (this.testResults.failed > 0) {
            console.log('\n❌ Failed Tests:');
            this.testResults.details
                .filter(test => test.status === 'FAILED')
                .forEach(test => {
                    console.log(`  - ${test.name}: ${test.error}`);
                });
        }
        
        if (this.errors.length > 0) {
            console.log('\n⚠️  Console Errors/Warnings:');
            this.errors.forEach(error => {
                console.log(`  - ${error}`);
            });
        }
        
        console.log('\n========================');
    }

    async cleanup() {
        if (this.browser) {
            await this.browser.close();
        }
    }
}

// Export for use in other test files
module.exports = CognitoAuthTest;

// Run tests if called directly
if (require.main === module) {
    async function runCognitoTests() {
        const test = new CognitoAuthTest();
        
        try {
            await test.init();
            await test.runTests();
        } catch (error) {
            console.error('Test execution failed:', error);
            process.exit(1);
        } finally {
            await test.cleanup();
        }
        
        // Exit with error code if tests failed
        if (test.testResults.failed > 0) {
            process.exit(1);
        }
    }
    
    runCognitoTests().catch(console.error);
}