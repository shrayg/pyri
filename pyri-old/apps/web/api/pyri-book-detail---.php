<?php

require_once __DIR__ . '/../config/config.inc.php';
require_once __DIR__ . '/shared/db.inc.php';

header('Content-Type: application/json');

// Allow GET and POST requests
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'])) {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

try {
    // Get authenticated user ID using AuthMiddleware
    require_once __DIR__ . '/shared/jwt-auth.inc.php';
    require_once __DIR__ . '/shared/logging.inc.php';
    $user_id = JWTAuth::requireAuth(); // Requires authentication

    if (!$user_id) {
        http_response_code(401);
        echo json_encode(['error' => 'User authentication required']);
        exit;
    }

    // Get database connection
    $pdo = getDbConnection();

    // Route based on HTTP method and action
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $action = $_GET['action'] ?? null;
        if ($action === 'get_import_status') {
            handleGetImportStatus($pdo, $user_id);
        } else {
            handleGetBookDetail($pdo, $user_id);
        }
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? null;
        switch ($action) {
            case 'import_annotations':
                handleImportAnnotations($pdo, $user_id);
                break;
            default:
                http_response_code(400);
                echo json_encode(['error' => 'Invalid or missing action parameter']);
                exit;
        }
    }

} catch (PDOException $e) {
    flog(LEVEL_ERROR, "Database error in pyri-book-detail: " . $e->getMessage(), 'api');
    http_response_code(500);
    echo json_encode(['error' => 'Database error occurred']);
} catch (Exception $e) {
    flog(LEVEL_ERROR, "Error in pyri-book-detail: " . $e->getMessage(), 'api');
    http_response_code(500);
    echo json_encode(['error' => 'An error occurred']);
}

