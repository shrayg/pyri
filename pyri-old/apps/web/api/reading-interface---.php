<?php
require_once __DIR__ . '/../config/config.inc.php';
require_once __DIR__ . '/shared/db.inc.php';
require_once __DIR__ . '/shared/event_logger.php';

require_once __DIR__ . '/../vendor/autoload.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

try {
    // Get authenticated user ID - requires valid authentication
    require_once __DIR__ . '/shared/jwt-auth.inc.php';
    $userId = JWTAuth::requireAuth();
    
    $method = $_SERVER['REQUEST_METHOD'];
    $action = $_GET['action'] ?? '';

    // Actions that don't require book_id upfront (they validate access differently)
    $noBookIdActions = ['update_objective', 'delete_objective'];

    // Try to get book_id from multiple sources: GET, POST, or JSON input
    $bookId = $_GET['book_id'] ?? ($_POST['book_id'] ?? '');
    if (empty($bookId)) {
        $input = json_decode(file_get_contents('php://input'), true);
        $bookId = $input['book_id'] ?? '';
    }

    // Validate book ID (skip for actions that don't need it)
    if (empty($bookId) && !in_array($action, $noBookIdActions)) {
        throw new Exception('Book ID is required');
    }

    // Check if user has access to this book (skip for actions that handle access differently)
    if (!empty($bookId) && !in_array($action, $noBookIdActions)) {
        $accessQuery = "SELECT b.*, uba.access_type
                        FROM books b
                        LEFT JOIN user_book_access uba ON b.id = uba.book_id AND uba.user_id = ? AND uba.deleted_at IS NULL
                        WHERE b.id = ? AND (
                            (b.book_type = 'public_domain') OR
                            (uba.user_id = ? AND uba.access_type IN ('owner', 'purchased'))
                        )
                        LIMIT 1";

        $bookResult = sqlSelect($accessQuery, 'iii', [$userId, $bookId, $userId]);

            if (empty($bookResult)) {
                flog(LEVEL_ERROR, "Book access failed for user $userId, book $bookId", 'READING_INTERFACE');
                throw new Exception('Book not found or access denied');
            }

            $book = $bookResult[0];

            // Get reading progress separately
            $progressQuery = "SELECT * FROM user_reading_progress WHERE user_id = ? AND book_id = ?";
            $progressResult = sqlSelect($progressQuery, 'ii', [$userId, $bookId]);
            $progress = $progressResult[0] ?? null;
    } else {
        // For actions without book_id, set defaults
        $book = null;
        $progress = null;
    }

    switch ($action) {
        case 'get_book_info':
            // Get book information and reading progress
            $response = [
                'id' => $book['id'],
                'title' => $book['title'],
                'author' => $book['author'],
                'format' => $book['format'],
                'cover_image' => $book['cover_image'],
                'total_pages' => $book['total_pages'],
                'progress' => [
                    'current_page' => $progress['current_page'] ?? 0,
                    'progress_percentage' => $progress['progress_percentage'] ?? 0.0,
                    'current_chapter_id' => $progress['current_chapter_id'] ?? 1,
                    'current_chapter_title' => $progress['current_chapter_title'] ?? null,
                    'comprehension_score' => $progress['comprehension_score'] ?? 0.0,
                    'engagement_score' => $progress['engagement_score'] ?? 0.0,
                    'reading_speed_wpm' => $progress['reading_speed_wpm'] ?? 0,
                    'notes_count' => $progress['notes_count'] ?? 0,
                    'highlights_count' => $progress['highlights_count'] ?? 0,
                    'reading_session_count' => $progress['reading_session_count'] ?? 0,
                    'total_reading_time_minutes' => $progress['total_reading_time_minutes'] ?? 0,
                    'reading_theme_settings' => ($progress && isset($progress['reading_theme_settings'])) ? json_decode($progress['reading_theme_settings'], true) : null,
                    'reading_position' => ($progress && isset($progress['reading_position'])) ? json_decode($progress['reading_position'], true) : null,
                    'last_position_update' => $progress['last_position_update'] ?? null
                ]
            ];
            break;

        case 'calculate_scores':
            // Calculate real-time comprehension and engagement scores
            require_once __DIR__ . '/../components/scoring/ComprehensionScoreCalculator.php';
            require_once __DIR__ . '/../components/scoring/EngagementScoreCalculator.php';

            $comprehensionCalc = new ComprehensionScoreCalculator();
            $engagementCalc = new EngagementScoreCalculator();

            $comprehensionScore = $comprehensionCalc->calculate($userId, $bookId);
            $engagementScore = $engagementCalc->calculate($userId, $bookId);

            // Store calculated scores in database for caching
            $pdo = getDbConnection();
            $updateStmt = $pdo->prepare(
                "UPDATE user_reading_progress
                 SET comprehension_score = ?, engagement_score = ?
                 WHERE user_id = ? AND book_id = ?"
            );
            $updateStmt->execute([
                $comprehensionScore / 100,  // Store as 0-1 decimal
                $engagementScore / 100,
                $userId,
                $bookId
            ]);

            $response = [
                'comprehension_score' => round($comprehensionScore, 1),
                'engagement_score' => round($engagementScore, 1),
                'metrics' => [
                    'engagement' => $engagementCalc->getMetrics($userId, $bookId),
                    'comprehension' => [
                        'bloom_distribution' => $comprehensionCalc->getBloomDistribution($userId, $bookId)
                    ]
                ]
            ];

            flog(LEVEL_INFO, "Calculated scores for user {$userId}, book {$bookId}: comprehension={$comprehensionScore}, engagement={$engagementScore}", 'scoring');
            break;

        case 'get_table_of_contents':
            $response = getTableOfContents($bookId, $book['format'], $userId);
            break;
            
        case 'get_anchor_map':
            $response = getAnchorToChapterMap($bookId);
            break;

        case 'get_chapter_content':
            $chapterNumber = $_GET['chapter'] ?? 1;
            $response = getChapterContent($bookId, $chapterNumber, $book['format']);
            break;

        case 'get_chapter_chunk':
            $chapterNumber = $_GET['chapter'] ?? 1;
            $chunkOffset = (int)($_GET['offset'] ?? 0);
            $chunkSize = (int)($_GET['size'] ?? 50000); // 50KB default chunk size
            $response = getChapterChunk($bookId, $chapterNumber, $chunkOffset, $chunkSize);
            break;

        case 'update_progress':
            $input = json_decode(file_get_contents('php://input'), true);
            
            // Extract position data if provided
            $positionData = null;
            if (isset($input['reading_position'])) {
                $positionData = $input['reading_position'];
                unset($input['reading_position']); // Remove from main progress data
            }
            
            $response = updateReadingProgress($userId, $bookId, $input, $positionData);
            break;

        case 'update_reading_position':
            $rawInput = file_get_contents('php://input');
            flog(LEVEL_DEBUG, "RAW INPUT RECEIVED: " . $rawInput, 'pkg');
            $input = json_decode($rawInput, true);
            flog(LEVEL_DEBUG, "PARSED INPUT: " . json_encode($input), 'pkg');
            $response = updateReadingPosition($userId, $bookId, $input);
            break;

        // case 'get_reading_analytics':
        //     $response = getReadingAnalytics($userId, $bookId);
        //     break;

        case 'get_chapter_progress':
            $response = getChapterProgressDetails($userId, $bookId);
            break;

        case 'get_progress_meta':
            $response = getProgressMeta($userId, $bookId);
            break;

        case 'save_theme_settings':
            // Get settings from either POST data or JSON input
            $settings = [];
            if (!empty($_POST)) {
                $settings = [
                    'theme' => $_POST['theme'] ?? '',
                    'fontSize' => $_POST['fontSize'] ?? 18,
                    'lineSpacing' => $_POST['lineSpacing'] ?? 1.6,
                    'lineWidth' => $_POST['lineWidth'] ?? 'wide',
                    'fontFamily' => $_POST['fontFamily'] ?? 'Source Serif Pro, Georgia, serif'
                ];
            } else {
                $input = json_decode(file_get_contents('php://input'), true);
                $settings = $input;
            }
            $response = saveThemeSettings($userId, $bookId, $settings);
            break;

        case 'get_notes':
            $response = getBookNotes($userId, $bookId);
            break;

        case 'save_note':
            $input = json_decode(file_get_contents('php://input'), true);
            $response = saveNote($userId, $bookId, $input);
            break;

        case 'update_note':
            $input = json_decode(file_get_contents('php://input'), true);
            $response = updateNote($userId, $bookId, $input);
            break;

        case 'update_highlight':
            $input = json_decode(file_get_contents('php://input'), true);
            $response = updateHighlight($userId, $bookId, $input);
            break;

        case 'delete_highlight':
            $input = json_decode(file_get_contents('php://input'), true);
            $response = deleteHighlight($userId, $bookId, $input);
            break;

        case 'search_content':
            $query = $_GET['q'] ?? $_POST['q'] ?? '';
            $searchType = $_GET['search_type'] ?? $_POST['search_type'] ?? 'mixed'; // content, notes, mixed
            $response = searchBookContent($userId, $bookId, $query, $searchType);
            break;

        case 'get_epub_source_map':
            $response = getEpubSourceMap($bookId);
            break;

        case 'find_anchor_chapter':
            $anchor = $_GET['anchor'] ?? '';
            if (empty($anchor)) {
                throw new Exception('Anchor parameter is required');
            }
            $response = findAnchorChapter($bookId, $anchor);
            break;

        case 'list_objectives':
            $response = listReadingObjectives($userId, $bookId);
            break;

        case 'generate_objective':
            $input = json_decode(file_get_contents('php://input'), true);
            $message = $input['message'] ?? '';
            $chapterNumber = $input['chapter_number'] ?? null;
            $response = generateReadingObjective($userId, $bookId, $message, $chapterNumber);
            break;

        case 'approve_objective':
            $input = json_decode(file_get_contents('php://input'), true);
            $objectiveText = $input['objective_text'] ?? null; // Optional: if provided, update text before approving
            $response = approveReadingObjective($userId, $bookId, $objectiveText);
            break;

        case 'update_objective':
            $input = json_decode(file_get_contents('php://input'), true);
            $objectiveId = $input['objective_id'] ?? '';
            $objectiveText = $input['objective'] ?? '';
            if (empty($objectiveId)) {
                throw new Exception('Objective ID is required');
            }
            if (empty($objectiveText)) {
                throw new Exception('Objective text is required');
            }
            $response = updateReadingObjective($userId, $objectiveId, $objectiveText);
            break;

        case 'create_objective':
            $input = json_decode(file_get_contents('php://input'), true);
            $objectiveText = $input['objective'] ?? '';
            if (empty($objectiveText)) {
                throw new Exception('Objective text is required');
            }
            $response = createReadingObjective($userId, $bookId, $objectiveText);
            break;

        case 'complete_session':
            $response = completeReadingSession($userId, $bookId);
            break;

        case 'delete_objective':
            $input = json_decode(file_get_contents('php://input'), true);
            $objectiveId = $input['objective_id'] ?? '';
            if (empty($objectiveId)) {
                throw new Exception('Objective ID is required');
            }
            $response = deleteReadingObjective($userId, $objectiveId);
            break;

        case 'get_summary_history':
            $limit = $_GET['limit'] ?? 10;
            $response = getReadingSummaryHistory($userId, $bookId, $limit);
            break;

        case 'serve_pdf':
            // Serve raw PDF binary file for PDF.js viewer
            if ($book['format'] !== 'pdf') {
                throw new Exception('Book is not a PDF');
            }
            if (empty($book['file_path'])) {
                throw new Exception('PDF file path not found');
            }
            $relativePath = preg_replace('#^books/#', '', $book['file_path']);
            $fullPath = BOOKS_BASE_DIR . '/' . $relativePath;
            if (!file_exists($fullPath)) {
                flog(LEVEL_ERROR, "PDF file not found on disk: {$fullPath}", 'READING_INTERFACE');
                throw new Exception('PDF file not found on disk');
            }
            // Override the Content-Type: application/json header set on line 8
            header('Content-Type: application/pdf');
            header('Content-Length: ' . filesize($fullPath));
            header('Content-Disposition: inline; filename="' . basename($book['file_path']) . '"');
            readfile($fullPath);
            exit; // CRITICAL: prevent echo json_encode($response) at end of file

        case 'get_pdf_html':
            $pdo = getDbConnection();
            $stmt = $pdo->prepare("SELECT pdf_text_view_status FROM books WHERE id = ?");
            $stmt->execute([$bookId]);
            $book = $stmt->fetch();

            if (!$book || !in_array($book['pdf_text_view_status'], ['complete', 'processing'])) {
                $response = ['success' => true, 'status' => $book['pdf_text_view_status'] ?? 'not_available'];
                break;
            }

            $stmt = $pdo->prepare("SELECT page_number, content_text, html_content_path, correction_method FROM book_content WHERE book_id = ? AND content_type = 'text' AND html_content_path LIKE '/s3/pdf-html/%' ORDER BY page_number");
            $stmt->execute([$bookId]);
            $pages = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $response = [
                'success' => true,
                'status' => $book['pdf_text_view_status'],
                'pages' => $pages,
                'pages_done' => count($pages),
            ];
            break;

        case 'update_pdf_status':
            $pdo = getDbConnection();
            $input = json_decode(file_get_contents('php://input'), true);
            $status = $input['status'] ?? '';
            $pages = $input['pages'] ?? [];

            if (!in_array($status, ['pending', 'processing', 'complete', 'failed'])) {
                $response = ['success' => false, 'error' => 'Invalid status'];
                break;
            }

            // Only update status column for terminal states (not during incremental page saves)
            if (in_array($status, ['complete', 'failed', 'pending'])) {
                $stmt = $pdo->prepare("UPDATE books SET pdf_text_view_status = ? WHERE id = ?");
                $stmt->execute([$status, $bookId]);
            } elseif ($status === 'processing') {
                // Set to processing only if not already processing or complete
                $stmt = $pdo->prepare("UPDATE books SET pdf_text_view_status = 'processing' WHERE id = ? AND (pdf_text_view_status IS NULL OR pdf_text_view_status NOT IN ('processing', 'complete'))");
                $stmt->execute([$bookId]);
            }

            // Save pages during processing or complete
            if (!empty($pages) && in_array($status, ['processing', 'complete'])) {
                foreach ($pages as $page) {
                    $pageNum = intval($page['page_num'] ?? 0);
                    $markdown = $page['markdown'] ?? '';
                    $html = $page['html'] ?? '';
                    $wordCount = intval($page['word_count'] ?? 0);
                    $htmlPath = "/s3/pdf-html/{$bookId}/page-" . str_pad((string)$pageNum, 3, '0', STR_PAD_LEFT) . ".html";

                    // Save HTML file
                    $fullPath = __DIR__ . '/..' . $htmlPath;
                    $dir = dirname($fullPath);
                    if (!is_dir($dir)) {
                        mkdir($dir, 0755, true);
                    }
                    file_put_contents($fullPath, $html);

                    // Upsert book_content row (with correction tracking)
                    $correctionMethod = $page['correction_method'] ?? null;
                    $stmt = $pdo->prepare("INSERT INTO book_content (book_id, content_type, page_number, content_text, html_content_path, word_count, correction_method) VALUES (?, 'text', ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE content_text = VALUES(content_text), html_content_path = VALUES(html_content_path), word_count = VALUES(word_count), correction_method = VALUES(correction_method)");
                    $stmt->execute([$bookId, $pageNum, $markdown, $htmlPath, $wordCount, $correctionMethod]);
                }
            }

            // Accept and persist table_of_contents if provided
            $toc = $input['table_of_contents'] ?? null;
            if ($toc !== null) {
                $stmt = $pdo->prepare("UPDATE books SET table_of_contents = ? WHERE id = ?");
                $stmt->execute([json_encode($toc, JSON_UNESCAPED_UNICODE), $bookId]);
            }

            $response = ['success' => true];
            break;

        default:
            throw new Exception('Invalid action');
    }

    $json = json_encode(['success' => true, 'data' => $response], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE);
    if ($json === false) {
        // Fallback if encoding still fails
        $json = json_encode(['success' => false, 'message' => 'Response encoding error: ' . json_last_error_msg()]);
    }
    echo $json;

} catch (Exception $e) {
    http_response_code(400);
    $errorMessage = mb_convert_encoding($e->getMessage(), 'UTF-8', 'UTF-8');
    echo json_encode(['success' => false, 'message' => $errorMessage], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE);
}

