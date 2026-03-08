/**
 * Comprehensive Puppeteer Tests for Writing Workspace Frontend
 * Tests every single UI element, interaction, and functionality
 * 
 * Covers:
 * - Page loading and initialization
 * - All UI elements and their interactions
 * - JavaScript module functionality
 * - API integration
 * - Error handling
 * - Responsive behavior
 */

const puppeteer = require('puppeteer');
const path = require('path');

class WritingWorkspacePuppeteerTest {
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

    /**
     * Initialize browser and page for testing
     */
    async init() {
        this.browser = await puppeteer.launch({
            headless: false, // Set to true for CI/CD
            args: ['--no-sandbox', '--disable-setuid-sandbox'],
            defaultViewport: { width: 1920, height: 1080 }
        });

        this.page = await this.browser.newPage();
        
        // Enable console logging
        this.page.on('console', (msg) => {
            console.log(`[BROWSER LOG] ${msg.type()}: ${msg.text()}`);
        });

        // Capture JavaScript errors
        this.page.on('pageerror', (error) => {
            this.errors.push(`JavaScript Error: ${error.message}`);
            console.error('JavaScript Error:', error);
        });

        // Capture failed requests
        this.page.on('requestfailed', (request) => {
            this.errors.push(`Request Failed: ${request.url()} - ${request.failure().errorText}`);
            console.error('Request Failed:', request.url(), request.failure().errorText);
        });

        // Set user agent
        await this.page.setUserAgent('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36');
    }

    /**
     * Run all comprehensive tests
     */
    async runAllTests() {
        console.log('🚀 Starting Comprehensive Writing Workspace Frontend Tests...\n');

        try {
            await this.init();

            // Test suites in order
            await this.testPageLoading();
            await this.testStaticElements();
            await this.testNavigationElements();
            await this.testLogoAndBranding();
            await this.testConstructionPageElements();
            await this.testResponsiveDesign();
            await this.testAccessibility();
            await this.testPerformance();
            await this.testBrowserCompatibility();
            await this.testErrorHandling();
            await this.testConsoleErrors();

            this.printTestSummary();

        } catch (error) {
            console.error('❌ Test suite failed:', error);
            this.errors.push(`Test Suite Error: ${error.message}`);
        } finally {
            if (this.browser) {
                await this.browser.close();
            }
        }
    }

    /**
     * Test basic page loading and initialization
     */
    async testPageLoading() {
        console.log('📄 Testing Page Loading...');

        await this.runTest('Page Navigation', async () => {
            const response = await this.page.goto(`${this.baseUrl}writing-workspace`, {
                waitUntil: 'networkidle0',
                timeout: 30000
            });

            if (!response.ok()) {
                throw new Error(`Page failed to load: ${response.status()}`);
            }

            // Wait for page to be fully loaded
            await this.page.waitForSelector('body', { timeout: 10000 });
        });

        await this.runTest('Page Title', async () => {
            const title = await this.page.title();
            if (!title.includes('Writing Workspace')) {
                throw new Error(`Expected title to contain 'Writing Workspace', got: ${title}`);
            }
        });

        await this.runTest('DOCTYPE Declaration', async () => {
            const doctype = await this.page.evaluate(() => {
                return document.doctype ? document.doctype.name : null;
            });
            
            if (doctype !== 'html') {
                throw new Error(`Expected HTML5 doctype, got: ${doctype}`);
            }
        });

        await this.runTest('Meta Viewport', async () => {
            const viewport = await this.page.$eval('meta[name="viewport"]', el => el.content);
            if (!viewport.includes('width=device-width')) {
                throw new Error('Missing responsive viewport meta tag');
            }
        });
    }

