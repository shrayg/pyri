<?php
/**
 * Unit Tests for Writing Workspace Project API
 * Tests the /api/writing-workspace---project.php endpoint
 */

declare(strict_types=1);

require_once __DIR__ . '/../../api/shared/auth-middleware.inc.php';
require_once __DIR__ . '/../../api/shared/writing-workspace-validation.inc.php';
require_once __DIR__ . '/../../api/shared/writing-workspace-db.inc.php';
require_once __DIR__ . '/../../api/shared/writing-workspace-content.inc.php';

use PHPUnit\Framework\TestCase;

class WritingWorkspaceProjectTest extends TestCase
{
    private $dblink;
    private $test_user_id;
    private $test_project_id;

    protected function setUp(): void
    {
        // Set up test database connection
        global $dblink;
        require_once __DIR__ . '/../../config/config.inc.php';
        $this->dblink = $dblink;
        
        // Create test user and project
        $this->createTestData();
    }

    protected function tearDown(): void
    {
        // Clean up test data
        $this->cleanupTestData();
    }

    /**
     * Test project loading with valid project ID
     */
    public function testLoadProjectSuccess()
    {
        // Mock authentication
        $_SESSION['user_id'] = $this->test_user_id;
        
        // Test project loading
        $project = loadWritingProject($this->test_project_id, $this->test_user_id);
        
        $this->assertNotNull($project);
        $this->assertEquals($this->test_project_id, $project['id']);
        $this->assertEquals('Test Project', $project['title']);
        $this->assertEquals('article', $project['category']);
        $this->assertEquals('draft', $project['status']);
        $this->assertArrayHasKey('content', $project);
        $this->assertArrayHasKey('sections', $project);
        $this->assertArrayHasKey('annotations', $project);
    }

    /**
     * Test project loading with invalid project ID
     */
    public function testLoadProjectInvalidId()
    {
        $_SESSION['user_id'] = $this->test_user_id;
        
        $project = loadWritingProject(99999, $this->test_user_id);
        
        $this->assertNull($project);
    }

    /**
     * Test project loading with wrong user
     */
    public function testLoadProjectWrongUser()
    {
        $wrong_user_id = $this->test_user_id + 1;
        $_SESSION['user_id'] = $wrong_user_id;
        
        $project = loadWritingProject($this->test_project_id, $wrong_user_id);
        
        $this->assertNull($project);
    }

    /**
     * Test project ownership verification
     */
    public function testVerifyProjectOwnership()
    {
        // Should not throw exception for valid ownership
        $this->expectNotToPerformAssertions();
        verifyProjectOwnership($this->test_user_id, $this->test_project_id);
    }

    /**
     * Test project ownership verification failure
     */
    public function testVerifyProjectOwnershipFailure()
    {
        $this->expectException(Exception::class);
        verifyProjectOwnership($this->test_user_id + 1, $this->test_project_id);
    }

    /**
     * Test rate limiting functionality
     */
    public function testRateLimiting()
    {
        // Test that rate limiting allows initial requests
        $this->expectNotToPerformAssertions();
        checkRateLimit($this->test_user_id, 'project_load');
        
        // Multiple rapid requests should still work for project loading
        for ($i = 0; $i < 5; $i++) {
            checkRateLimit($this->test_user_id, 'project_load');
        }
    }

    /**
     * Test project sections loading
     */
    public function testLoadProjectSections()
    {
        $sections = loadProjectSections($this->test_project_id);
        
        $this->assertIsArray($sections);
        $this->assertCount(2, $sections); // We created 2 test sections
        
        foreach ($sections as $section) {
            $this->assertArrayHasKey('id', $section);
            $this->assertArrayHasKey('section_title', $section);
            $this->assertArrayHasKey('section_type', $section);
            $this->assertArrayHasKey('section_order', $section);
        }
    }

    /**
     * Test project annotations loading
     */
    public function testLoadProjectAnnotations()
    {
        $annotations = loadProjectAnnotations($this->test_project_id);
        
        $this->assertIsArray($annotations);
        $this->assertCount(1, $annotations); // We created 1 test annotation
        
        foreach ($annotations as $annotation) {
            $this->assertArrayHasKey('id', $annotation);
            $this->assertArrayHasKey('annotation_text', $annotation);
            $this->assertArrayHasKey('annotation_type', $annotation);
            $this->assertArrayHasKey('position_start', $annotation);
        }
    }

    /**
     * Test content statistics calculation
     */
    public function testCalculateContentStats()
    {
        $content = "<h1>Introduction</h1><p>This is a test paragraph with multiple words.</p><p>Another paragraph here.</p>";
        
        $stats = calculateContentStats($content);
        
        $this->assertArrayHasKey('word_count', $stats);
        $this->assertArrayHasKey('character_count', $stats);
        $this->assertArrayHasKey('paragraph_count', $stats);
        $this->assertArrayHasKey('reading_time', $stats);
        $this->assertArrayHasKey('complexity', $stats);
        
        $this->assertGreaterThan(0, $stats['word_count']);
        $this->assertEquals(2, $stats['paragraph_count']);
    }

