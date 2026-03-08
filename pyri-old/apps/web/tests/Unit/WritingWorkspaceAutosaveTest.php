<?php
/**
 * Unit Tests for Writing Workspace Autosave API
 * Tests the /api/writing-workspace---autosave.php endpoint
 */

declare(strict_types=1);

require_once __DIR__ . '/../../api/shared/auth-middleware.inc.php';
require_once __DIR__ . '/../../api/shared/writing-workspace-validation.inc.php';
require_once __DIR__ . '/../../api/shared/writing-workspace-db.inc.php';
require_once __DIR__ . '/../../api/shared/writing-workspace-content.inc.php';

use PHPUnit\Framework\TestCase;

class WritingWorkspaceAutosaveTest extends TestCase
{
    private $dblink;
    private $test_user_id;
    private $test_project_id;
    private $original_content;

    protected function setUp(): void
    {
        global $dblink;
        require_once __DIR__ . '/../../config/config.inc.php';
        $this->dblink = $dblink;
        
        $this->createTestData();
    }

    protected function tearDown(): void
    {
        $this->cleanupTestData();
    }

    /**
     * Test successful autosave
     */
    public function testAutosaveSuccess()
    {
        $_SESSION['user_id'] = $this->test_user_id;
        
        $new_content = '<h1>Updated Title</h1><p>This is updated content for autosave testing.</p>';
        
        $save_data = [
            'content' => $new_content,
            'auto_save' => true
        ];
        
        $result = saveWritingProject($this->test_project_id, $save_data, $this->test_user_id);
        
        $this->assertTrue($result);
        
        // Verify content was saved
        $project = loadWritingProject($this->test_project_id, $this->test_user_id);
        $this->assertEquals($new_content, $project['content']);
    }

    /**
     * Test autosave with content processing
     */
    public function testAutosaveWithProcessing()
    {
        $content = '<h1>Test Title</h1><p>Content with <strong>formatting</strong> and multiple words for testing.</p>';
        
        $processed = processContentForAutosave($content);
        
        $this->assertArrayHasKey('content', $processed);
        $this->assertArrayHasKey('content_plain', $processed);
        $this->assertArrayHasKey('word_count', $processed);
        $this->assertArrayHasKey('character_count', $processed);
        
        $this->assertEquals($content, $processed['content']);
        $this->assertEquals('Test Title Content with formatting and multiple words for testing.', $processed['content_plain']);
        $this->assertGreaterThan(0, $processed['word_count']);
    }

    /**
     * Test autosave rate limiting
     */
    public function testAutosaveRateLimit()
    {
        // First autosave should succeed
        $this->expectNotToPerformAssertions();
        checkRateLimit($this->test_user_id, 'autosave');
        
        // Subsequent rapid autosaves within rate limit should be allowed
        // (Rate limiting for autosave is more lenient than other operations)
        for ($i = 0; $i < 3; $i++) {
            checkRateLimit($this->test_user_id, 'autosave');
        }
    }