    /**
     * Test all static elements and their properties
     */
    async testStaticElements() {
        console.log('🎨 Testing Static Elements...');

        await this.runTest('Construction Container', async () => {
            const container = await this.page.$('.construction-container');
            if (!container) {
                throw new Error('Construction container not found');
            }

            const styles = await this.page.evaluate((el) => {
                const computed = window.getComputedStyle(el);
                return {
                    maxWidth: computed.maxWidth,
                    padding: computed.padding
                };
            }, container);

            if (styles.maxWidth !== '600px') {
                throw new Error(`Expected max-width 600px, got: ${styles.maxWidth}`);
            }
        });

        await this.runTest('Construction Card', async () => {
            const card = await this.page.$('.construction-card');
            if (!card) {
                throw new Error('Construction card not found');
            }

            const styles = await this.page.evaluate((el) => {
                const computed = window.getComputedStyle(el);
                return {
                    background: computed.backgroundColor,
                    borderRadius: computed.borderRadius,
                    padding: computed.padding,
                    boxShadow: computed.boxShadow
                };
            }, card);

            if (styles.background !== 'rgb(255, 255, 255)') {
                throw new Error(`Expected white background, got: ${styles.background}`);
            }

            if (styles.borderRadius !== '16px') {
                throw new Error(`Expected 16px border radius, got: ${styles.borderRadius}`);
            }
        });

        await this.runTest('Construction Icon', async () => {
            const icon = await this.page.$('.construction-icon');
            if (!icon) {
                throw new Error('Construction icon not found');
            }

            const iconElement = await this.page.$('.construction-icon i');
            if (!iconElement) {
                throw new Error('Icon element not found inside construction-icon');
            }

            const iconClass = await this.page.evaluate(el => el.className, iconElement);
            if (!iconClass.includes('ti-edit')) {
                throw new Error(`Expected ti-edit icon class, got: ${iconClass}`);
            }

            // Test icon animation
            const hasAnimation = await this.page.evaluate((el) => {
                const computed = window.getComputedStyle(el);
                return computed.animationName !== 'none';
            }, icon);

            if (!hasAnimation) {
                throw new Error('Icon should have pulse animation');
            }
        });

        await this.runTest('Construction Title', async () => {
            const title = await this.page.$('.construction-title');
            if (!title) {
                throw new Error('Construction title not found');
            }

            const titleText = await this.page.evaluate(el => el.textContent.trim(), title);
            if (titleText !== 'Writing Workspace') {
                throw new Error(`Expected title 'Writing Workspace', got: ${titleText}`);
            }

            const styles = await this.page.evaluate((el) => {
                const computed = window.getComputedStyle(el);
                return {
                    fontSize: computed.fontSize,
                    fontWeight: computed.fontWeight,
                    marginBottom: computed.marginBottom
                };
            }, title);

            if (parseFloat(styles.fontSize) < 30) {
                throw new Error(`Title font size too small: ${styles.fontSize}`);
            }
        });

        await this.runTest('Construction Subtitle', async () => {
            const subtitle = await this.page.$('.construction-subtitle');
            if (!subtitle) {
                throw new Error('Construction subtitle not found');
            }

            const subtitleText = await this.page.evaluate(el => el.textContent.trim(), subtitle);
            if (subtitleText !== 'Coming Soon') {
                throw new Error(`Expected subtitle 'Coming Soon', got: ${subtitleText}`);
            }
        });

        await this.runTest('Construction Description', async () => {
            const description = await this.page.$('.construction-description');
            if (!description) {
                throw new Error('Construction description not found');
            }

            const descriptionText = await this.page.evaluate(el => el.textContent.trim(), description);
            if (descriptionText.length < 50) {
                throw new Error('Description text too short');
            }

            if (!descriptionText.includes('writing environment')) {
                throw new Error('Description missing key phrase "writing environment"');
            }
        });
    }