function getTableOfContents($bookId, $format, $userId) {
    try {
        // Get the structured table of contents from the JSON field
        $query = "SELECT table_of_contents FROM books WHERE id = ?";
        $result = sqlSelect($query, 'i', [$bookId]);

        // Get chapter HTML content paths from book_content table
        $chapterQuery = "SELECT bc.chapter_number, bc.chapter_title, bc.html_content_path, bc.page_number, bc.word_count
                         FROM book_content bc
                         WHERE bc.book_id = ? AND bc.content_type = 'chapter'
                         ORDER BY bc.chapter_number";

        $chapters = sqlSelect($chapterQuery, 'i', [$bookId]);

        // Create a lookup array for chapter data
        $chapterData = [];
        foreach ($chapters as $chapter) {
            $chapterData[$chapter['chapter_number']] = $chapter;
        }

        // Create TOC lookup from JSON TOC for enhanced titles
        $tocLookup = [];
        if (!empty($result) && !empty($result[0]['table_of_contents'])) {
            $jsonToc = json_decode($result[0]['table_of_contents'], true);
            if ($jsonToc && is_array($jsonToc)) {
                foreach ($jsonToc as $tocEntry) {
                    $chapterIndex = $tocEntry['chapter_index'];
                    $tocLookup[$chapterIndex] = $tocEntry;
                }
            }
        }

        // Create TOC from all chapters, using JSON TOC titles when available
        if (!empty($chapters)) {
            $generatedToc = [];
            foreach ($chapters as $chapter) {
                $chapterNumber = $chapter['chapter_number'];
                $tocEntry = $tocLookup[$chapterNumber] ?? null;

                // Extract EPUB anchor if available from TOC
                $epubAnchor = null;
                if ($tocEntry && !empty($tocEntry['original_href'])) {
                    if (preg_match('/#(.+)$/', $tocEntry['original_href'], $matches)) {
                        $epubAnchor = $matches[1];
                    }
                }

                $generatedToc[] = [
                    'type' => 'chapter',
                    'number' => $chapterNumber,
                    'title' => $tocEntry ? $tocEntry['title'] : ($chapter['chapter_title'] ?: "Chapter " . $chapterNumber),
                    'page' => $chapter['page_number'] ?? 0,
                    'word_count' => $chapter['word_count'] ?? 0,
                    'html_content_path' => $chapter['html_content_path'],
                    'has_html' => !empty($chapter['html_content_path']) && file_exists(BOOKS_BASE_DIR . '/' . $chapter['html_content_path']),
                    'anchor' => $epubAnchor ?: "chapter-anchor-" . $chapterNumber,
                    'level' => $tocEntry ? ($tocEntry['level'] ?? 1) : 1,
                    'sections' => []
                ];
            }

            // Enhance generated TOC with completion status and current chapter marking
            $enhancedToc = enhanceTableOfContentsWithPaths($bookId, $generatedToc, $chapterData, $userId);
            return ['chapters' => $enhancedToc];
        }

        // Fallback: if no chapters found, return error
        if (empty($result) || empty($result[0]['table_of_contents'])) {
            return ['message' => 'No table of contents found', 'chapters' => []];
        }
        
        $toc = json_decode($result[0]['table_of_contents'], true);
        if (!$toc || !is_array($toc)) {
            // Fall back to generating from chapters if JSON is invalid
            if (empty($chapters)) {
                return ['message' => 'Invalid table of contents format', 'chapters' => []];
            }
            
            $generatedToc = [];
            foreach ($chapters as $chapter) {
                $generatedToc[] = [
                    'type' => 'chapter',
                    'number' => $chapter['chapter_number'],
                    'title' => $chapter['chapter_title'] ?: "Chapter " . $chapter['chapter_number'],
                    'page' => $chapter['page_number'] ?? 0,
                    'word_count' => $chapter['word_count'] ?? 0,
                    'html_content_path' => $chapter['html_content_path'],
                    'has_html' => !empty($chapter['html_content_path']) && file_exists(BOOKS_BASE_DIR . '/' . $chapter['html_content_path']),
                    'sections' => []
                ];
            }
            
            // Create a lookup array for chapter data
            $chapterData = [];
            foreach ($chapters as $chapter) {
                $chapterData[$chapter['chapter_number']] = $chapter;
            }
            
            // Enhance generated TOC with completion status and current chapter marking
            $enhancedToc = enhanceTableOfContentsWithPaths($bookId, $generatedToc, $chapterData, $userId);
            
            return ['chapters' => $enhancedToc];
        }
        
        // Create a lookup array for chapter data
        $chapterData = [];
        foreach ($chapters as $chapter) {
            $chapterData[$chapter['chapter_number']] = $chapter;
        }
        
        // Enhance TOC with HTML content paths and database info
        $enhancedToc = enhanceTableOfContentsWithPaths($bookId, $toc, $chapterData, $userId);
        
        return ['chapters' => $enhancedToc];
    } catch (Exception $e) {
        return ['error' => $e->getMessage(), 'chapters' => []];
    }
}

function getEpubTableOfContents($bookId) {
    // Get chapters from book_content table
    $query = "SELECT bc.chapter_number, bc.content_text, bc.page_number, bc.word_count
              FROM book_content bc
              WHERE bc.book_id = ? AND bc.content_type = 'chapter'
              ORDER BY bc.chapter_number";
    
    $chapters = sqlSelect($query, 'i', [$bookId]);
    
    if (empty($chapters)) {
        return ['message' => 'No chapters found', 'chapters' => []];
    }
    
    $toc = [];
    foreach ($chapters as $chapter) {
        $title = extractChapterTitle($chapter['content_text'], $chapter['chapter_number']);
        
        $toc[] = [
            'number' => $chapter['chapter_number'],
            'title' => $title,
            'page' => $chapter['page_number'] ?? 0,
            'word_count' => $chapter['word_count'] ?? 0
        ];
    }
    
    return ['chapters' => $toc];
}

function getPdfTableOfContents($bookId) {
    // For PDF, we'll try to extract basic chapter info
    $query = "SELECT bc.chapter_number, bc.page_number, bc.content_text, bc.word_count
              FROM book_content bc
              WHERE bc.book_id = ? AND bc.content_type = 'chapter'
              ORDER BY bc.chapter_number";
    
    $chapters = sqlSelect($query, 'i', [$bookId]);
    
    if (empty($chapters)) {
        return ['message' => 'Table of contents not available - PDF format does not support structured navigation', 'chapters' => []];
    }
    
    $toc = [];
    foreach ($chapters as $chapter) {
        $title = extractChapterTitle($chapter['content_text'], $chapter['chapter_number']);
        
        $toc[] = [
            'number' => $chapter['chapter_number'],
            'title' => $title,
            'page' => $chapter['page_number'] ?? 0,
            'word_count' => $chapter['word_count'] ?? 0
        ];
    }
    
    return ['chapters' => $toc];
}

function getTextTableOfContents($bookId) {
    // For text files, get chapters if available
    $query = "SELECT bc.chapter_number, bc.content_text, bc.page_number, bc.word_count
              FROM book_content bc
              WHERE bc.book_id = ? AND bc.content_type = 'chapter'
              ORDER BY bc.chapter_number";
    
    $chapters = sqlSelect($query, 'i', [$bookId]);
    
    if (empty($chapters)) {
        return ['message' => 'Table of contents not available for text format', 'chapters' => []];
    }
    
    $toc = [];
    foreach ($chapters as $chapter) {
        $title = extractChapterTitle($chapter['content_text'], $chapter['chapter_number']);
        
        $toc[] = [
            'number' => $chapter['chapter_number'],
            'title' => $title,
            'page' => $chapter['page_number'] ?? 0,
            'word_count' => $chapter['word_count'] ?? 0
        ];
    }
    
    return ['chapters' => $toc];
}

function getChapterContent($bookId, $chapterNumber, $format) {
    // First try to get HTML content path from database
    $query = "SELECT bc.html_content_path, bc.content_text, bc.page_number, bc.word_count, bc.chapter_title
              FROM book_content bc
              WHERE bc.book_id = ? AND bc.chapter_number = ? AND bc.content_type = 'chapter'";
    
    $result = sqlSelect($query, 'ii', [$bookId, $chapterNumber]);
    
    if (empty($result)) {
        throw new Exception('Chapter not found');
    }
    
    $chapter = $result[0];
    
    // Try to load from HTML file if path exists
    if (!empty($chapter['html_content_path'])) {
        // Build absolute path to HTML file in books folder
        $htmlFilePath = BOOKS_BASE_DIR . '/' . $chapter['html_content_path'];
        
        if (file_exists($htmlFilePath)) {
            $htmlContent = file_get_contents($htmlFilePath);
        
            return [
                'chapter_number' => $chapterNumber,
                'title' => $chapter['chapter_title'],
                'content' => $htmlContent,
                'content_type' => 'html',
                'page_number' => $chapter['page_number'],
                'word_count' => $chapter['word_count'],
                'source' => 'html_file'
            ];
        }
    }
    
    // Fallback: try to extract chapter content from extracted_content/book_X/content.html
    $extractedContentPath = BOOKS_BASE_DIR . '/extracted_content/book_' . $bookId . '/content.html';
    if (file_exists($extractedContentPath)) {
        $fullContent = file_get_contents($extractedContentPath);

        // Find the chapter anchor and extract content until next chapter anchor
        $anchorPattern = 'chapter-anchor-' . $chapterNumber;
        $nextAnchorPattern = 'chapter-anchor-' . ($chapterNumber + 1);

        // Find start position (after the anchor)
        $startPos = strpos($fullContent, 'id="' . $anchorPattern . '"');
        if ($startPos === false) {
            $startPos = strpos($fullContent, "id='" . $anchorPattern . "'");
        }

        if ($startPos !== false) {
            // Find end position (next chapter anchor or end of body)
            $endPos = strpos($fullContent, 'id="' . $nextAnchorPattern . '"', $startPos);
            if ($endPos === false) {
                $endPos = strpos($fullContent, "id='" . $nextAnchorPattern . "'", $startPos);
            }
            if ($endPos === false) {
                // Last chapter - find closing body tag
                $endPos = strpos($fullContent, '</body>', $startPos);
            }

            if ($endPos !== false) {
                // Extract content between anchors, going back to find the containing element
                $searchStart = max(0, $startPos - 500);
                $beforeAnchor = substr($fullContent, $searchStart, $startPos - $searchStart);

                // Find the last opening tag before the anchor
                if (preg_match('/<([a-z0-9]+)[^>]*>\s*$/i', $beforeAnchor, $matches, PREG_OFFSET_CAPTURE)) {
                    $actualStart = $searchStart + $matches[0][1];
                } else {
                    $actualStart = $startPos;
                }

                $chapterHtml = substr($fullContent, $actualStart, $endPos - $actualStart);

                // Clean up: remove any trailing partial tags
                $lastCompleteTag = strrpos($chapterHtml, '>');
                if ($lastCompleteTag !== false) {
                    $chapterHtml = substr($chapterHtml, 0, $lastCompleteTag + 1);
                }

                return [
                    'chapter_number' => $chapterNumber,
                    'title' => $chapter['chapter_title'],
                    'content' => $chapterHtml,
                    'content_type' => 'html',
                    'page_number' => $chapter['page_number'],
                    'word_count' => $chapter['word_count'],
                    'source' => 'extracted_content'
                ];
            }
        }
    }

    // Final fallback to text content from database
    // Detect if content contains HTML tags
    $contentType = (preg_match('/<[^>]+>/', $chapter['content_text'])) ? 'html' : 'text';

    return [
        'chapter_number' => $chapterNumber,
        'title' => $chapter['chapter_title'],
        'content' => $chapter['content_text'],
        'content_type' => $contentType,
        'page_number' => $chapter['page_number'],
        'word_count' => $chapter['word_count'],
        'source' => 'database'
    ];
}

/**
 * Get a chunk of chapter content for streaming/progressive loading
 */
