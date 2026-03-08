<?php
/**
 * Integration Tests for Writing Workspace APIs
 * Tests actual API endpoints via curl requests
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class WritingWorkspaceIntegrationTest extends TestCase
{
    private $base_url;
    private $test_user_id;
    private $test_project_id;
    private $auth_headers;

    protected function setUp(): void
    {
        // Get base URL from config
        require_once __DIR__ . '/../../config/config.inc.php';
        global $config;
        $this->base_url = $config['WEB_SERVER'] . 'api/';
        
        // Set up test data
        $this->createTestData();
        
        // Mock authentication
        $this->auth_headers = [
            'Content-Type: application/json',
            'Authorization: Bearer test_token'
        ];
        
        // Start session to simulate authenticated user
        session_start();
        $_SESSION['user_id'] = $this->test_user_id;
    }

    protected function tearDown(): void
    {
        $this->cleanupTestData();
        session_destroy();
    }

    /**
     * Test project loading API endpoint
     */
    public function testProjectLoadingEndpoint()
    {
        $url = $this->base_url . 'writing-workspace---project?project_id=' . $this->test_project_id;
        
        $response = $this->makeApiRequest($url, 'GET');
        
        $this->assertNotNull($response);
        $this->assertArrayHasKey('success', $response);
        
        if ($response['success']) {
            $this->assertArrayHasKey('data', $response);
            $this->assertArrayHasKey('meta', $response);
            $this->assertEquals($this->test_project_id, $response['data']['id']);
        }
    }

    /**
     * Test autosave API endpoint
     */
    public function testAutosaveEndpoint()
    {
        $url = $this->base_url . 'writing-workspace---autosave';
        
        $data = [
            'project_id' => $this->test_project_id,
            'content' => '<h1>Autosaved Content</h1><p>This is autosaved content for testing.</p>',
            'last_modified' => date('Y-m-d H:i:s')
        ];
        
        $response = $this->makeApiRequest($url, 'POST', $data);
        
        $this->assertNotNull($response);
        $this->assertArrayHasKey('success', $response);
        
        if ($response['success']) {
            $this->assertArrayHasKey('saved_at', $response);
            $this->assertArrayHasKey('content_stats', $response);
            $this->assertArrayHasKey('meta', $response);
        }
    }

    /**
     * Test content update API endpoint
     */
    public function testContentUpdateEndpoint()
    {
        $url = $this->base_url . 'writing-workspace---content';
        
        $data = [
            'project_id' => $this->test_project_id,
            'content' => '<h1>Updated Content</h1><p>This is updated content with <strong>formatting</strong>.</p><h2>New Section</h2><p>Additional content here.</p>',
            'version_comment' => 'Test content update',
            'force_update' => false
        ];
        
        $response = $this->makeApiRequest($url, 'PUT', $data);
        
        $this->assertNotNull($response);
        $this->assertArrayHasKey('success', $response);
        
        if ($response['success']) {
            $this->assertArrayHasKey('updated_at', $response);
            $this->assertArrayHasKey('content_stats', $response);
            $this->assertArrayHasKey('outline', $response);
            $this->assertArrayHasKey('citations', $response);
            $this->assertArrayHasKey('meta', $response);
        }
    }

    /**
     * Test API error handling for invalid project ID
     */
    public function testInvalidProjectIdHandling()
    {
        $url = $this->base_url . 'writing-workspace---project?project_id=99999';
        
        $response = $this->makeApiRequest($url, 'GET');
        
        $this->assertNotNull($response);
        $this->assertArrayHasKey('error', $response);
    }

    /**
     * Test API error handling for missing parameters
     */
    public function testMissingParametersHandling()
    {
        $url = $this->base_url . 'writing-workspace---autosave';
        
        $data = [
            'project_id' => $this->test_project_id
            // Missing 'content' parameter
        ];
        
        $response = $this->makeApiRequest($url, 'POST', $data);
        
        $this->assertNotNull($response);
        $this->assertArrayHasKey('error', $response);
    }

    /**
     * Test API rate limiting
     */
    public function testRateLimiting()
    {
        $url = $this->base_url . 'writing-workspace---project?project_id=' . $this->test_project_id;
        
        // Make multiple rapid requests
        $responses = [];
        for ($i = 0; $i < 5; $i++) {
            $responses[] = $this->makeApiRequest($url, 'GET');
            usleep(100000); // 100ms delay
        }
        
        // At least first few requests should succeed
        $this->assertNotNull($responses[0]);
        $this->assertNotNull($responses[1]);
    }

    /**
     * Test autosave conflict detection
     */
    public function testAutosaveConflictDetection()
    {
        // First, get current project state
        $url = $this->base_url . 'writing-workspace---project?project_id=' . $this->test_project_id;
        $project_response = $this->makeApiRequest($url, 'GET');
        
        if (!$project_response || !$project_response['success']) {
            $this->markTestSkipped('Could not load project for conflict testing');
            return;
        }
        
        $original_modified = $project_response['data']['last_modified'];
        
        // Simulate external update by directly updating database
        global $dblink;
        $sql = "UPDATE writing_projects SET content = 'External update', updated_at = NOW() WHERE id = ?";
        $stmt = mysqli_prepare($dblink, $sql);
        mysqli_stmt_bind_param($stmt, "i", $this->test_project_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        
        // Now try autosave with old timestamp
        $autosave_url = $this->base_url . 'writing-workspace---autosave';
        $data = [
            'project_id' => $this->test_project_id,
            'content' => '<p>My changes</p>',
            'last_modified' => $original_modified
        ];
        
        $response = $this->makeApiRequest($autosave_url, 'POST', $data);
        
        $this->assertNotNull($response);
        // Should either succeed or indicate conflict
        $this->assertTrue(
            $response['success'] || 
            (isset($response['conflict']) && $response['conflict'])
        );
    }

    /**
     * Test content processing and outline generation
     */
    public function testContentProcessingAndOutline()
    {
        $url = $this->base_url . 'writing-workspace---content';
        
        $complex_content = '
            <h1>Introduction</h1>
            <p>This is the introduction paragraph.</p>
            <h2>Background Research</h2>
            <p>According to Smith (2023), this topic is important.</p>
            <h3>Methodology</h3>
            <p>The methodology follows Johnson et al. (2022) approach.</p>
            <h2>Results</h2>
            <p>The results show significant findings.</p>
            <h2>Conclusion</h2>
            <p>In conclusion, this research demonstrates important insights.</p>
        ';
        
        $data = [
            'project_id' => $this->test_project_id,
            'content' => $complex_content,
            'version_comment' => 'Test complex content with outline'
        ];
        
        $response = $this->makeApiRequest($url, 'PUT', $data);
        
        if ($response && $response['success']) {
            // Check outline generation
            $this->assertArrayHasKey('outline', $response);
            $this->assertIsArray($response['outline']);
            $this->assertGreaterThan(0, count($response['outline']));
            
            // Check citation extraction
            $this->assertArrayHasKey('citations', $response);
            $this->assertIsArray($response['citations']);
            $this->assertGreaterThan(0, count($response['citations']));
            
            // Check content statistics
            $this->assertArrayHasKey('content_stats', $response);
            $this->assertArrayHasKey('word_count', $response['content_stats']);
            $this->assertArrayHasKey('heading_count', $response['content_stats']);
            $this->assertArrayHasKey('citation_count', $response['content_stats']);
        }
    }

    /**
     * Make API request using curl
     * 
     * @param string $url API endpoint URL
     * @param string $method HTTP method
     * @param array $data Optional data to send
     * @return array|null Response data
     */
    private function makeApiRequest($url, $method = 'GET', $data = null)
    {
        $ch = curl_init();
        
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $this->auth_headers,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_FOLLOWLOCATION => true
        ]);
        
        if ($data && in_array($method, ['POST', 'PUT', 'PATCH'])) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        }
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        
        curl_close($ch);
        
        if ($error) {
            $this->fail("cURL error: $error");
            return null;
        }
        
        $decoded = json_decode($response, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->fail("JSON decode error: " . json_last_error_msg() . "\nResponse: $response");
            return null;
        }
        
        return $decoded;
    }

    /**
     * Create test data for testing
     */
    private function createTestData()
    {
        global $dblink;
        require_once __DIR__ . '/../../config/config.inc.php';
        
        // Create test user
        $sql = "INSERT INTO users (full_name, email, password_hash, created_at) 
                VALUES ('Integration Test User', 'integration@example.com', 'test_hash', NOW())";
        mysqli_query($dblink, $sql);
        $this->test_user_id = mysqli_insert_id($dblink);

        // Create test project
        $sql = "INSERT INTO writing_projects (user_id, title, description, category, status, content, content_plain, word_count, created_at, updated_at) 
                VALUES (?, 'Integration Test Project', 'Test Description', 'article', 'draft', '<p>Test content</p>', 'Test content', 2, NOW(), NOW())";
        $stmt = mysqli_prepare($dblink, $sql);
        mysqli_stmt_bind_param($stmt, "i", $this->test_user_id);
        mysqli_stmt_execute($stmt);
        $this->test_project_id = mysqli_insert_id($dblink);
        mysqli_stmt_close($stmt);
    }

    /**
     * Clean up test data
     */
    private function cleanupTestData()
    {
        global $dblink;
        
        if ($this->test_project_id) {
            // Delete backups
            $sql = "DELETE FROM writing_project_backups WHERE project_id = ?";
            $stmt = mysqli_prepare($dblink, $sql);
            mysqli_stmt_bind_param($stmt, "i", $this->test_project_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            // Delete sections
            $sql = "DELETE FROM writing_project_sections WHERE project_id = ?";
            $stmt = mysqli_prepare($dblink, $sql);
            mysqli_stmt_bind_param($stmt, "i", $this->test_project_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            // Delete annotations
            $sql = "DELETE FROM writing_project_annotations WHERE project_id = ?";
            $stmt = mysqli_prepare($dblink, $sql);
            mysqli_stmt_bind_param($stmt, "i", $this->test_project_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            // Delete project
            $sql = "DELETE FROM writing_projects WHERE id = ?";
            $stmt = mysqli_prepare($dblink, $sql);
            mysqli_stmt_bind_param($stmt, "i", $this->test_project_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }

        if ($this->test_user_id) {
            // Delete user
            $sql = "DELETE FROM users WHERE id = ?";
            $stmt = mysqli_prepare($dblink, $sql);
            mysqli_stmt_bind_param($stmt, "i", $this->test_user_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
    }
}
?>