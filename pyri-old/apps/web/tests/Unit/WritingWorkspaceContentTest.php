<?php
/**
 * Unit Tests for Writing Workspace Content API
 * Tests the /api/writing-workspace---content.php endpoint
 */

declare(strict_types=1);

require_once __DIR__ . '/../../api/shared/auth-middleware.inc.php';
require_once __DIR__ . '/../../api/shared/writing-workspace-validation.inc.php';
require_once __DIR__ . '/../../api/shared/writing-workspace-db.inc.php';
require_once __DIR__ . '/../../api/shared/writing-workspace-content.inc.php';

use PHPUnit\Framework\TestCase;

class WritingWorkspaceContentTest extends TestCase
{
    private $dblink;
    private $test_user_id;
    private $test_project_id;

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
     * Test successful content update
     */
    public function testContentUpdateSuccess()
    {
        $_SESSION['user_id'] = $this->test_user_id;
        
        $new_content = '<h1>Introduction</h1><p>This is a comprehensive test of the content update functionality.</p><h2>Background</h2><p>Additional content with <strong>formatting</strong>.</p>';
        
        $update_data = [
            'content' => $new_content,
            'metadata' => json_encode([
                'last_full_update' => date('c'),
                'version_comment' => 'Test update'
            ])
        ];
        
        $result = saveWritingProject($this->test_project_id, $update_data, $this->test_user_id);
        
        $this->assertTrue($result);
        
        // Verify content was updated
        $project = loadWritingProject($this->test_project_id, $this->test_user_id);
        $this->assertEquals($new_content, $project['content']);
    }

    /**
     * Test content processing and sanitization
     */
    public function testContentProcessing()
    {
        $raw_content = '<h1>Title</h1><p>Content with <script>alert("xss")</script> and <strong>safe formatting</strong>.</p>';
        
        $processed = processContentUpdate($raw_content);
        
        $this->assertArrayHasKey('content', $processed);
        $this->assertArrayHasKey('content_plain', $processed);
        $this->assertArrayHasKey('word_count', $processed);
        $this->assertArrayHasKey('character_count', $processed);
        
        // Verify script tags are removed
        $this->assertStringNotContainsString('<script>', $processed['content']);
        $this->assertStringNotContainsString('alert', $processed['content']);
        
        // Verify safe formatting is preserved
        $this->assertStringContainsString('<strong>', $processed['content']);
        $this->assertStringContainsString('<h1>', $processed['content']);
    }

    /**
     * Test document outline generation
     */
    public function testDocumentOutlineGeneration()
    {
        $content = '<h1>Introduction</h1><p>Intro content</p><h2>Background</h2><p>Background content</p><h3>Methodology</h3><p>Method content</p><h2>Results</h2><p>Results content</p>';
        
        $outline = generateDocumentOutline($content);
        
        $this->assertIsArray($outline);
        $this->assertCount(4, $outline);
        
        // Check first heading
        $this->assertEquals(1, $outline[0]['level']);
        $this->assertEquals('Introduction', $outline[0]['title']);
        $this->assertEquals('introduction', $outline[0]['id']);
        $this->assertEquals('introduction', $outline[0]['type']);
        
        // Check nested heading
        $this->assertEquals(3, $outline[2]['level']);
        $this->assertEquals('Methodology', $outline[2]['title']);
        $this->assertEquals('methodology', $outline[2]['id']);
        $this->assertEquals('methodology', $outline[2]['type']);
    }

    /**
     * Test citation extraction
     */
    public function testCitationExtraction()
    {
        $content = '<p>According to Smith (2023), this is important. Research by Johnson et al. (2022, p. 45) shows evidence.</p>';
        
        $citations = extractCitations($content);
        
        $this->assertIsArray($citations);
        $this->assertCount(2, $citations);
        
        // Check first citation
        $this->assertEquals('Smith (2023)', $citations[0]['full_match']);
        $this->assertEquals('Smith', $citations[0]['author']);
        $this->assertEquals('2023', $citations[0]['year']);
        
        // Check second citation with page
        $this->assertEquals('Johnson et al. (2022, p. 45)', $citations[1]['full_match']);
        $this->assertEquals('Johnson et al.', $citations[1]['author']);
        $this->assertEquals('2022', $citations[1]['year']);
        $this->assertEquals('45', $citations[1]['page']);
    }

