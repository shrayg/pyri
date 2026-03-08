<?php

require_once __DIR__ . '/AnnotationParserInterface.php';

/**
 * Google Play Books Markdown Parser
 * 
 * Parses Google Play Books exported annotations from markdown format
 * and extracts highlighted text, notes, chapters, dates, and page references.
 * 
 * Optimized version that processes chapters in a single pass with section-aware matching.
 */
class GooglePlayBooksParser implements AnnotationParserInterface {
    
    /**
     * Parse Google Play Books markdown content into structured annotations
     * 
     * @param string $content The markdown content to parse
     * @return \Generator Generator yielding parsed annotations for memory efficiency
     */
    public function parseContent(string $content): \Generator {
        // Find the "All your annotations" section and only process content from there
        $annotationsContent = $this->extractAnnotationsSection($content);
        
        // Split content by chapter headers for more efficient processing
        $chapters = $this->splitIntoChapters($annotationsContent);
        
        // Process each chapter's annotations
        foreach ($chapters as $chapterData) {
            // Process annotations from this chapter and yield them directly
            foreach ($this->processChapterAnnotations($chapterData['content'], $chapterData['name']) as $annotation) {
                yield $annotation;
            }
        }
    }
    
    /**
     * Extract content starting from "# All your annotations" section
     * 
     * @param string $content The full markdown content
     * @return string Content from "All your annotations" section onwards
     */
    private function extractAnnotationsSection(string $content): string {
        $lines = explode("\n", $content);
        $annotationsStartIndex = null;
        
        foreach ($lines as $index => $line) {
            if (trim($line) === '# All your annotations') {
                $annotationsStartIndex = $index;
                break;
            }
        }
        
        // If "All your annotations" section not found, return original content
        if ($annotationsStartIndex === null) {
            return $content;
        }
        
        // Return content from "All your annotations" onwards
        return implode("\n", array_slice($lines, $annotationsStartIndex));
    }
    
    /**
     * Split content into chapters based on ## * headers
     * 
     * @param string $content The markdown content
     * @return array Array of chapter data with name and content
     */
    private function splitIntoChapters(string $content): array {
        $chapters = [];
        $lines = explode("\n", $content);
        $currentChapterName = null;
        $currentChapterLines = [];
        
        foreach ($lines as $line) {
            // Check for chapter header (## *Chapter Name*)
            if (preg_match('/^##\s*\*(.+?)\*/', $line, $matches)) {
                // Save previous chapter if exists
                if ($currentChapterName !== null || !empty($currentChapterLines)) {
                    $chapters[] = [
                        'name' => $currentChapterName,
                        'content' => $currentChapterLines
                    ];
                }
                // Start new chapter
                $currentChapterName = trim($matches[1]);
                $currentChapterLines = [];
            } else {
                // Add line to current chapter
                $currentChapterLines[] = $line;
            }
        }
        
        // Don't forget the last chapter
        if ($currentChapterName !== null || !empty($currentChapterLines)) {
            $chapters[] = [
                'name' => $currentChapterName,
                'content' => $currentChapterLines
            ];
        }
        
        return $chapters;
    }
    
    /**
     * Process all annotations within a single chapter
     * 
     * @param array $lines The lines of content for this chapter
     * @param string|null $chapterName The chapter name
     * @return \Generator Generator yielding parsed annotations
     */
    private function processChapterAnnotations(array $lines, ?string $chapterName = null): \Generator {
        // Process each line in the chapter
        foreach ($lines as $line) {
            $line = trim($line);
            
            // Skip empty lines and separator lines
            if (empty($line) || preg_match('/^\|?\s*-+\s*\|?$/', $line)) {
                continue;
            }
            
            // Check for annotation table rows
            if (strpos($line, '|') === 0) {
                $annotation = $this->parseAnnotationLine($line, $chapterName);
                if ($annotation) {
                    yield $annotation;
                }
            }
        }
    }
    