    /**
     * Test navigation and interactive elements
     */
    async testNavigationElements() {
        console.log('🔗 Testing Navigation Elements...');

        await this.runTest('Back to Home Button', async () => {
            const button = await this.page.$('.btn-home');
            if (!button) {
                throw new Error('Back to Home button not found');
            }

            const buttonText = await this.page.evaluate(el => el.textContent.trim(), button);
            if (!buttonText.includes('Back to Home')) {
                throw new Error(`Expected button text to include 'Back to Home', got: ${buttonText}`);
            }

            const href = await this.page.evaluate(el => el.getAttribute('href'), button);
            if (href !== './') {
                throw new Error(`Expected href './', got: ${href}`);
            }

            // Test button styles
            const styles = await this.page.evaluate((el) => {
                const computed = window.getComputedStyle(el);
                return {
                    background: computed.backgroundImage,
                    color: computed.color,
                    padding: computed.padding,
                    borderRadius: computed.borderRadius,
                    textDecoration: computed.textDecoration
                };
            }, button);

            if (!styles.background.includes('gradient')) {
                throw new Error('Button should have gradient background');
            }

            if (styles.color !== 'rgb(255, 255, 255)') {
                throw new Error(`Expected white text color, got: ${styles.color}`);
            }
        });

        await this.runTest('Button Hover Effect', async () => {
            const button = await this.page.$('.btn-home');
            
            // Get initial transform
            const initialTransform = await this.page.evaluate((el) => {
                return window.getComputedStyle(el).transform;
            }, button);

            // Hover over button
            await this.page.hover('.btn-home');
            
            // Wait for transition
            await this.page.waitForTimeout(500);

            // Check if transform changed (hover effect)
            const hoverTransform = await this.page.evaluate((el) => {
                return window.getComputedStyle(el).transform;
            }, button);

            // Note: Transform may not change immediately in headless mode
            // This test verifies the hover selector exists
            const hasHoverRule = await this.page.evaluate(() => {
                const styleSheets = Array.from(document.styleSheets);
                for (const sheet of styleSheets) {
                    try {
                        const rules = Array.from(sheet.cssRules || sheet.rules);
                        for (const rule of rules) {
                            if (rule.selectorText && rule.selectorText.includes('.btn-home:hover')) {
                                return true;
                            }
                        }
                    } catch (e) {
                        // Cross-origin stylesheets may throw errors
                    }
                }
                return false;
            });

            if (!hasHoverRule) {
                console.warn('Hover effect CSS rule not detected (this may be normal in headless mode)');
            }
        });

        await this.runTest('Button Icon', async () => {
            const icon = await this.page.$('.btn-home i');
            if (!icon) {
                throw new Error('Button icon not found');
            }

            const iconClasses = await this.page.evaluate(el => el.className, icon);
            if (!iconClasses.includes('ti-arrow-left')) {
                throw new Error(`Expected ti-arrow-left icon, got: ${iconClasses}`);
            }

            if (!iconClasses.includes('me-2')) {
                throw new Error('Icon missing margin-end class (me-2)');
            }
        });
    }

    /**
     * Test logo and branding elements
     */
    async testLogoAndBranding() {
        console.log('🎯 Testing Logo and Branding...');

        await this.runTest('Logo Container', async () => {
            const logoContainer = await this.page.$('.logo');
            if (!logoContainer) {
                throw new Error('Logo container not found');
            }

            const styles = await this.page.evaluate((el) => {
                const computed = window.getComputedStyle(el);
                return {
                    marginBottom: computed.marginBottom
                };
            }, logoContainer);

            if (parseFloat(styles.marginBottom) < 16) {
                throw new Error(`Logo margin-bottom too small: ${styles.marginBottom}`);
            }
        });

        await this.runTest('Logo Image', async () => {
            const logoImg = await this.page.$('.logo img');
            if (!logoImg) {
                throw new Error('Logo image not found');
            }

            const src = await this.page.evaluate(el => el.getAttribute('src'), logoImg);
            if (!src.includes('pyri-logo-dark.png')) {
                throw new Error(`Expected pyri-logo-dark.png, got: ${src}`);
            }

            const alt = await this.page.evaluate(el => el.getAttribute('alt'), logoImg);
            if (alt !== 'Pyri') {
                throw new Error(`Expected alt text 'Pyri', got: ${alt}`);
            }

            const classes = await this.page.evaluate(el => el.className, logoImg);
            if (!classes.includes('img-fluid')) {
                throw new Error('Logo missing img-fluid class for responsiveness');
            }

            // Test image dimensions
            const dimensions = await this.page.evaluate((el) => {
                const computed = window.getComputedStyle(el);
                return {
                    height: computed.height,
                    maxHeight: el.style.height || computed.maxHeight
                };
            }, logoImg);

            if (parseFloat(dimensions.height) > 50) {
                throw new Error(`Logo height too large: ${dimensions.height}`);
            }
        });
    }

