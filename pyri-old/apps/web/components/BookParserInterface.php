<?php
/**
 * Interface for book format parsers
 */
interface BookParserInterface {
    /**
     * Parse a book file and extract content
     * @param string $filePath Path to the book file
     * @param array $bookInfo Book information from database
     * @return array Result with success status, content, and metadata
     */
    public function parse(string $filePath, array $bookInfo): array;
    
    /**
     * Check if this parser supports the given format
     * @param string $format File format (epub, pdf, txt, etc.)
     * @return bool
     */
    public function supports(string $format): bool;
    
    /**
     * Get the parser name
     * @return string
     */
    public function getName(): string;
}
?>