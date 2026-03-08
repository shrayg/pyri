<?php

declare(strict_types=1);

/**
 * TextChunker - Advanced text chunking with overlap for vector embeddings
 * 
 * Implements optimal chunking strategy for semantic search:
 * - 400-word chunks for semantic coherence
 * - 75-word overlap to preserve context across boundaries
 * - Sentence-boundary preservation for better meaning retention
 * - Paragraph-aware chunking when possible
 * 
 * Part of Feature 025: Vector Database Book Parser
 */
class TextChunker
{
    private const CHUNK_SIZE_WORDS = 400;
    private const OVERLAP_WORDS = 75;
    private const MIN_CHUNK_WORDS = 50;
    private const MAX_SENTENCE_WORDS = 100; // Prevent extremely long sentences from breaking chunks
    
    /**
     * Chunk text into overlapping segments optimized for embeddings
     * 
     * @param string $text The input text to chunk
     * @param array $metadata Additional context (book_id, chapter_title, etc.)
     * @return array Array of chunk data with text, word_count, overlap info
     */
    public function chunkText(string $text, array $metadata = []): array
    {
        if (empty(trim($text))) {
            return [];
        }
        
        // Clean and normalize the text
        $cleanText = $this->cleanText($text);
        
        // Split into sentences for better boundary handling
        $sentences = $this->splitIntoSentences($cleanText);
        
        if (empty($sentences)) {
            return [];
        }
        
        // Create overlapping chunks from sentences
        $chunks = $this->createOverlappingChunks($sentences, $metadata);
        
        return $chunks;
    }
    
    /**
     * Clean and normalize text for chunking
     * 
     * @param string $text Raw input text
     * @return string Cleaned text
     */
    private function cleanText(string $text): string
    {
        // Remove excessive whitespace while preserving paragraph breaks
        $text = preg_replace('/[ \t]+/', ' ', $text);
        $text = preg_replace('/\n{3,}/', "\n\n", $text);
        
        // Normalize quotes and apostrophes
        $text = str_replace(["\u201C", "\u201D", "\u2018", "\u2019"], ['"', '"', "'", "'"], $text);
        
        // Remove HTML entities if any
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        
        return trim($text);
    }
    
    /**
     * Split text into sentences with smart boundary detection
     * 
     * @param string $text Cleaned text
     * @return array Array of sentences
     */
    private function splitIntoSentences(string $text): array
    {
        // Handle common abbreviations that shouldn't split sentences
        $abbreviations = ['Dr.', 'Mr.', 'Mrs.', 'Ms.', 'Prof.', 'Sr.', 'Jr.', 'Inc.', 'Ltd.', 'Co.', 'Corp.'];
        $protectedText = $text;
        
        foreach ($abbreviations as $abbr) {
            $protectedText = str_replace($abbr, str_replace('.', '<!DOT!>', $abbr), $protectedText);
        }
        
        // Split on sentence boundaries
        $sentences = preg_split('/(?<=[.!?])\s+(?=[A-Z])/', $protectedText, -1, PREG_SPLIT_NO_EMPTY);
        
        // Restore protected dots and clean up sentences
        $cleanSentences = [];
        foreach ($sentences as $sentence) {
            $sentence = str_replace('<!DOT!>', '.', $sentence);
            $sentence = trim($sentence);
            
            if (!empty($sentence)) {
                $cleanSentences[] = $sentence;
            }
        }
        
        return $cleanSentences;
    }
    
    /**
     * Create overlapping chunks from sentences
     * 
     * @param array $sentences Array of sentences
     * @param array $metadata Additional context
     * @return array Array of chunk data
     */
    private function createOverlappingChunks(array $sentences, array $metadata): array
    {
        $chunks = [];
        $chunkIndex = 0;
        $currentPosition = 0;
        
        while ($currentPosition < count($sentences)) {
            $chunk = $this->buildChunk($sentences, $currentPosition, $chunkIndex, $metadata);
            
            if ($chunk !== null) {
                $chunks[] = $chunk;
                $chunkIndex++;
                
                // Move position forward, accounting for overlap
                $currentPosition = $chunk['next_position'];
            } else {
                // Safety break if we can't build a valid chunk
                break;
            }
        }
        
        return $chunks;
    }
    
