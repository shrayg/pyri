<?php
/**
 * Text Parser for TXT and Article formats
 */
require_once __DIR__ . '/../BookParserInterface.php';

class TextParser implements BookParserInterface {
    
    public function supports(string $format): bool {
        return in_array(strtolower($format), ['txt', 'article']);
    }
    
    public function getName(): string {
        return 'Text Parser';
    }
    
    public function parse(string $filePath, array $bookInfo): array {
        try {
            $content = file_get_contents($filePath);
            if ($content === false) {
                return [
                    'success' => false,
                    'message' => 'Could not read text file'
                ];
            }
            
            // Detect encoding and convert to UTF-8 if needed
            $encoding = mb_detect_encoding($content, ['UTF-8', 'ASCII', 'ISO-8859-1', 'Windows-1252'], true);
            if ($encoding !== 'UTF-8') {
                $content = mb_convert_encoding($content, 'UTF-8', $encoding);
            }
            
            // Extract basic metadata from content
            $metadata = $this->extractMetadata($content, $bookInfo);
            
            // Split content into chapters/sections
            $chapters = $this->splitIntoChapters($content);
            
            return [
                'success' => true,
                'content' => $content,
                'chapters' => $chapters,
                'metadata' => $metadata,
                'stats' => [
                    'total_pages' => null, // Text files don't have fixed pages
                    'total_words' => str_word_count($content),
                    'total_chapters' => count($chapters),
                    'parsing_method' => 'text_file',
                    'encoding' => $encoding
                ]
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Text parsing failed: ' . $e->getMessage()
            ];
        }
    }
    
    private function extractMetadata(string $content, array $bookInfo): array {
        $metadata = [];
        
        // Use provided book info as base
        $metadata['title'] = $bookInfo['title'] ?? '';
        $metadata['author'] = $bookInfo['author'] ?? '';
        
        // Try to extract title from first lines if not provided
        if (empty($metadata['title'])) {
            $lines = explode("\n", $content);
            $firstLine = trim($lines[0] ?? '');
            if (!empty($firstLine) && strlen($firstLine) < 100) {
                $metadata['title'] = $firstLine;
            }
        }
        
        // Try to extract author from content patterns
        if (empty($metadata['author'])) {
            // Look for "by Author Name" patterns
            if (preg_match('/by\s+([A-Za-z\s.]+)/i', substr($content, 0, 500), $matches)) {
                $metadata['author'] = trim($matches[1]);
            }
        }
        
        // Calculate content statistics
        $lines = explode("\n", $content);
        $metadata['line_count'] = count($lines);
        $metadata['character_count'] = strlen($content);
        $metadata['word_count'] = str_word_count($content);
        
        return $metadata;
    }
    
    private function splitIntoChapters(string $content): array {
        $chapters = [];
        
        // Try to split by chapter markers
        $chapterPattern = '/(?:^|\n)(?:Chapter|CHAPTER|Ch\.?)\s*\d+/i';
        $parts = preg_split($chapterPattern, $content, -1, PREG_SPLIT_DELIM_CAPTURE);
        
        if (count($parts) > 1) {
            // Found chapter markers
            for ($i = 1; $i < count($parts); $i++) {
                $chapterContent = trim($parts[$i]);
                if (!empty($chapterContent)) {
                    $chapters[] = [
                        'chapter_number' => $i,
                        'content' => $chapterContent,
                        'word_count' => str_word_count($chapterContent)
                    ];
                }
            }
        } else {
            // No chapters found, try splitting by double line breaks (sections)
            $sections = preg_split('/\n\s*\n/', $content);
            $chapterCount = 0;
            
            foreach ($sections as $section) {
                $section = trim($section);
                if (!empty($section) && str_word_count($section) > 50) { // Only count substantial sections
                    $chapterCount++;
                    $chapters[] = [
                        'chapter_number' => $chapterCount,
                        'content' => $section,
                        'word_count' => str_word_count($section)
                    ];
                }
            }
            
            // If still no good chapters, split by word count
            if (empty($chapters)) {
                $words = str_word_count($content, 1);
                $wordsPerChapter = 1000;
                $chapterCount = 0;
                
                for ($i = 0; $i < count($words); $i += $wordsPerChapter) {
                    $chapterWords = array_slice($words, $i, $wordsPerChapter);
                    $chapterContent = implode(' ', $chapterWords);
                    
                    if (!empty(trim($chapterContent))) {
                        $chapterCount++;
                        $chapters[] = [
                            'chapter_number' => $chapterCount,
                            'content' => $chapterContent,
                            'word_count' => count($chapterWords)
                        ];
                    }
                }
            }
        }
        
        return $chapters;
    }
}
?>