function handleGetBookDetail($pdo, $user_id) {
    // Get book_id from query parameters
    $book_id = isset($_GET['book_id']) ? (int)$_GET['book_id'] : null;

    if (!$book_id) {
        http_response_code(400);
        echo json_encode(['error' => 'book_id parameter is required']);
        exit;
    }

    // Get book details with user access check
    $bookQuery = "
        SELECT 
            b.id,
            b.title,
            b.author,
            b.isbn,
            b.format,
            b.category,
            b.file_path,
            b.table_of_contents,
            b.cover_image,
            b.rating,
            b.total_pages,
            b.file_size,
            b.description,
            b.book_type,
            b.upload_date,
            b.updated_at,
            g.name as genre_name
        FROM books b
        LEFT JOIN genres g ON b.genre_id = g.id
        LEFT JOIN user_book_access uba ON b.id = uba.book_id AND uba.user_id = ? AND uba.deleted_at IS NULL
        WHERE b.id = ? AND (
            b.book_type = 'public_domain' OR
            b.uploaded_by = ? OR
            uba.user_id IS NOT NULL
        )
    ";

    $stmt = $pdo->prepare($bookQuery);
    $stmt->execute([$user_id, $book_id, $user_id]);
    $book = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$book) {
        http_response_code(404);
        echo json_encode(['error' => 'Book not found or access denied']);
        exit;
    }

    // Get user's reading progress
    $progressQuery = "
        SELECT 
            current_page,
            progress_percentage,
            words_read,
            current_chapter_id,
            current_chapter_title,
            comprehension_score,
            engagement_score,
            reading_speed_wpm,
            notes_count,
            highlights_count,
            reading_session_count,
            total_reading_time_minutes,
            reading_theme_settings,
            insight_level,
            last_read_at,
            created_at,
            updated_at
        FROM user_reading_progress 
        WHERE user_id = ? AND book_id = ?
    ";

    $stmt = $pdo->prepare($progressQuery);
    $stmt->execute([$user_id, $book_id]);
    $progress = $stmt->fetch(PDO::FETCH_ASSOC);

    // Process progress data
    if ($progress) {
        // Use progress_percentage as-is from the database
        // No modifications needed - trust the stored value
        
        // Get current chapter title from table of contents
        $table_of_contents = json_decode($book['table_of_contents'], true);
        if ($progress['current_chapter_id'] && $table_of_contents) {
            foreach ($table_of_contents as $chapter) {
                if (($chapter['number'] ?? null) == $progress['current_chapter_id']) {
                    $progress['current_chapter_title'] = $chapter['title'] ?? $chapter['chapter'] ?? $progress['current_chapter_title'];
                    break;
                }
            }
        }
        
        // Fix unrealistic reading time data and calculate reading speed
        $words_read = $progress['words_read'] ?: 0;
        $stored_reading_time = $progress['total_reading_time_minutes'] ?: 0;
        
        // Calculate reading speed based on corrected time
        if ($words_read > 0) {
            $min_reading_time = max(1, round($words_read / 400)); // fast pace upper bound
            $max_reading_time = max(1, round($words_read / 150)); // slow pace lower bound
            if ($progress['total_reading_time_minutes'] < $min_reading_time || $progress['total_reading_time_minutes'] > ($max_reading_time * 5)) {
                $progress['total_reading_time_minutes'] = max($min_reading_time, min($progress['total_reading_time_minutes'], $max_reading_time));
            }
            if (!$progress['reading_speed_wpm'] && $progress['total_reading_time_minutes'] > 0) {
                $progress['reading_speed_wpm'] = round($words_read / $progress['total_reading_time_minutes']);
            }
        }
        
        // Estimate total pages from word count (assuming ~250 words per page)
        if ($book['total_pages'] == 0 && $words_read > 0) {
            $estimated_total_words = ($progress['progress_percentage'] > 0) ? ($words_read / ($progress['progress_percentage'] / 100)) : $words_read;
            $book['total_pages'] = max(1, round($estimated_total_words / 250));
        }
    }
    
    // If still no total pages, estimate from file size and format
    if ($book['total_pages'] == 0 && $book['format'] == 'epub' && $book['file_size'] > 0) {
        $book['total_pages'] = max(1, round($book['file_size'] / 1024 / 1024 * 500));
    }

    // Get recent notes and highlights (last 10)
    $notesQuery = "
        SELECT
            n.id,
            n.note_type,
            n.chapter_number,
            n.section_number,
            n.page_number,
            n.note_text,
            n.highlight_id,
            n.created_at,
            n.updated_at,
            h.highlight_color,
            h.character_start,
            h.character_end,
            h.selected_text,
            h.before_text,
            h.after_text
        FROM user_notes n
        LEFT JOIN highlights h ON n.highlight_id = h.id
        WHERE n.user_id = ? AND n.book_id = ?
        ORDER BY n.created_at DESC
        LIMIT 10
    ";

    $stmt = $pdo->prepare($notesQuery);
    $stmt->execute([$user_id, $book_id]);
    $recent_notes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get note type counts
    $noteStatsQuery = "
        SELECT note_type, COUNT(*) as count
        FROM user_notes
        WHERE user_id = ? AND book_id = ?
        GROUP BY note_type
    ";

    $stmt = $pdo->prepare($noteStatsQuery);
    $stmt->execute([$user_id, $book_id]);
    $note_stats_rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $note_stats = [ 'highlight' => 0, 'note' => 0, 'bookmark' => 0, 'quote' => 0 ];
    foreach ($note_stats_rows as $row) {
        $note_stats[$row['note_type']] = (int)$row['count'];
    }

    // Discussions count (Chat service is dead, always returns 0)
    $discussionsCount = 0;

    // Permanent notes (Persona service is dead, always returns empty)
    $permanentNotes = [];
    $totalNotesCount = 0;

    // Themes & related books placeholder (would be generated by analytics pipeline)
    $themes = [];
    $related_books = [];

    // Attempt simplistic theme extraction from notes keywords
    $keywordsMap = [
        'monetar' => ['key' => 'monetarism', 'title' => 'Monetarism', 'color' => '#6366F1'],
        'market' => ['key' => 'free_markets', 'title' => 'Free Markets', 'color' => '#F59E0B'],
        'rational' => ['key' => 'rationality', 'title' => 'Rationality Debate', 'color' => '#10B981']
    ];
    $themeCounts = [];
    foreach ($recent_notes as $n) {
        $txt = strtolower(($n['selected_text'] ?? '') . ' ' . ($n['note_text'] ?? ''));
        foreach ($keywordsMap as $needle => $meta) {
            if (strpos($txt, $needle) !== false) {
                $themeCounts[$meta['key']] = ($themeCounts[$meta['key']] ?? 0) + 1;
            }
        }
    }
    foreach ($themeCounts as $key => $count) {
        // Simple mastery heuristic based on count
        $level = $count >= 8 ? 4 : ($count >= 5 ? 3 : ($count >= 2 ? 2 : 1));
        $meta = array_values(array_filter($keywordsMap, fn($m) => $m['key'] === $key))[0];
        $labels = [1 => 'Exploring', 2 => 'Understanding', 3 => 'Applying', 4 => 'Analyzing'];
        $themes[] = [
            'key' => $key,
            'title' => $meta['title'],
            'mastery_level' => $level,
            'mastery_label' => $labels[$level],
            'occurrences' => $count,
            'color' => $meta['color'],
            'summary' => 'Automatically inferred from your recent notes.'
        ];
    }

    // Related books placeholder (would require knowledge graph, stub empty)

    $table_of_contents = $book['table_of_contents'] ? json_decode($book['table_of_contents'], true) : null;

        $formatFileSize = function($bytes) {
        if ($bytes < 1024) return $bytes . ' B';
        if ($bytes < 1048576) return round($bytes / 1024, 1) . ' KB';
        if ($bytes < 1073741824) return round($bytes / 1048576, 1) . ' MB';
        return round($bytes / 1073741824, 1) . ' GB';
    };

    $formatRelativeTime = function($datetime) {
        if (!$datetime) return null;
        $now = new DateTime('now', new DateTimeZone('UTC'));
        $then = new DateTime($datetime, new DateTimeZone('UTC'));
        $diff = $now->getTimestamp() - $then->getTimestamp();
        
        if ($diff < 60) return 'just now';
        if ($diff < 3600) return floor($diff / 60) . 'm ago';
        if ($diff < 86400) return floor($diff / 3600) . 'h ago';
        $days = floor($diff / 86400);
        if ($days < 7) return $days . 'd ago';
        return $then->format('M j, Y'); // fallback to formatted date
    };
    $formatReadingTime = function($minutes) {
        if ($minutes <= 0) return '0m';
        if ($minutes < 60) return $minutes . 'm';
        $h = floor($minutes/60); $m = $minutes % 60; return $h . 'h ' . $m . 'm';
    };

    $progressPayload = $progress ? [
        'current_page' => (int)$progress['current_page'],
        'progress_percentage' => (float)$progress['progress_percentage'],
        'words_read' => (int)$progress['words_read'],
        'current_chapter_id' => $progress['current_chapter_id'] ? (int)$progress['current_chapter_id'] : null,
        'current_chapter_title' => $progress['current_chapter_title'],
        'comprehension_score' => $progress['comprehension_score'] ? (float)$progress['comprehension_score'] * 100 : 0,
        'engagement_score' => $progress['engagement_score'] ? (float)$progress['engagement_score'] * 100 : 0,
        'reading_speed_wpm' => $progress['reading_speed_wpm'] ? (int)$progress['reading_speed_wpm'] : null,
        'notes_count' => (int)$progress['notes_count'],
        'highlights_count' => (int)$progress['highlights_count'],
        'reading_session_count' => (int)$progress['reading_session_count'],
        'total_reading_time_minutes' => (int)$progress['total_reading_time_minutes'],
        'total_reading_time_formatted' => $formatReadingTime((int)$progress['total_reading_time_minutes']),
        'reading_theme_settings' => $progress['reading_theme_settings'] ? json_decode($progress['reading_theme_settings'], true) : null,
        'insight_level' => $progress['insight_level'] ? (int)$progress['insight_level'] : null,
        'last_read_at' => $progress['last_read_at'],
        'last_read_relative' => $formatRelativeTime($progress['last_read_at']),
        'created_at' => $progress['created_at'],
        'updated_at' => $progress['updated_at']
    ] : null;

    $response = [
        'success' => true,
        'data' => [
            'book' => [
                'id' => (int)$book['id'],
                'title' => $book['title'],
                'author' => $book['author'],
                'isbn' => $book['isbn'],
                'format' => strtoupper($book['format']),
                'category' => $book['category'],
                'cover_image' => '/api/book-cover?book_id=' . $book['id'],
                'rating' => (float)$book['rating'],
                'total_pages' => (int)$book['total_pages'],
                'file_size' => $formatFileSize((int)$book['file_size']),
                'file_size_bytes' => (int)$book['file_size'],
                'description' => $book['description'],
                'book_type' => $book['book_type'],
                'genre' => $book['genre_name'],
                'upload_date' => $book['upload_date'],
                'updated_at' => $book['updated_at'],
                'table_of_contents' => $table_of_contents
            ],
            'progress' => $progressPayload,
            'recent_notes' => array_map(function($note) {
                return [
                    'id' => (int)$note['id'],
                    'note_type' => $note['note_type'],
                    'highlight_id' => $note['highlight_id'] ? (int)$note['highlight_id'] : null,
                    'highlight_color' => $note['highlight_color'],
                    'chapter_number' => $note['chapter_number'] ? (int)$note['chapter_number'] : null,
                    'section_number' => $note['section_number'] ? (int)$note['section_number'] : null,
                    'page_number' => $note['page_number'] ? (int)$note['page_number'] : null,
                    'character_start' => $note['character_start'] ? (int)$note['character_start'] : null,
                    'character_end' => $note['character_end'] ? (int)$note['character_end'] : null,
                    'selected_text' => $note['selected_text'],
                    'note_text' => $note['note_text'],
                    'before_text' => $note['before_text'],
                    'after_text' => $note['after_text'],
                    'created_at' => $note['created_at'],
                    'updated_at' => $note['updated_at']
                ];
            }, $recent_notes),
            'note_stats' => $note_stats,
            'summary' => [
                'literature_notes_count' => array_sum($note_stats), // Total of all note types for replacement feature
                'permanent_notes_count' => count($permanentNotes), // Use actual PKG nodes count
                'discussions_count' => $discussionsCount,
                'total_reading_time_formatted' => $progressPayload['total_reading_time_formatted'] ?? '0m'
            ],
            'permanent_notes' => $permanentNotes,
            'permanent_notes_pagination' => [
                'total' => $totalNotesCount
            ],
            'insights' => [
                'themes' => $themes,
                'related_books' => $related_books
            ]
        ]
    ];

    flog(LEVEL_INFO, "Book detail retrieved successfully for book_id: $book_id, user_id: $user_id", 'api');
    echo json_encode($response);

}

