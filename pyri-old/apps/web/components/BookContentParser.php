<?php
/**
 * Book Content Parser Component
 * Handles parsing of various book formats using driver pattern
 */

require_once __DIR__ . '/../config/config.inc.php';
require_once __DIR__ . '/BookParserInterface.php';
require_once __DIR__ . '/parsers/PdfParser.php';
require_once __DIR__ . '/parsers/robust/RobustEpubParser.php';
require_once __DIR__ . '/parsers/TextParser.php';
require_once __DIR__ . '/parsers/MobiParser.php';

// AI Service endpoints used via direct HTTP (replaces pyri-chat OpenAPI client)

class BookContentParser {
    private $db;
    public $parsers = [];
    
    public function __construct($database = null) {
        $this->db = $database;
        $this->initializeParsers();
    }
    
    /**
     * Initialize all available parsers
     */
    private function initializeParsers() {
        $this->parsers = [
            new RobustEpubParser(), // Robust EPUB parser (default)
            new PdfParser(),        // PDF parser with fallback mechanisms
            new TextParser(),
            new MobiParser()
        ];
    }
    
    /**
     * Get parser for specific format
     */
    private function getParser(string $format, int $bookId = null): ?BookParserInterface {
        // Find the appropriate parser for the format
        foreach ($this->parsers as $parser) {
            if ($parser->supports($format)) {
                if ($format === 'epub') {
                    flog(LEVEL_INFO, "Using RobustEpubParser for book $bookId");
                }
                return $parser;
            }
        }
        return null;
    }
    
    /**
     * Check if a path is absolute
     */
    private function isAbsolutePath($path) {
        return isset($path[0]) && $path[0] === '/';
    }
    
    /**
     * Parse a book and extract content for search indexing
     * @param int $bookId The book ID to parse
     * @return array Result array with status and message
     */
    public function parseBook($bookId) {
        try {
            // Start output buffering to capture any warnings/errors from parsers
            ob_start();
            
        // Get book information
        $book = $this->getBookInfo($bookId);
        if (!$book) {
            ob_end_clean();
            return ['success' => false, 'message' => 'Book not found'];
        }
        
        // Check if file exists - convert relative path to absolute path
        $filePath = $book['file_path'];
        
        // If path is relative, make it absolute by prepending the project root
        if (!$this->isAbsolutePath($filePath)) {
            $fullPath = __DIR__ . '/../' . $filePath;
        } else {
            $fullPath = $filePath;
        }
        
        if (!file_exists($fullPath)) {
            ob_end_clean();
            return ['success' => false, 'message' => 'Book file not found: ' . $fullPath];
        }            // Update parsing status
            $this->updateParsingStatus($bookId, 'processing');
            
            // Get appropriate parser
            $parser = $this->getParser($book['format'], $bookId);
            if (!$parser) {
                $this->updateParsingStatus($bookId, 'failed', 'Unsupported format: ' . $book['format']);
                ob_end_clean();
                return ['success' => false, 'message' => 'Unsupported format: ' . $book['format']];
            }
            
            // Parse the book
            $result = $parser->parse($fullPath, $book);
            
            // Clean any captured output
            $capturedOutput = ob_get_clean();
            if (!empty($capturedOutput)) {
                flog(LEVEL_ERROR, "Captured parser output: " . $capturedOutput);
            }
            
            if ($result['success']) {
                // Store content in database (pass page_ranges for Feature 054)
                $this->storeBookContent($bookId, $result['chapters'], $result['page_ranges'] ?? null);
                
                // Update book with folder path if available
                if (!empty($result['html_content_path'])) {
                    // HTML content path is now stored per chapter in book_content table
                    // No need to update books table
                }
                
                // Store table of contents if available
                if (!empty($result['table_of_contents'])) {
                    $this->updateTableOfContents($bookId, $result['table_of_contents']);
                }
                
                // Update book metadata if available
                if (!empty($result['metadata'])) {
                    $this->updateBookMetadata($bookId, $result['metadata']);
                }
                
                // Save cover image if available
                if (!empty($result['cover_image'])) {
                    $this->saveCoverImage($bookId, $result['cover_image']);
                }
                
                // Update parsing status with stats
                $this->updateParsingStatus($bookId, 'completed', null, $result['stats']);
                
                // Queue book for embedding generation (asynchronous)
                $this->generateEmbeddings($bookId);
                
                // Check for duplicates after metadata is updated
                $duplicateBookId = $this->checkForDuplicates($bookId);
                if ($duplicateBookId) {
                    flog(LEVEL_ERROR, "Duplicate detected and removed: Book ID $duplicateBookId");
                    return [
                        'success' => true, 
                        'message' => 'Book parsed successfully with ' . $parser->getName() . '. Duplicate removed.',
                        'stats' => $result['stats'],
                        'metadata' => $result['metadata'] ?? [],
                        'duplicate_removed' => true,
                        'duplicate_id' => $duplicateBookId
                    ];
                }
                
                return [
                    'success' => true, 
                    'message' => 'Book parsed successfully with ' . $parser->getName(),
                    'stats' => $result['stats'],
                    'metadata' => $result['metadata'] ?? []
                ];
            } else {
                $this->updateParsingStatus($bookId, 'failed', $result['message']);
                return $result;
            }
            
        } catch (Exception $e) {
            // Clean any captured output
            if (ob_get_level() > 0) {
                ob_end_clean();
            }
            
            $this->updateParsingStatus($bookId, 'failed', $e->getMessage());
            return ['success' => false, 'message' => 'Error parsing book: ' . $e->getMessage()];
        }
    }
    
