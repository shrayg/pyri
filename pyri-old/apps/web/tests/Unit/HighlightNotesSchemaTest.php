<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Unit Tests for Highlights/Notes Schema Separation
 * 
 * Tests the new separated schema where highlights and user_notes are in different tables,
 * focusing on data integrity, foreign key relationships, and API functionality.
 */
class HighlightNotesSchemaTest extends TestCase
{
    private static \PDO $db;
    private int $testUserId = 1;
    private int $testBookId = 1;
    
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        
        // Load config and DB connection
        require_once __DIR__ . '/../../config/config.inc.php';
        require_once __DIR__ . '/../../api/shared/db.inc.php';
        
        self::$db = getDbConnection();
        
        // Ensure test book exists
        $bookCheck = self::$db->prepare("SELECT id FROM books WHERE id = ? LIMIT 1");
        $bookCheck->execute([1]);
        if (!$bookCheck->fetch()) {
            // Create minimal test book
            $createBook = self::$db->prepare("
                INSERT INTO books (id, title, author, book_type, status) 
                VALUES (?, 'Test Book', 'Test Author', 'public_domain', 'active')
                ON DUPLICATE KEY UPDATE title = title
            ");
            $createBook->execute([1]);
        }
    }
    
    protected function setUp(): void
    {
        parent::setUp();
        
        // Clean up any existing test data
        self::$db->exec("DELETE FROM user_notes WHERE user_id = {$this->testUserId} AND book_id = {$this->testBookId} AND note_text LIKE 'TEST:%'");
        self::$db->exec("DELETE FROM highlights WHERE user_id = {$this->testUserId} AND book_id = {$this->testBookId} AND selected_text LIKE 'TEST:%'");
    }
    
    protected function tearDown(): void
    {
        // Clean up test data
        self::$db->exec("DELETE FROM user_notes WHERE user_id = {$this->testUserId} AND book_id = {$this->testBookId} AND note_text LIKE 'TEST:%'");
        self::$db->exec("DELETE FROM highlights WHERE user_id = {$this->testUserId} AND book_id = {$this->testBookId} AND selected_text LIKE 'TEST:%'");
        
        parent::tearDown();
    }

    /**
     * @group schema
     * Test that highlights table exists with correct structure
     */
    public function testHighlightsTableStructure()
    {
        $query = "DESCRIBE highlights";
        $stmt = self::$db->query($query);
        $columns = $stmt->fetchAll(\PDO::FETCH_COLUMN);
        
        $expectedColumns = [
            'id', 'user_id', 'book_id', 'chapter_number', 'selected_text', 
            'highlight_color', 'character_start', 'character_end', 
            'context_before', 'context_after', 'created_at', 'updated_at'
        ];
        
        foreach ($expectedColumns as $column) {
            $this->assertContains($column, $columns, "Highlights table should have column: $column");
        }
    }

    /**
     * @group schema
     * Test that user_notes table has highlight_id foreign key
     */
    public function testUserNotesTableStructure()
    {
        $query = "DESCRIBE user_notes";
        $stmt = self::$db->query($query);
        $columns = $stmt->fetchAll(\PDO::FETCH_COLUMN);
        
        $this->assertContains('highlight_id', $columns, "user_notes table should have highlight_id column");
        
        // Check foreign key constraint exists
        $fkQuery = "
            SELECT CONSTRAINT_NAME 
            FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE 
            WHERE TABLE_SCHEMA = DATABASE() 
            AND TABLE_NAME = 'user_notes' 
            AND COLUMN_NAME = 'highlight_id' 
            AND REFERENCED_TABLE_NAME = 'highlights'
        ";
        $fkResult = self::$db->query($fkQuery);
        $this->assertNotEmpty($fkResult->fetchAll(), "user_notes.highlight_id should have foreign key to highlights");
    }

    /**
     * @group core
     * Test creating highlight without note
     */
    public function testCreateHighlightOnly()
    {
        // Insert highlight
        $highlightQuery = "
            INSERT INTO highlights (user_id, book_id, chapter_number, selected_text, highlight_color, character_start, character_end)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ";
        $highlightStmt = self::$db->prepare($highlightQuery);
        $highlightStmt->execute([
            $this->testUserId, 
            $this->testBookId, 
            1, 
            'TEST: Sample highlighted text', 
            'yellow', 
            100, 
            125
        ]);
        
        $highlightId = self::$db->lastInsertId();
        $this->assertGreaterThan(0, $highlightId);
        
        // Verify highlight was created
        $verifyQuery = "SELECT * FROM highlights WHERE id = ?";
        $verifyStmt = self::$db->prepare($verifyQuery);
        $verifyStmt->execute([$highlightId]);
        $highlight = $verifyStmt->fetch(\PDO::FETCH_ASSOC);
        
        $this->assertNotEmpty($highlight);
        $this->assertEquals('TEST: Sample highlighted text', $highlight['selected_text']);
        $this->assertEquals('yellow', $highlight['highlight_color']);
        $this->assertEquals(100, $highlight['character_start']);
        $this->assertEquals(125, $highlight['character_end']);
    }