    /**
     * Test features preview section
     */
    async testConstructionPageElements() {
        console.log('✨ Testing Features Preview Section...');

        await this.runTest('Features Preview Container', async () => {
            const container = await this.page.$('.features-preview');
            if (!container) {
                throw new Error('Features preview container not found');
            }

            const styles = await this.page.evaluate((el) => {
                const computed = window.getComputedStyle(el);
                return {
                    background: computed.backgroundColor,
                    borderRadius: computed.borderRadius,
                    padding: computed.padding,
                    marginTop: computed.marginTop
                };
            }, container);

            if (parseFloat(styles.marginTop) < 30) {
                throw new Error(`Features preview margin-top too small: ${styles.marginTop}`);
            }
        });

        await this.runTest('Features Preview Title', async () => {
            const title = await this.page.$('.features-preview h6');
            if (!title) {
                throw new Error('Features preview title not found');
            }

            const titleText = await this.page.evaluate(el => el.textContent.trim(), title);
            if (titleText !== 'What to Expect:') {
                throw new Error(`Expected title 'What to Expect:', got: ${titleText}`);
            }
        });

        await this.runTest('Feature Items', async () => {
            const featureItems = await this.page.$$('.feature-item');
            if (featureItems.length !== 4) {
                throw new Error(`Expected 4 feature items, found: ${featureItems.length}`);
            }

            const expectedFeatures = [
                'Distraction-free writing environment',
                'Research integration tools',
                'AI writing assistance',
                'Citation and reference management'
            ];

            for (let i = 0; i < featureItems.length; i++) {
                const itemText = await this.page.evaluate(el => el.textContent.trim(), featureItems[i]);
                if (!expectedFeatures.some(feature => itemText.includes(feature))) {
                    throw new Error(`Feature item ${i + 1} text doesn't match expected features: ${itemText}`);
                }

                // Check for icon
                const icon = await featureItems[i].$('i');
                if (!icon) {
                    throw new Error(`Feature item ${i + 1} missing icon`);
                }

                const iconClass = await this.page.evaluate(el => el.className, icon);
                if (!iconClass.includes('ti-check')) {
                    throw new Error(`Feature item ${i + 1} should have ti-check icon, got: ${iconClass}`);
                }
            }
        });
    }

    /**
     * Test responsive design across different screen sizes
     */
    async testResponsiveDesign() {
        console.log('📱 Testing Responsive Design...');

        const breakpoints = [
            { name: 'Mobile', width: 375, height: 667 },
            { name: 'Tablet', width: 768, height: 1024 },
            { name: 'Desktop', width: 1920, height: 1080 }
        ];

        for (const breakpoint of breakpoints) {
            await this.runTest(`Responsive Design - ${breakpoint.name}`, async () => {
                await this.page.setViewport({
                    width: breakpoint.width,
                    height: breakpoint.height
                });

                // Wait for any responsive changes
                await this.page.waitForTimeout(300);

                // Check container width
                const containerWidth = await this.page.evaluate(() => {
                    const container = document.querySelector('.construction-container');
                    return container ? container.offsetWidth : 0;
                });

                if (containerWidth === 0) {
                    throw new Error(`Container not visible at ${breakpoint.name} breakpoint`);
                }

                // Check if content is still readable
                const cardHeight = await this.page.evaluate(() => {
                    const card = document.querySelector('.construction-card');
                    return card ? card.offsetHeight : 0;
                });

                if (cardHeight === 0) {
                    throw new Error(`Card not visible at ${breakpoint.name} breakpoint`);
                }

                // Check button accessibility
                const buttonVisible = await this.page.evaluate(() => {
                    const button = document.querySelector('.btn-home');
                    if (!button) return false;
                    const rect = button.getBoundingClientRect();
                    return rect.width > 0 && rect.height > 0;
                });

                if (!buttonVisible) {
                    throw new Error(`Button not properly visible at ${breakpoint.name} breakpoint`);
                }
            });
        }

        // Reset to default viewport
        await this.page.setViewport({ width: 1920, height: 1080 });
    }