    /**
     * Store book content in database
     * @param int $bookId Book ID
     * @param array $chapters Array of chapter data
     * @param array|null $bookPageRanges Book-level page ranges (Feature 054)
     */
    private function storeBookContent($bookId, $chapters, $bookPageRanges = null) {
        // Begin transaction for content storage (delete old + insert full + chapters + metadata)
        $this->db->beginTransaction();
        
        try {
            // Clear existing content
            $stmt = $this->db->prepare("DELETE FROM book_content WHERE book_id = ?");
            $stmt->execute([$bookId]);
            $deletedRows = $stmt->rowCount();
            flog(LEVEL_DEBUG, "Deleted $deletedRows existing book_content rows for book $bookId", 'parsing');
            
            // Skip storing full content - redundant for EPUBs as user specified
            // Individual chapters with clean text are stored below
            
            // Store chapters
            foreach ($chapters as $chapter) {
                $cleanChapterContent = mb_convert_encoding($chapter['content'], 'UTF-8', 'UTF-8');
                $cleanChapterContent = mb_scrub($cleanChapterContent, 'UTF-8');

                $chapterTitle = $chapter['chapter_title'] ?? null;
                $htmlContentPath = $chapter['html_file_path'] ?? null;

                // Get page_ranges for this chapter (Feature 054: Page-Based Annotation Matching)
                // SIMPLIFIED: Just store array of page numbers present in this chapter
                $pageRangesJson = null;

                if (!empty($bookPageRanges) && isset($bookPageRanges['pages_by_chapter'])) {
                    $chapterNumber = $chapter['chapter_number'];

                    if (isset($bookPageRanges['pages_by_chapter'][$chapterNumber])) {
                        $chapterPages = $bookPageRanges['pages_by_chapter'][$chapterNumber];

                        $pageRangesJson = json_encode($chapterPages, JSON_UNESCAPED_UNICODE);

                        flog(LEVEL_DEBUG, sprintf(
                            "Chapter %d: Storing %d pages [%d-%d]",
                            $chapterNumber,
                            count($chapterPages),
                            $chapterPages[0] ?? 0,
                            $chapterPages[count($chapterPages) - 1] ?? 0
                        ), 'parsing');
                    }
                }

                // Detect if content is HTML and save to file if needed
                $isHtml = $this->isHtmlContent($cleanChapterContent);
                flog(LEVEL_INFO, "Chapter {$chapter['chapter_number']} HTML detection: " . ($isHtml ? 'true' : 'false') . " (content length: " . strlen($cleanChapterContent) . ")");

                if ($isHtml && !$htmlContentPath) {
                    // Save HTML content to file
                    $bookDir = BOOKS_BASE_DIR . "/parsed_content/book_{$bookId}";
                    if (!is_dir($bookDir)) {
                        mkdir($bookDir, 0777, true);
                        chmod($bookDir, 0777);
                    }

                    $htmlFileName = "chapter_{$chapter['chapter_number']}.html";
                    $htmlFilePath = $bookDir . "/" . $htmlFileName;

                    file_put_contents($htmlFilePath, $cleanChapterContent);
                    chmod($htmlFilePath, 0666);

                    $htmlContentPath = "parsed_content/book_{$bookId}/" . $htmlFileName;

                    flog(LEVEL_INFO, "Saved HTML content for book {$bookId}, chapter {$chapter['chapter_number']} to: {$htmlContentPath}");
                } else {
                    flog(LEVEL_INFO, "Not saving HTML file for chapter {$chapter['chapter_number']}: isHtml={$isHtml}, existingPath=" . ($htmlContentPath ?: 'null'));
                }

                // Strip HTML from content for database storage (keep raw text only)
                $textOnlyContent = $this->stripHtmlForDatabase($cleanChapterContent);

                $stmt = $this->db->prepare("
                    INSERT INTO book_content (book_id, content_type, chapter_number, chapter_title, content_text, html_content_path, word_count, page_ranges)
                    VALUES (?, 'chapter', ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $bookId,
                    $chapter['chapter_number'],
                    $chapterTitle,
                    $textOnlyContent,
                    $htmlContentPath,
                    $this->countWords($textOnlyContent),
                    $pageRangesJson
                ]);
            }
            
            // Store metadata for search
            $bookInfo = $this->getBookInfo($bookId);
            if ($bookInfo) {
                $metadataContent = $bookInfo['title'] . ' ' . $bookInfo['author'];
                if (!empty($bookInfo['description'])) {
                    $metadataContent .= ' ' . $bookInfo['description'];
                }
                
                $stmt = $this->db->prepare("
                    INSERT INTO book_content (book_id, content_type, content_text, word_count)
                    VALUES (?, 'metadata', ?, ?)
                ");
                $stmt->execute([
                    $bookId,
                    $metadataContent,
                    $this->countWords($metadataContent)
                ]);
            }
            
            // Commit transaction
            $this->db->commit();
            flog(LEVEL_DEBUG, "Book content stored successfully for book $bookId", 'parsing');
            
        } catch (Exception $e) {
            // Rollback transaction on error
            $this->db->rollback();
            flog(LEVEL_ERROR, "Failed to store book content for book $bookId: " . $e->getMessage(), 'parsing');
            throw new Exception("Database error storing content: " . $e->getMessage());
        }
    }
    
    /**
     * Get book information from database
     */
    private function getBookInfo($bookId) {
        try {
            $stmt = $this->db->prepare("SELECT * FROM books WHERE id = ?");
            $stmt->execute([$bookId]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Exception) {
            return false;
        }
    }
    
    /**
     * Update parsing status
     */
    private function updateParsingStatus($bookId, $status, $errorMessage = null, $stats = null) {
        try {
            $stmt = $this->db->prepare("
                INSERT INTO book_parsing_status (book_id, parsing_status, error_message, total_pages, total_words, total_chapters, parsing_method, started_at, completed_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                parsing_status = VALUES(parsing_status),
                error_message = VALUES(error_message),
                total_pages = VALUES(total_pages),
                total_words = VALUES(total_words),
                total_chapters = VALUES(total_chapters),
                parsing_method = VALUES(parsing_method),
                completed_at = VALUES(completed_at),
                updated_at = CURRENT_TIMESTAMP
            ");
            
            $now = ($status === 'processing') ? date('Y-m-d H:i:s') : null;
            $completedAt = ($status === 'completed') ? date('Y-m-d H:i:s') : null;
            
            $stmt->execute([
                $bookId,
                $status,
                $errorMessage,
                $stats['total_pages'] ?? null,
                $stats['total_words'] ?? null,
                $stats['total_chapters'] ?? null,
                $stats['parsing_method'] ?? null,
                $now,
                $completedAt
            ]);
            
        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Error updating parsing status: " . $e->getMessage());
        }
    }
    
    /**
     * Check if book has been parsed
     */
    public function isBookParsed($bookId) {
        try {
            $stmt = $this->db->prepare("SELECT parsing_status FROM book_parsing_status WHERE book_id = ?");
            $stmt->execute([$bookId]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            return $result && $result['parsing_status'] === 'completed';
        } catch (Exception) {
            return false;
        }
    }
    
    /**
     * Get parsing status
     */
    public function getParsingStatus($bookId) {
        try {
            $stmt = $this->db->prepare("SELECT * FROM book_parsing_status WHERE book_id = ?");
            $stmt->execute([$bookId]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Exception) {
            return false;
        }
    }
    
    /**
     * Search book content
     */
    public function searchContent($query, $userId = null, $bookIds = null) {
        try {
            $searchStart = microtime(true);
            
            // Build search query with relevance filtering - return distinct books with highest relevance
            $sql = "
                SELECT bc.book_id, b.title, b.author, b.format,
                       MAX(MATCH(bc.content_text) AGAINST(? IN BOOLEAN MODE)) as content_relevance,
                       CASE WHEN b.title LIKE ? THEN 100 ELSE 0 END as title_bonus,
                       MAX(CASE WHEN bc.content_text LIKE ? THEN 50 ELSE 0 END) as exact_phrase_bonus,
                       COUNT(*) as match_count
                FROM book_content bc
                JOIN books b ON bc.book_id = b.id
                LEFT JOIN user_book_access uba ON b.id = uba.book_id
                WHERE MATCH(bc.content_text) AGAINST(? IN BOOLEAN MODE) > 1.0
            ";
            
            // Add parameters for the new fields
            $params = [$query, '%' . $query . '%', '%' . $query . '%', $query];
            
            // Add book restrictions if specified
            if ($bookIds && is_array($bookIds)) {
                $placeholders = str_repeat('?,', count($bookIds) - 1) . '?';
                $sql .= " AND bc.book_id IN ($placeholders)";
                $params = array_merge($params, $bookIds);
            }
            
            // Add user access restrictions if specified
            if ($userId) {
                $sql .= " AND (
                    (b.book_type = 'public_domain') OR 
                    (uba.user_id = ? AND uba.access_type IN ('owner', 'purchased')) OR
                    (b.uploaded_by = ?)
                )";
                $params[] = $userId;
                $params[] = $userId;
            }
            
            $sql .= " GROUP BY bc.book_id ORDER BY (content_relevance + title_bonus + exact_phrase_bonus) DESC LIMIT 50";
            
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $searchTime = (microtime(true) - $searchStart) * 1000;
            
            // Log search
            if ($userId) {
                $this->logSearch($userId, $query, 'content', count($results), $searchTime);
            }
            
            return [
                'success' => true,
                'results' => $results,
                'count' => count($results),
                'search_time_ms' => round($searchTime, 2)
            ];
            
        } catch (Exception $e) {
            return ['success' => false, 'message' => 'Search error: ' . $e->getMessage()];
        }
    }
    
    /**
     * Log search query
     */
    private function logSearch($userId, $query, $type, $resultCount, $searchTime) {
        try {
            $stmt = $this->db->prepare("
                INSERT INTO search_history (user_id, search_query, search_type, results_count, search_time_ms, ip_address)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$userId, $query, $type, $resultCount, $searchTime, $_SERVER['REMOTE_ADDR'] ?? null]);
        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Error logging search: " . $e->getMessage());
        }
    }
    
    /**
     * Get available parsers info
     */
    /**
     * Update book metadata in the books table
     */
    private function updateBookMetadata($bookId, $metadata) {
        try {
            $updates = [];
            $params = [];
            
            // Map metadata fields to database columns
            $title = null;
            if (!empty($metadata['title'])) {
                $title = is_array($metadata['title']) ? (string)($metadata['title'][0] ?? '') : $metadata['title'];
            } else {
                // If no title in metadata, try to extract from filename
                $bookInfo = $this->getBookInfo($bookId);
                if ($bookInfo && !empty($bookInfo['file_path'])) {
                    $title = $this->extractTitleFromFilename($bookInfo['file_path']);
                }
            }
            
            if ($title) {
                $updates[] = "title = ?";
                $params[] = $title;
            }
            
            // Handle both 'author' and 'creator' fields from EPUB metadata
            $author = null;
            if (!empty($metadata['author'])) {
                $author = is_array($metadata['author']) ? (string)($metadata['author'][0] ?? '') : $metadata['author'];
            } elseif (!empty($metadata['creator'])) {
                $author = is_array($metadata['creator']) ? (string)($metadata['creator'][0] ?? '') : $metadata['creator'];
            }
            
            if ($author) {
                $updates[] = "author = ?";
                $params[] = $author;
            }
            
            if (!empty($metadata['identifier'])) {
                // Try to extract ISBN from identifier with multiple patterns
                $identifier = is_array($metadata['identifier']) ? (string)($metadata['identifier'][0] ?? '') : $metadata['identifier'];
                $isbn = $this->extractISBNFromIdentifier($identifier);
                if (!empty($isbn)) {
                    $updates[] = "isbn = ?";
                    $params[] = $isbn;
                }
            }
            
            if (!empty($metadata['description'])) {
                $description = is_array($metadata['description']) ? (string)($metadata['description'][0] ?? '') : $metadata['description'];
                $updates[] = "description = ?";
                $params[] = $description;
            }
            
            if (!empty($metadata['subject']) || !empty($metadata['genre'])) {
                // Try to match genre
                $subjectData = $metadata['subject'] ?? $metadata['genre'] ?? '';
                $subject = is_array($subjectData) ? (string)($subjectData[0] ?? '') : $subjectData;
                $genreId = $this->findOrCreateGenre($subject);
                if ($genreId) {
                    $updates[] = "genre_id = ?";
                    $params[] = $genreId;
                }
            }
            
            // Set category based on content analysis
            if (!empty($metadata['title'])) {
                // Handle case where title is an array (e.g., from EPUB metadata)
                $titleData = $metadata['title'];
                if (is_array($titleData)) {
                    $title = strtolower(is_array($titleData) ? (string)($titleData[0] ?? '') : $titleData);
                } else {
                    $title = strtolower($titleData);
                }
                if (strpos($title, 'article') !== false || strpos($title, 'paper') !== false) {
                    $updates[] = "category = ?";
                    $params[] = 'article';
                } elseif (!empty($metadata['format']) && $metadata['format'] === 'pdf') {
                    $updates[] = "category = ?";
                    $params[] = 'pdf';
                } else {
                    $updates[] = "category = ?";
                    $params[] = 'book';
                }
            }
            
            if (!empty($updates)) {
                $params[] = $bookId;
                $sql = "UPDATE books SET " . implode(', ', $updates) . " WHERE id = ?";
                $stmt = $this->db->prepare($sql);
                $stmt->execute($params);
                
                // Metadata updated successfully
            }
            
        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Error updating book metadata: " . $e->getMessage());
        }
    }
    
    /**
     * Find or create a genre based on subject/genre text
     */
    private function findOrCreateGenre($subject) {
        try {
            if (empty($subject)) {
                return null;
            }
            
            // Ensure subject is a string (convert array to string if needed)
            if (is_array($subject)) {
                $subject = implode(', ', $subject);
            }
            $subject = (string)$subject;
            
            // First try to find existing genre
            $stmt = $this->db->prepare("SELECT id FROM genres WHERE name LIKE ? LIMIT 1");
            $stmt->execute(['%' . $subject . '%']);
            $result = $stmt->fetch();
            
            if ($result) {
                return $result['id'];
            }
            
            // Try common genre mappings
            $genreMap = [
                'fiction' => 'Fiction',
                'science fiction' => 'Science Fiction',
                'romance' => 'Romance',
                'mystery' => 'Mystery',
                'thriller' => 'Thriller',
                'fantasy' => 'Fantasy',
                'biography' => 'Biography',
                'history' => 'History',
                'philosophy' => 'Philosophy',
                'technology' => 'Technology',
                'programming' => 'Programming',
                'literature' => 'Literature',
                'classic' => 'Classic Literature'
            ];
            
            $lowerSubject = strtolower($subject);
            foreach ($genreMap as $key => $genre) {
                if (strpos($lowerSubject, $key) !== false) {
                    // Check if this genre exists
                    $stmt = $this->db->prepare("SELECT id FROM genres WHERE name = ? LIMIT 1");
                    $stmt->execute([$genre]);
                    $result = $stmt->fetch();
                    
                    if ($result) {
                        return $result['id'];
                    }
                    
                    // Create new genre
                    $stmt = $this->db->prepare("INSERT INTO genres (name, description) VALUES (?, ?)");
                    $stmt->execute([$genre, "Auto-created from book metadata"]);
                    return $this->db->lastInsertId();
                }
            }
            
            return null;
            
        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Error finding/creating genre: " . $e->getMessage());
            return null;
        }
    }
    
    /**
     * Save cover image path to database
     */
    private function saveCoverImage($bookId, $coverImagePath) {
        try {
            if (empty($coverImagePath)) {
                return false;
            }
            
            // Cover image path is provided as a string
            if (is_string($coverImagePath)) {
                // Update database with cover image path
                $stmt = $this->db->prepare("UPDATE books SET cover_image = ? WHERE id = ?");
                $stmt->execute([$coverImagePath, $bookId]);
                return true;
            }
            
            // Handle legacy array format for backwards compatibility
            if (is_array($coverImagePath) && isset($coverImagePath['path'])) {
                $stmt = $this->db->prepare("UPDATE books SET cover_image = ? WHERE id = ?");
                $stmt->execute([$coverImagePath['path'], $bookId]);
                return true;
            }
            
        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Error saving cover image path: " . $e->getMessage());
        }
        
        return false;
    }
    
    
    /**
     * Check for duplicate books based on metadata and content
     * Returns the ID of the duplicate book that was removed, or null if no duplicates
     * Only checks for duplicates uploaded by the same user
     */
    private function checkForDuplicates($bookId) {
        try {
            // Get current book info
            $currentBook = $this->getBookInfo($bookId);
            if (!$currentBook) {
                flog(LEVEL_ERROR, "checkForDuplicates: Could not get book info for ID $bookId");
                return null;
            }

            flog(LEVEL_ERROR, "checkForDuplicates: Checking book ID $bookId ('{$currentBook['title']}' by '{$currentBook['author']}')");

            // Find books with identical metadata uploaded by the same user
            // Only consider books where user still has active (non-deleted) access
            // This allows re-importing books that were previously soft-deleted
            $stmt = $this->db->prepare("
                SELECT b.id, b.file_path, b.upload_date
                FROM books b
                JOIN user_book_access uba ON b.id = uba.book_id
                WHERE b.id != ?
                AND LOWER(TRIM(b.title)) = LOWER(TRIM(?))
                AND LOWER(TRIM(b.author)) = LOWER(TRIM(?))
                AND b.format = ?
                AND b.uploaded_by = ?
                AND uba.user_id = ?
                AND uba.deleted_at IS NULL
                ORDER BY b.upload_date ASC
            ");
            $stmt->execute([
                $bookId,
                $currentBook['title'] ?? '',
                $currentBook['author'] ?? '',
                $currentBook['format'] ?? '',
                $currentBook['uploaded_by'] ?? null,
                $currentBook['uploaded_by'] ?? null
            ]);
            $potentialDuplicates = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            flog(LEVEL_ERROR, "checkForDuplicates: Found " . count($potentialDuplicates) . " potential duplicates");
            
            if (empty($potentialDuplicates)) {
                return null;
            }
            
            // Get current book content for comparison
            $currentContent = $this->getBookContent($bookId);
            if (!$currentContent) {
                return null;
            }
            
            // Compare content with each potential duplicate
            foreach ($potentialDuplicates as $duplicate) {
                flog(LEVEL_ERROR, "checkForDuplicates: Comparing with duplicate ID {$duplicate['id']}");
                $duplicateContent = $this->getBookContent($duplicate['id']);
                if ($duplicateContent && $this->compareContent($currentContent, $duplicateContent)) {
                    // Found a true duplicate - remove the newer one (keep the older one)
                    $olderBook = (strtotime($currentBook['upload_date']) > strtotime($duplicate['upload_date'])) ? $duplicate : $currentBook;
                    $newerBook = (strtotime($currentBook['upload_date']) > strtotime($duplicate['upload_date'])) ? $currentBook : $duplicate;
                    
                    flog(LEVEL_ERROR, "checkForDuplicates: Content match found! Removing newer book ID {$newerBook['id']}, keeping older book ID {$olderBook['id']}");
                    
                    // Remove the newer book
                    $this->removeBook($newerBook['id']);
                    
                    return $newerBook['id'];
                } else {
                    flog(LEVEL_ERROR, "checkForDuplicates: Content does not match for duplicate ID {$duplicate['id']}");
                }
            }
            
            return null;
            
        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Error checking for duplicates: " . $e->getMessage());
            return null;
        }
    }
    
    /**
     * Get book content for comparison
     * Returns concatenated chapter content for books that don't have full text stored
     */
    private function getBookContent($bookId) {
        try {
            // First try to get full text content (for older books)
            $stmt = $this->db->prepare("
                SELECT content_text
                FROM book_content
                WHERE book_id = ? AND content_type = 'text'
                LIMIT 1
            ");
            $stmt->execute([$bookId]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($result) {
                return $result['content_text'];
            }

            // If no full text, concatenate all chapter content
            $stmt = $this->db->prepare("
                SELECT content_text
                FROM book_content
                WHERE book_id = ? AND content_type = 'chapter'
                ORDER BY chapter_number
            ");
            $stmt->execute([$bookId]);
            $chapters = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (empty($chapters)) {
                return null;
            }

            // Concatenate all chapter content for comparison
            $fullContent = '';
            foreach ($chapters as $chapter) {
                $fullContent .= $chapter['content_text'] . ' ';
            }

            return trim($fullContent);

        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Error getting book content: " . $e->getMessage());
            return null;
        }
    }
    
    /**
     * Compare two book contents to determine if they are identical
     */
    private function compareContent($content1, $content2) {
        // For large content, use faster hash-based comparison
        if (strlen($content1) > 100000 || strlen($content2) > 100000) {
            // Use MD5 hash for exact match (much faster)
            return md5($content1) === md5($content2);
        }
        
        // For smaller content, use the original similarity comparison
        $normalized1 = $this->normalizeContent($content1);
        $normalized2 = $this->normalizeContent($content2);
        
        // Calculate similarity
        $similarity = 0;
        similar_text($normalized1, $normalized2, $similarity);
        
        // Consider books identical if similarity is above 95%
        return $similarity > 95.0;
    }
    
    /**
     * Normalize content for comparison
     */
    private function normalizeContent($content) {
        // Remove extra whitespace, normalize line endings
        $normalized = preg_replace('/\s+/', ' ', trim($content));
        $normalized = str_replace(["\r\n", "\r", "\n"], ' ', $normalized);
        
        // Convert to lowercase for case-insensitive comparison
        $normalized = strtolower($normalized);
        
        // Remove common formatting artifacts
        $normalized = preg_replace('/[^\w\s]/', '', $normalized);
        
        return $normalized;
    }
    
    /**
     * Remove a book and all associated data
     */
    private function removeBook($bookId) {
        try {
            // Begin transaction
            $this->db->beginTransaction();
            
            // Get book info before deletion
            $bookInfo = $this->getBookInfo($bookId);
            
            // Remove book content
            $stmt = $this->db->prepare("DELETE FROM book_content WHERE book_id = ?");
            $stmt->execute([$bookId]);
            
            // Remove parsing status
            $stmt = $this->db->prepare("DELETE FROM book_parsing_status WHERE book_id = ?");
            $stmt->execute([$bookId]);
            
            // Remove user access
            $stmt = $this->db->prepare("DELETE FROM user_book_access WHERE book_id = ?");
            $stmt->execute([$bookId]);
            
            // Remove book tags
            $stmt = $this->db->prepare("DELETE FROM book_tags WHERE book_id = ?");
            $stmt->execute([$bookId]);
            
            // Remove user reading progress
            $stmt = $this->db->prepare("DELETE FROM user_reading_progress WHERE book_id = ?");
            $stmt->execute([$bookId]);

            // Remove user chapter progress (Feature 039 - Reading Progress Rings)
            $stmt = $this->db->prepare("DELETE FROM user_chapter_progress WHERE book_id = ?");
            $stmt->execute([$bookId]);

            // Remove user notes and highlights
            $stmt = $this->db->prepare("DELETE FROM user_notes WHERE book_id = ?");
            $stmt->execute([$bookId]);

            $stmt = $this->db->prepare("DELETE FROM highlights WHERE book_id = ?");
            $stmt->execute([$bookId]);

            // Remove the book record
            $stmt = $this->db->prepare("DELETE FROM books WHERE id = ?");
            $stmt->execute([$bookId]);
            
            // Delete the physical file if it exists
            if ($bookInfo && !empty($bookInfo['file_path'])) {
                $filePath = $bookInfo['file_path'];
                if (file_exists($filePath)) {
                    unlink($filePath);
                }
            }
            
            // Delete cover image if it exists
            if ($bookInfo && !empty($bookInfo['cover_image'])) {
                $coverPath = $bookInfo['cover_image'];
                if (file_exists($coverPath)) {
                    unlink($coverPath);
                }
            }
            
            // Commit transaction
            $this->db->commit();
            
        } catch (Exception $e) {
            // Rollback transaction on error
            $this->db->rollback();
            flog(LEVEL_ERROR, "Error removing book: " . $e->getMessage());
            throw $e;
        }
    }
    
    /**
     * Update table of contents in database
     */
    private function updateTableOfContents($bookId, $tableOfContents) {
        try {
            $tocJson = json_encode($tableOfContents, JSON_UNESCAPED_UNICODE);
            $stmt = $this->db->prepare("UPDATE books SET table_of_contents = ? WHERE id = ?");
            $stmt->execute([$tocJson, $bookId]);
        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Error updating table of contents: " . $e->getMessage());
        }
    }
    
    /**
     * Extract ISBN from identifier string
     */
    private function extractISBNFromIdentifier($identifier) {
        if (empty($identifier)) {
            return null;
        }
        
        // Pattern 1: isbn:xxx format
        if (preg_match('/isbn:?\s*([0-9-xX]{10,17})/i', $identifier, $matches)) {
            return $this->cleanISBN($matches[1]);
        }
        
        // Pattern 2: Direct ISBN number
        if (preg_match('/^[0-9-xX]{10,17}$/', $identifier)) {
            return $this->cleanISBN($identifier);
        }
        
        // Pattern 3: ISBN embedded in text
        if (preg_match('/(?:isbn[\s:-]*)?([0-9-xX]{10,17})/i', $identifier, $matches)) {
            return $this->cleanISBN($matches[1]);
        }
        
        // Pattern 4: URN format (urn:isbn:xxx)
        if (preg_match('/urn:isbn:([0-9-xX]{10,17})/i', $identifier, $matches)) {
            return $this->cleanISBN($matches[1]);
        }
        
        return null;
    }
    
    /**
     * Clean and validate ISBN
     */
    private function cleanISBN($isbn) {
        // Remove spaces and normalize
        $isbn = preg_replace('/[^0-9xX-]/', '', $isbn);
        
        // Basic length validation
        $digitsOnly = preg_replace('/[^0-9xX]/', '', $isbn);
        if (strlen($digitsOnly) !== 10 && strlen($digitsOnly) !== 13) {
            return null;
        }
        
        return $isbn;
    }
    
    /**
     * Extract title from filename when metadata is missing
     */
    private function extractTitleFromFilename(string $filePath): ?string
    {
        $filename = basename($filePath, '.epub');
        
        // Remove upload prefix patterns
        $patterns = [
            '/^upload_\\d+_\\d+_[a-f0-9]+_/',  // upload_1_20250728152651_fb03186c_
            '/^gutenberg_\\d+_\\d+_[a-f0-9]+_/', // gutenberg patterns
            '/\\.(epub|pdf|txt|mobi|azw3)$/',   // file extensions
        ];
        
        foreach ($patterns as $pattern) {
            $filename = preg_replace($pattern, '', $filename);
        }
        
        // Replace underscores with spaces
        $filename = str_replace('_', ' ', $filename);
        
        // Clean up extra spaces
        $filename = preg_replace('/\\s+/', ' ', trim($filename));
        
        // Capitalize words
        $filename = ucwords(strtolower($filename));
        
        // Return null if the result is too short or generic
        if (strlen($filename) < 3 || preg_match('/^(book|ebook|document|file)$/i', $filename)) {
            return null;
        }
        
        return $filename;
    }
    
    /**
     * Check if content contains HTML tags
     */
    private function isHtmlContent(string $content): bool {
        // Check for common HTML patterns that indicate this is HTML content
        $htmlPatterns = [
            '/<p[^>]*>/',           // <p> tags with or without attributes
            '/<div[^>]*>/',         // <div> tags with or without attributes  
            '/<img[^>]*>/',         // <img> tags with or without attributes
            '/<a[^>]*>/',           // <a> tags with or without attributes
            '/<h[1-6][^>]*>/',      // heading tags
            '/<br\s*\/?>/',         // <br> or <br/> tags
            '/<span[^>]*>/',        // <span> tags
            '/<strong[^>]*>/',      // <strong> tags
            '/<em[^>]*>/',          // <em> tags
            '/<ul[^>]*>/',          // <ul> tags
            '/<ol[^>]*>/',          // <ol> tags
            '/<li[^>]*>/'           // <li> tags
        ];
        
        foreach ($htmlPatterns as $pattern) {
            if (preg_match($pattern, $content)) {
                return true;
            }
        }
        
        return false;
    }
    
    // ========================================
    // VECTOR DATABASE / EMBEDDING METHODS
    // Feature 025: Vector Database Book Parser
    // ========================================
    
    /**
     * Generate embeddings for all chapters of a book using Chat Microservice
     * Queues the job for asynchronous processing with retry support
     *
     * @param int $bookId Book ID to generate embeddings for
     * @return bool Success status
     */
    public function generateEmbeddings(int $bookId): bool
    {
        try {
            // Check if book is parsed first
            if (!$this->isBookParsed($bookId)) {
                throw new Exception("Book must be parsed before generating embeddings");
            }

            // Queue the embedding generation job for asynchronous processing
            require_once __DIR__ . '/queue/BackgroundJobQueue.php';
            $queue = new BackgroundJobQueue();

            $jobId = $queue->queueBookEmbeddingJob($bookId);
            if ($jobId) {
                flog(LEVEL_INFO, "Embedding generation queued for book $bookId with job ID: " . (is_array($jobId) ? json_encode($jobId) : $jobId));
                return true;
            } else {
                throw new Exception("Failed to queue embedding generation for book $bookId");
            }

        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Error generating embeddings for book $bookId: " . $e->getMessage());
            return false;
        }
    }
    
    
    /**
     * Send parsed book data to AI Service for embedding generation
     * Uses direct HTTP POST to DSPY_SERVICE_URL /embeddings/book-chunks
     *
     * @param int $bookId Book ID to send
     * @param array $chapters Chapter data from parser
     */
    public function sendBookToMicroservice(int $bookId, array $chapters, array $tocItems = []): void
    {
        try {
            // Get book information
            $book = $this->getBookInfo($bookId);
            if (!$book) {
                throw new Exception("Book not found: $bookId");
            }

            // Prepare chapters array for AI service
            $apiChapters = [];
            foreach ($chapters as $chapter) {
                $apiChapters[] = [
                    'chapter_number' => (int)$chapter['chapter_number'],
                    'title' => $chapter['chapter_title'] ?? 'Chapter ' . $chapter['chapter_number'],
                    'content' => $chapter['content']
                ];
            }

            $payload = [
                'book_id' => (int)$bookId,
                'chapters' => $apiChapters,
                'chunk_size' => 512,
                'overlap' => 50
            ];

            flog(LEVEL_INFO, "Sending book $bookId to AI service for embedding - " . count($apiChapters) . " chapters", 'api');

            $url = rtrim(DSPY_SERVICE_URL, '/') . '/embeddings/book-chunks';
            $jsonPayload = json_encode($payload);

            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $jsonPayload,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'Accept: application/json',
                ],
                CURLOPT_TIMEOUT => 300, // 5 minutes for large books
                CURLOPT_CONNECTTIMEOUT => 10,
            ]);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);
            curl_close($ch);

            if ($curlError) {
                throw new Exception("Curl error sending book $bookId to AI service: $curlError");
            }

            if ($httpCode >= 400) {
                $responseBody = json_decode($response, true);
                $errorMsg = $responseBody['detail'] ?? $response;
                throw new Exception("AI service returned HTTP $httpCode for book $bookId: $errorMsg");
            }

            flog(LEVEL_INFO, "Book $bookId successfully sent to AI service for embedding generation", 'api');

        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Failed to send book $bookId to AI service: " . $e->getMessage(), 'api');
            throw $e;
        }
    }


    /**
     * Strip HTML tags and extract clean text for database storage
     * Memory-efficient version that uses simple strip_tags and basic cleanup
     * 
     * @param string $htmlContent HTML content to clean
     * @return string Clean text content
     */
    private function stripHtmlForDatabase(string $htmlContent): string {
        // If content doesn't contain HTML, return as-is
        if (!$this->isHtmlContent($htmlContent)) {
            return $htmlContent;
        }
        
        // Use PHP's built-in strip_tags which is memory efficient
        $text = strip_tags($htmlContent);
        
        // Convert HTML entities to characters
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        
        // Simple cleanup - replace multiple whitespace with single space
        $text = preg_replace('/\s+/', ' ', $text);
        $text = trim($text);
        
        return $text;
    }
    
    /**
     * Unicode-aware word counting function
     * Fixes issue with str_word_count not supporting Cyrillic and other Unicode scripts
     */
    private function countWords(string $text): int {
        // Remove extra whitespace and trim
        $text = preg_replace('/\s+/', ' ', trim($text));

        // Handle empty text
        if (empty($text)) {
            return 0;
        }

        // Use Unicode-aware word boundary splitting
        // This supports all Unicode scripts including Cyrillic, Arabic, Chinese, etc.
        $words = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY);

        return count($words);
    }

}
?>