function handleImportAnnotations($pdo, $user_id) {
    // Get parameters
    $book_id = isset($_POST['book_id']) ? (int)$_POST['book_id'] : null;
    $file_content = $_POST['file_content'] ?? null;
    $file_name = $_POST['file_name'] ?? null;
    $source_type = $_POST['source_type'] ?? 'google_play_books'; // Default to Google Play Books for backward compatibility
    $replace_highlights = isset($_POST['replace_highlights']) ? filter_var($_POST['replace_highlights'], FILTER_VALIDATE_BOOLEAN) : false;
    

    // Allow empty file_content only when replace_highlights is true (for deletion)
    if (!$book_id || (!$file_content && !$replace_highlights)) {
        http_response_code(400);
        echo json_encode(['error' => 'book_id and file_content are required']);
        exit;
    }

    // If empty content with replace_highlights, treat as deletion request
    if ($replace_highlights && (!$file_content || trim($file_content) === '')) {
        $file_content = ''; // Ensure it's empty string, not null
    }

    // Validate file size (10MB limit)
    if (strlen($file_content) > 10 * 1024 * 1024) {
        echo json_encode(['error' => 'File too large. Maximum size is 10MB.']);
        exit;
    }

    // Validate user has access to this book
    $bookCheck = $pdo->prepare("
        SELECT b.id, b.title, b.author
        FROM books b
        JOIN user_book_access uba ON b.id = uba.book_id
        WHERE b.id = ? AND uba.user_id = ? AND uba.deleted_at IS NULL
    ");
    $bookCheck->execute([$book_id, $user_id]);
    $book = $bookCheck->fetch(PDO::FETCH_ASSOC);

    if (!$book) {
        // Check if book exists in system but user doesn't have access
        $systemBookCheck = $pdo->prepare("SELECT id, title FROM books WHERE id = ?");
        $systemBookCheck->execute([$book_id]);
        $systemBook = $systemBookCheck->fetch(PDO::FETCH_ASSOC);

        if ($systemBook) {
            http_response_code(403);
            echo json_encode(['error' => 'You don\'t have this book in your library. Please upload it first before importing annotations.']);
        } else {
            http_response_code(404);
            echo json_encode(['error' => 'Book not found']);
        }
        exit;
    }

    try {
        // Begin transaction for import job creation (status + file storage)
        global $dblink;
        mysqli_begin_transaction($dblink);
        
        try {
            // Create import job record
            $importId = sqlQuery("
                INSERT INTO annotation_import_status (user_id, book_id, file_name, import_status) 
                VALUES (?, ?, ?, 'pending')
            ", 'iis', [$user_id, $book_id, $file_name]);

            if (!$importId) {
                throw new Exception('Failed to create import job record');
            }

            // Store file content temporarily with source type
            $fileResult = sqlQuery("
                INSERT INTO annotation_import_files (import_id, source_type, file_content) 
                VALUES (?, ?, ?)
            ", 'iss', [$importId, $source_type, $file_content]);
            
            if (!$fileResult) {
                throw new Exception('Failed to store file content');
            }
            
            // Commit transaction
            mysqli_commit($dblink);
            
        } catch (Exception $e) {
            // Rollback transaction on error
            mysqli_rollback($dblink);
            throw $e;
        }

        // Start background import process
        $projectRoot = __DIR__ . "/..";
        $replaceFlag = $replace_highlights ? ' --replace-highlights' : '';
        $importCommand = "cd " . escapeshellarg($projectRoot) . " && php " . escapeshellarg("console/import_annotations.php") . " --import-id=" . escapeshellarg($importId) . $replaceFlag . " > /dev/null 2>&1 &";
        flog(LEVEL_DEBUG, "Executing background import command: $importCommand", 'ANNOTATION_IMPORT');
        
        $output = [];
        $returnCode = 0;
        exec($importCommand, $output, $returnCode);
        
        if ($returnCode !== 0) {
            flog(LEVEL_WARNING, "Background import command returned code: $returnCode", 'ANNOTATION_IMPORT');
        }

        flog(LEVEL_INFO, "Annotation import started in background for user $user_id, book '{$book['title']}' (import_id: $importId)", 'ANNOTATION_IMPORT');

        echo json_encode([
            'success' => true,
            'data' => [
                'import_id' => $importId,
                'status' => 'pending',
                'message' => 'Import started in background. Check status for progress.'
            ]
        ]);

    } catch (Exception $e) {
        flog(LEVEL_ERROR, 'Import error: ' . $e->getMessage(), 'api');
        echo json_encode(['error' => 'Import failed: ' . $e->getMessage()]);
    }
}

function handleGetImportStatus($pdo, $user_id) {
    // Get import_id from query parameters
    $import_id = isset($_GET['import_id']) ? (int)$_GET['import_id'] : null;
    
    if (!$import_id) {
        http_response_code(400);
        echo json_encode(['error' => 'import_id parameter is required']);
        return;
    }
    
    try {
        // Get import status for this user
        $stmt = $pdo->prepare("
            SELECT ais.*, b.title as book_title 
            FROM annotation_import_status ais
            JOIN books b ON ais.book_id = b.id 
            WHERE ais.id = ? AND ais.user_id = ?
        ");
        $stmt->execute([$import_id, $user_id]);
        $importStatus = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$importStatus) {
            http_response_code(404);
            echo json_encode(['error' => 'Import job not found or access denied']);
            return;
        }
        
        // Prepare response data
        $response = [
            'success' => true,
            'data' => [
                'import_id' => (int)$importStatus['id'],
                'status' => $importStatus['import_status'],
                'book_id' => (int)$importStatus['book_id'],
                'book_title' => $importStatus['book_title'],
                'created_at' => $importStatus['created_at'],
                'updated_at' => $importStatus['updated_at'],
                'started_at' => $importStatus['started_at'],
                'completed_at' => $importStatus['completed_at']
            ]
        ];
        
        // Add import results if completed
        if ($importStatus['import_status'] === 'completed') {
            $response['data']['total_count'] = (int)($importStatus['total_annotations'] ?? 0);
            $response['data']['imported_count'] = (int)($importStatus['imported_count'] ?? 0);
            $response['data']['unmatched_count'] = (int)($importStatus['unmatched_count'] ?? 0);
            $response['data']['skipped_duplicates'] = (int)($importStatus['skipped_duplicates'] ?? 0);
        }
        
        // Add error message if failed
        if ($importStatus['import_status'] === 'failed' && $importStatus['error_message']) {
            $response['data']['error_message'] = $importStatus['error_message'];
        }
        
        echo json_encode($response);
        
    } catch (PDOException $e) {
        flog(LEVEL_ERROR, 'Import status error: ' . $e->getMessage(), 'api');
        http_response_code(500);
        echo json_encode(['error' => 'Database error occurred']);
    }
}

?>