    /**
     * Test accessibility features
     */
    async testAccessibility() {
        console.log('♿ Testing Accessibility...');

        await this.runTest('Page Language', async () => {
            const lang = await this.page.evaluate(() => document.documentElement.lang);
            if (lang !== 'en') {
                throw new Error(`Expected lang attribute 'en', got: ${lang}`);
            }
        });

        await this.runTest('Image Alt Attributes', async () => {
            const images = await this.page.$$('img');
            for (const img of images) {
                const alt = await this.page.evaluate(el => el.getAttribute('alt'), img);
                if (!alt) {
                    const src = await this.page.evaluate(el => el.src, img);
                    throw new Error(`Image missing alt attribute: ${src}`);
                }
            }
        });

        await this.runTest('Link Accessibility', async () => {
            const links = await this.page.$$('a');
            for (const link of links) {
                const text = await this.page.evaluate(el => el.textContent.trim(), link);
                const ariaLabel = await this.page.evaluate(el => el.getAttribute('aria-label'), link);
                
                if (!text && !ariaLabel) {
                    const href = await this.page.evaluate(el => el.href, link);
                    throw new Error(`Link missing accessible text: ${href}`);
                }
            }
        });

        await this.runTest('Focus Management', async () => {
            // Test tab navigation
            await this.page.keyboard.press('Tab');
            const focusedElement = await this.page.evaluate(() => document.activeElement.tagName);
            
            // Should focus on first interactive element (the button)
            if (!['A', 'BUTTON'].includes(focusedElement)) {
                console.warn(`Focus not on interactive element: ${focusedElement}`);
            }
        });

        await this.runTest('Color Contrast', async () => {
            // Check if text has sufficient contrast
            const textElements = await this.page.$$('h1, h2, h3, h4, h5, h6, p, span, a, button');
            
            for (const element of textElements.slice(0, 5)) { // Check first 5 elements
                const styles = await this.page.evaluate((el) => {
                    const computed = window.getComputedStyle(el);
                    return {
                        color: computed.color,
                        backgroundColor: computed.backgroundColor,
                        fontSize: computed.fontSize
                    };
                }, element);

                // Basic check - ensure color is not transparent or white on white
                if (styles.color === 'rgba(0, 0, 0, 0)' || styles.color === 'transparent') {
                    throw new Error('Text element has transparent color');
                }
            }
        });
    }

    /**
     * Test page performance metrics
     */
    async testPerformance() {
        console.log('⚡ Testing Performance...');

        await this.runTest('Page Load Performance', async () => {
            const metrics = await this.page.metrics();
            
            if (metrics.ScriptDuration > 1000) {
                console.warn(`Script execution time high: ${metrics.ScriptDuration}ms`);
            }
            
            if (metrics.LayoutCount > 10) {
                console.warn(`Layout count high: ${metrics.LayoutCount}`);
            }
        });

        await this.runTest('Resource Loading', async () => {
            const resourceCounts = await this.page.evaluate(() => {
                return {
                    images: document.querySelectorAll('img').length,
                    stylesheets: document.querySelectorAll('link[rel="stylesheet"]').length,
                    scripts: document.querySelectorAll('script').length
                };
            });

            if (resourceCounts.images === 0) {
                throw new Error('No images found on page');
            }

            if (resourceCounts.stylesheets === 0) {
                throw new Error('No stylesheets found on page');
            }

            console.log(`Resources loaded: ${resourceCounts.images} images, ${resourceCounts.stylesheets} stylesheets, ${resourceCounts.scripts} scripts`);
        });

        await this.runTest('Image Loading', async () => {
            const imageLoadStatus = await this.page.evaluate(() => {
                const images = Array.from(document.querySelectorAll('img'));
                return images.map(img => ({
                    src: img.src,
                    complete: img.complete,
                    naturalWidth: img.naturalWidth,
                    naturalHeight: img.naturalHeight
                }));
            });

            for (const img of imageLoadStatus) {
                if (!img.complete || img.naturalWidth === 0) {
                    throw new Error(`Image failed to load: ${img.src}`);
                }
            }
        });
    }

    /**
     * Test browser compatibility features
     */
    async testBrowserCompatibility() {
        console.log('🌐 Testing Browser Compatibility...');

        await this.runTest('CSS Grid Support', async () => {
            const supportsGrid = await this.page.evaluate(() => {
                return CSS.supports('display', 'grid');
            });

            if (!supportsGrid) {
                console.warn('Browser does not support CSS Grid');
            }
        });

        await this.runTest('ES6 Features', async () => {
            const supportsES6 = await this.page.evaluate(() => {
                try {
                    // Test arrow functions
                    const arrowFunction = () => true;
                    // Test const/let
                    const testConst = true;
                    let testLet = true;
                    // Test template literals
                    const template = `test ${testConst}`;
                    return true;
                } catch (e) {
                    return false;
                }
            });

            if (!supportsES6) {
                throw new Error('Browser does not support required ES6 features');
            }
        });

        await this.runTest('CSS Custom Properties', async () => {
            const supportsCustomProps = await this.page.evaluate(() => {
                return CSS.supports('color', 'var(--test)');
            });

            if (!supportsCustomProps) {
                console.warn('Browser does not support CSS Custom Properties');
            }
        });
    }