function getChapterChunk($bookId, $chapterNumber, $offset, $chunkSize) {
    // Get chapter metadata first
    $query = "SELECT bc.html_content_path, bc.content_text, bc.page_number, bc.word_count, bc.chapter_title
              FROM book_content bc
              WHERE bc.book_id = ? AND bc.chapter_number = ? AND bc.content_type = 'chapter'";
    
    $result = sqlSelect($query, 'ii', [$bookId, $chapterNumber]);
    
    if (empty($result)) {
        throw new Exception('Chapter not found');
    }
    
    $chapter = $result[0];
    
    // Try to load from HTML file if path exists
    if (!empty($chapter['html_content_path'])) {
        // Build absolute path to HTML file in books folder
        $htmlFilePath = BOOKS_BASE_DIR . '/' . $chapter['html_content_path'];
        
        if (file_exists($htmlFilePath)) {
            $fileSize = filesize($htmlFilePath);
            
            // Use chunked reading for efficient memory usage
            $handle = fopen($htmlFilePath, 'r');
            if (!$handle) {
                throw new Exception('Unable to read chapter file');
            }
        
        // Seek to the requested offset
        if ($offset > 0) {
            fseek($handle, $offset);
        }
        
        // Read the chunk
        $chunkContent = fread($handle, $chunkSize);
        fclose($handle);
        
        // Calculate remaining data
        $remainingBytes = max(0, $fileSize - ($offset + strlen($chunkContent)));
        $isLastChunk = ($remainingBytes === 0);
        
        // For HTML content, try to avoid cutting in the middle of tags if not the last chunk
        if (!$isLastChunk && strpos($chunkContent, '<') !== false) {
            $lastCompleteTag = strrpos($chunkContent, '>');
            if ($lastCompleteTag !== false && $lastCompleteTag < strlen($chunkContent) - 1) {
                $chunkContent = substr($chunkContent, 0, $lastCompleteTag + 1);
            }
        }
        
        return [
            'chapter_number' => $chapterNumber,
            'title' => $chapter['chapter_title'],
            'content' => $chunkContent,
            'content_type' => 'html',
            'page_number' => $chapter['page_number'],
            'word_count' => $chapter['word_count'],
            'source' => 'html_file',
            'chunk_info' => [
                'offset' => $offset,
                'chunk_size' => strlen($chunkContent),
                'total_size' => $fileSize,
                'remaining_bytes' => $remainingBytes,
                'is_last_chunk' => $isLastChunk,
                'next_offset' => $isLastChunk ? null : $offset + strlen($chunkContent)
            ]
        ];
        }
    }
    
    // Fallback to database content with chunking
    $contentText = $chapter['content_text'];
    $contentLength = strlen($contentText);
    
    // Extract chunk from text content
    $chunkContent = substr($contentText, $offset, $chunkSize);
    $remainingBytes = max(0, $contentLength - ($offset + strlen($chunkContent)));
    $isLastChunk = ($remainingBytes === 0);
    
    $contentType = (preg_match('/<[^>]+>/', $chunkContent)) ? 'html' : 'text';
    
    return [
        'chapter_number' => $chapterNumber,
        'title' => $chapter['chapter_title'],
        'content' => $chunkContent,
        'content_type' => $contentType,
        'page_number' => $chapter['page_number'],
        'word_count' => $chapter['word_count'],
        'source' => 'database',
        'chunk_info' => [
            'offset' => $offset,
            'chunk_size' => strlen($chunkContent),
            'total_size' => $contentLength,
            'remaining_bytes' => $remainingBytes,
            'is_last_chunk' => $isLastChunk,
            'next_offset' => $isLastChunk ? null : $offset + strlen($chunkContent)
        ]
    ];
}

function updateReadingProgress($userId, $bookId, $data, $positionData = null) {
    global $dblink;
    
    $currentPage = $data['current_page'] ?? 0;
    $progressPercentage = $data['progress_percentage'] ?? 0.0;
    $currentChapterId = $data['current_chapter_id'] ?? null;
    $currentChapterTitle = $data['current_chapter_title'] ?? null;
    $comprehensionScore = $data['comprehension_score'] ?? null;
    $engagementScore = $data['engagement_score'] ?? null;
    $readingSpeedWpm = $data['reading_speed_wpm'] ?? null;
    $sessionTimeMinutes = $data['session_time_minutes'] ?? 0;
    
    // Begin transaction for data consistency
    mysqli_begin_transaction($dblink);
    
    try {
        // Check if progress record exists
        $existingQuery = "SELECT id, total_reading_time_minutes, reading_session_count FROM user_reading_progress WHERE user_id = ? AND book_id = ?";
        $existing = sqlSelect($existingQuery, 'ii', [$userId, $bookId]);
        
        if (empty($existing)) {
            // Build INSERT query with optional position data
            if ($positionData !== null) {
                $insertQuery = "INSERT INTO user_reading_progress 
                               (user_id, book_id, current_page, progress_percentage, current_chapter_id, current_chapter_title, 
                                comprehension_score, engagement_score, reading_speed_wpm, total_reading_time_minutes, 
                                reading_session_count, reading_position, last_position_update, last_read_at) 
                               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, NOW(), NOW())";
                
                sqlQuery($insertQuery, 'iidisiddiis', [
                    $userId, $bookId, $currentPage, $progressPercentage, $currentChapterId, $currentChapterTitle,
                    $comprehensionScore, $engagementScore, $readingSpeedWpm, $sessionTimeMinutes,
                    json_encode($positionData)
                ]);
            } else {
                // Use existing INSERT query without position
                $insertQuery = "INSERT INTO user_reading_progress 
                               (user_id, book_id, current_page, progress_percentage, current_chapter_id, current_chapter_title, 
                                comprehension_score, engagement_score, reading_speed_wpm, total_reading_time_minutes, 
                                reading_session_count, last_read_at) 
                               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NOW())";
                
                sqlQuery($insertQuery, 'iidisiddii', [
                    $userId, $bookId, $currentPage, $progressPercentage, $currentChapterId, $currentChapterTitle,
                    $comprehensionScore, $engagementScore, $readingSpeedWpm, $sessionTimeMinutes
                ]);
            }
        } else {
            // Build UPDATE query with optional position data
            $newTotalTime = $existing[0]['total_reading_time_minutes'] + $sessionTimeMinutes;
            $newSessionCount = $existing[0]['reading_session_count'] + 1;
            
            if ($positionData !== null) {
                $updateQuery = "UPDATE user_reading_progress 
                               SET current_page = ?, progress_percentage = ?, current_chapter_id = ?, current_chapter_title = ?,
                                   comprehension_score = COALESCE(?, comprehension_score), 
                                   engagement_score = COALESCE(?, engagement_score),
                                   reading_speed_wpm = COALESCE(?, reading_speed_wpm),
                                   total_reading_time_minutes = ?, reading_session_count = ?,
                                   reading_position = ?, last_position_update = NOW(), last_read_at = NOW()
                               WHERE user_id = ? AND book_id = ?";
                
                sqlQuery($updateQuery, 'idisddiiisii', [
                    $currentPage, $progressPercentage, $currentChapterId, $currentChapterTitle,
                    $comprehensionScore, $engagementScore, $readingSpeedWpm, $newTotalTime, $newSessionCount,
                    json_encode($positionData), $userId, $bookId
                ]);
            } else {
                // Use existing UPDATE query without position
                $updateQuery = "UPDATE user_reading_progress 
                               SET current_page = ?, progress_percentage = ?, current_chapter_id = ?, current_chapter_title = ?,
                                   comprehension_score = COALESCE(?, comprehension_score), 
                                   engagement_score = COALESCE(?, engagement_score),
                                   reading_speed_wpm = COALESCE(?, reading_speed_wpm),
                                   total_reading_time_minutes = ?, reading_session_count = ?, last_read_at = NOW()
                               WHERE user_id = ? AND book_id = ?";
                
                sqlQuery($updateQuery, 'idisddiiiii', [
                    $currentPage, $progressPercentage, $currentChapterId, $currentChapterTitle,
                    $comprehensionScore, $engagementScore, $readingSpeedWpm, $newTotalTime, $newSessionCount,
                    $userId, $bookId
                ]);
            }
        }
        
        // Commit transaction if all operations succeeded
        mysqli_commit($dblink);

        return ['message' => 'Progress updated successfully'];

    } catch (Exception $e) {
        // Rollback transaction on any error
        mysqli_rollback($dblink);
        flog(LEVEL_ERROR, "Failed to update reading progress: " . $e->getMessage(), 'reading_interface');
        throw $e;
    }
}

function saveThemeSettings($userId, $bookId, $settings) {
    $settingsJson = json_encode($settings);
    
    $query = "UPDATE user_reading_progress 
              SET reading_theme_settings = ? 
              WHERE user_id = ? AND book_id = ?";
    
    sqlQuery($query, 'sii', [$settingsJson, $userId, $bookId]);
    
    return ['message' => 'Theme settings saved successfully'];
}

function getBookNotes($userId, $bookId) {
    // Get all highlights for this user and book, with or without notes
    $query = "SELECT
                h.id as highlight_id,
                h.user_id,
                h.book_id,
                h.selected_text,
                h.highlight_color,
                h.character_start,
                h.character_end,
                h.before_text,
                h.after_text,
                h.chapter_number,
                h.created_at,
                h.updated_at,
                h.page_number as highlight_page_number,
                h.pdf_highlight_rects,
                un.id as id,
                un.note_text,
                un.note_type,
                un.section_number,
                un.page_number,
                un.is_private,
                bc.chapter_title
              FROM highlights h
              LEFT JOIN user_notes un ON h.id = un.highlight_id
              LEFT JOIN book_content bc ON h.book_id = bc.book_id AND h.chapter_number = bc.chapter_number
              WHERE h.user_id = ? AND h.book_id = ?
              ORDER BY h.created_at DESC";
    
    $notes = sqlSelect($query, 'ii', [$userId, $bookId]);
    
    // Set note_type to 'highlight' for all items (for frontend compatibility)
    foreach ($notes as &$note) {
        if (!isset($note['note_type']) || empty($note['note_type'])) {
            $note['note_type'] = 'highlight';
        }
        // Ensure note_text is empty string instead of null
        if (is_null($note['note_text'])) {
            $note['note_text'] = '';
        }
        // Decode pdf_highlight_rects JSON if present
        if (!empty($note['pdf_highlight_rects'])) {
            $note['pdf_highlight_rects'] = json_decode($note['pdf_highlight_rects'], true);
        }
    }
    
    return ['notes' => $notes];
}

/**
 * Helper function to send highlight with note to chat microservice
 * @param int $highlightId The highlight ID
 * @param int $userId The user ID
 * @param int $bookId The book ID
 * @param int $noteId The note ID (for logging)
 * @param string $actionType 'created' or 'updated' for logging
 * @return bool Success status
 */
function sendHighlightToMicroservice($highlightId, $userId, $bookId, $noteId, $actionType = 'created') {
    try {
        require_once __DIR__ . '/../components/HighlightsProcessing.php';

        $payload = [
            'highlight_id' => $highlightId,
            'user_id' => $userId,
            'book_id' => $bookId,
            'retry_count' => 0,
            'max_retries' => 3
        ];

        // Use single save API (not batch import) for immediate sends with notes
        $result = processHighlightJob($payload, false, null, false);

        if ($result['success']) {
            flog(LEVEL_INFO, "Highlight with note {$actionType} and sent to chat microservice: highlight {$highlightId}, note {$noteId}", 'api');
            return true;
        } else {
            flog(LEVEL_WARNING, "Failed to send {$actionType} highlight with note to chat microservice: " . $result['error'], 'api');
            return false;
        }
    } catch (Exception $e) {
        flog(LEVEL_WARNING, "Error sending {$actionType} highlight with note to chat microservice: " . $e->getMessage(), 'api');
        return false;
    }
}