    /**
     * @group core
     * Test creating note with highlight reference
     */
    public function testCreateNoteWithHighlight()
    {
        // First create highlight
        $highlightQuery = "
            INSERT INTO highlights (user_id, book_id, chapter_number, selected_text, highlight_color, character_start, character_end)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ";
        $highlightStmt = self::$db->prepare($highlightQuery);
        $highlightStmt->execute([
            $this->testUserId, 
            $this->testBookId, 
            1, 
            'TEST: Highlighted text for note', 
            'blue', 
            200, 
            230
        ]);
        
        $highlightId = self::$db->lastInsertId();
        
        // Now create note referencing the highlight
        $noteQuery = "
            INSERT INTO user_notes (user_id, book_id, highlight_id, note_text, note_type)
            VALUES (?, ?, ?, ?, ?)
        ";
        $noteStmt = self::$db->prepare($noteQuery);
        $noteStmt->execute([
            $this->testUserId,
            $this->testBookId, 
            $highlightId,
            'TEST: This is a note about the highlight',
            'note'
        ]);
        
        $noteId = self::$db->lastInsertId();
        $this->assertGreaterThan(0, $noteId);
        
        // Verify the relationship works
        $joinQuery = "
            SELECT n.id as note_id, n.note_text, h.id as highlight_id, h.selected_text, h.highlight_color
            FROM user_notes n
            INNER JOIN highlights h ON n.highlight_id = h.id
            WHERE n.id = ?
        ";
        $joinStmt = self::$db->prepare($joinQuery);
        $joinStmt->execute([$noteId]);
        $result = $joinStmt->fetch(\PDO::FETCH_ASSOC);
        
        $this->assertNotEmpty($result);
        $this->assertEquals('TEST: This is a note about the highlight', $result['note_text']);
        $this->assertEquals('TEST: Highlighted text for note', $result['selected_text']);
        $this->assertEquals('blue', $result['highlight_color']);
        $this->assertEquals($highlightId, $result['highlight_id']);
    }

    /**
     * @group core
     * Test creating note without highlight (standalone note)
     */
    public function testCreateStandaloneNote()
    {
        $noteQuery = "
            INSERT INTO user_notes (user_id, book_id, highlight_id, note_text, note_type)
            VALUES (?, ?, ?, ?, ?)
        ";
        $noteStmt = self::$db->prepare($noteQuery);
        $noteStmt->execute([
            $this->testUserId,
            $this->testBookId,
            null, // No highlight
            'TEST: This is a standalone note without highlight',
            'note'
        ]);
        
        $noteId = self::$db->lastInsertId();
        $this->assertGreaterThan(0, $noteId);
        
        // Verify note was created
        $verifyQuery = "SELECT * FROM user_notes WHERE id = ?";
        $verifyStmt = self::$db->prepare($verifyQuery);
        $verifyStmt->execute([$noteId]);
        $note = $verifyStmt->fetch(\PDO::FETCH_ASSOC);
        
        $this->assertNotEmpty($note);
        $this->assertEquals('TEST: This is a standalone note without highlight', $note['note_text']);
        $this->assertNull($note['highlight_id']);
        $this->assertEquals('note', $note['note_type']);
    }

    /**
     * @group relationships
     * Test LEFT JOIN query pattern used in API
     */
    public function testApiJoinPattern()
    {
        // Create test data
        $highlightId1 = $this->createTestHighlight('TEST: First highlight', 'yellow');
        $highlightId2 = $this->createTestHighlight('TEST: Second highlight', 'green');
        
        $noteId1 = $this->createTestNote($highlightId1, 'TEST: Note with highlight');
        $noteId2 = $this->createTestNote(null, 'TEST: Standalone note');
        
        // Test the JOIN pattern used in API
        $apiQuery = "
            SELECT 
                n.id as note_id,
                n.note_text,
                n.note_type,
                n.created_at as note_created_at,
                h.id as highlight_id,
                h.selected_text,
                h.highlight_color,
                h.character_start,
                h.character_end,
                h.created_at as highlight_created_at
            FROM user_notes n
            LEFT JOIN highlights h ON n.highlight_id = h.id
            WHERE n.user_id = ? AND n.book_id = ?
            AND (n.note_text LIKE 'TEST:%' OR h.selected_text LIKE 'TEST:%')
            ORDER BY n.created_at DESC
        ";
        
        $stmt = self::$db->prepare($apiQuery);
        $stmt->execute([$this->testUserId, $this->testBookId]);
        $results = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        
        $this->assertCount(2, $results);
        
        // First result should be standalone note (no highlight data)
        $standaloneNote = $results[0];
        $this->assertEquals('TEST: Standalone note', $standaloneNote['note_text']);
        $this->assertNull($standaloneNote['highlight_id']);
        $this->assertNull($standaloneNote['selected_text']);
        
        // Second result should be note with highlight
        $noteWithHighlight = $results[1];
        $this->assertEquals('TEST: Note with highlight', $noteWithHighlight['note_text']);
        $this->assertNotNull($noteWithHighlight['highlight_id']);
        $this->assertEquals('TEST: First highlight', $noteWithHighlight['selected_text']);
        $this->assertEquals('yellow', $noteWithHighlight['highlight_color']);
    }