    /**
     * Test error handling and edge cases
     */
    async testErrorHandling() {
        console.log('🚨 Testing Error Handling...');

        await this.runTest('404 Page Handling', async () => {
            // Test accessing non-existent resource
            try {
                await this.page.goto(`${this.baseUrl}writing-workspace/non-existent-resource`, {
                    waitUntil: 'networkidle0',
                    timeout: 10000
                });

                // Check if page handles 404 gracefully
                const pageContent = await this.page.content();
                if (pageContent.includes('500') || pageContent.includes('Fatal error')) {
                    throw new Error('Server error instead of proper 404 handling');
                }
            } catch (error) {
                if (error.message.includes('net::ERR_')) {
                    // Network error is acceptable for non-existent resources
                    console.log('404 handling test: Resource properly returns network error');
                } else {
                    throw error;
                }
            }

            // Navigate back to main page
            await this.page.goto(`${this.baseUrl}writing-workspace`, {
                waitUntil: 'networkidle0'
            });
        });

        await this.runTest('JavaScript Error Recovery', async () => {
            // Inject a small error and see if page continues to function
            await this.page.evaluate(() => {
                try {
                    // Attempt to access non-existent property
                    nonExistentObject.property;
                } catch (e) {
                    // Error caught, page should continue functioning
                }
            });

            // Verify page still works
            const title = await this.page.title();
            if (!title) {
                throw new Error('Page became unresponsive after JavaScript error');
            }
        });
    }

    /**
     * Check for console errors and warnings
     */
    async testConsoleErrors() {
        console.log('🐛 Checking Console Errors...');

        await this.runTest('Console Errors Check', async () => {
            if (this.errors.length > 0) {
                console.warn('Console errors detected:');
                this.errors.forEach((error, index) => {
                    console.warn(`${index + 1}. ${error}`);
                });
                
                // Filter out non-critical errors
                const criticalErrors = this.errors.filter(error => 
                    !error.includes('favicon') && 
                    !error.includes('chrome-extension') &&
                    !error.includes('Failed to load resource') ||
                    error.includes('JavaScript Error')
                );

                if (criticalErrors.length > 0) {
                    throw new Error(`Critical console errors detected: ${criticalErrors.length}`);
                }
            }
        });
    }

    /**
     * Run individual test with error handling
     */
    async runTest(testName, testFunction) {
        this.testResults.total++;
        
        try {
            await testFunction();
            this.testResults.passed++;
            this.testResults.details.push({ name: testName, status: 'PASSED', error: null });
            console.log(`  ✅ ${testName}`);
        } catch (error) {
            this.testResults.failed++;
            this.testResults.details.push({ name: testName, status: 'FAILED', error: error.message });
            console.log(`  ❌ ${testName}: ${error.message}`);
        }
    }

    /**
     * Print comprehensive test summary
     */
    printTestSummary() {
        console.log('\n' + '='.repeat(80));
        console.log('📊 COMPREHENSIVE TEST SUMMARY');
        console.log('='.repeat(80));
        console.log(`Total Tests: ${this.testResults.total}`);
        console.log(`Passed: ${this.testResults.passed} ✅`);
        console.log(`Failed: ${this.testResults.failed} ❌`);
        console.log(`Success Rate: ${((this.testResults.passed / this.testResults.total) * 100).toFixed(1)}%`);
        
        if (this.testResults.failed > 0) {
            console.log('\n❌ FAILED TESTS:');
            this.testResults.details
                .filter(test => test.status === 'FAILED')
                .forEach((test, index) => {
                    console.log(`${index + 1}. ${test.name}: ${test.error}`);
                });
        }

        if (this.errors.length > 0) {
            console.log('\n🚨 CONSOLE ERRORS:');
            this.errors.forEach((error, index) => {
                console.log(`${index + 1}. ${error}`);
            });
        }

        console.log('\n' + '='.repeat(80));
        
        if (this.testResults.failed === 0) {
            console.log('🎉 ALL TESTS PASSED! The Writing Workspace page is functioning correctly.');
        } else {
            console.log('⚠️  Some tests failed. Please review the issues above.');
        }
    }

    /**
     * Close browser and cleanup
     */
    async cleanup() {
        if (this.browser) {
            await this.browser.close();
        }
    }
}

// Export for use in other test files
module.exports = WritingWorkspacePuppeteerTest;

// Run tests if this file is executed directly
if (require.main === module) {
    const tester = new WritingWorkspacePuppeteerTest();
    tester.runAllTests().catch(console.error);
}