function saveNote($userId, $bookId, $noteData) {
    global $dblink;
    
    $noteText = $noteData['content'] ?? '';
    $selectedText = $noteData['selected_text'] ?? '';
    $highlightColor = $noteData['highlight_color'] ?? 'yellow';
    $chapterNumber = $noteData['chapter_id'] ?? ($noteData['chapter_number'] ?? null);
    $pageNumber = $noteData['page_number'] ?? null;
    $characterStart = $noteData['character_start'] ?? null;
    $characterEnd = $noteData['character_end'] ?? null;
    $beforeText = $noteData['before_text'] ?? null;
    $afterText = $noteData['after_text'] ?? null;
    $existingHighlightId = $noteData['highlight_id'] ?? null;
    $pdfHighlightRects = $noteData['pdf_highlight_rects'] ?? null;
    $pdfHighlightRectsJson = $pdfHighlightRects ? json_encode($pdfHighlightRects) : null;

    // PDF highlights are page-based and may not have a chapter number. The schema currently
    // requires highlights.chapter_number to be NOT NULL, so use 0 to mean "N/A (PDF)".
    if ($chapterNumber === null && $pageNumber !== null) {
        $chapterNumber = 0;
    }

    // Begin transaction for data consistency
    mysqli_begin_transaction($dblink);
    
    try {
        $highlightId = null;
    
    // Step 1: Use existing highlight if provided, otherwise create highlight if we have selected text
    if (!empty($existingHighlightId)) {
        // Validate that the existing highlight belongs to the user
        $validateQuery = "SELECT id FROM highlights WHERE id = ? AND user_id = ? AND book_id = ?";
        $validateResult = sqlSelect($validateQuery, 'iii', [$existingHighlightId, $userId, $bookId]);
        
        if (!empty($validateResult)) {
            $highlightId = $existingHighlightId;
            flog(LEVEL_DEBUG, "Using existing highlight with ID: $highlightId", 'READING_INTERFACE');
        } else {
            throw new Exception('Invalid highlight ID or access denied');
        }
    } elseif (!empty($selectedText)) {
        // Check for overlapping highlights before creating new one
        // Only check if we have valid character positions
        $replacedHighlightIds = [];
        if ($characterStart !== null && $characterEnd !== null && $chapterNumber !== null) {
            // Find overlapping highlights using overlap formula: start1 < end2 AND start2 < end1
            $overlapQuery = "
                SELECT id, selected_text, character_start, character_end,
                       CHAR_LENGTH(selected_text) as text_length
                FROM highlights
                WHERE user_id = ? AND book_id = ? AND chapter_number = ?
                  AND character_start < ? AND character_end > ?
                ORDER BY CHAR_LENGTH(selected_text) DESC
            ";

            $overlapResult = sqlSelect($overlapQuery, 'iiiii', [
                $userId,
                $bookId,
                $chapterNumber,
                $characterEnd,    // Existing start < new end (overlap condition)
                $characterStart   // Existing end > new start (overlap condition)
            ]);

            if (!empty($overlapResult)) {
                $newLength = mb_strlen($selectedText);

                foreach ($overlapResult as $existingHighlight) {
                    $existingLength = $existingHighlight['text_length'];

                    if ($newLength <= $existingLength) {
                        // New highlight is shorter or equal - reject it
                        flog(LEVEL_INFO, "Rejected shorter/equal highlight (length: $newLength) - existing highlight {$existingHighlight['id']} is longer (length: $existingLength)", 'READING_INTERFACE');
                        throw new Exception('A longer or equal highlight already exists at this position');
                    } else {
                        // New highlight is longer - mark existing for deletion
                        $replacedHighlightIds[] = $existingHighlight['id'];
                        flog(LEVEL_INFO, "Will replace shorter highlight {$existingHighlight['id']} (length: $existingLength) with longer one (length: $newLength)", 'READING_INTERFACE');
                    }
                }

                // Delete shorter overlapping highlights and their associated notes
                // But first, preserve any existing note text to transfer to the new highlight
                if (!empty($replacedHighlightIds)) {
                    $placeholders = implode(',', array_fill(0, count($replacedHighlightIds), '?'));
                    $types = str_repeat('i', count($replacedHighlightIds));

                    // Retrieve existing note text before deletion (to transfer to new highlight)
                    $preserveNoteQuery = "SELECT note_text FROM user_notes
                                          WHERE highlight_id IN ($placeholders)
                                          AND note_text IS NOT NULL AND note_text != ''
                                          ORDER BY LENGTH(note_text) DESC
                                          LIMIT 1";
                    $preservedNoteResult = sqlSelect($preserveNoteQuery, $types, $replacedHighlightIds);
                    if (!empty($preservedNoteResult) && !empty($preservedNoteResult[0]['note_text'])) {
                        // Use the longest existing note text for the new highlight
                        $noteText = $preservedNoteResult[0]['note_text'];
                        flog(LEVEL_INFO, "Preserving note text from deleted highlight(s) for new highlight", 'READING_INTERFACE');
                    }

                    // Delete associated notes
                    $deleteNotesQuery = "DELETE FROM user_notes WHERE highlight_id IN ($placeholders)";
                    sqlQuery($deleteNotesQuery, $types, $replacedHighlightIds);

                    // Then delete the highlights
                    $deleteQuery = "DELETE FROM highlights WHERE id IN ($placeholders)";
                    sqlQuery($deleteQuery, $types, $replacedHighlightIds);

                    flog(LEVEL_INFO, "Deleted " . count($replacedHighlightIds) . " shorter overlapping highlights and their notes: " . implode(', ', $replacedHighlightIds), 'READING_INTERFACE');
                }
            }
        }

        // Extract context from book_content table if character positions exist
        if ($characterStart !== null && $characterEnd !== null && $chapterNumber !== null) {
            $contextQuery = "SELECT
                TRIM(SUBSTRING(
                    bc.content_text,
                    GREATEST(1, ? - 300),
                    300
                )) as context_before,
                TRIM(SUBSTRING(
                    bc.content_text,
                    ? + 1,
                    300
                )) as context_after
                FROM book_content bc
                WHERE bc.book_id = ?
                AND bc.chapter_number = ?
                AND bc.content_type = 'chapter'
                LIMIT 1";

            $contextResult = sqlSelect($contextQuery, 'iiii', [
                $characterStart, $characterEnd, $bookId, $chapterNumber
            ]);

            if (!empty($contextResult)) {
                $beforeText = $contextResult[0]['context_before'] ?? null;
                $afterText = $contextResult[0]['context_after'] ?? null;
            }
        }

        $highlightQuery = "INSERT INTO highlights (user_id, book_id, selected_text, highlight_color, chapter_number, page_number, character_start, character_end, before_text, after_text, pdf_highlight_rects, created_at)
                          VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";

        $highlightId = sqlQuery($highlightQuery, 'iissiiiisss', [
            $userId, $bookId, $selectedText, $highlightColor, $chapterNumber, $pageNumber, $characterStart, $characterEnd, $beforeText, $afterText, $pdfHighlightRectsJson
        ]);

        flog(LEVEL_DEBUG, "Created highlight with ID: $highlightId", 'READING_INTERFACE');

        // Log highlight creation event
        logUserEvent($userId, 'highlight', [
            'highlight_id' => $highlightId,
            'selected_text' => $selectedText,
            'highlight_color' => $highlightColor,
            'chapter_number' => $chapterNumber,
            'page_number' => $pageNumber,
        ], null, (int)$bookId, [
            'chapter_number' => $chapterNumber,
            'page_number' => $pageNumber,
            'character_start' => $characterStart,
            'character_end' => $characterEnd,
        ]);
    }

    // Step 2: Create note and link to highlight if exists
    $noteType = !empty($selectedText) ? 'highlight' : 'note';
    $noteQuery = "INSERT INTO user_notes (user_id, book_id, highlight_id, note_type, note_text, chapter_number, page_number, created_at)
                  VALUES (?, ?, ?, ?, ?, ?, ?, NOW())";

    $noteId = sqlQuery($noteQuery, 'iiissii', [
        $userId, $bookId, $highlightId, $noteType, $noteText, $chapterNumber, $pageNumber
    ]);

    flog(LEVEL_DEBUG, "Created note with ID: $noteId, linked to highlight: " . ($highlightId ?? 'none'), 'READING_INTERFACE');

    // Update reading progress counts
    $updateQuery = "UPDATE user_reading_progress
                    SET notes_count = notes_count + 1,
                        highlights_count = highlights_count + IF(? IS NOT NULL, 1, 0)
                    WHERE user_id = ? AND book_id = ?";

    sqlQuery($updateQuery, 'iii', [$highlightId, $userId, $bookId]);

    // Commit transaction if all operations succeeded
        mysqli_commit($dblink);

        // Send highlight to chat microservice
        if ($highlightId) {
            // If note text is provided, send immediately; otherwise queue for background processing
            if (!empty($noteText)) {
                // Send immediately for highlights with notes (thought capture)
                sendHighlightToMicroservice($highlightId, $userId, $bookId, $noteId, 'created');
            } else {
                // Queue for background processing for highlights without notes
                try {
                    require_once __DIR__ . '/../components/queue/BackgroundJobQueue.php';
                    $jobQueue = new BackgroundJobQueue();
                    $highlightJobSuccess = $jobQueue->queueHighlightProcessingJob($userId, $bookId, $highlightId);

                    if ($highlightJobSuccess) {
                        flog(LEVEL_INFO, "Highlight without note queued for background processing: highlight {$highlightId}", 'queue');
                    } else {
                        flog(LEVEL_WARNING, "Failed to queue highlight without note for background processing: highlight {$highlightId}", 'queue');
                    }
                } catch (Exception $e) {
                    flog(LEVEL_WARNING, "Error queueing highlight without note: " . $e->getMessage(), 'queue');
                }
            }
        }

        return [
            'message' => 'Note saved successfully',
            'note_id' => $noteId,
            'highlight_id' => $highlightId,
            'note_text' => $noteText,
            'deleted_highlight_ids' => $replacedHighlightIds ?? []
        ];
        
    } catch (Exception $e) {
        // Rollback transaction on any error
        mysqli_rollback($dblink);
        throw $e;
    }
}

function extractChapterTitle($textContent, $chapterNumber) {
    // Try to find title-like patterns in text content
    $lines = explode("\n", $textContent);
    $lineCount = 0;
    
    foreach ($lines as $line) {
        $line = trim($line);
        
        // Skip empty lines
        if (empty($line)) continue;
        
        // Look for chapter patterns and return just the title part
        if (preg_match('/^(chapter|ch\.?|part)\s*\d+:?\s*(.+)/i', $line, $matches)) {
            $title = trim($matches[2]);
            return !empty($title) ? $title : "Chapter $chapterNumber";
        }
        
        // Look for lines starting with colon (common title format like ": Beginning of the Journey")
        if (preg_match('/^:\s*(.+)/', $line, $matches)) {
            $title = trim($matches[1]);
            // Make sure it's not too long (likely body text) and is actually a title
            if (strlen($title) < 100 && strlen($title) > 3 && !preg_match('/[.!?]\s+[A-Z]/', $title)) {
                return $title;
            }
        }
        
        // Look for numbered sections
        if (preg_match('/^\d+[\.\-\s]+(.+)/', $line, $matches)) {
            $title = trim($matches[1]);
            if (strlen($title) < 100 && strlen($title) > 3 && !preg_match('/[.!?]\s+[A-Z]/', $title)) {
                return $title;
            }
        }
        
        // If it's a short line (likely a title) and not too generic
        if (strlen($line) < 80 && strlen($line) > 3 && 
            !preg_match('/^(the|a|an|and|or|but|in|on|at|to|for|of|with|by)\s/i', $line) &&
            !preg_match('/[.!?]\s+[A-Z]/', $line)) {
            
            // Avoid lines that look like body text (multiple sentences)
            if (substr_count($line, '.') <= 1 && str_word_count($line) <= 10) {
                return $line;
            }
        }
        
        // Stop after checking the first few lines to avoid returning body text
        $lineCount++;
        if ($lineCount > 3) {
            break;
        }
    }
    
    // Fallback: use generic chapter title
    return "Chapter $chapterNumber";
}

function cleanAnchor($anchor) {
    if (!$anchor) return null;
    
    // Remove file path and keep only the anchor part
    if (strpos($anchor, '#') !== false) {
        return substr($anchor, strrpos($anchor, '#') + 1);
    }
    
    return $anchor;
}

function getAnchorToChapterMap($bookId) {
    try {
        // Get all chapters with HTML content
        $query = "SELECT chapter_number, html_content_path FROM book_content 
                  WHERE book_id = ? AND content_type = 'chapter' AND html_content_path IS NOT NULL
                  ORDER BY chapter_number";
        
        $chapters = sqlSelect($query, 'i', [$bookId]);
        $anchorMap = [];
        
        foreach ($chapters as $chapter) {
            $fullPath = BOOKS_BASE_DIR . '/' . $chapter['html_content_path'];
            if (!empty($chapter['html_content_path']) && file_exists($fullPath)) {
                $htmlContent = file_get_contents($fullPath);
                if ($htmlContent) {
                    // Extract all anchor IDs from this chapter
                    if (preg_match_all('/<[^>]+\s+id="([^"]+)"/', $htmlContent, $matches)) {
                        foreach ($matches[1] as $anchorId) {
                            $anchorMap[$anchorId] = $chapter['chapter_number'];
                        }
                    }
                }
            }
        }
        
        return ['anchor_map' => $anchorMap];
    } catch (Exception $e) {
        return ['error' => $e->getMessage(), 'anchor_map' => []];
    }
}

function enhanceTableOfContentsWithPaths($bookId, $toc, $chapterData, $userId) {
    // User ID passed as parameter from authenticated session
    
    // Get user's reading progress for this book
    $progressQuery = "SELECT current_chapter_id, words_read FROM user_reading_progress WHERE user_id = ? AND book_id = ?";
    $progressResult = sqlSelect($progressQuery, 'ii', [$userId, $bookId]);
    $currentChapterId = $progressResult[0]['current_chapter_id'] ?? 1;
    $wordsRead = $progressResult[0]['words_read'] ?? 0;
    
    $enhancedToc = [];
    
    foreach ($toc as $index => $item) {
        // Check if this is a volume or a chapter
        if (isset($item['type']) && $item['type'] === 'volume') {
            // This is a volume - process its chapters
            $enhancedVolume = [
                'type' => 'volume',
                'title' => $item['title'] ?? "Volume " . ($item['number'] ?? ($index + 1)),
                'number' => $item['number'] ?? ($index + 1),
                'chapters' => []
            ];
            
            // Process chapters within this volume
            if (!empty($item['chapters'])) {
                $enhancedVolume['chapters'] = enhanceTableOfContentsWithPaths($bookId, $item['chapters'], $chapterData, $userId);
            }
            
            $enhancedToc[] = $enhancedVolume;
        } else {
            // This is a chapter or section
            $chapterNumber = $item['chapter_number'] ?? ($item['number'] ?? ($index + 1));
            $itemTitle = $item['title'] ?? $item['name'] ?? "Chapter " . ($index + 1);
            
            // Get chapter data from database if available
            $dbChapter = $chapterData[$chapterNumber] ?? null;
            
            // Calculate completion status from user_chapter_progress table
            $chapterWordCount = ($dbChapter['word_count'] ?? 0) ?: ($item['word_count'] ?? 0);
            $isCompleted = false;
            
            // Check if this chapter is marked as completed in user_chapter_progress table
            $chapterProgressQuery = "SELECT is_completed FROM user_chapter_progress 
                                   WHERE user_id = ? AND book_id = ? AND chapter_number = ?";
            $chapterProgressResult = sqlSelect($chapterProgressQuery, 'iii', [$userId, $bookId, $chapterNumber]);
            
            if (!empty($chapterProgressResult)) {
                $isCompleted = (bool)$chapterProgressResult[0]['is_completed'];
            }

            // Extract all anchors from HTML content if available
            $chapterAnchors = [];
            if ($dbChapter && !empty($dbChapter['html_content_path'])) {
                $fullPath = '/var/www/html/books/' . $dbChapter['html_content_path'];
                if (file_exists($fullPath)) {
                    $htmlContent = file_get_contents($fullPath);
                    if ($htmlContent) {
                        // Extract all anchor IDs from the HTML content
                        if (preg_match_all('/<[^>]+\s+id="([^"]+)"/', $htmlContent, $matches)) {
                            $chapterAnchors = $matches[1];
                        }
                    }
                }
            }

            // Create enhanced item structure
            $enhancedItem = [
                'type' => 'chapter',
                'number' => $chapterNumber,
                'title' => $itemTitle,
                'page' => $item['page'] ?? ($dbChapter['page_number'] ?? 0),
                'word_count' => $chapterWordCount,
                'html_content_path' => $dbChapter['html_content_path'] ?? null,
                'has_html' => !empty($dbChapter['html_content_path']) && file_exists(BOOKS_BASE_DIR . '/' . $dbChapter['html_content_path']),
                'is_current' => $chapterNumber == $currentChapterId,
                'is_completed' => $isCompleted,
                'source_file' => $item['source_file'] ?? null, // Preserve original source file from TOC
                'anchors' => $chapterAnchors, // All anchors found in this chapter's HTML content
                'anchor' => cleanAnchor($item['anchor'] ?? null), // Clean original TOC anchor
                'level' => $item['level'] ?? 1, // Hierarchy level (1=chapter, 2=section, etc.)
                'sections' => []
            ];
            
            // If this item has subsections, process them recursively
            if (!empty($item['sections'])) {
                $enhancedItem['sections'] = enhanceTableOfContentsWithPaths($bookId, $item['sections'], $chapterData, $userId);
            } else {
                // Try to extract sections from HTML content if available
                $enhancedItem['sections'] = extractSectionsFromHtmlContent($bookId, $chapterNumber, $dbChapter['html_content_path'] ?? null);
            }
            
            $enhancedToc[] = $enhancedItem;
        }
    }
    
    return $enhancedToc;
}

function enhanceTableOfContents($bookId, $toc, $userId) {
    // User ID passed as parameter from authenticated session
    
    // Get user's reading progress for this book
    $progressQuery = "SELECT current_chapter_id FROM user_reading_progress WHERE user_id = ? AND book_id = ?";
    $progressResult = sqlSelect($progressQuery, 'ii', [$userId, $bookId]);
    $currentChapterId = $progressResult[0]['current_chapter_id'] ?? 1;
    
    $enhancedToc = [];
    
    foreach ($toc as $index => $chapter) {
        // Handle different TOC formats - map keys appropriately
        $chapterNumber = $chapter['number'] ?? ($index + 1);
        $chapterTitle = $chapter['title'] ?? $chapter['name'] ?? "Chapter " . ($index + 1);
        
        // Check if this chapter is marked as completed in user_chapter_progress table
        $chapterProgressQuery = "SELECT is_completed FROM user_chapter_progress 
                               WHERE user_id = ? AND book_id = ? AND chapter_number = ?";
        $chapterProgressResult = sqlSelect($chapterProgressQuery, 'iii', [$userId, $bookId, $chapterNumber]);
        $isCompleted = false;
        if (!empty($chapterProgressResult)) {
            $isCompleted = (bool)$chapterProgressResult[0]['is_completed'];
        }

        // Create enhanced chapter structure
        $enhancedChapter = [
            'number' => $chapterNumber,
            'title' => $chapterTitle,
            'page' => $chapter['page'] ?? 0,
            'word_count' => $chapter['word_count'] ?? 0,
            'is_current' => $chapterNumber == $currentChapterId,
            'is_completed' => $isCompleted,
            'sections' => []
        ];
        
        // Try to extract sections from chapter content
        $sections = extractChapterSections($bookId, $chapterNumber);
        if (!empty($sections)) {
            $enhancedChapter['sections'] = $sections;
        }
        
        $enhancedToc[] = $enhancedChapter;
    }
    
    return $enhancedToc;
}