    /**
     * @group foreign-keys
     * Test that deleting highlight cascades properly
     */
    public function testHighlightDeletionHandling()
    {
        // Create highlight and note
        $highlightId = $this->createTestHighlight('TEST: Highlight to be deleted', 'red');
        $noteId = $this->createTestNote($highlightId, 'TEST: Note referencing deleted highlight');
        
        // Verify both exist
        $this->assertTrue($this->highlightExists($highlightId));
        $this->assertTrue($this->noteExists($noteId));
        
        // Delete the highlight
        $deleteHighlight = self::$db->prepare("DELETE FROM highlights WHERE id = ?");
        $deleteHighlight->execute([$highlightId]);
        
        // Check what happens to the note - depends on foreign key constraints
        // The note should either be deleted (CASCADE) or have null highlight_id (SET NULL)
        $checkNote = self::$db->prepare("SELECT highlight_id FROM user_notes WHERE id = ?");
        $checkNote->execute([$noteId]);
        $noteResult = $checkNote->fetch(\PDO::FETCH_ASSOC);
        
        if ($noteResult) {
            // Note still exists, highlight_id should be null (SET NULL behavior)
            $this->assertNull($noteResult['highlight_id']);
        } else {
            // Note was deleted (CASCADE behavior)
            $this->assertTrue(true, "Note was cascaded when highlight was deleted");
        }
    }

    /**
     * @group performance
     * Test that queries perform efficiently with proper indexes
     */
    public function testQueryPerformance()
    {
        // This test would normally check EXPLAIN output but keeping simple for unit tests
        // Create some test data
        for ($i = 1; $i <= 10; $i++) {
            $highlightId = $this->createTestHighlight("TEST: Performance highlight $i", 'blue');
            $this->createTestNote($highlightId, "TEST: Performance note $i");
        }
        
        $start = microtime(true);
        
        // Run the typical API query
        $query = "
            SELECT COUNT(*) as count
            FROM user_notes n
            LEFT JOIN highlights h ON n.highlight_id = h.id
            WHERE n.user_id = ? AND n.book_id = ?
        ";
        $stmt = self::$db->prepare($query);
        $stmt->execute([$this->testUserId, $this->testBookId]);
        $result = $stmt->fetch(\PDO::FETCH_ASSOC);
        
        $elapsed = microtime(true) - $start;
        
        $this->assertGreaterThanOrEqual(10, $result['count']);
        $this->assertLessThan(0.1, $elapsed, "Query should complete in under 100ms");
    }

    // Helper methods
    
    private function createTestHighlight(string $text, string $color): int
    {
        $query = "
            INSERT INTO highlights (user_id, book_id, chapter_number, selected_text, highlight_color, character_start, character_end)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ";
        $stmt = self::$db->prepare($query);
        $stmt->execute([
            $this->testUserId, 
            $this->testBookId, 
            1, 
            $text, 
            $color, 
            rand(1, 1000), 
            rand(1001, 2000)
        ]);
        
        return (int)self::$db->lastInsertId();
    }
    
    private function createTestNote(?int $highlightId, string $noteText): int
    {
        $query = "
            INSERT INTO user_notes (user_id, book_id, highlight_id, note_text, note_type)
            VALUES (?, ?, ?, ?, ?)
        ";
        $stmt = self::$db->prepare($query);
        $stmt->execute([
            $this->testUserId,
            $this->testBookId,
            $highlightId,
            $noteText,
            'note'
        ]);
        
        return (int)self::$db->lastInsertId();
    }
    
    private function highlightExists(int $id): bool
    {
        $stmt = self::$db->prepare("SELECT 1 FROM highlights WHERE id = ?");
        $stmt->execute([$id]);
        return (bool)$stmt->fetch();
    }
    
    private function noteExists(int $id): bool
    {
        $stmt = self::$db->prepare("SELECT 1 FROM user_notes WHERE id = ?");
        $stmt->execute([$id]);
        return (bool)$stmt->fetch();
    }
}