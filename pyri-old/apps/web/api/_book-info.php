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

$response = ['success' => false, 'message' => '', 'data' => []];

// Get authenticated user ID - requires valid authentication
$userId = JWTAuth::requireAuth();

try {
    $action = $_GET['action'] ?? '';
    $method = $_SERVER['REQUEST_METHOD'];
    
    switch ($action) {
        case 'get':
            if ($method === 'GET') {
                $bookId = $_GET['id'] ?? 0;
                
                if ($bookId > 0) {
                    // Begin transaction for book info gathering (multiple related queries for data consistency)
                    global $dblink;
                    mysqli_begin_transaction($dblink);
                    
                    try {
                        // First verify book exists and user has access to it
                        $accessQuery = "SELECT b.id, b.title, b.author, b.isbn, b.format, b.category, b.cover_image, 
                                             g.name as genre, b.rating, b.total_pages, b.file_size, 
                                             b.description, b.book_type, b.upload_date, b.has_drm,
                                             u.first_name, u.last_name
                                       FROM books b 
                                       LEFT JOIN genres g ON b.genre_id = g.id 
                                       LEFT JOIN users u ON b.uploaded_by = u.id
                                       LEFT JOIN user_book_access uba ON b.id = uba.book_id
                                       WHERE b.id = ? AND (
                                           b.book_type = 'public_domain' OR 
                                           (uba.user_id = ? AND uba.access_type IN ('owner', 'purchased'))
                                       )";
                        
                        $book = sqlSelect1($accessQuery, 'ii', [$bookId, $userId]);
                        
                        if (!$book) {
                            throw new Exception('Book not found or access denied');
                        }
                        
                        // Get book tags (consistent with book state)
                        $tagsQuery = "SELECT tag_type FROM book_tags WHERE book_id = ?";
                        $tags = sqlSelect($tagsQuery, 'i', [$bookId]);
                        $book['tags'] = array_column($tags, 'tag_type');
                        
                        // Get user-specific reading progress with enhanced details (atomic read)
                        $progressQuery = "SELECT progress_percentage, last_read_at, words_read, current_chapter_id, 
                                                current_chapter_title, total_reading_time_minutes, reading_speed_wpm
                                         FROM user_reading_progress WHERE user_id = ? AND book_id = ?";
                        $progress = sqlSelect1($progressQuery, 'ii', [$userId, $bookId]);
                        $book['progress_percentage'] = $progress ? $progress['progress_percentage'] : 0;
                        $book['last_read_at'] = $progress ? $progress['last_read_at'] : null;
                        $book['words_read'] = $progress ? (int)$progress['words_read'] : 0;
                        $book['current_chapter_id'] = $progress ? (int)$progress['current_chapter_id'] : 0;
                        $book['current_chapter_title'] = $progress ? $progress['current_chapter_title'] : null;
                        $book['total_reading_time_minutes'] = $progress ? $progress['total_reading_time_minutes'] : 0;
                        
                        // Calculate adjusted reading speed based on user pace preferences
                        if ($progress && $progress['total_reading_time_minutes'] > 0 && $book['words_read'] > 0) {
                            $userPaceLevel = getUserReadingPace($userId);
                            $book['reading_speed_wpm'] = calculateAdjustedReadingSpeed(
                                $book['words_read'], 
                                $progress['total_reading_time_minutes'], 
                                $userPaceLevel
                            );
                        } else {
                            $book['reading_speed_wpm'] = 0;
                        }
                        
                        // Get book statistics for enhanced progress calculation (consistent with content state)
                        $bookStatsQuery = "SELECT COUNT(*) as total_chapters, SUM(word_count) as total_words 
                                          FROM book_content WHERE book_id = ? AND content_type = 'chapter'";
                        $bookStats = sqlSelect1($bookStatsQuery, 'i', [$bookId]);
                        $book['total_chapters'] = $bookStats ? (int)$bookStats['total_chapters'] : 0;
                        $book['total_words'] = $bookStats ? (int)$bookStats['total_words'] : 0;
                        
                        // Calculate chapters completed based on words read (consistent calculation)
                        if ($book['total_words'] > 0 && $book['words_read'] > 0) {
                            $chaptersCompletedQuery = "
                                SELECT COUNT(*) as completed_chapters
                                FROM (
                                    SELECT chapter_number,
                                           SUM(word_count) OVER (ORDER BY chapter_number) as cumulative_words,
                                           word_count
                                    FROM book_content 
                                    WHERE book_id = ? AND content_type = 'chapter'
                                ) t
                                WHERE ? >= (cumulative_words - (word_count * 0.2))
                            ";
                            $completedResult = sqlSelect1($chaptersCompletedQuery, 'ii', [$bookId, $book['words_read']]);
                            $book['chapters_completed'] = $completedResult ? (int)$completedResult['completed_chapters'] : 0;
                        } else {
                            $book['chapters_completed'] = 0;
                        }
                        
                        // Calculate estimated time remaining based on consistent data
                        if ($book['reading_speed_wpm'] > 0 && $book['total_words'] > $book['words_read']) {
                            $remainingWords = $book['total_words'] - $book['words_read'];
                            $remainingMinutes = ceil($remainingWords / $book['reading_speed_wpm']);
                            $remainingHours = floor($remainingMinutes / 60);
                            $remainingMins = $remainingMinutes % 60;
                            
                            if ($remainingHours > 0) {
                                $book['estimated_time_remaining'] = sprintf('%dh %dm', $remainingHours, $remainingMins);
                            } else {
                                $book['estimated_time_remaining'] = sprintf('%dm', $remainingMins);
                            }
                        } else {
                            $book['estimated_time_remaining'] = '';
                        }
                        
                        // Get user preferences (consistent with book state)
                        $prefQuery = "SELECT is_favorite, personal_rating FROM user_book_preferences WHERE user_id = ? AND book_id = ?";
                        $prefs = sqlSelect1($prefQuery, 'ii', [$userId, $bookId]);
                        $book['is_favorite'] = $prefs ? (bool)$prefs['is_favorite'] : false;
                        $book['personal_rating'] = $prefs ? $prefs['personal_rating'] : null;
                        
                        // Commit transaction (all related data read consistently)
                        mysqli_commit($dblink);
                        
                        $response['success'] = true;
                        $response['data'] = $book;
                        
                        flog(LEVEL_DEBUG, "Book info retrieved for user $userId: '{$book['title']}' (ID: $bookId)", 'book_info');
                        
                    } catch (Exception $e) {
                        // Rollback transaction on error
                        mysqli_rollback($dblink);
                        flog(LEVEL_ERROR, "Failed to get book info for user $userId, book $bookId: " . $e->getMessage(), 'book_info');
                        
                        // Set appropriate response based on error type
                        if (strpos($e->getMessage(), 'access denied') !== false) {
                            $response['message'] = 'Book not found';
                        } else {
                            $response['message'] = 'Failed to retrieve book information';
                        }
                    }
                } else {
                    $response['message'] = 'Book ID required';
                }
            }
            break;
            
        case 'genres':
            if ($method === 'GET') {
                $query = "SELECT id, name FROM genres ORDER BY name";
                $genres = sqlSelect($query);
                
                $response['success'] = true;
                $response['data'] = $genres;
            }
            break;
            
        case 'formats':
            if ($method === 'GET') {
                $query = "SELECT DISTINCT format FROM books ORDER BY format";
                $formats = sqlSelect($query);
                
                $response['success'] = true;
                $response['data'] = $formats;
            }
            break;
            
            
        case 'cover':
            if ($method === 'GET') {
                $bookId = $_GET['id'] ?? '';
                
                if (!$bookId) {
                    http_response_code(400);
                    echo json_encode(['error' => 'Book ID required']);
                    exit;
                }

                // Verify user has access to this book
                $accessQuery = "SELECT b.cover_image FROM books b 
                               LEFT JOIN user_book_access uba ON b.id = uba.book_id 
                               WHERE b.id = ? AND (
                                   (b.book_type = 'public_domain') OR 
                                   (uba.user_id = ? AND uba.access_type IN ('owner', 'purchased'))
                               )";
                
                $book = sqlSelect1($accessQuery, 'ii', [$bookId, $userId]);
                
                if (!$book) {
                    // Redirect to default cover
                    $defaultCoverPath = '../s3/assets/images/default-book-cover.png';
                    if (file_exists($defaultCoverPath)) {
                        header('Content-Type: image/png');
                        readfile($defaultCoverPath);
                    } else {
                        http_response_code(404);
                        echo json_encode(['error' => 'No cover available']);
                    }
                    exit;
                }

                $coverImage = $book['cover_image'];
                
                if (!$coverImage) {
                    // Redirect to default cover
                    $defaultCoverPath = '../s3/assets/images/default-book-cover.png';
                    if (file_exists($defaultCoverPath)) {
                        header('Content-Type: image/png');
                        readfile($defaultCoverPath);
                    } else {
                        http_response_code(404);
                        echo json_encode(['error' => 'No cover image available']);
                    }
                    exit;
                }

                $coverPath = "../" . $coverImage;
                
                if (!file_exists($coverPath)) {
                    // Redirect to default cover
                    $defaultCoverPath = '../s3/assets/images/default-book-cover.png';
                    if (file_exists($defaultCoverPath)) {
                        header('Content-Type: image/png');
                        readfile($defaultCoverPath);
                    } else {
                        http_response_code(404);
                        echo json_encode(['error' => 'Cover image file not found']);
                    }
                    exit;
                }

                // Get the file extension to set proper content type
                $extension = strtolower(pathinfo($coverPath, PATHINFO_EXTENSION));
                $contentType = 'image/jpeg'; // default
                
                switch ($extension) {
                    case 'png':
                        $contentType = 'image/png';
                        break;
                    case 'gif':
                        $contentType = 'image/gif';
                        break;
                    case 'webp':
                        $contentType = 'image/webp';
                        break;
                    case 'jpg':
                    case 'jpeg':
                        $contentType = 'image/jpeg';
                        break;
                }

                // Set headers and output the image
                header('Content-Type: ' . $contentType);
                header('Content-Length: ' . filesize($coverPath));
                header('Cache-Control: public, max-age=86400'); // Cache for 24 hours
                
                readfile($coverPath);
                exit;
            }
            break;
            
        default:
            $response['message'] = 'Invalid action';
    }
    
} catch (Exception $e) {
    $response['message'] = 'Database error: ' . $e->getMessage();
    flog(LEVEL_ERROR, 'Book info API error: ' . $e->getMessage(), 'API');
}

echo json_encode($response);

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
?>