function extractChapterSections($bookId, $chapterNumber) {
    // Get chapter content to extract sections
    $query = "SELECT content_text FROM book_content WHERE book_id = ? AND chapter_number = ? AND content_type = 'chapter'";
    $result = sqlSelect($query, 'ii', [$bookId, $chapterNumber]);
    
    if (empty($result)) {
        return [];
    }
    
    $content = $result[0]['content_text'];
    $sections = [];
    
    // Look for section headers in the content
    $lines = explode("\n", $content);
    $sectionCount = 0;
    
    foreach ($lines as $line) {
        $line = trim($line);
        
        // Skip empty lines
        if (empty($line)) continue;
        
        // Look for section patterns like "1.1", "Section 1", etc.
        if (preg_match('/^(\d+\.\d+)\s+(.+)$/i', $line, $matches)) {
            $sectionCount++;
            $sections[] = [
                'number' => $matches[1],
                'title' => trim($matches[2]),
                'is_completed' => false, // This would be tracked separately
                'is_current' => false
            ];
        }
        // Look for other section patterns
        elseif (preg_match('/^(section|part)\s+(\d+)[:.]?\s*(.*)$/i', $line, $matches)) {
            $sectionCount++;
            $sections[] = [
                'number' => $chapterNumber . '.' . $sectionCount,
                'title' => trim($matches[3]) ?: "Section {$matches[2]}",
                'is_completed' => false,
                'is_current' => false
            ];
        }
        
        // Limit to reasonable number of sections
        if ($sectionCount >= 10) break;
    }
    
    return $sections;
}

function extractSectionsFromHtmlContent($bookId, $chapterNumber, $htmlFilePath) {
    // If no HTML file path, return empty sections
    if (empty($htmlFilePath) || !file_exists($htmlFilePath)) {
        return [];
    }
    
    // Read the HTML content
    $htmlContent = file_get_contents($htmlFilePath);
    if (empty($htmlContent)) {
        return [];
    }
    
    $sections = [];
    
        // Look for heading tags with IDs that represent sections
    if (preg_match_all('/<h[1-6][^>]*id="([^"]+)"[^>]*>([^<]+)<\/h[1-6]>/i', $htmlContent, $matches)) {
        for ($i = 0; $i < count($matches[1]); $i++) {
            $anchorId = $matches[1][$i];
            $sectionTitle = trim($matches[2][$i]);
            
            // Skip generic anchors that don't look like section titles
            // Allow pgepubid anchors but skip other pg-prefixed ones
            if (preg_match('/^pg(?!epubid)|^id-\d+/', $anchorId)) {
                continue;
            }
            
            if (!empty($sectionTitle)) {
                $sections[] = [
                    'number' => $chapterNumber . '.' . (count($sections) + 1),
                    'title' => $sectionTitle,
                    'anchor' => $anchorId,
                    'is_completed' => false,
                    'is_current' => false,
                    'level' => 2
                ];
            }
        }
    }
    
    return $sections;
}

function extractSectionTitleFromHtml($htmlContent, $anchorId) {
    // Look for heading tags near the anchor
    $patterns = [
        // Look for heading immediately after the anchor
        '/<a\s+id="' . preg_quote($anchorId, '/') . '"[^>]*>\s*<\/a>\s*<h[1-6][^>]*>([^<]+)<\/h[1-6]>/i',
        // Look for heading containing the anchor
        '/<h[1-6][^>]*>\s*<a\s+id="' . preg_quote($anchorId, '/') . '"[^>]*>\s*<\/a>\s*([^<]+)<\/h[1-6]>/i',
        // Look for heading before the anchor
        '/<h[1-6][^>]*>([^<]+)<\/h[1-6]>\s*<[^>]*>\s*<a\s+id="' . preg_quote($anchorId, '/') . '"/i'
    ];
    
    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $htmlContent, $matches)) {
            $title = trim(strip_tags($matches[1]));
            if (!empty($title)) {
                return $title;
            }
        }
    }
    
    // If no heading found, try to clean up the anchor ID as a title
    $title = str_replace(['_', '-'], ' ', $anchorId);
    $title = ucwords(strtolower($title));
    
    return $title;
}

function updateNote($userId, $bookId, $noteData) {
    global $dblink;
    
    // Begin transaction for data consistency
    mysqli_begin_transaction($dblink);
    
    try {
        $noteId = $noteData['note_id'] ?? null;
        $noteText = $noteData['content'] ?? '';
        $highlightColor = $noteData['highlight_color'] ?? null;
        $highlightId = $noteData['highlight_id'] ?? null;
        
        if (empty($noteId)) {
            throw new Exception('Note ID is required');
        }
        
        // If note text is empty, delete the note instead of updating
        if (trim($noteText) === '') {
            mysqli_rollback($dblink); // Roll back transaction before calling deleteNote
            deleteNote($userId, $bookId, $noteId);
            return ['message' => 'Note deleted successfully (empty content)'];
        }
        
        // Check if note belongs to user and get current note text
        $checkQuery = "SELECT id, note_text FROM user_notes WHERE id = ? AND user_id = ? AND book_id = ?";
        $checkResult = sqlSelect($checkQuery, 'iii', [$noteId, $userId, $bookId]);

        if (empty($checkResult)) {
            throw new Exception('Note not found or access denied');
        }

        $oldNoteText = $checkResult[0]['note_text'] ?? '';
        $noteChanged = ($oldNoteText !== $noteText);

        // Update note text in user_notes table
        $updateNoteQuery = "UPDATE user_notes SET note_text = ? WHERE id = ? AND user_id = ? AND book_id = ?";
        sqlQuery($updateNoteQuery, 'siii', [$noteText, $noteId, $userId, $bookId]);

        // Update highlight color in highlights table if provided
        if (!empty($highlightColor) && !empty($highlightId)) {
            $updateHighlightQuery = "UPDATE highlights SET highlight_color = ? WHERE id = ? AND user_id = ? AND book_id = ?";
            sqlQuery($updateHighlightQuery, 'siii', [$highlightColor, $highlightId, $userId, $bookId]);
        }

        // Commit transaction after successful update
        mysqli_commit($dblink);

        // Send updated note to chat microservice ONLY if note text changed
        if ($noteChanged && !empty($highlightId) && !empty($noteText)) {
            // Send immediately for highlights with notes (thought capture)
            sendHighlightToMicroservice($highlightId, $userId, $bookId, $noteId, 'updated');
            flog(LEVEL_INFO, "Note text changed, sent to microservice: note {$noteId}", 'api');
        } else {
            flog(LEVEL_DEBUG, "Note text unchanged, skipping microservice sync: note {$noteId}", 'api');
        }

        return ['message' => 'Note updated successfully'];
        
    } catch (Exception $e) {
        // Rollback transaction on any error
        mysqli_rollback($dblink);
        throw $e;
    }
}

/**
 * Update highlight boundaries and selected text
 */
function updateHighlight($userId, $bookId, $highlightData) {
    global $dblink;

    $highlightId = $highlightData['highlight_id'] ?? null;
    $selectedText = $highlightData['selected_text'] ?? null;
    $chapterNumber = $highlightData['chapter_number'] ?? null;
    $characterStart = $highlightData['character_start'] ?? null;
    $characterEnd = $highlightData['character_end'] ?? null;
    $highlightColor = $highlightData['highlight_color'] ?? null;
    $beforeText = $highlightData['before_text'] ?? null;
    $afterText = $highlightData['after_text'] ?? null;

    if (empty($highlightId)) {
        throw new Exception('Highlight ID is required');
    }

    if ($selectedText === null || $chapterNumber === null || $characterStart === null || $characterEnd === null) {
        throw new Exception('Selected text, chapter number, and character positions are required');
    }

    mysqli_begin_transaction($dblink);

    try {
        $checkHighlightQuery = "SELECT id FROM highlights WHERE id = ? AND user_id = ? AND book_id = ?";
        $highlightResult = sqlSelect($checkHighlightQuery, 'iii', [$highlightId, $userId, $bookId]);

        if (empty($highlightResult)) {
            throw new Exception('Highlight not found or access denied');
        }

        if ($beforeText === null || $afterText === null) {
            $contextQuery = "SELECT
                TRIM(SUBSTRING(
                    bc.content_text,
                    GREATEST(1, ? - 300),
                    300
                )) as context_before,
                TRIM(SUBSTRING(
                    bc.content_text,
                    ? + 1,
                    300
                )) as context_after
                FROM book_content bc
                WHERE bc.book_id = ?
                AND bc.chapter_number = ?
                AND bc.content_type = 'chapter'
                LIMIT 1";

            $contextResult = sqlSelect($contextQuery, 'iiii', [
                $characterStart, $characterEnd, $bookId, $chapterNumber
            ]);

            if (!empty($contextResult)) {
                $beforeText = $contextResult[0]['context_before'] ?? $beforeText;
                $afterText = $contextResult[0]['context_after'] ?? $afterText;
            }
        }

        $updateQuery = "UPDATE highlights
                        SET selected_text = ?, highlight_color = ?, chapter_number = ?,
                            character_start = ?, character_end = ?, before_text = ?, after_text = ?
                        WHERE id = ? AND user_id = ? AND book_id = ?";
        sqlQuery($updateQuery, 'ssiiissiii', [
            $selectedText,
            $highlightColor,
            $chapterNumber,
            $characterStart,
            $characterEnd,
            $beforeText,
            $afterText,
            $highlightId,
            $userId,
            $bookId
        ]);

        $updateNoteQuery = "UPDATE user_notes
                            SET chapter_number = ?
                            WHERE highlight_id = ? AND user_id = ? AND book_id = ?";
        sqlQuery($updateNoteQuery, 'iiii', [$chapterNumber, $highlightId, $userId, $bookId]);

        mysqli_commit($dblink);

        return ['message' => 'Highlight updated successfully'];

    } catch (Exception $e) {
        mysqli_rollback($dblink);
        throw $e;
    }
}

/**
 * Internal function to delete a note
 */
function deleteNote($userId, $bookId, $noteId) {
    global $dblink;
    
    // Begin transaction for data consistency
    mysqli_begin_transaction($dblink);
    
    try {
        // Check if note belongs to user and get note info (including highlight data)
        $checkQuery = "SELECT un.id, un.highlight_id, h.selected_text 
                       FROM user_notes un 
                       LEFT JOIN highlights h ON un.highlight_id = h.id
                       WHERE un.id = ? AND un.user_id = ? AND un.book_id = ?";
        $checkResult = sqlSelect($checkQuery, 'iii', [$noteId, $userId, $bookId]);
        
        if (empty($checkResult)) {
            throw new Exception('Note not found or access denied');
        }
        
        $note = $checkResult[0];
        $hasSelectedText = !empty($note['selected_text']);
        
        // Delete note
        $deleteQuery = "DELETE FROM user_notes WHERE id = ? AND user_id = ? AND book_id = ?";
        sqlQuery($deleteQuery, 'iii', [$noteId, $userId, $bookId]);
    
        // Update counts in reading progress
        $updateQuery = "UPDATE user_reading_progress 
                        SET notes_count = GREATEST(0, notes_count - 1),
                            highlights_count = GREATEST(0, highlights_count - ?)
                        WHERE user_id = ? AND book_id = ?";
        
        $highlightDecrement = $hasSelectedText ? 1 : 0;
        sqlQuery($updateQuery, 'iii', [$highlightDecrement, $userId, $bookId]);
        
        // Commit transaction if all operations succeeded
        mysqli_commit($dblink);
        
        return true;
        
    } catch (Exception $e) {
        // Rollback transaction on any error
        mysqli_rollback($dblink);
        throw $e;
    }
}

/**
 * Delete a highlight and its associated note if it exists
 */
function deleteHighlight($userId, $bookId, $requestData) {
    global $dblink;
    
    $highlightId = $requestData['highlight_id'] ?? null;
    
    if (empty($highlightId)) {
        throw new Exception('Highlight ID is required');
    }
    
    // Begin transaction for data consistency
    mysqli_begin_transaction($dblink);
    
    try {
        // First check if highlight exists and belongs to user
        $checkHighlightQuery = "SELECT id, selected_text FROM highlights WHERE id = ? AND user_id = ? AND book_id = ?";
        $highlightResult = sqlSelect($checkHighlightQuery, 'iii', [$highlightId, $userId, $bookId]);
        
        if (empty($highlightResult)) {
            throw new Exception('Highlight not found or access denied');
        }
        
        $highlight = $highlightResult[0];
        $hasSelectedText = !empty($highlight['selected_text']);
        
        // Get all note IDs associated with this highlight before deleting them
        $getNoteIdsQuery = "SELECT id FROM user_notes WHERE highlight_id = ? AND user_id = ? AND book_id = ?";
        $noteResults = sqlSelect($getNoteIdsQuery, 'iii', [$highlightId, $userId, $bookId]);
        
        $deletedNoteIds = [];
        foreach ($noteResults as $noteRow) {
            $deletedNoteIds[] = $noteRow['id'];
        }
        
        // Delete associated note(s) first
        if (!empty($deletedNoteIds)) {
            $deleteNoteQuery = "DELETE FROM user_notes WHERE highlight_id = ? AND user_id = ? AND book_id = ?";
            sqlQuery($deleteNoteQuery, 'iii', [$highlightId, $userId, $bookId]);
        }
        
        // Delete the highlight
        $deleteHighlightQuery = "DELETE FROM highlights WHERE id = ? AND user_id = ? AND book_id = ?";
        sqlQuery($deleteHighlightQuery, 'iii', [$highlightId, $userId, $bookId]);
        
        // Update counts in reading progress
        $updateQuery = "UPDATE user_reading_progress 
                        SET highlights_count = GREATEST(0, highlights_count - 1),
                            notes_count = GREATEST(0, notes_count - ?)
                        WHERE user_id = ? AND book_id = ?";
        
        $noteDecrement = count($deletedNoteIds);
        sqlQuery($updateQuery, 'iii', [$noteDecrement, $userId, $bookId]);
        
        // Commit transaction if all operations succeeded
        mysqli_commit($dblink);

        // Queue job to delete highlight from microservice
        try {
            require_once __DIR__ . '/../components/queue/BackgroundJobQueue.php';
            $jobQueue = new BackgroundJobQueue();

            $deleteJobId = $jobQueue->queueDeleteHighlightJob($highlightId);

            if ($deleteJobId) {
                $jobIdStr = is_array($deleteJobId) ? (isset($deleteJobId['id']) ? $deleteJobId['id'] : json_encode($deleteJobId)) : $deleteJobId;
                flog(LEVEL_INFO, "Delete highlight job {$jobIdStr} queued for highlight {$highlightId}", 'highlights');
            } else {
                flog(LEVEL_WARNING, "Failed to queue delete highlight job for highlight {$highlightId}", 'highlights');
            }
        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Error queueing delete highlight job: " . $e->getMessage(), 'highlights');
        }

        return [
            'message' => 'Highlight deleted successfully',
            'deleted_note_ids' => $deletedNoteIds,
            'highlight_id' => $highlightId
        ];

    } catch (Exception $e) {
        // Rollback transaction on any error
        mysqli_rollback($dblink);
        throw $e;
    }
}

