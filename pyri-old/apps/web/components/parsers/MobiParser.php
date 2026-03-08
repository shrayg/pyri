<?php
/**
 * MOBI/AZW3 Parser - Basic implementation
 * Note: MOBI/AZW3 are complex proprietary formats, this is a basic implementation
 */
require_once __DIR__ . '/../BookParserInterface.php';

class MobiParser implements BookParserInterface {
    
    public function supports(string $format): bool {
        return in_array(strtolower($format), ['mobi', 'azw3']);
    }
    
    public function getName(): string {
        return 'MOBI/AZW3 Parser (Basic)';
    }
    
    public function parse(string $filePath, array $bookInfo): array {
        try {
            // Basic MOBI parsing - very limited
            $content = file_get_contents($filePath);
            if ($content === false) {
                return [
                    'success' => false,
                    'message' => 'Could not read MOBI file'
                ];
            }
            
            // Check if it's a MOBI file
            if (substr($content, 60, 4) !== 'MOBI') {
                return [
                    'success' => false,
                    'message' => 'Not a valid MOBI file'
                ];
            }
            
            // Very basic text extraction
            $extractedText = $this->extractText($content);
            
            if (empty($extractedText)) {
                return [
                    'success' => false,
                    'message' => 'Could not extract text from MOBI file. Consider using Calibre for conversion.'
                ];
            }
            
            // Extract basic metadata
            $metadata = $this->extractMetadata($content, $bookInfo);
            
            // Split into chapters
            $chapters = $this->splitIntoChapters($extractedText);
            
            return [
                'success' => true,
                'content' => $extractedText,
                'chapters' => $chapters,
                'metadata' => $metadata,
                'stats' => [
                    'total_pages' => null,
                    'total_words' => str_word_count($extractedText),
                    'total_chapters' => count($chapters),
                    'parsing_method' => 'basic_mobi'
                ]
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'MOBI parsing failed: ' . $e->getMessage() . 
                           '. Consider using Calibre to convert MOBI to EPUB for better parsing.'
            ];
        }
    }
    
    private function extractText(string $content): string {
        // This is a very basic implementation
        // MOBI format is complex and proprietary
        
        // Try to find text records
        $text = '';
        
        // Look for readable text patterns
        if (preg_match_all('/[a-zA-Z0-9\s\.\,\!\?\;\:\-\(\)]{50,}/', $content, $matches)) {
            foreach ($matches[0] as $match) {
                $cleanText = trim($match);
                if (strlen($cleanText) > 50) {
                    $text .= $cleanText . "\n\n";
                }
            }
        }
        
        // Clean up the text
        $text = preg_replace('/\s+/', ' ', $text);
        $text = trim($text);
        
        return $text;
    }
    
    private function extractMetadata(string $content, array $bookInfo): array {
        $metadata = [];
        
        // Use provided book info as base
        $metadata['title'] = $bookInfo['title'] ?? '';
        $metadata['author'] = $bookInfo['author'] ?? '';
        $metadata['format'] = 'MOBI';
        $metadata['note'] = 'Parsed with basic MOBI parser. For better results, convert to EPUB using Calibre.';
        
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
            // No chapters found, split by length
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
        
        return $chapters;
    }
}
?>