    /**
     * Test API parameter validation
     */
    public function testValidateApiParameters()
    {
        $_GET['project_id'] = (string)$this->test_project_id;
        
        $params = validateApiParameters(['project_id']);
        
        $this->assertArrayHasKey('project_id', $params);
        $this->assertEquals($this->test_project_id, (int)$params['project_id']);
    }

    /**
     * Test API parameter validation with missing parameter
     */
    public function testValidateApiParametersMissing()
    {
        unset($_GET['project_id']);
        
        $this->expectException(Exception::class);
        validateApiParameters(['project_id']);
    }

    /**
     * Test editor configuration loading
     */
    public function testLoadEditorConfig()
    {
        $config = loadEditorConfig($this->test_user_id);
        
        $this->assertIsArray($config);
        $this->assertArrayHasKey('auto_save_interval', $config);
        $this->assertArrayHasKey('spell_check', $config);
        $this->assertArrayHasKey('citation_format', $config);
        
        // Test default values
        $this->assertEquals(30000, $config['auto_save_interval']);
        $this->assertTrue($config['spell_check']);
        $this->assertEquals('apa', $config['citation_format']);
    }

    /**
     * Test complete API response structure
     */
    public function testCompleteApiResponse()
    {
        $project = loadWritingProject($this->test_project_id, $this->test_user_id);
        $sections = loadProjectSections($this->test_project_id);
        $annotations = loadProjectAnnotations($this->test_project_id);
        $editorConfig = loadEditorConfig($this->test_user_id);
        
        // Simulate complete API response
        $response = [
            'success' => true,
            'data' => array_merge($project, [
                'sections' => $sections,
                'annotations' => $annotations,
                'editor_config' => $editorConfig
            ]),
            'meta' => [
                'loaded_at' => date('c'),
                'sections_count' => count($sections),
                'annotations_count' => count($annotations)
            ]
        ];
        
        $this->assertTrue($response['success']);
        $this->assertArrayHasKey('data', $response);
        $this->assertArrayHasKey('meta', $response);
        $this->assertEquals(2, $response['meta']['sections_count']);
        $this->assertEquals(1, $response['meta']['annotations_count']);
    }

    /**
     * Create test data for testing
     */
    private function createTestData()
    {
        // Create test user
        $sql = "INSERT INTO users (full_name, email, password_hash, created_at) 
                VALUES ('Test User', 'test@example.com', 'test_hash', NOW())";
        mysqli_query($this->dblink, $sql);
        $this->test_user_id = mysqli_insert_id($this->dblink);

        // Create test project
        $sql = "INSERT INTO writing_projects (user_id, title, description, category, status, content, content_plain, word_count, created_at, updated_at) 
                VALUES (?, 'Test Project', 'Test Description', 'article', 'draft', '<p>Test content</p>', 'Test content', 2, NOW(), NOW())";
        $stmt = mysqli_prepare($this->dblink, $sql);
        mysqli_stmt_bind_param($stmt, "i", $this->test_user_id);
        mysqli_stmt_execute($stmt);
        $this->test_project_id = mysqli_insert_id($this->dblink);
        mysqli_stmt_close($stmt);

        // Create test sections
        $sections = [
            ['Introduction', 'heading', 1],
            ['Conclusion', 'heading', 2]
        ];
        
        foreach ($sections as $index => $section) {
            $sql = "INSERT INTO writing_project_sections (project_id, section_title, section_type, section_order, created_at, updated_at) 
                    VALUES (?, ?, ?, ?, NOW(), NOW())";
            $stmt = mysqli_prepare($this->dblink, $sql);
            mysqli_stmt_bind_param($stmt, "issi", $this->test_project_id, $section[0], $section[1], $section[2]);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }

        // Create test annotation
        $sql = "INSERT INTO writing_project_annotations (project_id, user_id, annotation_text, annotation_type, position_start, position_end, created_at) 
                VALUES (?, ?, 'Test annotation', 'note', 0, 10, NOW())";
        $stmt = mysqli_prepare($this->dblink, $sql);
        mysqli_stmt_bind_param($stmt, "iis", $this->test_project_id, $this->test_user_id, 'Test annotation');
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }

    /**
     * Clean up test data
     */
    private function cleanupTestData()
    {
        if ($this->test_project_id) {
            // Delete annotations
            $sql = "DELETE FROM writing_project_annotations WHERE project_id = ?";
            $stmt = mysqli_prepare($this->dblink, $sql);
            mysqli_stmt_bind_param($stmt, "i", $this->test_project_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            // Delete sections
            $sql = "DELETE FROM writing_project_sections WHERE project_id = ?";
            $stmt = mysqli_prepare($this->dblink, $sql);
            mysqli_stmt_bind_param($stmt, "i", $this->test_project_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            // Delete project
            $sql = "DELETE FROM writing_projects WHERE id = ?";
            $stmt = mysqli_prepare($this->dblink, $sql);
            mysqli_stmt_bind_param($stmt, "i", $this->test_project_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }

        if ($this->test_user_id) {
            // Delete user
            $sql = "DELETE FROM users WHERE id = ?";
            $stmt = mysqli_prepare($this->dblink, $sql);
            mysqli_stmt_bind_param($stmt, "i", $this->test_user_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
    }
}
?>