/**
 * Search within the current book's content
 */
function searchBookContent($userId, $bookId, $query, $searchType) {
    if (empty($query)) {
        return [
            'results' => [],
            'total_results' => 0,
            'search_time_ms' => 0
        ];
    }
    
    $searchStart = microtime(true);
    $results = [];
    
    try {
        // Search book content
        if ($searchType === 'content' || $searchType === 'mixed') {
            $contentResults = searchChapterContent($bookId, $query);
            $results = array_merge($results, $contentResults);
        }
        
        // Search user notes for this book
        if ($searchType === 'notes' || $searchType === 'mixed') {
            $noteResults = searchBookNotes($userId, $bookId, $query);
            $results = array_merge($results, $noteResults);
        }
        
        // Sort results by first occurrence in text (chapter number, then character position)
        usort($results, function($a, $b) {
            // Sort by chapter number first
            if ($a['chapter_number'] != $b['chapter_number']) {
                return $a['chapter_number'] - $b['chapter_number'];
            }
            
            // Then by character position (earlier occurrence first)
            if (isset($a['character_position']) && isset($b['character_position'])) {
                return $a['character_position'] - $b['character_position'];
            }
            
            // Fallback to relevance score if no character position
            if (isset($a['relevance_score']) && isset($b['relevance_score'])) {
                return $b['relevance_score'] <=> $a['relevance_score'];
            }
            
            return 0;
        });
        
        $searchTime = (microtime(true) - $searchStart) * 1000;
        
        return [
            'results' => $results,
            'total_results' => count($results),
            'search_time_ms' => round($searchTime, 2),
            'query' => $query,
            'search_type' => $searchType
        ];
        
    } catch (Exception $e) {
        return [
            'results' => [],
            'total_results' => 0,
            'search_time_ms' => 0,
            'error' => 'Search failed: ' . $e->getMessage()
        ];
    }
}

/**
 * Search chapter content using MySQL FULLTEXT search
 */
function searchChapterContent($bookId, $query) {
    $results = [];
    $maxContextChars = 50000; // Limit total context characters across all results
    $currentContextChars = 0;
    
    try {
        // Use FULLTEXT search on book_content table
        $sql = "
            SELECT 
                bc.chapter_number,
                bc.chapter_title,
                bc.content_text,
                bc.character_position,
                MATCH(bc.content_text) AGAINST(? IN NATURAL LANGUAGE MODE) as relevance_score
            FROM book_content bc
            WHERE bc.book_id = ? 
            AND bc.content_type = 'chapter'
            AND MATCH(bc.content_text) AGAINST(? IN NATURAL LANGUAGE MODE)
            ORDER BY bc.chapter_number ASC, bc.character_position ASC
            LIMIT 50
        ";
        
        $contentResults = sqlSelect($sql, 'sis', [$query, $bookId, $query]);
        
        foreach ($contentResults as $row) {
            // Clean and validate UTF-8 encoding for all text fields
            $content = mb_convert_encoding($row['content_text'], 'UTF-8', 'UTF-8');
            $chapterTitle = mb_convert_encoding($row['chapter_title'] ?? '', 'UTF-8', 'UTF-8');
            $cleanQuery = mb_convert_encoding($query, 'UTF-8', 'UTF-8');
            
            // Find all occurrences of the search term in this chapter
            $searchPositions = [];
            $offset = 0;
            while (($pos = mb_stripos($content, $cleanQuery, $offset)) !== false) {
                $searchPositions[] = $pos;
                $offset = $pos + 1; // Move past this occurrence to find the next one
                
                // Limit to prevent too many results from one chapter
                if (count($searchPositions) >= 10) break;
            }
            
            // Create a result for each occurrence
            foreach ($searchPositions as $searchPos) {
                // Check character budget before adding more results
                $remainingChars = $maxContextChars - $currentContextChars;
                if ($remainingChars <= 0 && !empty($results)) {
                    break 2; // Break out of both loops
                }
                
                // Use smaller context if we're running low on budget
                $contextSize = min(100, max(50, $remainingChars / 2));
                
                // Extract context using multibyte functions
                $contextStart = max(0, $searchPos - $contextSize);
                $contextEnd = min(mb_strlen($content), $searchPos + mb_strlen($cleanQuery) + $contextSize);
                $context = mb_substr($content, $contextStart, $contextEnd - $contextStart);
                
                // Clean the context and ensure valid UTF-8
                $context = mb_convert_encoding($context, 'UTF-8', 'UTF-8');
                $context = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $context); // Remove control characters
                
                // Track context length
                $currentContextChars += mb_strlen($context);
                
                // Return clean context - let frontend handle highlighting
                $results[] = [
                    'type' => 'content',
                    'chapter_number' => (int)$row['chapter_number'],
                    'chapter_title' => $chapterTitle,
                    'context' => $context,
                    'character_position' => $searchPos, // Chapter-relative position in plain text
                    'relevance_score' => (float)$row['relevance_score']
                ];
            }
        }
        
    } catch (Exception $e) {
        // Fallback to LIKE search if FULLTEXT fails
        $sql = "
            SELECT 
                bc.chapter_number,
                bc.chapter_title,
                bc.content_text,
                bc.character_position
            FROM book_content bc
            WHERE bc.book_id = ? 
            AND bc.content_type = 'chapter'
            AND bc.content_text LIKE ?
            ORDER BY bc.chapter_number ASC
            LIMIT 50
        ";
        
        $likeQuery = '%' . $query . '%';
        $contentResults = sqlSelect($sql, 'is', [$bookId, $likeQuery]);
        
        foreach ($contentResults as $row) {
            // Clean and validate UTF-8 encoding
            $content = mb_convert_encoding($row['content_text'], 'UTF-8', 'UTF-8');
            $chapterTitle = mb_convert_encoding($row['chapter_title'] ?? '', 'UTF-8', 'UTF-8');
            $cleanQuery = mb_convert_encoding($query, 'UTF-8', 'UTF-8');
            
            // Find all occurrences of the search term in this chapter
            $searchPositions = [];
            $offset = 0;
            while (($pos = mb_stripos($content, $cleanQuery, $offset)) !== false) {
                $searchPositions[] = $pos;
                $offset = $pos + 1; // Move past this occurrence to find the next one
                
                // Limit to prevent too many results from one chapter
                if (count($searchPositions) >= 10) break;
            }
            
            // Create a result for each occurrence
            foreach ($searchPositions as $searchPos) {
                // Check character budget before adding more results
                $remainingChars = $maxContextChars - $currentContextChars;
                if ($remainingChars <= 0 && !empty($results)) {
                    break 2; // Break out of both loops
                }
                
                $contextSize = min(100, max(50, $remainingChars / 2));
                
                // Extract context using multibyte functions
                $contextStart = max(0, $searchPos - $contextSize);
                $contextEnd = min(mb_strlen($content), $searchPos + mb_strlen($cleanQuery) + $contextSize);
                $context = mb_substr($content, $contextStart, $contextEnd - $contextStart);
                
                // Clean the context and ensure valid UTF-8
                $context = mb_convert_encoding($context, 'UTF-8', 'UTF-8');
                $context = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $context);
                
                $currentContextChars += mb_strlen($context);
                
                // Return clean context - let frontend handle highlighting
                $results[] = [
                    'type' => 'content',
                    'chapter_number' => (int)$row['chapter_number'],
                    'chapter_title' => $chapterTitle,
                    'context' => $context,
                    'character_position' => $searchPos, // Chapter-relative position in plain text
                    'relevance_score' => 1.0
                ];
            }
        }
    }
    
    return $results;
}

function searchBookNotes($userId, $bookId, $query) {
    $results = [];
    
    try {
        $sql = "
            SELECT 
                un.chapter_number,
                un.selected_text,
                un.note_text,
                un.highlight_color,
                un.character_start,
                un.character_end,
                un.created_at
            FROM user_notes un
            WHERE un.user_id = ? 
            AND un.book_id = ?
            AND (
                un.selected_text LIKE ? OR 
                un.note_text LIKE ?
            )
            ORDER BY un.chapter_number ASC, un.character_start ASC
            LIMIT 50
        ";
        
        $searchPattern = '%' . $query . '%';
        $noteResults = sqlSelect($sql, 'iiss', [$userId, $bookId, $searchPattern, $searchPattern]);
        
        foreach ($noteResults as $row) {
            // Highlight the search term in the note content
            $highlightedText = '';
            $highlightedNote = '';
            
            if ($row['selected_text'] && stripos($row['selected_text'], $query) !== false) {
                $highlightedText = str_ireplace($query, '<mark>' . $query . '</mark>', $row['selected_text']);
            }
            
            if ($row['note_text'] && stripos($row['note_text'], $query) !== false) {
                $highlightedNote = str_ireplace($query, '<mark>' . $query . '</mark>', $row['note_text']);
            }
            
            $results[] = [
                'type' => 'note',
                'chapter_number' => $row['chapter_number'],
                'chapter_title' => null, // Will be filled by frontend if needed
                'selected_text' => $highlightedText ?: $row['selected_text'],
                'note_text' => $highlightedNote ?: $row['note_text'],
                'highlight_color' => $row['highlight_color'],
                'character_position' => $row['character_start'],
                'created_at' => $row['created_at']
            ];
        }
        
    } catch (Exception $e) {
        // Log error but don't fail the search
        flog(LEVEL_ERROR, "Note search failed: " . $e->getMessage(), 'READING_INTERFACE');
    }
    
    return $results;
}