    /**
     * Test keyword extraction
     */
    public function testKeywordExtraction()
    {
        $content = '<h1>Research Paper</h1><p>This research paper analyzes data science methods for machine learning applications. The data science field utilizes various machine learning algorithms.</p>';
        
        $keywords = extractKeywords($content, 5);
        
        $this->assertIsArray($keywords);
        $this->assertLessThanOrEqual(5, count($keywords));
        
        // Verify common keywords are extracted
        $keywordList = array_keys($keywords);
        $this->assertContains('research', $keywordList);
        $this->assertContains('data', $keywordList);
        $this->assertContains('science', $keywordList);
    }

    /**
     * Test content complexity analysis
     */
    public function testContentComplexityAnalysis()
    {
        $simple_content = '<p>This is simple content. It has short sentences. Easy to read.</p>';
        $complex_content = '<p>This is significantly more complex content with sophisticated vocabulary, intricate sentence structures, and advanced conceptual frameworks that require substantial cognitive processing.</p>';
        
        $simple_analysis = analyzeContentComplexity($simple_content);
        $complex_analysis = analyzeContentComplexity($complex_content);
        
        $this->assertArrayHasKey('readability_score', $simple_analysis);
        $this->assertArrayHasKey('readability_level', $simple_analysis);
        $this->assertArrayHasKey('readability_score', $complex_analysis);
        $this->assertArrayHasKey('readability_level', $complex_analysis);
        
        // Simple content should have higher readability score
        $this->assertGreaterThan($complex_analysis['readability_score'], $simple_analysis['readability_score']);
    }

    /**
     * Test version backup creation
     */
    public function testVersionBackupCreation()
    {
        $project = loadWritingProject($this->test_project_id, $this->test_user_id);
        
        $backup_created = createVersionBackup($this->test_project_id, $project, 'Test version backup');
        
        $this->assertTrue($backup_created);
        
        // Verify backup exists in database
        $sql = "SELECT * FROM writing_project_backups WHERE project_id = ? AND backup_type = 'version'";
        $stmt = mysqli_prepare($this->dblink, $sql);
        mysqli_stmt_bind_param($stmt, "i", $this->test_project_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $backup = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);
        
        $this->assertNotNull($backup);
        $this->assertEquals('Test version backup', $backup['version_comment']);
        $this->assertEquals($project['content'], $backup['content']);
    }

    /**
     * Test project sections update
     */
    public function testProjectSectionsUpdate()
    {
        $outline = [
            ['title' => 'Introduction', 'type' => 'introduction', 'level' => 1, 'id' => 'introduction'],
            ['title' => 'Methodology', 'type' => 'methodology', 'level' => 2, 'id' => 'methodology'],
            ['title' => 'Results', 'type' => 'results', 'level' => 2, 'id' => 'results'],
            ['title' => 'Conclusion', 'type' => 'conclusion', 'level' => 1, 'id' => 'conclusion']
        ];
        
        $result = updateProjectSections($this->test_project_id, $outline);
        
        $this->assertTrue($result);
        
        // Verify sections were created/updated
        $sections = loadProjectSections($this->test_project_id);
        $this->assertCount(4, $sections);
        
        $section_titles = array_column($sections, 'section_title');
        $this->assertContains('Introduction', $section_titles);
        $this->assertContains('Methodology', $section_titles);
        $this->assertContains('Results', $section_titles);
        $this->assertContains('Conclusion', $section_titles);
    }

    /**
     * Test comprehensive content statistics
     */
    public function testComprehensiveContentStats()
    {
        $content = '<h1>Research Paper</h1><p>First paragraph with multiple sentences. This helps test statistics.</p><p>Second paragraph here.</p><h2>Section Two</h2><p>More content with Smith (2023) citation.</p>';
        
        $stats = calculateComprehensiveStats($content);
        
        $this->assertArrayHasKey('word_count', $stats);
        $this->assertArrayHasKey('character_count', $stats);
        $this->assertArrayHasKey('paragraph_count', $stats);
        $this->assertArrayHasKey('heading_count', $stats);
        $this->assertArrayHasKey('citation_count', $stats);
        $this->assertArrayHasKey('reading_time', $stats);
        $this->assertArrayHasKey('complexity', $stats);
        $this->assertArrayHasKey('top_keywords', $stats);
        
        $this->assertGreaterThan(0, $stats['word_count']);
        $this->assertEquals(3, $stats['paragraph_count']);
        $this->assertEquals(2, $stats['heading_count']);
        $this->assertEquals(1, $stats['citation_count']);
        $this->assertArrayHasKey('total_minutes', $stats['reading_time']);
    }