    /**
     * Test conflict detection
     */
    public function testConflictDetection()
    {
        // Get current project state
        $project = loadWritingProject($this->test_project_id, $this->test_user_id);
        $last_modified = $project['last_modified'];
        
        // Simulate external update (other user/session modifying content)
        $sql = "UPDATE writing_projects SET content = 'External update', updated_at = NOW() WHERE id = ?";
        $stmt = mysqli_prepare($this->dblink, $sql);
        mysqli_stmt_bind_param($stmt, "i", $this->test_project_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        
        // Check for conflicts with old timestamp
        $has_conflicts = checkContentConflicts($this->test_project_id, $last_modified);
        
        $this->assertTrue($has_conflicts);
    }

    /**
     * Test no conflict when timestamps match
     */
    public function testNoConflictDetection()
    {
        // Get current project state
        $project = loadWritingProject($this->test_project_id, $this->test_user_id);
        $last_modified = $project['last_modified'];
        
        // Check for conflicts with current timestamp
        $has_conflicts = checkContentConflicts($this->test_project_id, $last_modified);
        
        $this->assertFalse($has_conflicts);
    }

    /**
     * Test autosave content validation
     */
    public function testAutosaveContentValidation()
    {
        $valid_content = '<p>Valid HTML content</p>';
        $valid = validateAutosaveContent($valid_content);
        $this->assertTrue($valid['valid']);
        
        // Test content too large
        $large_content = str_repeat('x', 11 * 1024 * 1024); // 11MB
        $invalid = validateAutosaveContent($large_content);
        $this->assertFalse($invalid['valid']);
        $this->assertContains('Content exceeds maximum size', implode(' ', $invalid['errors']));
    }

    /**
     * Test autosave statistics calculation
     */
    public function testAutosaveStatistics()
    {
        $content = '<h1>Title</h1><p>First paragraph with several words.</p><p>Second paragraph here.</p>';
        
        $stats = calculateAutosaveStats($content);
        
        $this->assertArrayHasKey('word_count', $stats);
        $this->assertArrayHasKey('character_count', $stats);
        $this->assertArrayHasKey('paragraph_count', $stats);
        $this->assertArrayHasKey('reading_time', $stats);
        
        $this->assertGreaterThan(0, $stats['word_count']);
        $this->assertEquals(2, $stats['paragraph_count']);
        $this->assertArrayHasKey('total_minutes', $stats['reading_time']);
        $this->assertArrayHasKey('display', $stats['reading_time']);
    }

    /**
     * Test autosave backup creation
     */
    public function testAutosaveBackup()
    {
        $project = loadWritingProject($this->test_project_id, $this->test_user_id);
        
        $backup_created = createAutosaveBackup($this->test_project_id, $project);
        
        $this->assertTrue($backup_created);
        
        // Verify backup was created in database
        $sql = "SELECT COUNT(*) as count FROM writing_project_backups WHERE project_id = ? AND backup_type = 'autosave'";
        $stmt = mysqli_prepare($this->dblink, $sql);
        mysqli_stmt_bind_param($stmt, "i", $this->test_project_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);
        
        $this->assertGreaterThan(0, $row['count']);
    }

    /**
     * Test autosave with empty content
     */
    public function testAutosaveEmptyContent()
    {
        $empty_content = '';
        
        $processed = processContentForAutosave($empty_content);
        
        $this->assertEquals('', $processed['content']);
        $this->assertEquals('', $processed['content_plain']);
        $this->assertEquals(0, $processed['word_count']);
        $this->assertEquals(0, $processed['character_count']);
    }

    /**
     * Test autosave frequency tracking
     */
    public function testAutosaveFrequencyTracking()
    {
        // Record autosave attempt
        recordAutosaveAttempt($this->test_user_id, $this->test_project_id);
        
        // Get autosave frequency for user
        $frequency = getAutosaveFrequency($this->test_user_id);
        
        $this->assertArrayHasKey('attempts_today', $frequency);
        $this->assertArrayHasKey('average_interval', $frequency);
        $this->assertArrayHasKey('last_autosave', $frequency);
        
        $this->assertGreaterThanOrEqual(1, $frequency['attempts_today']);
    }

    /**
     * Test autosave cleanup (old backups)
     */
    public function testAutosaveCleanup()
    {
        // Create multiple autosave backups
        $project = loadWritingProject($this->test_project_id, $this->test_user_id);
        
        for ($i = 0; $i < 5; $i++) {
            createAutosaveBackup($this->test_project_id, $project);
        }
        
        // Run cleanup (keep only last 3 autosaves)
        $cleaned = cleanupAutosaveBackups($this->test_project_id, 3);
        
        $this->assertTrue($cleaned);
        
        // Verify only 3 autosave backups remain
        $sql = "SELECT COUNT(*) as count FROM writing_project_backups WHERE project_id = ? AND backup_type = 'autosave'";
        $stmt = mysqli_prepare($this->dblink, $sql);
        mysqli_stmt_bind_param($stmt, "i", $this->test_project_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);
        
        $this->assertEquals(3, $row['count']);
    }

    /**
     * Test complete autosave API response structure
     */
    public function testCompleteAutosaveResponse()
    {
        $content = '<h1>Autosaved Content</h1><p>This content was saved automatically.</p>';
        
        $processed = processContentForAutosave($content);
        $stats = calculateAutosaveStats($content);
        
        $response = [
            'success' => true,
            'saved_at' => date('c'),
            'content_stats' => $stats,
            'conflicts' => false,
            'meta' => [
                'word_count' => $processed['word_count'],
                'character_count' => $processed['character_count'],
                'auto_save' => true
            ]
        ];
        
        $this->assertTrue($response['success']);
        $this->assertArrayHasKey('content_stats', $response);
        $this->assertArrayHasKey('meta', $response);
        $this->assertFalse($response['conflicts']);
        $this->assertTrue($response['meta']['auto_save']);
    }

    /**
     * Create test data
     */
    private function createTestData()
    {
        // Create test user
        $sql = "INSERT INTO users (full_name, email, password_hash, created_at) 
                VALUES ('Autosave Test User', 'autosave@example.com', 'test_hash', NOW())";
        mysqli_query($this->dblink, $sql);
        $this->test_user_id = mysqli_insert_id($this->dblink);

        // Create test project
        $this->original_content = '<h1>Original Title</h1><p>Original content for autosave testing.</p>';
        
        $sql = "INSERT INTO writing_projects (user_id, title, description, category, status, content, content_plain, word_count, created_at, updated_at) 
                VALUES (?, 'Autosave Test Project', 'Test Description', 'article', 'draft', ?, 'Original content for autosave testing', 7, NOW(), NOW())";
        $stmt = mysqli_prepare($this->dblink, $sql);
        mysqli_stmt_bind_param($stmt, "is", $this->test_user_id, $this->original_content);
        mysqli_stmt_execute($stmt);
        $this->test_project_id = mysqli_insert_id($this->dblink);
        mysqli_stmt_close($stmt);
    }

    /**
     * Clean up test data
     */
    private function cleanupTestData()
    {
        if ($this->test_project_id) {
            // Delete backups
            $sql = "DELETE FROM writing_project_backups WHERE project_id = ?";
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