function updateReadingPosition($userId, $bookId, $data) {
    global $dblink;
    
    $startTime = microtime(true);
    flog(LEVEL_INFO, "=== updateReadingPosition CALLED === [TIMESTAMP: " . number_format($startTime, 4) . "]", 'performance');
    flog(LEVEL_INFO, "User: {$userId}, Book: {$bookId}", 'performance');
    flog(LEVEL_DEBUG, "Raw data received: " . json_encode($data), 'performance');
    flog(LEVEL_DEBUG, "DETAILED RAW CHAPTER PROGRESS: " . json_encode($data['chapter_progress'] ?? 'NOT SET'), 'pkg');
    
    $chapterNumber = $data['chapter_number'] ?? 1;
    $wordsRead = $data['words_read'] ?? 0;
    $scrollPosition = $data['scroll_position'] ?? 0;
    $readingTimeSeconds = $data['reading_time_seconds'] ?? 0;
    $chapterProgress = $data['chapter_progress'] ?? [];
    
    // Begin transaction for data consistency across multiple tables
    mysqli_begin_transaction($dblink);
    
    try {
    
    flog(LEVEL_INFO, "Chapter: {$chapterNumber}, Words: {$wordsRead}, Time: {$readingTimeSeconds}s", 'pkg');
    flog(LEVEL_INFO, "Chapter progress data count: " . count($chapterProgress), 'pkg');
    flog(LEVEL_DEBUG, "RAW CHAPTER PROGRESS DATA: " . json_encode($chapterProgress), 'pkg');
    
    // Get total words in book
    $queryStart = microtime(true);
    $totalWordsQuery = "SELECT SUM(word_count) as total_words FROM book_content WHERE book_id = ? AND content_type = 'chapter'";
    $totalWordsResult = sqlSelect($totalWordsQuery, 'i', [$bookId]);
    $totalWords = $totalWordsResult[0]['total_words'] ?? 1;
    $queryTime = (microtime(true) - $queryStart) * 1000;
    flog(LEVEL_INFO, "PERF: Total words query took " . number_format($queryTime, 2) . "ms", 'performance');
    
    // Calculate progress percentage based on words read
    $progressPercentage = min(100, ($wordsRead / $totalWords) * 100);
    
    // Get or create reading progress record - now including last_read_at for timestamp-based time calculation
    $queryStart = microtime(true);
    $existingQuery = "SELECT id, total_reading_time_minutes, words_read, last_read_at FROM user_reading_progress WHERE user_id = ? AND book_id = ?";
    $existing = sqlSelect($existingQuery, 'ii', [$userId, $bookId]);
    $queryTime = (microtime(true) - $queryStart) * 1000;
    flog(LEVEL_INFO, "PERF: User progress query took " . number_format($queryTime, 2) . "ms", 'performance');
    
    // Calculate reading time based on timestamps, not frontend timer
    $sessionReadingTime = 0;
    if (!empty($existing)) {
        $lastReadAt = $existing[0]['last_read_at'];
        if ($lastReadAt) {
            $currentTime = time();
            $lastReadTime = strtotime($lastReadAt);
            $timeSinceLastRead = $currentTime - $lastReadTime;
            
            // Only count as reading time if:
            // 1. Less than 30 minutes since last read (reasonable session continuation)
            // 2. At least 10 seconds since last read (avoid rapid fire requests)
            if ($timeSinceLastRead >= 10 && $timeSinceLastRead <= 1800) { // 10 seconds to 30 minutes
                $sessionReadingTime = min($timeSinceLastRead / 60, 30); // Cap at 30 minutes per update
                flog(LEVEL_DEBUG, "Session reading time calculated: {$sessionReadingTime} minutes (from {$timeSinceLastRead} seconds since last read)", 'reading_time');
            } else {
                flog(LEVEL_DEBUG, "Session reading time ignored: {$timeSinceLastRead} seconds since last read (outside 10s-30m range)", 'reading_time');
            }
        }
    }
    
    if (empty($existing)) {
        // Insert new record - start with 0 reading time since this is the first request
        $queryStart = microtime(true);
        $insertQuery = "INSERT INTO user_reading_progress 
                        (user_id, book_id, current_chapter_id, words_read, progress_percentage, 
                         total_reading_time_minutes, last_read_at) 
                        VALUES (?, ?, ?, ?, ?, 0, NOW())";
        
        sqlQuery($insertQuery, 'iiiid', [
            $userId, $bookId, $chapterNumber, $wordsRead, $progressPercentage
        ]);
        $queryTime = (microtime(true) - $queryStart) * 1000;
        flog(LEVEL_INFO, "PERF: Insert progress record took " . number_format($queryTime, 2) . "ms", 'performance');
        flog(LEVEL_INFO, "Created new reading progress record for user {$userId}, book {$bookId}", 'reading_time');
    } else {
        // Update existing record - use timestamp-based reading time calculation
        // Allow frontend to set words_read if it's within reasonable bounds (0 to total book words)
        if ($wordsRead >= 0 && $wordsRead <= $totalWords) {
            $newWordsRead = $wordsRead;
        } else {
            // Keep existing value if frontend sends unreasonable data
            $newWordsRead = $existing[0]['words_read'];
        }
        
        // Add calculated session time to existing total (instead of using frontend timer)
        $newTotalTime = $existing[0]['total_reading_time_minutes'] + $sessionReadingTime;
        $newProgressPercentage = min(100, ($newWordsRead / $totalWords) * 100);
        
        flog(LEVEL_INFO, "Reading time update: existing={$existing[0]['total_reading_time_minutes']}min + session={$sessionReadingTime}min = {$newTotalTime}min", 'reading_time');
        
        $queryStart = microtime(true);
        $updateQuery = "UPDATE user_reading_progress 
                        SET current_chapter_id = ?, words_read = ?, progress_percentage = ?,
                            total_reading_time_minutes = ?, last_read_at = NOW()
                        WHERE user_id = ? AND book_id = ?";
        
        sqlQuery($updateQuery, 'iidiii', [
            $chapterNumber, $newWordsRead, $newProgressPercentage, $newTotalTime, $userId, $bookId
        ]);
        $queryTime = (microtime(true) - $queryStart) * 1000;
        flog(LEVEL_INFO, "PERF: Update progress record took " . number_format($queryTime, 2) . "ms", 'performance');
    }
    
    // PERFORMANCE OPTIMIZATION: Process per-chapter progress data using batch operations
    $completedChapters = [];
    flog(LEVEL_INFO, "Processing chapter progress data. Total chapters: " . count($chapterProgress), 'pkg');
    
    if (!empty($chapterProgress)) {
        // Build batch upsert query to handle all chapters at once
        $batchValues = [];
        $batchTypes = '';
        $batchParams = [];
        
        flog(LEVEL_DEBUG, "BATCH PROCESSING START: Total chapter progress items = " . count($chapterProgress), 'pkg');
        
        foreach ($chapterProgress as $chapterData) {
            flog(LEVEL_DEBUG, "CHAPTER LOOP DEBUG: Processing chapter data: " . json_encode($chapterData), 'pkg');
            $chapterNum = $chapterData['chapter_number'] ?? null;
            $chapterWordsRead = $chapterData['words_read'] ?? 0;
            $chapterProgressPercentage = $chapterData['progress_percentage'] ?? 0.0;
            $chapterReadingTimeMinutes = $chapterData['reading_time_minutes'] ?? 0;
            // Use explicit is_completed flag from frontend, with 80% fallback if not provided
            $isCompleted = isset($chapterData['is_completed']) ? 
                (bool)$chapterData['is_completed'] : 
                ($chapterProgressPercentage >= 80); // 80% fallback threshold
            $isCompleted = $isCompleted ? 1 : 0; // Convert to integer for database
            
            flog(LEVEL_DEBUG, "CHAPTER LOOP DEBUG: chapterNum={$chapterNum}, wordsRead={$chapterWordsRead}, progress={$chapterProgressPercentage}%", 'pkg');
            
            if ($chapterNum) {
                $batchValues[] = "(?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $batchTypes .= 'iiiidiiss'; // 9 characters per chapter
                $currentTimestamp = date('Y-m-d H:i:s');
                
                flog(LEVEL_DEBUG, "BATCH TYPES DEBUG: Current types length after chapter {$chapterNum}: " . strlen($batchTypes), 'pkg');
                $batchParams = array_merge($batchParams, [
                    $userId, $bookId, $chapterNum, $chapterWordsRead, $chapterProgressPercentage,
                    $isCompleted, $chapterReadingTimeMinutes, $currentTimestamp, $currentTimestamp
                ]);
                
                if ($isCompleted) {
                    $completedChapters[] = $chapterNum;
                }
                
                flog(LEVEL_DEBUG, "Chapter {$chapterNum}: progress={$chapterProgressPercentage}%, words={$chapterWordsRead}, completed=" . ($isCompleted ? 'YES' : 'NO'), 'pkg');
            }
        }
        
        if (!empty($batchValues)) {
            $queryStart = microtime(true);
            
            // CRITICAL FIX: Always rebuild batch types string to ensure correctness
            $chaptersCount = count($batchValues);
            $expectedTypesLength = count($batchParams);
            $actualTypesLength = strlen($batchTypes);
            
            // Force rebuild types string for consistency
            $correctBatchTypes = str_repeat('iiiidiiss', $chaptersCount);
            
            if ($actualTypesLength !== $expectedTypesLength || $batchTypes !== $correctBatchTypes) {
                flog(LEVEL_ERROR, "TYPES ISSUE DETECTED: Expected {$expectedTypesLength} types, got {$actualTypesLength}. Original: '{$batchTypes}', Correct: '{$correctBatchTypes}'", 'pkg');
                $batchTypes = $correctBatchTypes;
                flog(LEVEL_DEBUG, "FIXED TYPES: {$chaptersCount} chapters × 9 = " . strlen($batchTypes) . " characters: '{$batchTypes}'", 'pkg');
            } else {
                flog(LEVEL_DEBUG, "TYPES OK: {$chaptersCount} chapters, {$expectedTypesLength} params, {$actualTypesLength} types: '{$batchTypes}'", 'pkg');
            }
            
            // DEBUG: Log parameter counts for debugging
            flog(LEVEL_DEBUG, "BATCH DEBUG: batch values count=" . count($batchValues) . ", batch types length=" . strlen($batchTypes) . ", batch params count=" . count($batchParams), 'pkg');
            flog(LEVEL_DEBUG, "BATCH DEBUG: types='" . $batchTypes . "'", 'pkg');
            flog(LEVEL_DEBUG, "BATCH DEBUG: params=" . json_encode($batchParams), 'pkg');
            flog(LEVEL_DEBUG, "BATCH DEBUG: batchValues array=" . json_encode($batchValues), 'pkg');
            flog(LEVEL_DEBUG, "BATCH DEBUG: imploded VALUES=" . implode(', ', $batchValues), 'pkg');
            
            // Single batch upsert query replaces 38+ individual queries with 1 query
            // Use traditional INSERT ... ON DUPLICATE KEY UPDATE for better compatibility with auto-generated columns
            $batchUpsertQuery = "INSERT INTO user_chapter_progress 
                               (user_id, book_id, chapter_number, words_read, progress_percentage, 
                                is_completed, reading_time_minutes, first_read_at, last_read_at) 
                               VALUES " . implode(', ', $batchValues) . "
                               ON DUPLICATE KEY UPDATE
                                   words_read = GREATEST(user_chapter_progress.words_read, VALUES(words_read)),
                                   progress_percentage = GREATEST(user_chapter_progress.progress_percentage, VALUES(progress_percentage)),
                                   is_completed = GREATEST(user_chapter_progress.is_completed, VALUES(is_completed)),
                                   reading_time_minutes = user_chapter_progress.reading_time_minutes + VALUES(reading_time_minutes),
                                   last_read_at = VALUES(last_read_at)";
            
            flog(LEVEL_DEBUG, "FINAL SQL QUERY: " . $batchUpsertQuery, 'pkg');
            flog(LEVEL_DEBUG, "FINAL PARAMS COUNT: " . count($batchParams) . " vs TYPES LENGTH: " . strlen($batchTypes), 'pkg');
            flog(LEVEL_DEBUG, "FINAL TYPES STRING: '" . $batchTypes . "'", 'pkg');
            flog(LEVEL_DEBUG, "FINAL PARAMS ARRAY: " . json_encode($batchParams), 'pkg');
            
            try {
                sqlQuery($batchUpsertQuery, $batchTypes, $batchParams);
                flog(LEVEL_DEBUG, "SQL QUERY SUCCESS: Batch insert completed successfully", 'pkg');
            } catch (Exception $e) {
                flog(LEVEL_ERROR, "SQL QUERY FAILED: " . $e->getMessage(), 'pkg');
                flog(LEVEL_ERROR, "FAILED QUERY DETAILS: VALUES=" . count($batchValues) . ", TYPES='" . $batchTypes . "' (" . strlen($batchTypes) . " chars), PARAMS=" . count($batchParams), 'pkg');
                throw $e; // Re-throw to maintain original error handling
            }
            $queryTime = (microtime(true) - $queryStart) * 1000;
            flog(LEVEL_INFO, "PERF: Batch chapter progress upsert took " . number_format($queryTime, 2) . "ms for " . count($batchValues) . " chapters", 'performance');
            flog(LEVEL_INFO, "PERFORMANCE: Batch updated " . count($batchValues) . " chapter records in 1 query (was " . (count($batchValues) * 2) . " queries)", 'pkg');
        }
    }
    
    // Update the main user_reading_progress table with aggregated data from chapters
    $queryStart = microtime(true);
    updateOverallProgressFromChapters($userId, $bookId);
    $queryTime = (microtime(true) - $queryStart) * 1000;
    flog(LEVEL_INFO, "PERF: updateOverallProgressFromChapters took " . number_format($queryTime, 2) . "ms", 'performance');
    
    // PKG Integration: Queue PKG processing jobs for async execution (PERFORMANCE OPTIMIZATION)
    $pkgStartTime = microtime(true);
    // PKG processing has been removed - no longer queuing jobs
    $queuedJobs = 0;
    try {
        flog(LEVEL_INFO, "PKG queue integration disabled (obsolete)", 'pkg');

        if (!empty($completedChapters)) {
            flog(LEVEL_INFO, "Skipping PKG processing for " . count($completedChapters) . " completed chapters", 'pkg');
        }
        
        $pkgTotalTime = (microtime(true) - $pkgStartTime) * 1000;
        flog(LEVEL_INFO, "PERF: PKG job queuing took " . number_format($pkgTotalTime, 2) . "ms (was 4000+ ms synchronous)", 'performance');
        flog(LEVEL_INFO, "=== PKG QUEUE INTEGRATION COMPLETE === Jobs queued: {$queuedJobs}", 'queue');
        
    } catch (Exception $e) {
        // Log PKG queue error but don't fail the progress update
        $pkgTotalTime = (microtime(true) - $pkgStartTime) * 1000;
        flog(LEVEL_INFO, "PERF: PKG job queuing failed after " . number_format($pkgTotalTime, 2) . "ms", 'performance');
        flog(LEVEL_ERROR, "PKG job queuing failed: " . $e->getMessage(), 'queue');
        flog(LEVEL_ERROR, "Stack trace: " . $e->getTraceAsString(), 'queue');
    }
    
        // Commit transaction if all operations succeeded
        mysqli_commit($dblink);
        
        $totalTime = (microtime(true) - $startTime) * 1000;
        flog(LEVEL_INFO, "PERF: *** TOTAL updateReadingPosition took " . number_format($totalTime, 2) . "ms ***", 'performance');
        
        return [
            'message' => 'Reading position updated successfully',
            'words_read' => $wordsRead,
            'progress_percentage' => $progressPercentage,
            'completed_chapters' => $completedChapters,
            'execution_time_ms' => round($totalTime, 2)
        ];
        
    } catch (Exception $e) {
        // Rollback transaction on any error
        mysqli_rollback($dblink);
        throw $e;
    }
}

function updateOverallProgressFromChapters($userId, $bookId) {
    global $dblink;
    
    try {
        // Begin transaction for data consistency
        mysqli_begin_transaction($dblink);
        
        // Get aggregated data from user_chapter_progress table
        $queryStart = microtime(true);
        $aggregateQuery = "SELECT 
                            SUM(words_read) as total_words_read,
                            SUM(reading_time_minutes) as total_reading_time,
                            COUNT(DISTINCT chapter_number) as chapters_started,
                            COUNT(CASE WHEN is_completed = 1 THEN 1 END) as chapters_completed,
                            MAX(chapter_number) as highest_chapter,
                            MAX(last_read_at) as last_chapter_read_at
                           FROM user_chapter_progress 
                           WHERE user_id = ? AND book_id = ?";
        
        $aggregateResult = sqlSelect($aggregateQuery, 'ii', [$userId, $bookId]);
        $queryTime = (microtime(true) - $queryStart) * 1000;
        flog(LEVEL_INFO, "PERF: Chapter aggregate query took " . number_format($queryTime, 2) . "ms", 'performance');
        
        if (empty($aggregateResult) || !$aggregateResult[0]['total_words_read']) {
            mysqli_commit($dblink); // Commit empty transaction
            return; // No chapter progress data to aggregate
        }
        
        $aggregateData = $aggregateResult[0];
        
        // Get total words in book for progress percentage calculation
        $queryStart = microtime(true);
        $totalWordsQuery = "SELECT SUM(word_count) as total_words FROM book_content WHERE book_id = ? AND content_type = 'chapter'";
        $totalWordsResult = sqlSelect($totalWordsQuery, 'i', [$bookId]);
        $totalWords = $totalWordsResult[0]['total_words'] ?? 1;
        $queryTime = (microtime(true) - $queryStart) * 1000;
        flog(LEVEL_INFO, "PERF: Total words query (overall) took " . number_format($queryTime, 2) . "ms", 'performance');
        
        // Calculate overall progress percentage
        $overallProgress = min(100, ($aggregateData['total_words_read'] / $totalWords) * 100);
        
        // Check if main progress record exists
        $queryStart = microtime(true);
        $existingMainQuery = "SELECT id, reading_session_count FROM user_reading_progress WHERE user_id = ? AND book_id = ?";
        $existingMain = sqlSelect($existingMainQuery, 'ii', [$userId, $bookId]);
        $queryTime = (microtime(true) - $queryStart) * 1000;
        flog(LEVEL_INFO, "PERF: Main progress record check took " . number_format($queryTime, 2) . "ms", 'performance');
        
        if (empty($existingMain)) {
            // Insert new main progress record
            $insertMainQuery = "INSERT INTO user_reading_progress 
                               (user_id, book_id, current_chapter_id, words_read, progress_percentage, 
                                total_reading_time_minutes, reading_session_count, last_read_at) 
                               VALUES (?, ?, ?, ?, ?, ?, 1, ?)";
            
            sqlQuery($insertMainQuery, 'iiiidis', [
                $userId, $bookId, $aggregateData['highest_chapter'], 
                $aggregateData['total_words_read'], $overallProgress,
                $aggregateData['total_reading_time'], $aggregateData['last_chapter_read_at']
            ]);
        } else {
            // Update existing main progress record - preserve timestamp-based reading time
            // Only update aggregated fields, keep the timestamp-based total_reading_time_minutes
            $updateMainQuery = "UPDATE user_reading_progress 
                               SET current_chapter_id = ?, words_read = ?, progress_percentage = ?,
                                   last_read_at = ?
                               WHERE user_id = ? AND book_id = ?";
            
            sqlQuery($updateMainQuery, 'iidsii', [
                $aggregateData['highest_chapter'], $aggregateData['total_words_read'], 
                $overallProgress, $aggregateData['last_chapter_read_at'], $userId, $bookId
            ]);
            
            flog(LEVEL_DEBUG, "Preserved timestamp-based reading time during chapter aggregation for user {$userId}, book {$bookId}", 'reading_time');
        }
        
        // Commit transaction if all operations succeeded
        mysqli_commit($dblink);
        
    } catch (Exception $e) {
        // Rollback transaction on any error
        mysqli_rollback($dblink);
        throw $e;
    }
}

