<?php

header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

include __DIR__ . '/../config/config.inc.php';
include __DIR__ . '/shared/db.inc.php';
require_once __DIR__ . '/shared/jwt-auth.inc.php';
require_once __DIR__ . '/shared/transaction_helpers.php';

$response = ['success' => false, 'message' => '', 'data' => []];

// Constants for book age calculation
define('NEW_BOOK_MONTHS', 3);

// Get authenticated user ID - requires valid authentication
$userId = JWTAuth::requireAuth();

try {
    $action = $_GET['action'] ?? '';
    $method = $_SERVER['REQUEST_METHOD'];
    
    switch ($action) {
        case 'list':
            if ($method === 'GET') {
                $page = max(1, (int)($_GET['page'] ?? 1));
                $limit = min(20, max(8, (int)($_GET['limit'] ?? 8)));
                $offset = ($page - 1) * $limit;
                
                // Filters
                $typeFilter = $_GET['type'] ?? 'all'; // all, books, articles, etc.
                $typesFilter = $_GET['types'] ?? ''; // Handle multiple types for checkbox filtering
                
                // Handle multiple types - can be comma-separated string or array
                if (is_array($typesFilter)) {
                    $typesFilter = array_filter($typesFilter); // Remove empty values
                } else if (!empty($typesFilter)) {
                    // If comma-separated string, split it into array
                    $typesFilter = array_filter(explode(',', $typesFilter));
                } else {
                    $typesFilter = [];
                }
                
                $genreFilter = $_GET['genre'] ?? '';
                
                // Handle multiple genres - can be comma-separated string or array
                if (is_array($genreFilter)) {
                    $genreFilter = array_filter($genreFilter); // Remove empty values
                } else if (!empty($genreFilter)) {
                    // If comma-separated string, split it into array
                    $genreFilter = array_filter(explode(',', $genreFilter));
                } else {
                    $genreFilter = [];
                }
                $authorFilter = $_GET['author'] ?? '';
                $ratingFilter = $_GET['rating'] ?? '';
                $formatFilter = $_GET['format'] ?? '';
                
                // Sorting
                $sortBy = $_GET['sort'] ?? 'upload_date';
                $sortDir = strtoupper($_GET['dir'] ?? 'DESC');
                
                if (!in_array($sortDir, ['ASC', 'DESC'])) {
                    $sortDir = 'DESC';
                }
                
                // Valid sort columns
                $sortColumns = [
                    'title' => 'b.title',
                    'author' => 'b.author',
                    'upload_date' => 'b.upload_date',
                    'rating' => 'b.rating',
                    'last_read' => 'urp.last_read_at'
                ];
                
                $sortColumn = $sortColumns[$sortBy] ?? 'b.upload_date';
                
                // Base query - only books user has access to (exclude soft-deleted books)
                $baseQuery = "FROM books b
                             INNER JOIN user_book_access uba ON b.id = uba.book_id
                             LEFT JOIN genres g ON b.genre_id = g.id
                             LEFT JOIN user_reading_progress urp ON b.id = urp.book_id AND urp.user_id = ?
                             WHERE uba.user_id = ? AND uba.access_type IN ('owner', 'purchased') AND uba.deleted_at IS NULL";
                
                $params = [$userId, $userId];
                $types = 'ii';
                
                // Apply filters
                // Handle multiple types filter (checkbox list)
                if (!empty($typesFilter)) {
                    $typeConditions = [];
                    foreach ($typesFilter as $type) {
                        switch ($type) {
                            case 'book':
                                $typeConditions[] = "b.format IN ('epub', 'mobi', 'azw3')";
                                break;
                            case 'article':
                                $typeConditions[] = "b.category = 'article'";
                                break;
                            case 'pdf':
                                $typeConditions[] = "b.format = 'pdf'";
                                break;
                        }
                    }
                    if (!empty($typeConditions)) {
                        $baseQuery .= " AND (" . implode(' OR ', $typeConditions) . ")";
                    }
                } else if ($typeFilter !== 'all') {
                    // Handle single type filter (legacy support)
                    switch ($typeFilter) {
                        case 'books':
                            $baseQuery .= " AND b.format IN ('epub', 'mobi', 'azw3', 'pdf')";
                            break;
                        case 'articles':
                            $baseQuery .= " AND b.category = 'article'";
                            break;
                        case 'pdf':
                            $baseQuery .= " AND b.format = 'pdf'";
                            break;
                    }
                }
                
                if (!empty($genreFilter)) {
                    $placeholders = str_repeat('?,', count($genreFilter) - 1) . '?';
                    $baseQuery .= " AND g.name IN ($placeholders)";
                    foreach ($genreFilter as $genre) {
                        $params[] = $genre;
                        $types .= 's';
                    }
                }
                
                if (!empty($authorFilter)) {
                    $baseQuery .= " AND b.author LIKE ?";
                    $params[] = '%' . $authorFilter . '%';
                    $types .= 's';
                }
                
                if (!empty($ratingFilter)) {
                    $baseQuery .= " AND b.rating >= ?";
                    $params[] = (float)$ratingFilter;
                    $types .= 'd';
                }
                
                if (!empty($formatFilter)) {
                    $baseQuery .= " AND b.format = ?";
                    $params[] = $formatFilter;
                    $types .= 's';
                }
                
                // Get total count
                $countQuery = "SELECT COUNT(DISTINCT b.id) as total " . $baseQuery;
                $countResult = sqlSelect1($countQuery, $types, $params);
                $total = $countResult['total'] ?? 0;
                
                // Get book IDs with pagination
                $listQuery = "SELECT DISTINCT b.id, $sortColumn " . $baseQuery . " 
                             ORDER BY $sortColumn $sortDir 
                             LIMIT ? OFFSET ?";
                $params[] = $limit;
                $params[] = $offset;
                $types .= 'ii';
                
                $books = sqlSelect($listQuery, $types, $params);
                $bookIds = array_column($books, 'id');
                
                $response['success'] = true;
                $response['data'] = [
                    'book_ids' => $bookIds,
                    'pagination' => [
                        'current_page' => $page,
                        'per_page' => $limit,
                        'total' => $total,
                        'total_pages' => ceil($total / $limit)
                    ],
                    'filters' => [
                        'type' => $typeFilter,
                        'types' => $typesFilter,
                        'genre' => $genreFilter,
                        'author' => $authorFilter,
                        'rating' => $ratingFilter,
                        'format' => $formatFilter
                    ],
                    'sorting' => [
                        'column' => $sortBy,
                        'direction' => $sortDir
                    ]
                ];
            }
            break;
            
        case 'upload':
            if ($method === 'POST') {
                $title = $_POST['title'] ?? '';
                $author = $_POST['author'] ?? '';
                $genre = $_POST['genre'] ?? '';
                $description = $_POST['description'] ?? '';
                
                if (!empty($title) && isset($_FILES['book_file'])) {
                    $file = $_FILES['book_file'];
                    $fileExt = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

                    // For EPUB files, extract metadata first to check for duplicates
                    $extractedMetadata = null;
                    if ($fileExt === 'epub') {
                        try {
                            require_once __DIR__ . '/../components/parsers/robust/RobustEpubParser.php';
                            $epubParser = new RobustEpubParser();
                            $extractedMetadata = $epubParser->extractMetadataFromFile($file['tmp_name']);

                            // Use extracted metadata for duplicate checking if available
                            if (!empty($extractedMetadata['title'])) {
                                $title = is_array($extractedMetadata['title']) ? $extractedMetadata['title'][0] : $extractedMetadata['title'];
                            }
                            if (!empty($extractedMetadata['author']) || !empty($extractedMetadata['creator'])) {
                                $author = !empty($extractedMetadata['author'])
                                    ? (is_array($extractedMetadata['author']) ? $extractedMetadata['author'][0] : $extractedMetadata['author'])
                                    : (is_array($extractedMetadata['creator']) ? $extractedMetadata['creator'][0] : $extractedMetadata['creator']);
                            }

                            flog(LEVEL_INFO, "Extracted metadata for duplicate check - Title: '$title', Author: '$author'", 'library');
                        } catch (Exception $e) {
                            flog(LEVEL_WARNING, "Failed to extract EPUB metadata for duplicate check: " . $e->getMessage(), 'library');
                            // Continue with user-provided title/author
                        }
                    }

                    // For PDF files, extract metadata from PDF info dictionary
                    if ($fileExt === 'pdf') {
                        try {
                            $pdfContent = file_get_contents($file['tmp_name'], false, null, 0, 65536);
                            if ($pdfContent !== false) {
                                $extractedTitle = '';
                                $extractedAuthor = '';

                                // Extract from PDF info dictionary - parenthesized strings
                                if (preg_match('/\/Author\s*\(([^)]+)\)/', $pdfContent, $matches)) {
                                    $extractedAuthor = trim($matches[1]);
                                }
                                if (preg_match('/\/Title\s*\(([^)]+)\)/', $pdfContent, $matches)) {
                                    $extractedTitle = trim($matches[1]);
                                }

                                // Also try hex-encoded strings: /Author <hex> (for UTF-16 encoded metadata)
                                if (empty($extractedAuthor) && preg_match('/\/Author\s*<([0-9A-Fa-f]+)>/', $pdfContent, $matches)) {
                                    if (strlen($matches[1]) % 2 === 0 && ctype_xdigit($matches[1])) {
                                        $hexDecoded = hex2bin($matches[1]);
                                        if ($hexDecoded !== false) {
                                            // Remove null bytes from UTF-16 encoding
                                            $extractedAuthor = str_replace("\x00", '', $hexDecoded);
                                            $extractedAuthor = trim($extractedAuthor);
                                        }
                                    }
                                }
                                if (empty($extractedTitle) && preg_match('/\/Title\s*<([0-9A-Fa-f]+)>/', $pdfContent, $matches)) {
                                    if (strlen($matches[1]) % 2 === 0 && ctype_xdigit($matches[1])) {
                                        $hexDecoded = hex2bin($matches[1]);
                                        if ($hexDecoded !== false) {
                                            $extractedTitle = str_replace("\x00", '', $hexDecoded);
                                            $extractedTitle = trim($extractedTitle);
                                        }
                                    }
                                }

                                // Cap extracted strings to 255 chars to prevent oversized metadata
                                $extractedTitle = substr($extractedTitle, 0, 255);
                                $extractedAuthor = substr($extractedAuthor, 0, 255);

                                // Use extracted values if they are meaningful (longer than 3 characters)
                                if (!empty($extractedTitle) && strlen($extractedTitle) > 3) {
                                    $title = $extractedTitle;
                                }
                                if (!empty($extractedAuthor) && strlen($extractedAuthor) > 0) {
                                    $author = $extractedAuthor;
                                } else if (empty($author)) {
                                    // Only set "Unknown Author" if no author was provided by user AND none extracted
                                    $author = 'Unknown Author';
                                }

                                flog(LEVEL_INFO, "Extracted PDF metadata - Title: '$title', Author: '$author'", 'library');
                            }
                        } catch (Exception $e) {
                            flog(LEVEL_WARNING, "Failed to extract PDF metadata: " . $e->getMessage(), 'library');
                            // Set default author if none provided
                            if (empty($author)) {
                                $author = 'Unknown Author';
                            }
                        }
                    }

                    // Log the title/author being used for duplicate checking
                    flog(LEVEL_DEBUG, "Checking for duplicate book - Title: '$title', Author: '$author', User: $userId", 'library');

                    // Check if user already has this book (by title and author)
                    // First check for active (non-deleted) books
                    $activeBookCheck = "SELECT b.id, b.title FROM books b JOIN user_book_access uba ON b.id = uba.book_id WHERE uba.user_id = ? AND LOWER(TRIM(b.title)) = LOWER(TRIM(?)) AND LOWER(TRIM(b.author)) = LOWER(TRIM(?)) AND uba.deleted_at IS NULL";
                    $existingActiveBook = sqlSelect1($activeBookCheck, 'iss', [$userId, $title, $author]);

                    if ($existingActiveBook) {
                        flog(LEVEL_INFO, "Found existing active book (ID: {$existingActiveBook['id']}), rejecting upload", 'library');
                        $response['message'] = "You already have this book in your library: \"" . $existingActiveBook['title'] . "\"";
                        break;
                    }

                    // Check for soft-deleted books that can be restored
                    $deletedBookCheck = "SELECT b.id, b.title, b.author, b.file_path FROM books b JOIN user_book_access uba ON b.id = uba.book_id WHERE uba.user_id = ? AND LOWER(TRIM(b.title)) = LOWER(TRIM(?)) AND LOWER(TRIM(b.author)) = LOWER(TRIM(?)) AND uba.deleted_at IS NOT NULL";
                    $existingDeletedBook = sqlSelect1($deletedBookCheck, 'iss', [$userId, $title, $author]);

                    // If exact match fails, try fuzzy matching for truncated titles or author mismatches
                    if (!$existingDeletedBook) {
                        flog(LEVEL_DEBUG, "No exact match found, trying fuzzy matching for deleted books", 'library');

                        // Normalize title: remove spaces, punctuation, lowercase, first 23 chars
                        // This handles truncated titles and minor differences (e.g., "Ran" vs "Rand")
                        $fuzzyBookCheck = "SELECT b.id, b.title, b.author, b.file_path
                                          FROM books b
                                          JOIN user_book_access uba ON b.id = uba.book_id
                                          WHERE uba.user_id = ?
                                          AND LEFT(LOWER(REPLACE(REPLACE(REPLACE(TRIM(b.title), ':', ''), ' ', ''), '-', '')), 23) =
                                              LEFT(LOWER(REPLACE(REPLACE(REPLACE(TRIM(?), ':', ''), ' ', ''), '-', '')), 23)
                                          AND uba.deleted_at IS NOT NULL
                                          LIMIT 1";
                        $existingDeletedBook = sqlSelect1($fuzzyBookCheck, 'is', [$userId, $title]);

                        if ($existingDeletedBook) {
                            flog(LEVEL_INFO, "Found soft-deleted book via fuzzy matching - Stored: '{$existingDeletedBook['title']}' (author: '{$existingDeletedBook['author']}'), Upload: '{$title}' (author: '{$author}')", 'library');
                        } else {
                            flog(LEVEL_DEBUG, "No soft-deleted book found via fuzzy matching, proceeding with new upload", 'library');
                        }
                    }

                    if ($existingDeletedBook) {
                        // Restore the soft-deleted book access instead of creating a duplicate
                        $restoreQuery = "UPDATE user_book_access SET deleted_at = NULL WHERE user_id = ? AND book_id = ?";
                        sqlQuery($restoreQuery, 'ii', [$userId, $existingDeletedBook['id']]);

                        flog(LEVEL_INFO, "Restored soft-deleted book access in MySQL for user $userId: '" . $existingDeletedBook['title'] . "' (ID: " . $existingDeletedBook['id'] . ")", 'library');

                        $response['success'] = true;
                        $response['message'] = "Book restored from library: \"" . $existingDeletedBook['title'] . "\"";
                        $response['data'] = ['book_id' => $existingDeletedBook['id'], 'restored' => true];
                        break;
                    }

                    // Check if book exists in system for another user (system-wide check)
                    // Exclude books where current user already has ANY access record (even soft-deleted)
                    // to prevent UNIQUE constraint violations
                    $systemBookCheck = "SELECT id, title, file_path FROM books
                                       WHERE LOWER(TRIM(title)) = LOWER(TRIM(?))
                                       AND LOWER(TRIM(author)) = LOWER(TRIM(?))
                                       AND NOT EXISTS (
                                           SELECT 1 FROM user_book_access
                                           WHERE user_id = ? AND book_id = books.id
                                       )
                                       LIMIT 1";
                    $existingSystemBook = sqlSelect1($systemBookCheck, 'ssi', [$title, $author, $userId]);

                    if ($existingSystemBook) {
                        // Book exists - just give current user access instead of uploading duplicate
                        global $dblink;
                        mysqli_begin_transaction($dblink);

                        try {
                            // Create user access to existing book
                            $accessQuery = "INSERT INTO user_book_access (user_id, book_id, access_type, created_at) VALUES (?, ?, 'owner', NOW())";
                            $accessId = sqlQuery($accessQuery, 'ii', [$userId, $existingSystemBook['id']]);

                            if (!$accessId) {
                                throw new Exception('Failed to create user book access');
                            }

                            mysqli_commit($dblink);

                            flog(LEVEL_INFO, "User $userId given access to existing book: '" . $existingSystemBook['title'] . "' (ID: " . $existingSystemBook['id'] . ")", 'library');

                            $response['success'] = true;
                            $response['message'] = "Book added to your library: \"" . $existingSystemBook['title'] . "\"";
                            $response['data'] = ['book_id' => $existingSystemBook['id'], 'reused_existing' => true];
                            break;

                        } catch (Exception $e) {
                            mysqli_rollback($dblink);
                            flog(LEVEL_ERROR, "Failed to create book access for user $userId: " . $e->getMessage(), 'library');
                            throw new Exception('Failed to add book to library: ' . $e->getMessage());
                        }
                    }

                    $uploadDir = createUserUploadDirectory($userId);

                    // Validate file type
                    $allowedTypes = ['epub', 'pdf', 'txt', 'mobi', 'azw3'];
                    
                    if (in_array($fileExt, $allowedTypes)) {
                        // Generate standardized filename to prevent conflicts
                        $timestamp = date('YmdHis');
                        $randomSuffix = substr(md5(uniqid()), 0, 8);
                        $sanitizedTitle = preg_replace('/[^a-zA-Z0-9]/', '_', substr($title, 0, 30));
                        $fileName = "upload_{$userId}_{$timestamp}_{$randomSuffix}_{$sanitizedTitle}.{$fileExt}";
                        $filePath = $uploadDir . $fileName;
                        $relativeFilePath = "books/user_uploads/user{$userId}/" . $fileName;
                        
                        if (move_uploaded_file($file['tmp_name'], $filePath)) {
                            // Begin transaction for book upload (book + user access)
                            global $dblink;
                            mysqli_begin_transaction($dblink);
                            
                            try {
                                // Insert book into database
                                $insertQuery = "INSERT INTO books (title, author, format, file_path, genre_id, description, book_type, uploaded_by, file_size, upload_date) 
                                               VALUES (?, ?, ?, ?, ?, ?, 'user_uploaded', ?, ?, NOW())";
                                
                                $genreId = null;
                                if (!empty($genre)) {
                                    $genreQuery = "SELECT id FROM genres WHERE name = ?";
                                    $genreResult = sqlSelect1($genreQuery, 's', [$genre]);
                                    $genreId = $genreResult ? $genreResult['id'] : null;
                                }
                                
                                $bookId = sqlQuery($insertQuery, 'ssssiisi', [
                                    $title, $author, $fileExt, $relativeFilePath, $genreId, $description, $userId, $file['size']
                                ]);
                                
                                if (!$bookId) {
                                    throw new Exception('Failed to insert book record');
                                }
                                
                                // Give user access to their uploaded book
                                $accessQuery = "INSERT INTO user_book_access (user_id, book_id, access_type, created_at) VALUES (?, ?, 'owner', NOW())";
                                $accessId = sqlQuery($accessQuery, 'ii', [$userId, $bookId]);
                                
                                if (!$accessId) {
                                    throw new Exception('Failed to create user book access');
                                }
                                
                                // Commit transaction before file operations
                                mysqli_commit($dblink);
                                
                            flog(LEVEL_INFO, "Book uploaded and database entries created for user $userId: '$title' (ID: $bookId)", 'library');
                                
                            } catch (Exception $e) {
                                // Rollback transaction and clean up uploaded file
                                mysqli_rollback($dblink);
                                unlink($filePath);
                                flog(LEVEL_ERROR, "Failed to create book database entries for user $userId: " . $e->getMessage(), 'library');
                                throw new Exception('Failed to save book to database: ' . $e->getMessage());
                            }
                            
                            // Parse the book in the background using console script
                            $projectRoot = __DIR__ . "/..";

                            // For PDFs, enrich metadata + cover quickly (avoid heavy parsers / OOM).
                            if ($fileExt === 'pdf') {
                                $enrichCommand = "cd " . escapeshellarg($projectRoot) . " && php " . escapeshellarg("console/enrich_pdf_book.php") . " --book-id=" . escapeshellarg($bookId) . " > /dev/null 2>&1 &";
                                flog(LEVEL_DEBUG, "Executing background enrich command: $enrichCommand", 'PARSING');
                                $out2 = [];
                                $rc2 = 0;
                                exec($enrichCommand, $out2, $rc2);
                                if ($rc2 !== 0) {
                                    flog(LEVEL_WARNING, "Background enrich command returned code: $rc2", 'PARSING');
                                }
                            }

                            // Queue AI-powered OCR conversion for Text View
                            if ($fileExt === 'pdf') {
                                // Mark as processing immediately so frontend shows status
                                $pdo->prepare("UPDATE books SET pdf_text_view_status = 'processing' WHERE id = ?")->execute([$bookId]);

                                $dspyUrl = rtrim(getenv('DSPY_SERVICE_URL') ?: 'http://pyri_ai_2026_claude:8000', '/');
                                $ocrPayload = json_encode(['book_id' => $bookId]);
                                $ch = curl_init("$dspyUrl/pdf/convert-to-html");
                                curl_setopt_array($ch, [
                                    CURLOPT_POST => true,
                                    CURLOPT_POSTFIELDS => $ocrPayload,
                                    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                                    CURLOPT_TIMEOUT_MS => 5000,
                                    CURLOPT_RETURNTRANSFER => true,
                                ]);
                                $ocrResult = curl_exec($ch);
                                $ocrErr = curl_error($ch);
                                $ocrHttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                                curl_close($ch);
                                if ($ocrErr) {
                                    flog(LEVEL_WARNING, "OCR conversion trigger failed for book $bookId: $ocrErr", 'PARSING');
                                } elseif ($ocrHttpCode < 200 || $ocrHttpCode >= 300) {
                                    flog(LEVEL_WARNING, "OCR conversion trigger returned HTTP $ocrHttpCode for book $bookId: $ocrResult", 'PARSING');
                                } else {
                                    flog(LEVEL_DEBUG, "OCR conversion triggered for book $bookId (HTTP $ocrHttpCode)", 'PARSING');
                                }
                            }

                            $parseCommand = "cd " . escapeshellarg($projectRoot) . " && php " . escapeshellarg("console/parse_books.php") . " --book-id=" . escapeshellarg($bookId) . " --force > /dev/null 2>&1 &";
                            flog(LEVEL_DEBUG, "Executing background parse command: $parseCommand", 'PARSING');
                            
                            $output = [];
                            $returnCode = 0;
                            exec($parseCommand, $output, $returnCode);
                            
                            if ($returnCode !== 0) {
                                flog(LEVEL_WARNING, "Background parse command returned code: $returnCode", 'PARSING');
                            }
                            
                            flog(LEVEL_INFO, "Book uploaded successfully: '$title' (ID: $bookId). Background parsing started.", 'PARSING');
                            $parsingMessage = 'Book uploaded successfully. Content parsing started in background.';
                            
                            $response['success'] = true;
                            $response['message'] = $parsingMessage ?? 'Book uploaded successfully and processed.';
                            $response['data'] = ['book_id' => $bookId];
                        } else {
                            $response['message'] = 'Failed to upload file';
                        }
                    } else {
                        $response['message'] = 'Invalid file type';
                    }
                } else {
                    $response['message'] = 'Missing required fields';
                }
            }
            break;
            
        case 'toggle_favorite':
            if ($method === 'POST') {
                $input = json_decode(file_get_contents('php://input'), true);
                $bookId = $input['book_id'] ?? 0;
                $isFavorite = $input['is_favorite'] ?? false;
                
                if ($bookId > 0) {
                    // Begin transaction for favorite toggle (preferences + activity log)
                    global $dblink;
                    mysqli_begin_transaction($dblink);
                    
                    try {
                        // Verify book exists and user has access
                        $bookCheck = sqlSelect1("SELECT b.id, b.title FROM books b
                                               LEFT JOIN user_book_access uba ON b.id = uba.book_id
                                               WHERE b.id = ? AND (
                                                   b.book_type = 'public_domain' OR
                                                   (uba.user_id = ? AND uba.access_type IN ('owner', 'purchased') AND uba.deleted_at IS NULL)
                                               )", 'ii', [$bookId, $userId]);
                        
                        if (!$bookCheck) {
                            throw new Exception('Book not found or access denied');
                        }
                        
                        // Update or insert favorite preference
                        $query = "INSERT INTO user_book_preferences (user_id, book_id, is_favorite) VALUES (?, ?, ?)
                                 ON DUPLICATE KEY UPDATE is_favorite = ?, updated_at = NOW()";
                        $affected = sqlQuery($query, 'iibb', [$userId, $bookId, $isFavorite, $isFavorite]);
                        
                        if (!$affected) {
                            throw new Exception('Failed to update favorite status');
                        }
                        
                        // Commit transaction
                        mysqli_commit($dblink);
                        
                        $action = $isFavorite ? 'added to favorites' : 'removed from favorites';
                        flog(LEVEL_DEBUG, "Book '{$bookCheck['title']}' $action by user $userId", 'library');
                        
                        $response['success'] = true;
                        $response['message'] = 'Favorite status updated';
                        
                    } catch (Exception $e) {
                        // Rollback transaction on error
                        mysqli_rollback($dblink);
                        flog(LEVEL_ERROR, "Failed to update favorite status for user $userId, book $bookId: " . $e->getMessage(), 'library');
                        throw $e;
                    }
                } else {
                    $response['message'] = 'Invalid book ID';
                }
            }
            break;
            
        case 'update_progress':
            if ($method === 'POST') {
                $input = json_decode(file_get_contents('php://input'), true);
                $bookId = $input['book_id'] ?? 0;
                $currentPage = $input['current_page'] ?? 0;
                $progressPercentage = $input['progress_percentage'] ?? 0;
                
                if ($bookId > 0) {
                    // Begin transaction for progress update (progress + completion status + achievements)
                    global $dblink;
                    mysqli_begin_transaction($dblink);
                    
                    try {
                        // Verify book exists and user has access
                        $bookCheck = sqlSelect1("SELECT b.id, b.title, b.total_pages FROM books b
                                               LEFT JOIN user_book_access uba ON b.id = uba.book_id
                                               WHERE b.id = ? AND (
                                                   b.book_type = 'public_domain' OR
                                                   (uba.user_id = ? AND uba.access_type IN ('owner', 'purchased') AND uba.deleted_at IS NULL)
                                               )", 'ii', [$bookId, $userId]);
                        
                        if (!$bookCheck) {
                            throw new Exception('Book not found or access denied');
                        }
                        
                        // Validate progress data
                        if ($progressPercentage < 0 || $progressPercentage > 100) {
                            throw new Exception('Invalid progress percentage: must be between 0 and 100');
                        }
                        
                        if ($currentPage < 0 || ($bookCheck['total_pages'] && $currentPage > $bookCheck['total_pages'])) {
                            throw new Exception('Invalid current page: exceeds book total pages');
                        }
                        
                        // Get previous progress for comparison
                        $previousProgress = sqlSelect1("SELECT progress_percentage, current_page FROM user_reading_progress WHERE user_id = ? AND book_id = ?", 'ii', [$userId, $bookId]);
                        
                        // Update reading progress
                        $query = "INSERT INTO user_reading_progress (user_id, book_id, current_page, progress_percentage, last_read_at) 
                                 VALUES (?, ?, ?, ?, NOW())
                                 ON DUPLICATE KEY UPDATE 
                                 current_page = ?, progress_percentage = ?, last_read_at = NOW()";
                        $affected = sqlQuery($query, 'iiidid', [$userId, $bookId, $currentPage, $progressPercentage, $currentPage, $progressPercentage]);
                        
                        if (!$affected) {
                            throw new Exception('Failed to update reading progress');
                        }
                        
                        // Check if book was just completed (reached 100% for first time)
                        $wasJustCompleted = false;
                        if ($progressPercentage >= 100 && (!$previousProgress || $previousProgress['progress_percentage'] < 100)) {
                            $wasJustCompleted = true;
                            flog(LEVEL_INFO, "User $userId completed book '{$bookCheck['title']}' (ID: $bookId)", 'reading');
                        }
                        
                        // Commit transaction
                        mysqli_commit($dblink);
                        
                        $response['success'] = true;
                        $response['message'] = 'Progress updated';
                        $response['data'] = [
                            'was_completed' => $wasJustCompleted,
                            'current_page' => $currentPage,
                            'progress_percentage' => $progressPercentage
                        ];
                        
                        flog(LEVEL_DEBUG, "Reading progress updated for user $userId, book '{$bookCheck['title']}': {$progressPercentage}% (page $currentPage)", 'reading');
                        
                    } catch (Exception $e) {
                        // Rollback transaction on error
                        mysqli_rollback($dblink);
                        flog(LEVEL_ERROR, "Failed to update reading progress for user $userId, book $bookId: " . $e->getMessage(), 'reading');
                        throw $e;
                    }
                } else {
                    $response['message'] = 'Invalid book ID';
                }
            }
            break;
            
        case 'random_sample':
            if ($method === 'GET') {
                // Get a random book suitable for all users (appropriate genres)
                $appropriateGenres = [1, 2, 10, 11, 13, 15]; // Fiction, Non-Fiction, History, Technology, Business, Classic Literature
                $genreList = implode(',', $appropriateGenres);
                
                $query = "SELECT b.id, b.title, b.author, b.isbn, b.format, b.category, 
                                b.file_path, b.rating, b.total_pages, b.description, 
                                b.book_type, b.upload_date, b.has_drm,
                                g.name as genre_name,
                                CASE 
                                    WHEN urp.progress_percentage IS NULL THEN 0
                                    ELSE urp.progress_percentage
                                END as progress_percentage,
                                CASE 
                                    WHEN urp.progress_percentage >= 100 THEN 1
                                    ELSE 0
                                END as is_completed,
                                CASE 
                                    WHEN ubp.is_favorite IS NULL THEN 0
                                    ELSE ubp.is_favorite
                                END as is_favorite
                        FROM books b
                        LEFT JOIN genres g ON b.genre_id = g.id
                        LEFT JOIN user_reading_progress urp ON b.id = urp.book_id AND urp.user_id = ?
                        LEFT JOIN user_book_preferences ubp ON b.id = ubp.book_id AND ubp.user_id = ?
                        WHERE b.book_type = 'public_domain'
                        AND b.genre_id IN ($genreList)
                        AND b.rating >= 4.0
                        ORDER BY RAND()
                        LIMIT 1";
                
                $result = sqlQuery($query, 'ii', [$userId, $userId]);
                
                if ($result && $result->num_rows > 0) {
                    $book = $result->fetch_assoc();
                    
                    // Convert rating to float
                    $book['rating'] = floatval($book['rating']);
                    $book['progress_percentage'] = floatval($book['progress_percentage']);
                    $book['is_completed'] = boolval($book['is_completed']);
                    $book['is_favorite'] = boolval($book['is_favorite']);
                    $book['has_drm'] = boolval($book['has_drm']);
                    
                    $response['success'] = true;
                    $response['data'] = $book;
                } else {
                    $response['message'] = 'No suitable sample book found';
                }
            }
            break;
            
        case 'completed':
            if ($method === 'GET') {
                $page = max(1, (int)($_GET['page'] ?? 1));
                $limit = min(20, max(8, (int)($_GET['limit'] ?? 8)));
                $offset = ($page - 1) * $limit;
                
                // Base query for completed books only
                $baseQuery = "FROM books b
                             LEFT JOIN user_book_access uba ON b.id = uba.book_id
                             LEFT JOIN user_reading_progress urp ON b.id = urp.book_id AND urp.user_id = ?
                             WHERE (
                                 (b.book_type = 'public_domain') OR
                                 (uba.user_id = ? AND uba.access_type IN ('owner', 'purchased') AND uba.deleted_at IS NULL)
                             ) AND urp.progress_percentage >= 100";
                
                $params = [$userId, $userId];
                $types = 'ii';
                
                // Get total count
                $countQuery = "SELECT COUNT(DISTINCT b.id) as total " . $baseQuery;
                $countResult = sqlSelect1($countQuery, $types, $params);
                $total = $countResult['total'] ?? 0;
                
                // Get book IDs with pagination
                $listQuery = "SELECT DISTINCT b.id, urp.last_read_at " . $baseQuery . " 
                             ORDER BY urp.last_read_at DESC 
                             LIMIT ? OFFSET ?";
                $params[] = $limit;
                $params[] = $offset;
                $types .= 'ii';
                
                $books = sqlSelect($listQuery, $types, $params);
                $bookIds = array_column($books, 'id');
                
                $response['success'] = true;
                $response['data'] = [
                    'book_ids' => $bookIds,
                    'pagination' => [
                        'current_page' => $page,
                        'per_page' => $limit,
                        'total' => $total,
                        'total_pages' => ceil($total / $limit)
                    ]
                ];
            }
            break;

        case 'soft_delete':
            if ($method === 'DELETE') {
                $bookId = (int)($_REQUEST['book_id'] ?? 0);

                if (!$bookId) {
                    $response['message'] = 'Book ID is required';
                    break;
                }

                // Check if user has access to this book
                $access = sqlSelect(
                    "SELECT uba.*, b.title, b.author FROM user_book_access uba
                     JOIN books b ON b.id = uba.book_id
                     WHERE uba.user_id = ? AND uba.book_id = ? AND uba.deleted_at IS NULL",
                    'ii',
                    [$userId, $bookId]
                );

                if (empty($access)) {
                    $response['message'] = 'Book not found or access denied';
                    break;
                }

                $bookInfo = $access[0];
                $accessType = $bookInfo['access_type'];

                // Perform delete operation within transaction - soft delete user access only
                $result = executeInTransaction(function() use ($bookId, $userId, $accessType) {
                    // Soft delete user's access to the book (not the book itself)
                    // This allows different users to have independent deletion states
                    sqlQuery("UPDATE user_book_access SET deleted_at = NOW() WHERE user_id = ? AND book_id = ?", 'ii', [$userId, $bookId]);

                    return [
                        'book_id' => $bookId,
                        'action' => 'user_access_soft_deleted',
                        'deleted_at' => date('Y-m-d H:i:s')
                    ];
                });

                $response['success'] = true;
                $response['message'] = "Book '{$bookInfo['title']}' has been removed from your library";
                $response['data'] = ['book_id' => $bookId];

                // Log the actual action taken for debugging/auditing
                if ($result['action'] === 'book_soft_deleted') {
                    flog(LEVEL_INFO, "Book soft deleted: ID {$bookId} ('{$bookInfo['title']}') by owner user {$userId}", 'library');

                    // Delete embeddings for this book
                    try {
                        $dsypServiceUrl = getenv('DSPY_SERVICE_URL') ?: 'http://localhost:8003';
                        $ch = curl_init($dsypServiceUrl . '/embeddings/book/' . $bookId);
                        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
                        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
                        $response = curl_exec($ch);
                        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                        curl_close($ch);

                        if ($httpCode >= 200 && $httpCode < 300) {
                            flog(LEVEL_INFO, "Embeddings deleted for book {$bookId}", 'library');
                        } else {
                            flog(LEVEL_WARNING, "Failed to delete embeddings for book {$bookId}: HTTP {$httpCode}", 'library');
                        }
                    } catch (Exception $e) {
                        flog(LEVEL_ERROR, "Error deleting embeddings for book {$bookId}: " . $e->getMessage(), 'library');
                    }
                } else {
                    flog(LEVEL_INFO, "Book access removed: ID {$bookId} ('{$bookInfo['title']}') for user {$userId} with access_type '{$accessType}'", 'library');
                }
            } else {
                $response['message'] = 'DELETE method required for soft delete';
            }
            break;

        case 'update_metadata':
            if ($method === 'POST') {
                $bookId = isset($_GET['book_id']) ? (int)$_GET['book_id'] : 0;
                if ($bookId <= 0) {
                    $response['message'] = 'Invalid book_id';
                    break;
                }

                $input = json_decode(file_get_contents('php://input'), true);
                if (!$input) {
                    $response['message'] = 'No data provided';
                    break;
                }

                $updates = [];
                $params = [];

                if (isset($input['author']) && !empty($input['author'])) {
                    $updates[] = 'author = ?';
                    $params[] = substr($input['author'], 0, 255);
                }
                if (isset($input['title']) && !empty($input['title'])) {
                    $updates[] = 'title = ?';
                    $params[] = substr($input['title'], 0, 500);
                }

                if (empty($updates)) {
                    $response['message'] = 'No valid fields to update';
                    break;
                }

                // Only update if current value is empty (don't overwrite user edits)
                $sql = 'UPDATE books SET ' . implode(', ', $updates) . ' WHERE id = ? AND user_id = ? AND (author IS NULL OR author = "")';
                $params[] = $bookId;
                $params[] = $userId;

                $types = str_repeat('s', count($updates)) . 'ii';

                try {
                    sqlQuery($sql, $types, $params);
                    $response['success'] = true;
                    $response['message'] = 'Metadata updated';
                    flog(LEVEL_INFO, "Metadata patched for book {$bookId} by user {$userId}", 'library');
                } catch (Exception $e) {
                    $response['message'] = 'Failed to update metadata';
                    flog(LEVEL_ERROR, "Metadata patch failed for book {$bookId}: " . $e->getMessage(), 'library');
                }
            } else {
                $response['message'] = 'POST method required';
            }
            break;

        default:
            $response['message'] = 'Invalid action';
    }
    
} catch (Exception $e) {
    // Clean up any uploaded file if the operation failed
    if (isset($filePath) && file_exists($filePath)) {
        unlink($filePath);
        flog(LEVEL_INFO, "Cleaned up failed upload file: {$filePath}", 'CLEANUP');
    }
    
    // Clean up any database entries that might have been created
    if (isset($bookId) && $bookId) {
        try {
            sqlQuery("DELETE FROM books WHERE id = ?", 'i', [$bookId]);
            sqlQuery("DELETE FROM user_book_access WHERE book_id = ?", 'i', [$bookId]);
            flog(LEVEL_INFO, "Cleaned up failed upload database entries for book ID: {$bookId}", 'CLEANUP');
        } catch (Exception $cleanupException) {
            flog(LEVEL_ERROR, "Failed to cleanup database entries: " . $cleanupException->getMessage(), 'CLEANUP');
        }
    }
    
    $response['message'] = 'Upload failed: ' . $e->getMessage();
    flog(LEVEL_ERROR, 'Library API error: ' . $e->getMessage(), 'API');
}

echo json_encode($response);
?>