    /**
     * Test content difference calculation
     */
    public function testContentDifference()
    {
        $old_content = '<p>Short content here.</p>';
        $new_content = '<p>Much longer content with many more words and detailed information for comprehensive testing purposes.</p>';
        
        $diff = getContentDifference($old_content, $new_content);
        
        $this->assertArrayHasKey('words_added', $diff);
        $this->assertArrayHasKey('words_removed', $diff);
        $this->assertArrayHasKey('net_change', $diff);
        $this->assertArrayHasKey('percentage_change', $diff);
        $this->assertArrayHasKey('change_type', $diff);
        
        $this->assertGreaterThan(0, $diff['words_added']);
        $this->assertEquals(0, $diff['words_removed']);
        $this->assertGreaterThan(0, $diff['net_change']);
        $this->assertEquals('expansion', $diff['change_type']);
    }

    /**
     * Test content update input validation
     */
    public function testContentUpdateValidation()
    {
        // Valid input
        $valid_input = [
            'project_id' => $this->test_project_id,
            'content' => '<p>Valid content</p>',
            'version_comment' => 'Valid comment'
        ];
        
        $result = validateContentUpdateInput($valid_input);
        $this->assertTrue($result['valid']);
        $this->assertEmpty($result['errors']);
        
        // Invalid input - missing content
        $invalid_input = [
            'project_id' => $this->test_project_id
        ];
        
        $result = validateContentUpdateInput($invalid_input);
        $this->assertFalse($result['valid']);
        $this->assertContains('Content is required', $result['errors']);
        
        // Invalid input - content too large
        $large_input = [
            'project_id' => $this->test_project_id,
            'content' => str_repeat('x', 11 * 1024 * 1024) // 11MB
        ];
        
        $result = validateContentUpdateInput($large_input);
        $this->assertFalse($result['valid']);
        $this->assertContains('Content exceeds maximum size', implode(' ', $result['errors']));
    }

    /**
     * Test content history retrieval
     */
    public function testContentHistory()
    {
        // Create some version backups
        $project = loadWritingProject($this->test_project_id, $this->test_user_id);
        
        createVersionBackup($this->test_project_id, $project, 'Version 1');
        createVersionBackup($this->test_project_id, $project, 'Version 2');
        createVersionBackup($this->test_project_id, $project, 'Version 3');
        
        $history = getContentHistory($this->test_project_id, 5);
        
        $this->assertIsArray($history);
        $this->assertCount(3, $history);
        
        // Verify history is ordered by most recent first
        $this->assertEquals('Version 3', $history[0]['version_comment']);
        $this->assertEquals('Version 2', $history[1]['version_comment']);
        $this->assertEquals('Version 1', $history[2]['version_comment']);
    }

    /**
     * Test complete content update API response
     */
    public function testCompleteContentUpdateResponse()
    {
        $content = '<h1>Updated Title</h1><p>Updated content with Smith (2023) citation.</p><h2>New Section</h2><p>Additional content here.</p>';
        
        $processed = processContentUpdate($content);
        $outline = generateDocumentOutline($content);
        $citations = extractCitations($content);
        $stats = calculateComprehensiveStats($content);
        
        $response = [
            'success' => true,
            'updated_at' => date('c'),
            'content_stats' => $stats,
            'outline' => $outline,
            'citations' => $citations,
            'backup_created' => true,
            'meta' => [
                'word_count' => $processed['word_count'],
                'character_count' => $processed['character_count'],
                'sections_updated' => count($outline),
                'citations_found' => count($citations),
                'version_backup' => true
            ]
        ];
        
        $this->assertTrue($response['success']);
        $this->assertArrayHasKey('content_stats', $response);
        $this->assertArrayHasKey('outline', $response);
        $this->assertArrayHasKey('citations', $response);
        $this->assertTrue($response['backup_created']);
        $this->assertEquals(2, $response['meta']['sections_updated']);
        $this->assertEquals(1, $response['meta']['citations_found']);
    }

    /**
     * Create test data
     */
    private function createTestData()
    {
        // Create test user
        $sql = "INSERT INTO users (full_name, email, password_hash, created_at) 
                VALUES ('Content Test User', 'content@example.com', 'test_hash', NOW())";
        mysqli_query($this->dblink, $sql);
        $this->test_user_id = mysqli_insert_id($this->dblink);

        // Create test project
        $content = '<h1>Original Title</h1><p>Original content for testing.</p>';
        
        $sql = "INSERT INTO writing_projects (user_id, title, description, category, status, content, content_plain, word_count, created_at, updated_at) 
                VALUES (?, 'Content Test Project', 'Test Description', 'article', 'draft', ?, 'Original content for testing', 5, NOW(), NOW())";
        $stmt = mysqli_prepare($this->dblink, $sql);
        mysqli_stmt_bind_param($stmt, "is", $this->test_user_id, $content);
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