function getChapterProgressDetails($userId, $bookId) {
    // Get detailed chapter progress data
    $chapterProgressQuery = "SELECT cp.chapter_number, cp.words_read, cp.progress_percentage, 
                            cp.is_completed, cp.reading_time_minutes, cp.first_read_at, cp.last_read_at,
                            bc.word_count as total_chapter_words
                            FROM user_chapter_progress cp
                            LEFT JOIN book_content bc ON cp.book_id = bc.book_id 
                                AND cp.chapter_number = bc.chapter_number 
                                AND bc.content_type = 'chapter'
                            WHERE cp.user_id = ? AND cp.book_id = ?
                            ORDER BY cp.chapter_number";
    
    $chapterProgress = sqlSelect($chapterProgressQuery, 'ii', [$userId, $bookId]);
    
    return [
        'chapter_progress' => $chapterProgress ?: [],
        'total_chapters_started' => count($chapterProgress)
    ];
}

/**
 * Get total book words and per-chapter word counts for progress rings
 */
function getProgressMeta($userId, $bookId) {
    $query = "SELECT chapter_number, word_count
              FROM book_content
              WHERE book_id = ? AND content_type = 'chapter'
              ORDER BY chapter_number";
    $rows = sqlSelect($query, 'i', [$bookId]);

    $totalWords = 0;
    foreach ($rows as $row) {
        $totalWords += (int)($row['word_count'] ?? 0);
    }

    return [
        'total_words' => $totalWords,
        'chapter_word_counts' => $rows
    ];
}

/**
 * Get user's reading pace level from their goals
 */
function getUserReadingPace($userId) {
    $paceQuery = "SELECT ug.pace_level 
                  FROM user_goals ug 
                  JOIN goal_types gt ON ug.goal_type_id = gt.id 
                  WHERE ug.user_id = ? AND gt.category = 'reading' AND ug.is_active = 1 
                  ORDER BY ug.updated_at DESC 
                  LIMIT 1";
    
    $result = sqlSelect1($paceQuery, 'i', [$userId]);
    return $result ? (int)$result['pace_level'] : 3; // Default to medium pace
}

/**
 * Calculate adjusted reading speed based on user preferences and actual performance
 */
function calculateAdjustedReadingSpeed($wordsRead, $timeMinutes, $userPaceLevel) {
    if ($timeMinutes <= 0) {
        return 0;
    }
    
    // Calculate base reading speed (words per minute)
    $baseWpm = $wordsRead / $timeMinutes;
    
    // Adjust based on user pace preference
    // Pace levels: 1 = Slow & Thorough, 2 = Slow, 3 = Medium, 4 = Fast, 5 = Fast & Efficient
    $paceMultipliers = [
        1 => 0.7,  // Slow & Thorough: 70% of base speed
        2 => 0.85, // Slow: 85% of base speed  
        3 => 1.0,  // Medium: 100% of base speed
        4 => 1.15, // Fast: 115% of base speed
        5 => 1.3   // Fast & Efficient: 130% of base speed
    ];
    
    $multiplier = $paceMultipliers[$userPaceLevel] ?? 1.0;
    $adjustedWpm = $baseWpm * $multiplier;
    
    // Apply reasonable bounds (50-1000 WPM)
    return max(50, min(1000, round($adjustedWpm)));
}

/**
 * Get EPUB source file to chapter mapping for robust internal link resolution
 */
function getEpubSourceMap($bookId) {
    // Get all chapter HTML content paths
    $query = "SELECT chapter_number, html_content_path FROM book_content 
              WHERE book_id = ? AND content_type = 'chapter' AND html_content_path IS NOT NULL
              ORDER BY chapter_number";
    
    $chapters = sqlSelect($query, 'i', [$bookId]);
    
    $sourceMap = [];
    
    foreach ($chapters as $chapter) {
        $htmlPath = $chapter['html_content_path'];
        $chapterNumber = $chapter['chapter_number'];
        
        // Construct full path - paths in DB are relative to /var/www/html/books/
        $fullPath = '/var/www/html/books/' . $htmlPath;
        
        if (!file_exists($fullPath)) {
            continue;
        }
        
        // Extract the original EPUB source files from the HTML content
        $htmlContent = file_get_contents($fullPath);
        
        // Look for data-epub-source attributes in the content
        if (preg_match_all('/data-epub-source="([^"]+)"/', $htmlContent, $matches)) {
            $epubSources = array_unique($matches[1]);
            
            foreach ($epubSources as $epubSource) {
                // Map both the full source path and basename
                $sourceMap[$epubSource] = $chapterNumber;
                $sourceMap[basename($epubSource)] = $chapterNumber;
            }
        }
        
        // Also add mapping based on the HTML file path itself
        $pathBasename = basename($htmlPath, '.html');
        $sourceMap[$pathBasename] = $chapterNumber;
        
        // Extract the chapter filename pattern from path
        if (preg_match('/chapter_(\d+)\.html$/', $htmlPath, $matches)) {
            $sourceMap["chapter_{$matches[1]}"] = $chapterNumber;
        }
    }
    
    return [
        'source_map' => $sourceMap,
        'total_sources' => count($sourceMap)
    ];
}

/**
 * Find which chapter contains a specific anchor
 * Used for TOC navigation to locate the correct chapter for anchor links
 */
function findAnchorChapter($bookId, $anchor) {
    // Get all chapters for this book
    $query = "SELECT bc.chapter_number, bc.html_content_path, bc.chapter_title
              FROM book_content bc
              WHERE bc.book_id = ? AND bc.content_type = 'chapter' AND bc.html_content_path IS NOT NULL
              ORDER BY bc.chapter_number";
    
    $chapters = sqlSelect($query, 'i', [$bookId]);
    
    if (empty($chapters)) {
        throw new Exception('No chapters found for this book');
    }
    
    // Search through each chapter's HTML file for the anchor
    foreach ($chapters as $chapter) {
        $htmlPath = '/var/www/html/books/' . $chapter['html_content_path'];
        
        // Check if the HTML file exists
        if (!file_exists($htmlPath)) {
            continue;
        }
        
        // Read the HTML content and search for the anchor
        $htmlContent = file_get_contents($htmlPath);
        if ($htmlContent === false) {
            continue;
        }
        
        // Look for the anchor in various formats:
        // 1. <a id="anchor-name"
        // 2. id="anchor-name" 
        // 3. data-chapter-anchor="anchor-name"
        $anchorPatterns = [
            '/id\s*=\s*["\']' . preg_quote($anchor, '/') . '["\']/',
            '/data-chapter-anchor\s*=\s*["\']' . preg_quote($anchor, '/') . '["\']/',
            '/<a[^>]+id\s*=\s*["\']' . preg_quote($anchor, '/') . '["\']/'
        ];
        
        foreach ($anchorPatterns as $pattern) {
            if (preg_match($pattern, $htmlContent)) {
                return [
                    'found' => true,
                    'chapter_number' => $chapter['chapter_number'],
                    'chapter_title' => $chapter['chapter_title'],
                    'html_path' => $chapter['html_content_path'],
                    'anchor' => $anchor
                ];
            }
        }
    }
    
    // Anchor not found in any chapter
    return [
        'found' => false,
        'anchor' => $anchor,
        'message' => "Anchor '{$anchor}' not found in any chapter"
    ];
}

/**
 * List current reading objectives for a user and book
 * MySQL is the system of record - no microservice sync needed
 */
function listReadingObjectives($userId, $bookId) {
    // TODO: Implement reading objectives list from MySQL
    // This was previously calling pyri-chat microservice (now deprecated)
    return ['objectives' => []];
}

/**
 * Generate new reading objective using chat microservice
 * Optionally accepts user message for adjustment
 */
function generateReadingObjective($userId, $bookId, $message = '', $chapterNumber = null) {
    try {
        global $book;

        // Create Guzzle client with extended timeout for AI service
        $httpClient = new GuzzleHttp\Client([
            'timeout' => 180, // 3 minutes
            'connect_timeout' => 10
        ]);

        // Get current reading progress
        $progress = getCurrentReadingProgressData($userId, $bookId);
        $chapterProgress = getChapterProgressArray($userId, $bookId);

        // Prefer frontend-provided chapter_number (authoritative - user's actual reading position)
        $currentChapterId = $chapterNumber ? (int)$chapterNumber : (int)($progress['current_chapter_id'] ?? 1);

        // Fallback book metadata if not present in scope
        if (empty($book)) {
            $bookQuery = "SELECT id, title, author, description FROM books WHERE id = ? LIMIT 1";
            $bookResult = sqlSelect($bookQuery, 'i', [$bookId]);
            $book = $bookResult[0] ?? [];
        }

        $chapterProgressPayload = array_map(function($entry) {
            return [
                'chapter_number' => (int)($entry['chapter_number'] ?? $entry['chapter'] ?? 0),
                'progress_percentage' => (int)($entry['progress_percentage'] ?? $entry['progress'] ?? 0),
            ];
        }, $chapterProgress ?: []);

        $payload = [
            'user_id' => (int)$userId,
            'book_id' => (int)$bookId,
            'book_title' => $book['title'] ?? '',
            'book_author' => $book['author'] ?? '',
            'book_description' => $book['description'] ?? null,
            'current_chapter_id' => $currentChapterId,
            'current_chapter_title' => $progress['current_chapter_title'] ?? '',
            'current_reading_position' => (int)($progress['reading_position'] ?? 0),
            'chapter_progress' => $chapterProgressPayload,
            'user_message' => $message ?: null,
        ];

        $objectiveUrl = rtrim(DSPY_SERVICE_URL, '/') . '/dspy/objective-inference';
        $response = $httpClient->post($objectiveUrl, [
            'headers' => ['Content-Type' => 'application/json'],
            'json' => $payload,
        ]);

        $responseBody = json_decode((string)$response->getBody(), true);
        if (!is_array($responseBody) || empty($responseBody['objective'])) {
            throw new Exception('Objective inference returned empty response');
        }

        return [
            'objective' => $responseBody['objective'],
            'objectiveId' => null // ID is managed by microservice, not returned in response
        ];
    } catch (Exception $e) {
        flog(LEVEL_ERROR, "Failed to generate objective for user $userId, book $bookId: " . $e->getMessage(), 'reading_interface');
        throw new Exception('Failed to generate reading objective: ' . $e->getMessage());
    }
}

/**
 * Approve last generated objective
 */
function approveReadingObjective($userId, $bookId, $objectiveText = null) {
    // TODO: Implement objective approval in MySQL
    // This was previously calling pyri-chat microservice (now deprecated)
    return ['message' => 'Objective approval not yet implemented'];
}

/**
 * Complete reading session and get summary
 */
function completeReadingSession($userId, $bookId) {
    require_once __DIR__ . '/../components/journey2/SessionService.php';

    $pdo = getDbConnection();

    // Find active J2 session (getActiveSession is private, so query directly)
    $stmt = $pdo->prepare("
        SELECT id, chapter_id FROM journey2_sessions
        WHERE user_id = :user_id AND book_id = :book_id
        AND status IN ('initializing', 'preparing', 'ready', 'active')
        ORDER BY created_at DESC LIMIT 1
    ");
    $stmt->execute(['user_id' => $userId, 'book_id' => $bookId]);
    $session = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$session) {
        return ['summary' => 'No active reading session found'];
    }

    $sessionService = new \Pyri\Journey2\SessionService($pdo);
    try {
        $result = $sessionService->endSession(
            $session['id'],
            [],  // transcript — empty is valid
            [],  // lattice snapshot — empty is valid
            0    // duration — calculated from timestamps
        );

        // Format summary for frontend display
        $summaryText = 'Reading session completed.';
        if ($result['summary'] && isset($result['summary']['overall_assessment'])) {
            $summaryText = $result['summary']['overall_assessment'];
        }

        return [
            'summary' => $summaryText,
            'status' => $result['status'],
        ];
    } catch (\Exception $e) {
        flog(LEVEL_ERROR, "Session completion failed: " . $e->getMessage(), 'api');
        return ['summary' => 'Session completed (summary unavailable)', 'status' => 'completed'];
    }
}

/**
 * Get reading summary history
 */
function getReadingSummaryHistory($userId, $bookId, $limit = 10) {
    // TODO: Implement summary history from MySQL
    // This was previously calling pyri-chat microservice (now deprecated)
    return ['summaries' => []];
}

/**
 * Update existing reading objective text
 */
function updateReadingObjective($userId, $objectiveId, $objectiveText) {
    // TODO: Implement objective update in MySQL
    // This was previously calling pyri-chat microservice (now deprecated)
    return ['objective' => $objectiveText, 'message' => 'Objective update not yet implemented'];
}

/**
 * Create a new reading objective manually
 */
function createReadingObjective($userId, $bookId, $objectiveText) {
    // TODO: Implement objective creation in MySQL
    // This was previously calling pyri-chat microservice (now deprecated)
    return ['objective' => $objectiveText, 'message' => 'Objective creation not yet implemented'];
}

/**
 * Delete a reading objective
 */
function deleteReadingObjective($userId, $objectiveId) {
    // TODO: Implement objective deletion in MySQL
    // This was previously calling pyri-chat microservice (now deprecated)
    return ['message' => 'Objective deletion not yet implemented'];
}

/**
 * Get current reading progress details for objectives generation
 */
function getCurrentReadingProgressData($userId, $bookId) {
    $query = "SELECT current_chapter_id, reading_position, progress_percentage
              FROM user_reading_progress
              WHERE user_id = ? AND book_id = ?";

    $result = sqlSelect($query, 'ii', [$userId, $bookId]);
    return $result[0] ?? [
        'current_chapter_id' => 1,
        'reading_position' => 0,
        'progress_percentage' => 0
    ];
}

/**
 * Get chapter progress as array
 */
function getChapterProgressArray($userId, $bookId) {
    $query = "SELECT chapter_number, progress_percentage, is_completed
              FROM user_chapter_progress
              WHERE user_id = ? AND book_id = ?
              ORDER BY chapter_number";

    $progressData = sqlSelect($query, 'ii', [$userId, $bookId]);

    if (empty($progressData)) {
        return [];
    }

    return array_map(function($row) {
        return [
            'chapter_number' => (int)$row['chapter_number'],
            'progress_percentage' => (float)$row['progress_percentage']
        ];
    }, $progressData);
}

?>
