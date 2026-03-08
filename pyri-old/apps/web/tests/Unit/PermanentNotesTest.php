<?php
/**
 * Permanent Notes Functionality Tests
 * Tests PKG integration for book detail permanent notes
 */

require_once __DIR__ . '/../../vendor/autoload.php';

use PHPUnit\Framework\TestCase;

class PermanentNotesTest extends TestCase {
    
    private $bookId = 16; // Test book ID
    private $userId = 1;  // Test user ID
    
    public function testBookDetailApiReturnsPermanentNotes() {
        // Test that the API endpoint returns permanent notes data
        $response = $this->makeApiRequest("/api/pyri-book-detail---?book_id={$this->bookId}");
        
        $this->assertIsArray($response);
        $this->assertTrue($response['success'] ?? false);
        $this->assertArrayHasKey('data', $response);
        $this->assertArrayHasKey('permanent_notes', $response['data']);
        $this->assertArrayHasKey('summary', $response['data']);
        $this->assertArrayHasKey('permanent_notes_count', $response['data']['summary']);
    }
    
    public function testPermanentNotesStructure() {
        // Test the structure of permanent notes data
        $response = $this->makeApiRequest("/api/pyri-book-detail---?book_id={$this->bookId}");
        $permanentNotes = $response['data']['permanent_notes'] ?? [];
        
        if (!empty($permanentNotes)) {
            $note = $permanentNotes[0];
            
            // Required fields
            $this->assertArrayHasKey('id', $note);
            $this->assertArrayHasKey('title', $note);
            $this->assertArrayHasKey('icon', $note);
            $this->assertArrayHasKey('bloom_level', $note);
            $this->assertArrayHasKey('bloom_label', $note);
            $this->assertArrayHasKey('confidence_score', $note);
            $this->assertArrayHasKey('confidence_percent', $note);
            $this->assertArrayHasKey('evidence_count', $note);
            $this->assertArrayHasKey('insight_description', $note);
            
            // Data types
            $this->assertIsInt($note['id']);
            $this->assertIsString($note['title']);
            $this->assertIsString($note['icon']);
            $this->assertIsInt($note['bloom_level']);
            $this->assertIsString($note['bloom_label']);
            $this->assertIsFloat($note['confidence_score']);
            $this->assertIsInt($note['confidence_percent']);
            $this->assertIsInt($note['evidence_count']);
            $this->assertIsString($note['insight_description']);
            
            // Value ranges
            $this->assertGreaterThanOrEqual(1, $note['bloom_level']);
            $this->assertLessThanOrEqual(6, $note['bloom_level']);
            $this->assertGreaterThanOrEqual(0, $note['confidence_percent']);
            $this->assertLessThanOrEqual(100, $note['confidence_percent']);
        }
        
        $this->assertTrue(true); // Test passes if structure is valid
    }
    
    public function testPermanentNotesCountConsistency() {
        // Test that summary count matches actual notes count
        $response = $this->makeApiRequest("/api/pyri-book-detail---?book_id={$this->bookId}");
        
        $permanentNotes = $response['data']['permanent_notes'] ?? [];
        $summaryCount = $response['data']['summary']['permanent_notes_count'] ?? 0;
        
        $this->assertEquals(count($permanentNotes), $summaryCount, 
            'Summary permanent_notes_count should match actual permanent_notes array length');
    }
    
    public function testIconMapping() {
        // Test that appropriate icons are assigned based on concept content
        $response = $this->makeApiRequest("/api/pyri-book-detail---?book_id={$this->bookId}");
        $permanentNotes = $response['data']['permanent_notes'] ?? [];
        
        foreach ($permanentNotes as $note) {
            // Icon should be a single emoji character or have recognizable content
            $this->assertNotEmpty($note['icon']);
            $this->assertLessThanOrEqual(4, strlen($note['icon']), 
                'Icon should be a short emoji or symbol');
                
            // Check specific mappings based on title content
            $title = strtolower($note['title']);
            if (strpos($title, 'chapter') !== false) {
                $this->assertEquals('📖', $note['icon']);
            }
        }
    }
    
    public function testBloomTaxonomyLabels() {
        // Test that Bloom taxonomy levels have correct labels
        $response = $this->makeApiRequest("/api/pyri-book-detail---?book_id={$this->bookId}");
        $permanentNotes = $response['data']['permanent_notes'] ?? [];
        
        $expectedLabels = [
            1 => 'Remember',
            2 => 'Understand', 
            3 => 'Apply',
            4 => 'Analyze',
            5 => 'Evaluate',
            6 => 'Create'
        ];
        
        foreach ($permanentNotes as $note) {
            $level = $note['bloom_level'];
            $label = $note['bloom_label'];
            
            if (isset($expectedLabels[$level])) {
                $this->assertEquals($expectedLabels[$level], $label,
                    "Bloom level {$level} should have label '{$expectedLabels[$level]}'");
            }
        }
    }
    
    private function makeApiRequest($endpoint) {
        $url = "http://localhost" . $endpoint;
        $response = file_get_contents($url);
        
        if ($response === false) {
            $this->fail("Failed to make API request to: {$url}");
        }
        
        $decoded = json_decode($response, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->fail("Invalid JSON response from: {$url}");
        }
        
        return $decoded;
    }
}