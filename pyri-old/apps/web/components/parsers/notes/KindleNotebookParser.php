<?php

require_once __DIR__ . '/AnnotationParserInterface.php';

/**
 * Kindle Notebook HTML Parser
 * 
 * Parses Kindle Notebook exported annotations from HTML format
 * and extracts highlighted text, notes, and sections.
 */
class KindleNotebookParser implements AnnotationParserInterface {
    
    /**
     * Parse Kindle Notebook HTML content into structured annotations
     * 
     * @param string $content The HTML content to parse
     * @return \Generator Generator yielding parsed annotations for memory efficiency
     */
    public function parseContent(string $content): \Generator {
        $doc = new DOMDocument();
        // Suppress warnings for malformed HTML
        libxml_use_internal_errors(true);
        $doc->loadHTML($content, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        
        $xpath = new DOMXPath($doc);
        
        // Get all div elements with relevant classes
        $divs = $xpath->query("//div[@class='sectionHeading' or @class='noteHeading' or @class='noteText']");
        
        // Process all items in document order to maintain correct note-to-highlight associations
        $items = [];
        $currentSection = null;
        $itemIndex = 0;
        
        foreach ($divs as $div) {
            /**
             * @var DOMElement $div
             */
            $class = $div->getAttribute('class');
            $text = trim($div->textContent);
            
            if ($class === 'sectionHeading') {
                // New section/chapter
                $currentSection = $text;
                
            } elseif ($class === 'noteHeading') {
                // Parse note heading for type, color, and location
                // Format: "Highlight (yellow) - Location 71" or "Note - Location 76"
                
                $currentColor = null;
                $isNote = false;
                $currentLocation = null;
                
                // Extract color if it's a highlight
                if (preg_match('/Highlight\s*\(([^)]+)\)/', $text, $colorMatch)) {
                    $currentColor = $colorMatch[1];
                    $isNote = false;
                } else {
                    // Check if this is a standalone note
                    $isNote = (strpos($text, 'Note') !== false);
                }
                
                // Extract location or page
                $locationType = null;
                if (preg_match('/Location\s+(\d+)/', $text, $locMatch)) {
                    $currentLocation = (int)$locMatch[1];
                    $locationType = 'location';
                } elseif (preg_match('/Page\s+(\d+)/', $text, $pageMatch)) {
                    // Some Kindle exports use Page instead of Location
                    $currentLocation = (int)$pageMatch[1];
                    $locationType = 'page';
                } else {
                    $currentLocation = null;
                }

                // Store the header info temporarily
                $pendingItem = [
                    'is_note' => $isNote,
                    'color' => $currentColor,
                    'location' => $currentLocation,
                    'location_type' => $locationType,
                    'chapter' => $currentSection,
                    'index' => $itemIndex++
                ];
                
            } elseif ($class === 'noteText' && isset($pendingItem)) {
                // This is the actual content - complete the item
                $pendingItem['text'] = $text;
                $items[] = $pendingItem;
                unset($pendingItem);
            }
        }
        
        // Separate Location-based and Page-based items, preserving original indices
        $locationItems = [];
        $pageItems = [];

        foreach ($items as $i => $item) {
            if ($item['location'] !== null) {
                // Keep original index as key to maintain relationships
                // Use location_type to determine if it's Page-based or Location-based
                if (isset($item['location_type']) && $item['location_type'] === 'page') {
                    $pageItems[$i] = $item;
                } else if (isset($item['location_type']) && $item['location_type'] === 'location') {
                    $locationItems[$i] = $item;
                }
            }
        }

        // FIRST PASS: Process Location-based items
        // Step 1: Collect all Location-based highlights with their colors
        $locationHighlights = [];
        foreach ($locationItems as $index => $item) {
            if (!$item['is_note'] && !empty($item['color'])) {
                $locationHighlights[$index] = $item;
            }
        }

        // Step 2: Attach notes to Location-based highlights
        foreach ($locationItems as $index => $item) {
            if ($item['is_note'] && $item['location'] !== null) {
                $targetIndex = null;

                // First try to find highlight at exact same location
                foreach ($locationHighlights as $hIndex => $highlight) {
                    if ($highlight['location'] == $item['location']) {
                        $targetIndex = $hIndex;
                        break;
                    }
                }

                // If no exact match, find next closest smaller location
                if ($targetIndex === null) {
                    $closestLocation = -1;
                    foreach ($locationHighlights as $hIndex => $highlight) {
                        if ($highlight['location'] < $item['location'] &&
                            $highlight['location'] > $closestLocation) {
                            $closestLocation = $highlight['location'];
                            $targetIndex = $hIndex;
                        }
                    }
                }

                // Attach note to target highlight
                if ($targetIndex !== null) {
                    if (isset($locationHighlights[$targetIndex]['note_text'])) {
                        $locationHighlights[$targetIndex]['note_text'] .= "\n\n" . $item['text'];
                    } else {
                        $locationHighlights[$targetIndex]['note_text'] = $item['text'];
                    }
                }
            }
        }

        // SECOND PASS: Filter - only keep Page-based items
        // (Location-based items are now processed and stored in $locationHighlights)

        // THIRD PASS: Process Page-based items
        // Collect highlights and attach notes in order
        $pageHighlights = [];
        $lastPageHighlightIndex = null;

        foreach ($pageItems as $index => $item) {
            if (!$item['is_note'] && !empty($item['color'])) {
                // Store highlight
                $pageHighlights[$index] = $item;
                $lastPageHighlightIndex = $index;
            } elseif ($item['is_note']) {
                // Find the previous highlight on the same page
                if ($lastPageHighlightIndex !== null &&
                    $pageHighlights[$lastPageHighlightIndex]['location'] == $item['location']) {
                    // Attach note to the previous highlight on same page
                    if (isset($pageHighlights[$lastPageHighlightIndex]['note_text'])) {
                        $pageHighlights[$lastPageHighlightIndex]['note_text'] .= "\n\n" . $item['text'];
                    } else {
                        $pageHighlights[$lastPageHighlightIndex]['note_text'] = $item['text'];
                    }
                }
            }
        }

        // Combine all processed highlights (Location-based and Page-based)
        $highlights = array_merge(
            array_values($locationHighlights),
            array_values($pageHighlights)
        );
        
        // Yield all highlights with their associated notes
        foreach ($highlights as $highlight) {
            // Map pink color to purple
            $color = $highlight['color'];
            if (strtolower($color) === 'pink') {
                $color = 'purple';
            }
            
            $annotation = [
                'highlighted_text' => $highlight['text'],
                'note_text' => $highlight['note_text'] ?? null,
                'chapter' => $highlight['chapter'],
                'location' => $highlight['location'],
                'page_ref' => null,
                'color' => $color,
                'date' => null
            ];
            
            yield $annotation;
        }
    }
    
    /**
     * Get section ranges for section-aware matching
     * 
     * @param string $content The HTML content to analyze
     * @param int $bookId The book ID to map sections to
     * @param PDO $pdo Database connection
     * @return array Array of section ranges with chapter ID boundaries
     */
    public function getSectionRanges(string $content, int $bookId, PDO $pdo): array {
        // Step 1: Parse all section headings from HTML
        $sections = [];
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML($content, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        
        $xpath = new DOMXPath($dom);
        $sectionHeadings = $xpath->query("//div[@class='sectionHeading']");
        
        $htmlLines = explode("\n", $content);
        
        foreach ($sectionHeadings as $index => $heading) {
            $sectionTitle = trim($heading->textContent);
            if (!empty($sectionTitle)) {
                // Find the line number where this section appears
                $lineNum = $this->findLineNumber($content, $sectionTitle);
                $sections[] = [
                    'title' => $sectionTitle,
                    'line_number' => $lineNum,
                    'dom_position' => $index
                ];
            }
        }
        
        if (empty($sections)) {
            return [];
        }
        
        // Step 2: Create section pairs and map to chapter IDs (similar to Google Play Books)
        $sectionRanges = [];
        for ($i = 0; $i < count($sections); $i++) {
            $currentSection = $sections[$i];
            $nextSection = isset($sections[$i + 1]) ? $sections[$i + 1] : null;
            
            // Step 3: Query book_content to find chapter IDs for this section
            $stmt = $pdo->prepare("
                SELECT id FROM book_content 
                WHERE book_id = ? AND chapter_title = ?
                LIMIT 1
            ");
            $stmt->execute([$bookId, $currentSection['title']]);
            $chapter = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($chapter) {
                if ($nextSection) {
                    // Find next section's chapter ID
                    $stmt->execute([$bookId, $nextSection['title']]);
                    $nextChapter = $stmt->fetch(PDO::FETCH_ASSOC);
                    $endId = $nextChapter ? $nextChapter['id'] - 1 : $chapter['id'];
                } else {
                    // Last section - get max chapter ID for this book
                    $stmt = $pdo->prepare("SELECT MAX(id) as max_id FROM book_content WHERE book_id = ?");
                    $stmt->execute([$bookId]);
                    $result = $stmt->fetch(PDO::FETCH_ASSOC);
                    $endId = $result['max_id'] ?? $chapter['id'];
                }
                
                $sectionRanges[] = [
                    'section_title' => $currentSection['title'],
                    'start_line' => $currentSection['line_number'],
                    'end_line' => $nextSection ? $nextSection['line_number'] - 1 : count($htmlLines),
                    'start_id' => $chapter['id'],
                    'end_id' => $endId
                ];
            }
        }
        
        return $sectionRanges;
    }
    
    /**
     * Find the line number where a section title appears in HTML content
     * 
     * @param string $content The HTML content
     * @param string $sectionTitle The section title to find
     * @return int The line number (0-based)
     */
    private function findLineNumber(string $content, string $sectionTitle): int {
        $lines = explode("\n", $content);
        foreach ($lines as $lineNum => $line) {
            if (strpos($line, $sectionTitle) !== false) {
                return $lineNum;
            }
        }
        return 0;
    }
    
    /**
     * Find which section an annotation belongs to based on its text
     * 
     * @param string $highlightText The highlighted text to find
     * @param string $content The HTML content
     * @param array $sectionRanges The section ranges from getSectionRanges()
     * @return array|null Section range data or null if not found
     */
    public function findAnnotationSection(string $highlightText, string $content, array $sectionRanges): ?array {
        if (empty($sectionRanges)) {
            return null;
        }
        
        // For empty/note-only annotations, return a special "exclude" section
        // that maps to invalid chapter IDs, effectively excluding them from batch processing
        // This prevents empty strings from being sent to Node.js script which causes crashes
        if (empty($highlightText)) {
            return [
                'section_title' => '__EMPTY_ANNOTATION_EXCLUDE__',
                'start_line' => -1,
                'end_line' => -1,
                'start_id' => -999999, // Invalid chapter ID that won't match any real chapters
                'end_id' => -999999
            ];
        }
        
        $lines = explode("\n", $content);
        
        // Find which line contains this highlight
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
    
    /**
     * Check if an annotation is matchable (has highlighted text that can be searched for)
     * 
     * @param array $annotation The annotation to check
     * @return bool True if annotation has highlighted text and can be matched
     */
    public function isAnnotationMatchable(array $annotation): bool {
        if (empty($annotation['highlighted_text'])) {
            return false;
        }
        
        $text = trim($annotation['highlighted_text']);
        $length = strlen($text);
        
        // Empty text is not matchable
        if ($length === 0) {
            return false;
        }
        
        // Very short text (< 15 chars) is often unreliable for matching
        // unless it contains meaningful words (not just punctuation/names)
        if ($length < 15) {
            // Check if it's mostly punctuation or very common short words
            $cleanText = preg_replace('/[^\w\s]/', '', $text);
            $cleanText = trim($cleanText);
            
            // If it's just punctuation, don't match it
            if (empty($cleanText)) {
                return false;
            }
            
            // If it's just one or two very short words, it may not match well
            $words = explode(' ', $cleanText);
            $meaningfulWords = 0;
            foreach ($words as $word) {
                if (strlen($word) > 2) { // Words longer than 2 chars are more meaningful
                    $meaningfulWords++;
                }
            }
            
            // Need at least one meaningful word for short text
            return $meaningfulWords > 0;
        }
        
        return true;
    }
    
    /**
     * Separate annotations into matchable and non-matchable categories
     * 
     * @param array $annotations Array of annotations
     * @return array Array with 'matchable' and 'non_matchable' keys
     */
    public function categorizeAnnotations(array $annotations): array {
        $matchable = [];
        $nonMatchable = [];
        
        foreach ($annotations as $annotation) {
            if ($this->isAnnotationMatchable($annotation)) {
                $matchable[] = $annotation;
            } else {
                $nonMatchable[] = $annotation;
            }
        }
        
        return [
            'matchable' => $matchable,
            'non_matchable' => $nonMatchable
        ];
    }
}