    /**
     * Build a single chunk starting from a given sentence position
     * 
     * @param array $sentences All sentences
     * @param int $startPosition Starting sentence index
     * @param int $chunkIndex Chunk sequence number
     * @param array $metadata Additional context
     * @return array|null Chunk data or null if invalid
     */
    private function buildChunk(array $sentences, int $startPosition, int $chunkIndex, array $metadata): ?array
    {
        $chunkSentences = [];
        $totalWords = 0;
        $currentPos = $startPosition;
        
        // Build chunk up to target size
        while ($currentPos < count($sentences) && $totalWords < self::CHUNK_SIZE_WORDS) {
            $sentence = $sentences[$currentPos];
            $sentenceWords = $this->countWords($sentence);
            
            // Check if adding this sentence would exceed reasonable limits
            if ($totalWords > 0 && $totalWords + $sentenceWords > self::CHUNK_SIZE_WORDS + 50) {
                break;
            }
            
            $chunkSentences[] = $sentence;
            $totalWords += $sentenceWords;
            $currentPos++;
        }
        
        // Validate chunk
        if ($totalWords < self::MIN_CHUNK_WORDS && $currentPos < count($sentences)) {
            // Chunk too small and we have more content - try to add more
            while ($currentPos < count($sentences) && $totalWords < self::MIN_CHUNK_WORDS) {
                $sentence = $sentences[$currentPos];
                $chunkSentences[] = $sentence;
                $totalWords += $this->countWords($sentence);
                $currentPos++;
            }
        }
        
        if (empty($chunkSentences)) {
            return null;
        }
        
        // Calculate overlap information
        $overlapInfo = $this->calculateOverlap($sentences, $startPosition, $currentPos, $chunkIndex);
        
        // Determine next starting position with overlap
        $nextPosition = $this->calculateNextPosition($sentences, $startPosition, $currentPos);
        
        return [
            'sequence' => $chunkIndex,
            'text' => implode(' ', $chunkSentences),
            'word_count' => $totalWords,
            'sentence_count' => count($chunkSentences),
            'overlap_start_words' => $overlapInfo['start_words'],
            'overlap_end_words' => $overlapInfo['end_words'],
            'start_sentence' => $startPosition,
            'end_sentence' => $currentPos - 1,
            'next_position' => $nextPosition,
            'metadata' => $metadata
        ];
    }
    
    /**
     * Calculate overlap information for a chunk
     * 
     * @param array $sentences All sentences
     * @param int $startPos Start position
     * @param int $endPos End position
     * @param int $chunkIndex Chunk sequence number
     * @return array Overlap information
     */
    private function calculateOverlap(array $sentences, int $startPos, int $endPos, int $chunkIndex): array
    {
        $startOverlap = 0;
        $endOverlap = 0;
        
        // Calculate start overlap (words that overlap with previous chunk)
        if ($chunkIndex > 0) {
            $overlapSentences = 0;
            $tempPos = $startPos;
            
            while ($tempPos < $endPos && $startOverlap < self::OVERLAP_WORDS) {
                $sentenceWords = $this->countWords($sentences[$tempPos]);
                if ($startOverlap + $sentenceWords <= self::OVERLAP_WORDS) {
                    $startOverlap += $sentenceWords;
                    $overlapSentences++;
                } else {
                    break;
                }
                $tempPos++;
            }
        }
        
        // Calculate end overlap (words that will overlap with next chunk)
        if ($endPos < count($sentences)) {
            $tempPos = $endPos - 1;
            
            while ($tempPos >= $startPos && $endOverlap < self::OVERLAP_WORDS) {
                $sentenceWords = $this->countWords($sentences[$tempPos]);
                if ($endOverlap + $sentenceWords <= self::OVERLAP_WORDS) {
                    $endOverlap += $sentenceWords;
                } else {
                    break;
                }
                $tempPos--;
            }
        }
        
        return [
            'start_words' => $startOverlap,
            'end_words' => $endOverlap
        ];
    }
    
