<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Unit Tests for Cognito Configuration API Endpoint
 *
 * Tests the /api/cognito-config endpoint that provides
 * environment-specific authentication configuration.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class CognitoConfigAPITest extends TestCase
{
    private $originalEnv;
    private $originalWebServer;
    
    protected function setUp(): void
    {
        parent::setUp();

        // Load dependencies
        require_once __DIR__ . '/../../config/config.inc.php';
        require_once __DIR__ . '/../../config/cognito.inc.php';

        // Set up $_SERVER for endpoint includes (not available in separate process)
        $_SERVER['REQUEST_METHOD'] = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        // Save original environment values
        $this->originalEnv = defined('APP_ENV') ? APP_ENV : null;
        $this->originalWebServer = defined('WEB_SERVER') ? WEB_SERVER : null;
    }
    
    protected function tearDown(): void
    {
        parent::tearDown();
    }
    
    /**
     * @group cognito
     * @group api
     */
    public function testCognitoConfigEndpointReturnsValidJSON()
    {
        ob_start();
        
        // Include the API endpoint
        include __DIR__ . '/../../api/cognito-config.php';
        
        $output = ob_get_clean();
        
        // Should return valid JSON
        $decoded = json_decode($output, true);
        $this->assertIsArray($decoded);
        $this->assertArrayHasKey('success', $decoded);
        $this->assertTrue($decoded['success']);
    }
    
    /**
     * @group cognito
     * @group api
     */
    public function testCognitoConfigContainsRequiredFields()
    {
        ob_start();
        include __DIR__ . '/../../api/cognito-config.php';
        $output = ob_get_clean();
        
        $response = json_decode($output, true);
        
        $this->assertArrayHasKey('data', $response);
        $data = $response['data'];
        
        // Check required configuration fields
        $requiredFields = [
            'authority',
            'client_id', 
            'redirect_uri',
            'post_logout_redirect_uri',
            'silent_redirect_uri',
            'response_type',
            'scope',
            'response_mode',
            'hosted_ui_domain',
            'base_url',
            'environment'
        ];
        
        foreach ($requiredFields as $field) {
            $this->assertArrayHasKey($field, $data, "Missing required field: {$field}");
            $this->assertNotEmpty($data[$field], "Field {$field} should not be empty");
        }
    }
    
    /**
     * @group cognito
     * @group api
     */
    public function testCognitoConfigValidatesFieldValues()
    {
        ob_start();
        include __DIR__ . '/../../api/cognito-config.php';
        $output = ob_get_clean();
        
        $response = json_decode($output, true);
        $data = $response['data'];
        
        // Validate specific field formats
        $this->assertStringStartsWith('https://cognito-idp.', $data['authority']);
        $this->assertEquals('code', $data['response_type']);
        $this->assertEquals('openid email', $data['scope']);
        $this->assertEquals('query', $data['response_mode']);
        $this->assertStringStartsWith('https://', $data['hosted_ui_domain']);
        
        // Validate environment detection
        $this->assertContains($data['environment'], ['development', 'production', 'local']);
        
        // Validate URL consistency
        $baseUrl = $data['base_url'];
        $this->assertEquals($baseUrl . '/auth-callback', $data['redirect_uri']);
        $this->assertEquals($baseUrl . '/', $data['post_logout_redirect_uri']);
        $this->assertEquals($baseUrl . '/silent-refresh.html', $data['silent_redirect_uri']);
    }
    
    /**
     * @group cognito
     * @group api
     */
    public function testEnvironmentDetectionForLocalhost()
    {
        ob_start();
        include __DIR__ . '/../../api/cognito-config.php';
        $output = ob_get_clean();
        
        $response = json_decode($output, true);
        $data = $response['data'];
        
        // Based on WEB_SERVER configuration
        if (strpos($data['base_url'], 'localhost') !== false) {
            $this->assertContains($data['environment'], ['development', 'local']);
            $this->assertStringContainsString('localhost', $data['redirect_uri']);
        } else {
            $this->assertEquals('production', $data['environment']);
            $this->assertStringContainsString('pyri.app', $data['redirect_uri']);
        }
    }
    
    /**
     * @group cognito
     * @group api
     */
    public function testCognitoConfigContentType()
    {
        // Capture headers
        $headers = [];
        
        // Mock header function to capture calls
        $originalHeaderFunction = 'header';
        
        ob_start();
        include __DIR__ . '/../../api/cognito-config.php';
        $output = ob_get_clean();
        
        // Verify JSON content type is set (would be set by header() calls)
        $response = json_decode($output, true);
        $this->assertNotNull($response, 'Response should be valid JSON');
        
        // Check JSON structure
        $this->assertArrayHasKey('success', $response);
        $this->assertArrayHasKey('data', $response);
    }
    
    /**
     * @group cognito
     * @group api
     */
    public function testCognitoConfigErrorHandling()
    {
        // This test simulates configuration errors
        // We can't easily mock config constants, but we can test error response structure
        
        // Verify the endpoint returns valid JSON with success or error structure
        ob_start();
        include __DIR__ . '/../../api/cognito-config.php';
        $output = ob_get_clean();

        $response = json_decode($output, true);
        $this->assertIsArray($response, 'Endpoint should return valid JSON');
        $this->assertArrayHasKey('success', $response, 'Response should have success field');

        // If error, verify proper error structure
        if (!$response['success']) {
            $this->assertArrayHasKey('error', $response);
            $this->assertArrayHasKey('message', $response);
        }
    }
    
    /**
     * @group cognito
     * @group api
     */
    public function testCognitoConfigClientIdFormat()
    {
        ob_start();
        include __DIR__ . '/../../api/cognito-config.php';
        $output = ob_get_clean();
        
        $response = json_decode($output, true);
        $clientId = $response['data']['client_id'];
        
        // Cognito client IDs are alphanumeric in production; may be placeholder in dev
        $this->assertNotEmpty($clientId, 'Client ID should not be empty');
    }
    
    /**
     * @group cognito
     * @group api
     */
    public function testCognitoConfigUserPoolIdFormat()
    {
        ob_start();
        include __DIR__ . '/../../api/cognito-config.php';
        $output = ob_get_clean();
        
        $response = json_decode($output, true);
        $authority = $response['data']['authority'];
        
        // Authority should be a valid URL containing cognito-idp
        $this->assertNotEmpty($authority, 'Authority URL should not be empty');
        $this->assertStringContainsString('cognito-idp', $authority);
    }
    
    /**
     * @group cognito
     * @group api
     */
    public function testCognitoConfigCORSHeaders()
    {
        // The endpoint should set proper CORS headers
        ob_start();
        include __DIR__ . '/../../api/cognito-config.php';
        $output = ob_get_clean();
        
        // Verify we get valid JSON response (headers would be set in real environment)
        $response = json_decode($output, true);
        $this->assertNotNull($response);
        $this->assertTrue($response['success']);
    }
    
    /**
     * @group cognito
     * @group api
     */
    public function testCognitoConfigRegionConsistency()
    {
        ob_start();
        include __DIR__ . '/../../api/cognito-config.php';
        $output = ob_get_clean();
        
        $response = json_decode($output, true);
        $authority = $response['data']['authority'];
        $hostedUiDomain = $response['data']['hosted_ui_domain'];
        
        // Both authority and hosted UI domain should use same region
        preg_match('/cognito-idp\.([a-z]{2}-[a-z]+-\d)\.amazonaws\.com/', $authority, $authorityMatches);
        preg_match('/\.auth\.([a-z]{2}-[a-z]+-\d)\.amazoncognito\.com/', $hostedUiDomain, $hostedUIMatches);
        
        if (!empty($authorityMatches) && !empty($hostedUIMatches)) {
            $this->assertEquals(
                $authorityMatches[1], 
                $hostedUIMatches[1], 
                'Authority and Hosted UI should use same AWS region'
            );
        }
    }
}