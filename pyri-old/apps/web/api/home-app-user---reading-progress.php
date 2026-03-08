<?php
require_once __DIR__ . '/../config/config.inc.php';
require_once __DIR__ . '/shared/db.inc.php';
require_once __DIR__ . '/shared/jwt-auth.inc.php';

// Set JSON header
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

try {
    // Get authenticated user ID - requires valid authentication
    $userId = JWTAuth::requireAuth();
    
    // Get books with progress (only books that have reading progress > 0)
    $limit = min(10, max(1, (int)($_GET['limit'] ?? 5)));
    
    $books = sqlSelect("
        SELECT DISTINCT 
            b.id,
            b.title,
            b.author,
            b.cover_image,
            b.format,
            b.category,
            g.name as genre,
            b.rating,
            b.total_pages,
            urp.progress_percentage,
            urp.last_read_at,
            urp.current_page,
            urp.words_read,
            urp.current_chapter_id,
            urp.current_chapter_title,
            urp.total_reading_time_minutes,
            urp.reading_speed_wpm,
            (SELECT SUM(bc.word_count) FROM book_content bc WHERE bc.book_id = b.id AND bc.content_type = 'chapter') as total_words,
            (SELECT COUNT(*) FROM book_content bc WHERE bc.book_id = b.id AND bc.content_type = 'chapter') as total_chapters
        FROM books b
        INNER JOIN user_reading_progress urp ON b.id = urp.book_id
        LEFT JOIN genres g ON b.genre_id = g.id
        WHERE urp.user_id = ? AND urp.progress_percentage >= 0
        AND ((b.book_type = 'public_domain') OR
             EXISTS (SELECT 1 FROM user_book_access uba WHERE uba.book_id = b.id AND uba.user_id = ? AND uba.access_type IN ('owner', 'purchased') AND uba.deleted_at IS NULL))
        ORDER BY urp.last_read_at DESC
        LIMIT ?
    ", 'iii', [$userId, $userId, $limit]);
    
    // Get tags for each book and format data
    foreach ($books as &$book) {
        $tagsQuery = "SELECT tag_type FROM book_tags WHERE book_id = ?";
        $tags = sqlSelect($tagsQuery, 'i', [$book['id']]);
        $book['tags'] = array_column($tags, 'tag_type');
        
        // Get user preferences for favorites
        $prefQuery = "SELECT is_favorite FROM user_book_preferences WHERE user_id = ? AND book_id = ?";
        $prefs = sqlSelect1($prefQuery, 'ii', [$userId, $book['id']]);
        $book['is_favorite'] = $prefs ? (bool)$prefs['is_favorite'] : false;
        
        // Calculate additional progress metrics
        $book['words_read'] = (int)($book['words_read'] ?? 0);
        $book['total_words'] = (int)($book['total_words'] ?? 0);
        $book['total_chapters'] = (int)($book['total_chapters'] ?? 0);
        
        // Calculate adjusted reading speed based on user pace preferences
        if ($book['total_reading_time_minutes'] > 0 && $book['words_read'] > 0) {
            $userPaceLevel = getUserReadingPace($userId);
            $book['reading_speed_wpm'] = calculateAdjustedReadingSpeed(
                $book['words_read'], 
                $book['total_reading_time_minutes'], 
                $userPaceLevel
            );
        } else {
            $book['reading_speed_wpm'] = 0;
        }
        
        // Calculate chapters completed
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
            $completedResult = sqlSelect($chaptersCompletedQuery, 'ii', [$book['id'], $book['words_read']]);
            $book['chapters_completed'] = (int)($completedResult[0]['completed_chapters'] ?? 0);
        } else {
            $book['chapters_completed'] = 0;
        }
        
        // Format reading time
        $book['reading_time_formatted'] = '';
        if ($book['total_reading_time_minutes'] > 0) {
            $hours = floor($book['total_reading_time_minutes'] / 60);
            $minutes = $book['total_reading_time_minutes'] % 60;
            if ($hours > 0) {
                $book['reading_time_formatted'] = sprintf('%dh %dm', $hours, $minutes);
            } else {
                $book['reading_time_formatted'] = sprintf('%dm', $minutes);
            }
        }
        
        // Calculate estimated time remaining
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
    }
    
    // Return data in the format expected by the JavaScript
    $response = array(
        'success' => true,
        'data' => $books
    );

    // Log the API request
    if (defined('DEBUG') && DEBUG) {
        flog(LEVEL_DEBUG, 'API Request: /api/reading-progress - ' . json_encode($_GET), 'API');
    }

    http_response_code(200);
    echo json_encode($response);

} catch (Exception $e) {
    // Log error
    flog(LEVEL_ERROR, 'API Error in reading-progress: ' . $e->getMessage(), 'API');
    
    http_response_code(500);
    echo json_encode(array(
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage(),
        'data' => []
    ));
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
?>