    /**
     * Calculate the next starting position considering overlap
     * 
     * @param array $sentences All sentences
     * @param int $currentStart Current chunk start
     * @param int $currentEnd Current chunk end
     * @return int Next starting position
     */
    private function calculateNextPosition(array $sentences, int $currentStart, int $currentEnd): int
    {
        if ($currentEnd >= count($sentences)) {
            return count($sentences); // End of text
        }
        
        // Calculate how many sentences to step back for overlap
        $overlapWords = 0;
        $stepBackSentences = 0;
        $tempPos = $currentEnd - 1;
        
        while ($tempPos >= $currentStart && $overlapWords < self::OVERLAP_WORDS) {
            $sentenceWords = $this->countWords($sentences[$tempPos]);
            if ($overlapWords + $sentenceWords <= self::OVERLAP_WORDS) {
                $overlapWords += $sentenceWords;
                $stepBackSentences++;
            } else {
                break;
            }
            $tempPos--;
        }
        
        // Next position is current end minus overlap sentences
        $nextPos = $currentEnd - $stepBackSentences;
        
        // Ensure we make progress (don't get stuck)
        if ($nextPos <= $currentStart) {
            $nextPos = $currentStart + 1;
        }
        
        return min($nextPos, count($sentences));
    }
    
    /**
     * Count words in a text string
     * 
     * @param string $text Text to count
     * @return int Word count
     */
    private function countWords(string $text): int
    {
        return str_word_count(trim($text));
    }
    
    /**
     * Validate chunk quality
     * 
     * @param array $chunk Chunk data
     * @return bool True if chunk meets quality standards
     */
    public function validateChunkQuality(array $chunk): bool
    {
        // Check minimum word count
        if ($chunk['word_count'] < self::MIN_CHUNK_WORDS) {
            return false;
        }
        
        // Check text is not empty
        if (empty(trim($chunk['text']))) {
            return false;
        }
        
        // Check for reasonable sentence count
        if ($chunk['sentence_count'] < 1) {
            return false;
        }
        
        // Check for extremely long chunks (might indicate processing error)
        if ($chunk['word_count'] > self::CHUNK_SIZE_WORDS * 2) {
            return false;
        }
        
        return true;
    }
    
    /**
     * Get chunking statistics for debugging and monitoring
     * 
     * @param array $chunks Array of chunks
     * @return array Statistics
     */
    public function getChunkingStats(array $chunks): array
    {
        if (empty($chunks)) {
            return [
                'total_chunks' => 0,
                'total_words' => 0,
                'avg_words_per_chunk' => 0,
                'avg_overlap' => 0,
                'quality_score' => 0
            ];
        }
        
        $totalWords = array_sum(array_column($chunks, 'word_count'));
        $avgWords = $totalWords / count($chunks);
        $avgOverlap = (array_sum(array_column($chunks, 'overlap_start_words')) + 
                      array_sum(array_column($chunks, 'overlap_end_words'))) / (2 * count($chunks));
        
        $qualityChunks = array_filter($chunks, [$this, 'validateChunkQuality']);
        $qualityScore = count($qualityChunks) / count($chunks);
        
        return [
            'total_chunks' => count($chunks),
            'total_words' => $totalWords,
            'avg_words_per_chunk' => round($avgWords, 2),
            'avg_overlap' => round($avgOverlap, 2),
            'quality_score' => round($qualityScore, 4),
            'size_distribution' => $this->calculateSizeDistribution($chunks)
        ];
    }
    
    /**
     * Calculate chunk size distribution
     * 
     * @param array $chunks Array of chunks
     * @return array Size distribution stats
     */
    private function calculateSizeDistribution(array $chunks): array
    {
        $sizes = array_column($chunks, 'word_count');
        sort($sizes);
        
        $count = count($sizes);
        $min = min($sizes);
        $max = max($sizes);
        $median = $count % 2 ? $sizes[intval($count/2)] : ($sizes[$count/2-1] + $sizes[$count/2]) / 2;
        
        return [
            'min_words' => $min,
            'max_words' => $max,
            'median_words' => $median,
            'std_deviation' => $this->calculateStandardDeviation($sizes)
        ];
    }
    
    /**
     * Calculate standard deviation of chunk sizes
     * 
     * @param array $values Array of values
     * @return float Standard deviation
     */
    private function calculateStandardDeviation(array $values): float
    {
        $mean = array_sum($values) / count($values);
        $squaredDiffs = array_map(fn($x) => pow($x - $mean, 2), $values);
        $variance = array_sum($squaredDiffs) / count($values);
        
        return round(sqrt($variance), 2);
    }
}