    /**
     * Parse a single annotation line from the markdown table
     * Optimized to extract all components in a single pass
     * 
     * @param string $line The table row line to parse
     * @param string|null $chapter The current chapter context
     * @return array|null Parsed annotation data or null if invalid
     */
    private function parseAnnotationLine(string $line, ?string $chapter = null): ?array {
        // Remove leading/trailing pipes and trim
        $content = trim($line, '| ');
        
        // Early return for invalid lines
        if (empty($content)) {
            return null;
        }
        
        // Filter out book metadata lines (title, author, publisher information)
        // These typically contain publisher names, author names, or book titles
        if ($this->isBookMetadata($content)) {
            return null;
        }
        
        // Initialize result array
        $result = [
            'highlighted_text' => null,
            'note_text' => null,
            'chapter' => $chapter,
            'date' => null,
            'page_ref' => null,
            'color' => null
        ];
        
        // Extract color from image markers before removing them
        $result['color'] = $this->extractColorFromImageMarker($content);
        
        // Remove image markers after extracting color
        // Handle both empty brackets ![][][image1] and labeled images like ![Cover Image][image1]
        // Also remove the trailing pipe separator if present
        $content = preg_replace('/!\[(?:[^\]]*)\]\[image\d+\]\s*\|\s*/', '', $content);
        // Also handle cases without the pipe
        $content = preg_replace('/!\[(?:[^\]]*)\]\[image\d+\]\s*/', '', $content);
        
        // Extract highlighted text between asterisks
        // Use greedy matching to capture everything from first * to last *
        if (preg_match('/\*(.*)\*/', $content, $matches)) {
            $highlightedText = trim($matches[1]);
            
            // Clean up any image markup that might be within the highlighted text
            $highlightedText = preg_replace('/!\[(?:[^\]]*)\]\[image\d+\]\s*\|\s*/', '', $highlightedText);
            $highlightedText = preg_replace('/!\[(?:[^\]]*)\]\[image\d+\]\s*/', '', $highlightedText);
            
            // Remove Markdown escape characters using PHP's stripslashes
            $highlightedText = stripslashes($highlightedText);
            
            $result['highlighted_text'] = trim($highlightedText);
            
            // Remove the extracted highlighted text from content
            $content = str_replace($matches[0], '', $content);
        } else {
            // No highlighted text found, this is not a valid annotation
            return null;
        }
        
        // Extract date (pattern: Month DD, YYYY)
        if (preg_match('/(\w+ \d{1,2}, \d{4})/', $content, $dateMatches)) {
            $result['date'] = $dateMatches[1];
            $content = str_replace($dateMatches[0], '', $content);
        }
        
        // Extract page reference links [number](url)
        if (preg_match('/\[(\d+)\]\([^)]+\)/', $content, $refMatches)) {
            $result['page_ref'] = $refMatches[1];
            $content = preg_replace('/\[\d+\]\([^)]+\)/', '', $content);
        }
        
        // Clean up remaining content for user notes
        $remaining = trim($content);
        if (!empty($remaining)) {
            // Remove Markdown escape characters using PHP's stripslashes
            $remaining = stripslashes($remaining);
            $result['note_text'] = $remaining;
        }
        
        return $result;
    }
    
    /**
     * Extract color information from image markers
     * 
     * @param string $content The content containing image markers
     * @return string|null The color name (yellow, blue, green, purple) or null if no color detected
     */
    private function extractColorFromImageMarker(string $content): ?string {
        // Map image markers to colors based on Google Play Books conventions
        $colorMap = [
            'image2' => 'yellow',   // Most common - yellow highlights
            'image3' => 'blue',     // Blue highlights
            'image4' => 'green',    // Green highlights  
            'image5' => 'purple'    // Purple highlights
        ];
        
        // Extract image marker (e.g., image2, image3, etc.)
        if (preg_match('/!\[(?:[^\]]*)\]\[(image\d+)\]/', $content, $matches)) {
            $imageMarker = $matches[1];
            return $colorMap[$imageMarker] ?? null;
        }
        
        return null;
    }
    
