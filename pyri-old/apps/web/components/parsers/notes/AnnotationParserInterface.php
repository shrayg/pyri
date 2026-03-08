<?php

/**
 * Interface for annotation parsers (Google Play Books, Kindle, Readwise, etc.)
 * 
 * This interface standardizes how different annotation import sources work
 * and allows for section-aware matching when supported.
 */
interface AnnotationParserInterface {
    
    /**
     * Parse content into structured annotations
     * 
     * @param string $content The content to parse (markdown, XML, JSON, etc.)
     * @return \Generator Generator yielding parsed annotations for memory efficiency
     */
    public function parseContent(string $content): \Generator;
    
    /**
     * Get section ranges for section-aware matching
     * Returns empty array if no sections found (matcher will create one section for entire book)
     * 
     * @param string $content The content to analyze
     * @param int $bookId The book ID to map sections to
     * @param PDO $pdo Database connection
     * @return array Array of section ranges with chapter ID boundaries or empty array
     *               Format: [
     *                   [
     *                       'section_title' => 'Introduction',
     *                       'start_line' => 13,
     *                       'end_line' => 137,
     *                       'start_id' => 192,
     *                       'end_id' => 196
     *                   ],
     *                   ...
     *               ]
     */
    public function getSectionRanges(string $content, int $bookId, PDO $pdo): array;
    
    /**
     * Find which section an annotation belongs to
     * 
     * @param string $highlightText The highlighted text to find
     * @param string $content The original content
     * @param array $sectionRanges The section ranges from getSectionRanges()
     * @return array|null Section range data or null if not found
     */
    public function findAnnotationSection(string $highlightText, string $content, array $sectionRanges): ?array;
}