    /**
     * Check if a content line is book metadata that should be skipped
     * 
     * @param string $content The content to check
     * @return bool True if this is book metadata, false otherwise
     */
    private function isBookMetadata(string $content): bool {
        // Remove image markers for analysis
        $cleanContent = preg_replace('/!\[(?:[^\]]*)\]\[image\d+\]\s*\|\s*/', '', $content);
        $cleanContent = preg_replace('/!\[(?:[^\]]*)\]\[image\d+\]\s*/', '', $cleanContent);
        
        // Extract text between asterisks if present
        if (preg_match('/\*(.*)\*/', $cleanContent, $matches)) {
            $text = trim($matches[1]);

            // Check for common book metadata patterns
            // Book titles with subtitle separators (more specific pattern to avoid false positives)
            if (preg_match('/^[^:]{1,50}:\s*The\s+[A-Z][a-z]+(\s+[A-Z][a-z]+)*$/', $text)) {
                return true;
            }
            
            // Lines with publisher names (common publishers)
            $publishers = ['Farrar, Straus and Giroux', 'Penguin', 'Random House', 'HarperCollins', 'Macmillan'];
            foreach ($publishers as $publisher) {
                if (stripos($cleanContent, $publisher) !== false) {
                    return true;
                }
            }
            
            // Lines that contain both book title pattern and author name
            // Pattern: "*Title: Subtitle* Author Name Publisher"
            if (preg_match('/\*[^*:]+:\s*[^*]+\*\s+[A-Z][a-z]+\s+[A-Z][a-z]+/', $cleanContent)) {
                return true;
            }
        }
        
        // Check for table headers or separators
        if (preg_match('/^\s*:?-+:?\s*\|\s*:?-+:?\s*$/', $content)) {
            return true;
        }
        
        // Check for instruction text
        if (stripos($content, 'This document is overwritten when you make changes') !== false) {
            return true;
        }
        
        return false;
    }
    
    
    /**
     * Get section ranges for section-aware matching
     * 
     * @param string $content The markdown content to analyze
     * @param int $bookId The book ID to map sections to
     * @param PDO $pdo Database connection
     * @return array Array of section ranges with chapter ID boundaries
     */
    public function getSectionRanges(string $content, int $bookId, PDO $pdo): array {
        // Step 1: Parse all ## *{section}* from MD file
        $sections = [];
        $lines = explode("\n", $content);

        foreach ($lines as $lineNum => $line) {
            if (preg_match('/^## \*(.+?)\*/', $line, $matches)) {
                $sections[] = [
                    'title' => $matches[1],
                    'line_number' => $lineNum
                ];
            }
        }
        
        // Step 2: Create section pairs and map to chapter IDs
        $sectionRanges = [];
        $lastValidChapterRange = null; // Track the last successfully matched chapter range

        for ($i = 0; $i < count($sections); $i++) {
            $currentSection = $sections[$i];
            $nextSection = isset($sections[$i + 1]) ? $sections[$i + 1] : null;

            // Step 3: Try to find matching chapter for this section
            // First try to find an exact or fuzzy match for the current section title
            $currentChapterId = null;

            // Try exact match first
            $stmt = $pdo->prepare("SELECT id FROM book_content WHERE book_id = ? AND chapter_title = ? LIMIT 1");
            $stmt->execute([$bookId, $currentSection['title']]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$result) {
                // Try fuzzy match - normalize spaces and look for the section title within the chapter title
                $normalizedSection = preg_replace('/\s+/', ' ', trim($currentSection['title']));
                $stmt = $pdo->prepare("
                    SELECT id FROM book_content
                    WHERE book_id = ?
                    AND TRIM(REGEXP_REPLACE(chapter_title, '[[:space:]]+', ' ')) LIKE ?
                    ORDER BY chapter_number LIMIT 1
                ");
                $stmt->execute([$bookId, '%' . $normalizedSection . '%']);
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
            }

            if ($result) {
                $currentChapterId = $result['id'];
            }

            // Find the range of chapters for this section
            if ($currentChapterId) {
                if ($nextSection) {
                    // Find the next section's chapter ID
                    $nextChapterId = null;

                    $stmt = $pdo->prepare("SELECT id FROM book_content WHERE book_id = ? AND chapter_title = ? LIMIT 1");
                    $stmt->execute([$bookId, $nextSection['title']]);
                    $result = $stmt->fetch(PDO::FETCH_ASSOC);

                    if (!$result) {
                        $normalizedNextSection = preg_replace('/\s+/', ' ', trim($nextSection['title']));
                        $stmt = $pdo->prepare("
                            SELECT id FROM book_content
                            WHERE book_id = ?
                            AND TRIM(REGEXP_REPLACE(chapter_title, '[[:space:]]+', ' ')) LIKE ?
                            ORDER BY chapter_number LIMIT 1
                        ");
                        $stmt->execute([$bookId, '%' . $normalizedNextSection . '%']);
                        $result = $stmt->fetch(PDO::FETCH_ASSOC);
                    }

                    if ($result) {
                        $nextChapterId = $result['id'];
                    }

                    // Get the range between current and next
                    if ($nextChapterId) {
                        $stmt = $pdo->prepare("
                            SELECT MIN(id) as start_id, MAX(id) as end_id
                            FROM book_content
                            WHERE book_id = ? AND id >= ? AND id < ?
                        ");
                        $stmt->execute([$bookId, $currentChapterId, $nextChapterId]);
                    } else {
                        // Next section not found, use just the current chapter
                        $stmt = $pdo->prepare("SELECT ? as start_id, ? as end_id");
                        $stmt->execute([$currentChapterId, $currentChapterId]);
                    }
                } else {
                    // Last section - get everything from this chapter onwards
                    $stmt = $pdo->prepare("
                        SELECT MIN(id) as start_id, MAX(id) as end_id
                        FROM book_content
                        WHERE book_id = ? AND id >= ?
                    ");
                    $stmt->execute([$bookId, $currentChapterId]);
                }

                $range = $stmt->fetch(PDO::FETCH_ASSOC);
            } else {
                // Current section doesn't match any chapter
                $range = null;
            }

            $endLine = $nextSection ? $nextSection['line_number'] - 1 : count($lines);

            if ($range && $range['start_id']) {
                // Successfully matched this section to book chapters
                $sectionRanges[] = [
                    'section_title' => $currentSection['title'],
                    'start_line' => $currentSection['line_number'],
                    'end_line' => $endLine,
                    'start_id' => $range['start_id'],
                    'end_id' => $range['end_id']
                ];

                // Update the last valid chapter range
                $lastValidChapterRange = [
                    'start_id' => $range['start_id'],
                    'end_id' => $range['end_id']
                ];

                flog(LEVEL_DEBUG, "Section '{$currentSection['title']}' mapped to chapters {$range['start_id']}-{$range['end_id']}", 'ANNOTATION_IMPORT');
            } else if ($lastValidChapterRange !== null) {
                // No match found for this section, use the last valid chapter range
                // This handles cases like "3.1 The Tool Box" which doesn't have its own chapter
                $sectionRanges[] = [
                    'section_title' => $currentSection['title'],
                    'start_line' => $currentSection['line_number'],
                    'end_line' => $endLine,
                    'start_id' => $lastValidChapterRange['start_id'],
                    'end_id' => $lastValidChapterRange['end_id']
                ];

                flog(LEVEL_DEBUG, "Section '{$currentSection['title']}' not found in book, using last matched chapter range {$lastValidChapterRange['start_id']}-{$lastValidChapterRange['end_id']}", 'ANNOTATION_IMPORT');
            } else {
                // No previous valid chapter range and current section doesn't match
                // This shouldn't normally happen unless the first section doesn't match
                flog(LEVEL_WARNING, "Section '{$currentSection['title']}' could not be mapped to any chapter and no previous mapping exists", 'ANNOTATION_IMPORT');
            }
        }
        
        return $sectionRanges;
    }
    
    /**
     * Find which section an annotation belongs to based on its text
     * 
     * @param string $highlightText The highlighted text to find
     * @param string $content The markdown content
     * @param array $sectionRanges The section ranges from getSectionRanges()
     * @return array|null Section range data or null if not found
     */
    public function findAnnotationSection(string $highlightText, string $content, array $sectionRanges): ?array {
        $lines = explode("\n", $content);

        // Removed debug logging after fixing the issue

        // Search for the highlight in markdown format: *highlighted_text*
        // This ensures we find the actual highlight, not just any occurrence of the text
        $searchPattern = '*' . $highlightText . '*';

        // Find which line contains this highlight
        foreach ($lines as $lineNum => $line) {
            // Look for the exact markdown highlight format
            if (strpos($line, $searchPattern) !== false) {
                // Find which section range this line falls into
                foreach ($sectionRanges as $range) {
                    if ($lineNum >= $range['start_line'] &&
                        $lineNum <= $range['end_line']) {
                        return $range;
                    }
                }
            }
        }

        // Fallback: if not found with asterisks, try without (for compatibility)
        foreach ($lines as $lineNum => $line) {
            if (strpos($line, $highlightText) !== false) {
                // Find which section range this line falls into
                foreach ($sectionRanges as $range) {
                    if ($lineNum >= $range['start_line'] &&
                        $lineNum <= $range['end_line']) {
                        return $range;
                    }
                }
            }
        }

        return null;
    }
}